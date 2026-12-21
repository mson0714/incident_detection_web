# Chạy local và kịch bản demo Airscope

Chỉ cần repo web: giao diện, API và cả 4 worker AI (`ml/`) đều nằm ở đây. Repo AI (`incident_detection`) chỉ dùng để huấn luyện, đánh giá và tạo lại kết quả video test.

## 1. Cài đặt (một lần)

```powershell
git pull
composer install
npm install
copy .env.example .env              # nếu chưa có .env
php artisan key:generate
php artisan migrate
php artisan db:seed                 # tạo tài khoản quản trị cố định
npm run build
```

Python 3.12 cho các worker (torch chưa có bản cho Python mới nhất):

```powershell
py -3.12 -m pip install torch torchvision --index-url https://download.pytorch.org/whl/cu126   # máy không có GPU: .../whl/cpu
py -3.12 -m pip install -r ml/requirements-workers.txt
py -3.12 -m pip install yt-dlp
```

Điền `.env` (mỗi máy tự tạo token, chuỗi ngẫu nhiên dài; không cần trùng với máy khác):

| Biến | Dùng cho |
|---|---|
| `ACCIDENT_API_TOKEN` | worker Tai nạn ↔ web |
| `FLOOD_API_TOKEN` | worker Ngập lụt ↔ web |
| `HELMET_EVENTS_TOKEN` | worker Helmet gửi người không đội mũ vào lịch sử |
| `REDLIGHT_API_TOKEN`, `HELMET_API_TOKEN` | tùy chọn: để trống khi chạy local (worker Red Light / Helmet không đòi token) |
| `CCTV_YT_DLP_PATH` | đường dẫn `yt-dlp.exe`, để mở camera YouTube (camera Helmet) |

Tạo một token: `py -3.12 -c "import secrets; print(secrets.token_hex(32))"`.

Weights đã có trong repo: `ml/models/accident/x3d_tiles_best.pt`, `ml/models/helmet/best.pt`, `ml/models/redlight/{vehicle,light}/best.pt`. Lần đầu bật, worker Tai nạn tải mã X3D (torch.hub) và worker Ngập lụt tải CLIP (HuggingFace): cần mạng.

### Tài khoản

| Vai trò | Cách có | Quyền |
|---|---|---|
| Quản trị | `php artisan db:seed` tạo sẵn; email và mật khẩu ở `database/seeders/AdminUserSeeder.php` | mọi quyền của người vận hành, thêm nút "Xóa hồ sơ" trên trang chi tiết cảnh báo |
| Người vận hành | tự đăng ký tại `/dang-ky` | xem camera, bật model, xem bằng chứng, xác minh (Xác nhận / Báo nhầm), ghi chú; không xóa được |

Tài khoản quản trị cố định chỉ dùng cho máy local và demo; máy nào mở ra ngoài mạng thì đổi mật khẩu.

Video test, ảnh mẫu và kết quả model của các trang chi tiết đã có sẵn trong repo (`public/media`). Lịch sử sự kiện nằm trong MySQL của từng máy: máy mới bắt đầu với kho cảnh báo trống, có sự kiện khi bật model trên camera.

## 2. Bật web và worker

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Mỗi worker chạy trong một cửa sổ PowerShell riêng, từ thư mục repo web:

| Model | Lệnh | Cổng | RAM khoảng |
|---|---|---|---|
| Tai nạn | `& .\scripts\run-accident-worker.ps1` | 8093 | 3 GB (GPU nếu có) |
| Ngập lụt | `& .\scripts\run-flood-worker.ps1` | 8094 | 1–3 GB |
| Red Light | `& .\scripts\run-redlight-worker.ps1` | 8091 | 0,5–1 GB |
| Mũ bảo hiểm | `& .\scripts\run-helmet-worker.ps1` | 8092 | 1 GB |

Script tự đọc token từ `.env`. Nếu `python` của máy không phải 3.12, thêm `-Python <đường dẫn python.exe 3.12>`.

**Máy 8 GB RAM chỉ nên bật 1–2 worker cùng lúc.** Demo lần lượt từng model, tắt worker (Ctrl+C) trước khi sang model sau. Thiếu RAM thì worker báo lỗi kiểu "Insufficient memory" hoặc "scan worker failed".

Trước buổi demo:
- Đăng nhập tại `/dang-nhap` (tài khoản quản trị hoặc người vận hành tự đăng ký). Chưa đăng nhập thì không bật được model trên camera và không có popup.
- Bấm vào trang một lần để trình duyệt cho phát âm báo của popup.
- Cần mạng để xem camera (Seattle, DelDOT, YouTube). Camera ở Mỹ: buổi tối giờ Việt Nam là ban ngày ở đó.

## 3. Tổng quan (1 phút)

- 4 thẻ mô hình: số sự kiện 24 giờ, số đang chờ xác minh, chính sách thông báo.
- Tai nạn và Ngập lụt hiện popup; Vượt đèn đỏ và Mũ bảo hiểm chỉ lưu lịch sử kèm bằng chứng.
- Khối "Dịch vụ": worker nào đang chạy.

## 4. CCTV giao thông (1 phút)

- Danh mục gồm camera phát được video trong web (Seattle SDOT, DelDOT, YouTube live). Chưa có nguồn công khai ở Việt Nam phát video xem được (xem `docs/cctv-sources.md`).
- Nhãn "Gắn: …" cho biết model nào theo dõi camera đó; một camera có thể phục vụ nhiều model (Ngập lụt dùng chung camera với Tai nạn).

