"""Runtime helpers for two-class CCTV helmet detection."""
from __future__ import annotations

import hashlib
from pathlib import Path

CLASSES = {0: "helmet", 1: "no_helmet"}


def configure_threads(threads: int) -> None:
    import torch
    from ultralytics.utils import torch_utils

    if type(threads) is not int or threads <= 0:
        raise ValueError("threads must be a positive integer")
    torch_utils.NUM_THREADS = threads
    torch.set_num_threads(threads)


def resolve_device(value: str) -> str:
    import torch

    if value == "auto":
        return "0" if torch.cuda.is_available() else "cpu"
    if value != "cpu" and not torch.cuda.is_available():
        raise ValueError("CUDA unavailable. Use device=cpu or install compatible CUDA PyTorch wheels.")
    return value


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()
