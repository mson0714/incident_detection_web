"""
Send confirmed accident events (events.json written by inference_tiles.py) to the web platform.

This is the AI -> web contract: one POST per event to /api/v1/accident/events with a bearer token. The web
derives the event id from camera + worker_event_id, so running this twice never creates duplicate alerts.

Usage (from the project root):
    set ACCIDENT_API_TOKEN=<token from the web .env>
    py -3.12 -m ml.accident.push_events --events ml/runs/accident-tiles --url http://127.0.0.1:8000
    py -3.12 -m ml.accident.push_events --events ml/runs/accident-tiles/test2/events.json --source-kind live

`--events` takes one events.json or a folder: every <folder>/<video>/events.json is sent. The evidence image
(ev<N>.jpg, written next to events.json unless inference ran with --no-evidence) is attached when it exists.
"""
from __future__ import annotations

import argparse
import json
import os
import sys
from pathlib import Path

import requests

SOURCE_KINDS = ("sample", "upload", "live")


def build_payload(event: dict, source_kind: str, run_id: str | None = None) -> dict:
    """PipelineEvent dict (as written to events.json) -> body of POST /api/v1/accident/events.
    run_id makes the event id unique per detection run (a live worker restarts its alarm counter every run)."""
    rule = event.get("rule") or {}
    t_end = event.get("timestamp_end")
    t_start = event["timestamp_start"]
    payload = {
        "worker_event_id": ":".join(str(x) for x in (event["source_id"], run_id, rule.get("sid", round(t_end if t_end is not None else t_start, 2))) if x is not None),
        "camera": event["source_id"],
        "source_kind": source_kind,
        "timestamp_start": t_start,
        "timestamp_end": t_end if t_end is not None else t_start,
        "incident_score": min(1.0, max(0.0, float(event.get("incident_score") or 0.0))),
    }
    if event.get("bbox"):
        payload["bbox"] = {k: event["bbox"][k] for k in ("x1", "y1", "x2", "y2")}
    if rule:
        payload["rule"] = {k: rule[k] for k in ("reason", "keep_ratio", "steps", "t_trigger") if k in rule}
    return payload


def flatten(payload: dict) -> dict:
    """multipart/form-data cannot carry nested objects: bbox/rule become bbox[x1], rule[reason]..."""
    out = {}
    for key, value in payload.items():
        if isinstance(value, dict):
            out.update({f"{key}[{sub}]": sub_value for sub, sub_value in value.items()})
        else:
            out[key] = value
    return out


def find_event_files(path: Path) -> list[Path]:
    if path.is_file():
        return [path]
    return sorted(path.glob("*/events.json"))


def evidence_for(events_file: Path, event: dict) -> Path | None:
    sid = (event.get("rule") or {}).get("sid")
    candidate = events_file.parent / f"ev{sid}.jpg"
    return candidate if sid is not None and candidate.exists() else None


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--events", required=True, help="events.json or a folder of <video>/events.json")
    ap.add_argument("--url", default=os.environ.get("ACCIDENT_WEB_URL", "http://127.0.0.1:8000"))
    ap.add_argument("--token", default=os.environ.get("ACCIDENT_API_TOKEN", ""), help="default: env ACCIDENT_API_TOKEN")
    ap.add_argument("--source-kind", choices=SOURCE_KINDS, default="sample",
                    help="sample = test clip, upload = clip uploaded by a user, live = real camera stream")
    ap.add_argument("--dry-run", action="store_true", help="print the payloads, send nothing")
    args = ap.parse_args()
    if not args.token and not args.dry_run:
        print("Missing token: set ACCIDENT_API_TOKEN or pass --token", file=sys.stderr)
        return 2

    files = find_event_files(Path(args.events))
    if not files:
        print(f"No events.json under {args.events}", file=sys.stderr)
        return 1
    endpoint = args.url.rstrip("/") + "/api/v1/accident/events"
    sent = failed = 0
    for events_file in files:
        for event in json.loads(events_file.read_text(encoding="utf-8")):
            payload = build_payload(event, args.source_kind)
            evidence = evidence_for(events_file, event)
            label = f"{payload['camera']} @ {payload['timestamp_end']:.1f}s"
            if args.dry_run:
                print(label, json.dumps(payload), "evidence:", evidence)
                continue
            files_arg = {"evidence": (evidence.name, evidence.read_bytes(), "image/jpeg")} if evidence else None
            r = requests.post(endpoint, headers={"Authorization": f"Bearer {args.token}", "Accept": "application/json"},
                              data=flatten(payload), files=files_arg, timeout=30)
            if r.status_code in (200, 201):
                sent += 1
                print(f"OK   {label} -> {'created' if r.status_code == 201 else 'already stored'}")
            else:
                failed += 1
                print(f"FAIL {label} -> HTTP {r.status_code} {r.text[:200]}", file=sys.stderr)
    print(f"sent {sent}, failed {failed}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
