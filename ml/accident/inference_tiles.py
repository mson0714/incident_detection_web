"""
Demo / batch inference for the tile-scan accident model (notebook 07b, x3d_tiles_best.pt).

How it works
    Every 0.5 s the last 4 s of video (16 frames @ 4 fps) are cut into the fixed tile grid used in training
    (3 tile sizes = 1, 1/2, 1/3 of the frame's short side, 50% overlap -> 74 tiles at 16:9). Tiles without
    motion are skipped; the rest are scored by X3D-S. Alarm rule (accuracy first, alarms come late):
        1. TRIGGER  one tile has >= k of its last n windows with P >= threshold     -> orange box
        2. VERIFY   the place is watched `verify_sec` more and must stay hot         -> red box = ACCIDENT
        3. one alarm per place, muted for `cooldown_sec`
    Defaults: ml/accident/config.yaml, section `tile_infer` (all can be overridden on the command line).

Usage (from the project root):
    py -3.12 -m ml.accident.inference_tiles --source data/test/accident/test1.mp4
    py -3.12 -m ml.accident.inference_tiles --source data/test/accident --no-show          # whole folder
    py -3.12 -m ml.accident.inference_tiles --source video.mp4 --save                      # + annotated video
    py -3.12 -m ml.accident.inference_tiles --source 0                                     # webcam (lags: offline-style)
Keys in the window: q = quit, space = pause, n = next video.
The window plays at the video's own speed; the model runs in a background thread, so boxes may trail the
picture by up to ~1 s. If the model is slower than the video (big busy scenes), playback slows down evenly
(HUD "play x0.8") instead of skipping windows, so alarms are the same as in batch mode.

Outputs: outputs/accident/tiles/<video>/
    events.json        confirmed accidents as PipelineEvent dicts (+ the rule's details)
    suspicions.json    every trigger and its verdict (confirmed / rejected)
    tile_scores.csv    P(accident) of every scored tile at every step (for tuning)
    summary.json       timing and counts;  ev<N>.jpg / ev<N>.mp4 evidence;  annotated.mp4 with --save
"""
from __future__ import annotations

import argparse
import collections
import csv
import json
import queue
import sys
import threading
import time
from pathlib import Path

import cv2
import numpy as np
import torch
import torch.nn as nn
import yaml

PROJECT_ROOT = Path(__file__).resolve().parents[2]
if str(PROJECT_ROOT) not in sys.path:
    sys.path.insert(0, str(PROJECT_ROOT))

from ml.accident import crops as C
from ml.accident import tile_scan as TS
from ml.common.event_schema import BoundingBox, PipelineEvent

VIDEO_EXT = {".mp4", ".avi", ".mov", ".mkv", ".asf", ".ts", ".flv", ".wmv", ".m4v", ".webm"}


def load_cfg() -> dict:
    try:
        return yaml.safe_load((PROJECT_ROOT / "ml" / "accident" / "config.yaml").read_text(encoding="utf-8")).get("tile_infer") or {}
    except Exception:
        return {}


CFG_YAML = load_cfg()


def parse_args():
    d = TS.TileInferConfig.from_dict(CFG_YAML)
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--source", required=True, help="video file, folder of videos, webcam index or rtsp/http URL")
    ap.add_argument("--weights", default=CFG_YAML.get("weights", "ml/models/accident/x3d_tiles_best.pt"))
    ap.add_argument("--out", default="ml/runs/accident-tiles", help="output root folder")
    ap.add_argument("--no-show", action="store_true", help="no window (batch mode)")
    ap.add_argument("--save", action="store_true", help="write annotated.mp4")
    ap.add_argument("--max-width", type=int, default=1280, help="display / annotated video width")
    ap.add_argument("--zones", default=None, help="YAML with ignore_zones: polygons in original pixels")
    ap.add_argument("--device", default="cuda" if torch.cuda.is_available() else "cpu")
    ap.add_argument("--no-evidence", action="store_true", help="do not write ev<N>.jpg/.mp4")
    g = ap.add_argument_group("rule (defaults from ml/accident/config.yaml: tile_infer)")
    g.add_argument("--step", type=float, default=d.step_sec, help="seconds between scorings")
    g.add_argument("--threshold", type=float, default=d.threshold)
    g.add_argument("--k", type=int, default=d.k)
    g.add_argument("--n", type=int, default=d.n)
    g.add_argument("--verify-sec", type=float, default=d.verify_sec)
    g.add_argument("--keep-level", type=float, default=d.keep_level)
    g.add_argument("--keep-ratio", type=float, default=d.keep_ratio)
    g.add_argument("--cooldown", type=float, default=d.cooldown_sec)
    g.add_argument("--motion-min", type=float, default=d.motion_min)
    g.add_argument("--max-tiles", type=int, default=d.max_tiles)
    g.add_argument("--aftermath-min-change", type=float, default=d.aftermath_min_change,
                   help="reject an alarm whose place changed less than this share (0 = off, still logged)")
    g.add_argument("--trigger-max-scale", type=float, default=d.trigger_max_scale,
                   help="tiles larger than this share of the whole-frame tile cannot start an alarm")
    g.add_argument("--warmup-sec", type=float, default=d.warmup_sec, help="no hits from windows ending before this")
    args = ap.parse_args()
    cfg = TS.TileInferConfig.from_dict({**CFG_YAML, "step_sec": args.step, "threshold": args.threshold, "k": args.k,
                                        "n": args.n, "verify_sec": args.verify_sec, "keep_level": args.keep_level,
                                        "keep_ratio": args.keep_ratio, "cooldown_sec": args.cooldown,
                                        "motion_min": args.motion_min, "max_tiles": args.max_tiles,
                                        "aftermath_min_change": args.aftermath_min_change,
                                        "trigger_max_scale": args.trigger_max_scale, "warmup_sec": args.warmup_sec})
    return args, cfg


