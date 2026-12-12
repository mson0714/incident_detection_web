"""Ước lượng trạng thái đèn tín hiệu.

Hai nguồn quan sát theo từng khung hình:
  * YoloLightDetector: model YOLO đã huấn luyện (red/yellow/green/off), chạy trên ROI đã phóng to;
  * HsvLightDetector: baseline luật màu HSV, không cần huấn luyện (dùng để so sánh và làm dự phòng).
LightEstimator làm mượt chuỗi quan sát (bỏ phiếu + trễ) để đèn nhấp nháy/nhiễu không làm đổi trạng thái.
"""

from __future__ import annotations

from collections import Counter, deque
from dataclasses import dataclass
from pathlib import Path

import cv2
import numpy as np

from . import LIGHT_STATES
from .geometry import Box


@dataclass
class LightDet:
    state: str
    conf: float
    xyxy: Box


@dataclass
class LightReading:
    state: str  # red | yellow | green | off | unknown
    conf: float
    since: float | None  # giây (thời gian video) bắt đầu trạng thái ổn định hiện tại

    def duration(self, t: float) -> float:
        return 0.0 if self.since is None else max(0.0, t - self.since)


@dataclass
class LightDecision:
    """Một quyết định đọc đèn kèm bằng chứng thô để audit timeline."""

    state: str | None
    conf: float
    primary_state: str | None = None
    primary_conf: float = 0.0
    hsv_state: str | None = None
    hsv_conf: float = 0.0
    reason: str = ""


def classify_hsv(crop_bgr: np.ndarray, min_pixels: int = 6) -> LightDet | None:
    """Phân loại màu đèn trong một ảnh cắt quanh cụm đèn bằng ngưỡng HSV."""
    if crop_bgr is None or crop_bgr.size == 0:
        return None
    hsv = cv2.cvtColor(crop_bgr, cv2.COLOR_BGR2HSV)
    h, s, v = hsv[..., 0], hsv[..., 1], hsv[..., 2]
    lit = (v >= 140) & (s >= 70)
    masks = {
        "red": lit & ((h <= 10) | (h >= 165)),
        "yellow": lit & (h >= 11) & (h <= 34),
        "green": lit & (h >= 35) & (h <= 100),
    }
    counts = {name: int(mask.sum()) for name, mask in masks.items()}
    total = sum(counts.values())
    state, top = max(counts.items(), key=lambda kv: kv[1])
    if top < min_pixels or total == 0:
        return None
    height, width = crop_bgr.shape[:2]
    return LightDet(state, top / total, (0.0, 0.0, float(width), float(height)))


def pick_state(detections: list[LightDet], min_conf: float) -> tuple[str | None, float]:
    """Gộp các phát hiện trong ROI thành một trạng thái cho khung hình (tổng độ tin cậy theo lớp)."""
    score: dict[str, float] = {}
    for det in detections:
        if det.conf >= min_conf:
            score[det.state] = score.get(det.state, 0.0) + det.conf
    if not score:
        return None, 0.0
    lit = {k: v for k, v in score.items() if k != "off"}
    pool = lit or score
    state = max(pool, key=pool.get)
    return state, min(1.0, pool[state])


class HsvLightDetector:
    """Baseline không cần huấn luyện: phân loại thẳng trên ROI."""

    def detect(self, frame: np.ndarray, roi_px: tuple[int, int, int, int] | None) -> list[LightDet]:
        x1, y1, x2, y2 = roi_px or (0, 0, frame.shape[1], frame.shape[0])
        det = classify_hsv(frame[y1:y2, x1:x2])
        if det is None:
            return []
        return [LightDet(det.state, det.conf, (float(x1), float(y1), float(x2), float(y2)))]


