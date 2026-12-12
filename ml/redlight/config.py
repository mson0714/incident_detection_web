"""Cấu hình theo từng camera: vạch dừng, vùng đèn tín hiệu và các luật vi phạm.

Mọi toạ độ trong YAML đều được chuẩn hoá về 0..1 (x theo chiều rộng, y theo chiều cao)
nên cùng một file cấu hình dùng được cho nhiều độ phân giải.
"""

from __future__ import annotations

import math
import re
from dataclasses import dataclass, field
from pathlib import Path

import yaml

from . import LIGHT_STATES, VEHICLE_CLASSES
from .geometry import Point, signed_distance

# camera_id và id của approach nằm trong event_id và tên tệp ảnh bằng chứng, nên phải an toàn làm tên tệp
# và qua được kiểm tra tên của endpoint /evidence (service.SAFE_NAME dùng lại đúng biểu thức này)
SAFE_ID = re.compile(r"[A-Za-z0-9_][A-Za-z0-9._-]*\Z")


def _safe_id(value, what: str) -> str:
    text = str(value)
    if not SAFE_ID.match(text):
        raise ValueError(f"{what} {text!r} chỉ được gồm chữ không dấu, số, '_', '-', '.' (không bắt đầu bằng '.' hay '-'): nó nằm trong event_id và tên tệp ảnh bằng chứng")
    return text


def _point(value, name: str) -> Point:
    x, y = float(value[0]), float(value[1])
    if not (0.0 <= x <= 1.0 and 0.0 <= y <= 1.0):
        raise ValueError(f"{name}: toạ độ phải chuẩn hoá trong 0..1, nhận được {value}")
    return (x, y)


@dataclass
class ApproachConfig:
    """Một hướng tiến vào nút giao: một vạch dừng + đèn điều khiển hướng đó."""

    id: str
    stop_line: tuple[Point, Point]
    before_point: Point  # điểm bất kỳ nằm phía xe tiến tới (chưa qua vạch)
    light_roi: tuple[float, float, float, float] | None = None
    light_state: str | None = None  # ép trạng thái cố định để test, vd "red"
    light_schedule: list[tuple[float, float, str]] = field(default_factory=list)  # (t_start, t_end, state) mô phỏng dòng thời gian đèn
    ignore_polygons: list[list[Point]] = field(default_factory=list)
    approach_polygon: list[Point] | None = None  # vùng nhận xe của approach; alias YAML: entry_zone

    @property
    def direction(self) -> str:
        return "positive_to_negative" if signed_distance(self.before_point, *self.stop_line) > 0 else "negative_to_positive"

    @classmethod
    def from_dict(cls, data: dict, default_light_roi: tuple[float, float, float, float] | None = None) -> "ApproachConfig":
        line = data["stop_line"]
        if len(line) != 2:
            raise ValueError("stop_line cần đúng 2 điểm")
        roi = data.get("light_roi", default_light_roi)
        if roi == "shared":
            roi = default_light_roi
        if roi is not None:
            roi = tuple(float(v) for v in roi)
            if len(roi) != 4 or not all(0.0 <= v <= 1.0 for v in roi) or roi[0] >= roi[2] or roi[1] >= roi[3]:
                raise ValueError(f"light_roi không hợp lệ: {roi}")
        state = data.get("light_state")
        if state is not None and state not in LIGHT_STATES:
            raise ValueError(f"light_state phải thuộc {LIGHT_STATES}")
        schedule = []
        for item in data.get("light_schedule", []):
            t0, t1, s = float(item["t_start"]), float(item["t_end"]), item["state"]
            if not t0 < t1 or s not in LIGHT_STATES:
                raise ValueError(f"light_schedule không hợp lệ: {item}")
            schedule.append((t0, t1, s))
        schedule.sort()
        if roi is None and state is None and not schedule:
            raise ValueError(f"approach {data.get('id')}: cần light_roi, light_state hoặc light_schedule")
        polygon_raw = data.get("approach_polygon", data.get("entry_zone"))
        polygon = None
        if polygon_raw is not None:
            if len(polygon_raw) < 3:
                raise ValueError("approach_polygon/entry_zone cần ít nhất 3 điểm")
            polygon = [_point(p, "approach_polygon") for p in polygon_raw]
        line = tuple(_point(p, "stop_line") for p in line)
        before = _point(data["before_point"], "before_point")
        if abs(signed_distance(before, *line)) < 1e-8:
            raise ValueError("vạch dài bằng 0 hoặc before_point nằm trên vạch")
        if polygon and abs(sum(x*v - y*u for (x,y),(u,v) in zip(polygon, polygon[1:] + polygon[:1]))) < 1e-8:
            raise ValueError("approach_polygon không có diện tích")
        approach = cls(
            id=_safe_id(data["id"], "id của approach"),
            stop_line=line,
            before_point=before,
            light_roi=roi,
            light_state=state,
            light_schedule=schedule,
            ignore_polygons=[[_point(p, "ignore_polygon") for p in poly] for poly in data.get("ignore_polygons", [])],
            approach_polygon=polygon,
        )
        if data.get("direction", approach.direction) != approach.direction:
            raise ValueError("direction không khớp với before_point")
        return approach

    def scheduled_reading(self, t: float):
        """Trạng thái đèn theo lịch tại thời điểm t (giây), hoặc 'unknown' nếu t nằm ngoài mọi khoảng."""
        from .light import LightReading

        for t0, t1, state in self.light_schedule:
            if t0 <= t < t1:
                return LightReading(state, 1.0, t0)
        return LightReading("unknown", 0.0, None)