# --------------------------------------------------------------------------- #
# Model                                                                        #
# --------------------------------------------------------------------------- #


class TileModel:
    def __init__(self, weights: str, device: str, amp: bool, batch: int):
        path = Path(weights)
        if not path.is_absolute():
            path = PROJECT_ROOT / path
        ck = torch.load(path, map_location="cpu", weights_only=False)
        if ck.get("kind") != "tiles":
            print(f"⚠️  checkpoint kind = {ck.get('kind')!r}, expected 'tiles' (notebook 07b)")
        self.ck = ck
        self.classes = list(ck.get("classes", ["normal", "accident"]))
        self.acc_idx = self.classes.index("accident")
        self.frames = int(ck.get("frames", 16))
        self.fps = float(ck.get("sample_fps", 4))
        self.size = int(ck.get("input_size", 160))
        tcfg = ck.get("tiles") or {}
        self.scales = list(tcfg.get("scales", [1.0, 0.5, 0.3333]))
        self.overlap = float(tcfg.get("overlap", 0.5))
        m = torch.hub.load("facebookresearch/pytorchvideo", ck.get("arch", "x3d_s"), pretrained=False,
                           trust_repo=True, skip_validation=True, verbose=False)
        m.blocks[-1].proj = nn.Linear(m.blocks[-1].proj.in_features, len(self.classes))
        m.load_state_dict(ck["model_state"])
        self.model = m.to(device).eval()
        self.device = device
        self.amp = amp and device.startswith("cuda")
        self.batch = max(1, int(batch))
        self.mean = torch.tensor(ck.get("mean", [0.45] * 3), device=device).view(1, 3, 1, 1, 1)
        self.std = torch.tensor(ck.get("std", [0.225] * 3), device=device).view(1, 3, 1, 1, 1)
        # warm-up (cuDNN autotune, CUDA context) so the first real step does not freeze the picture
        dummy = np.zeros((self.batch, self.frames, self.size, self.size, 3), np.uint8)
        self.score(dummy)
        t = time.perf_counter()
        self.score(dummy)
        self.sec_per_tile = (time.perf_counter() - t) / self.batch
        print(f"Model: {path.name} | epoch {ck.get('epoch')} | val AUROC {ck.get('val_metrics', {}).get('auroc', float('nan')):.3f}"
              f" | {self.frames} frames @ {self.fps:g} fps, {self.size}px | grid scales {self.scales}, overlap {self.overlap}"
              f" | {device}{' fp16' if self.amp else ''}")

    @torch.no_grad()
    def score(self, clips: np.ndarray) -> np.ndarray:
        """clips [N, T, S, S, 3] RGB uint8 -> P(accident) [N]."""
        out = []
        for a in range(0, len(clips), self.batch):
            x = torch.from_numpy(clips[a:a + self.batch]).to(self.device, non_blocking=True)
            x = x.permute(0, 4, 1, 2, 3).contiguous().float().div_(255)      # .contiguous(): see notebook 02 notes
            x = (x - self.mean) / self.std
            with torch.autocast("cuda", dtype=torch.float16, enabled=self.amp):
                logits = self.model(x)
            out.append(torch.softmax(logits.float(), dim=1)[:, self.acc_idx].cpu().numpy())
        return np.concatenate(out) if out else np.zeros(0, np.float32)


# --------------------------------------------------------------------------- #
# Drawing                                                                      #
# --------------------------------------------------------------------------- #


def p_color(p: float) -> tuple[int, int, int]:
    """Yellow (0.5) -> red (1.0), BGR."""
    a = float(np.clip((p - 0.5) / 0.5, 0, 1))
    return (0, int(round(230 * (1 - a))), 255)


