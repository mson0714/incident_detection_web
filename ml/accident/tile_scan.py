"""Tile-scan accident detection at inference time (model of notebook 07b, x3d_tiles_best.pt).

Every `step_sec` the last 4 s (16 frames @ 4 fps) are cut into the fixed tile grid of training
(crops.tile_grid with the checkpoint's scales/overlap), each tile is resized to 160 px and scored by X3D-S.

Decision (TileDecider), tuned for accuracy over latency:
  1. trigger : one tile has >= k windows with P >= threshold among its last n windows
               (the rule measured on the 07b validation set); tiles above `trigger_max_scale` (whole frame)
               cannot trigger, and on live streams windows before `warmup_sec` do not count;
  2. verify  : the place (that tile and the tiles overlapping it) is watched `verify_sec` more; it must
               stay >= keep_level in >= keep_ratio of the steps, otherwise the suspicion is dropped;
  3. confirm : one alarm per place; the place is muted for `cooldown_sec`.

Pure numpy / cv2 here (no torch), so the rule is unit-tested; the model runs in scripts/accident/inference_tiles.py.
Defaults: ml/accident/config.yaml, section `tile_infer`.
"""
from __future__ import annotations

from collections import deque
from dataclasses import dataclass, field
from typing import Callable, Optional, Sequence

import cv2
import numpy as np

from .crops import box_iou


@dataclass
class TileInferConfig:
    step_sec: float = 0.5
    threshold: float = 0.93
    k: int = 3
    n: int = 4
    verify_sec: float = 2.0
    keep_level: float = 0.5
    keep_ratio: float = 0.75
    related_iou: float = 0.25
    cooldown_sec: float = 30.0
    merge_sec: float = 10.0
    motion_min: float = 1.0
    max_tiles: int = 74
    batch: int = 32
    amp: bool = True
    display_min_p: float = 0.5
    clip_pre_sec: float = 8.0
    clip_post_sec: float = 3.0
    evidence_max_width: int = 960
    # aftermath check (0 = off): at confirmation the suspected place must look different from before the event
    aftermath_min_change: float = 0.0
    aftermath_before_sec: float = 3.0
    aftermath_after_sec: float = 1.5
    aftermath_diff: float = 25.0
    # tiles larger than this share of the largest tile side cannot START a suspicion (they still count while
    # a place is verified). 1.0 = every tile may trigger; 0.6 = whole-frame tiles may not.
    trigger_max_scale: float = 1.0
    # windows ending before this time (s since the start) cannot count as hits (0 = off). Used on live streams:
    # the first HLS segments arrive in a burst, so the first windows mix jumps and frozen frames.
    warmup_sec: float = 0.0

    @classmethod
    def from_dict(cls, d: Optional[dict]) -> "TileInferConfig":
        d = d or {}
        return cls(**{k: d[k] for k in cls.__dataclass_fields__ if k in d})


# --------------------------------------------------------------------------- #
# Tiles                                                                        #
# --------------------------------------------------------------------------- #


def cut_tiles(frame_rgb: np.ndarray, tiles: Sequence[Sequence[int]], size: int) -> np.ndarray:
    """[N, size, size, 3] uint8: every tile of one frame resized exactly like notebook 06b
    (decode_crop_tracks: INTER_AREA when shrinking, INTER_LINEAR when enlarging)."""
    out = np.empty((len(tiles), size, size, 3), np.uint8)
    for i, (x0, y0, x1, y1) in enumerate(tiles):
        crop = frame_rgb[int(y0):int(y1), int(x0):int(x1)]
        interp = cv2.INTER_AREA if (x1 - x0) > size else cv2.INTER_LINEAR
        out[i] = cv2.resize(crop, (size, size), interpolation=interp)
    return out


def small_gray(frame_bgr: np.ndarray, width: int = 160) -> tuple[np.ndarray, float]:
    """Gray frame `width` px wide (for the motion gate) and its scale small/original."""
    h, w = frame_bgr.shape[:2]
    s = width / float(w)
    g = cv2.cvtColor(cv2.resize(frame_bgr, (width, max(1, round(h * s))), interpolation=cv2.INTER_AREA),
                     cv2.COLOR_BGR2GRAY)
    return g, s


def aftermath_change(before: Sequence[np.ndarray], after: Sequence[np.ndarray], box_small: Sequence[float],
                     diff_level: float) -> float:
    """Share of the box (0..1) whose static picture changed: per-pixel median of the gray frames before the event
    vs after it (the median drops passing traffic and short glare), counted where |after - before| > diff_level.
    A crash leaves stopped vehicles or people behind; a car that only drove through leaves the place as it was."""
    b = np.median(np.stack(before).astype(np.float32), axis=0)
    a = np.median(np.stack(after).astype(np.float32), axis=0)
    h, w = b.shape[:2]
    x0, y0, x1, y1 = box_small
    x0, y0 = max(0, int(np.floor(x0))), max(0, int(np.floor(y0)))
    x1, y1 = min(w, int(np.ceil(x1))), min(h, int(np.ceil(y1)))
    if x1 <= x0 or y1 <= y0:
        return 1.0
    d = np.abs(a[y0:y1, x0:x1] - b[y0:y1, x0:x1])
    return float((d > diff_level).mean())


