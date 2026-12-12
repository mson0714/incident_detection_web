# Chạy Red Light AI trên Airscope

Mở [CCTV trực tiếp – Seattle](http://127.0.0.1:8000/dashboard?liveCamera=CMR-0003#incident-redlight). Chọn **Mở CCTV trực tiếp**, đối chiếu hình với vạch và vùng đèn, sau đó **Xác nhận vạch và bật AI**. Nếu lệch, chọn **Kẻ lại 5 điểm**: hai đầu vạch, một điểm phía xe đi tới, rồi hai góc đối diện của cụm đèn điều khiển làn đó. Vạch chỉnh tay chỉ dùng cho phiên hiện tại. Không bật nếu không nhìn rõ vạch hoặc đèn.

Worker đọc liên tục HLS công khai từ 7 camera Seattle và 3 DelDOT trong `configs/live/web.yaml`. Đây là danh sách riêng với 10 clip offline. Nguồn không do trình duyệt cung cấp. Hình/box, pha đèn và ứng viên đến từ cùng khung worker, không ghép vào một trình phát HLS chạy khác thời điểm. HLS có độ trễ gốc; web xem khung AI cập nhật định kỳ, không cam kết không bỏ sót xe. API giữ tối đa 12 ảnh ứng viên gần nhất trong RAM cho phiên này; không tạo biên bản hoặc hàng trong lịch sử clip.

Chỉ chạy một phiên CCTV và một tác vụ suy luận trên GPU cùng lúc. Nếu camera quay, bị che hoặc mất kết nối, dừng và kiểm tra lại vạch; kiểm tra dịch chuyển ảnh tự động chỉ là hỗ trợ. **Dừng CCTV** để nhả nguồn. Worker tự ngắt nếu tab không đọc trạng thái trong 40 giây hoặc sau một giờ. Cần Internet, một tiến trình uvicorn duy nhất và web Laravel. Queue Laravel chỉ dành cho clip, không dùng cho live.

Trong màn hình Red Light, khi worker gửi ứng viên live mới hoặc hoàn tất phân tích clip có ứng viên pha đỏ, một thông báo hiện kèm ảnh và thời điểm tính từ đầu nguồn. **Đã xem** chỉ đóng thông báo, không xác nhận vi phạm. Khôi phục một báo cáo đã hoàn tất không bật lại thông báo. Với clip, **Mở hồ sơ** dẫn tới bước xác minh.

Để phân tích offline, đăng nhập rồi mở **Phân tích clip tải lên hoặc clip đã ghi**; Silva là clip ban ngày. Video Hà Nội có phụ đề theo thời điểm trong báo cáo `vntraffic_reallight_final_hybrid_960_demo/events.json`; phát video tham khảo không tạo hồ sơ.

## Kho cảnh báo nội bộ từ clip

Dashboard tổng quan, danh mục CCTV và clip tham khảo vẫn mở công khai. Mở **Đăng nhập vận hành** ở thanh bên hoặc truy cập `/van-hanh/canh-bao` để vào khu vực nội bộ. Chỉ tài khoản đang hoạt động có vai trò `operator` hoặc `admin` được mở AI trực tiếp, gửi clip, xem ảnh hoặc xử lý hồ sơ. Không có đăng ký công khai hay tài khoản/mật khẩu mặc định.

Chuẩn bị một lần trong thư mục web, sau khi bật database:

```powershell
php artisan migrate
php artisan airscope:operator son@example.test --name="Minh Son"
```

Thay email ví dụ bằng email nội bộ; nhập mật khẩu hai lần khi được hỏi, không truyền mật khẩu trên dòng lệnh. Lệnh không đổi quyền hay đặt lại mật khẩu của tài khoản trùng email. Sau khi cập nhật mã, **khởi động lại tiến trình queue và web** để chúng dùng cùng phiên bản.

1. Từ kho cảnh báo, chọn **Phân tích clip**, chọn góc Silva rồi **Chạy clip mẫu của camera** (hoặc gửi clip khớp góc). Chỉ gửi video được phép chia sẻ cho tổ vận hành.
2. Khi tác vụ hoàn tất, chọn **Mở hồ sơ xác minh** ngay trên ứng viên đèn đỏ. Kho lưu camera và hướng do worker trả về, giây tính từ đầu clip, nguồn clip mẫu/tải lên, ảnh và trạng thái ban đầu `suspected`. Clip thử đã đăng ký vẫn mang nhãn mẫu khi tải lên lại cùng nội dung ở cùng góc. Không diễn giải giây trong clip thành giờ ghi hình thực; độ tin cậy hiển thị là của nhận diện xe.
3. Chọn **Xác nhận cảnh báo** (`confirmed`) hoặc **Báo nhầm** (`false_positive`, bắt buộc nhập lý do). Nhấn **Lưu ghi chú** để bổ sung ghi chú độc lập. Nhật ký lưu người thực hiện, thời gian máy chủ, trạng thái trước/sau và nội dung. Nếu hai người cùng xác minh, người lưu sau phải tải lại; hệ thống không ghi đè người lưu trước.
4. Đăng xuất, đăng nhập lại, lọc theo trạng thái/loại nguồn/mã camera rồi mở lại hồ sơ. Gửi lại cùng kết quả không tạo thêm cảnh báo, kể cả từ tài khoản vận hành khác, không đổi ảnh đầu tiên và không xóa quyết định đã lưu.

Mã hồ sơ là SHA-256 của loại sự kiện, SHA-256 nội dung clip, mã camera trong báo cáo và `event_id` worker (phân cách byte NUL); không dùng riêng `track_id`. Hai clip khác nội dung có thể dùng cùng mã worker mà vẫn là hai hồ sơ. Không gộp hai clip chồng thời gian hay khẳng định cùng một xe ngoài phạm vi này. Chỉ đưa ứng viên pha đỏ có ảnh đã kiểm tra vào kho; live, bản ghi UI mẫu và các báo cáo riêng từ trước khi có tài khoản **không được tự động nhập lại**. Đây là luồng Red Light, không phải đầu nhận đã hoàn thành cho cả bốn model.

## Khởi động lại trên máy Windows của đồ án

Mở ba cửa sổ PowerShell, giữ chúng chạy khi dùng trang. Các lệnh dùng môi trường Python và dependencies của web đã có trên máy.

**1. Worker model** (chạy độc lập từ `ml/redlight/` trong repo `web`; tự tìm trọng số tại `ml/models/redlight/vehicle/best.pt` và `ml/models/redlight/light/best.pt`, hoặc thư mục anh em `../red_light_ai/models/`, hoặc qua `REDLIGHT_VEHICLE_MODEL` / `REDLIGHT_LIGHT_MODEL`):

```powershell
cd D:\DoAnTotNghiep\web
powershell -NoProfile -File scripts/run-redlight-worker.ps1
```

**2. Database và hàng đợi riêng của Red Light:**

```powershell
cd D:\DoAnTotNghiep\web
powershell -NoProfile -File scripts/local-db.ps1 start
php artisan migrate
php artisan queue:work redlight --queue=redlight --tries=1 --timeout=1200 --sleep=1
```

**3. Web:**

```powershell
cd D:\DoAnTotNghiep\web
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Nếu trang báo **không kết nối được worker**, kiểm tra `http://127.0.0.1:8091/health` và `REDLIGHT_WORKER_URL` trong `web/.env`. Nếu model sẵn sàng mà tác vụ đứng ở **Đang xếp hàng**, kiểm tra cửa sổ số 2; `queue:work` mặc định không lắng nghe hàng đợi này. Sau khi đổi cấu hình, khởi động lại queue worker và xóa config cache Laravel nếu đang dùng. Nếu đặt `REDLIGHT_API_TOKEN`, đặt cùng giá trị trong môi trường của Python và `web/.env`; không đặt biến `VITE_` cho token.

## Camera, giới hạn và kết quả

- Có 10 cấu hình active trong `red_light_ai/configs/cameras`: Silva, Seattle SDOT (CMR-0003, CMR-0310) và DelDOT (KCAM005, KCAM031, KCAM181, KCAM184, NCAM035, NCAM040, NCAM077). Cấu hình Hà Nội lưu trữ vẫn tắt. Tọa độ trên giao diện do worker đọc từ chính YAML dùng cho suy luận.
- Clip Silva ở `red_light_ai/data/raw/silva_traffic_eval/video3.mp4`. Chín clip ngắn còn lại nằm trong `red_light_ai/data/demo_clips` (tên tệp theo mã camera), lấy từ luồng công khai Seattle SDOT và DelDOT trong danh mục của đồ án ngày 28/11/2026 (giờ Việt Nam). Không cần Internet để phát các clip trên máy. Nếu chuyển máy, **sao chép cả các clip**: thư mục data không được lưu trong Git. Có thể dùng `REDLIGHT_DEMO_DIR` để trỏ sang thư mục tương đương. SHA-256 trong `config/redlight.php` ràng buộc từng clip với bản đã kẻ vạch.
- Trên bản xem trước, vàng là vạch, chấm lam là phía xe tiến tới, khung xanh lá là vùng đọc đèn. Mỗi góc chỉ xét một hướng. Các vạch tham chiếu của clip chưa được xác minh độc lập; không dùng lại cho góc PTZ khác. Live chỉ đọc nguồn HLS hỗ trợ, không nhận URL RTSP tùy ý.
- Mặc định xử lý tối đa 32 MiB và **1.800 khung đầu** của mỗi clip. Web lấy giới hạn nhỏ hơn giữa cấu hình web, worker và (đối với dung lượng) PHP. Khi tăng dung lượng, đặt `post_max_size` lớn hơn `upload_max_filesize` để còn chỗ cho multipart. Có thể đặt `REDLIGHT_SILVA_CLIP` sang vị trí khác của cùng clip gốc; thiếu file thì web ẩn nút mẫu, vẫn cho tải video.
- Laravel dùng hàng đợi database ngay cả khi phần còn lại của web dùng `QUEUE_CONNECTION=sync`. Cùng tài khoản, camera, giới hạn khung và SHA-256 video sẽ dùng lại tác vụ; tác vụ lỗi có thể gửi lại. Đăng xuất/đăng nhập lại không buộc chạy model lần nữa. Khóa này hiện không chứa phiên bản trọng số/cấu hình.
- Laravel so SHA-256 video và từng ảnh trước khi công bố. Báo cáo thô riêng cho tài khoản gửi; hồ sơ ứng viên đèn đỏ và ảnh minh chứng trên disk private được chia sẻ với tổ vận hành qua đường dẫn cần đăng nhập. Video đầu vào được xóa bên Laravel khi tác vụ kết thúc; ảnh và báo cáo vẫn lưu. Worker có bản kết quả riêng dưới `runs/service`.
- Đây là công cụ nghiên cứu cục bộ, không phải hệ thống xử phạt. Trước khi triển khai qua mạng cần chính sách lưu/xóa ảnh ở **cả hai** dịch vụ, TLS, quản lý vòng đời tài khoản và giới hạn công việc; không công khai worker.

## API dashboard

Các đường dẫn dưới đây có tiền tố `/api/v1/red-light` và dùng session web (thao tác ghi cần CSRF). Chỉ `GET /health`, `GET /live/cameras`, `GET /samples/{camera}` là công khai; còn lại cần tài khoản nội bộ. Trình duyệt không nhận bearer token và không gọi trực tiếp Python.

| Endpoint | Kết quả |
| --- | --- |
| `GET /live/cameras`, `POST /live` | Danh sách nguồn; mở nguồn theo `camera` để xem trước. Không bật model cho đến khi xác nhận |
| `POST /live/{id}/arm` | 5 điểm `[x,y]` chuẩn hóa 0..1 theo thứ tự trên |
| `GET /live/{id}`, `DELETE /live/{id}` | Khung mới và sự kiện trong phiên hoặc dừng. Biến `after` / `seen` tránh truyền lại ảnh đã nhận |
| `GET /health` | Camera, giới hạn, clip có sẵn; HTTP 503 khi worker chưa sẵn sàng |
| `GET /events` | Tổng số hồ sơ từ clip và tối đa 20 hồ sơ gần nhất, chỉ người vận hành; không gồm phiên live |
| `GET /samples/{camera}` | Phát MP4 đã đăng ký cho góc mẫu, hỗ trợ byte range; 404 nếu không có tệp và 409 nếu SHA-256 không khớp |
| `POST /runs` | Multipart: `source=upload`, `camera`, `file`; hoặc `source=sample`, `camera` lấy từ khóa của `health.samples`. HTTP 202 vào hàng đợi, 200 nếu đã có kết quả |
| `GET /runs/{uuid}` | `queued`, `processing`, `completed` (kèm `report.events`) hoặc `failed` |
| `GET /runs/latest` | `{"run": ...}` hoặc `{"run": null}` cho tài khoản hiện tại |
| `GET /runs/{uuid}/evidence/{index}` | JPEG theo vị trí zero-based trong báo cáo thô; 404 nếu khác tài khoản |

Trang HTML nội bộ: `GET /van-hanh/canh-bao` (lọc `status`, `source`, `camera` và phân trang); `GET /van-hanh/canh-bao/{id}` và `.../{id}/anh` (chi tiết/ảnh); `POST .../{id}/xac-minh` (`status`, `note`); `POST .../{id}/ghi-chu` (`note`). Xung đột xác minh trả HTTP 409. Tất cả người vận hành có thể xem lại nhật ký sau khi đổi phiên.

Docker: container web cần URL worker **truy cập được từ container**, không phải loopback của container. Đặt `REDLIGHT_WORKER_URL` phù hợp trong cấu hình Compose, dùng token và mạng riêng; chạy hàng đợi bằng `docker compose exec -u www-data app php artisan queue:work redlight --queue=redlight --tries=1 --timeout=1200`. Image web không chứa model hay clip Silva; dùng upload, hoặc mount clip read-only và cấu hình đường dẫn tương ứng. Luồng đã kiểm tra trên Windows local, không phải triển khai Docker.
