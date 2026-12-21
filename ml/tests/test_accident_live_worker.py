"""Accident live worker: job manager and HTTP API with a fake runner (no model, no network)."""
import json
import threading
import time
import urllib.error
import urllib.request
from http.server import ThreadingHTTPServer

from ml.accident import live_worker as lw

EVENT = {"timestamp_start": 4.0, "timestamp_end": 7.0, "source_id": "CMR-0398", "incident_score": 0.97,
         "rule": {"sid": 1, "reason": "verified"}}


def wait_for(cond, timeout=3.0):
    end = time.time() + timeout
    while time.time() < end:
        if cond():
            return True
        time.sleep(0.01)
    return False


def test_live_event_ids_are_unique_per_run():
    first = lw.build_payload(EVENT, "live", "20261210101010ab12")
    assert first["worker_event_id"] == "CMR-0398:20261210101010ab12:1"
    assert first["worker_event_id"] != lw.build_payload(EVENT, "live", "20261210111111cd34")["worker_event_id"]


def test_manager_runs_one_job_pushes_events_and_refuses_a_second():
    pushed, release = [], threading.Event()

    def runner(url, camera, stop_event, status, on_event):
        on_event(EVENT, None)
        release.wait(2)

    manager = lw.JobManager(runner, lambda ev, evidence, camera, run_id: pushed.append((camera, run_id)))
    manager.start("CMR-0398", "https://x/playlist.m3u8")
    assert wait_for(lambda: pushed)
    try:
        manager.start("CMR-0055", "https://y/playlist.m3u8")
        raise AssertionError("second job accepted")
    except lw.Busy:
        pass
    release.set()
    assert wait_for(lambda: not manager.running())
    assert manager.snapshot()["state"] == "ended" and manager.snapshot()["pushed"] == 1


def test_http_api_needs_the_token_and_validates_input():
    manager = lw.JobManager(lambda *a: None, lambda *a: None)
    server = ThreadingHTTPServer(("127.0.0.1", 0), lw.make_handler(manager, "secret", {"model": "m"}, False))
    threading.Thread(target=server.serve_forever, daemon=True).start()
    base = f"http://127.0.0.1:{server.server_address[1]}"

    def call(path, body=None, token="secret"):
        req = urllib.request.Request(base + path, data=None if body is None else json.dumps(body).encode(),
                                     headers={"Authorization": f"Bearer {token}"})
        try:
            with urllib.request.urlopen(req, timeout=3) as r:
                return r.status
        except urllib.error.HTTPError as e:
            return e.code

    try:
        assert call("/health", token="wrong") == 401
        assert call("/health") == 200
        assert call("/start", {"camera": "../x", "stream_url": "https://a"}) == 422
        assert call("/start", {"camera": "CMR-0398", "stream_url": "file:///etc/passwd"}) == 422
        assert call("/start", {"camera": "CMR-0398", "stream_url": "https://a/playlist.m3u8"}) == 202
    finally:
        server.shutdown()


def test_zone_file_is_found_only_for_safe_camera_ids():
    zones = lw.PROJECT_ROOT / "ml" / "accident" / "zones"
    assert lw.camera_zones(zones, "CMR-0398") is not None
    assert lw.camera_zones(zones, "../CMR-0398") is None


def test_live_threshold_replaces_threshold_only_for_live_streams():
    from ml.accident import tile_scan as TS
    yaml_cfg = {"threshold": 0.97, "live_threshold": 1.01, "live_warmup_sec": 10.0}
    live = TS.TileInferConfig.from_dict(lw.live_config(yaml_cfg))
    assert live.threshold > 1.0 and live.warmup_sec == 10.0
    # no live_threshold: the live worker uses the normal threshold
    assert lw.live_config({"threshold": 0.97})["threshold"] == 0.97
    # video tests and the CLI keep reading `threshold`, so the replayed results stay at 0.97
    assert TS.TileInferConfig.from_dict(yaml_cfg).threshold == 0.97


def test_repo_config_keeps_video_threshold_and_disables_live_alerts():
    from ml.accident import inference_tiles as IT
    assert IT.CFG_YAML["threshold"] == 0.97
    assert IT.CFG_YAML["live_threshold"] > 1.0
