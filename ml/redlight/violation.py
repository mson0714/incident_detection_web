"""Máy trạng thái phát hiện phương tiện vượt vạch dừng khi đèn đỏ.

Quy tắc (theo từng cặp approach x track):
  1. Điểm tiếp xúc mặt đường = giữa cạnh dưới bbox.
  2. Khoảng cách có dấu tới vạch (dương = phía xe tiến tới); dùng trễ `cross_margin` chống rung.
  3. Vượt vạch = chuyển từ phía trước (> +margin) sang phía sau (< -margin), điểm chiếu nằm trong đoạn vạch.
  4. Vi phạm nếu tại thời điểm vượt đèn của approach đó đang ĐỎ ổn định (>= red_grace_s),
     track đủ dài, đã ở phía trước vạch ít nhất `min_before_frames` khung và không nằm trong vùng bỏ qua.
Xe đã qua vạch trước khi đèn đỏ, hoặc đèn chưa xác định (unknown), không bị tính vi phạm (ưu tiên giảm báo nhầm).
"""

from __future__ import annotations

import math
from dataclasses import asdict, dataclass

from .config import CameraConfig
from .geometry import Box, Point, bottom_center, iou, point_in_polygon, project_t, signed_distance
from .light import LightReading


@dataclass
class TrackObs:
    track_id: int
    cls: str
    conf: float
    xyxy: Box


@dataclass
class ViolationEvent:
    camera_id: str
    approach_id: str
    track_id: int
    vehicle_class: str
    frame_idx: int
    t: float  # giây trong video
    light_state: str
    red_duration_s: float
    light_conf: float
    vehicle_conf: float
    bbox: list[float]
    point: list[float]

    @property
    def event_id(self) -> str:
        return f"{self.camera_id}-{self.approach_id}-{self.track_id}-{self.frame_idx}"

    def to_dict(self) -> dict:
        data = asdict(self)
        data["event_id"] = self.event_id
        data["type"] = "red_light_violation"
        return data


class _Mem:
    __slots__ = ("n_obs", "side", "before_frames", "crossed", "last_frame", "conf_sum",
                 "prev_dist", "prev_t", "contact_phase")

    def __init__(self) -> None:
        self.n_obs = 0
        self.side = 0  # +1 phía trước vạch, -1 phía sau, 0 chưa rõ
        self.before_frames = 0
        self.crossed = False
        self.last_frame = 0
        self.conf_sum = 0.0
        self.prev_dist = self.prev_t = self.contact_phase = None