def draw(frame: np.ndarray, sc: float, tiles, last_probs, cfg, active: list, recent: list, t: float,
         hud: str) -> np.ndarray:
    img = cv2.resize(frame, (round(frame.shape[1] * sc), round(frame.shape[0] * sc)), interpolation=cv2.INTER_AREA) \
        if sc != 1.0 else frame.copy()
    B = lambda b: tuple(int(round(v * sc)) for v in b)
    if last_probs is not None:
        idx = [i for i in np.argsort(-np.nan_to_num(last_probs, nan=0)) if np.nan_to_num(last_probs[i]) >= cfg.display_min_p]
        for r, i in enumerate(idx[:12]):
            x0, y0, x1, y1 = B(tiles[i])
            cv2.rectangle(img, (x0, y0), (x1, y1), p_color(last_probs[i]), 1)
            if r < 3:
                cv2.putText(img, f"{last_probs[i]:.2f}", (x0 + 3, y0 + 14), cv2.FONT_HERSHEY_SIMPLEX, 0.45,
                            p_color(last_probs[i]), 1, cv2.LINE_AA)
    for s in active:
        x0, y0, x1, y1 = B(tiles[s["tile"]])
        cv2.rectangle(img, (x0, y0), (x1, y1), (0, 140, 255), 3)
        el = min(cfg.verify_sec, max(0.0, t - s["t_trigger"]))
        txt = f"VERIFYING {el:.1f}/{cfg.verify_sec:.1f}s keep {s['keep_ratio']:.0%}"
        cv2.putText(img, txt, (x0 + 3, max(18, y0 - 6)), cv2.FONT_HERSHEY_SIMPLEX, 0.55, (0, 140, 255), 2, cv2.LINE_AA)
    banner = None
    for ev in recent:
        if t - ev["t"] <= 8.0:
            x0, y0, x1, y1 = B(ev["box"])
            for eb in ev.get("extra_boxes", []):
                ex0, ey0, ex1, ey1 = B(eb)
                cv2.rectangle(img, (ex0, ey0), (ex1, ey1), (0, 0, 255), 2)
            cv2.rectangle(img, (x0, y0), (x1, y1), (0, 0, 255), 4)
            cv2.putText(img, f"ACCIDENT #{ev['sid']} p={ev['score']:.2f}", (x0 + 3, max(18, y0 - 6)),
                        cv2.FONT_HERSHEY_SIMPLEX, 0.65, (0, 0, 255), 2, cv2.LINE_AA)
            banner = ev
    cv2.rectangle(img, (0, 0), (img.shape[1], 26), (0, 0, 0), -1)
    cv2.putText(img, hud, (6, 18), cv2.FONT_HERSHEY_SIMPLEX, 0.5, (255, 255, 255), 1, cv2.LINE_AA)
    if banner is not None:
        cv2.rectangle(img, (0, img.shape[0] - 34), (img.shape[1], img.shape[0]), (0, 0, 200), -1)
        cv2.putText(img, f"ACCIDENT CONFIRMED  t={banner['t']:.1f}s  (first hit {banner['t_first_hit']:.1f}s)",
                    (8, img.shape[0] - 10), cv2.FONT_HERSHEY_SIMPLEX, 0.7, (255, 255, 255), 2, cv2.LINE_AA)
    return img


def load_zones(path, w, h):
    if not path:
        return []
    d = yaml.safe_load(Path(path).read_text(encoding="utf-8")) or {}
    return [np.asarray(z, np.float32).reshape(-1, 1, 2) for z in d.get("ignore_zones", [])]


# --------------------------------------------------------------------------- #
# One video                                                                    #
# --------------------------------------------------------------------------- #


