"""Background no-helmet detection on one live camera.

The web starts a session with the camera's stream address; the session keeps running until it is stopped,
whether or not a browser is watching. Each analysed frame updates the status and the "model is running"
preview; only a no_helmet box that passes the four filters (configs/live.yaml, live_filter.py) is pushed to
the web as an event for operator review.
"""
from __future__ import annotations

import io
import threading
import time
from pathlib import Path
from typing import Callable

import yaml
from PIL import Image, ImageDraw

from .frames import FrameReader
from .live_filter import FilterConfig, NoHelmetFilter

CONFIG_PATH = Path(__file__).resolve().parent / "configs" / "live.yaml"


def load_config(path: Path = CONFIG_PATH) -> dict:
    return yaml.safe_load(path.read_text(encoding="utf-8")) or {}


def verify_crop(image: Image.Image, box: list, cfg: dict, predict: Callable[[Image.Image, int], list]) -> float | None:
    """Second look: run the model on an enlarged crop around the head. Returns the no_helmet confidence at that spot,
    or None when the crop shows no no_helmet head there (or a surer helmet when helmet_veto is on)."""
    verify = cfg.get("verify", {}) or {}
    x1, y1, x2, y2 = box
    cx, cy = (x1 + x2) / 2, (y1 + y2) / 2
    side = max(float(verify.get("min_crop_px", 128)), float(verify.get("crop_scale", 3.0)) * max(x2 - x1, y2 - y1))
    left = int(max(0, min(image.width - side, cx - side / 2)))
    top = int(max(0, min(image.height - side, cy - side / 2)))
    crop = image.crop((left, top, int(min(image.width, left + side)), int(min(image.height, top + side))))
    best = {"no_helmet": None, "helmet": None}
    for det in predict(crop, int(verify.get("imgsz", 640))):
        bx1, by1, bx2, by2 = det["xyxy"]
        if not (bx1 + left <= cx <= bx2 + left and by1 + top <= cy <= by2 + top):
            continue  # a different head on the crop
        name = det["class_name"]
        if best[name] is None or det["confidence"] > best[name]:
            best[name] = det["confidence"]
    if best["no_helmet"] is None:
        return None
    if verify.get("helmet_veto", True) and best["helmet"] is not None and best["helmet"] >= best["no_helmet"]:
        return None
    return best["no_helmet"]


def _jpeg(image: Image.Image, max_px: int, quality: int = 85) -> bytes:
    image = image.copy()
    image.thumbnail((max_px, max_px))
    out = io.BytesIO()
    image.save(out, format="JPEG", quality=quality)
    return out.getvalue()


def evidence_image(image: Image.Image, detections: list, event: dict) -> Image.Image:
    """Camera frame with every head the model saw (thin) and the confirmed no-helmet head (thick, labelled)."""
    out = image.copy()
    draw = ImageDraw.Draw(out)
    width = max(2, round(min(out.size) / 300))
    for det in detections:
        draw.rectangle(det["xyxy"], outline="red" if det["class_name"] == "no_helmet" else "lime", width=1)
    x1, y1, x2, y2 = event["xyxy"]
    pad = (y2 - y1) * 0.6
    draw.rectangle((x1 - pad, y1 - pad, x2 + pad, y2 + pad), outline="red", width=width * 2)
    draw.text((x1 - pad, max(0, y1 - pad - 14)), f"no_helmet {event['confidence']:.2f} / crop {event['verify_confidence']:.2f}", fill="red")
    return out


