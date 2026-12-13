"""Background helmet detection: the four filters and the session loop, without the model or a real stream.

Run from the web repo root: py -3.12 -m pytest ml/tests
"""
import threading
import time

import numpy as np
from PIL import Image

from ml.helmet_detection.live import LiveSession, load_config, verify_crop
from ml.helmet_detection.live_filter import FilterConfig, NoHelmetFilter


def head(x, y, size=40, conf=0.6, name="no_helmet"):
    return {"class_name": name, "confidence": conf, "xyxy": [x, y, x + size, y + size]}


def verified(det, conf=0.8):
    return {**det, "verify_conf": conf}


def test_shipped_config_matches_the_filter_fields():
    cfg = FilterConfig.from_dict(load_config())
    assert (cfg.detect_conf, cfg.min_head_px, cfg.verify_conf) == (0.34, 24, 0.5)
    assert (cfg.window, cfg.hits) == (3, 2) and cfg.cooldown_sec == 30


def test_candidates_drop_helmets_low_confidence_and_tiny_heads():
    f = NoHelmetFilter(FilterConfig())
    keep, small = f.candidates([head(0, 0), head(0, 0, name="helmet"), head(0, 0, conf=0.2), head(0, 0, size=10)])
    assert len(keep) == 1 and small == 1


def test_one_frame_is_never_an_event_two_of_three_is():
    f = NoHelmetFilter(FilterConfig())
    assert f.update(0, 0.0, [verified(head(100, 100))]) == []
    assert f.update(1, 1.0, []) == []
    events = f.update(2, 2.0, [verified(head(130, 110))])  # same rider, moved a bit
    assert len(events) == 1 and events[0]["hits"] == 2


def test_far_apart_heads_are_different_riders():
    f = NoHelmetFilter(FilterConfig())
    f.update(0, 0.0, [verified(head(100, 100))])
    assert f.update(1, 1.0, [verified(head(900, 500))]) == []


def test_a_track_reports_once_and_the_spot_stays_quiet_during_cooldown():
    f = NoHelmetFilter(FilterConfig())
    f.update(0, 0.0, [verified(head(100, 100))])
    assert len(f.update(1, 1.0, [verified(head(100, 100))])) == 1
    assert f.update(2, 2.0, [verified(head(100, 100))]) == []  # same track
    for step in range(3, 8):  # track expired, new track at the same spot within 30 s
        assert f.update(step, float(step), [verified(head(100, 100))]) == []
    f2_events = [f.update(s, 40.0 + s, [verified(head(100, 100))]) for s in (20, 21)]
    assert len(f2_events[1]) == 1  # after the cooldown it may report again


def test_verify_crop_needs_no_helmet_at_the_same_spot_and_respects_the_helmet_veto():
    image = Image.new("RGB", (1920, 1080))
    box = [1000, 500, 1030, 530]  # centre (1015, 515)
    cfg = load_config()

    def predict_with(dets):
        return lambda crop, imgsz: dets

    # crop side = max(128, 3 * 30) = 128, left = 951, top = 451 -> head centre at (64, 64) in the crop
    assert verify_crop(image, box, cfg, predict_with([head(50, 50, 30, 0.7)])) == 0.7
    assert verify_crop(image, box, cfg, predict_with([head(0, 0, 20, 0.9)])) is None  # another head
    assert verify_crop(image, box, cfg, predict_with([head(50, 50, 30, 0.7), head(48, 48, 32, 0.8, "helmet")])) is None


class FakeReader:
    def __init__(self, url, sample_sec):
        self.t, self.sample_sec, self.closed, self.error = 0.0, sample_sec, False, ""
        self.frame = np.zeros((360, 640, 3), dtype=np.uint8)

    def next(self):
        time.sleep(0.005)
        self.t += self.sample_sec
        return self.t, self.frame

    def stop(self):
        self.closed = True


def test_session_pushes_only_confirmed_events_and_keeps_a_preview():
    pushed = []
    cfg = load_config()  # 1 s of stream time per frame: frames 1 s apart, 30 s cooldown
    session = LiveSession(
        "CAM-1", "https://example.test/live.m3u8",
        analyze=lambda image: {"detections": [head(300, 150, 30, 0.6), head(50, 50, 30, 0.9, "helmet")], "image": image},
        predict_crop=lambda crop, imgsz: [head(49, 49, 30, 0.75)],
        push=lambda event, jpeg: pushed.append((event, jpeg)),
        lock=threading.Lock(), cfg=cfg, reader_factory=FakeReader,
    )
    deadline = time.time() + 5
    while session.stats["frames"] < 6 and time.time() < deadline:
        time.sleep(0.02)
    session.stop()
    session.thread.join(timeout=5)
    status = session.status()
    assert status["state"] == "stopped" and status["frames"] >= 6
    assert len(pushed) == 1  # same rider every frame: one event, then cooldown
    event, jpeg = pushed[0]
    assert event["verify_confidence"] == 0.75 and event["hits"] == 2 and jpeg[:2] == b"\xff\xd8"
    assert session.preview[:2] == b"\xff\xd8" and status["helmet"] >= 6


def test_large_heads_skip_the_crop_check_and_need_a_surer_first_pass():
    calls = []
    cfg = load_config()

    def run(conf):
        pushed = []
        session = LiveSession(
            "CAM-1", "https://example.test/live.m3u8",
            analyze=lambda image: {"detections": [head(100, 50, 150, conf)], "image": image},
            predict_crop=lambda crop, imgsz: calls.append(1) or [],
            push=lambda event, jpeg: pushed.append(event), lock=threading.Lock(), cfg=cfg, reader_factory=FakeReader,
        )
        deadline = time.time() + 5
        while session.stats["frames"] < 4 and time.time() < deadline:
            time.sleep(0.02)
        session.stop()
        session.thread.join(timeout=5)
        return pushed

    assert len(run(0.45)) == 1 and not calls
    assert run(0.36) == [] and not calls
