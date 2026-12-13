"""Crop tracks for the crop-based Stage 2: a fixed square region of the video followed over time.

Training (notebook 06/07) and the realtime "back-tracing" step use the same code, so a crop at training time
looks like a crop at run time. A *track* = one square region (center + side, original pixels) decoded on the
4 fps time grid over [t_start, t_end] and stored at `store_size` with an extra `store_margin` of context,
so training can jitter the crop (Stage 1 regions are never perfectly centred).

Kinds of tracks:
    pos     square around the annotated accident box: windows after the impact = accident,
            windows well before it = normal ("same place, nothing happened yet" -> hard negative)
    neg     square around another vehicle / busy road spot in the same clip, far from the accident -> normal
    normal  square around a vehicle in normal CCTV footage (queues, red lights, turning traffic) -> normal

Only numpy + OpenCV. Notebook 06 embeds this file verbatim (tests check it); defaults: ml/accident/config.yaml `crops:`.
"""
from __future__ import annotations

import math
from pathlib import Path
from typing import Optional, Sequence

import cv2
import numpy as np


# --------------------------------------------------------------------------- #
# Geometry                                                                     #
# --------------------------------------------------------------------------- #


def crop_side(box_side: float, context: float, min_side: float, frame_w: int, frame_h: int) -> float:
    """Side of the square crop for an object of size `box_side`: object + context, never tiny, never > frame."""
    return float(min(max(box_side * context, min_side), frame_w, frame_h))


def square_box(cx: float, cy: float, side: float, frame_w: int, frame_h: int) -> tuple[int, int, int, int]:
    """Integer square (x0, y0, x1, y1) of `side` centred on (cx, cy), shifted to stay inside the frame."""
    s = int(round(min(side, frame_w, frame_h)))
    x0 = int(round(np.clip(cx - s / 2, 0, frame_w - s)))
    y0 = int(round(np.clip(cy - s / 2, 0, frame_h - s)))
    return x0, y0, x0 + s, y0 + s


def boxes_overlap(a: tuple[float, float, float], b: tuple[float, float, float], gap: float = 1.0) -> bool:
    """Do two squares (cx, cy, side) overlap (after scaling their half-sides by `gap`)?"""
    lim = gap * (a[2] + b[2]) / 2
    return abs(a[0] - b[0]) < lim and abs(a[1] - b[1]) < lim


def pick_negative_centers(cands: Sequence[tuple[float, float, float]], avoid: Sequence[tuple[float, float, float]],
                          k: int, gap: float, rng: np.random.Generator) -> list[tuple[float, float, float]]:
    """Choose up to k candidate squares (cx, cy, side) that overlap neither `avoid` nor each other."""
    order = rng.permutation(len(cands)) if len(cands) else []
    chosen: list[tuple[float, float, float]] = []
    for i in order:
        c = tuple(float(v) for v in cands[i])
        if any(boxes_overlap(c, a, gap) for a in avoid) or any(boxes_overlap(c, o, 1.0) for o in chosen):
            continue
        chosen.append(c)
        if len(chosen) >= k:
            break
    return chosen


def motion_candidates(gray_frames: np.ndarray, scale: float, side: float, n: int) -> list[tuple[float, float, float]]:
    """Busiest road spots when no detector is available.

    gray_frames: [T, h, w] small grey frames of the same camera; scale = small / original.
    Returns up to n squares (cx, cy, side) in ORIGINAL pixels, centred on the strongest motion peaks.
    """
    if len(gray_frames) < 2:
        return []
    f = gray_frames.astype(np.float32)
    motion = np.mean(np.abs(np.diff(f, axis=0)), axis=0)
    win = max(3, int(round(side * scale)) | 1)
    score = cv2.blur(motion, (win, win))
    out = []
    for _ in range(n):
        y, x = np.unravel_index(int(np.argmax(score)), score.shape)
        if score[y, x] <= 1.0:                       # nothing moves (or already suppressed)
            break
        out.append((x / scale, y / scale, side))
        cv2.rectangle(score, (x - win, y - win), (x + win, y + win), 0.0, -1)
    return out


