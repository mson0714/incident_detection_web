# Chạy No Helmet AI trên AirScope

No Helmet đã dùng luồng vận hành tương tự Red Light cho ảnh tĩnh: worker Python -> Laravel kiểm tra hợp đồng -> lưu ảnh annotated private -> tạo ứng viên `no_helmet` -> người vận hành xác minh và ghi nhật ký. Mở `/dashboard#incident-helmet` sau khi đăng nhập. Có thể tải JPEG/PNG/WebP hoặc bấm **Chạy ảnh demo**; lần chạy gần nhất được khôi phục khi tải lại trang.

Đây là detector vùng đầu hai lớp `helmet` / `no_helmet`. Nó chưa chứng minh người trong bbox đang đi xe máy, chưa đọc biển số, loại mũ hay cài quai. Mỗi bbox `no_helmet` là ứng viên cần xem lại, không phải quyết định xử phạt. Phần trăm hiển thị là confidence của bbox, không phải accuracy toàn model và không có cam kết 90% ngoài tập đánh giá.

## Chạy demo trên Windows

Mở ba cửa sổ PowerShell.

**1. Database và migration**

```powershell
cd D:\DoAnTotNghiep\web
powershell -NoProfile -File scripts/local-db.ps1 start
php artisan migrate
```

Nếu chưa có tài khoản vận hành:

```powershell
php artisan airscope:operator son@example.test --name="Minh Son"
```

**2. Worker No Helmet**

```powershell
cd D:\DoAnTotNghiep\web
powershell -NoProfile -File scripts/run-helmet-worker.ps1
```

Script chạy độc lập trực tiếp từ `ml/helmet_detection/` trong repo này (không cần thư mục `../helmet_ai`). Script ưu tiên `.venv` trong `web`, sau đó tới `../helmet_ai/.venv` hoặc `../red_light_ai/.venv`. Có thể chỉ định rõ Python hoặc file trọng số:

```powershell
powershell -NoProfile -File scripts/run-helmet-worker.ps1 `
  -Python .\.venv\Scripts\python.exe -Device cpu -Weights ml\models\helmet\best.pt
```

Thứ tự tự tìm checkpoint mặc định: biến môi trường `HELMET_WEIGHTS_PATH` -> `ml/models/helmet/best.pt` -> `../helmet_ai/runs/helmet/small_heads_crop_v1/fit/weights/best.pt` (SHA-256 `242d9041cc8b220638b0183f50e999c2534e814c072b1962f46cab162bd3fbcd`). Profile mặc định `small_heads_tiles_v2_640` chạy toàn ảnh và bốn crop chồng lấn cho cả `helmet` lẫn `no_helmet`, rồi gộp box trùng bằng NMS. Ngưỡng crop riêng là `helmet=0.42`, `no_helmet=0.34`; `no_helmet` vẫn giữ ngưỡng bảo thủ vì lớp này tạo hồ sơ cảnh báo. Worker từ chối checkpoint không có đúng hai lớp.

Trên validation, bổ sung crop cho `helmet` tăng recall tại operating point từ `811/1226 = 66,2%` lên `844/1226 = 68,8%`. Kiểm tra một lần trên test độc lập tăng từ `749/1080 = 69,4%` lên `815/1080 = 75,5%`, trong khi precision gần như giữ nguyên (`59,4%` so với `59,3%`). Đây là số đo bbox vùng đầu trên dataset, không phải tỷ lệ nhận diện người đi xe máy ngoài thực tế.

**3. Build và web**

```powershell
cd D:\DoAnTotNghiep\web
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Mở `http://127.0.0.1:8000/van-hanh/no-helmet`, đăng nhập, bấm **Chạy ảnh demo**. Kết quả mẫu hiện tại thường tạo hai ứng viên `no_helmet` trên checkpoint/profile mặc định. Mở từng liên kết **Xác minh** để kiểm tra ảnh, xác nhận/báo nhầm và thêm ghi chú. Dashboard tổng quan hiển thị số hồ sơ và trạng thái worker Helmet cùng Red Light.

## Token, model và ảnh mẫu

Localhost có thể chạy với token rỗng. Khi mở worker ra mạng, đặt cùng một chuỗi bí mật trong terminal worker và `web/.env`, rồi khởi động lại cả hai:

```powershell
$env:HELMET_API_TOKEN = 'replace-with-a-long-random-secret'
powershell -NoProfile -File scripts/run-helmet-worker.ps1
```

```dotenv
HELMET_WORKER_URL=http://127.0.0.1:8092
HELMET_API_TOKEN=replace-with-a-long-random-secret
HELMET_WEB_MAX_MB=12
HELMET_WORKER_TIMEOUT=60
```

Không dùng biến `VITE_` cho token. Docker cần URL worker truy cập được từ container, thường là `http://host.docker.internal:8092`. Checkpoint/dataset không nằm trong image Laravel.

Ảnh demo mặc định nằm trong repo: `ml/helmet_detection/samples/nohelmet-closeup.jpg` (khung 2,3 giây của `public/media/helmet-nohelmet-closeup.mp4`, nguồn Pexels 37247221; model trả 1 ứng viên không mũ) và bị khóa bằng SHA-256 trong `config/helmet.php`. Đổi ảnh bằng `HELMET_DEMO_IMAGE` thì phải đặt cả `HELMET_DEMO_SHA256` của ảnh mới.

Biến worker hỗ trợ:

