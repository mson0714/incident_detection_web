"""FastAPI worker cho Red Light AI (cùng phong cách với `ml/flood_detection/service.py`).

Chạy:  uvicorn redlight.service:app --port 8091   (PYTHONPATH=src)
  GET  /health                       trạng thái model và danh sách camera
  POST /analyze                      upload video + tên camera -> danh sách sự kiện vượt đèn đỏ
  GET  /evidence/{job_id}/{name}     ảnh bằng chứng của một lần phân tích

Sự kiện trả về có `event_id` xác định (camera-approach-track-frame) để phía Laravel lưu idempotent,
cùng `evidence_sha256` như hợp đồng /api/v1/flood. Chưa có worker đọc RTSP liên tục.
"""

from __future__ import annotations

import hmac
from functools import lru_cache
import os
import shutil
import tempfile
import threading
import uuid
from pathlib import Path

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.responses import FileResponse
import yaml
from pydantic import BaseModel, Field

from .config import SAFE_ID, CameraConfig
from .pipeline import RedLightPipeline
from .web_live import LiveHub, live_config, sources

PACKAGE_ROOT = Path(__file__).resolve().parent
WEB_ROOT = Path(__file__).resolve().parents[2]
SIBLING_ROOT = WEB_ROOT.parent / "red_light_ai"
ROOT = Path(os.getenv("REDLIGHT_ROOT") or PACKAGE_ROOT)


def _resolve_weight(env_name: str, *candidates: Path) -> Path:
    explicit = os.getenv(env_name)
    if explicit:
        return Path(explicit)
    for candidate in candidates:
        if candidate.is_file():
            return candidate
    return candidates[0]


VEHICLE_WEIGHTS = _resolve_weight(
    "REDLIGHT_VEHICLE_MODEL",
    WEB_ROOT / "ml" / "models" / "redlight" / "vehicle" / "best.pt",
    SIBLING_ROOT / "models" / "vehicle" / "best.pt",
    ROOT / "models" / "vehicle" / "best.pt",
)
LIGHT_WEIGHTS = _resolve_weight(
    "REDLIGHT_LIGHT_MODEL",
    WEB_ROOT / "ml" / "models" / "redlight" / "light" / "best.pt",
    SIBLING_ROOT / "models" / "light" / "best.pt",
    ROOT / "models" / "light" / "best.pt",
)
CAMERA_DIR = Path(os.getenv("REDLIGHT_CAMERA_DIR") or (ROOT / "configs" / "cameras"))
OUT_DIR = Path(os.getenv("REDLIGHT_OUT_DIR") or (WEB_ROOT / "storage" / "app" / "redlight-worker"))
API_TOKEN = os.getenv("REDLIGHT_API_TOKEN", "")
REQUIRE_TOKEN = os.getenv("REDLIGHT_REQUIRE_TOKEN", "0").strip().lower() in {"1", "true", "yes", "on"}
SAFE_NAME = SAFE_ID  # không cho bắt đầu bằng dấu chấm (loại ".." và tệp ẩn); \Z để "x\n" không lọt qua; cùng biểu thức với camera_id/approach id trong YAML


def _positive_limit(name: str, default: int) -> int:
    raw = os.getenv(name)
    if raw is None:
        return default
    try:
        value = int(raw)
    except ValueError as exc:
        raise RuntimeError(f"{name} phải là số nguyên dương") from exc
    if value <= 0:
        raise RuntimeError(f"{name} phải là số nguyên dương")
    return value


# Bound request work so one accidental upload cannot exhaust disk, RAM, or GPU time.
MAX_UPLOAD_BYTES = _positive_limit("REDLIGHT_MAX_UPLOAD_MB", 512) * 1024 * 1024
MAX_FRAMES = _positive_limit("REDLIGHT_MAX_FRAMES", 18_000)

app = FastAPI(title="Red Light Detection Inference", version="1.0.0")
_pipelines: dict[str, RedLightPipeline] = {}
_lock = threading.Lock()  # một GPU: xử lý tuần tự