class EvidenceWriter:
    """Keeps the last clip_pre_sec of small frames; on an alarm, collects clip_post_sec more and writes ev<N>.mp4."""

    def __init__(self, fps: float, cfg: TS.TileInferConfig, enabled: bool):
        self.fps, self.cfg, self.enabled = fps, cfg, enabled
        self.ring = collections.deque(maxlen=max(1, int(round(cfg.clip_pre_sec * fps))))
        self.times = collections.deque(maxlen=self.ring.maxlen)   # video time of each ring frame
        self.pending: list[dict] = []
        self.threads: list[threading.Thread] = []

    def small(self, frame):
        w = frame.shape[1]
        if w <= self.cfg.evidence_max_width:
            return frame.copy()
        s = self.cfg.evidence_max_width / w
        return cv2.resize(frame, (self.cfg.evidence_max_width, round(frame.shape[0] * s)), interpolation=cv2.INTER_AREA)

    def at(self, t: float):
        """The kept frame closest to video time t (None when nothing is kept)."""
        if not self.times:
            return None
        i = int(np.argmin([abs(tt - t) for tt in self.times]))
        return self.ring[i]

    def push(self, frame_annot, t: float = 0.0):
        if not self.enabled:
            return
        f = self.small(frame_annot)
        self.ring.append(f)
        self.times.append(t)
        for p in self.pending:
            p["frames"].append(f)
            p["left"] -= 1
        for p in [p for p in self.pending if p["left"] <= 0]:
            self._write(p)
        self.pending = [p for p in self.pending if p["left"] > 0]

    def start(self, path: Path):
        if self.enabled:
            self.pending.append(dict(path=path, frames=list(self.ring), left=int(round(self.cfg.clip_post_sec * self.fps))))

    def flush(self):
        for p in self.pending:
            self._write(p)
        self.pending = []
        for th in self.threads:
            th.join()
        self.threads = []

    def _write(self, p):
        # encoding ~10 s of video takes ~0.5 s: do it off the display thread so the picture does not freeze
        th = threading.Thread(target=self._write_now, args=(p,), daemon=False)
        th.start()
        self.threads.append(th)

    def _write_now(self, p):
        if not p["frames"]:
            return
        h, w = p["frames"][0].shape[:2]
        vw = cv2.VideoWriter(str(p["path"]), cv2.VideoWriter_fourcc(*"mp4v"), self.fps, (w, h))
        for f in p["frames"]:
            vw.write(f)
        vw.release()


def evidence_image(evid: "EvidenceWriter", ev: dict, now_img, window_sec: float):
    """Evidence JPEG: the moment the model first suspected the place (middle of the first hitting window, where the
    event most likely is) above the picture at confirmation, so an operator can see what triggered the alarm."""
    now = evid.small(now_img)
    then = evid.at(ev["t_first_hit"] - window_sec / 2)
    if then is None or then.shape != now.shape:
        return now
    then = then.copy()
    label = f"SUSPECTED AROUND t={ev['t_first_hit'] - window_sec / 2:.1f}s"
    cv2.rectangle(then, (0, then.shape[0] - 30), (then.shape[1], then.shape[0]), (0, 120, 255), -1)
    cv2.putText(then, label, (8, then.shape[0] - 9), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (255, 255, 255), 2, cv2.LINE_AA)
    return np.vstack([then, now])


def to_pipeline_event(ev: dict, source_id: str, fps: float, out_dir: Path) -> dict:
    x0, y0, x1, y1 = ev["box"]
    pe = PipelineEvent(event_type="traffic_incident", timestamp_start=ev["t_first_hit"], timestamp_end=ev["t"],
                       frame_start=int(round(ev["t_first_hit"] * fps)), frame_end=int(round(ev["t"] * fps)),
                       source_id=source_id, stage1_flagged=False, stage2_score=ev["peak"],
                       incident_score=ev["score"], bbox=BoundingBox(float(x0), float(y0), float(x1), float(y1)),
                       evidence_clip_path=ev.get("clip"), thumbnail_path=ev.get("thumb"))
    d = pe.to_dict()
    d["time_base"] = "video_seconds"
    d["rule"] = {k: ev.get(k) for k in ("sid", "t_trigger", "keep_ratio", "steps", "trigger_probs", "loc_probs", "reason",
                                         "extra_boxes", "check")}
    return d


