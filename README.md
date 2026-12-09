<h1 align="center">Airscope · Urban Incident Monitoring</h1>

<div align="center">

**Quan sát đô thị qua CCTV. Phát hiện sự cố bằng AI. Xác minh từng cảnh báo.**

Laravel 12 API · Vue 3 dashboard · WebGL home page · MySQL-compatible data layer · bốn mô hình AI (Accident, Helmet, Red Light, Flood)

[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![Vue](https://img.shields.io/badge/Vue-3.x-42B883?logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Node](https://img.shields.io/badge/Node-20%2B-339933?logo=nodedotjs&logoColor=white)](https://nodejs.org/)
[![Status](https://img.shields.io/badge/status-web_MVP-0f766e)](#project-scope)

[Tổng quan](#overview) · [Kiến trúc](#architecture) · [Cài đặt](#local-development) · [Tài liệu](#documentation)

</div>

Đồ án **"Xây dựng và tích hợp hệ thống học sâu phát hiện sự cố, giám sát giao thông và cảnh báo lũ lụt vào nền tảng hỗ trợ quản lý đô thị"**. Repo gồm web Laravel/Vue (dashboard, danh mục CCTV, kho xác minh sự kiện) cùng các module Python cho mô hình AI.

> [!IMPORTANT]
> Các nhóm chưa kết nối mô hình trên dashboard hiển thị dấu gạch ngang hoặc nhãn **Chưa kết nối**, không có số đếm giả. Camera là nguồn công khai; kết quả AI chỉ là **nghi vấn** cần người vận hành xác minh.

<a id="overview"></a>

## Một góc nhìn, nhiều lớp thông tin

| Mô hình | Đầu vào | Kết quả | Thông báo |
| :--- | :--- | :--- | :--- |
| **Accident** | CCTV giao thông | Nghi vấn tai nạn, ảnh và clip bằng chứng | Popup |
| **Flood** | Ảnh mặt đường | Đợt ngập, ảnh bằng chứng | Popup |
| **Red Light** | CCTV nút giao | Xe vượt đèn đỏ, quỹ đạo qua vạch dừng | Lịch sử |
| **Helmet** | CCTV làn xe máy | Người không đội mũ bảo hiểm | Lịch sử |

<a id="architecture"></a>

## Kiến trúc hệ thống

```mermaid
flowchart LR
    CAM["CCTV<br/>ảnh · video · clip"] --> AI["Mô hình AI<br/>Accident · Helmet · Red Light · Flood"]
    AI --> API["Laravel 12<br/>/api/v1/*"]
    API --> DB[("MySQL / MariaDB")]
    DB --> UI["Vue 3 dashboard<br/>Tổng quan · CCTV · Chi tiết sự kiện"]
    UI --> OPS["Người vận hành<br/>Xác minh · ghi chú"]
    OPS --> DB
```

Red Light và Helmet đã có worker, API và kho xác minh. Flood có schema và API `/api/v1/flood` (lưu prediction idempotent). Accident chưa kết nối vào web. Chưa có worker đọc camera liên tục.

## Chạy nhanh trên máy này

Mở PowerShell tại thư mục web (dependencies và `.env` đã được chuẩn bị):

```powershell
powershell -NoProfile -File scripts/local-db.ps1 start
php artisan migrate
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Mở `http://127.0.0.1:8000` (trang chủ) rồi vào dashboard tại `http://127.0.0.1:8000/dashboard`. Nhấn Ctrl+C để dừng web. Dừng DB riêng bằng `powershell -NoProfile -File scripts/local-db.ps1 stop`.

Dashboard có hai màn: **Tổng quan** (số sự kiện theo mô hình, tình trạng nguồn camera) và **CCTV giao thông** (danh mục camera và trình xem). Mỗi mô hình có trang chi tiết riêng. Mất kết nối có thông báo rõ ràng, không tự thay bằng số liệu giả trong frontend.

### Trang chủ

`/` là trang chủ WebGL của Airscope: một cảnh đô thị về đêm dựng ngay trong trình duyệt (không ảnh, không video) giới thiệu CCTV và bốn mô hình AI, rồi dẫn vào dashboard ở `/dashboard`. Trang là file tĩnh `public/landing/index.html`, được **sinh ra** từ `resources/landing/` — đừng sửa tay file đầu ra:

```powershell
npm run landing:build     # dựng lại public/landing/index.html
npm run landing:assets    # vẽ lại 10 SVG tiền cảnh trong public/landing/assets
```

Trang cần Internet để tải font Be Vietnam Pro từ Google Fonts; three.js đi kèm trong `public/landing/vendor`. Nếu chưa dựng trang chủ, `/` tự chuyển sang `/dashboard`. Chi tiết: [`resources/landing/README.md`](resources/landing/README.md).

### Tổng quan và kho xác minh

Trên `/dashboard#overview`, người vận hành thấy tổng số hồ sơ Red Light và Helmet cần xác minh, cập nhật mỗi 15 giây. Khách không thấy dữ liệu nội bộ. Các nhóm chưa kết nối hiển thị dấu gạch ngang thay vì số đếm minh họa.

**Red Light AI** có hai chế độ nội bộ: nhận diện trên CCTV trực tiếp sau khi xác nhận vạch, và phân tích clip. [Kho cảnh báo](http://127.0.0.1:8000/van-hanh/canh-bao) lưu ảnh ứng viên, trạng thái xác minh và nhật ký theo tài khoản; không nhập các khung từ phiên live hay dữ liệu minh họa. Xem [cách tạo tài khoản, chạy worker và demo](docs/red-light.md#kho-cảnh-báo-nội-bộ-từ-clip).

### CCTV trên web local

Mở [http://127.0.0.1:8000/dashboard/cctv](http://127.0.0.1:8000/dashboard/cctv) (địa chỉ cũ `/cctv` tự chuyển hướng) hoặc chọn **CCTV giao thông** trong menu. Trang này đọc danh mục camera công khai, hỗ trợ tìm tên đường có/không dấu, mã camera, lọc khu vực và phân trang. Con số tổng không phải số camera đang online.

**Xem ảnh CCTV trong Airscope:** chọn camera để tìm liên kết ảnh gốc công khai của Cổng giao thông TP.HCM. Trình duyệt tải trực tiếp ảnh và cập nhật mỗi 20 giây; có tạm dừng, làm mới và báo mất kết nối. Chỉ camera đang chọn được tải; rời tab hoặc chuyển sang video cục bộ sẽ dừng cập nhật. Đây là ảnh chụp định kỳ, không phải video liên tục; thời gian nhận ảnh không bảo đảm thời gian chụp. Camera chưa có nguồn phù hợp vẫn có liên kết mở trang nguồn. Không proxy feed OpenCCTV, dùng token hoặc vượt xác thực.

Tab **Video của bạn** phát MP4/WebM/OGV trên máy bằng trình duyệt, không upload hay chạy nhận diện AI. Danh mục CCTV không cần database hoặc gọi camera bên ngoài để tải trang.

<a id="project-scope"></a>

### Phạm vi hiện tại

Phạm vi bàn giao là **web MVP**. Có đăng nhập dành cho vận hành; chưa có màn hình quản trị tài khoản, email/SMS hoặc triển khai Internet.

Flood Detection nằm độc lập trong `ml/flood_detection`: baseline CPU-friendly, preprocessing/split và FastAPI inference worker. Laravel có schema/API `/api/v1/flood`; prediction được lưu idempotent nhưng chưa tự mở alert theo từng frame. Cần cung cấp dataset có license rõ ràng và đặt `FLOOD_API_TOKEN` trước khi dùng ngoài máy local.

## Local development

Requirements: PHP 8.2+, Composer, Node.js 20+, and MySQL/MariaDB.

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
# Set DB_DATABASE, DB_USERNAME, DB_PASSWORD and DB_HOST in .env
php artisan migrate
npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. For hot reload, run `npm run dev` in a second terminal while `php artisan serve` stays running. The build creates the Vue bundle in `public/build`.

On this Windows workstation, a separate local MariaDB instance is available on port `3307` through `scripts/local-db.ps1`. It uses the MySQL protocol and the Laravel MySQL driver, and stores data only in `web/storage/local-mysql` (not XAMPP's existing data directory).

```powershell
powershell -NoProfile -File scripts/local-db.ps1 start
php artisan serve --host=127.0.0.1 --port=8000
```

The existing local `.env` (not committed) uses `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=urban_observatory`, `DB_USERNAME=urban`, `DB_PASSWORD=urban`. These are disposable local defaults, not production credentials. The helper requires XAMPP's MariaDB binaries at `C:\xampp\mysql\bin`; other machines can use their own MySQL server. Use `scripts/local-db.ps1 stop` to stop only that isolated database instance. Never reset or truncate an existing database just to refresh the dashboard.

## Docker / MySQL

1. Create `.env` from `.env.example` only if absent, and set `APP_KEY`, `DB_PASSWORD`, and `DB_ROOT_PASSWORD`. Keep the existing key when data is already in use. If PHP is available locally, `php artisan key:generate` creates the key; otherwise build the image and run `docker compose run --rm --no-deps app php artisan key:generate --show`, then put the result in `.env`.
2. Build and start the private MySQL network:

```powershell
docker compose up --build -d
docker compose exec app php artisan migrate --force
```

The app is exposed on `http://127.0.0.1:8080`; MySQL is intentionally not published to the host.

Docker uses MySQL 8.4; local checks on this workstation use MariaDB 10.4 through Laravel's MySQL driver. Docker image execution has not been verified here because Docker CLI is unavailable. This unauthenticated prototype is bound to loopback; add access control, TLS, backups and secret management before any shared deployment.

## API

Endpoints under `/api`: `/health`, `/cctv` (local camera catalog, not a stream proxy), `/cctv/{id}/playback`, and the `/v1/flood`, `/v1/red-light` and `/v1/helmet` APIs. The complete response contract is in [`docs/API.md`](docs/API.md).

## Checks

Kiểm tra local gần nhất **08/12/2026**: **38 PHP tests / 337 assertions**, **44 frontend tests**, production build thành công. Đây là kết quả chạy local, không phải badge CI tự cập nhật.

```powershell
php artisan test --compact
npm run test:frontend
npm run build
powershell -NoProfile -File scripts/local-db.ps1 start
powershell -NoProfile -File scripts/http-smoke.ps1
```

PHP tests use an isolated in-memory SQLite database, never the developer's MySQL data. HTTP smoke checks exercise the configured MySQL driver. No browser interaction/visual test suite is bundled.

<a id="documentation"></a>

## Tài liệu & mã nguồn

| Tài liệu | Nội dung |
| :--- | :--- |
| [API contract](docs/API.md) | Endpoints, response và trạng thái dữ liệu |
| [Backend foundation](docs/backend-db-foundation-report.md) | Database, API và kiểm thử backend (Flood) |
| [Flood baseline](docs/flood-detection-baseline-report.md) | Dataset, feature extraction, training và giới hạn |
| [Red Light](docs/red-light.md) | Worker, API, kho xác minh và demo |
| [CCTV sources](docs/cctv-sources.md) | Danh mục camera, trang local và giới hạn live |
| [ML setup](ml/README.md) | Chuẩn bị môi trường Python và chạy module |
| [Landing page](resources/landing/README.md) | Cách dựng trang chủ WebGL, nơi sửa nội dung và liên kết vào dashboard |

```text
app/                 Laravel controllers, models and services
database/            Migrations
resources/js/        Vue dashboard (overview, CCTV, incident detail)
resources/css/       Dashboard design system
resources/landing/   Trang chủ WebGL: mẫu gốc, mảnh nội dung và công cụ dựng
public/landing/      Trang chủ đã dựng (index.html, SVG tiền cảnh, three.js)
ml/                  Mô hình Python (flood, helmet)
tests/               PHP and frontend tests
docs/                API contract and reports
```

<div align="center">

**Airscope** · Graduation project · Ho Chi Minh City

</div>
