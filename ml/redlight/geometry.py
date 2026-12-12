"""Hình học 2D dùng cho vạch dừng và vùng quan tâm (toạ độ ảnh, y hướng xuống)."""

from __future__ import annotations

import math

Point = tuple[float, float]
Box = tuple[float, float, float, float]


def signed_distance(p: Point, a: Point, b: Point) -> float:
    """Khoảng cách có dấu từ p tới đường thẳng a->b (đơn vị pixel)."""
    dx, dy = b[0] - a[0], b[1] - a[1]
    norm = math.hypot(dx, dy) or 1e-9
    return (dx * (p[1] - a[1]) - dy * (p[0] - a[0])) / norm


def project_t(p: Point, a: Point, b: Point) -> float:
    """Tham số chiếu của p lên đoạn a->b: 0 tại a, 1 tại b."""
    dx, dy = b[0] - a[0], b[1] - a[1]
    d2 = dx * dx + dy * dy or 1e-9
    return ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / d2


def point_in_polygon(p: Point, polygon: list[Point]) -> bool:
    """Ray casting: p có nằm trong đa giác hay không."""
    x, y = p
    inside = False
    n = len(polygon)
    for i in range(n):
        x1, y1 = polygon[i]
        x2, y2 = polygon[(i + 1) % n]
        if (y1 > y) != (y2 > y) and x < (x2 - x1) * (y - y1) / ((y2 - y1) or 1e-9) + x1:
            inside = not inside
    return inside


def iou(a: Box, b: Box) -> float:
    ix1, iy1 = max(a[0], b[0]), max(a[1], b[1])
    ix2, iy2 = min(a[2], b[2]), min(a[3], b[3])
    inter = max(0.0, ix2 - ix1) * max(0.0, iy2 - iy1)
    union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter
    return inter / union if union > 0 else 0.0


def bottom_center(box: Box) -> Point:
    """Điểm tiếp xúc mặt đường ước lượng của phương tiện."""
    return ((box[0] + box[2]) / 2.0, box[3])