class ScanWorker(threading.Thread):
    """Cuts the tiles of each sampled frame, scores a window every step and runs the alarm rule, off the display
    thread. The queue is bounded: when the model is slower than the video, the reader waits (playback slows
    down) instead of dropping windows, so the result is the same as a frame-by-frame offline run."""

    def __init__(self, model: "TileModel", cfg: TS.TileInferConfig, tiles, blocked, wcsv, out_dir: Path,
                 no_evidence: bool, max_queue: int):
        super().__init__(daemon=True)
        self.model, self.cfg, self.tiles, self.blocked = model, cfg, tiles, blocked
        self.wcsv, self.out_dir, self.no_evidence = wcsv, out_dir, no_evidence
        self.T = model.frames
        # gray history for the aftermath check: before window + 4 s event window + trigger/verify time + margin
        keep_sec = cfg.aftermath_before_sec + self.T / model.fps + cfg.n * cfg.step_sec + cfg.verify_sec + 4.0
        self.gray_hist = collections.deque(maxlen=max(4, int(np.ceil(keep_sec * model.fps))))
        self.decider = TS.TileDecider(cfg, tiles, check=self._aftermath)
        self.step_samples = max(1, int(round(cfg.step_sec * model.fps)))
        self.short = min(tiles[0][2] - tiles[0][0], tiles[0][3] - tiles[0][1])   # tile 0 = scale 1.0 = short side
        self.q: queue.Queue = queue.Queue(maxsize=max(1, max_queue))
        self.lock = threading.Lock()
        self.buf = collections.deque(maxlen=self.T)
        self.g = 0
        self.error = None
        # state read by the display thread (under lock)
        self.last_probs = None
        self.active: list[dict] = []
        self.recent: list[dict] = []
        self.all_events: list[dict] = []
        self.suspicions: list[dict] = []
        self.step_ms: list[float] = []
        self.n_scored: list[int] = []
        self.last_t_end = 0.0
        self.work_acc = 0.0                  # worker busy time since the last step (cutting + scoring)
        self.step_work: list[float] = []

    def speed(self) -> float:
        """Playback speed the model can keep up with (1 = real time): step_sec / busy time per step."""
        with self.lock:
            w = self.step_work[-8:]
        if len(w) < 2:                       # before the first measured steps: guess from the warm-up timing
            guess = len(self.tiles) * self.model.sec_per_tile * 1.3
            return float(min(1.0, self.cfg.step_sec / max(guess, 1e-6)))
        return float(min(1.0, self.cfg.step_sec / (np.mean(w) * 1.1)))

    def submit(self, frame_bgr: np.ndarray):
        if self.error is not None:
            raise RuntimeError("scan worker failed") from self.error
        self.q.put(frame_bgr)                 # blocks when the model is behind (no window is skipped)

    def close(self, t_end: float) -> list[dict]:
        self.q.put(None)
        self.join()
        if self.error is not None:
            raise RuntimeError("scan worker failed") from self.error
        out = []
        for ev in self.decider.finish(t_end):
            self._handle(ev)
            out.append(ev)
        return out

    def run(self):
        try:
            while True:
                item = self.q.get()
                try:
                    if item is None:
                        return
                    t_in = time.perf_counter()
                    stepped = self._sample(item)
                    self.work_acc += time.perf_counter() - t_in
                    if stepped:
                        with self.lock:
                            self.step_work.append(self.work_acc)
                        self.work_acc = 0.0
                finally:
                    self.q.task_done()
        except Exception as e:                # surfaced in the display thread
            self.error = e
            while True:                       # keep draining so the reader never blocks forever
                item = self.q.get()
                self.q.task_done()
                if item is None:
                    return

    def _sample(self, frame):
        m, cfg, tiles = self.model, self.cfg, self.tiles
        rgb = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
        gray, gscale = TS.small_gray(frame)
        self.buf.append((TS.cut_tiles(rgb, tiles, m.size), gray, gscale))
        self.g += 1
        self.gray_hist.append((self.g / m.fps, gray))
        self.gscale = gscale
        if len(self.buf) < self.T or (self.g - self.T) % self.step_samples:
            return False
        t_end = (self.g - self.T) / m.fps + self.T / m.fps      # window start + 4 s (training convention)
        ts = time.time()
        motion = C.tile_motion(np.stack([b[1] for b in self.buf]), self.buf[-1][2], tiles)
        motion[self.blocked] = -1.0
        sel = TS.select_tiles(motion, cfg.motion_min, cfg.max_tiles, self.decider.must_score())
        sel = sel[~self.blocked[sel]] if len(sel) else sel
        probs = np.full(len(tiles), np.nan)
        if len(sel):
            clips = np.stack([np.stack([b[0][i] for b in self.buf]) for i in sel])
            probs[sel] = m.score(clips)
            for i in sel:
                x0, y0, x1, y1 = tiles[i]
                self.wcsv.writerow([f"{t_end:.2f}", int(i), round((x1 - x0) / self.short, 3), x0, y0, x1, y1,
                                    round(float(motion[i]), 2), round(float(probs[i]), 4)])
        evs = self.decider.update(t_end, probs)
        with self.lock:
            self.step_ms.append((time.time() - ts) * 1000)
            self.n_scored.append(len(sel))
            self.last_probs = probs
            self.last_t_end = t_end
            for ev in evs:
                self._handle(ev)
            self.active = [dict(tile=s.tile, t_trigger=s.t_trigger, keep_ratio=s.keep_ratio) for s in self.decider.active]
        return True

    def _aftermath(self, tile: int, t_first_hit: float, t: float):
        """Did the suspected place change between before the event and now? (TileDecider check hook)"""
        cfg = self.cfg
        start = t_first_hit - self.T / self.model.fps          # the first hitting window began here
        before = [g for tt, g in self.gray_hist if start - cfg.aftermath_before_sec - 1e-6 <= tt <= start + 1e-6]
        after = [g for tt, g in self.gray_hist if t - cfg.aftermath_after_sec - 1e-6 <= tt <= t + 1e-6]
        if len(before) < 2 or not after:
            return True, dict(aftermath="no history")
        box = [v * self.gscale for v in self.tiles[tile]]
        change = TS.aftermath_change(before, after, box, cfg.aftermath_diff)
        ok = cfg.aftermath_min_change <= 0 or change >= cfg.aftermath_min_change
        return ok, dict(aftermath_change=round(change, 4), aftermath_min=cfg.aftermath_min_change)

    def _handle(self, ev: dict):
        self.suspicions.append(ev)
        if ev["type"] == "confirmed":
            k = len(self.all_events) + 1
            if not self.no_evidence:
                ev["clip"] = str(self.out_dir / f"ev{k}.mp4")
                ev["thumb"] = str(self.out_dir / f"ev{k}.jpg")
            self.recent.append(ev)
            self.all_events.append(ev)
            print(f"   🚨 ACCIDENT #{k} at t={ev['t']:.1f}s (first hit {ev['t_first_hit']:.1f}s) "
                  f"tile {ev['box']} score {ev['score']:.2f} keep {ev['keep_ratio']:.0%} {ev.get('check', {})}")
        elif ev["type"] == "suspect":
            print(f"   ⚠️  suspect #{ev['sid']} at t={ev['t']:.1f}s tile {ev['box']} probs {ev['trigger_probs']}")
        elif ev["type"] == "merged":
            print(f"   +  hot place {ev['box']} at t={ev['t']:.1f}s attached to alarm #{ev['sid']} (same incident)")
        else:
            why = f", change {ev['check'].get('aftermath_change')}" if ev.get("reason", "").startswith("aftermath") else ""
            print(f"   ✓  suspect #{ev['sid']} rejected at t={ev['t']:.1f}s (keep {ev['keep_ratio']:.0%}{why})")

    def snapshot(self):
        with self.lock:
            return (self.last_probs, list(self.active), list(self.recent),
                    self.n_scored[-1] if self.n_scored else 0, self.step_ms[-1] if self.step_ms else 0.0,
                    len(self.all_events), self.last_t_end)