# --------------------------------------------------------------------------- #
# Tile scan: a fixed grid of square tiles covering the frame                   #
# --------------------------------------------------------------------------- #


def tile_grid(frame_w: int, frame_h: int, scales: Sequence[float], overlap: float) -> list[tuple[int, int, int, int]]:
    """Square tiles (x0, y0, x1, y1) covering the whole frame at every scale.

    Tile side = scale x short side of the frame; neighbours overlap by `overlap` (0.5 = half a tile); the
    first and last tile of a row/column touch the frame edges. Training (notebook 06b) and the realtime scan
    use this same grid.
    """
    short = min(frame_w, frame_h)
    out = []
    for s in scales:
        side = int(round(min(max(s, 1e-3) * short, short)))
        stride = max(1.0, side * (1.0 - overlap))
        def starts(length):
            if length <= side:
                return [0]
            n = int(math.ceil((length - side) / stride - 1e-9)) + 1
            return sorted({int(round(v)) for v in np.linspace(0, length - side, n)})
        out += [(x0, y0, x0 + side, y0 + side) for y0 in starts(frame_h) for x0 in starts(frame_w)]
    return out


def tile_role(tile: Sequence[float], box: Sequence[float], frame_w: int, frame_h: int, center_frac: float,
              box_min: float, box_max: float, neg_gap: float) -> str:
    """'pos', 'ignore' or 'neg' for a tile versus the accident box (x1, y1, x2, y2).

    pos    : box centre inside the central `center_frac` of the tile (a tile touching the frame edge extends
             to that edge) and box side within [box_min, box_max] x tile side (box_max is not applied to a
             tile as large as the frame's short side)
    neg    : the tile stays clear of the box grown by `neg_gap` x box side on every side
    ignore : everything else (part of the accident is visible: not a clean example either way)
    """
    x0, y0, x1, y1 = map(float, tile)
    bx1, by1, bx2, by2 = map(float, box)
    side = x1 - x0
    bside = max(bx2 - bx1, by2 - by1, 1.0)
    g = neg_gap * bside
    if bx2 + g <= x0 or bx1 - g >= x1 or by2 + g <= y0 or by1 - g >= y1:
        return "neg"
    cx, cy = (bx1 + bx2) / 2, (by1 + by2) / 2
    m = (1.0 - center_frac) / 2 * side
    lo_x, hi_x = (x0 if x0 <= 0 else x0 + m), (x1 if x1 >= frame_w else x1 - m)
    lo_y, hi_y = (y0 if y0 <= 0 else y0 + m), (y1 if y1 >= frame_h else y1 - m)
    big_enough = bside >= box_min * side
    fits = bside <= box_max * side or side >= min(frame_w, frame_h) - 1
    if lo_x <= cx <= hi_x and lo_y <= cy <= hi_y and big_enough and fits:
        return "pos"
    return "ignore"


def tile_motion(gray_frames: np.ndarray, scale: float, tiles: Sequence[Sequence[float]]) -> np.ndarray:
    """Mean absolute frame difference inside each tile. gray_frames: [T, h, w] small frames, scale = small/original."""
    if len(gray_frames) < 2:
        return np.zeros(len(tiles))
    motion = np.mean(np.abs(np.diff(gray_frames.astype(np.float32), axis=0)), axis=0)
    h, w = motion.shape
    out = []
    for x0, y0, x1, y1 in tiles:
        a, b = int(np.clip(round(y0 * scale), 0, h - 1)), int(np.clip(round(y1 * scale), 1, h))
        c, d = int(np.clip(round(x0 * scale), 0, w - 1)), int(np.clip(round(x1 * scale), 1, w))
        out.append(float(motion[a:max(b, a + 1), c:max(d, c + 1)].mean()))
    return np.array(out)


