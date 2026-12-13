# Airscope API

HTTP/JSON contract for the Laravel backend used by the Vue dashboard: the CCTV camera catalog, and the Flood, Red Light and Helmet detection APIs. Loading a page never runs a model or creates an alert.

## Conventions

- Base URL: `/api` (local: `http://localhost:8000/api`).
- Content type: `application/json; charset=utf-8`.
- Timestamps are ISO-8601 strings in UTC (for example `2026-09-13T07:00:00.000000Z`).
- Validation failures return HTTP `422`; database health failures return HTTP `503`.

Validation error envelope (Laravel default):

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "per_page": ["The per page field must be between 6 and 48."]
  }
}
```

## Endpoints

### `GET /api/cctv`

Read-only catalog for the `/dashboard/cctv` screen. It lists only cameras that **play inside the web app** (public live video); pages that can merely be opened elsewhere are not listed. It reads one local CSV and never touches the database, fetches remote images, verifies camera uptime or proxies streams:

- `docs/data/live-hls-cameras.csv` (`cctv.live_catalog_path`; set `CCTV_LIVE_CATALOG_PATH` to an empty string to hide it): public **live video** cameras. HLS playlists are accepted only on the whitelisted origins `video.deldot.gov` (DelDOT) and `61e0c5d388c2e.streamlock.net` (Seattle SDOT), over HTTPS, port 443, path ending in `.m3u8`, no query string. YouTube live entries are accepted by their 11-character video id. Unknown hosts, `http`, query strings, odd ids, duplicates and unsafe page URLs are dropped at load time.

| Query | Contract |
| --- | --- |
| `q` | Optional string, up to 120 characters; case/accent-insensitive match on name, region, source or camera ID |
| `region` | Optional exact region label from `regions`, up to 80 characters |
| `page` | Integer >= 1, default 1; clamped to the last page |
| `per_page` | Integer 6-48, default 24 |

Response shape (two illustrative rows, counts reflect the bundled catalog):

```json
{
  "data": [{
    "id": "CMR-0322",
    "name": "24th Ave NW & NW Market St",
    "region": "Seattle, Mỹ",
    "source": "Seattle SDOT",
    "feed": "video",
    "page_url": "https://the-sink.github.io/seattle-traffic-cams/",
    "stream_url": "https://61e0c5d388c2e.streamlock.net/live/24_NW_Market_EW.stream/playlist.m3u8",
    "playback": "hls",
    "status": "public_live",
    "notes": "Nhìn thẳng xuống giao lộ, thấy đèn và vạch dừng; 1280x720 15fps"
  }, {
    "id": "BPNCPQ-UDZA",
    "name": "Devon House – Hope Rd & Waterloo Rd (Kingston)",
    "region": "Kingston, Jamaica",
    "source": "YouTube live",
    "feed": "video",
    "page_url": "https://www.youtube.com/watch?v=BPNCPQ-UDZA",
    "playback": "youtube",
    "status": "public_live"
  }],
  "meta": {
    "total": 766,
    "catalog_total": 766,
    "current_page": 1,
    "last_page": 32,
    "per_page": 24,
    "catalog_updated_at": "2026-12-09",
    "source": "Public live traffic cameras (Seattle SDOT, DelDOT, YouTube live)"
  },
  "regions": ["Delaware, Mỹ", "Kingston, Jamaica", "Seattle, Mỹ", "Tokyo, Nhật Bản"]
}
```

`total` is the filtered count and `catalog_total` the accepted rows; neither counts online streams. YouTube rows have `playback: "youtube"` and no `stream_url`. Empty searches return `data: []`, `total: 0`, and page 1 of 1. A missing or invalid catalog file yields an empty list (`catalog_total: 0`). There is no Vietnamese camera in the catalog: no public Vietnamese source was found whose video or image can be embedded (see `docs/cctv-sources.md`). The local-video player is browser-only and has no upload endpoint.

### `GET /api/cctv/{id}/playback`

Resolves one existing catalog ID (`[A-Za-z0-9_-]{1,40}`, 30 requests/minute per client). Behaviour depends on the row's `playback`:

- `hls`: returns `data: {type: "hls", stream_url, latency_seconds: 15, bitrate_kbps, resolution, source, page_url, notes}` straight from the catalog, with no outbound request. The browser loads the playlist itself (hls.js first; native HLS only where hls.js is unsupported); both origins send `Access-Control-Allow-Origin: *`. Nothing is proxied. The same `stream_url` is what the AI services read with OpenCV.
- `youtube`: returns `data: {type: "youtube", video_id, embed_url, watch_url, hls_url: null, hls_error: null, source, page_url, notes}`. The browser plays the official `youtube-nocookie.com` embed. With `?resolve=1` the server runs `yt-dlp -g -f "bv*[height<=720]"` (`cctv.yt_dlp_path`, env `CCTV_YT_DLP_PATH`, empty disables it) to return a short-lived HLS playlist for the AI service (`hls_url`, cached 4 hours; only `googlevideo.com` playlists are accepted, failures go to `hls_error`).

Unknown IDs return `404`, rate limits `429`. Availability of a URL does not prove that its camera is online.

### `GET /api/health`

Checks application and database connectivity. This route is suitable for Docker/load-balancer probes and does not require authentication.

Healthy response (`200`):

```json
{
  "status": "ok",
  "database": "ok"
}
```

Unavailable database response (`503`):

```json
{ "status": "error", "database": "unavailable" }
```

## Flood Detection API (v1)

The auxiliary flood module is isolated under `/api/v1/flood`. `GET /health` is public; all other endpoints require `Authorization: Bearer <FLOOD_API_TOKEN>`. Leave `FLOOD_API_TOKEN` empty until the private worker is configured.

- `POST /cameras` registers camera metadata only (`id`, `name`, `source_type`, optional coordinates). RTSP URLs and credentials are never stored in the database.
- `POST /datasets` registers a prepared manifest using its SHA-256 and an explicit source/license declaration.
- `POST /models` registers a trained artifact and validation/test metrics.
- `POST /predictions` accepts an idempotent prediction (`request_id`, camera/model IDs, UTC `captured_at`, image SHA-256, `probabilities.normal`, `probabilities.flooded`, and `latency_ms`). Probabilities must sum to `1`; the label is derived server-side. Retrying the same request ID returns the original row; reusing it for different evidence returns `409`.
- `GET /cameras`, `/datasets`, `/models`, and `/predictions` provide paginated records. A frame prediction is evidence, not an alert; temporal smoothing/event rules are intentionally a later stage.

## Red Light AI (v1)

Dashboard có luồng phân tích video thật qua worker riêng. Báo cáo clip thuộc tài khoản gửi; ứng viên đèn đỏ có bằng chứng được ghi vào kho nội bộ dùng chung tại `/van-hanh/canh-bao`. Xem [hợp đồng API, cấu hình và cách chạy](red-light.md#api-dashboard) và [quy trình xác minh](red-light.md#kho-cảnh-báo-nội-bộ-từ-clip).

## Accident AI (v1)

Mô hình Tai nạn (X3D-S tile scan) chạy ở phía AI, không chạy trong web. Khi luật cảnh báo xác nhận một tai nạn, dịch vụ AI gửi một sự kiện (dạng `PipelineEvent`) vào web; web lưu vào `traffic_events` (`event_type = traffic_accident`, trạng thái `suspected`) và hiện popup cho người vận hành.

### `POST /api/v1/accident/events`

Bearer token `ACCIDENT_API_TOKEN` (`config/accident.php`). Chưa cấu hình token trả `503`, sai token trả `401`. Giới hạn 60 yêu cầu/phút. Nội dung JSON hoặc `multipart/form-data` (khi kèm ảnh):

| Trường | Ý nghĩa |
| --- | --- |
| `worker_event_id` | Bắt buộc, tối đa 200 ký tự. Cùng `camera` tạo ra id sự kiện, nên gửi lại không tạo bản trùng |
| `camera` | Bắt buộc, tối đa 200 ký tự (mã camera hoặc tên video) |
| `source_kind` | `sample` (clip mẫu), `upload` (clip tải lên) hoặc `live` (camera trực tiếp) |
| `timestamp_start`, `timestamp_end` | Giây trong video: lần nghi ngờ đầu và lúc luật xác nhận (`end >= start`) |
| `incident_score` | 0–1, xác suất tại vùng nghi vấn |
| `bbox` | Tùy chọn: `x1`, `y1`, `x2`, `y2` theo pixel khung gốc |
| `rule` | Tùy chọn: chi tiết luật (ví dụ `reason`, `keep_ratio`); tổng dung lượng chi tiết dưới 8 KB |
| `evidence` | Tùy chọn: ảnh JPEG (mặc định tối đa 3 MB, `ACCIDENT_EVIDENCE_MAX_KB`), lưu riêng tư và chỉ người vận hành xem được |

Trả `201 {"id": "...", "created": true}` cho sự kiện mới, `200 {"created": false}` khi đã có. Phía AI dùng `scripts/accident/push_events.py` để gửi các `events.json` do `inference_tiles.py` sinh ra.

### `GET /api/v1/accident/events` (người vận hành)

Trả `count`, `count_24h`, `pending` (đang `suspected`), `events` (20 sự kiện mới nhất) và `unseen` (tối đa 5 sự kiện `suspected` chưa bấm "Đã xem"; popup dựng từ danh sách này).

### `POST /api/v1/accident/events/{event}/seen` (người vận hành)

Đánh dấu `acknowledged_at`; popup không hiện lại. Xác minh (Xác nhận / Báo nhầm) làm ở `/van-hanh/canh-bao/{event}` như các loại khác.

### Phát hiện trực tiếp trên camera (người vận hành)

Web không chạy model. Khi người vận hành mở trang chi tiết Tai nạn, chọn một camera được gắn cho model này và bấm "Bắt đầu phát hiện", web nhờ worker AI `scripts/accident/live_worker.py` (`ACCIDENT_WORKER_URL`, mặc định `http://127.0.0.1:8093`, cùng token `ACCIDENT_API_TOKEN`) kéo luồng và chạy quét tile. Mỗi tai nạn được xác nhận quay lại web qua `POST /api/v1/accident/events` với `source_kind: "live"` (id sự kiện gồm cả mã lần chạy nên chạy lại không bị coi là trùng) và hiện popup. Mỗi lần chỉ chạy một camera.