class ViolationEngine:
    def __init__(self, camera: CameraConfig, frame_size: tuple[int, int], fps: float, *, dedupe: bool = True):
        self.dedupe = dedupe
        width, height = frame_size
        self.camera_id = camera.camera_id
        self.rules = camera.rules
        self.frame_diagonal = math.hypot(width, height)
        self.margin = camera.rules.cross_margin * math.hypot(width, height)
        self.stale_after = int(max(30, 3 * fps))
        self._approaches: dict[str, tuple[Point, Point, float, list[list[Point]], list[Point] | None]] = {}
        for ap in camera.approaches:
            a = (ap.stop_line[0][0] * width, ap.stop_line[0][1] * height)
            b = (ap.stop_line[1][0] * width, ap.stop_line[1][1] * height)
            before = (ap.before_point[0] * width, ap.before_point[1] * height)
            sign = 1.0 if signed_distance(before, a, b) > 0 else -1.0
            polygons = [[(x * width, y * height) for x, y in poly] for poly in ap.ignore_polygons]
            entry = [(x * width, y * height) for x, y in ap.approach_polygon] if ap.approach_polygon else None
            self._approaches[ap.id] = (a, b, sign, polygons, entry)
        self._mem: dict[tuple[str, int], _Mem] = {}
        self.violators: set[tuple[str, int]] = set()
        self.events: list[ViolationEvent] = []
        self.dedupe_dropped = 0

    def reset_tracks(self) -> None:
        """Drop temporal track state after a stream reconnect, keeping audit history."""
        self._mem.clear()
        self._current_boxes = {}
        self.violators.clear()

    def update(self, frame_idx: int, t: float, tracks: list[TrackObs], lights: dict[str, LightReading]) -> list[ViolationEvent]:
        new_events: list[ViolationEvent] = []
        rules = self.rules
        self._current_boxes = {obs.track_id: obs.xyxy for obs in tracks}
        for obs in tracks:
            if obs.cls not in rules.report_classes:
                continue
            point = bottom_center(obs.xyxy)
            for ap_id, (a, b, sign, polygons, entry) in self._approaches.items():
                key = (ap_id, obs.track_id)
                if entry is not None and not point_in_polygon(point, entry):
                    if key in self._mem and not self._mem[key].crossed:
                        del self._mem[key]  # never bridge a before/after transition across another approach
                    continue
                if key in self._mem and frame_idx - self._mem[key].last_frame > self.stale_after:
                    del self._mem[key]
                mem = self._mem.setdefault(key, _Mem())
                mem.n_obs += 1
                mem.last_frame = frame_idx
                mem.conf_sum += obs.conf
                if not (-rules.span_tolerance <= project_t(point, a, b) <= 1.0 + rules.span_tolerance):
                    # Leaving the end of the finite stop bar breaks the crossing trajectory.
                    mem.side, mem.before_frames, mem.prev_dist, mem.contact_phase = 0, 0, None, None
                    continue
                dist = sign * signed_distance(point, a, b)
                reading = lights.get(ap_id)
                if dist > 0:
                    mem.contact_phase = None
                elif mem.prev_dist is not None and mem.prev_dist > 0 and mem.side == 1:
                    # Hysteresis confirms a crossing later than physical contact. A new
                    # red during that interval cannot retroactively make it a violation.
                    contact_t = mem.prev_t + (t - mem.prev_t) * mem.prev_dist / (mem.prev_dist - dist)
                    mem.contact_phase = (reading.state if reading and reading.since is not None
                                         and reading.since + rules.red_grace_s <= contact_t + 1e-9 else None)
                if mem.contact_phase is not None and (reading is None or reading.state != mem.contact_phase):
                    mem.contact_phase = None
                mem.prev_dist, mem.prev_t = dist, t
                if dist > self.margin:
                    if mem.side != 1:
                        mem.before_frames = 0
                    mem.side = 1
                    mem.before_frames += 1
                elif dist < -self.margin:
                    if mem.side == 1 and not mem.crossed:
                        mem.crossed = True
                        event = (self._evaluate_crossing(ap_id, obs, mem, point, polygons, frame_idx, t, reading)
                                 if reading and reading.state == mem.contact_phase else None)
                        if event is not None:
                            accepted = self._register_event(event)
                            if accepted is not None:
                                new_events.append(accepted)
                    mem.side = -1
        self._prune(frame_idx)
        return new_events

    def _register_event(self, event: ViolationEvent) -> ViolationEvent | None:
        """Gộp track trùng sau crossing nhưng giữ xe chạy song song."""
        window = self.rules.dedupe_window_s
        for old in reversed(self.events) if self.dedupe and window > 0 else ():
            if event.t - old.t > window + 1e-9:
                break  # chronological stream; no per-crossing scan of the whole video
            if old.approach_id != event.approach_id or old.frame_idx == event.frame_idx:
                continue
            # A classifier can flip class between adjacent frames under occlusion;
            # timing and geometry are stronger duplicate evidence than the label.
            # Distinct boxes simultaneously visible at the second crossing
            # are evidence against a duplicate, even on the same strip of road.
            other = self._current_boxes.get(old.track_id)
            if other is not None and iou(other, event.bbox) == 0:
                continue
            # Bound image-level distance by the footprint of the smaller object.
            size = min(min(e.bbox[2] - e.bbox[0], e.bbox[3] - e.bbox[1]) for e in (event, old))
            near = math.dist(old.point, event.point) <= min(self.rules.dedupe_distance * self.frame_diagonal, 0.2 * size)
            if not near and iou(old.bbox, event.bbox) < self.rules.dedupe_iou:
                continue
            self.dedupe_dropped += 1
            return None  # first event already published; never replace its evidence
        self.events.append(event)
        self.violators.add((event.approach_id, event.track_id))
        return event

    def _evaluate_crossing(self, ap_id, obs, mem, point, polygons, frame_idx, t, light):
        rules = self.rules
        if light is None or light.state == "unknown":
            return None
        is_red = light.state == "red" or (rules.count_yellow and light.state == "yellow")
        if not is_red or light.duration(t) < rules.red_grace_s:
            return None
        if mem.n_obs < rules.min_track_frames or mem.before_frames < rules.min_before_frames:
            return None
        if any(point_in_polygon(point, poly) for poly in polygons):
            return None
        return ViolationEvent(
            camera_id=self.camera_id,
            approach_id=ap_id,
            track_id=obs.track_id,
            vehicle_class=obs.cls,
            frame_idx=frame_idx,
            t=round(t, 3),
            light_state=light.state,
            red_duration_s=round(light.duration(t), 3),
            light_conf=round(light.conf, 3),
            vehicle_conf=round(mem.conf_sum / max(1, mem.n_obs), 3),
            bbox=[round(v, 1) for v in obs.xyxy],
            point=[round(point[0], 1), round(point[1], 1)],
        )

    def _prune(self, frame_idx: int) -> None:
        if frame_idx % 60:
            return
        stale = [k for k, m in self._mem.items() if frame_idx - m.last_frame > self.stale_after]
        for key in stale:
            del self._mem[key]
