# Nguồn CCTV dùng được và đã loại bỏ

Trang **CCTV giao thông** chỉ liệt kê camera mà video phát được ngay trong web. Tài liệu này ghi lại nguồn nào dùng được (kèm URL gốc/API để dùng lại), nguồn nào đã loại và lý do. Tất cả phục vụ nghiên cứu học tập; xem công khai không đồng nghĩa được tải, huấn luyện hoặc phân phối lại.

> **Tình trạng:** kiểm tra ngày `2026-12-09`. Tệp máy đọc: [`docs/data/live-hls-cameras.csv`](data/live-hls-cameras.csv) (766 camera: 394 Seattle SDOT, 364 DelDOT, 8 YouTube live).

## 1. Nguồn chạy được trong web

| Nguồn | Cách phát | URL gốc / API | Ghi chú |
| --- | --- | --- | --- |
| Seattle SDOT | HLS (hls.js), trình duyệt tải trực tiếp | Playlist `https://61e0c5d388c2e.streamlock.net/live/<tên>.stream/playlist.m3u8`; trang tham chiếu <https://the-sink.github.io/seattle-traffic-cams/> | Máy chủ Wowza gửi `Access-Control-Allow-Origin: *`; từ Việt Nam phản hồi chậm (30–60 giây mới có hình). Chrome tự báo hỗ trợ HLS gốc nhưng lỗi với luồng này, nên dùng hls.js trước |
| DelDOT (Delaware) | HLS | `https://video.deldot.gov:443/live/<mã>.stream/playlist.m3u8`; bản đồ <https://deldot.gov/map/> | Nhiều camera PTZ nên góc quay thay đổi; bitrate thấp (~0,2 Mbps) |
| YouTube live | Nhúng chính thức `youtube-nocookie.com/embed/<id>` | `https://www.youtube.com/watch?v=<id>` | Luồng HLS cho AI lấy bằng `yt-dlp -g -f "bv*[height<=720]"` (API `GET /api/cctv/{id}/playback?resolve=1`), link hết hạn sau vài giờ |

Cách đưa camera mới vào: thêm một dòng vào `live-hls-cameras.csv` (`source, id, name, region, stream_type, stream_url, page_url, lat, lon, bitrate_kbps, resolution, notes`). HLS chỉ được nhận từ hai host trong danh sách cho phép (`CctvController::HLS_HOSTS`, `resources/js/lib/cctv.js`); muốn thêm host mới phải sửa cả hai nơi và chạy lại test.

Camera nào được model nào theo dõi nằm trong `config/camera_models.php` (Tai nạn: CMR-0398, CMR-0087, CMR-0392, SCAM015; Ngập lụt: CMR-0398, CMR-0392; Vượt đèn đỏ: CMR-0003, KCAM184; Mũ bảo hiểm: yOovd4U8f8c, yznpQlk0exE). Model được bật ở trang chi tiết của model đó, không ở trang CCTV. Camera Vượt đèn đỏ còn phải được dịch vụ Red Light đăng ký vạch (`red_light_ai/configs/cameras`). Xem `docs/API.md`.

## 2. Nguồn đã loại: OpenCCTV Việt Nam

Trang `https://opencctv.org/cameras/vietnam/category/traffic` liệt kê camera Bình Dương, Hà Nội, TP.HCM (1.283 trang lúc thu thập tháng 10/2026). Đã loại khỏi web vì **không phát được trong web**:

- Ngày 09/12/2026 quét lại: 730/1.283 trang đã bị OpenCCTV gỡ (404); 553 trang còn lại không có link ảnh nhúng được.
- Mỗi camera chỉ có ảnh tĩnh `https://opencctv.org/still/<id>.jpg` (cập nhật định kỳ, không phải video; nguồn gốc là Windy). Máy chủ gửi `cross-origin-resource-policy: same-origin`, `x-frame-options: SAMEORIGIN` và `referrer-policy: same-origin` nên trang khác không nhúng được. Phát lại qua proxy của server sẽ vượt qua chính sách chặn của nguồn nên không làm.
- Trước đây một số camera TP.HCM có link ảnh gốc của Cổng giao thông TP.HCM (`https://giaothong.hochiminhcity.gov.vn/render/ImageHandler.ashx?id=<24 ký tự hex>`) trên trang OpenCCTV; các trang hiện tại không còn link này.

Danh sách 553 URL còn sống (ngày 09/12/2026) nằm trong lịch sử git (commit `80be8f5`, tệp `docs/data/opencctv-vietnam-traffic.csv`) nếu cần tra lại. Tên khu vực trong đó theo nguồn gốc.

## 3. Hướng đi cho camera Việt Nam

Không có nguồn công khai nào ở Việt Nam phát video xem được trong web. Muốn có camera Việt Nam cần thỏa thuận với đơn vị quản lý camera (ví dụ Sở GTVT, trung tâm điều hành giao thông) để nhận luồng RTSP/HLS hoặc API, rồi thêm vào `live-hls-cameras.csv` hoặc cho dịch vụ AI đọc trực tiếp luồng đó (xem `docs/DEMO.md`, mục câu hỏi thường gặp). Cổng giao thông TP.HCM (`giaothong.hochiminhcity.gov.vn`) là nơi cần hỏi đầu tiên.
