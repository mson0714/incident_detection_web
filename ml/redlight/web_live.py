"""Bounded live camera sessions for the local dashboard. No client-supplied URLs."""
from __future__ import annotations

import base64
import csv
import logging
import math
import threading
import time
import uuid
from collections import deque
from urllib.parse import urlsplit

import cv2
import numpy as np
import yaml
from fastapi import HTTPException

from .config import CameraConfig
from .light import CrossingSignalGate, LightEstimator, sample_signal
from .pipeline import approach_geometry, draw_overlay
from .violation import ViolationEngine


def sources(root, camera_dir):
    specs = yaml.safe_load((root / "configs/live/web.yaml").read_text(encoding="utf-8"))
    catalog = {}
    for city, host in [("seattle_sdot", "61e0c5d388c2e.streamlock.net"), ("deldot", "video.deldot.gov")]:
        with (root / f"docs/cameras/{city}_cameras.csv").open(encoding="utf-8-sig") as f:
            for row in csv.DictReader(f):
                key = row["id"]
                if key not in specs:
                    continue
                url = urlsplit(row["hls_url"])
                if (url.scheme, url.hostname) != ("https", host) or not url.path.endswith(".m3u8"):
                    raise ValueError(f"Unexpected live source for {key}")
                spec = specs[key]
                if "profile" in spec:
                    ap = CameraConfig.from_yaml(camera_dir / (spec["profile"] + ".yaml")).approaches[0]
                    points = [*ap.stop_line, ap.before_point, ap.light_roi[:2], ap.light_roi[2:]]
                else:
                    points = spec["points"]
                live_config(key, points)
                catalog[key] = {"url": row["hls_url"], "name": row["name"], "source": row["source"], "points": points}
    return {key: catalog[key] for key in specs}


def live_config(camera, points):
    if len(points) != 5 or any(len(p) != 2 or any(not math.isfinite(v) or not 0 <= v <= 1 for v in p) for p in points):
        raise ValueError("Cần đúng 5 điểm trên khung hình.")
    a, b, before, lo, hi = points
    if math.dist(a, b) < .025 or abs(lo[0]-hi[0]) < .003 or abs(lo[1]-hi[1]) < .003:
        raise ValueError("Vạch hoặc vùng đèn quá nhỏ.")
    roi = [min(lo[0], hi[0]), min(lo[1], hi[1]), max(lo[0], hi[0]), max(lo[1], hi[1])]
    return CameraConfig.from_dict({"camera_id": camera, "approaches": [
        {"id": "entry", "stop_line": [a, b], "before_point": before, "light_roi": roi}]})


def jpeg(frame):
    h, w = frame.shape[:2]
    if w > 800:
        frame = cv2.resize(frame, (800, round(h*800/w)), interpolation=cv2.INTER_AREA)
    ok, data = cv2.imencode(".jpg", frame, [cv2.IMWRITE_JPEG_QUALITY, 73])
    if not ok:
        raise ValueError("JPEG encoding failed")
    return base64.b64encode(data).decode("ascii")


