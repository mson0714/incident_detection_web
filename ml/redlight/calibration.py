"""Interactive camera setup. Draft coordinates are pixels on a fixed camera."""
from __future__ import annotations

import copy
from dataclasses import dataclass, field
from pathlib import Path

import cv2
import numpy as np
import yaml

from .config import ApproachConfig, CameraConfig, SAFE_ID


@dataclass
class Draft:
    id: str
    points: list = field(default_factory=list)  # line, before, then two ROI corners
    zone: list = field(default_factory=list)

    def row(self, width, height):
        if len(self.points) != 5:
            raise ValueError(f"{self.id}: finish line, before point and ROI")
        def norm(p):
            return [round(p[0] / width, 6), round(p[1] / height, 6)]
        a, b, before, u, v = map(norm, self.points)
        row = dict(id=self.id, stop_line=[a, b], before_point=before,
                   light_roi=[min(u[0], v[0]), min(u[1], v[1]), max(u[0], v[0]), max(u[1], v[1])])
        if self.zone:
            row["approach_polygon"] = list(map(norm, self.zone))
        row["direction"] = ApproachConfig.from_dict(row).direction
        return row


def camera_document(camera_id, drafts, size):
    rows = [d.row(*size) for d in drafts]
    doc = dict(camera_id=camera_id, approaches=rows)
    # Store repeated coordinates once. Distinct phases may still have their own ROI.
    rois = [row["light_roi"] for row in rows]
    shared = next((roi for roi in rois if rois.count(roi) > 1), None)
    if shared:
        doc["common_light_roi"] = shared
        for row in rows:
            if row["light_roi"] == shared:
                row["light_roi"] = "shared"
    CameraConfig.from_dict(doc)
    return doc


def run_wizard(args, grab):
    ids = args.approach_id or []
    if not all(SAFE_ID.fullmatch(s) for s in [args.camera_id, *ids]) or len(set(ids)) != len(ids):
        raise ValueError("camera/approach IDs must be safe and approach IDs unique")
    t = max(0.0, args.t)
    frame = grab(args.video, t)
    h, w = frame.shape[:2]
    drafts = [Draft(ids[0] if ids else "approach_1")]
    active, zone, serial = 0, False, 1
    history = []
    message = ""
    window = "Camera calibration"

    def remember():
        history.append((copy.deepcopy(drafts), active, zone, serial))

    def click(event, x, y, flags, param):
        if event != cv2.EVENT_LBUTTONDOWN:
            return
        item = drafts[active]
        if zone or len(item.points) < 5:
            remember()
            (item.zone if zone else item.points).append((x, y))

    cv2.namedWindow(window, cv2.WINDOW_NORMAL)
    cv2.resizeWindow(window, min(w, 1280), round(min(w, 1280) * h / w))
    cv2.setMouseCallback(window, click)
    try:
        while True:
            item = drafts[active]
            canvas = frame.copy()
            for draft in drafts:
                pts = draft.points
                color = (0, 240, 255) if draft is item else (170, 170, 170)
                for p in pts:
                    cv2.circle(canvas, p, 4, color, -1)
                if len(pts) >= 2:
                    cv2.line(canvas, pts[0], pts[1], color, 3)
                    cv2.putText(canvas, draft.id, pts[0], 0, 0.7, color, 2)
                if len(pts) >= 3:
                    mid = tuple((u + v) // 2 for u, v in zip(pts[0], pts[1]))
                    cv2.arrowedLine(canvas, pts[2], mid, color, 3, tipLength=0.1)
                if len(pts) == 5:
                    cv2.rectangle(canvas, pts[3], pts[4], color, 2)
                if draft.zone:
                    cv2.polylines(canvas, [np.int32(draft.zone)], True, color, 2)
            stage = "zone vertices (Z finish)" if zone else (
                "stop line 1", "stop line 2", "before side", "ROI corner or L reuse", "ROI corner 2", "ready")[len(item.points)]
            for i, line in enumerate((f"{item.id} [{active+1}/{len(drafts)}]  t={t:.1f}s: {stage}",
                                      "[ ] frame | A add | Tab select | E redraw | X delete | U undo | Z zone | L reuse | S save | Q quit", message)):
                cv2.putText(canvas, line, (8, 24 + 26*i), 0, 0.63, (0, 0, 0), 4)
                cv2.putText(canvas, line, (8, 24 + 26*i), 0, 0.63, (0, 245, 255), 1)
            cv2.imshow(window, canvas)
            key = cv2.waitKey(30) & 255
            if key in (27, ord("q")) or cv2.getWindowProperty(window, cv2.WND_PROP_VISIBLE) < 1:
                return 1
            if key == 255:
                continue
            message = ""
            try:
                if key in (ord("["), ord("]")):
                    target = max(0., t + (1 if key == ord("]") else -1))
                    frame = grab(args.video, target)
                    t = target
                elif key == ord("a"):
                    item.row(w, h)
                    remember()
                    serial += 1
                    new_id = ids[serial-1] if serial <= len(ids) else f"approach_{serial}"
                    while any(d.id == new_id for d in drafts):
                        serial += 1
                        new_id = f"approach_{serial}"
                    drafts.append(Draft(new_id))
                    active, zone = len(drafts)-1, False
                elif key == 9:
                    active, zone = (active + 1) % len(drafts), False
                elif key == ord("e"):
                    remember()
                    drafts[active], zone = Draft(item.id), False
                elif key == ord("x") and len(drafts) > 1:
                    remember()
                    drafts.pop(active)
                    active, zone = min(active, len(drafts)-1), False
                elif key == ord("u") and history:
                    drafts, active, zone, serial = history.pop()
                elif key == ord("l") and len(item.points) >= 3:
                    donor = next((d for d in reversed(drafts[:active] + drafts[active+1:]) if len(d.points) == 5), None)
                    if donor:
                        remember()
                        item.points[3:] = donor.points[3:]
                        message = f"ROI copied from {donor.id}"
                elif key == ord("z") and len(item.points) == 5:
                    remember()
                    zone = not zone
                elif key == ord("s"):
                    doc = camera_document(args.camera_id, drafts, (w, h))
                    out = Path(args.out)
                    out.parent.mkdir(parents=True, exist_ok=True)
                    out.write_text(yaml.safe_dump(doc, sort_keys=False), encoding="utf-8")
                    print(f"{len(drafts)} approaches -> {out}")
                    return 0
            except (ValueError, RuntimeError) as exc:
                message = str(exc)
                print(message)
    finally:
        cv2.destroyWindow(window)
