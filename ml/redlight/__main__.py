"""CLI: python -m redlight {run,preview,calibrate,eval-events} ..."""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import cv2
from .calibration import run_wizard

from .config import CameraConfig
from .evaluate import match_events
from .pipeline import RedLightPipeline, approach_geometry, draw_overlay, geometry_warnings
from .light import LightReading


def _grab(video: str, t: float):
    cap = cv2.VideoCapture(video)
    fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
    cap.set(cv2.CAP_PROP_POS_FRAMES, int(t * fps))
    ok, frame = cap.read()
    cap.release()
    if not ok:
        raise RuntimeError(f"không đọc được khung hình tại {t}s của {video}")
    return frame


def cmd_run(args) -> int:
    camera = CameraConfig.from_yaml(args.config)
    pipeline = RedLightPipeline(
        camera, args.vehicle_weights, args.light_weights, device=args.device,
        vehicle_imgsz=args.imgsz, vehicle_conf=args.conf, vehicle_iou=args.iou, tracker=args.tracker,
    )
    report = pipeline.run(args.video, args.out, save_video=not args.no_video, max_frames=args.max_frames, start_s=args.start)
    print(json.dumps({k: v for k, v in report.items() if k != "events"}, ensure_ascii=False, indent=2))
    for event in report["events"]:
        print(f"  VI PHAM t={event['t']:.2f}s  {event['vehicle_class']} #{event['track_id']}  den={event['light_state']} ({event['red_duration_s']}s)")
    return 0


def cmd_preview(args) -> int:
    camera = CameraConfig.from_yaml(args.config)
    frame = _grab(args.video, args.t)
    size = (frame.shape[1], frame.shape[0])
    geom = approach_geometry(camera, size)
    readings = {ap.id: ap.scheduled_reading(args.t) if ap.light_schedule else LightReading(ap.light_state or "unknown", 1.0, None)
                for ap in camera.approaches}
    warnings = geometry_warnings(camera)
    shown = draw_overlay(frame, geom, readings, [], set(), 0, args.t, warnings)
    Path(args.out).parent.mkdir(parents=True, exist_ok=True)
    if not cv2.imwrite(args.out, shown):
        raise OSError(f"không ghi được preview: {args.out}")
    print(f"đã ghi {args.out}")
    for warning in warnings:
        print("CẢNH BÁO:", warning)
    return 0


def cmd_eval(args) -> int:
    pred = json.loads(Path(args.pred).read_text(encoding="utf-8"))
    truth = json.loads(Path(args.truth).read_text(encoding="utf-8"))
    pred_events = pred["events"] if isinstance(pred, dict) else pred
    truth_events = truth["events"] if isinstance(truth, dict) else truth
    print(json.dumps(match_events(pred_events, truth_events, args.tol), ensure_ascii=False, indent=2))
    return 0


def cmd_calibrate(args) -> int:
    return run_wizard(args, _grab)
def main(argv=None) -> int:
    for stream in (sys.stdout, sys.stderr):  # trợ giúp và báo cáo có tiếng Việt; stdout chuyển hướng (ra tệp, qua pipe) trên Windows mặc định là cp1252 và sẽ lỗi
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8", errors="replace")
    parser = argparse.ArgumentParser(prog="redlight", description="Phát hiện vượt đèn đỏ")
    sub = parser.add_subparsers(dest="cmd", required=True)

    run = sub.add_parser("run", help="xử lý một video")
    run.add_argument("--video", required=True)
    run.add_argument("--config", required=True)
    run.add_argument("--vehicle-weights", required=True)
    run.add_argument("--light-weights", default=None, help="bỏ trống = dùng baseline HSV")
    run.add_argument("--out", required=True)
    run.add_argument("--device", default=None)
    run.add_argument("--imgsz", type=int, default=None, help="kích thước suy luận model xe; bỏ trống = đúng kích thước lúc huấn luyện")
    run.add_argument("--conf", type=float, default=None, help="ghi đè vehicle_conf trong YAML; mặc định dùng cấu hình camera")
    run.add_argument("--iou", type=float, default=None, help="ghi đè vehicle_iou trong YAML; mặc định dùng cấu hình camera")
    run.add_argument("--tracker", default=None, help="ghi đè vehicle_tracker trong YAML; mặc định dùng cấu hình camera")
    run.add_argument("--max-frames", type=int, default=None)
    run.add_argument("--start", type=float, default=0.0, help="giây bắt đầu")
    run.add_argument("--no-video", action="store_true")
    run.set_defaults(func=cmd_run)

    prev = sub.add_parser("preview", help="vẽ vạch dừng/ROI lên một khung để kiểm tra cấu hình")
    prev.add_argument("--video", required=True)
    prev.add_argument("--config", required=True)
    prev.add_argument("--t", type=float, default=0.0)
    prev.add_argument("--out", required=True)
    prev.set_defaults(func=cmd_preview)

    cal = sub.add_parser("calibrate", help="chọn vạch dừng/ROI đèn bằng chuột")
    cal.add_argument("--video", required=True)
    cal.add_argument("--camera-id", required=True)
    cal.add_argument("--t", type=float, default=0.0)
    cal.add_argument("--approach-id", action="append", help="id cho approach theo thứ tự; bỏ trống sẽ dùng approach_1, approach_2, ...")
    cal.add_argument("--out", required=True)
    cal.set_defaults(func=cmd_calibrate)

    ev = sub.add_parser("eval-events", help="đánh giá sự kiện dự đoán so với nhãn thật")
    ev.add_argument("--pred", required=True)
    ev.add_argument("--truth", required=True)
    ev.add_argument("--tol", type=float, default=1.0)
    ev.set_defaults(func=cmd_eval)

    args = parser.parse_args(argv)
    return args.func(args)


if __name__ == "__main__":
    sys.exit(main())
