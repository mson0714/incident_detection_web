# Kịch bản demo Airscope

Thời lượng gợi ý: 10–12 phút. Demo dùng video có sẵn cho từng mô hình; camera công khai chỉ để minh họa phần giám sát, vì không có sự kiện nào đảm bảo xảy ra trước camera thật.

## 1. Chuẩn bị (làm trước buổi demo)

```powershell
php artisan migrate                 # có migration mới cho sự kiện Accident
npm run build                       # tạo lại bundle Vue
php artisan serve --host=127.0.0.1 --port=8000
```

- `.env` có `ACCIDENT_API_TOKEN` (giá trị bất kỳ, giữ bí mật). Máy chạy AI dùng đúng token này.
- Đăng nhập vận hành trước tại `/dang-nhap` (tài khoản vận hành đã có sẵn trong DB local). Chưa đăng nhập thì trang tổng quan hiện "Nội bộ" và không có popup.
- Cần có mạng để xem camera ở bước 3 (Seattle, DelDOT, YouTube). Không có mạng thì bỏ qua bước đó.
- Bấm vào trang một lần trước khi demo để trình duyệt cho phép phát âm báo của popup.

Bật worker phát hiện trực tiếp (tùy chọn, cho bước 3; cần GPU và Python 3.12 có torch):

```powershell
$env:ACCIDENT_API_TOKEN = "<token trong .env của web>"
py -3.12 scripts/accident/live_worker.py
```

Đẩy sự kiện Accident từ máy AI vào web (xem mục 4):

```powershell
$env:ACCIDENT_API_TOKEN = "<token trong .env của web>"
py -3.12 scripts/accident/push_events.py --events outputs/accident/tiles --url http://127.0.0.1:8000
```

Chạy lại lệnh trên không tạo trùng sự kiện (id lấy từ camera + mã sự kiện của worker).

## 2. Tổng quan (1 phút)

- 4 thẻ mô hình: số sự kiện 24 giờ, số đang chờ xác minh, chính sách thông báo (Popup cảnh báo hay Chỉ lưu lịch sử).
- Nói rõ: chỉ Tai nạn và Ngập lụt có popup; Vượt đèn đỏ và Mũ bảo hiểm chỉ lưu lịch sử kèm bằng chứng.
- Cột "Camera & mô hình": số camera trực tuyến để "—" vì chưa có kiểm tra tín hiệu từng camera.

## 3. CCTV giao thông (1–2 phút)

- Danh mục chỉ gồm camera phát được video trong web (Seattle SDOT, DelDOT, YouTube live). Nói rõ: chưa có nguồn công khai ở Việt Nam phát video xem được; camera Việt Nam cần thỏa thuận luồng RTSP/HLS với đơn vị quản lý (xem `docs/cctv-sources.md`).
- Chọn một camera Seattle: video HLS chạy trực tiếp (nguồn ở nước ngoài, có thể mất 30–60 giây mới có hình).
- Phát hiện trực tiếp (cần bật worker, xem mục 1): chọn camera Seattle, trong khung "Phát hiện bằng AI" để model là Tai nạn, bấm "Bắt đầu phát hiện". Sau khoảng 5–10 giây hiện số liệu (giây đã theo dõi, xác suất cao nhất, tốc độ chấm). Nói rõ: đây là camera nước ngoài, cảnh bình thường nên đúng ra không có cảnh báo; nếu có cảnh báo là báo nhầm (xem giới hạn trong `docs/accident_evaluation.md`).

## 4. Tai nạn (3 phút) — có popup

1. Mở trang Tai nạn. Chọn một clip "Đối chứng âm": model không báo động.
2. Chọn clip có sự kiện (ví dụ `test2`): khung cam "Đang xác minh" xuất hiện trước, rồi khung đỏ "TAI NẠN" và popup đúng giây model xác nhận.
3. Nói rõ trang này phát lại kết quả chạy sẵn bằng `x3d_tiles_best.pt`; model chưa chạy trực tiếp trên web.
4. Đẩy sự kiện thật vào hệ thống bằng `push_events.py`: sau tối đa 10 giây popup toàn hệ thống hiện ra trên mọi trang, bấm "Đã xem" để tắt, "Mở hồ sơ xác minh" để xem bằng chứng và bấm Xác nhận hoặc Báo nhầm.

## 5. Vượt đèn đỏ (1–2 phút) — chỉ lưu lịch sử

- Hai ca có sẵn: giao thông bình thường (không có ứng viên) và ca có vi phạm. Không popup.

## 6. Mũ bảo hiểm (1–2 phút) — chỉ lưu lịch sử

- Bốn clip: một đối chứng âm, ba clip có sự kiện (ban ngày, ban đêm, chạng vạng). Số lượng là tổng khung bao, không phải số người.
- Nói rõ giới hạn: model nhận diện vùng đầu, chưa gắn người với xe máy.

## 7. Ngập lụt (30 giây)

- Chỉ là giao diện minh họa (một sự kiện mẫu + popup mẫu). Nói rõ model Ngập lụt chưa kết nối.

## 8. Lịch sử sự kiện (1 phút)

- Menu "Lịch sử sự kiện": lọc theo loại, nguồn, trạng thái; mở hồ sơ để xem bằng chứng và nhật ký xác minh. Trạng thái: Chờ xác minh, Đã xác nhận, Báo nhầm.

## Câu hỏi thường gặp

- **Model chạy realtime trên camera được không?** Cần tầng suy luận chạy nền (server GPU hoặc thiết bị biên) kéo luồng từ camera và gửi sự kiện lên web qua API; web chỉ hiển thị và quản lý. Cần quyền truy cập luồng camera và đo năng lực GPU trước.
- **Kết quả có chính xác không?** Xem `docs/accident_evaluation.md` trong repo AI: số liệu mức cửa sổ trên tập validation và mức sự kiện trên các clip test (có 1 báo nhầm trong 6 clip bình thường). Mọi cảnh báo đều là nghi vấn, cần người xác nhận.
- **Có tự phạt không?** Không. Hệ thống không nhận diện danh tính, không tự lập biên bản.
