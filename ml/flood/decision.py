"""Quyet dinh canh bao ngap theo tung camera (PB12): bo phieu k/n tren chuoi anh.

Thuan Python, khong torch/cv2 nen test duoc nhanh. Mac dinh: configs/flood.yaml, muc `decision`.

  * Moi `sample_every_sec` giay model cho 1 xac suat P(flooded).
  * Mo canh bao khi >= open_k trong open_n anh gan nhat la ngap.
  * Trong cung dot ngap chi co 1 canh bao.
  * Dong dot ngap khi >= close_k trong close_n anh gan nhat la KHONG ngap -> ghi thoi diem ket thuc.
"""
from __future__ import annotations

from collections import deque
from dataclasses import dataclass, field
from typing import Deque, Optional, Tuple


@dataclass
class FloodDecisionConfig:
    sample_every_sec: float = 30.0
    threshold: float = 0.5
    open_k: int = 3
    open_n: int = 4
    close_k: int = 3
    close_n: int = 4

    @classmethod
    def from_dict(cls, d: dict) -> "FloodDecisionConfig":
        return cls(**{k: d[k] for k in cls.__dataclass_fields__ if k in d})

    def __post_init__(self) -> None:
        if not (0 < self.open_k <= self.open_n and 0 < self.close_k <= self.close_n):
            raise ValueError("can 0 < k <= n cho ca mo va dong")


@dataclass
class FloodEpisode:
    """Mot dot ngap cua 1 camera."""
    start_t: float                      # thoi diem anh dau tien trong chuoi xac nhan (giay trong video)
    confirm_t: float                    # thoi diem canh bao duoc mo
    end_t: Optional[float] = None       # None = dang ngap
    peak_p: float = 0.0
    peak_t: float = 0.0
    n_frames: int = 0


@dataclass
class FloodDecider:
    """Goi step(t, p) mot lan cho moi anh. Tra ve None hoac ("open"|"close", FloodEpisode)."""
    cfg: FloodDecisionConfig = field(default_factory=FloodDecisionConfig)
    episode: Optional[FloodEpisode] = None
    _recent: Deque[Tuple[float, float]] = field(default_factory=deque)

    def step(self, t: float, p: float) -> Optional[Tuple[str, FloodEpisode]]:
        c = self.cfg
        self._recent.append((t, p))
        while len(self._recent) > max(c.open_n, c.close_n):
            self._recent.popleft()

        flooded = [pp >= c.threshold for _, pp in self._recent]

        if self.episode is None:
            last = flooded[-c.open_n:]
            if sum(last) >= c.open_k and last[-1]:
                hits = [(tt, pp) for (tt, pp), f in zip(list(self._recent)[-c.open_n:], last) if f]
                peak_t, peak_p = max(hits, key=lambda x: x[1])
                self.episode = FloodEpisode(start_t=hits[0][0], confirm_t=t, peak_p=peak_p,
                                            peak_t=peak_t, n_frames=len(hits))
                return "open", self.episode
            return None

        ep = self.episode
        ep.n_frames += 1
        if p > ep.peak_p:
            ep.peak_p, ep.peak_t = p, t
        last = flooded[-c.close_n:]
        # chi dong khi da du close_n anh va >= close_k trong do la khong ngap
        if len(last) >= c.close_n and sum(not f for f in last) >= c.close_k and not last[-1]:
            ep.end_t = t
            self.episode = None
            self._recent.clear()        # dot moi phai duoc xac nhan lai tu dau
            return "close", ep
        return None

    def finish(self, t: float) -> Optional[FloodEpisode]:
        """Het video: dot ngap dang mo van giu end_t = None (khong tu y dong)."""
        return self.episode
