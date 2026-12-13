"""Flood live worker loop and payload (no cv2, no CLIP, no network): fake frames and scores stand in."""
import threading
from pathlib import Path

import yaml

from ml.flood import live_worker as lw

ROOT = Path(__file__).resolve().parents[2]
CFG = yaml.safe_load(open(ROOT / "ml" / "flood" / "config.yaml", encoding="utf-8"))


def run(scores, tmp_path, stop_after=None):
    dcfg = lw.decision_config(CFG, CFG["clip"]["threshold"])
    stop = threading.Event()
    status, events = {"run_id": "r1"}, []
    frames = ((i * dcfg.sample_every_sec, p) for i, p in enumerate(scores))     # the "frame" is its own score
    written = []
    lw.watch(frames, lambda f: f, dcfg, CFG["live"], "CMR-0159", stop, status,
             lambda ev, path: events.append((ev, path)), tmp_path, lambda p, f: written.append(p), "clip-vit-base-patch32")
    return status, events, written


def test_live_uses_clip_threshold_and_live_interval():
    dcfg = lw.decision_config(CFG, CFG["clip"]["threshold"])
    assert dcfg.threshold == CFG["live"].get("threshold", CFG["clip"]["threshold"])
    assert dcfg.sample_every_sec == CFG["live"]["sample_every_sec"]
    assert (dcfg.open_k, dcfg.open_n) == (CFG["decision"]["open_k"], CFG["decision"]["open_n"])


def test_one_alarm_per_episode_after_k_of_n(tmp_path):
    hi, lo = 0.95, 0.1
    status, events, written = run([lo, hi, hi, lo, hi, hi, hi, hi, lo, lo, lo, lo], tmp_path)
    assert len(events) == 1 and status["alarms"] == 1 and len(written) == 1
    ev, path = events[0]
    assert ev["camera"] == "CMR-0159" and ev["source_kind"] == "live"
    assert ev["worker_event_id"].startswith("CMR-0159:r1:")
    assert ev["incident_score"] == hi and ev["rule"]["open_k"] == CFG["decision"]["open_k"]
    assert status["episode"] is None                # closed again by the trailing dry frames
    assert status["samples"] == 12 and status["max_p"] == hi
    assert len(status["recent"]) == min(12, CFG["live"]["recent"])


def test_wet_or_dark_frames_below_threshold_never_alarm(tmp_path):
    # wet road at night on CMR-0159, 13/12/2026: sustained 0.72-0.84 must not open an episode
    status, events, _ = run([0.683, 0.836, 0.725, 0.806, 0.733, 0.576, 0.576, 0.523] * 2, tmp_path)
    assert events == [] and status.get("alarms", 0) == 0 and status["flooded"] == 0


def test_flatten_gives_laravel_form_keys():
    flat = lw.flatten({"camera": "C", "rule": {"threshold": 0.7, "recent_p": [0.9, 0.8]}})
    assert flat == {"camera": "C", "rule[threshold]": 0.7, "rule[recent_p][0]": 0.9, "rule[recent_p][1]": 0.8}
