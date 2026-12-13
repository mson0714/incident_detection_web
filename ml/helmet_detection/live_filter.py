"""Filters that decide when a no_helmet box on a live camera is worth an operator's time.

Kept apart from the model so it can be tested with plain boxes. The verification on an enlarged crop needs the
model and lives in live.py; this module handles the candidate gate, the "seen again" rule and the cooldown.
"""
from __future__ import annotations

from dataclasses import dataclass, field


@dataclass
class FilterConfig:
    detect_conf: float = 0.34
    min_head_px: float = 24
    verify_conf: float = 0.50
    window: int = 3
    hits: int = 2
    match_dist: float = 2.0
    cooldown_sec: float = 30.0
    cooldown_dist: float = 3.0

    @classmethod
    def from_dict(cls, data: dict) -> "FilterConfig":
        verify = data.get("verify", {}) or {}
        confirm = data.get("confirm", {}) or {}
        return cls(
            detect_conf=float(data.get("detect_conf", cls.detect_conf)),
            min_head_px=float(data.get("min_head_px", cls.min_head_px)),
            verify_conf=float(verify.get("conf", cls.verify_conf)),
            window=int(confirm.get("window", cls.window)),
            hits=int(confirm.get("hits", cls.hits)),
            match_dist=float(confirm.get("match_dist", cls.match_dist)),
            cooldown_sec=float(data.get("cooldown_sec", cls.cooldown_sec)),
            cooldown_dist=float(data.get("cooldown_dist", cls.cooldown_dist)),
        )


def _center(box):
    x1, y1, x2, y2 = box
    return (x1 + x2) / 2, (y1 + y2) / 2


def _height(box):
    return max(1.0, box[3] - box[1])


def _near(a, b, factor):
    (ax, ay), (bx, by) = _center(a), _center(b)
    limit = factor * max(_height(a), _height(b))
    return (ax - bx) ** 2 + (ay - by) ** 2 <= limit ** 2


@dataclass
class _Track:
    box: list
    steps: list = field(default_factory=list)
    confs: list = field(default_factory=list)
    verify_confs: list = field(default_factory=list)
    reported: bool = False


class NoHelmetFilter:
    def __init__(self, cfg: FilterConfig):
        self.cfg = cfg
        self.tracks: list[_Track] = []
        self.quiet: list[tuple[list, float]] = []  # (box, time) of recent events

    def candidates(self, detections: list[dict]) -> tuple[list[dict], int]:
        """no_helmet boxes that pass the first gate, and how many were dropped for being too small."""
        keep, small = [], 0
        for det in detections:
            if det["class_name"] != "no_helmet" or det["confidence"] < self.cfg.detect_conf:
                continue
            if _height(det["xyxy"]) < self.cfg.min_head_px:
                small += 1
                continue
            keep.append(det)
        return keep, small

    def update(self, step: int, t: float, verified: list[dict]) -> list[dict]:
        """Feed the candidates that passed verification on frame `step` (stream time `t`); returns new events."""
        cfg = self.cfg
        self.tracks = [tr for tr in self.tracks if step - tr.steps[-1] < cfg.window]
        self.quiet = [(box, qt) for box, qt in self.quiet if t - qt < cfg.cooldown_sec]
        events = []
        for det in sorted(verified, key=lambda d: -d["verify_conf"]):
            track = next((tr for tr in self.tracks if tr.steps[-1] != step and _near(tr.box, det["xyxy"], cfg.match_dist)), None)
            if track is None:
                track = _Track(box=det["xyxy"])
                self.tracks.append(track)
            track.box = det["xyxy"]
            track.steps.append(step)
            track.confs.append(det["confidence"])
            track.verify_confs.append(det["verify_conf"])
            recent = [s for s in track.steps if step - s < cfg.window]
            if track.reported or len(recent) < cfg.hits:
                continue
            if any(_near(box, det["xyxy"], cfg.cooldown_dist) for box, _ in self.quiet):
                track.reported = True  # same rider as an event a moment ago
                continue
            track.reported = True
            self.quiet.append((det["xyxy"], t))
            events.append({
                "xyxy": det["xyxy"],
                "confidence": max(track.confs[-len(recent):]),
                "verify_confidence": max(track.verify_confs[-len(recent):]),
                "hits": len(recent),
                "window": cfg.window,
            })
        return events
