# CCTV công khai tại Việt Nam cho nghiên cứu

Catalog này phục vụ **nghiên cứu học tập về giao thông, ngập đường và thị giác máy tính**. Nó chỉ liệt kê các trang camera giao thông/thời tiết được công khai trên Internet; không phải cam kết rằng mọi feed đều đang online, liên tục hoặc được phép tải tự động.

> **Tình trạng catalog:** kiểm tra ngày `2026-10-04`.
> **Tệp máy đọc:** [`docs/data/opencctv-vietnam-traffic.csv`](data/opencctv-vietnam-traffic.csv) — `553` URL camera còn trang nguồn (kiểm tra ngày 09/12/2026; bản gốc 1.283, 730 trang đã bị OpenCCTV gỡ) duy nhất từ danh mục OpenCCTV (`1.284` listing trên `81` trang phân trang; một listing bị lặp).

Cập nhật lại catalog (chỉ lấy **URL trang công khai**, không tải frame) với:

```powershell
powershell -NoProfile -File scripts/collect-opencctv-vietnam.ps1
```

Script có delay mặc định `500 ms/request`; giảm tốc độ hoặc dừng nếu website yêu cầu. Hãy đọc điều khoản và `robots.txt` trước khi xây collector ảnh/video riêng.

## Camera video trực tiếp (HLS) cho module AI

Kiểm tra ngày `2026-10-25`: Việt Nam chưa có camera giao thông công khai nào phát video; cổng TP.HCM chỉ cho ảnh 11–20 giây/ảnh, Đà Nẵng (`camera.0511.vn`) đã đóng, Hà Nội chỉ xem qua app iHanoi. Vì module **Red Light AI** cần video liên tục để theo dõi xe qua vạch dừng, catalog thứ hai [`docs/data/live-hls-cameras.csv`](data/live-hls-cameras.csv) gom các nguồn video công khai ngoài Việt Nam đã đọc được bằng `ffprobe` và OpenCV:

