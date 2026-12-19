"""Run the Helmet model on a video and write the annotated clip the web gallery plays.

The gallery on the Helmet page replays pre-computed results: this script produces one of them
(boxes drawn on every frame, a poster frame and a JSON sidecar with the counts shown on the page).

    python scripts/helmet/render_clip.py <input.mp4> <name> [--source URL]

Writes public/media/helmet-<name>.mp4 / .jpg / .json. Uses the same settings as the live worker's
default profile (ml/helmet_detection/service.py, "small_heads_tiles_v2_640"). Needs imageio-ffmpeg
for H.264, because OpenCV's own writer cannot make video that browsers play.
"""
import argparse
import json
import subprocess
import sys
import time
from pathlib import Path

import cv2
import imageio_ffmpeg
import numpy as np
from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT))

from ml.helmet_detection.inference import load_model, predict_image_tiled  # noqa: E402

WEIGHTS = ROOT / "ml" / "models" / "helmet" / "best.pt"
PROFILE = "small_heads_tiles_v2_640"
SETTINGS = dict(imgsz=640, iou=0.7, class_conf={0: 0.20, 1: 0.34}, tile_class_conf={0: 0.42, 1: 0.34})


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("video")
    ap.add_argument("name")
    ap.add_argument("--source", default="")
    ap.add_argument("--device", default="auto")
    args = ap.parse_args()

    cap = cv2.VideoCapture(args.video)
    if not cap.isOpened():
        raise SystemExit(f"cannot open {args.video}")
    fps = cap.get(cv2.CAP_PROP_FPS) or 10.0
    w, h = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH)), int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT))
    media = ROOT / "public" / "media"
    out_mp4, out_jpg, out_json = (media / f"helmet-{args.name}{ext}" for ext in (".mp4", ".jpg", ".json"))

    model = load_model(WEIGHTS)
    ffmpeg = subprocess.Popen(
        [imageio_ffmpeg.get_ffmpeg_exe(), "-y", "-loglevel", "error", "-f", "rawvideo", "-pix_fmt", "rgb24", "-s", f"{w}x{h}",
         "-r", f"{fps}", "-i", "-", "-c:v", "libx264", "-pix_fmt", "yuv420p", "-movflags", "+faststart", str(out_mp4)],
        stdin=subprocess.PIPE)

    counts = {"helmet": 0, "no_helmet": 0}
    frames_with = {"helmet": 0, "no_helmet": 0}
    best = (-1, None)  # poster: the frame with the most no_helmet detections, else the middle one
    n = 0
    start = time.perf_counter()
    while True:
        ok, frame = cap.read()
        if not ok:
            break
        image = Image.fromarray(cv2.cvtColor(frame, cv2.COLOR_BGR2RGB))
        result = predict_image_tiled(image, WEIGHTS, model=model, device=args.device, **SETTINGS)
        seen = {"helmet": 0, "no_helmet": 0}
        for d in result["detections"]:
            seen[d["class_name"]] += 1
        for k in counts:
            counts[k] += seen[k]
            frames_with[k] += bool(seen[k])
        rendered = np.asarray(result["image"])
        ffmpeg.stdin.write(rendered.tobytes())
        if seen["no_helmet"] > best[0]:
            best = (seen["no_helmet"], rendered)
        n += 1
    ffmpeg.stdin.close()
    ffmpeg.wait()
    cap.release()
    if best[1] is None:
        raise SystemExit("no frames read")
    Image.fromarray(best[1]).save(out_jpg, quality=88)

    sidecar = {
        "status": "completed",
        "source": Path(args.video).name,
        "source_url": args.source,
        "video": out_mp4.name,
        "frames": n,
        "fps": round(fps, 2),
        "duration_seconds": round(n / fps, 1),
        "width": w,
        "height": h,
        "detection_counts": counts,
        "frames_with_detection": frames_with,
        "elapsed_seconds": round(time.perf_counter() - start, 1),
        "profile": PROFILE,
    }
    out_json.write_text(json.dumps(sidecar, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(json.dumps(sidecar, indent=2))
    return 0


if __name__ == "__main__":
    sys.exit(main())
