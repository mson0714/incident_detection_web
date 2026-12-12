"""Pipeline video -> sự kiện vượt đèn đỏ (YOLO + ByteTrack + trạng thái đèn + vạch dừng)."""

from __future__ import annotations

import csv
import hashlib
import json
import os
import shutil
import subprocess
import time
from pathlib import Path

import cv2
import numpy as np

from .config import (CameraConfig, resolve_vehicle_conf, resolve_vehicle_imgsz,
                     resolve_vehicle_iou, resolve_vehicle_tracker)
from .light import CrossingSignalGate, HsvLightDetector, HybridLightDetector, LightDecision, LightEstimator, LightReading, YoloLightDetector, sample_signal
from .violation import TrackObs, ViolationEngine, ViolationEvent

LIGHT_COLORS = {
    "red": (0, 0, 255),
    "yellow": (0, 215, 255),
    "green": (0, 200, 0),
    "off": (128, 128, 128),
    "unknown": (170, 170, 170),
}


class TrackBoxSmoother:
    """Stabilize only the displayed box; crossing logic continues to use raw tracker boxes."""

    def __init__(self, alpha: float = 0.65, max_jump_ratio: float = 0.45):
        if not 0.0 < alpha <= 1.0:
            raise ValueError("box smoothing alpha must be in (0, 1]")
        if max_jump_ratio <= 0:
            raise ValueError("box smoothing max jump must be positive")
        self.alpha = float(alpha)
        self.max_jump_ratio = float(max_jump_ratio)
        self._previous: dict[tuple[int, str], tuple[np.ndarray, int]] = {}

    @staticmethod
    def _state(box) -> np.ndarray:
        x1, y1, x2, y2 = map(float, box)
        return np.array([(x1 + x2) / 2, (y1 + y2) / 2, max(1.0, x2 - x1), max(1.0, y2 - y1)])

    @staticmethod
    def _box(state: np.ndarray) -> tuple[float, float, float, float]:
        cx, cy, width, height = state
        return (float(cx - width / 2), float(cy - height / 2),
                float(cx + width / 2), float(cy + height / 2))

    def update(self, observations: list[TrackObs], frame_idx: int) -> list[TrackObs]:
        current: dict[tuple[int, str], tuple[np.ndarray, int]] = {}
        output: list[TrackObs] = []
        for obs in observations:
            key = (obs.track_id, obs.cls)
            raw = self._state(obs.xyxy)
            previous = self._previous.get(key)
            smoothed = raw
            if previous is not None:
                old, old_frame = previous
                gap = frame_idx - old_frame
                jump = float(np.linalg.norm(raw[:2] - old[:2]))
                scale = max(old[2], old[3], raw[2], raw[3])
                if gap <= 2 and jump <= self.max_jump_ratio * scale:
                    smoothed = self.alpha * raw + (1.0 - self.alpha) * old
            current[key] = (smoothed, frame_idx)
            output.append(TrackObs(obs.track_id, obs.cls, obs.conf, self._box(smoothed)))
        # Do not retain an old box through a long occlusion or an ID reuse.
        self._previous = current
        return output


def find_ffmpeg() -> str | None:
    env = os.environ.get("FFMPEG_BIN")
    if env and Path(env).exists():
        return env
    exe = shutil.which("ffmpeg")
    if exe:
        return exe
    guess = Path(r"D:\tools\ffmpeg-8.0-full_build\bin\ffmpeg.exe")
    return str(guess) if guess.exists() else None


