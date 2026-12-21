"""
Live accident worker: watches ONE camera stream with the tile-scan model and pushes confirmed accidents to the web.

The web platform (Laravel) never runs a model. When an operator picks a camera and the "Tai nạn" model in the
CCTV page, the web calls this small HTTP service, which pulls the stream, runs ml/accident/inference_tiles.py's
scan loop and POSTs every confirmed accident to /api/v1/accident/events (same contract as push_events.py,
source_kind = "live"), where it becomes a popup.

One job at a time (a 4 GB GPU cannot score several streams in real time). Bound to 127.0.0.1; every request needs
the bearer token ACCIDENT_API_TOKEN (the same token the web uses for the event API).

Usage (from the web repo root):
    & ./scripts/run-accident-worker.ps1          # reads ACCIDENT_API_TOKEN from .env

API
    GET  /health   -> {ready, model, device, running}
    GET  /status   -> {state: idle|starting|running|ended|error|stopped, camera, t, max_p, alarms, step_ms, message, ...}
    POST /start    {"camera": "CMR-0322", "stream_url": "https://.../playlist.m3u8"}   -> 202, or 409 when busy
    POST /stop
"""
from __future__ import annotations

import argparse
import hmac
import json
import os
import re
import sys
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

import requests

PROJECT_ROOT = Path(__file__).resolve().parents[2]
if str(PROJECT_ROOT) not in sys.path:
    sys.path.insert(0, str(PROJECT_ROOT))

from ml.accident.push_events import build_payload, flatten  # noqa: E402

CAMERA_RE = re.compile(r"^[A-Za-z0-9_-]{1,40}$")
STREAM_PREFIXES = ("https://", "rtsp://")


class Busy(Exception):
    pass


class JobManager:
    """Runs at most one watch job in a thread. `runner(url, camera, stop_event, status, on_event)` blocks until the
    stream ends or stop_event is set; `push(event, evidence_path, camera, run_id)` delivers one accident."""

    def __init__(self, runner, push):
        self.runner, self.push = runner, push
        self.lock = threading.Lock()
        self.thread: threading.Thread | None = None
        self.stop_event = threading.Event()
        self.state: dict = {"state": "idle"}

    def running(self) -> bool:
        return self.thread is not None and self.thread.is_alive()

    def start(self, camera: str, url: str) -> None:
        with self.lock:
            if self.running():
                raise Busy(self.state.get("camera"))
            run_id = time.strftime("%Y%m%d%H%M%S") + uuid.uuid4().hex[:4]
            self.stop_event = threading.Event()
            self.state = {"state": "starting", "camera": camera, "run_id": run_id, "started_at": time.time(),
                          "alarms": 0, "pushed": 0, "push_errors": 0, "message": ""}
            self.thread = threading.Thread(target=self._run, args=(camera, url, run_id, self.stop_event, self.state), daemon=True)
            self.thread.start()

    def _run(self, camera, url, run_id, stop_event, state):
        def on_event(event, evidence):
            try:
                self.push(event, evidence, camera, run_id)
                state["pushed"] = state.get("pushed", 0) + 1
            except Exception as exc:  # the stream keeps running; the alarm is logged
                state["push_errors"] = state.get("push_errors", 0) + 1
                state["message"] = f"Không gửi được sự kiện lên web: {exc}"
                print("push failed:", exc, file=sys.stderr)

        try:
            state["state"] = "running"
            result = self.runner(url, camera, stop_event, state, on_event)
            if isinstance(result, dict) and result.get("error"):
                state.update(state="error", message=result["error"] == "cannot open" and "Không mở được luồng video" or str(result["error"]))
            else:
                state["state"] = "stopped" if stop_event.is_set() else "ended"
        except Exception as exc:
            state.update(state="error", message=f"{type(exc).__name__}: {exc}")
        state["ended_at"] = time.time()

    def stop(self) -> None:
        self.stop_event.set()

    def snapshot(self) -> dict:
        out = dict(self.state)
        if "started_at" in out:
            out["elapsed"] = round((out.get("ended_at") or time.time()) - out["started_at"], 1)
        return out


def make_push(web_url: str, token: str):
    endpoint = web_url.rstrip("/") + "/api/v1/accident/events"

    def push(event: dict, evidence: str | None, camera: str, run_id: str) -> None:
        payload = build_payload(event, "live", run_id)
        path = Path(evidence) if evidence else None
        last = None
        for attempt in range(3):
            files = {"evidence": (path.name, path.read_bytes(), "image/jpeg")} if path and path.exists() else None
            try:
                r = requests.post(endpoint, headers={"Authorization": f"Bearer {token}", "Accept": "application/json"},
                                  data=flatten(payload), files=files, timeout=30)
                if r.status_code in (200, 201):
                    return
                last = f"HTTP {r.status_code} {r.text[:120]}"
            except requests.RequestException as exc:
                last = str(exc)
            time.sleep(2 * (attempt + 1))
        raise RuntimeError(last)

    return push


def camera_zones(zones_dir: Path, camera: str) -> str | None:
    """Ignore-zone file of one camera (<zones_dir>/<camera>.yaml), set when the camera is installed; None if absent."""
    if not CAMERA_RE.match(camera):
        return None
    path = zones_dir / f"{camera}.yaml"
    return str(path) if path.is_file() else None