def box_iou(a: Sequence[float], b: Sequence[float]) -> float:
    """IoU of two boxes (x0, y0, x1, y1)."""
    ix = max(0.0, min(a[2], b[2]) - max(a[0], b[0]))
    iy = max(0.0, min(a[3], b[3]) - max(a[1], b[1]))
    inter = ix * iy
    union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter
    return inter / union if union > 0 else 0.0


def pick_tiles(tiles: Sequence[Sequence[float]], scores: Sequence[float], k: int, busy_share: float,
               rng: np.random.Generator, max_iou: float = 0.3) -> list[int]:
    """Indices of up to k tiles: ~busy_share of them the highest `scores` (busy road), the rest random;
    chosen tiles overlap each other by at most `max_iou`."""
    order_busy = list(np.argsort(-np.asarray(scores, dtype=float), kind="stable"))
    order_rand = list(rng.permutation(len(tiles)))
    n_busy = int(round(k * busy_share))
    chosen: list[int] = []
    for order, limit in ((order_busy, n_busy), (order_rand, k)):
        for i in order:
            if len(chosen) >= limit:
                break
            i = int(i)
            if i in chosen or any(box_iou(tiles[i], tiles[j]) > max_iou for j in chosen):
                continue
            chosen.append(i)
    return chosen


def random_zoom(frames: np.ndarray, out_size: int, rng: np.random.Generator,
                min_frac: float = 0.85, max_shift: float = 1.0) -> np.ndarray:
    """Training-time augmentation for tiles: crop a random sub-square of min_frac..1 of the side (placed
    anywhere inside when max_shift = 1) and resize to out_size. Same box for every frame of the window."""
    S = frames.shape[1]
    side = int(round(S * rng.uniform(min_frac, 1.0)))
    free = S - side
    x0 = int(round(free / 2 + rng.uniform(-0.5, 0.5) * free * max_shift))
    y0 = int(round(free / 2 + rng.uniform(-0.5, 0.5) * free * max_shift))
    return np.stack([cv2.resize(f[y0:y0 + side, x0:x0 + side], (out_size, out_size), interpolation=cv2.INTER_LINEAR)
                     for f in frames])


# --------------------------------------------------------------------------- #
# Decoding                                                                     #
# --------------------------------------------------------------------------- #


def grid_times(t_start: float, t_end: float, sample_fps: float) -> np.ndarray:
    """Times k / sample_fps (the same global grid as preprocess.sample_times) inside [t_start, t_end)."""
    k0 = max(0, math.ceil(t_start * sample_fps - 1e-6))
    k1 = max(k0, math.ceil(t_end * sample_fps - 1e-6))
    return np.arange(k0, k1, dtype=np.float64) / sample_fps