| Đường dẫn | Ý nghĩa |
| --- | --- |
| `GET /api/v1/accident/live` | Trạng thái: `data.available`, `state` (`idle`, `starting`, `running`, `ended`, `error`, `stopped`, `offline` khi chưa kết nối worker), `camera`, `elapsed`, `t`, `max_p`, `alarms`, `step_ms`, `message` |
| `POST /api/v1/accident/live` | Body `{"camera": "<id>"}`; id phải có trong danh mục (`404` nếu không), được gắn cho Tai nạn trong `config/camera_models.php` và là camera HLS (nếu không thì `422`). Địa chỉ luồng lấy từ danh mục của server, không nhận từ client. `202` khi worker nhận, `409` khi worker đang theo dõi camera khác. 10 yêu cầu/phút |
| `DELETE /api/v1/accident/live` | Dừng công việc hiện tại |

### Camera gắn theo model

Mỗi model theo dõi camera riêng, chọn theo vị trí (`config/camera_models.php`: id camera trong danh mục và lý do chọn). Id không có trong danh mục bị bỏ qua.

| Đường dẫn | Ý nghĩa |
| --- | --- |
| `GET /api/v1/monitoring/cameras` | Công khai, 60 yêu cầu/phút. `data.<model>` với `model` là `accident`, `redlight`, `helmet`, `flood`: `live` (`accident`, `redlight` hoặc `null` khi model chưa chạy được trên luồng), `note` (lý do chưa gắn camera), `cameras` (dòng danh mục kèm `reason`) |
| `GET /api/cctv` | Mỗi dòng danh mục có thêm `models`: các model đang gắn camera đó |

API của worker (chỉ nghe trên 127.0.0.1, yêu cầu `Authorization: Bearer <ACCIDENT_API_TOKEN>`): `GET /health`, `GET /status`, `POST /start {camera, stream_url}` (`stream_url` phải là `https://` hoặc `rtsp://`), `POST /stop`.
