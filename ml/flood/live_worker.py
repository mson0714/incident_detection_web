"""
Live flood worker: watches ONE camera stream with the CLIP flood model and pushes confirmed flood episodes to the web.

Same shape as scripts/accident/live_worker.py (the web never runs a model): when an operator presses "Bắt đầu" on the
Flood page, Laravel calls POST /start here; this service pulls the HLS stream, scores one frame every
`live.sample_every_sec` seconds of stream time, and applies the `decision` rule of ml/flood/config.yaml (open a flood
episode when >= open_k of the last open_n frames have P(flooded) >= live.threshold). Each opened episode is sent once
as a PipelineEvent to POST /api/v1/flood/events, where it becomes a popup and a history entry.

One camera at a time. Bound to 127.0.0.1; every request needs the bearer token FLOOD_API_TOKEN (the web's token).

Usage (from the project root):
    & .\\scripts\\run-flood-worker.ps1            # from the web repo root; reads FLOOD_API_TOKEN from .env

API
    GET  /health   -> {ready, model, device, running}
    GET  /status   -> {state, camera, t, p, max_p, threshold, recent: [[t, p], ...], samples, flooded, episode, alarms, ...}
    POST /start    {"camera": "CMR-0159", "stream_url": "https://.../playlist.m3u8"}   -> 202, or 409 when busy
    POST /stop
"""
from __future__ import annotations

import argparse
import os
import sys
import time
from collections import deque
from pathlib import Path

import requests
import yaml

ROOT = Path(__file__).resolve().parents[2]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from ml.flood.decision import FloodDecider, FloodDecisionConfig  # noqa: E402
from ml.common.event_schema import PipelineEvent  # noqa: E402

# The job manager and HTTP handler are model-agnostic: reuse the accident worker's instead of copying them.
from ml.accident.live_worker import Busy, JobManager, make_handler  # noqa: E402,F401


def decision_config(cfg: dict, threshold: float) -> FloodDecisionConfig:
    """`threshold` = the CLIP default; `live.threshold` overrides it for camera streams (night glare on wet roads)."""
    threshold = float(cfg["live"].get("threshold", threshold))
    return FloodDecisionConfig.from_dict({**cfg["decision"], "threshold": threshold,
                                          "sample_every_sec": float(cfg["live"]["sample_every_sec"])})


def build_payload(event: PipelineEvent, run_id: str, detail: dict) -> dict:
    """Form fields for POST /api/v1/flood/events. worker_event_id is unique per run and episode start."""
    return {
        "worker_event_id": f"{event.source_id}:{run_id}:{event.timestamp_start:.1f}",
        "camera": event.source_id,
        "source_kind": "live",
        "timestamp_start": round(event.timestamp_start, 2),
        "incident_score": round(float(event.incident_score or 0.0), 4),
        "flood_level": event.flood_level or "PossibleFlood",
        "rule": detail,
    }


def flatten(payload: dict) -> dict:
    """Nested dict -> Laravel form keys (rule[threshold] = ...)."""
    out = {}
    for key, value in payload.items():
        if isinstance(value, dict):
            for sub, v in value.items():
                if isinstance(v, (list, tuple)):
                    for i, item in enumerate(v):
                        out[f"{key}[{sub}][{i}]"] = item
                else:
                    out[f"{key}[{sub}]"] = v
        else:
            out[key] = value
    return out


def make_push(web_url: str, token: str):
    endpoint = web_url.rstrip("/") + "/api/v1/flood/events"

    def push(event: dict, evidence: str | None, camera: str, run_id: str) -> None:
        path = Path(evidence) if evidence else None
        last = None
        for attempt in range(3):
            files = {"evidence": (path.name, path.read_bytes(), "image/jpeg")} if path and path.exists() else None
            try:
                r = requests.post(endpoint, headers={"Authorization": f"Bearer {token}", "Accept": "application/json"},
                                  data=flatten(event), files=files, timeout=30)
                if r.status_code in (200, 201):
                    return
                last = f"HTTP {r.status_code} {r.text[:120]}"
            except requests.RequestException as exc:
                last = str(exc)
            time.sleep(2 * (attempt + 1))
        raise RuntimeError(last)

    return push