def decode_crop_tracks(video_path: str | Path, tracks: Sequence[tuple[float, float, float]], t_start: float,
                       t_end: float, sample_fps: float, store_size: int, store_margin: float,
                       src_fps: Optional[float] = None, n_frames: Optional[int] = None,
                       frame_w: Optional[int] = None, frame_h: Optional[int] = None, seek: bool = False
                       ) -> tuple[list[np.ndarray], np.ndarray, dict]:
    """Decode the video once over [t_start, t_end) on the time grid and cut every track.

    seek=True jumps to the first wanted frame instead of reading the video from the start (for segments deep
    inside long videos; the frame position after a seek may be approximate, fine for always-normal footage).

    tracks: (cx, cy, crop side) in the pixel space of (frame_w, frame_h) (metadata size); they are rescaled if
    the decoded frames have another size. Each stored square is side * store_margin, resized to store_size.
    Returns ([T, S, S, 3] RGB per track, times [T], info).
    """
    cap = cv2.VideoCapture(str(video_path))
    if not cap.isOpened():
        raise IOError(f"cannot open {video_path}")
    cv_fps = cap.get(cv2.CAP_PROP_FPS) or 0.0
    n_frames = int(n_frames or cap.get(cv2.CAP_PROP_FRAME_COUNT) or 0)
    src_fps = float(src_fps or cv_fps)
    if src_fps <= 0:
        cap.release()
        raise ValueError(f"unknown fps for {video_path}")
    times = grid_times(t_start, t_end, sample_fps)
    wanted = np.clip(np.floor(times * src_fps + 1e-6).astype(np.int64), 0, max(0, n_frames - 1))
    out = [np.empty((len(times), store_size, store_size, 3), np.uint8) for _ in tracks]
    boxes = None
    k, idx, last = 0, 0, None
    if seek and len(wanted) and wanted[0] > 0:
        cap.set(cv2.CAP_PROP_POS_FRAMES, int(wanted[0]))
        pos = int(cap.get(cv2.CAP_PROP_POS_FRAMES) or 0)
        idx = min(pos, int(wanted[0])) if pos > 0 else int(wanted[0])
    max_idx = int(wanted[-1]) if len(wanted) else -1
    while k < len(wanted) and idx <= max_idx:
        if not cap.grab():
            break
        if idx == wanted[k]:
            ok, bgr = cap.retrieve()
            if ok:
                h, w = bgr.shape[:2]
                if boxes is None:
                    sx = w / float(frame_w or w)
                    sy = h / float(frame_h or h)
                    boxes = [square_box(cx * sx, cy * sy, s * store_margin * (sx + sy) / 2, w, h) for cx, cy, s in tracks]
                rgb = cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)
                last = [cv2.resize(rgb[y0:y1, x0:x1], (store_size, store_size),
                                   interpolation=cv2.INTER_AREA if (x1 - x0) > store_size else cv2.INTER_LINEAR)
                        for x0, y0, x1, y1 in boxes]
            while k < len(wanted) and wanted[k] == idx:
                if last is not None:
                    for t_i, crop in enumerate(last):
                        out[t_i][k] = crop
                k += 1
        idx += 1
    cap.release()
    if last is None:
        raise IOError(f"no frame decoded from {video_path}")
    n_missing = len(wanted) - k
    for t_i, crop in enumerate(last):            # video shorter than metadata: repeat the last frame
        out[t_i][k:] = crop
    return out, times, dict(src_fps=src_fps, cv_fps=float(cv_fps), n_missing=int(n_missing),
                            boxes=[list(map(int, b)) for b in (boxes or [])])


def read_frames_at(video_path: str | Path, times: Sequence[float]) -> list[Optional[np.ndarray]]:
    """BGR frames at the given times (seek per time; for candidate search, not for training data)."""
    cap = cv2.VideoCapture(str(video_path))
    frames = []
    try:
        for t in times:
            cap.set(cv2.CAP_PROP_POS_MSEC, max(0.0, float(t)) * 1000.0)
            ok, f = cap.read()
            frames.append(f if ok else None)
    finally:
        cap.release()
    return frames


# --------------------------------------------------------------------------- #
# Labels                                                                       #
# --------------------------------------------------------------------------- #


def crop_window_label(kind: str, start_sec: float, win_sec: float, t_impact: Optional[float],
                      pos_after_min: float, pos_after_max: float, neg_margin: float) -> Optional[str]:
    """Label of a window [start, start + win] of a track.

    pos   : accident if the window ends pos_after_min..pos_after_max s after the impact (the crash is inside
            the window and the aftermath is visible); normal if it ends >= neg_margin s before the impact;
            otherwise None (unsure, not used)
    neg / normal : always normal
    """
    if kind != "pos":
        return "normal"
    end = start_sec + win_sec
    if t_impact is None or not np.isfinite(t_impact):
        return None
    if pos_after_min <= end - t_impact <= pos_after_max:
        return "accident"
    if end <= t_impact - neg_margin:
        return "normal"
    return None