class LiveSession:
    def __init__(self, camera, url):
        self.id = uuid.uuid4().hex
        self.camera, self.url = camera, url
        self.lock = threading.RLock()
        self.halt = threading.Event()
        self.last_seen = self.created = time.monotonic()
        self.phase, self.message = "connecting", ""
        self.latest = None
        self.packet = None
        self.version = self.processed = self.count = self.tracks = 0
        self.signal = "unknown"
        self.events = deque(maxlen=12)
        self.ai_done = threading.Event()
        self.ai_done.set()
        self.reader = threading.Thread(target=self.read, daemon=True)

    def alive(self):
        return not self.halt.is_set() and time.monotonic()-self.last_seen < 40 and time.monotonic()-self.created < 3600

    def finish(self, phase, message):
        with self.lock:
            if not self.halt.is_set():
                self.phase, self.message = phase, message
                self.halt.set()

    def publish(self, image):
        self.packet = image
        self.version += 1

    def read(self):
        cap = None
        try:
            cap = cv2.VideoCapture(self.url, cv2.CAP_FFMPEG, [cv2.CAP_PROP_OPEN_TIMEOUT_MSEC, 20000,
                                                              cv2.CAP_PROP_READ_TIMEOUT_MSEC, 12000])
            if not cap.isOpened():
                raise RuntimeError("HLS offline")
            fps = cap.get(cv2.CAP_PROP_FPS)
            fps = fps if 1 <= fps <= 120 else 15.
            n, origin, last_display = 0, time.monotonic(), 0.
            prev_pts = None
            while self.alive():
                ok, frame = cap.read()
                if not ok:
                    raise RuntimeError("HLS read failed")
                # Segments decode in bursts. Pace by stream timestamps, not the network burst.
                pts = cap.get(cv2.CAP_PROP_POS_MSEC)/1000
                if not math.isfinite(pts) or pts < 0 or (prev_pts is not None and pts <= prev_pts):
                    pts = 0. if prev_pts is None else prev_pts + 1/fps
                if prev_pts is None or pts-prev_pts > 2 or origin+pts < time.monotonic()-1.5:
                    origin = time.monotonic()-pts
                prev_pts = pts
                if self.halt.wait(max(0., origin+pts-time.monotonic())) or not self.alive():
                    break
                n += 1
                now = time.monotonic()
                with self.lock:
                    self.latest = (n, pts, frame, fps, now)
                    if self.phase in ("connecting", "preview") and now-last_display > .25:
                        self.phase = "preview"
                        self.publish(jpeg(frame))
                        last_display = now
        except Exception:
            logging.getLogger(__name__).warning("Live read failed for %s", self.camera)
            self.finish("offline", "Mất nguồn HLS. Kết nối lại và kiểm tra góc trước khi bật AI.")
        finally:
            if cap is not None:
                cap.release()
            self.finish("stopped", "Phiên đã dừng hoặc hết hạn.")

    def start_ai(self, cfg, gpu, build):
        with self.lock:
            if self.phase != "preview" or not self.latest or time.monotonic()-self.latest[4] > 3:
                raise HTTPException(409, "Chờ khung hình trực tiếp mới trước khi bật AI.")
            if not gpu.acquire(blocking=False):
                raise HTTPException(409, "GPU đang bận. Vui lòng thử lại.")
            self.anchor = self.latest[2]
            self.phase = "loading"
            self.ai_done.clear()
            threading.Thread(target=self.infer, args=(cfg, gpu, build), daemon=True).start()

    def infer(self, cfg, gpu, build):
        try:
            model = build(cfg)
            orb = cv2.ORB_create(nfeatures=550)
            def features(frame):
                gray = cv2.cvtColor(cv2.resize(frame, (400, 225)), cv2.COLOR_BGR2GRAY)
                return orb.detectAndCompute(gray, None)
            base, desc = features(self.anchor)
            next_check, unstable = 0., 0
            prev = last_n = shape = None
            ap = cfg.approaches[0]
            while self.alive():
                with self.lock:
                    n, pts, frame, fps, arrived = self.latest
                if last_n == n or time.monotonic()-arrived > 2:
                    self.halt.wait(.02)
                    continue
                h, w = frame.shape[:2]
                if shape and shape != (w, h):
                    self.finish("offline", "Độ phân giải nguồn đã đổi. Mở lại để kẻ vạch.")
                    break
                # A PTZ pan invalidates the stop line. Suspend when the background
                # moves or can no longer be matched, rather than reusing old tracks.
                if arrived >= next_check:
                    current, descriptors = features(frame)
                    matches = [] if desc is None or descriptors is None else [
                        p[0] for p in cv2.BFMatcher(cv2.NORM_HAMMING).knnMatch(desc, descriptors, k=2)
                        if len(p) == 2 and p[0].distance < .75*p[1].distance]
                    stable = False
                    if len(matches) >= 12:
                        offsets = np.array([np.subtract(base[m.queryIdx].pt, current[m.trainIdx].pt) for m in matches])
                        stable = np.count_nonzero(np.linalg.norm(offsets, axis=1) < 9) >= max(10, len(matches)*.45)
                    unstable = 0 if stable else unstable+1
                    next_check = arrived+1.
                    if unstable >= 2:
                        self.finish("offline", "Góc camera đã thay đổi hoặc bị che. Mở lại và kiểm tra vạch.")
                        break
                if unstable:
                    prev, last_n = None, n
                    continue
                if prev is None or pts-prev > 1 or n-last_n > fps or arrived-last_arrived > 2:
                    model.vehicle.predictor = None
                    geom = approach_geometry(cfg, (w, h))
                    engine = ViolationEngine(cfg, (w, h), fps)
                    est = LightEstimator(cfg.light.stable_frames, cfg.light.window, cfg.light.max_missing_s)
                    gate = CrossingSignalGate()
                prev, last_n, last_arrived, shape = pts, n, arrived, (w, h)
                tracks = model._tracks(frame)
                light, decision = sample_signal(est, model.light_detector, frame, geom[ap.id]["roi"], pts,
                                                cfg.light.conf, due=self.processed % cfg.light.infer_every == 0)
                verified = gate.reading(light, decision)
                events = engine.update(n, pts, tracks, {ap.id: verified})
                overlay = draw_overlay(frame, geom, {ap.id: light}, tracks, engine.violators, self.count+len(events), pts)
                image = jpeg(overlay)
                with self.lock:
                    if self.halt.is_set():
                        break
                    self.processed += 1
                    self.count += len(events)
                    self.tracks, self.signal, self.phase = len(tracks), verified.state, "running"
                    for event in events:
                        self.events.appendleft({"id": event.event_id, "vehicle": event.vehicle_class,
                                                "t": round(pts, 2), "track": event.track_id, "image": image,
                                                "approach": event.approach_id, "light": event.light_state,
                                                "vehicle_conf": round(float(event.vehicle_conf), 4),
                                                "red_duration_s": round(float(event.red_duration_s), 2)})
                    self.publish(image)
        except Exception:
            logging.getLogger(__name__).exception("Live inference failed for %s", self.camera)
            self.finish("error", "Không thể tiếp tục suy luận. Kiểm tra worker và mở lại camera.")
        finally:
            gpu.release()
            self.ai_done.set()

    def snapshot(self, after, seen_events):
        with self.lock:
            self.last_seen = now = time.monotonic()
            return {"phase": self.phase, "message": self.message, "camera": self.camera, "version": self.version,
                    "frame": self.packet if after != self.version else None, "processed": self.processed,
                    "age": round(now-self.latest[4], 1) if self.latest else None,
                    "signal": self.signal, "tracks": self.tracks, "count": self.count,
                    "events": list(self.events) if seen_events != self.count else None}


class LiveHub:
    def __init__(self, catalog):
        self.catalog = catalog
        self.session = None
        self.lock = threading.Lock()

    def open(self, camera):
        if camera not in self.catalog:
            raise HTTPException(404, "Camera không có nguồn live được hỗ trợ.")
        with self.lock:
            old = self.session
            if old and old.alive():
                raise HTTPException(409, "Đang có phiên CCTV. Dừng phiên đang chạy trước.")
            if old:
                old.finish("stopped", "Phiên đã đóng.")
                if not old.ai_done.is_set() or old.reader.is_alive():
                    raise HTTPException(409, "Worker đang đóng nguồn cũ. Thử lại sau vài giây.")
            self.session = LiveSession(camera, self.catalog[camera]["url"])
            self.session.reader.start()
            return self.session.id

    def get(self, key):
        session = self.session
        if not session or session.id != key:
            raise HTTPException(404, "Phiên CCTV đã hết hạn.")
        return session
