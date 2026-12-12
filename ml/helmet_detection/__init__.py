"""Standalone Helmet Detection FastAPI worker package for AirScope."""
from __future__ import annotations

import os
from pathlib import Path

PACKAGE_ROOT = Path(__file__).resolve().parent
WEB_ROOT = Path(__file__).resolve().parents[2]
CACHE_ROOT = WEB_ROOT / "storage" / "app" / "helmet-worker-cache"

os.environ.setdefault("YOLO_CONFIG_DIR", str(CACHE_ROOT / "ultralytics"))
os.environ.setdefault("MPLCONFIGDIR", str(CACHE_ROOT / "matplotlib"))
os.environ.setdefault("YOLO_AUTOINSTALL", "false")