def related_matrix(tiles: Sequence[Sequence[float]], min_iou: float) -> np.ndarray:
    """[N, N] bool: tiles i and j look at the same place (IoU > min_iou, so 0 = any overlap, or the centre
    of the smaller tile lies inside the larger one). Diagonal is True."""
    n = len(tiles)
    rel = np.eye(n, dtype=bool)
    for i in range(n):
        for j in range(i + 1, n):
            a, b = tiles[i], tiles[j]
            small, big = (a, b) if (a[2] - a[0]) <= (b[2] - b[0]) else (b, a)
            cx, cy = (small[0] + small[2]) / 2, (small[1] + small[3]) / 2
            inside = big[0] <= cx <= big[2] and big[1] <= cy <= big[3]
            if inside or box_iou(a, b) > min_iou:
                rel[i, j] = rel[j, i] = True
    return rel


def select_tiles(motion: np.ndarray, motion_min: float, max_tiles: int, must: Sequence[int] = ()) -> np.ndarray:
    """Indices of the tiles to score this step: those with motion >= motion_min (most motion first, at most
    max_tiles), plus every tile in `must` (places under verification) regardless of motion."""
    order = np.argsort(-motion, kind="stable")
    keep = [int(i) for i in order if motion[i] >= motion_min][:max(0, int(max_tiles))]
    keep_set = set(keep) | {int(i) for i in must}
    return np.array(sorted(keep_set), dtype=np.int64)


# --------------------------------------------------------------------------- #
# Decision                                                                     #
# --------------------------------------------------------------------------- #


@dataclass
class Suspicion:
    sid: int
    tile: int
    t_trigger: float
    t_first_hit: float
    trigger_probs: list
    steps: int = 0
    kept: int = 0
    peak: float = 0.0
    loc_probs: list = field(default_factory=list)
    check: dict = field(default_factory=dict)

    @property
    def keep_ratio(self) -> float:
        return self.kept / self.steps if self.steps else 1.0


