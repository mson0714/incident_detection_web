# Trang chủ Airscope — cách dựng

`public/landing/index.html` là **file sinh ra**, đừng sửa tay. Nó được ghép từ mẫu
`source/kage.html` (ThreeUI Kage — giữ nguyên, không sửa) cộng với các mảnh trong `frag/`:

```powershell
npm run landing:build      # = node resources/landing/build.mjs
npm run landing:assets     # = node resources/landing/gen-assets.mjs  (vẽ lại 10 SVG tiền cảnh)
```

Build dừng với mã lỗi khác 0 nếu một chỗ thay thế không còn khớp với mẫu, nên mẫu bị đổi sẽ không
bao giờ được áp dụng nửa vời. Laravel phục vụ trang ở `/` qua `LandingController`; nếu file chưa được
dựng, `/` chuyển sang `/dashboard`.

## Các file

| Đường dẫn | Việc |
| --- | --- |
| `source/kage.html` | Mẫu gốc. Không sửa. |
| `build.mjs` | Tách mẫu thành CSS / body / script, sửa CSS, viết `<head>` (tiêu đề, mô tả, favicon, chuyển hướng địa chỉ cũ), ghép lại. Hằng `URLS` ở đầu file là nơi trang tìm thấy SVG, three.js và dashboard. |
| `frag/body.html` | Toàn bộ nội dung tiếng Việt: hero, 4 chương, chân trang, thẻ, số liệu, liên kết. |
| `frag/urban.css` | Chỗ được và không được đặt tiền cảnh, chú thích thẻ, vị trí thẻ xem trước ở hero và cụm chữ + nút "Mở dashboard" ở chương cuối, bố cục di động, cỡ chữ dự phòng khi không có WebGL. |
| `frag/js.mjs` | Thay từng vùng của script gốc bằng các mảnh `*.js`, vá phần còn lại (sương mù, màu, chữ 3D, tên chương…). |
| `frag/tex.js` | Texture dựng bằng canvas: đường nhựa, mặt tiền, **bảng LED (chữ trên cổng)**, lá bạch quả, trời… |
| `frag/world1–4.js` | Cảnh 3D: bậc thang LED, phố, toà nhà, toà tháp + trăng, cổng tín hiệu, đèn đường, xe, cây, tiền cảnh. |
| `frag/atmo.js`, `lights.js`, `update.js`, `jobs.js` | Khí quyển, ánh sáng, vòng cập nhật, thứ tự dựng. |
| `frag/cards.js` | Ảnh tĩnh của từng thẻ chụp từ chính cảnh 3D, vải thẻ, vị trí quầng sáng theo đèn thật. |
| `gen-assets.mjs` | Vẽ 10 SVG tiền cảnh vào `public/landing/assets/` (có seed, chạy lại cho ra đúng file cũ). |
| `public/landing/vendor/three.min.js` | three.js, đi kèm mẫu gốc. |

Chú thích `//@grab:tên_hàm` trong các mảnh `*.js` chép nguyên một hàm từ `kage.html` (kèm vài chỉnh màu
trong `GRAB_EDITS` của `js.mjs`).

## Sửa nội dung

* **Chữ, số liệu, liên kết:** `frag/body.html`. `%APP%` là địa chỉ gốc của dashboard (`/dashboard`), `%ASSETS%` là
  thư mục SVG; cả hai được `build.mjs` điền vào. Nếu dashboard đổi chỗ, đổi `URLS.app` trong `build.mjs`,
  `DASHBOARD_BASE` trong `resources/js/lib/routes.js` và các route trong `routes/web.php`.
* **Chữ trên bảng LED 3D:** `frag/tex.js` (`texSign`), tên thương hiệu 3D và tên chương ở thanh bên phải: `frag/js.mjs`.
* **Số liệu đang dùng:** 1.283 camera (`docs/cctv-sources.md`), 04 mô hình AI (`resources/js/lib/monitoring.js`),
  mốc dự báo 1 / 6 / 24 giờ và quy tắc cảnh báo h = 6 (README chính). Trang nói đúng như dashboard nói: AI chờ kết
  nối, số liệu PM2.5 và sự kiện là dữ liệu minh họa gắn nhãn DEMO — giữ tinh thần đó khi sửa chữ.
* Lớp tiền cảnh luôn nằm *trước* chữ, nên `frag/urban.css` giữ chúng ra khỏi các chỗ trang đặt chữ (xem phần đầu
  file đó) — thêm nội dung mới ở sát đáy màn hình thì nên kiểm tra lại.

## Kiểm tra nhanh

`/landing/index.html?shot=0…5` dựng sẵn từng chương để chụp (cần chờ ~15 s với bộ dựng hình phần mềm).
Tay cầm gỡ lỗi: `window.__kage` (có `CARDS`, `anchors()`, `findLight`, `placeGlows`).
Font Be Vietnam Pro nạp từ Google Fonts, nên trang cần Internet để có đúng kiểu chữ.
Máy không dựng được WebGL vẫn dùng được: trang chuyển sang bản tĩnh (`.no-webgl`), giữ nguyên chữ và mọi liên kết
vào dashboard; có thể thử bằng cờ `--disable-3d-apis` của Chrome.