def run_video(src, model: TileModel, cfg: TS.TileInferConfig, args, out_root: Path) -> dict:
    """Optional hooks used by ml/accident/live_worker.py (all read with getattr, so the CLI is unchanged):
    args.camera_name (folder/source id), args.stop_event (threading.Event), args.status (dict updated about once a
    second), args.on_event(pipeline_event_dict, evidence_jpg_or_None) called once per confirmed accident,
    args.headless_live (live stream without a window: the reader runs up to ~2 s ahead of the model)."""
    live = isinstance(src, int) or str(src).startswith(("rtsp:", "http:", "https:"))
    name = f"cam{src}" if isinstance(src, int) else (Path(str(src)).stem if not live else "stream")
    name = getattr(args, "camera_name", None) or name
    stop_event, status, on_event = getattr(args, "stop_event", None), getattr(args, "status", None), getattr(args, "on_event", None)
    headless_live = bool(getattr(args, "headless_live", False)) and live
    stream_clock = not isinstance(src, int)              # see the sampling loop below
    if live and not isinstance(src, int):
        # slow public origins (Wowza from far away) need more than OpenCV's default 30 s to deliver the first segment
        cap = cv2.VideoCapture(str(src), cv2.CAP_FFMPEG, [cv2.CAP_PROP_OPEN_TIMEOUT_MSEC, 90000, cv2.CAP_PROP_READ_TIMEOUT_MSEC, 30000])
    else:
        cap = cv2.VideoCapture(src if isinstance(src, int) else str(src))
    if not cap.isOpened():
        print(f"❌ cannot open {src}")
        return dict(video=name, error="cannot open")
    src_fps = cap.get(cv2.CAP_PROP_FPS) or 0.0
    if src_fps <= 1 or src_fps > 240:
        src_fps = 25.0
    ok, frame = cap.read()
    if not ok:
        print(f"❌ no frame in {src}")
        return dict(video=name, error="no frame")
    H, W = frame.shape[:2]
    tiles = C.tile_grid(W, H, model.scales, model.overlap)
    zones = load_zones(args.zones, W, H)
    blocked = np.array([any(cv2.pointPolygonTest(z, ((x0 + x1) / 2, (y0 + y1) / 2), False) >= 0 for z in zones)
                        for x0, y0, x1, y1 in tiles], bool) if zones else np.zeros(len(tiles), bool)
    out_dir = out_root / name
    if getattr(args, "run_name", None):                 # live worker: one folder per run, earlier runs are kept
        out_dir = out_dir / args.run_name
    out_dir.mkdir(parents=True, exist_ok=True)
    sc = min(1.0, args.max_width / float(W))
    evid = EvidenceWriter(src_fps, cfg, enabled=not args.no_evidence)
    writer = None
    if args.save:
        writer = cv2.VideoWriter(str(out_dir / "annotated.mp4"), cv2.VideoWriter_fourcc(*"mp4v"), src_fps,
                                 (round(W * sc), round(H * sc)))
    fcsv = open(out_dir / "tile_scores.csv", "w", newline="", encoding="utf-8")
    wcsv = csv.writer(fcsv)
    wcsv.writerow(["t_end", "tile", "scale", "x0", "y0", "x1", "y1", "motion", "p"])
    # window mode: the reader may run up to ~2 s of video ahead of the model (smooth picture, boxes trail a bit);
    # batch mode (--no-show): wait for every sample so boxes line up exactly with their frames in annotated.mp4
    show = not args.no_show
    worker = ScanWorker(model, cfg, tiles, blocked, wcsv, out_dir, args.no_evidence,
                        max_queue=int(2 * model.fps) if (show or headless_live) else 1)
    worker.start()
    print(f"\n▶ {name}: {W}x{H} @ {src_fps:.2f} fps | {len(tiles)} tiles"
          f"{f' ({int(blocked.sum())} in ignore zones)' if zones else ''} | rule {cfg.k}/{cfg.n} @ {cfg.threshold}"
          f", verify {cfg.verify_sec}s, step {cfg.step_sec}s")

    idx, g, t0_wall = 0, 0, time.time()
    due = time.perf_counter()                # when the next frame should be shown (window mode)
    speed = 1.0
    t_now = 0.0
    paused, quit_all, next_video = False, False, False
    need_img = writer is not None or show or not args.no_evidence
    thumbs_done: set = set()
    pushed, status_at = 0, 0.0
    try:
        while True:
            if stop_event is not None and stop_event.is_set():
                break
            # Files and URL streams (HLS/RTSP) run on stream time = frames received / stream fps, as in training.
            # Wall-clock time is only used for webcams: on a stream, a network stall blocks cap.read() and a
            # wall clock then feeds the same frame several times and jumps ahead afterwards; the model reads
            # that freeze-then-jerk as a crash (all CMR-0398 night false alarms of 12/12 lined up with stalls).
            t_now = idx / src_fps if stream_clock else (time.time() - t0_wall)
            # sample the 4 fps grid: grid time g/fps takes the latest frame at or before it (as in training)
            while (int(np.floor(g / model.fps * src_fps + 1e-6)) <= idx) if stream_clock else (g / model.fps <= t_now + 1e-6):
                worker.submit(frame)
                g += 1
                if not show and not headless_live:
                    worker.q.join()
            if need_img:
                probs, active, recent, n_sc, ms, n_al, t_res = worker.snapshot()
                hud = (f"{name}  t={t_now:6.1f}s | tiles {n_sc}/{len(tiles)} | {ms:4.0f} ms/step | max p "
                       f"{np.nanmax(probs) if probs is not None and np.isfinite(probs).any() else 0:.2f} | "
                       f"alarms {n_al}" + (f" | play x{speed:.2f}" if show and not live else ""))
                img = draw(frame, sc, tiles, probs, cfg, active, recent, t_now, hud)
                for ev in recent:
                    if ev.get("thumb") and ev["sid"] not in thumbs_done:
                        cv2.imwrite(ev["thumb"], evidence_image(evid, ev, img, worker.T / model.fps))
                        evid.start(Path(ev["clip"]))
                        thumbs_done.add(ev["sid"])
                evid.push(img, t_now)
                if writer is not None:
                    writer.write(img)
                if show:
                    cv2.imshow("accident tile scan", img)
                    wait_ms = 1
                    if not live and not paused:
                        # play at the speed the model keeps up with (smoothly slower instead of stop-and-go)
                        speed = worker.speed()
                        due += 1.0 / (src_fps * speed)
                        ahead = due - time.perf_counter()
                        if ahead > 0:
                            wait_ms = max(1, int(round(ahead * 1000)))
                        elif ahead < -0.25:        # fell behind: go on from here, no fast-forward
                            due = time.perf_counter()
                    key = cv2.waitKey(0 if paused else wait_ms) & 0xFF
                    if key == ord("q"):
                        quit_all = True
                    elif key == ord("n"):
                        next_video = True
                    elif key == ord(" "):
                        paused = not paused
                        due = time.perf_counter()
            if on_event is not None:
                while pushed < len(worker.all_events):
                    ev = worker.all_events[pushed]
                    if need_img and not args.no_evidence and ev["sid"] not in thumbs_done:
                        break                       # wait until the evidence image of this alarm is written
                    on_event(to_pipeline_event(ev, name, src_fps, out_dir), None if args.no_evidence else ev.get("thumb"))
                    pushed += 1
            if status is not None and time.time() - status_at >= 1.0:
                status_at = time.time()
                probs, _a, _r, n_sc, ms, n_al, _t = worker.snapshot()
                status.update(t=round(t_now, 1), lag_sec=round(time.time() - t0_wall - t_now, 1), step_ms=round(ms), alarms=n_al, tiles_scored=n_sc, tiles=len(tiles),
                              max_p=round(float(np.nanmax(probs)), 3) if probs is not None and np.isfinite(probs).any() else 0.0)
            if quit_all or next_video:
                break
            ok, frame = cap.read()
            if not ok:
                if status is not None and live:
                    status["message"] = "Mất luồng video"
                break
            idx += 1
        worker.close(t_now)
    finally:
        cap.release()
        evid.flush()
        if writer is not None:
            writer.release()
        fcsv.close()
    all_events, suspicions, step_ms, n_scored = worker.all_events, worker.suspicions, worker.step_ms, worker.n_scored
    duration = idx / src_fps if not live else t_now
    events = [to_pipeline_event(e, name, src_fps, out_dir) for e in all_events]
    (out_dir / "events.json").write_text(json.dumps(events, indent=1, ensure_ascii=False), encoding="utf-8")
    (out_dir / "suspicions.json").write_text(json.dumps(suspicions, indent=1, ensure_ascii=False), encoding="utf-8")
    summary = dict(video=name, source=str(src), width=W, height=H, fps=round(src_fps, 3), duration_sec=round(duration, 1),
                   n_tiles=len(tiles), n_steps=len(step_ms), mean_tiles_scored=round(float(np.mean(n_scored)), 1) if n_scored else 0,
                   mean_step_ms=round(float(np.mean(step_ms)), 1) if step_ms else 0,
                   realtime_factor=round((float(np.mean(step_ms)) / 1000) / cfg.step_sec, 2) if step_ms else 0,
                   n_suspicions=sum(e["type"] == "suspect" for e in suspicions),
                   n_rejected=sum(e["type"] == "rejected" for e in suspicions), n_alarms=len(all_events),
                   alarm_times=[round(e["t"], 1) for e in all_events],
                   first_hit_times=[round(e["t_first_hit"], 1) for e in all_events],
                   wall_sec=round(time.time() - t0_wall, 1), rule=dict(vars(cfg)), weights=str(args.weights),
                   stopped_early=bool(quit_all or next_video))
    (out_dir / "summary.json").write_text(json.dumps(summary, indent=1, ensure_ascii=False), encoding="utf-8")
    print(f"   → {summary['n_alarms']} alarm(s), {summary['n_suspicions']} suspicion(s), "
          f"{summary['mean_step_ms']:.0f} ms/step for {summary['mean_tiles_scored']:.0f} tiles "
          f"(x{summary['realtime_factor']} realtime) | {out_dir}")
    summary["_quit"] = quit_all
    return summary