def track_windows(kind: str, times: Sequence[float], t_impact: Optional[float], win_frames: int, stride_frames: int,
                  sample_fps: float, pos_after_min: float, pos_after_max: float, neg_margin: float
                  ) -> list[tuple[int, str]]:
    """(start index, label) of every labelled window of a track; unsure windows are skipped."""
    out = []
    for s in range(0, len(times) - win_frames + 1, max(1, stride_frames)):
        lab = crop_window_label(kind, float(times[s]), win_frames / sample_fps, t_impact,
                                pos_after_min, pos_after_max, neg_margin)
        if lab:
            out.append((s, lab))
    return out


def sampling_weights(keys: Sequence[tuple[str, int, str]], real_fraction: float, hard_share: float,
                     normal_shares: Optional[dict] = None) -> np.ndarray:
    """Per-window sampling weights for keys (domain 'real'/'synth', label 0/1, sub e.g. 'hard'/'vn'/'other').

    Target mass: real vs synth = real_fraction : 1 - real_fraction; inside a domain normal : accident = 1 : 1;
    inside normal, each sub gets its share (default: 'hard' = accident place before the impact gets hard_share,
    'other' the rest; `normal_shares` overrides, e.g. {'hard': .4, 'vn': .25, 'other': .35}). Shares of subs
    missing from a domain are given to the subs present (renormalised). Weights sum to 1.
    """
    shares = dict(normal_shares) if normal_shares else {"hard": hard_share, "other": 1.0 - hard_share}
    keys = [tuple(k) for k in keys]
    dom = {"real": real_fraction, "synth": 1.0 - real_fraction}
    groups = {}
    for k in keys:
        groups[k] = groups.get(k, 0) + 1
    def mass(k):
        d, lab, sub = k
        m = dom[d] * 0.5
        if lab == 1:
            return m
        present = {s for (dd, ll, s) in groups if dd == d and ll == 0}
        tot = sum(shares.get(s, 0.0) for s in present)
        if tot <= 0:                                  # no share given for the subs present: split evenly
            return m / len(present)
        return m * shares.get(sub, 0.0) / tot
    total = sum(mass(k) for k in groups)
    if total <= 0:
        raise ValueError("no sampling mass: check real_fraction / hard_share")
    return np.array([mass(k) / total / groups[k] for k in keys], dtype=np.float64)


def jitter_crop(frames: np.ndarray, store_margin: float, out_size: int, rng: np.random.Generator,
                max_shift: float = 0.15, scale_range: tuple[float, float] = (0.8, 1.25)) -> np.ndarray:
    """Training-time crop of a stored track window [T, S, S, 3]: random shift/scale around the nominal crop.

    The nominal crop is the central 1 / store_margin of the stored square; shift is a fraction of its side.
    The same box is used for every frame of the window (the camera is static).
    """
    S = frames.shape[1]
    nominal = S / store_margin
    side = float(np.clip(nominal * rng.uniform(*scale_range), 8, S))
    cx = S / 2 + rng.uniform(-max_shift, max_shift) * nominal
    cy = S / 2 + rng.uniform(-max_shift, max_shift) * nominal
    x0, y0, x1, y1 = square_box(cx, cy, side, S, S)
    return np.stack([cv2.resize(f[y0:y1, x0:x1], (out_size, out_size), interpolation=cv2.INTER_LINEAR)
                     for f in frames])


def center_crop(frames: np.ndarray, store_margin: float, out_size: int) -> np.ndarray:
    """Evaluation-time crop: the nominal (un-jittered) square."""
    S = frames.shape[1]
    x0, y0, x1, y1 = square_box(S / 2, S / 2, S / store_margin, S, S)
    return np.stack([cv2.resize(f[y0:y1, x0:x1], (out_size, out_size), interpolation=cv2.INTER_AREA)
                     for f in frames])