class VideoSink:
    """Ghi MP4 H.264 (phát được trên trình duyệt) qua ffmpeg; dự phòng bằng OpenCV mp4v."""

    def __init__(self, path: Path, size: tuple[int, int], fps: float):
        self.path = Path(path)
        self.path.parent.mkdir(parents=True, exist_ok=True)
        width, height = size
        ffmpeg = find_ffmpeg()
        self.proc = self.writer = None
        if ffmpeg:
            cmd = [
                ffmpeg, "-y", "-loglevel", "error", "-f", "rawvideo", "-pix_fmt", "bgr24",
                "-s", f"{width}x{height}", "-r", f"{fps:.3f}", "-i", "-", "-an",
                "-vf", "pad=ceil(iw/2)*2:ceil(ih/2)*2", "-c:v", "libx264", "-preset", "veryfast",
                "-crf", "23", "-pix_fmt", "yuv420p", "-movflags", "+faststart", str(self.path),
            ]
            self.proc = subprocess.Popen(cmd, stdin=subprocess.PIPE)
        else:
            self.writer = cv2.VideoWriter(str(self.path), cv2.VideoWriter_fourcc(*"mp4v"), fps, (width, height))

    def write(self, frame: np.ndarray) -> None:
        if self.proc is not None:
            self.proc.stdin.write(np.ascontiguousarray(frame).tobytes())
        else:
            self.writer.write(frame)

    def close(self) -> None:
        if self.proc is not None:
            self.proc.stdin.close()
            self.proc.wait()
        elif self.writer is not None:
            self.writer.release()


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with open(path, "rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest()


def approach_geometry(camera: CameraConfig, size: tuple[int, int]) -> dict:
    """Đổi toạ độ chuẩn hoá của từng approach sang pixel."""
    width, height = size
    geom = {}
    for ap in camera.approaches:
        a = (int(ap.stop_line[0][0] * width), int(ap.stop_line[0][1] * height))
        b = (int(ap.stop_line[1][0] * width), int(ap.stop_line[1][1] * height))
        roi = None
        if ap.light_roi is not None:
            x1, y1, x2, y2 = ap.light_roi
            roi = (int(x1 * width), int(y1 * height), int(x2 * width), int(y2 * height))
        before = (int(ap.before_point[0] * width), int(ap.before_point[1] * height))
        polygon = None
        if ap.approach_polygon:
            polygon = [(int(x * width), int(y * height)) for x, y in ap.approach_polygon]
        geom[ap.id] = {"a": a, "b": b, "before": before, "polygon": polygon, "roi": roi}
    return geom


def geometry_warnings(camera: CameraConfig) -> list[str]:
    """Cảnh báo hình học để người cấu hình sửa trước khi chạy video."""
    warnings: list[str] = []
    for ap in camera.approaches:
        ax, ay = ap.stop_line[0]
        bx, by = ap.stop_line[1]
        length = float(np.hypot(bx - ax, by - ay))
        if length > 0.85:
            warnings.append(f"{ap.id}: long stop line; check neighbouring traffic")
    masks = {}
    for ap in camera.approaches:
        if ap.approach_polygon:
            # Preview only. Fill the actual (possibly concave) zones, not their bounding boxes.
            mask = np.zeros((512,512), np.uint8)
            cv2.fillPoly(mask, [np.int32(np.asarray(ap.approach_polygon)*511)], 1)
            for other, previous in masks.items():
                if cv2.countNonZero(cv2.erode(mask & previous, np.ones((3,3),np.uint8))):
                    warnings.append(f"{other}/{ap.id}: overlapping approach zones")
            masks[ap.id] = mask
    return warnings


def draw_overlay(frame, geom, readings, observations, violators, n_violations, t, warnings=None) -> np.ndarray:
    canvas = frame.copy()
    scale = max(0.5, frame.shape[1] / 1280.0)
    thick = max(1, int(round(2 * scale)))
    for ap_id, g in geom.items():
        reading = readings.get(ap_id)
        state = reading.state if reading else "unknown"
        color = LIGHT_COLORS[state]
        cv2.line(canvas, g["a"], g["b"], color, thick + 1)
        cv2.circle(canvas, g["before"], max(4, thick * 3), (255, 128, 0), -1)
        midpoint = ((g["a"][0] + g["b"][0]) // 2, (g["a"][1] + g["b"][1]) // 2)
        cv2.arrowedLine(canvas, g["before"], midpoint, (255, 128, 0), thick, tipLength=0.18)
        if g.get("polygon"):
            cv2.polylines(canvas, [np.asarray(g["polygon"], dtype=np.int32)], True, (255, 128, 0), thick)
        if g["roi"] is not None:
            cv2.rectangle(canvas, g["roi"][:2], g["roi"][2:], color, thick)
        label = f"{ap_id}: {state.upper()}"
        if reading and reading.since is not None and state != "unknown":
            label += f" {reading.duration(t):.1f}s"
        anchor = g["a"]  # keep each approach label beside its line, including shared ROIs
        cv2.putText(canvas, label, (anchor[0], max(14, anchor[1] - 6)), cv2.FONT_HERSHEY_SIMPLEX, 0.5 * scale, color, thick)
    for obs in observations:
        x1, y1, x2, y2 = (int(v) for v in obs.xyxy)
        bad = any((ap_id, obs.track_id) in violators for ap_id in geom)
        color = (0, 0, 255) if bad else (0, 200, 0)
        cv2.rectangle(canvas, (x1, y1), (x2, y2), color, thick + (1 if bad else 0))
        text = f"{obs.cls} #{obs.track_id}" + (" VIOLATION" if bad else "")
        cv2.putText(canvas, text, (x1, max(12, y1 - 4)), cv2.FONT_HERSHEY_SIMPLEX, 0.45 * scale, color, max(1, thick - 1))
    if warnings:
        cv2.rectangle(canvas, (0, 30), (min(frame.shape[1] - 1, 900), 30 + 25 * len(warnings)), (20, 20, 20), -1)
        for i, warning in enumerate(warnings):
            cv2.putText(canvas, "WARN: " + warning, (8, 52 + i * 22), cv2.FONT_HERSHEY_SIMPLEX, 0.48 * scale, (0, 200, 255), max(1, thick - 1))
    cv2.rectangle(canvas, (0, 0), (300, 30), (0, 0, 0), -1)
    cv2.putText(canvas, f"Violations: {n_violations}   t={t:6.1f}s", (8, 21), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (255, 255, 255), 2)
    return canvas


class RedLightPipeline:
    def __init__(
        self,
        camera: CameraConfig,
        vehicle_weights: str | Path,
        light_weights: str | Path | None = None,
        device: str | int | None = None,
        vehicle_imgsz: int | None = None,  # None = `vehicle_imgsz` của camera, rồi đến kích thước lúc huấn luyện (ghi trong checkpoint)
        vehicle_conf: float | None = None,
        vehicle_iou: float | None = None,
        tracker: str | None = None,
    ):
        import torch
        from ultralytics import YOLO

        self.camera = camera
        if device is None:
            device = 0 if torch.cuda.is_available() else "cpu"
        self.device = device
        from ultralytics.cfg import DEFAULT_CFG_DICT

        # ultralytics >= 8.4 đổi `half` thành `quantize`; chọn đúng tên tham số để không bị cảnh báo mỗi khung hình
        fp16 = {"quantize": 16} if "quantize" in DEFAULT_CFG_DICT else {"half": True}
        self.precision_args = fp16 if device != "cpu" else {}
        self.vehicle = YOLO(str(vehicle_weights))
        trained_imgsz = (getattr(self.vehicle, "overrides", None) or {}).get("imgsz")
        vehicle_imgsz = resolve_vehicle_imgsz(vehicle_imgsz, camera.vehicle_imgsz, trained_imgsz)
        vehicle_conf = resolve_vehicle_conf(vehicle_conf, camera.vehicle_conf)
        vehicle_iou = resolve_vehicle_iou(vehicle_iou, camera.vehicle_iou)
        tracker = resolve_vehicle_tracker(tracker, camera.vehicle_tracker)
        wanted = set(camera.rules.report_classes)
        self.class_ids = [i for i, name in self.vehicle.names.items() if name in wanted]
        if not self.class_ids:
            raise ValueError(f"model xe không có lớp nào trong {sorted(wanted)}: {self.vehicle.names}")
        self.vehicle_args = dict(imgsz=vehicle_imgsz, conf=vehicle_conf, iou=vehicle_iou, tracker=tracker, classes=self.class_ids)
        # tham số suy luận ghi vào báo cáo để biết một danh sách sự kiện được tạo ra với cấu hình nào
        self.params = {"vehicle_imgsz": vehicle_imgsz, "vehicle_conf": vehicle_conf, "vehicle_iou": vehicle_iou, "tracker": tracker,
                       "light_conf": camera.light.conf, "light_hsv_fallback": camera.light.hsv_fallback,
                       "dedupe_window_s": camera.rules.dedupe_window_s, "dedupe_iou": camera.rules.dedupe_iou,
                       "dedupe_distance": camera.rules.dedupe_distance}
        self.vehicle_weights, self.light_weights = str(vehicle_weights), str(light_weights) if light_weights else None
        if light_weights:
            primary = YoloLightDetector(light_weights, device, camera.light.imgsz, camera.light.conf)
            self.light_detector = HybridLightDetector(primary, HsvLightDetector() if camera.light.hsv_fallback else None,
                                                     camera.light.conf, trusted_conf=camera.light.trusted_conf)
        else:
            self.light_detector = HsvLightDetector()

    def _tracks(self, frame: np.ndarray) -> list[TrackObs]:
        result = self.vehicle.track(frame, persist=True, device=self.device, verbose=False, **self.precision_args, **self.vehicle_args)[0]
        boxes = result.boxes
        if boxes is None or boxes.id is None or len(boxes) == 0:
            return []
        ids, cls, conf, xyxy = boxes.id.int().tolist(), boxes.cls.int().tolist(), boxes.conf.tolist(), boxes.xyxy.tolist()
        return [TrackObs(i, self.vehicle.names[c], p, tuple(b)) for i, c, p, b in zip(ids, cls, conf, xyxy)]

    def run(self, video: str | Path, out_dir: str | Path, save_video: bool = True, max_frames: int | None = None, start_s: float = 0.0) -> dict:
        video, out = Path(video), Path(out_dir)
        (out / "evidence").mkdir(parents=True, exist_ok=True)
        cap = cv2.VideoCapture(str(video))
        if not cap.isOpened():
            raise FileNotFoundError(f"không mở được video: {video}")
        fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
        size = (int(cap.get(cv2.CAP_PROP_FRAME_WIDTH)), int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT)))
        total = int(cap.get(cv2.CAP_PROP_FRAME_COUNT))
        if start_s > 0:
            cap.set(cv2.CAP_PROP_POS_FRAMES, int(start_s * fps))
        first_frame = int(cap.get(cv2.CAP_PROP_POS_FRAMES))

        cfg = self.camera.light
        engine = ViolationEngine(self.camera, size, fps)
        geom = approach_geometry(self.camera, size)
        scheduled = [ap for ap in self.camera.approaches if ap.light_schedule]
        estimators = {
            ap.id: LightEstimator(cfg.stable_frames, cfg.window, cfg.max_missing_s)
            for ap in self.camera.approaches
            if ap.light_roi is not None and not ap.light_schedule and not ap.light_state
        }
        gates = {ap_id: CrossingSignalGate() for ap_id in estimators}
        fixed = {ap.id: LightReading(ap.light_state, 1.0, 0.0) for ap in self.camera.approaches if ap.light_state and not ap.light_schedule}
        readings: dict[str, LightReading] = dict(fixed)
        sink = VideoSink(out / "annotated.mp4", size, fps) if save_video else None
        self.vehicle.predictor = None  # xoá trạng thái tracker của video trước
        smoother = TrackBoxSmoother()
        timeline = open(out / "light_timeline.csv", "w", newline="", encoding="utf-8")
        writer = csv.writer(timeline)
        writer.writerow(["frame", "t", "approach", "state", "conf", "primary_state", "primary_conf", "hsv_state", "hsv_conf", "decision", "reason", "event_state"])

        started = time.perf_counter()
        events: list[dict] = []
        n_frames = 0
        try:
            while max_frames is None or n_frames < max_frames:
                ok, frame = cap.read()
                if not ok:
                    break
                frame_idx = first_frame + n_frames
                t = frame_idx / fps
                tracks = self._tracks(frame)
                display_tracks = smoother.update(tracks, frame_idx)
                decisions = {}
                for ap in scheduled:
                    readings[ap.id] = ap.scheduled_reading(t)
                    r = readings[ap.id]
                    decisions[ap.id] = LightDecision(r.state, r.conf, reason="schedule")
                for ap_id, r in fixed.items():
                    decisions[ap_id] = LightDecision(r.state, r.conf, reason="fixed")
                for ap_id, estimator in estimators.items():
                    readings[ap_id], decisions[ap_id] = sample_signal(
                        estimator, self.light_detector, frame, geom[ap_id]["roi"], t, cfg.conf,
                        due=n_frames % cfg.infer_every == 0)
                event_readings = dict(readings)
                for ap_id, d in decisions.items():
                    r = readings[ap_id]
                    if ap_id in gates:
                        event_readings[ap_id] = gates[ap_id].reading(r, d)
                    writer.writerow([frame_idx, f"{t:.3f}", ap_id, r.state, f"{r.conf:.3f}",
                                     d.primary_state or "", f"{d.primary_conf:.3f}", d.hsv_state or "",
                                     f"{d.hsv_conf:.3f}", d.state or "unknown", d.reason, event_readings[ap_id].state])
                new_events = engine.update(frame_idx, t, tracks, event_readings)
                need_frame = sink is not None or new_events
                if need_frame:
                    shown = draw_overlay(frame, geom, readings, display_tracks, engine.violators, len(engine.events), t)
                    if sink is not None:
                        sink.write(shown)
                    for event in new_events:
                        events.append(self._save_evidence(out, event, shown, frame))
                n_frames += 1
        finally:
            cap.release()
            timeline.close()
            if sink is not None:
                sink.close()
        elapsed = time.perf_counter() - started
        report = {
            "video": str(video),
            "video_sha256": sha256_file(video),
            "camera_id": self.camera.camera_id,
            "fps": fps,
            "size": list(size),
            "frames_total": total,
            "frames_processed": n_frames,
            "duration_s": round(n_frames / fps, 2),
            "processing": {"seconds": round(elapsed, 2), "fps": round(n_frames / elapsed, 2) if elapsed else None},
            "models": {"vehicle": self.vehicle_weights, "light": self.light_weights or "hsv-baseline"},
            "params": self.params,
            "violations": len(events),
            "dedupe_dropped": engine.dedupe_dropped,
            "events": events,
        }
        with open(out / "events.json", "w", encoding="utf-8") as handle:
            json.dump(report, handle, ensure_ascii=False, indent=2)
        return report

    @staticmethod
    def _save_evidence(out: Path, event: ViolationEvent, shown: np.ndarray, raw: np.ndarray) -> dict:
        path = out / "evidence" / f"{event.event_id}.jpg"
        if not cv2.imwrite(str(path), shown, [cv2.IMWRITE_JPEG_QUALITY, 90]):
            raise OSError(f"không ghi được ảnh bằng chứng {path}")
        data = event.to_dict()
        data["evidence_image"] = f"evidence/{path.name}"
        data["evidence_sha256"] = sha256_file(path)
        return data