def watch(frames, score, dcfg: FloodDecisionConfig, lcfg: dict, camera: str, stop_event, status: dict, on_event,
          out_dir: Path, write_jpeg, model_name: str = "") -> None:
    """Core loop, without cv2 or the model so it can be tested: `frames` yields (t, frame) already sampled every
    dcfg.sample_every_sec seconds of stream time; `score(frame) -> P(flooded)`."""
    decider = FloodDecider(dcfg)
    recent = deque(maxlen=int(lcfg.get("recent", 12)))
    status.update(threshold=dcfg.threshold, open_k=dcfg.open_k, open_n=dcfg.open_n, every=dcfg.sample_every_sec,
                  samples=0, flooded=0, max_p=None, p=None, episode=None, recent=[])
    for t, frame in frames:
        if stop_event.is_set():
            break
        t0 = time.perf_counter()
        p = float(score(frame))
        status["step_ms"] = int((time.perf_counter() - t0) * 1000)
        recent.append((round(t, 1), round(p, 3)))
        status.update(t=round(t, 1), p=round(p, 3), samples=status["samples"] + 1,
                      flooded=status["flooded"] + (p >= dcfg.threshold),
                      max_p=round(max(p, status["max_p"] or 0.0), 3), recent=[list(x) for x in recent])
        res = decider.step(t, p)
        if not res:
            continue
        kind, ep = res
        if kind == "open":
            status["alarms"] = status.get("alarms", 0) + 1
            status["episode"] = {"start_t": round(ep.start_t, 1), "peak_p": round(ep.peak_p, 3)}
            out_dir.mkdir(parents=True, exist_ok=True)
            thumb = out_dir / f"ev{status['alarms']}.jpg"
            write_jpeg(thumb, frame)
            event = PipelineEvent(event_type="flood", timestamp_start=ep.start_t, source_id=camera,
                                  flood_level="PossibleFlood", incident_score=round(ep.peak_p, 4),
                                  thumbnail_path=str(thumb))
            hits = [p_ for _, p_ in list(recent)[-dcfg.open_n:]]
            on_event(build_payload(event, status.get("run_id", "run"), {
                "threshold": dcfg.threshold, "open_k": dcfg.open_k, "open_n": dcfg.open_n,
                "every_sec": dcfg.sample_every_sec, "confirm_t": round(ep.confirm_t, 1),
                "recent_p": hits, "model": model_name,
            }), str(thumb))
        else:
            status["episode"] = None


def stream_frames(cap, every: float, warmup: float, stop_event):
    """Read the stream in order (HLS frames arrive in bursts) and yield one frame per `every` seconds of stream time."""
    import cv2
    fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
    if not 1.0 <= fps <= 120.0:
        fps = 25.0
    idx, next_t = -1, warmup
    while not stop_event.is_set():
        if not cap.grab():
            return
        idx += 1
        t = idx / fps
        if t + 1e-6 < next_t:
            continue
        ok, frame = cap.retrieve()
        if ok:
            yield t, frame
        next_t += every


def make_runner(cfg: dict, device: str | None, out_root: Path):
    import cv2
    from ml.flood.clip_infer import ClipFloodClassifier

    clip_cfg = dict(cfg["clip"])
    if device:
        clip_cfg["device"] = device
    clf, threshold = ClipFloodClassifier(clip_cfg), float(clip_cfg["threshold"])
    dcfg = decision_config(cfg, threshold)
    lcfg = cfg["live"]
    width = int(lcfg.get("evidence_width", 960))
    model_name = cfg["clip"]["model_id"].split("/")[-1]

    def write_jpeg(path: Path, frame) -> None:
        h, w = frame.shape[:2]
        if w > width:
            frame = cv2.resize(frame, (width, int(h * width / w)), interpolation=cv2.INTER_AREA)
        cv2.imwrite(str(path), frame, [cv2.IMWRITE_JPEG_QUALITY, 88])

    def runner(url, camera, stop_event, status, on_event):
        cap = cv2.VideoCapture(url)
        if not cap.isOpened():
            return {"error": "cannot open"}
        try:
            frames = stream_frames(cap, dcfg.sample_every_sec, float(lcfg.get("warmup_sec", 0.0)), stop_event)
            watch(frames, lambda f: clf.p_flooded([f])[0], dcfg, lcfg, camera, stop_event, status, on_event,
                  out_root / status.get("run_id", "run"), write_jpeg, model_name)
        finally:
            cap.release()
        return None

    runner.info = {"model": model_name, "device": cfg["clip"].get("device", "auto") if not device else device}
    return runner


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--config", default=str(ROOT / "ml/flood/config.yaml"))
    ap.add_argument("--host", default="127.0.0.1")
    ap.add_argument("--port", type=int, default=int(os.environ.get("FLOOD_WORKER_PORT", "8094")))
    ap.add_argument("--web-url", default=os.environ.get("FLOOD_WEB_URL", "http://127.0.0.1:8000"))
    ap.add_argument("--token", default=os.environ.get("FLOOD_API_TOKEN", ""), help="default: env FLOOD_API_TOKEN")
    ap.add_argument("--device", default=None, help="cpu | cuda")
    ap.add_argument("--allow-files", action="store_true", help="development only: accept local video files as stream_url")
    args = ap.parse_args()
    if not args.token:
        print("Missing token: set FLOOD_API_TOKEN or pass --token", file=sys.stderr)
        return 2

    cfg = yaml.safe_load(open(args.config, encoding="utf-8"))
    out_root = Path(cfg["live"]["out_dir"])
    out_root = out_root if out_root.is_absolute() else ROOT / out_root
    print("Loading CLIP ...", flush=True)
    runner = make_runner(cfg, args.device, out_root)
    manager = JobManager(runner, make_push(args.web_url, args.token))
    handler = make_handler(manager, args.token, runner.info, args.allow_files)
    handler.server_version = "FloodLiveWorker"
    from http.server import ThreadingHTTPServer
    server = ThreadingHTTPServer((args.host, args.port), handler)
    print(f"Flood live worker ready on http://{args.host}:{args.port} (CLIP {runner.info['model']}), pushing to {args.web_url}",
          flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        manager.stop()
    return 0


if __name__ == "__main__":
    sys.exit(main())
