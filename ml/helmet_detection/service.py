"""Operator-only image adapter for the AirScope helmet detection pipeline."""
from __future__ import annotations

import base64
import hashlib
import hmac
import io
import os
import threading
import time
import urllib.request
import json
from functools import lru_cache
from pathlib import Path

from fastapi import Body, Depends, FastAPI, File, Header, HTTPException, Response, UploadFile
from PIL import Image

from . import PACKAGE_ROOT, WEB_ROOT
from .calibration import load_profiles
from .live import LiveSession
from .inference import load_model, predict_image, predict_image_tiled
from .runtime import sha256

SIBLING_ROOT = WEB_ROOT.parent / "helmet_ai"


def _resolve_default_weights() -> Path:
    candidates = (
        WEB_ROOT / "ml" / "models" / "helmet" / "best.pt",
        SIBLING_ROOT / "runs" / "helmet" / "small_heads_crop_v1" / "fit" / "weights" / "best.pt",
        SIBLING_ROOT / "runs" / "helmet" / "elevated_80_cpu_20261118" / "weights" / "best.pt",
        SIBLING_ROOT / "runs" / "helmet" / "baseline_cpu" / "weights" / "best.pt",
    )
    for candidate in candidates:
        if candidate.is_file():
            return candidate
    return candidates[0]


def _resolve_profiles_path() -> Path:
    bundled = PACKAGE_ROOT / "configs" / "inference_profiles.json"
    if bundled.is_file():
        return bundled
    return SIBLING_ROOT / "configs" / "inference_profiles.json"


DEFAULT_WEIGHTS = _resolve_default_weights()
WEIGHTS = Path(os.getenv("HELMET_WEIGHTS_PATH") or DEFAULT_WEIGHTS)
TOKEN = os.getenv("HELMET_API_TOKEN", "")
MAX_BYTES = max(1, int(os.getenv("HELMET_MAX_UPLOAD_MB", "12"))) * 1024 * 1024
MAX_IMAGE_PIXELS = 20_000_000
app = FastAPI(title="AirScope Helmet")
slot = threading.Lock()


def authorize(authorization: str = Header(default="")):
    if TOKEN and not hmac.compare_digest(authorization.encode(), f"Bearer {TOKEN}".encode()):
        raise HTTPException(403, "Worker token unavailable or invalid")


@lru_cache(maxsize=1)
def runtime():
    digest = sha256(WEIGHTS)
    model = load_model(WEIGHTS)  # checks exact two-class head
    settings = {"imgsz": 640, "iou": 0.7, "conf": 0.20}
    profile = "candidate_conf_0.20"
    if digest == "512e221f252144b25deb94ae5f3c33321e0a0fb2d8a6ca9813f66c01d8bb14f9":
        settings = {"imgsz": 640, "iou": 0.7, "class_conf": {0: 0.20, 1: 0.24}}
        profile = "edge_full_640_no_helmet_0.24"
        if os.getenv("HELMET_PROFILE") == "precision_review":
            settings["class_conf"][1] = 0.60
            profile = "precision_review"
    if (digest == "4bd2207c170398f239e2bc98df23cc2c52492c086b497330930c58d955767dba"
            and os.getenv("HELMET_PROFILE") == "small_heads"):
        # .244 is the reported all-class F1 peak at 640, not calibrated at 960.
        settings = {"imgsz": 960, "iou": 0.7, "conf": 0.244, "augment": True}
        profile = "elevated_960_tta_conf_0.244"
    if digest == "0f17d527283b39a6b96a38f1ec6a6ada7b4beef528a605fb791eb7b8c7cbacfa":
        profile = os.getenv("HELMET_PROFILE", "balanced")
        row = load_profiles(_resolve_profiles_path(), digest)[profile]
        settings = dict(
            imgsz=row["imgsz"],
            iou=row["iou"],
            augment=row["augment"],
            class_conf={int(k): v for k, v in row["class_conf"].items()},
        )
    if digest == "242d9041cc8b220638b0183f50e999c2534e814c072b1962f46cab162bd3fbcd":
        profile = os.getenv("HELMET_PROFILE", "small_heads_tiles_v2_640")
        if profile == "small_heads_tiles_v2_640":
            settings = {
                "imgsz": 640,
                "iou": 0.7,
                "class_conf": {0: 0.20, 1: 0.34},
                "tile_class_conf": {0: 0.42, 1: 0.34},
                "tiled": True,
            }
        elif profile == "small_heads_tiles_640_0.34":
            settings = {
                "imgsz": 640,
                "iou": 0.7,
                "class_conf": {0: 0.20, 1: 0.34},
                "tile_class_conf": {0: 1.0, 1: 0.34},
                "tiled": True,
            }
        elif profile == "small_heads_full_640_0.22":
            settings = {"imgsz": 640, "iou": 0.7, "class_conf": {0: 0.20, 1: 0.22}, "tiled": False}
        else:
            raise ValueError(f"Unknown Helmet profile: {profile}")
    return model, digest, profile, settings


