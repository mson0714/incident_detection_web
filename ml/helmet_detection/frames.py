"""Frame sampler for a camera stream.

HLS arrives in segments of a few seconds that decode in a burst, so "the newest frame" jumps in steps of a whole
segment. The reader therefore keeps one frame per ``sample_sec`` of *stream* time (frame count / fps) in a short
queue; the consumer takes them in order, so analysed frames are evenly spaced in video time, a few seconds behind
live. If the consumer falls behind, the oldest frames are dropped. ``stop()`` (or a failing stream) ends the thread.
"""
from __future__ import annotations

import threading
import time
from collections import deque

import cv2


class FrameReader:
    def __init__(self, url: str, sample_sec: float = 1.0, max_queue: int = 30):
        self.url = url
        self.sample_sec = sample_sec
        self.queue: deque = deque(maxlen=max_queue)
        self.frames = 0
        self.error = ""
        self.lock = threading.Lock()
        self.stopping = threading.Event()
        self.closed = False
        self.thread = threading.Thread(target=self._run, daemon=True)
        self.thread.start()

    def _run(self) -> None:
        cap = cv2.VideoCapture(self.url)
        try:
            if not cap.isOpened():
                self.error = "Không mở được luồng camera."
                return
            fps = cap.get(cv2.CAP_PROP_FPS)
            fps = fps if 1 <= fps <= 120 else 30.0
            failures, next_t = 0, 0.0
            while not self.stopping.is_set():
                ok, frame = cap.read()
                if not ok:
                    failures += 1
                    if failures > 50:
                        self.error = "Luồng camera ngừng trả khung hình."
                        return
                    time.sleep(0.2)
                    continue
                failures = 0
                t = self.frames / fps
                self.frames += 1
                if t + 1e-6 >= next_t:
                    next_t = t + self.sample_sec
                    with self.lock:
                        self.queue.append((t, frame))
        finally:
            cap.release()
            self.closed = True

    def next(self):
        """(stream time in seconds, BGR frame) of the oldest queued sample, or None when the queue is empty."""
        with self.lock:
            return self.queue.popleft() if self.queue else None

    def stop(self) -> None:
        self.stopping.set()