- `HELMET_WEIGHTS_PATH`: checkpoint `.pt` khác đã kiểm tra.
- `HELMET_PROFILE`: `small_heads_tiles_v2_640` (mặc định), `small_heads_tiles_640_0.34` (profile cũ chỉ crop `no_helmet`) hoặc `small_heads_full_640_0.22`.
- `HELMET_DEVICE`: `auto`, `cpu` hoặc GPU phù hợp.
- `HELMET_MAX_UPLOAD_MB`: giới hạn phía worker; web lấy giới hạn nhỏ hơn giữa PHP, Laravel và worker.

## Dữ liệu được lưu

- Laravel lưu ảnh annotated dưới disk private `helmet/<run-id>/evidence.jpg`; trình duyệt chỉ đọc qua route cần đăng nhập.
- Cùng tài khoản + cùng byte ảnh + cùng checkpoint + cùng profile + cùng mã camera sẽ dùng lại lần chạy. Hai tài khoản có run riêng nhưng cùng ứng viên/camera không tạo thêm hồ sơ toàn cục.
- Chỉ bbox `no_helmet` tạo hồ sơ; bbox `helmet` vẫn hiện trong kết quả nhưng không mở cảnh báo.
- Mã hồ sơ băm từ loại sự kiện, SHA-256 ảnh, SHA-256 checkpoint, mã camera và mã bbox ổn định. Gửi lại không xóa quyết định đã xác minh.
- Kho `/van-hanh/canh-bao` lọc được Red Light/No Helmet, trạng thái, nguồn và camera; nhật ký dùng cùng cơ chế chống ghi đè xác minh của Red Light.

## API dashboard

Các endpoint có tiền tố `/api/v1/helmet`, dùng session vận hành và CSRF cho thao tác ghi:

| Endpoint | Kết quả |
| --- | --- |
| `GET /health` | Trạng thái worker, profile, hash model, giới hạn và ảnh demo có sẵn |
| `GET /sample` | Ảnh demo đã đăng ký, private/no-store |
| `POST /runs` | Multipart `source=upload`, `camera`, `file`; hoặc `source=sample` |
| `GET /runs/latest` | Lần phân tích gần nhất của tài khoản |
| `GET /runs/{uuid}` | Trạng thái và báo cáo bbox đã bỏ dữ liệu base64 |
| `GET /runs/{uuid}/evidence` | JPEG annotated private của lần chạy |
| `GET /events` | Số hồ sơ No Helmet và tối đa 20 hồ sơ gần nhất |

Worker riêng có `GET /health` và `POST /analyze`. Laravel không tin trực tiếp kết quả: nó kiểm tra SHA-256 đầu vào/ảnh annotated, JPEG metadata, class mapping, số bbox, confidence và tọa độ trước khi lưu hồ sơ.

## Kiểm tra

```powershell
cd D:\DoAnTotNghiep\web
php artisan test
npm run test:frontend
npm run build

cd D:\DoAnTotNghiep\helmet_ai
python -m pytest tests/test_pipeline.py -q
```

Để thử worker độc lập, mở `http://127.0.0.1:8092/health`. Nếu web báo chưa sẵn sàng, kiểm tra checkpoint, `HELMET_API_TOKEN`, URL worker và khởi động lại tiến trình sau khi đổi `.env`/config cache.

## Phát hiện chạy ngầm trên camera trực tiếp

Trang Mũ bảo hiểm gắn 2 camera YouTube trực tiếp đông xe máy (`config/camera_models.php`): Cisarua (Indonesia) và Davao (Philippines). Đăng nhập vận hành, chọn camera, bấm **Bắt đầu phát hiện**:

- Laravel lấy địa chỉ HLS của camera từ danh mục (YouTube cần `yt-dlp`, đặt `CCTV_YT_DLP_PATH`) và gọi `POST /live/start` của worker. Worker chạy ngầm (`ml/helmet_detection/live.py`) tới khi bấm **Dừng**, kể cả khi đóng trang. Mỗi lúc chỉ một camera.
- Worker lấy 1 khung cho mỗi giây video (theo thời gian của luồng, vì HLS về theo từng đoạn vài giây), chậm hơn trực tiếp vài giây. Trang hiện trạng thái, khung hình mới nhất và phễu đếm: lượt đầu có mũ → box "không mũ" thô → qua kiểm tra → gửi xác minh.
- Một người không đội mũ chỉ được gửi về web (`POST /api/v1/helmet/live/events`, bearer `HELMET_EVENTS_TOKEN`; worker đọc token và `APP_URL` từ `.env` của web) khi qua 4 lớp lọc trong `ml/helmet_detection/configs/live.yaml`:
  1. no_helmet ≥ 0,34 và đầu cao ≥ 24 px;
  2. đầu nhỏ (≤ 96 px): chạy lại model trên ảnh cắt quanh đầu phóng to, phải ra no_helmet ≥ 0,50 và không bị box có mũ chắc hơn phủ quyết; đầu lớn hơn: độ tin cậy lượt đầu ≥ 0,40;
  3. cùng một người qua lớp 2 ở ít nhất 2 trong 3 khung liền nhau;
  4. cùng chỗ đó 30 giây không báo lại.
- Sự kiện vào lịch sử với `source_kind = live`, độ tin cậy là độ tin cậy ở bước kiểm tra; ảnh bằng chứng có khoanh đỏ quanh đầu.
- Chạy thử 13/12/2026 trên Cisarua, 3 phút (195 khung): 230 lượt đầu có mũ, 7 box không mũ thô, 0 sự kiện. Các ngưỡng chưa được hiệu chỉnh trên dữ liệu có nhãn; model yếu ở lớp `no_helmet` nên bộ lọc ưu tiên ít báo nhầm hơn là bắt hết.
- Test bộ lọc: `py -3.12 -m pytest ml/tests`.