class YoloLightDetector:
    """Model YOLO phát hiện đèn + trạng thái; ROI được cắt rộng ra và phóng to để đèn nhỏ vẫn rõ."""

    def __init__(self, weights: str | Path, device: str | int | None = None, imgsz: int | None = None, conf: float = 0.1, pad: float = 0.25):
        from ultralytics import YOLO

        self.model = YOLO(str(weights))
        self.names = self.model.names
        trained_imgsz = (getattr(self.model, "overrides", None) or {}).get("imgsz")
        imgsz = imgsz or (trained_imgsz if isinstance(trained_imgsz, int) else 640)  # model đèn học trên crop ~384 px nên phải suy luận cùng kích thước
        self.device, self.imgsz, self.conf, self.pad = device, imgsz, conf, pad
        unknown = [n for n in self.names.values() if n not in LIGHT_STATES]
        if unknown:
            raise ValueError(f"model đèn có lớp không hợp lệ {unknown}; cần {LIGHT_STATES}")

    def detect(self, frame: np.ndarray, roi_px: tuple[int, int, int, int] | None) -> list[LightDet]:
        height, width = frame.shape[:2]
        x1, y1, x2, y2 = roi_px or (0, 0, width, height)
        px, py = int((x2 - x1) * self.pad), int((y2 - y1) * self.pad)
        x1, y1, x2, y2 = max(0, x1 - px), max(0, y1 - py), min(width, x2 + px), min(height, y2 + py)
        crop = frame[y1:y2, x1:x2]
        if crop.size == 0:
            return []
        result = self.model.predict(crop, imgsz=self.imgsz, conf=self.conf, device=self.device, verbose=False)[0]
        detections = []
        for box in result.boxes:
            bx = box.xyxy[0].tolist()
            absolute = (bx[0] + x1, bx[1] + y1, bx[2] + x1, bx[3] + y1)
            # Padding gives context only; a nearby lamp outside this approach's ROI must not vote.
            if roi_px is not None:
                cx, cy = (absolute[0]+absolute[2])/2, (absolute[1]+absolute[3])/2
                if not (roi_px[0] <= cx < roi_px[2] and roi_px[1] <= cy < roi_px[3]):
                    continue
            detections.append(LightDet(self.names[int(box.cls)], float(box.conf), absolute))
        return detections


class HybridLightDetector:
    """YOLO supplies candidates; consult the optional HSV reader on uncertainty or a phase change."""

    def __init__(self, primary, fallback, primary_conf: float, fallback_conf: float = 0.25, trusted_conf: float = 0.25):
        self.primary, self.fallback = primary, fallback
        self.primary_conf, self.fallback_conf = primary_conf, fallback_conf
        self.trusted_conf = max(primary_conf, trusted_conf)

    def detect(self, frame, roi_px):
        # Compatibility for single-frame callers; temporal callers use decide().
        d = self.decide(frame, roi_px)
        return [] if d.state is None else [LightDet(d.state, d.conf, roi_px or (0, 0, 1, 1))]

    def decide(self, frame, roi_px, stable: LightReading | None = None) -> LightDecision:
        detections = self.primary.detect(frame, roi_px)
        fallback = (lambda: self.fallback.detect(frame, roi_px)) if self.fallback is not None else None
        return self.from_detections(detections, fallback, stable)

    def from_detections(self, detections, fallback, stable: LightReading | None = None) -> LightDecision:
        """Also used to score cached detector outputs without inferring twice."""
        primary, score = pick_state(detections, self.primary_conf)
        stable_state = stable.state if stable and stable.state != "unknown" else None
        change = stable_state is not None and primary != stable_state
        # Multiple small boxes must not turn a collection of weak predictions into a trusted switch.
        trusted = primary is not None and any(d.state == primary and d.conf >= self.trusted_conf for d in detections)
        hsv, purity = None, 0.0
        if fallback is not None and (not trusted or change):
            hsv, purity = pick_state(fallback(), self.fallback_conf)

        if hsv and (primary is None or hsv == primary or (not trusted and hsv == stable_state)):
            state, conf = hsv, purity
            reason = "hsv_agrees_with_primary" if hsv == primary else "hsv_fallback_uncertain_primary"
        elif hsv and primary != hsv:
            state, conf, reason = None, 0.0, "source_conflict"
        elif primary is not None and (not change or trusted):
            state, conf, reason = primary, score, "primary"
        else:
            state, conf = None, 0.0
            reason = "weak_phase_change" if primary else "no_detection"
        return LightDecision(state, conf, primary, score, hsv, purity, reason)