def live_config(yaml_cfg: dict) -> dict:
    """tile_infer settings for a live stream: the warm-up skips the HLS burst, and live_threshold (if set) replaces threshold."""
    live = {**yaml_cfg, "warmup_sec": yaml_cfg.get("live_warmup_sec", 0.0)}
    if yaml_cfg.get("live_threshold") is not None:
        live["threshold"] = float(yaml_cfg["live_threshold"])
    return live


def make_runner(args):
    """Loads the model once and returns the blocking function JobManager calls for each job."""
    import torch
    from ml.accident import inference_tiles as IT
    from ml.accident import tile_scan as TS

    # live streams skip the first seconds (HLS segments arrive in a burst at start)
    cfg = TS.TileInferConfig.from_dict(live_config(IT.CFG_YAML))
    weights = Path(args.weights)
    if not weights.is_absolute():
        weights = PROJECT_ROOT / weights
    device = args.device or ("cuda" if torch.cuda.is_available() else "cpu")
    model = IT.TileModel(str(weights), device, cfg.amp, cfg.batch)
    out_root = Path(args.out) if Path(args.out).is_absolute() else PROJECT_ROOT / args.out

    zones_dir = Path(IT.CFG_YAML.get("zones_dir") or "ml/accident/zones")
    if not zones_dir.is_absolute():
        zones_dir = PROJECT_ROOT / zones_dir

    def runner(url, camera, stop_event, status, on_event):
        zones = camera_zones(zones_dir, camera)
        status["zones"] = bool(zones)
        ns = argparse.Namespace(weights=str(weights), out=str(out_root), no_show=True, save=False, max_width=1280,
                                zones=zones, device=device, no_evidence=False, camera_name=camera, stop_event=stop_event,
                                status=status, on_event=on_event, headless_live=True, run_name=status.get("run_id"))
        return IT.run_video(url, model, cfg, ns, out_root)

    runner.info = {"weights": weights.name, "device": device}
    return runner


def make_handler(manager: JobManager, token: str, info: dict, allow_files: bool):
    class Handler(BaseHTTPRequestHandler):
        server_version = "AccidentLiveWorker"

        def log_message(self, fmt, *a):  # quiet
            sys.stderr.write("%s - %s\n" % (self.address_string(), fmt % a))

        def _send(self, code: int, body: dict):
            data = json.dumps(body, ensure_ascii=False).encode("utf-8")
            self.send_response(code)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)

        def _authorized(self) -> bool:
            header = self.headers.get("Authorization", "")
            ok = bool(token) and header.startswith("Bearer ") and hmac.compare_digest(header[7:].encode(), token.encode())
            if not ok:
                self._send(401, {"error": "unauthorized"})
            return ok

        def _body(self) -> dict:
            try:
                length = min(int(self.headers.get("Content-Length") or 0), 4096)
                data = json.loads(self.rfile.read(length) or b"{}")
                return data if isinstance(data, dict) else {}
            except Exception:
                return {}

        def do_GET(self):
            if not self._authorized():
                return
            if self.path == "/health":
                self._send(200, {"ready": True, "running": manager.running(), **info})
            elif self.path == "/status":
                self._send(200, manager.snapshot())
            else:
                self._send(404, {"error": "not found"})

        def do_POST(self):
            if not self._authorized():
                return
            if self.path == "/stop":
                manager.stop()
                self._send(200, {"ok": True})
            elif self.path == "/start":
                body = self._body()
                camera, url = str(body.get("camera", "")), str(body.get("stream_url", ""))
                if not CAMERA_RE.match(camera):
                    return self._send(422, {"error": "camera không hợp lệ"})
                if not (url.startswith(STREAM_PREFIXES) or (allow_files and Path(url).is_file())):
                    return self._send(422, {"error": "stream_url phải là https:// hoặc rtsp://"})
                try:
                    manager.start(camera, url)
                except Busy as busy:
                    return self._send(409, {"error": "worker đang theo dõi camera khác", "camera": str(busy)})
                self._send(202, {"ok": True, "camera": camera})
            else:
                self._send(404, {"error": "not found"})

    return Handler


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--host", default="127.0.0.1")
    ap.add_argument("--port", type=int, default=int(os.environ.get("ACCIDENT_WORKER_PORT", "8093")))
    ap.add_argument("--web-url", default=os.environ.get("ACCIDENT_WEB_URL", "http://127.0.0.1:8000"))
    ap.add_argument("--token", default=os.environ.get("ACCIDENT_API_TOKEN", ""), help="default: env ACCIDENT_API_TOKEN")
    ap.add_argument("--weights", default="ml/models/accident/x3d_tiles_best.pt")
    ap.add_argument("--out", default="ml/runs/accident-live")
    ap.add_argument("--device", default=None)
    ap.add_argument("--allow-files", action="store_true", help="development only: accept local video files as stream_url")
    args = ap.parse_args()
    if not args.token:
        print("Missing token: set ACCIDENT_API_TOKEN or pass --token", file=sys.stderr)
        return 2

    runner = make_runner(args)
    manager = JobManager(runner, make_push(args.web_url, args.token))
    handler = make_handler(manager, args.token, {"model": runner.info["weights"], "device": runner.info["device"]}, args.allow_files)
    server = ThreadingHTTPServer((args.host, args.port), handler)
    print(f"Accident live worker ready on http://{args.host}:{args.port} (model {runner.info['weights']} on {runner.info['device']}), "
          f"pushing to {args.web_url}")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        manager.stop()
    return 0


if __name__ == "__main__":
    sys.exit(main())
