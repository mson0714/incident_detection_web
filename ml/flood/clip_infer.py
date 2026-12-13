"""Model ngap bang CLIP zero-shot (khong train): anh -> P(flooded).

Cung giao dien voi FloodClassifier (infer.py): `classes`, `predict_proba()`, `p_flooded()`.
P(flooded) = tong softmax cua cac cau mo ta "flooded" trong configs/flood.yaml (muc `clip`).
Nhan duong dan anh, PIL, hoac numpy BGR (cv2).
"""
from __future__ import annotations

from pathlib import Path
from typing import Any, Callable, List, Optional, Sequence

import numpy as np


def to_pil(x: Any):
    from PIL import Image
    if isinstance(x, (str, Path)):
        return Image.open(x).convert("RGB")
    if isinstance(x, np.ndarray):
        return Image.fromarray(np.ascontiguousarray(x[..., ::-1]))     # BGR (cv2) -> RGB
    return x.convert("RGB")


class ClipFloodClassifier:
    classes: List[str] = ["normal", "flooded"]

    def __init__(self, cfg: dict, encode_images: Optional[Callable] = None, encode_texts: Optional[Callable] = None):
        """`cfg` = muc `clip` cua configs/flood.yaml.
        `encode_images(list_pil) -> (N, D)` va `encode_texts(list_str) -> (M, D)` cho phep tiem ham gia (test)."""
        self.cfg = cfg
        self.batch = int(cfg.get("batch", 32))
        self.scale = float(cfg.get("logit_scale", 100.0))
        self.threshold = float(cfg["threshold"])
        fp, npr = list(cfg["prompts"]["flooded"]), list(cfg["prompts"]["normal"])
        if not fp or not npr:
            raise ValueError("clip.prompts can it nhat 1 cau 'flooded' va 1 cau 'normal'")
        self.n_flooded = len(fp)
        if encode_images is None or encode_texts is None:
            encode_images, encode_texts = self._load(cfg["model_id"], cfg.get("device", "auto"))
        self._enc_img = encode_images
        self.text_emb = self._norm(np.asarray(encode_texts(fp + npr), np.float32))

    @staticmethod
    def _norm(e: np.ndarray) -> np.ndarray:
        return e / np.linalg.norm(e, axis=-1, keepdims=True)

    @staticmethod
    def _load(model_id: str, device: str):
        import torch
        from transformers import CLIPModel, CLIPProcessor
        dev = ("cuda" if torch.cuda.is_available() else "cpu") if device == "auto" else device
        model = CLIPModel.from_pretrained(model_id).eval().to(dev)
        proc = CLIPProcessor.from_pretrained(model_id)

        @torch.no_grad()
        def enc_img(imgs):
            return model.get_image_features(**proc(images=imgs, return_tensors="pt").to(dev)).float().cpu().numpy()

        @torch.no_grad()
        def enc_txt(texts):
            return model.get_text_features(**proc(text=texts, return_tensors="pt", padding=True).to(dev)).float().cpu().numpy()
        return enc_img, enc_txt

    def predict_proba(self, images: Sequence) -> np.ndarray:
        """Mang (N, 2) xac suat [normal, flooded]."""
        out = []
        for i in range(0, len(images), self.batch):
            e = self._norm(np.asarray(self._enc_img([to_pil(x) for x in images[i:i + self.batch]]), np.float32))
            z = self.scale * e @ self.text_emb.T
            z = np.exp(z - z.max(axis=1, keepdims=True))
            p = z / z.sum(axis=1, keepdims=True)
            pf = p[:, :self.n_flooded].sum(axis=1)
            out.append(np.stack([1.0 - pf, pf], axis=1))
        return np.concatenate(out).astype(np.float32) if out else np.zeros((0, 2), np.float32)

    def p_flooded(self, images: Sequence) -> np.ndarray:
        return self.predict_proba(images)[:, 1]
