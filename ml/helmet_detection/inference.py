"""Trusted-checkpoint inference for the Helmet Detection FastAPI worker."""
from __future__ import annotations

import threading
import time
from pathlib import Path
from typing import Any

from PIL import Image, ImageDraw, ImageOps

from .calibration import filter_result, validate_thresholds
from .runtime import CLASSES, configure_threads, resolve_device

_LOCK = threading.Lock()


def load_model(weights: Path) -> Any:
    from ultralytics import YOLO

    if not weights.is_file():
        raise FileNotFoundError(weights)
    configure_threads(2)
    model = YOLO(str(weights.resolve()))
    if model.names != CLASSES:
        raise ValueError("Checkpoint does not contain helmet/no_helmet classes")
    return model


def predict_image(
    image: Image.Image,
    weights: Path,
    *,
    conf: float = 0.25,
    iou: float = 0.5,
    imgsz: int = 416,
    device: str = "cpu",
    model: Any | None = None,
    class_conf: dict[int, float] | None = None,
    augment: bool = False,
) -> dict[str, Any]:
    if not 0 < conf <= 1 or not 0 < iou <= 1:
        raise ValueError("conf and iou must be in (0, 1]")
    if type(imgsz) is not int or not 32 <= imgsz <= 2048:
        raise ValueError("imgsz must be an integer in [32, 2048]")
    if image.width * image.height > 20_000_000:
        raise ValueError("Image exceeds 20 megapixels")
    class_conf = validate_thresholds(class_conf)
    prediction_conf = min(class_conf.values()) if class_conf is not None else conf
    image = ImageOps.exif_transpose(image).convert("RGB")
    model = model if model is not None else load_model(weights)
    device = resolve_device(device)
    start = time.perf_counter()
    with _LOCK:
        result = model.predict(
            image,
            conf=prediction_conf,
            iou=iou,
            imgsz=imgsz,
            device=device,
            augment=augment,
            verbose=False,
        )[0]
        result = filter_result(result, class_conf)
        detections = [
            {
                "class_id": int(box.cls.item()),
                "class_name": CLASSES[int(box.cls.item())],
                "confidence": float(box.conf.item()),
                "xyxy": [float(v) for v in box.xyxy[0].tolist()],
            }
            for box in result.boxes
        ]
        rendered = Image.fromarray(result.plot()[:, :, ::-1])
    return {
        "image": rendered,
        "detections": detections,
        "people": [],
        "elapsed_ms": (time.perf_counter() - start) * 1000,
    }


def predict_image_tiled(
    image: Image.Image,
    weights: Path,
    *,
    conf: float = 0.20,
    iou: float = 0.7,
    imgsz: int = 640,
    device: str = "cpu",
    model: Any | None = None,
    class_conf: dict[int, float] | None = None,
    tile_class_conf: dict[int, float] | None = None,
    tile_threshold: float = 0.34,
) -> dict[str, Any]:
    """Run full-frame detection plus overlapping crops for small heads.

    Full-frame and crop detections have separate class thresholds. This lets
    crops recover tiny heads while class-aware NMS removes repeated boxes.
    """
    import numpy as np
    import torch
    from torchvision.ops import nms

    if not 0 < tile_threshold <= 1:
        raise ValueError("tile_threshold must be in (0, 1]")
    class_conf = validate_thresholds(class_conf)
    tile_class_conf = validate_thresholds(tile_class_conf)
    thresholds = class_conf or {0: conf, 1: tile_threshold}
    tile_thresholds = tile_class_conf or {0: tile_threshold, 1: tile_threshold}
    image = ImageOps.exif_transpose(image).convert("RGB")
    if image.width * image.height > 20_000_000:
        raise ValueError("Image exceeds 20 megapixels")
    model = model if model is not None else load_model(weights)
    device = resolve_device(device)
    prediction_conf = min(*thresholds.values(), *tile_thresholds.values())
    start = time.perf_counter()
    with _LOCK:
        w, h = image.size
        cw, ch = (3 * w + 4) // 5, (3 * h + 4) // 5
        corners = [(x, y) for y in (0, h - ch) for x in (0, w - cw)]
        sources = [image, *(image.crop((x, y, x + cw, y + ch)) for x, y in corners)]
        results = model.predict(
            sources,
            conf=prediction_conf,
            iou=iou,
            imgsz=imgsz,
            device=device,
            verbose=False,
        )
        full_result, tile_results = results[0], results[1:]
        full = full_result.boxes.data.cpu().numpy()
        if len(full):
            full = full[np.array([box[4] >= thresholds[int(box[5])] for box in full])]
        tile_parts = [full]
        for tile_result, (x, y) in zip(tile_results, corners):
            part = tile_result.boxes.data.cpu().numpy()
            if not len(part):
                continue
            part = part[np.array([box[4] >= tile_thresholds[int(box[5])] for box in part])].copy()
            keep = ((part[:, 0] > 1) | (x == 0)) & ((part[:, 1] > 1) | (y == 0))
            keep &= ((part[:, 2] < cw - 1) | (x + cw == w)) & ((part[:, 3] < ch - 1) | (y + ch == h))
            part = part[keep]
            if len(part):
                part[:, :4] += (x, y, x, y)
            tile_parts.append(part)
        merged = np.concatenate(tile_parts) if any(len(p) for p in tile_parts) else np.empty((0, 6))
        if len(merged):
            kept = []
            for class_id in sorted(set(merged[:, 5].astype(int).tolist())):
                indices = np.flatnonzero(merged[:, 5] == class_id)
                selected = nms(
                    torch.from_numpy(merged[indices, :4]),
                    torch.from_numpy(merged[indices, 4]),
                    0.45,
                ).numpy()
                kept.extend(indices[selected].tolist())
            merged = merged[sorted(kept, key=lambda index: -merged[index, 4])]
        detections = []
        for box in merged:
            class_id = int(box[5])
            detections.append(
                {
                    "class_id": class_id,
                    "class_name": CLASSES[class_id],
                    "confidence": float(box[4]),
                    "xyxy": [float(v) for v in box[:4]],
                }
            )
    rendered = image.copy()
    draw = ImageDraw.Draw(rendered)
    for detection in detections:
        x1, y1, x2, y2 = detection["xyxy"]
        color = "red" if detection["class_id"] == 1 else "lime"
        draw.rectangle((x1, y1, x2, y2), outline=color, width=max(2, round(min(w, h) / 400)))
        draw.text((x1 + 2, y1 + 2), f"{detection['class_name']} {detection['confidence']:.2f}", fill=color)
    return {
        "image": rendered,
        "detections": detections,
        "people": [],
        "elapsed_ms": (time.perf_counter() - start) * 1000,
    }