def main():
    args, cfg = parse_args()
    model = TileModel(args.weights, args.device, cfg.amp, cfg.batch)
    src = args.source
    if src.isdigit():
        sources = [int(src)]
    elif Path(src).is_dir():
        sources = sorted(p for p in Path(src).iterdir() if p.suffix.lower() in VIDEO_EXT)
    else:
        sources = [src]
    out_root = Path(args.out)
    if not out_root.is_absolute():
        out_root = PROJECT_ROOT / out_root
    rows = []
    for s in sources:
        r = run_video(s, model, cfg, args, out_root)
        rows.append(r)
        if r.get("_quit"):
            break
    if not args.no_show:
        cv2.destroyAllWindows()
    if len(rows) > 1:
        print("\n=== Summary ===")
        print(f"{'video':60s} {'dur':>6s} {'alarms':>6s} {'susp':>5s}  alarm times (s)")
        for r in rows:
            if "error" in r:
                print(f"{r['video'][:60]:60s} ERROR {r['error']}")
                continue
            print(f"{r['video'][:60]:60s} {r['duration_sec']:6.1f} {r['n_alarms']:6d} {r['n_suspicions']:5d}  {r['alarm_times']}")
        with open(out_root / "batch_summary.csv", "w", newline="", encoding="utf-8") as f:
            w = csv.writer(f)
            w.writerow(["video", "duration_sec", "n_alarms", "n_suspicions", "n_rejected", "alarm_times", "mean_step_ms"])
            for r in rows:
                if "error" not in r:
                    w.writerow([r["video"], r["duration_sec"], r["n_alarms"], r["n_suspicions"], r["n_rejected"],
                                " ".join(map(str, r["alarm_times"])), r["mean_step_ms"]])


if __name__ == "__main__":
    main()