@app.get("/health", dependencies=[Depends(authorize)])
def health():
    try:
        with slot:
            _, digest, profile, _ = runtime()
        return {
            "ready": True,
            "auth_required": bool(TOKEN),
            "weights_sha256": digest,
            "profile": profile,
            "classes": ["helmet", "no_helmet"],
            "limits": {"max_upload_bytes": MAX_BYTES, "max_image_pixels": MAX_IMAGE_PIXELS},
        }
    except Exception:
        return {
            "ready": False,
            "auth_required": bool(TOKEN),
            "message": "Chưa nạp được checkpoint Helmet hợp lệ.",
        }


@app.post("/analyze", dependencies=[Depends(authorize)])
def analyze(file: UploadFile = File(...)):
    if not slot.acquire(timeout=5):
        raise HTTPException(429, "Worker đang bận.")
    try:
        data = file.file.read(MAX_BYTES + 1)
        if len(data) > MAX_BYTES:
            raise HTTPException(413, "Ảnh vượt giới hạn.")
        image_digest = hashlib.sha256(data).hexdigest()
        try:
            with Image.open(io.BytesIO(data), formats=["JPEG", "PNG", "WEBP"]) as source:
                if source.width * source.height > MAX_IMAGE_PIXELS:
                    raise HTTPException(422, "Ảnh vượt 20 megapixel.")
                source.load()
                image = source.copy()
        except (OSError, ValueError, Image.DecompressionBombError) as exc:
            raise HTTPException(422, "Ảnh không hợp lệ.") from exc
        try:
            model, digest, profile, settings = runtime()
        except Exception as exc:
            raise HTTPException(503, "Chưa nạp được checkpoint Helmet hợp lệ.") from exc
        run_settings = dict(settings)
        tiled = bool(run_settings.pop("tiled", False))
        predictor = predict_image_tiled if tiled else predict_image
        result = predictor(image, WEIGHTS, model=model, device=os.getenv("HELMET_DEVICE", "auto"), **run_settings)
        preview = result["image"]
        width, height = preview.size
        preview.thumbnail((1440, 1440))
        output = io.BytesIO()
        preview.save(output, format="JPEG", quality=85)
        annotated = output.getvalue()
        detections = result["detections"]
        return {
            "status": "completed",
            "image_sha256": image_digest,
            "weights_sha256": digest,
            "profile": profile,
            "image_width": width,
            "image_height": height,
            "annotated_width": preview.width,
            "annotated_height": preview.height,
            "elapsed_ms": round(float(result["elapsed_ms"]), 3),
            "detections": detections,
            "helmet_count": sum(item["class_name"] == "helmet" for item in detections),
            "no_helmet_count": sum(item["class_name"] == "no_helmet" for item in detections),
            "annotated_sha256": hashlib.sha256(annotated).hexdigest(),
            "annotated_image": base64.b64encode(annotated).decode("ascii"),
        }
    finally:
        slot.release()