def require_token(authorization: str = Header(default="")) -> None:
    if REQUIRE_TOKEN and not API_TOKEN:
        raise HTTPException(status_code=503, detail="API chưa được cấu hình token")
    if API_TOKEN and not hmac.compare_digest(authorization, f"Bearer {API_TOKEN}"):
        raise HTTPException(status_code=401, detail="Thiếu hoặc sai token")


@lru_cache(maxsize=1)
def live_hub():
    return LiveHub(sources(ROOT, CAMERA_DIR))


class LiveOpen(BaseModel):
    camera: str = Field(max_length=40)


class LiveSetup(BaseModel):
    points: list[tuple[float, float]] = Field(min_length=5, max_length=5)


@app.get("/live/cameras", dependencies=[Depends(require_token)])
def live_cameras():
    return {k: {f: v[f] for f in ("name", "source", "points")} for k, v in live_hub().catalog.items()}


@app.post("/live", dependencies=[Depends(require_token)])
def open_live(body: LiveOpen):
    return {"id": live_hub().open(body.camera)}


@app.get("/live/{key}", dependencies=[Depends(require_token)])
def live_snapshot(key: str, after: int = -1, seen: int = -1):
    return live_hub().get(key).snapshot(after, seen)


@app.post("/live/{key}/arm", dependencies=[Depends(require_token)])
def arm_live(key: str, body: LiveSetup):
    session = live_hub().get(key)
    try:
        cfg = live_config(session.camera, body.points)
    except ValueError as exc:
        raise HTTPException(422, str(exc)) from exc
    if not (VEHICLE_WEIGHTS.is_file() and LIGHT_WEIGHTS.is_file()):
        raise HTTPException(503, "Thiếu trọng số cho worker live.")

    def build(camera):
        _pipelines.clear()
        return RedLightPipeline(camera, VEHICLE_WEIGHTS, LIGHT_WEIGHTS)

    session.start_ai(cfg, _lock, build)
    return {"phase": "loading"}


@app.delete("/live/{key}", dependencies=[Depends(require_token)])
def stop_live(key: str):
    live_hub().get(key).finish("stopped", "Đã dừng CCTV.")
    return {"phase": "stopped"}


def _camera(name: str) -> CameraConfig:
    if not SAFE_NAME.match(name):
        raise HTTPException(status_code=400, detail="Tên camera không hợp lệ")
    path = CAMERA_DIR / f"{name}.yaml"
    if not path.exists():
        raise HTTPException(status_code=404, detail=f"Không có cấu hình camera: {name}")
    try:
        camera = CameraConfig.from_yaml(path)
    except (OSError, KeyError, TypeError, ValueError, yaml.YAMLError) as exc:
        raise HTTPException(status_code=503, detail=f"Cấu hình camera không hợp lệ: {name}") from exc
    if not camera.active:
        raise HTTPException(status_code=404, detail=f"Camera không còn active: {name}")
    return camera


def _pipeline(name: str) -> RedLightPipeline:
    if not VEHICLE_WEIGHTS.exists():
        raise HTTPException(status_code=503, detail=f"Chưa có model xe: {VEHICLE_WEIGHTS}")
    if name not in _pipelines:
        # Only one GPU job runs at a time. Do not retain ten copies of both models.
        _pipelines.clear()
        light = LIGHT_WEIGHTS if LIGHT_WEIGHTS.exists() else None
        _pipelines[name] = RedLightPipeline(_camera(name), VEHICLE_WEIGHTS, light)
    return _pipelines[name]