@dataclass
class RuleConfig:
    red_grace_s: float = 0.0  # đèn phải đỏ liên tục ít nhất N giây tại lúc vượt vạch
    count_yellow: bool = False  # coi vượt vạch lúc đèn vàng là vi phạm
    min_track_frames: int = 6  # track phải có ít nhất N quan sát mới được xét
    min_before_frames: int = 3  # số khung phải ở phía trước vạch trước khi vượt
    cross_margin: float = 0.004  # trễ chống rung quanh vạch, theo tỉ lệ đường chéo khung hình
    span_tolerance: float = 0.05  # dung sai theo chiều dọc vạch (tỉ lệ độ dài đoạn)
    dedupe_window_s: float = 0.25  # cửa sổ gộp hai track có thể là cùng một xe
    dedupe_iou: float = 0.75  # IoU rất cao mới đủ mạnh để gộp xe gần nhau
    dedupe_distance: float = 0.01  # hoặc bottom-center gần (tỉ lệ đường chéo ảnh)
    report_classes: tuple[str, ...] = VEHICLE_CLASSES

    @classmethod
    def from_dict(cls, data: dict | None) -> "RuleConfig":
        data = dict(data or {})
        if "report_classes" in data:
            data["report_classes"] = tuple(data["report_classes"])
        for name in ("dedupe_window_s", "dedupe_iou", "dedupe_distance"):
            if name in data and (type(data[name]) not in (int, float) or not math.isfinite(data[name]) or data[name] < 0):
                raise ValueError(f"{name} phải là số không âm")
        if "dedupe_iou" in data and not 0 < data["dedupe_iou"] <= 1:
            raise ValueError("dedupe_iou phải trong 0..1")
        return cls(**data)


@dataclass
class LightConfig:
    conf: float = 0.1  # ngưỡng tin cậy phát hiện đèn; chọn trên tập val (accuracy 94,1% ở 0,1 so với 90,4% ở 0,25, báo đỏ nhầm không tăng), xem docs/BAO_CAO.md mục 5
    infer_every: int = 2  # chạy detector đèn mỗi N khung
    stable_frames: int = 3  # số quan sát liên tiếp để đổi trạng thái
    window: int = 7  # cửa sổ bỏ phiếu
    max_missing_s: float = 3.0  # quá thời gian này không thấy đèn -> unknown
    imgsz: int | None = None  # None = dùng đúng kích thước lúc huấn luyện model đèn (ghi trong checkpoint)
    hsv_fallback: bool = False
    trusted_conf: float = 0.25  # confirmation threshold, separate from detector admission
    @classmethod
    def from_dict(cls, data: dict | None) -> "LightConfig":
        cfg = cls(**dict(data or {}))
        if not 0 <= cfg.trusted_conf <= 1:
            raise ValueError("trusted_conf phải trong 0..1")
        return cfg


def resolve_vehicle_imgsz(explicit: int | None, camera_value: int | None, trained: object) -> int:
    """Cỡ ảnh đưa vào model xe. Ưu tiên: tham số gọi hàm / `--imgsz` > `vehicle_imgsz` của camera > cỡ lúc huấn luyện (ghi trong checkpoint) > 640."""
    for value in (explicit, camera_value, trained):
        if isinstance(value, int) and not isinstance(value, bool) and value > 0:
            return value
    return 640


def _resolve_vehicle_number(explicit, camera_value, default: float, name: str, *, minimum: float, maximum: float) -> float:
    """Resolve one inference number while keeping invalid overrides out of YOLO."""
    for value in (explicit, camera_value, default):
        if value is None:
            continue
        if isinstance(value, bool) or not isinstance(value, (int, float)) or not math.isfinite(float(value)):
            raise ValueError(f"{name} phải là số hữu hạn, nhận được {value!r}")
        number = float(value)
        if not minimum <= number <= maximum:
            raise ValueError(f"{name} phải trong {minimum}..{maximum}, nhận được {value!r}")
        return number
    raise AssertionError(f"{name} không có giá trị mặc định")