def observe_light(detector, frame, roi, stable, min_conf):
    if isinstance(detector, HybridLightDetector):
        return detector.decide(frame, roi, stable)
    state, conf = pick_state(detector.detect(frame, roi), min_conf)
    if isinstance(detector, HsvLightDetector):
        return LightDecision(state, conf, hsv_state=state, hsv_conf=conf, reason="hsv_only")
    return LightDecision(state, conf, state, conf, reason="primary")


class CrossingSignalGate:
    """Keep the display smooth; do not issue a ticket on a disputed previous phase."""

    def __init__(self):
        self.disputed = False

    def reading(self, stable: LightReading, decision: LightDecision) -> LightReading:
        if decision.reason in ("source_conflict", "weak_phase_change"):
            self.disputed = True
        elif decision.state is not None:
            self.disputed = decision.state != stable.state
        # A skipped inference or brief dropout is not a vote to resolve a dispute.
        return LightReading("unknown", 0.0, None) if self.disputed else stable


class LightEstimator:
    """Bỏ phiếu theo cửa sổ trượt; chỉ đổi trạng thái khi đủ `stable_frames` phiếu."""

    def __init__(self, stable_frames: int = 3, window: int = 7, max_missing_s: float = 3.0):
        self.stable_frames, self.max_missing_s = stable_frames, max_missing_s
        self._hist: deque[tuple[float, str | None, float]] = deque(maxlen=window)
        self._state, self._since, self._conf = "unknown", None, 0.0
        self._last_seen: float | None = None

    def reading(self, t: float | None = None) -> LightReading:
        if t is not None and self._last_seen is not None and t - self._last_seen > self.max_missing_s:
            return self.reset()
        return LightReading(self._state, self._conf, self._since)

    def reset(self):
        self._hist.clear()
        self._state, self._since, self._conf, self._last_seen = "unknown", None, 0.0, None
        return self.reading()

    def update(self, t: float, frame_state: str | None, conf: float = 0.0) -> LightReading:
        self.reading(t)
        self._hist.append((t, frame_state, conf))
        if frame_state is not None:
            self._last_seen = t
            votes = Counter(s for _, s, _ in self._hist if s is not None)
            top, count = votes.most_common(1)[0]
            if top == frame_state and top != self._state and count >= self.stable_frames:
                since = t
                for ts, state, _ in reversed(self._hist):
                    if state is None:
                        continue
                    if state != top:
                        break
                    since = ts
                self._state, self._since = top, since
            recent = [c for _, s, c in self._hist if s == self._state]
            if recent:
                self._conf = float(np.mean(recent))
        elif self._state != "unknown" and (self._last_seen is None or t - self._last_seen > self.max_missing_s):
            self._state, self._since, self._conf = "unknown", t, 0.0
        return self.reading()


def sample_signal(estimator, detector, frame, roi, t, min_conf, *, due):
    """Update one live ROI, including loss of the image between scheduled inferences."""
    crop = frame[roi[1]:roi[3], roi[0]:roi[2]]
    if not crop.size or all(int(np.ptp(crop[...,c])) == 0 for c in range(3)):
        # A uniform replacement tile (even solid red) contains no observable lamp.
        return estimator.reset(), LightDecision(None, 0.0, reason="unobservable_roi")
    previous = estimator.reading(t)
    if not due:
        return previous, LightDecision(None, 0.0, reason="not_sampled")
    decision = observe_light(detector, frame, roi, previous, min_conf)
    return estimator.update(t, decision.state, decision.conf), decision