| Nguồn | Số camera | Định dạng | Chất lượng đo được | Ghi chú |
| --- | --- | --- | --- | --- |
| [Seattle SDOT](https://the-sink.github.io/seattle-traffic-cams/) (danh sách `data/sdot.json`) | `394` giao lộ | HLS công khai, có CORS | 1280×720, 15 fps, trễ 10–20 s | Mẫu `CMR-0322` (24th Ave NW & NW Market St) nhìn thẳng xuống giao lộ, thấy đèn và vạch dừng |
| [DelDOT](https://deldot.gov/map/) (JSON `tmc.deldot.gov/json/videocamera.json`) | `364`, trong đó `189` giao lộ đô thị | HLS công khai, có CORS | 1920×1080, 15 fps | Camera PTZ, góc quay đổi theo ca trực; phải xem trước khi chọn |
| YouTube live giao lộ | `8` stream có đèn tín hiệu | Trình nhúng chính thức; HLS qua `yt-dlp` cho AI | 720p, 30–60 fps | Link HLS hết hạn sau ~6 giờ |

Cột CSV: `source,id,name,region,stream_type,stream_url,page_url,lat,lon,notes`. `CctvController` chỉ nhận HLS `https` trên hai origin `video.deldot.gov` và `61e0c5d388c2e.streamlock.net` (cổng 443, đường dẫn `.m3u8`, không query) và id YouTube 11 ký tự; dòng khác bị bỏ. Trình duyệt tải playlist trực tiếp từ nguồn (không proxy). Nút **Lấy link HLS cho AI** ở camera YouTube gọi `?resolve=1`, server chạy `yt-dlp` (`CCTV_YT_DLP_PATH`, để trống để tắt) và chỉ trả URL `*.googlevideo.com`.

Quyền sử dụng: SDOT và DelDOT là dữ liệu công khai của cơ quan nhà nước Mỹ, ghi nguồn khi dùng trong báo cáo. Luồng YouTube lấy qua `yt-dlp` chỉ dùng cho học thuật/demo, không phát lại hay lưu trữ công khai. Chi tiết khảo sát và cách ghi video mẫu: `red_light_ai/docs/cameras/NGUON_CAMERA_TRUC_TUYEN.md`.

## Nguồn đã xác minh truy cập được

### Xem trong Airscope

Mở **[http://127.0.0.1:8000/dashboard/cctv](http://127.0.0.1:8000/dashboard/cctv)** (địa chỉ cũ `/cctv` tự chuyển hướng) hoặc menu **CCTV giao thông**. Danh mục có tìm kiếm không dấu, lọc loại nguồn (video/ảnh), lọc khu vực và phân trang; API `GET /api/cctv` chỉ đọc hai CSV local, không tải frame hoặc kiểm tra hàng loạt camera.

Kiểm tra lại ngày `2026-10-05`: trang OpenCCTV vẫn trả `X-Frame-Options: SAMEORIGIN`, nhưng trang camera mẫu **11B Nguyễn Bỉnh Khiêm** có liên kết **Open feed URL** tới ảnh gốc công khai của Cổng giao thông TP.HCM. Ảnh gốc trả `200 image/jpeg` và hiển thị trực tiếp trong Airscope. Ứng dụng chỉ đọc trang của camera đang chọn để tìm đúng liên kết HTTPS `giaothong.hochiminhcity.gov.vn/render/ImageHandler.ashx?id=...`, cache metadata 6 giờ; không tải hàng loạt catalog, không proxy ảnh, không sử dụng signed feed/token OpenCCTV.

Trình xem cập nhật ảnh mỗi 20 giây, hỗ trợ tạm dừng/làm mới, dừng khi tab bị ẩn hoặc trình xem bị đóng. Đây là ảnh cập nhật, **không phải video liên tục**. Nhãn giờ nhận ảnh dùng giờ máy người xem, không xác nhận thời gian camera chụp. Nếu nguồn lỗi, ảnh trước đó được đánh dấu cũ; camera không có liên kết phù hợp chỉ mở tại nguồn. Không cam kết toàn bộ 1.283 camera hoạt động. Khả năng xem công khai không cấp quyền thu thập dataset, huấn luyện hoặc phân phối lại.

Tab **Video của bạn** hỗ trợ file MP4/WebM/OGV đã có quyền sử dụng qua blob URL trong trình duyệt. File không được upload, lưu frame hoặc gửi vào mô hình. Codec phải được trình duyệt hỗ trợ.

### Danh sách nguồn

| Nguồn | Phạm vi nhìn thấy | Dùng tốt cho | Lưu ý quyền sử dụng |
| --- | --- | --- | --- |
| [Cổng thông tin giao thông TP.HCM](https://giaothong.hochiminhcity.gov.vn/) | Bản đồ, camera và video mode của hệ thống thành phố | Kiểm tra thủ công, đối chiếu tên/vị trí, nghiên cứu HCM | Nguồn chính thức; dùng giao diện và điều khoản của cổng. Không gọi endpoint nội bộ hàng loạt hoặc vượt xác thực. |
| [OpenCCTV — Vietnam traffic](https://opencctv.org/cameras/vietnam/category/traffic) | `1.284` trang camera; nhiều nhất ở TP.HCM, có Bình Dương và Hà Nội trong catalog | Tạo danh sách điểm, chọn camera để đánh giá thủ công | Aggregator, không phải cơ quan quản lý; mỗi camera có trang riêng và loại feed cần kiểm tra lại. |
| [ARGOS ATLAS — Vietnam](https://argosatlas.com/en/cameras/vietnam/) | Trang nguồn báo `654` camera công khai: `642` ảnh tĩnh và `12` video; số thay đổi theo ngày | Ảnh định kỳ, geolocation, so sánh theo hành lang | Aggregator; cần tài khoản miễn phí trên bản đồ theo mô tả nguồn; phần lớn là still frame, không phải video liên tục. |
| [ARGOS ATLAS — Ho Chi Minh City](https://argosatlas.com/en/cameras/vietnam/ho-chi-minh-city/) | Trang nguồn báo `618` camera TP.HCM, toàn bộ là ảnh tĩnh tại thời điểm kiểm tra | Theo dõi trạng thái đường và xây bộ dữ liệu ảnh theo thời gian | Kiểm tra timestamp mỗi ảnh; camera đứng hình không đồng nghĩa đường vắng. |
| [Cameragiaothong.net](https://www.cameragiaothong.net/cameras) | Bản đồ độc lập; hiển thị nhiều khu vực TP.HCM, Gia Lai, Tây Ninh, Bình Dương/Thuận An và các phường/xã | Duyệt nguồn, tìm camera theo tên đường/khu vực | Trang tự nêu không trực thuộc cơ quan nhà nước; dùng như directory, không xem là nguồn chính thức. |
| [WorldCam — Vietnam traffic](https://worldcam.eu/webcams/category/traffic/vietnam) | Hiện liệt kê trang giao thông Đà Nẵng và TP.HCM | Kiểm tra thủ công, tham khảo webcam | Directory bên thứ ba; số lượng nhỏ hơn các catalog trên. |
| [WorldCam — Đà Nẵng](https://worldcam.eu/webcams/asia/vietnam/15633-da-nang-traffic) | Một webcam giao thông Đà Nẵng | Kiểm tra thủ công/đối chiếu hình ảnh | Không coi đây là API hoặc dataset được cấp phép. |

## Quy mô catalog OpenCCTV

File CSV không chứa ảnh, video, RTSP URL hay thông tin đăng nhập. Mỗi dòng chỉ có:

```text
platform,name,page_url,catalog_url,access,feed_type
```

Một số đường dẫn mẫu:

- [Hậu Giang - Nguyễn Văn Lượng, Phường 11, TP.HCM](https://opencctv.org/cameras/vietnam/ho-chi-minh-city/phuong-11/phuong-11-hau-giang-nguyen-van-luong-356491)
- [Phường 12, TP.HCM](https://opencctv.org/cameras/vietnam/ho-chi-minh-city/phuong-12/phuong-12-354074)
- [An Bình, Bình Dương](https://opencctv.org/cameras/vietnam/binh-duong-province/an-binh-ward/an-binh-ward-353925)
- [Danh mục trang 2](https://opencctv.org/cameras/vietnam/category/traffic?page=2)

OpenCCTV ghi loại feed theo từng trang. Một trang mẫu được gắn `IMAGE` và có tọa độ `10.7857, 106.7066`; cần đọc trang camera để xác minh hiện trạng thay vì suy đoán từ tên đường.

## Nguồn chỉ nên dùng để tham khảo

- [TrafficVision.Live — Vietnam](https://trafficvision.live/blog/vietnam-traffic-cameras): kết quả tìm kiếm quảng bá số lượng lớn, nhưng chưa được kiểm chứng độc lập trong catalog này.
- [Vietmap Live](https://vietmaplive.vietmap.vn/): sản phẩm thương mại/app; không mặc định có quyền tải dữ liệu nghiên cứu.
- Các ứng dụng “Camera Giao Thông VN” trên app store: phù hợp để xem thủ công; cần đọc điều khoản và không suy ra có API công khai.

## Quy trình nghiên cứu khuyến nghị

1. Chọn một nhóm nhỏ camera trong CSV, mở `page_url` và ghi lại `captured_at`, tên đường, tọa độ, loại feed và trạng thái online.
2. Đọc `Terms`, `Privacy`, `robots.txt` và điều kiện của **nguồn gốc feed**, không chỉ của trang tổng hợp.
3. Xin phép nếu cần tải định kỳ, lưu trữ lâu dài hoặc công bố lại frame. Ưu tiên ảnh độ phân giải thấp và tự động che biển số/khuôn mặt.
4. Khi tạo dataset, lưu `source_url`, timestamp UTC, SHA-256 ảnh và phiên/camera. Không lưu credential hoặc URL RTSP riêng tư.
5. Chia train/validation/test theo `camera` hoặc `session`, không chia ngẫu nhiên từng frame của cùng một video sang cả ba tập.
6. Ghi rõ dataset là **public-source research sample**, nguồn, thời điểm truy cập, tỷ lệ missing/offline và giấy phép trong báo cáo.

## Liên hệ với module trong repo

Module Flood Detection hiện nhận ảnh hoặc frame đã chuẩn bị; nó chưa có collector camera liên tục. Laravel lưu metadata camera nhưng cố ý **không lưu RTSP URL/credential**. Xem thêm:

- [`docs/flood-detection-baseline-report.md`](flood-detection-baseline-report.md)
- [`docs/backend-db-foundation-report.md`](backend-db-foundation-report.md)
- [`ml/flood_detection/dataset.py`](../ml/flood_detection/dataset.py)
- [`docs/API.md`](API.md) — contract `/api/v1/flood`

Không truy cập camera riêng tư, camera bị lộ mật khẩu, endpoint quản trị hoặc feed cần vượt đăng nhập. Catalog này là danh sách điểm bắt đầu cho nghiên cứu có trách nhiệm, không phải giấy phép khai thác dữ liệu.