def resolve_vehicle_conf(explicit: float | None, camera_value: float | None, default: float = 0.3) -> float:
    """Confidence của model xe: CLI > YAML camera > mặc định."""
    return _resolve_vehicle_number(explicit, camera_value, default, "vehicle_conf", minimum=0.0, maximum=1.0)


def resolve_vehicle_iou(explicit: float | None, camera_value: float | None, default: float = 0.6) -> float:
    """IoU NMS của model xe: CLI > YAML camera > mặc định."""
    return _resolve_vehicle_number(explicit, camera_value, default, "vehicle_iou", minimum=1e-9, maximum=1.0)


def resolve_vehicle_tracker(explicit: str | None, camera_value: str | None, default: str = "bytetrack.yaml") -> str:
    """Tracker YAML: CLI > YAML camera > mặc định; không cho chuỗi rỗng."""
    for value in (explicit, camera_value, default):
        if value is None:
            continue
        tracker = str(value).strip()
        if tracker:
            return tracker
        raise ValueError("vehicle_tracker không được rỗng")
    raise AssertionError("vehicle_tracker không có giá trị mặc định")


@dataclass
class CameraConfig:
    camera_id: str
    approaches: list[ApproachConfig]
    rules: RuleConfig = field(default_factory=RuleConfig)
    light: LightConfig = field(default_factory=LightConfig)
    name: str = ""
    # Inactive configs remain available for historical evaluation but are not exposed by the service.
    active: bool = True
    vehicle_imgsz: int | None = None  # cỡ ảnh cho model xe riêng của camera này; None = cỡ lúc huấn luyện (camera 1080p có xe nhỏ ở xa nên dùng 960)
    vehicle_conf: float | None = None  # ngưỡng model xe theo camera; CLI có thể ghi đè
    vehicle_iou: float | None = None  # IoU NMS theo camera; CLI có thể ghi đè
    vehicle_tracker: str | None = None  # tracker YAML theo camera; CLI có thể ghi đè
    common_light_roi: tuple[float, float, float, float] | None = None  # ROI dùng chung khi các approach cùng pha đèn

    @classmethod
    def from_dict(cls, data: dict) -> "CameraConfig":
        common_roi = data.get("common_light_roi", data.get("light_roi"))
        if common_roi is not None:
            common_roi = tuple(float(v) for v in common_roi)
            if len(common_roi) != 4 or not all(0.0 <= v <= 1.0 for v in common_roi) or common_roi[0] >= common_roi[2] or common_roi[1] >= common_roi[3]:
                raise ValueError(f"common_light_roi/light_roi không hợp lệ: {common_roi}")
        approaches = [ApproachConfig.from_dict(a, common_roi) for a in data["approaches"]]
        if not approaches:
            raise ValueError("cần ít nhất một approach")
        ids = [a.id for a in approaches]
        if len(set(ids)) != len(ids):
            raise ValueError("id của approach phải duy nhất")
        imgsz = data.get("vehicle_imgsz")
        if imgsz is not None:
            if isinstance(imgsz, bool) or not isinstance(imgsz, int) or not 32 <= imgsz <= 4096:
                raise ValueError(f"vehicle_imgsz phải là số nguyên trong 32..4096, nhận được {imgsz!r}")
        vehicle_conf = data.get("vehicle_conf")
        if vehicle_conf is not None:
            _resolve_vehicle_number(vehicle_conf, None, 0.3, "vehicle_conf", minimum=0.0, maximum=1.0)
        vehicle_iou = data.get("vehicle_iou")
        if vehicle_iou is not None:
            _resolve_vehicle_number(vehicle_iou, None, 0.6, "vehicle_iou", minimum=1e-9, maximum=1.0)
        vehicle_tracker = data.get("vehicle_tracker")
        if vehicle_tracker is not None and not str(vehicle_tracker).strip():
            raise ValueError("vehicle_tracker không được rỗng")
        active = data.get("active", True)
        if not isinstance(active, bool):
            raise ValueError(f"active phải là boolean, nhận được {active!r}")
        return cls(
            camera_id=_safe_id(data["camera_id"], "camera_id"),
            name=str(data.get("name", "")),
            active=active,
            approaches=approaches,
            rules=RuleConfig.from_dict(data.get("rules")),
            light=LightConfig.from_dict(data.get("light")),
            vehicle_imgsz=imgsz,
            vehicle_conf=float(vehicle_conf) if vehicle_conf is not None else None,
            vehicle_iou=float(vehicle_iou) if vehicle_iou is not None else None,
            vehicle_tracker=str(vehicle_tracker).strip() if vehicle_tracker is not None else None,
            common_light_roi=common_roi,
        )

    @classmethod
    def from_yaml(cls, path: str | Path) -> "CameraConfig":
        with open(path, encoding="utf-8") as handle:
            return cls.from_dict(yaml.safe_load(handle))