def _web_env(name: str, default: str = "") -> str:
    """Worker setting from the environment, else from the web app's own .env (the worker lives inside the web repo)."""
    if os.getenv(name):
        return os.environ[name]
    env_file = WEB_ROOT / ".env"
    if env_file.is_file():
        for line in env_file.read_text(encoding="utf-8").splitlines():
            key, sep, value = line.partition("=")
            if sep and key.strip() == name:
                return value.strip().strip('"').strip("'")
    return default


EVENTS_URL = _web_env("HELMET_EVENTS_URL") or _web_env("APP_URL", "http://127.0.0.1:8000").rstrip("/") + "/api/v1/helmet/live/events"
EVENTS_TOKEN = _web_env("HELMET_EVENTS_TOKEN")
live_lock = threading.Lock()
live_session: LiveSession | None = None


def _run_settings():
    model, digest, profile, settings = runtime()
    run_settings = dict(settings)
    tiled = bool(run_settings.pop("tiled", False))
    return model, digest, profile, run_settings, tiled


def _analyze_frame(image):
    model, _, _, run_settings, tiled = _run_settings()
    predictor = predict_image_tiled if tiled else predict_image
    return predictor(image, WEIGHTS, model=model, device=os.getenv("HELMET_DEVICE", "auto"), **run_settings)


def _predict_crop(image, imgsz):
    model = runtime()[0]
    return predict_image(image, WEIGHTS, model=model, device=os.getenv("HELMET_DEVICE", "auto"), imgsz=imgsz, iou=0.7,
                         class_conf={0: 0.20, 1: 0.20})["detections"]


def _push_event(camera: str):
    def push(event: dict, evidence: bytes) -> None:
        if not EVENTS_TOKEN:
            raise RuntimeError("chưa đặt HELMET_EVENTS_TOKEN")
        _, digest, profile, _, _ = _run_settings()
        body = json.dumps({
            **event,
            "camera": camera,
            "worker_event_id": f"{camera}-{int(time.time() * 1000)}",
            "weights_sha256": digest,
            "profile": profile,
            "evidence_image": base64.b64encode(evidence).decode("ascii"),
        }).encode()
        request = urllib.request.Request(EVENTS_URL, body, {
            "Content-Type": "application/json", "Accept": "application/json", "Authorization": f"Bearer {EVENTS_TOKEN}",
        })
        with urllib.request.urlopen(request, timeout=15) as response:
            if response.status >= 300:
                raise RuntimeError(f"HTTP {response.status}")
    return push


@app.post("/live/start", dependencies=[Depends(authorize)])
def live_start(camera: str = Body(...), url: str = Body(...)):
    """Start background detection on one camera. The web resolves `url` from its own camera catalog."""
    global live_session
    if not url.startswith("https://") or len(url) > 4096 or not 0 < len(camera) <= 40:
        raise HTTPException(422, "Camera hoặc địa chỉ luồng không hợp lệ.")
    with live_lock:
        if live_session and live_session.running:
            if live_session.camera == camera:
                return live_session.status()
            raise HTTPException(409, {"message": "Worker đang chạy camera khác.", "camera": live_session.camera})
        try:
            runtime()
        except Exception as exc:
            raise HTTPException(503, "Chưa nạp được checkpoint Helmet hợp lệ.") from exc
        live_session = LiveSession(camera, url, analyze=_analyze_frame, predict_crop=_predict_crop,
                                   push=_push_event(camera), lock=slot)
        return live_session.status()


@app.post("/live/stop", dependencies=[Depends(authorize)])
def live_stop():
    with live_lock:
        if live_session:
            live_session.stop()
            live_session.thread.join(timeout=10)
            return live_session.status()
    return {"state": "idle"}


@app.get("/live/status", dependencies=[Depends(authorize)])
def live_status():
    session = live_session
    return session.status() if session else {"state": "idle"}


@app.get("/live/frame", dependencies=[Depends(authorize)])
def live_frame():
    session = live_session
    if not session or session.preview is None:
        raise HTTPException(404, "Chưa có khung hình.")
    return Response(content=session.preview, media_type="image/jpeg", headers={"Cache-Control": "no-store"})