class TileDecider:
    """Per-tile k-of-n trigger + verification of the place + cooldown. Feed one step at a time:

        events = decider.update(t, probs)   # probs[N], NaN = tile not scored this step

    Each returned event is a dict with type 'suspect' | 'confirmed' | 'rejected' | 'merged'.
    `t` is the end time (s) of the 4 s window that produced `probs`.
    `rel` (optional) is a precomputed related_matrix(tiles, cfg.related_iou), to replay many clips fast.
    `check` (optional) is called as check(tile, t_first_hit, t) -> (ok, info) when a place passes verification;
    ok=False rejects it (used for the aftermath check, which needs the frames and so lives in the scanner).
    """

    def __init__(self, cfg: TileInferConfig, tiles: Sequence[Sequence[int]], rel: Optional[np.ndarray] = None,
                 check: Optional[Callable[[int, float, float], tuple]] = None):
        self.cfg = cfg
        self.check = check
        self.tiles = [tuple(int(v) for v in t) for t in tiles]
        self.rel = rel if rel is not None else related_matrix(self.tiles, cfg.related_iou)
        side = [max(x1 - x0, y1 - y0) for x0, y0, x1, y1 in self.tiles]
        top = max(side) if side else 1
        self.can_trigger = [sd <= cfg.trigger_max_scale * top + 1 for sd in side]
        self.hist = [deque(maxlen=max(1, cfg.n)) for _ in self.tiles]   # (t, p) per tile
        self.active: list[Suspicion] = []
        self.muted: list[tuple[int, float]] = []                         # (tile, until_t)
        self.confirmed: list[dict] = []
        self._sid = 0

    # tiles that must be scored next step even without motion (the crashed cars may stand still)
    def must_score(self) -> list[int]:
        out: set[int] = set()
        for s in self.active:
            out.update(np.flatnonzero(self.rel[s.tile]).tolist())
        return sorted(out)

    def _is_muted(self, i: int, t: float) -> bool:
        return any(self.rel[i, j] and t < until for j, until in self.muted)

    def _is_active_place(self, i: int) -> bool:
        return any(self.rel[i, s.tile] for s in self.active)

    def update(self, t: float, probs: Sequence[float]) -> list[dict]:
        cfg = self.cfg
        p = np.nan_to_num(np.asarray(probs, dtype=np.float64), nan=0.0)
        for i, h in enumerate(self.hist):
            h.append((t, float(p[i])))
        events: list[dict] = []

        # 1) places under verification
        still: list[Suspicion] = []
        for s in self.active:
            loc = float(p[self.rel[s.tile]].max())
            s.steps += 1
            s.kept += int(loc >= cfg.keep_level)
            s.peak = max(s.peak, loc)
            s.loc_probs.append(round(loc, 4))
            if t - s.t_trigger >= cfg.verify_sec - 1e-6:
                events.append(self._decide(s, t, s.keep_ratio >= cfg.keep_ratio - 1e-9, "verified"))
            else:
                still.append(s)
        self.active = still

        # 2) new triggers (strongest first; one per place)
        cands = []
        for i, h in enumerate(self.hist):
            if not self.can_trigger[i]:
                continue
            hits = [(tt, pp) for tt, pp in h if pp >= cfg.threshold and tt >= cfg.warmup_sec - 1e-6]
            if len(hits) >= cfg.k:
                cands.append((float(np.mean([pp for _, pp in h])), i, hits))
        for _, i, hits in sorted(cands, reverse=True):
            if self._is_muted(i, t) or self._is_active_place(i):
                continue
            last = self.confirmed[-1] if self.confirmed else None
            if last is not None and t - last["t"] <= cfg.merge_sec:
                # one camera rarely sees two separate crashes within merge_sec: another hot place right after
                # an alarm is the same incident (debris, other cars involved) -> attach it, no new alarm
                if i not in last["extra_tiles"]:
                    last["extra_tiles"].append(i)
                    last["extra_boxes"].append(list(self.tiles[i]))
                    self.muted.append((i, last["t"] + cfg.cooldown_sec))
                    events.append(dict(type="merged", sid=last["sid"], tile=i, box=list(self.tiles[i]), t=float(t)))
                continue
            self._sid += 1
            s = Suspicion(sid=self._sid, tile=i, t_trigger=t, t_first_hit=hits[0][0],
                          trigger_probs=[round(pp, 4) for _, pp in self.hist[i]],
                          peak=max(pp for _, pp in hits))
            events.append(self._event("suspect", s, t))
            if cfg.verify_sec <= 0:
                events.append(self._close(s, t, True, "no verification"))
            else:
                self.active.append(s)
        return events

    def finish(self, t: float) -> list[dict]:
        """End of stream: places still under verification are decided on what was seen
        (confirmed only if watched at least half of verify_sec and the keep ratio holds)."""
        out = []
        for s in self.active:
            watched = t - s.t_trigger
            ok = watched >= 0.5 * self.cfg.verify_sec and s.keep_ratio >= self.cfg.keep_ratio - 1e-9
            out.append(self._decide(s, t, ok, "end of stream"))
        self.active = []
        return out

    def _decide(self, s: Suspicion, t: float, ok: bool, why: str) -> dict:
        if ok and self.check is not None:
            ok, s.check = self.check(s.tile, s.t_first_hit, t)
            if not ok:
                why = "aftermath: place unchanged"
        return self._close(s, t, ok, why)

    def _close(self, s: Suspicion, t: float, ok: bool, why: str) -> dict:
        last = self.confirmed[-1] if self.confirmed else None
        if ok and last is not None and t - last["t"] <= self.cfg.merge_sec:
            if s.tile not in last["extra_tiles"]:
                last["extra_tiles"].append(s.tile)
                last["extra_boxes"].append(list(self.tiles[s.tile]))
            self.muted.append((s.tile, t + self.cfg.cooldown_sec))
            return dict(type="merged", sid=last["sid"], tile=s.tile, box=list(self.tiles[s.tile]), t=float(t),
                        from_sid=s.sid)
        ev = self._event("confirmed" if ok else "rejected", s, t)
        ev["reason"] = why
        ev["extra_tiles"], ev["extra_boxes"] = [], []
        if ok:
            self.muted.append((s.tile, t + self.cfg.cooldown_sec))
            self.confirmed.append(ev)
        return ev

    def _event(self, kind: str, s: Suspicion, t: float) -> dict:
        trig = [pp for pp in s.trigger_probs]
        score = float(np.mean(trig)) if trig else 0.0
        if s.steps:
            score = 0.5 * score + 0.5 * float(np.mean(s.loc_probs))
        return dict(type=kind, sid=s.sid, tile=s.tile, box=list(self.tiles[s.tile]), t=float(t),
                    t_trigger=float(s.t_trigger), t_first_hit=float(s.t_first_hit), score=round(score, 4),
                    peak=round(float(s.peak), 4), keep_ratio=round(s.keep_ratio, 3), steps=int(s.steps),
                    trigger_probs=list(s.trigger_probs), loc_probs=list(s.loc_probs), check=dict(s.check))