@app.get("/health")
def health() -> dict:
    cameras = []
    profiles = {}
    camera_errors = []
    if CAMERA_DIR.exists():
        for path in sorted(CAMERA_DIR.glob("*.yaml")):
            try:
                config = CameraConfig.from_yaml(path)
                if config.active:
                    cameras.append(path.stem)
                    profiles[path.stem] = {
                        "name": config.name or path.stem,
                        "approaches": [{"id": a.id, "stop_line": a.stop_line, "before_point": a.before_point,
                                        "light_roi": a.light_roi} for a in config.approaches],
                    }
            except (OSError, KeyError, TypeError, ValueError, yaml.YAMLError):
                camera_errors.append(path.stem)
    vehicle_ready = VEHICLE_WEIGHTS.is_file() and VEHICLE_WEIGHTS.stat().st_size > 0
    light_ready = LIGHT_WEIGHTS.is_file() and LIGHT_WEIGHTS.stat().st_size > 0
    ready = bool(vehicle_ready and light_ready and cameras and not camera_errors)
    return {
        "status": "ok" if ready else "degraded",
        "ready": ready,
        "vehicle_model_ready": vehicle_ready,
        "light_model_ready": light_ready,
        "auth_required": bool(REQUIRE_TOKEN or API_TOKEN),
        "cameras": cameras,
        "profiles": profiles,
        "camera_errors": camera_errors,
        "limits": {"max_upload_bytes": MAX_UPLOAD_BYTES, "max_frames": MAX_FRAMES},
    }


def _save_upload(file: UploadFile) -> Path:
    suffix = Path(file.filename or "video.mp4").suffix or ".mp4"
    total = 0
    temporary = tempfile.NamedTemporaryFile(suffix=suffix, delete=False)
    source = Path(temporary.name)
    try:
        with temporary:
            while True:
                chunk = file.file.read(1024 * 1024)
                if not chunk:
                    break
                total += len(chunk)
                if total > MAX_UPLOAD_BYTES:
                    raise HTTPException(status_code=413, detail="Video tải lên vượt giới hạn kích thước")
                temporary.write(chunk)
        if total == 0:
            raise HTTPException(status_code=400, detail="Video tải lên rỗng")
        return source
    except BaseException:
        source.unlink(missing_ok=True)
        raise


@app.post("/analyze", dependencies=[Depends(require_token)])
def analyze(
    file: UploadFile = File(...),
    camera: str = Form(...),
    save_video: bool = Form(False),
    max_frames: int | None = Form(None),
) -> dict:
    if max_frames is not None and (max_frames <= 0 or max_frames > MAX_FRAMES):
        raise HTTPException(status_code=422, detail=f"max_frames phải trong 1..{MAX_FRAMES}")
    _camera(camera)
    job_id = uuid.uuid4().hex[:12]
    out = OUT_DIR / job_id
    source = None
    try:
        source = _save_upload(file)
        with _lock:
            pipeline = _pipeline(camera)
            report = pipeline.run(source, out, save_video=save_video,
                                  max_frames=max_frames if max_frames is not None else MAX_FRAMES)
    except HTTPException:
        shutil.rmtree(out, ignore_errors=True)
        raise
    except FileNotFoundError as error:  # OpenCV không mở được tệp (không phải video, hỏng, thiếu codec); không đưa đường dẫn tạm ra ngoài
        shutil.rmtree(out, ignore_errors=True)
        raise HTTPException(status_code=400, detail="Không đọc được video tải lên") from error
    except (OSError, RuntimeError, ValueError) as error:
        shutil.rmtree(out, ignore_errors=True)
        raise HTTPException(status_code=500, detail="Phân tích video thất bại") from error
    finally:
        if source is not None:
            source.unlink(missing_ok=True)
    report["job_id"] = job_id
    report["video"] = file.filename
    return report


@app.get("/evidence/{job_id}/{name}", dependencies=[Depends(require_token)])
def evidence(job_id: str, name: str) -> FileResponse:
    if not (SAFE_NAME.match(job_id) and SAFE_NAME.match(name)):
        raise HTTPException(status_code=400, detail="Tên không hợp lệ")
    path = OUT_DIR / job_id / "evidence" / name
    if not path.is_file():
        raise HTTPException(status_code=404, detail="Không tìm thấy bằng chứng")
    return FileResponse(path)
