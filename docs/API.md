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

Read-only catalog for the `/dashboard/cctv` screen. Merges two local CSV files and never touches the database, fetches remote images, verifies camera uptime or proxies streams:

- `docs/data/live-hls-cameras.csv` (`cctv.live_catalog_path`, optional): public **live video** cameras. HLS playlists are accepted only on the whitelisted origins `video.deldot.gov` (DelDOT) and `61e0c5d388c2e.streamlock.net` (Seattle SDOT), over HTTPS, port 443, path ending in `.m3u8`, no query string. YouTube live entries are accepted only as an 11-character video id. Rows that fail validation are dropped. These rows come first (`feed: "video"`, `status: "public_live"`).
- `docs/data/opencctv-vietnam-traffic.csv` (`cctv.catalog_path`, required): OpenCCTV Vietnam pages (`feed: "snapshot"`, `status: "unverified"`).

| Query | Contract |
| --- | --- |
| `q` | Optional string, up to 120 characters; case/accent-insensitive match on name, region, source or camera ID |
| `region` | Optional exact region label from `regions`, up to 80 characters |
| `feed` | Optional `video` or `snapshot` |
| `scope` | Optional `vn` (Vietnam regions) or `intl` (every other region); also narrows the returned `regions`. `meta.vietnam_total` counts the Vietnam cameras |
| `page` | Integer >= 1, default 1; clamped to the last page |
| `per_page` | Integer 6-48, default 24 |

Response shape (two illustrative rows, counts reflect the bundled catalogs):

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
    "id": "353925",
    "name": "An Binh Ward",
    "region": "Bình Dương",
    "source": "OpenCCTV",
    "feed": "snapshot",
    "page_url": "https://opencctv.org/cameras/vietnam/binh-duong-province/an-binh-ward/an-binh-ward-353925",
    "playback": "resolve_on_select",
    "status": "unverified"
  }],
  "meta": {
    "total": 2049,
    "catalog_total": 2049,
    "video_total": 766,
    "current_page": 1,
    "last_page": 86,
    "per_page": 24,
    "catalog_updated_at": "2026-10-25",
    "source": "OpenCCTV public camera index + public HLS traffic cameras"
  },
  "regions": ["Bình Dương", "Delaware, Mỹ", "Hà Nội", "Kingston, Jamaica", "Seattle, Mỹ", "TP. Hồ Chí Minh", "Tokyo, Nhật Bản"]
}
```

`total` is the filtered count; `catalog_total` counts accepted rows, `video_total` the live video ones; neither counts online streams. YouTube rows have `playback: "youtube"` and no `stream_url`. Region labels follow the source catalog. Empty searches return `data: []`, `total: 0`, and page 1 of 1. A missing/unreadable OpenCCTV file or invalid headers return `503` without `data`; a missing live catalog only hides the live rows; invalid queries return `422`.

Only HTTPS OpenCCTV Vietnam camera-page URLs without query strings are accepted; duplicate URLs and unsafe entries are skipped. The local-video player is browser-only and has no upload endpoint.

### `GET /api/cctv/{id}/playback`

Resolves one existing catalog ID (`[A-Za-z0-9_-]{1,40}`, 30 requests/minute per client). Behaviour depends on the row's `playback`:

- `hls`: returns `data: {type: "hls", stream_url, latency_seconds: 15, source, page_url, notes}` straight from the catalog, with no outbound request. The browser loads the playlist itself (hls.js, or native HLS on Safari); both origins send `Access-Control-Allow-Origin: *`. Nothing is proxied. The same `stream_url` is what the AI services read with OpenCV/ffmpeg.
- `youtube`: returns `data: {type: "youtube", video_id, embed_url, watch_url, hls_url: null, hls_error: null, source, page_url, notes}`. The browser plays the official `youtube-nocookie.com` embed. With `?resolve=1` the server runs `yt-dlp -g -f "bv*[height<=720]"` (`cctv.yt_dlp_path`, env `CCTV_YT_DLP_PATH`, empty disables it), accepts only an `https://*.googlevideo.com/...m3u8` result, caches it for 4 hours (YouTube links expire after ~6 hours) and returns it as `hls_url` for the AI services; failures set `hls_error` and keep `hls_url: null` with HTTP 200.
- `resolve_on_select` (OpenCCTV): reads only that camera's allowlisted OpenCCTV page, with redirects disabled and an 8-second timeout. Accepts only a public original-image link matching `https://giaothong.hochiminhcity.gov.vn/render/ImageHandler.ashx?id=<24 hex characters>`, without extra query parameters. Does not fetch or proxy image bytes, signed OpenCCTV feeds, arbitrary URLs or credentials. Successful metadata is cached for 6 hours. Returns `data: {type: "snapshot", image_url, refresh_seconds: 20, source, page_url}` when found, or `type: "external_only", image_url: null` otherwise; upstream HTTP failures `502`, connection/timeouts `504`.

Unknown IDs return `404`, rate limits `429`. Availability of a URL does not prove that its camera is online or that the image is fresh.

The browser displays the original image directly, refreshes only the selected camera every 20 seconds, and pauses on hidden tabs or viewer teardown. Failed refreshes retain the last image with a stale label. Received time is local browser time, not a camera capture timestamp. Snapshot playback is not continuous video; HLS playback is continuous but 10–20 seconds behind real time.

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
