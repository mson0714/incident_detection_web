"""Exact, score-ordered operating-point metrics and checkpoint-bound profiles."""
from __future__ import annotations

import json
import math
from pathlib import Path
from typing import Any

import numpy as np

from .runtime import CLASSES


def validate_thresholds(values: dict[int, float] | None) -> dict[int, float] | None:
    if values is None:
        return None
    if not isinstance(values, dict) or any(type(k) is not int for k in values) or set(values) != set(CLASSES) or any(
        isinstance(v, bool) or not isinstance(v, (int, float)) or not math.isfinite(v)
        or not 0 < v <= 1 for v in values.values()
    ):
        raise ValueError("class_conf must contain thresholds in (0, 1] for classes 0 and 1")
    return dict(values)


def filter_result(result: Any, thresholds: dict[int, float] | None) -> Any:
    """Filter before plotting so annotated pixels and JSON always agree."""
    if thresholds is not None and len(result.boxes):
        boxes = result.boxes
        keep = boxes.conf >= boxes.conf.new_tensor(
            [thresholds[int(c)] for c in boxes.cls.tolist()]
        )
        result.boxes = boxes[keep]
    return result


def load_profiles(path: Path, weights_digest: str) -> dict[str, Any]:
    """Refuse stale/incomplete calibration or calibration for other model bytes."""
    payload = json.loads(path.read_text(encoding="utf-8"))
    if (not isinstance(payload, dict) or payload.get("status") != "completed" or payload.get("split") != "val"
            or payload.get("weights_sha256") != weights_digest):
        raise ValueError("Inference profile does not match this checkpoint or completed validation")
    profiles = payload.get("profiles")
    if not isinstance(profiles, dict) or not profiles:
        raise ValueError("Missing inference profiles")
    for profile in profiles.values():
        if not isinstance(profile, dict):
            raise ValueError("Each inference profile must be a mapping")
        thresholds = profile.get("class_conf")
        if not isinstance(thresholds, dict) or set(thresholds) != {"0", "1"}:
            raise ValueError("Profile class_conf must contain exactly classes 0 and 1")
        validate_thresholds({int(c): v for c, v in thresholds.items()})
        size, augment, iou = profile.get("imgsz"), profile.get("augment"), profile.get("iou")
        if (type(size) is not int or not 32 <= size <= 2048 or type(augment) is not bool
                or isinstance(iou, bool) or not isinstance(iou, (int, float)) or not 0 < iou <= 1):
            raise ValueError("Invalid inference profile settings")
        if "metrics" in profile:
            metrics = profile["metrics"]
            per_class = metrics.get("per_class") if isinstance(metrics, dict) else None
            if not isinstance(per_class, dict):
                raise ValueError("Profile metrics must contain per_class results")
            for name in CLASSES.values():
                row = per_class.get(name)
                if not isinstance(row, dict) or any(
                    isinstance(row.get(key), bool) or not isinstance(row.get(key), (int, float))
                    or not math.isfinite(row[key]) or not 0 <= row[key] <= 1
                    for key in ("precision", "recall")
                ):
                    raise ValueError("Invalid profile precision/recall metrics")
    return profiles