## 5. Tai nạn (3 phút): popup

1. "Camera giám sát": CMR-0398 (dự phòng CMR-0087, CMR-0392 của Seattle và SCAM015 của DelDOT, khác nguồn nên còn dùng được khi luồng Seattle mất tín hiệu), bấm "Bắt đầu phát hiện". Sau 5–10 giây có số liệu: giây đã theo dõi, ô đang chấm, xác suất cao nhất. Worker trên camera đang chạy với `live_threshold: 1.01` (`ml/accident/config.yaml`), nên **không bao giờ báo động**: phiên camera chỉ ~20 giây, quá ngắn để kết luận tai nạn. Hãy nói rõ điều này nếu bị hỏi; muốn bật cảnh báo trên camera thì xóa dòng đó (quay về ngưỡng 0,97). Bấm "Dừng phát hiện".
2. Video test: clip đối chứng không báo động; clip có tai nạn (ví dụ `test1`) hiện khung "Đang xác minh" rồi khung đỏ "TAI NẠN" và popup đúng giây model xác nhận. Gallery gồm 6 clip: tai nạn `test1`, `test3`, `test4`; bình thường `clip 1`, `clip 3`; và `clip 4` là ca báo nhầm đã biết. Khi đã đăng nhập, mỗi lần model báo động trên clip được lưu thành sự kiện nguồn "Clip mẫu" (vào lịch sử, gửi Telegram nếu đã cấu hình, popup thật hiện để xác minh); chưa đăng nhập thì chỉ hiện popup tại chỗ. Mỗi lần chọn lại clip tạo thêm một sự kiện, nên dọn hàng chờ (admin xóa được) trước buổi bảo vệ. Nên mở `clip 4` và nói thẳng: model báo nhầm 1 trong 6 clip bình thường, nên mọi cảnh báo mới chỉ ở mức nghi vấn cho người xác minh.
3. Khi cảnh báo từ camera được bật lại, popup hiện trên mọi trang; "Mở hồ sơ xác minh" để xem bằng chứng và Xác nhận hoặc Báo nhầm.

## 6. Vượt đèn đỏ (2 phút): chỉ lưu lịch sử

- "Camera giám sát": CMR-0003 hoặc KCAM184, bấm "Kẻ vạch và bắt đầu phát hiện". Vạch đã lưu cho camera tự hiện ra; nếu góc camera đổi thì kẻ lại 5 điểm và bấm "Lưu vạch này cho camera". Ứng viên vượt đèn đỏ vào lịch sử kèm ảnh.
- "Phân tích thủ công": chạy clip mẫu; video test: một ca bình thường và một ca vi phạm.

## 7. Mũ bảo hiểm (2 phút): chỉ lưu lịch sử

- "Camera giám sát": camera YouTube Cisarua hoặc Davao, bấm bật. Model chạy ngầm khoảng 1 khung mỗi giây, kể cả khi đóng trang; người không đội mũ chỉ vào lịch sử sau 4 lớp lọc (độ tin cậy, kích thước đầu, kiểm tra lại trên ảnh phóng to, thấy lại ở 2/3 khung liền nhau).
- Video test: clip `test1` (một người đội mũ, một người không) và clip ban đêm. Không còn mục phân tích ảnh.
- Giới hạn: model nhận diện vùng đầu, chưa gắn người với xe máy; người ở xa camera dễ bị bỏ sót.

## 8. Ngập lụt (2 phút): popup

1. "Camera giám sát": CMR-0398, bấm "Bắt đầu phát hiện". Model CLIP chấm 1 khung mỗi 10 giây; P(ngập) khoảng 1–6%, biểu đồ nằm dưới ngưỡng 90%: model xác nhận đường khô.
2. Video test: `storm_sewer_flood_clip1` báo ngập ở giây 10 (3/4 lần chấm vượt 90%), popup hiện và video dừng. `clip2` là ca model bỏ sót.
3. Ảnh mẫu: 3 ảnh ngập được chấm 99–100%; cầu vượt hồ bị chấm 98% (báo nhầm vì CLIP nhìn cả khung hình), lý do camera gắn cho model không nhìn ra sông hồ.

## 9. Lịch sử sự kiện (1 phút)

- Menu "Lịch sử sự kiện" (hoặc link "Lịch sử …" trên trang từng model): hồ sơ của cả 4 model ở chung một kho; lọc theo loại, nguồn, trạng thái; mở hồ sơ để xem bằng chứng và nhật ký xác minh. Đăng nhập bằng tài khoản quản trị để thấy nút "Xóa hồ sơ"; người vận hành không có nút này.

## Câu hỏi thường gặp

- **Model chạy realtime trên camera được không?** Có, mỗi model có worker kéo luồng camera và gửi sự kiện lên web qua API; web chỉ hiển thị và quản lý. Khi triển khai thật, worker chạy liên tục trên máy chủ GPU hoặc thiết bị đặt cạnh camera.
- **Kết quả có chính xác không?** Tai nạn: xem `docs/accident_evaluation.md` trong repo AI (mức sự kiện trên clip test: 7/7 clip tai nạn có báo động, 1 báo nhầm trong 6 clip bình thường). Ngập lụt: CLIP zero-shot, ngưỡng 0,9 vẫn giữ 80% ảnh ngập trong bộ đánh giá. Mọi cảnh báo đều là nghi vấn, cần người xác nhận.
- **Có tự phạt không?** Không. Hệ thống không nhận diện danh tính, không tự lập biên bản.
