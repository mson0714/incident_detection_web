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
cd D:\incident_detection
& .\scripts\accident\start_live_worker.ps1   # tự đọc ACCIDENT_API_TOKEN từ .env của web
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
- Camera có nhãn "Gắn: Tai nạn" hay "Gắn: Vượt đèn đỏ" đang được model đó theo dõi; nút "Mở trang …" dẫn sang trang chi tiết. Nói rõ: mỗi camera phục vụ một model, chọn theo vị trí (nút giao đông xe cho Tai nạn, nút giao có đèn cho Vượt đèn đỏ); 4 model trên một camera không khả thi với GPU hiện có.

## 4. Tai nạn (3 phút) — có popup

1. Mục "Camera giám sát" ở đầu trang (cần bật worker, xem mục 1): camera CMR-0398 đang phát, bấm "Bắt đầu phát hiện". Sau khoảng 5–10 giây hiện số liệu (giây đã theo dõi, xác suất cao nhất, tốc độ chấm). Câu nói: "model đang chạy trên luồng thật; không có cảnh báo vì giao thông đang bình thường. Khi triển khai thật worker chạy liên tục; trong demo nhóm bật bằng tay để chủ động thời điểm." Nếu có cảnh báo trên cảnh bình thường là báo nhầm (xem `docs/accident_evaluation.md`). Bấm "Dừng phát hiện" trước khi chuyển sang bộ demo. Nếu CMR-0398 mất hình, chọn CMR-0055.
2. Kéo xuống bộ demo. Chọn một clip "Đối chứng âm": model không báo động.
3. Chọn clip có sự kiện (ví dụ `test2`): khung cam "Đang xác minh" xuất hiện trước, rồi khung đỏ "TAI NẠN" và popup đúng giây model xác nhận.
4. Nói rõ bộ demo phát lại kết quả chạy sẵn bằng `x3d_tiles_best.pt` trên clip có tai nạn, vì không thể chờ tai nạn xảy ra trên camera thật.
5. Đẩy sự kiện thật vào hệ thống bằng `push_events.py`: sau tối đa 10 giây popup toàn hệ thống hiện ra trên mọi trang, bấm "Đã xem" để tắt, "Mở hồ sơ xác minh" để xem bằng chứng và bấm Xác nhận hoặc Báo nhầm.

## 5. Vượt đèn đỏ (1–2 phút) — chỉ lưu lịch sử

- Mục "Camera giám sát": CMR-0003 (Seattle, camera cố định) hoặc KCAM184 (DelDOT, PTZ). Bấm "Kẻ vạch và bắt đầu phát hiện", kiểm tra vạch gợi ý khớp hình (KCAM184 có thể đã xoay: "Kẻ lại 5 điểm"), rồi "Xác nhận vạch và bật AI". Cần worker Red Light (`red_light_ai`, cổng 8091) đang chạy.
- Mục "Phân tích thủ công": chạy clip mẫu đúng góc đã hiệu chỉnh; ứng viên vào lịch sử sự kiện.
- Bộ demo: giao thông bình thường (không có ứng viên) và ca có vi phạm. Không popup.

## 6. Mũ bảo hiểm (1–2 phút) — chỉ lưu lịch sử

- Chưa gắn camera: model nhận ảnh tĩnh. Mục "Phân tích thủ công": chạy ảnh mẫu hoặc tải ảnh lên (cần worker Helmet, `helmet_ai`, cổng 8092).
- Bốn clip: một đối chứng âm, ba clip có sự kiện (ban ngày, ban đêm, chạng vạng). Số lượng là tổng khung bao, không phải số người.
- Nói rõ giới hạn: model nhận diện vùng đầu, chưa gắn người với xe máy.

## 7. Ngập lụt (30 giây)

- Chỉ là giao diện minh họa (một sự kiện mẫu + popup mẫu). Nói rõ model Ngập lụt chưa kết nối.

## 8. Lịch sử sự kiện (1 phút)

- Menu "Lịch sử sự kiện" (hoặc link "Lịch sử …" trên trang từng model, đã lọc sẵn): hồ sơ Tai nạn, Vượt đèn đỏ, Mũ bảo hiểm ở chung một kho; lọc theo loại, nguồn, trạng thái; mở hồ sơ để xem bằng chứng và nhật ký xác minh. Trạng thái: Chờ xác minh, Đã xác nhận, Báo nhầm.

## Câu hỏi thường gặp

- **Model chạy realtime trên camera được không?** Cần tầng suy luận chạy nền (server GPU hoặc thiết bị biên) kéo luồng từ camera và gửi sự kiện lên web qua API; web chỉ hiển thị và quản lý. Cần quyền truy cập luồng camera và đo năng lực GPU trước.
- **Kết quả có chính xác không?** Xem `docs/accident_evaluation.md` trong repo AI: số liệu mức cửa sổ trên tập validation và mức sự kiện trên các clip test (có 1 báo nhầm trong 6 clip bình thường). Mọi cảnh báo đều là nghi vấn, cần người xác nhận.
- **Có tự phạt không?** Không. Hệ thống không nhận diện danh tính, không tự lập biên bản.