class LiveSession:
    def __init__(self, camera: str, url: str, *, analyze: Callable, predict_crop: Callable, push: Callable,
                 lock: threading.Lock, cfg: dict | None = None, reader_factory=FrameReader):
        self.camera = camera
        self.cfg = cfg or load_config()
        self.filter = NoHelmetFilter(FilterConfig.from_dict(self.cfg))
        self.analyze = analyze          # PIL image -> {"detections": [...], "image": rendered PIL}
        self.predict_crop = predict_crop  # (PIL crop, imgsz) -> detections
        self.push = push                # (event dict, evidence JPEG bytes) -> None, raises on failure
        self.lock = lock                # shared with /analyze: one model call at a time
        self.reader = reader_factory(url, sample_sec=float(self.cfg.get("step_sec", 1.0)))
        self.stopping = threading.Event()
        self.started = time.time()
        self.state = "starting"
        self.message = "Đang mở luồng camera…"
        self.stats = {"frames": 0, "helmet": 0, "no_helmet_raw": 0, "too_small": 0, "verified": 0, "events": 0, "push_failed": 0}
        self.step_ms = None
        self.last_event = None
        self.preview = None
        self.thread = threading.Thread(target=self._run, daemon=True)
        self.thread.start()

    def stop(self) -> None:
        self.stopping.set()
        self.reader.stop()

    @property
    def running(self) -> bool:
        return self.thread.is_alive()

    def status(self) -> dict:
        return {
            "state": self.state,
            "camera": self.camera,
            "elapsed": round(time.time() - self.started, 1),
            "message": self.message,
            "step_ms": self.step_ms,
            "last_event": self.last_event,
            "has_preview": self.preview is not None,
            **self.stats,
        }

    def _run(self) -> None:
        preview_px = int(self.cfg.get("preview_max_px", 960))
        step = 0
        try:
            while not self.stopping.is_set():
                item = self.reader.next()
                if item is None:
                    if self.reader.closed:
                        raise RuntimeError(self.reader.error or "Luồng camera đã đóng.")
                    if not step and time.time() - self.started > 60:
                        raise RuntimeError("Sau 60 giây vẫn chưa nhận được khung hình từ camera.")
                    self.stopping.wait(0.1)
                    continue
                t, frame = item  # t: stream seconds since the session opened the camera
                self._step(step, t, Image.fromarray(frame[:, :, ::-1]), preview_px)
                step += 1
            self.state, self.message = "stopped", "Đã dừng."
        except Exception as exc:  # the session ends; the web shows the reason
            self.state, self.message = "error", str(exc)[:200]
        finally:
            self.reader.stop()

    def _step(self, step: int, t: float, image: Image.Image, preview_px: int) -> None:
        start = time.perf_counter()
        with self.lock:
            result = self.analyze(image)
            detections = result["detections"]
            candidates, small = self.filter.candidates(detections)
            verified = []
            verify = self.cfg.get("verify", {}) or {}
            for det in candidates:
                if det["xyxy"][3] - det["xyxy"][1] > float(verify.get("max_head_px", 96)):
                    if det["confidence"] >= float(verify.get("large_head_conf", 0.40)):
                        verified.append({**det, "verify_conf": det["confidence"]})
                    continue
                conf = verify_crop(image, det["xyxy"], self.cfg, self.predict_crop)
                if conf is not None and conf >= self.filter.cfg.verify_conf:
                    verified.append({**det, "verify_conf": conf})
        events = self.filter.update(step, t, verified)
        self.step_ms = round((time.perf_counter() - start) * 1000)
        self.stats["frames"] += 1
        self.stats["helmet"] += sum(d["class_name"] == "helmet" for d in detections)
        self.stats["no_helmet_raw"] += sum(d["class_name"] == "no_helmet" for d in detections)
        self.stats["too_small"] += small
        self.stats["verified"] += len(verified)
        self.preview = _jpeg(result["image"], preview_px, 80)
        self.state, self.message = "running", ""
        for event in events:
            evidence = _jpeg(evidence_image(image, detections, event), 1440, 88)
            event = {**event, "t": round(t, 1), "image_width": image.width, "image_height": image.height}
            try:
                self.push(event, evidence)
                self.stats["events"] += 1
                self.last_event = {"t": event["t"], "confidence": round(event["verify_confidence"], 3)}
            except Exception as exc:
                self.stats["push_failed"] += 1
                self.message = f"Không gửi được sự kiện về web: {str(exc)[:120]}"
