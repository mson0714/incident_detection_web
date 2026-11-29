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
| `frag/body.html` | Toàn bộ nội dung tiếng Việt: hero, 4 chương, chân trang, thẻ, số liệu, liên kết. `data-layout-*="c"` trên `<body>` tắt bộ bố cục "b" của mẫu (trừ khảm thẻ ở chương 2), để trang chỉ nhận quy tắc gốc cộng `redesign.css`. |
| `frag/redesign.css` | Diện mạo riêng của trang, đè lên quy tắc gốc của mẫu: thanh điều hướng dạng viên thuốc, hero (huy hiệu, tiêu đề, nút, dải 4 chip, cửa sổ trực tiếp + thẻ trạng thái), ô số liệu, chú thích thẻ, pipeline dạng 5 ô + đường dữ liệu, chương kết, chân trang, reveal có blur, bố cục di động. |
| `frag/ui.js` | Tương tác riêng, chèn sau engine: số đếm tăng dần khi vào tầm nhìn (`data-count`), nút "nam châm" theo con trỏ, hero trôi nhẹ theo con trỏ, gói dữ liệu chạy trên đường pipeline và nút sáng khi rê ô. Chỉ dùng transform / opacity, vòng lặp tự dừng khi đứng yên. |
| `frag/urban.css` | Chỗ được và không được đặt tiền cảnh, cỡ chữ dự phòng khi không có WebGL, và khối quy tắc chuyển động mà `tests/frontend/landing-perf.test.js` ghim (phải nằm cuối). |
| `frag/js.mjs` | Thay từng vùng của script gốc bằng các mảnh `*.js`, vá phần còn lại (sương mù, màu, chữ 3D, tên chương…). |
| `frag/tex.js` | Texture dựng bằng canvas: đường nhựa, mặt tiền, **bảng LED (chữ trên cổng)**, lá bạch quả, trời… |
| `frag/world1–4.js` | Cảnh 3D: bậc thang LED, phố, toà nhà, toà tháp + trăng, cổng tín hiệu, đèn đường, xe, cây, tiền cảnh. |
| `frag/atmo.js`, `lights.js`, `update.js`, `jobs.js` | Khí quyển, ánh sáng, vòng cập nhật, thứ tự dựng. |
| `frag/cards.js` | Ảnh tĩnh của từng thẻ chụp từ chính cảnh 3D, vải thẻ, vị trí quầng sáng theo đèn thật. |
| `frag/cardview.js`, `render.js`, `clothsched.js` | Một khung hình dựng thế nào: khung nhìn trực tiếp của thẻ là quad trong lượt vẽ cảnh (`cardview.js`), thứ tự các lệnh của `render()` (`render.js`), và lúc nào ba tấm vải chạy khung của chúng (`clothsched.js`). Lý do nằm ở mục "Hiệu năng". |
| `frag/governor.js` | Bộ điều độ phân giải: nhìn khoảng cách giữa các khung hình để hạ / nâng độ phân giải. Có test mô phỏng riêng (`tests/frontend/governor.test.js`). |
| `gen-assets.mjs` | Vẽ 10 SVG tiền cảnh vào `public/landing/assets/` (có seed, chạy lại cho ra đúng file cũ). |
| `public/landing/vendor/three.min.js` | three.js, đi kèm mẫu gốc. |

Chú thích `//@grab:tên_hàm` trong các mảnh `*.js` chép nguyên một hàm từ `kage.html` (kèm vài chỉnh màu
trong `GRAB_EDITS` của `js.mjs`).

## Sửa nội dung

* **Chữ, số liệu, liên kết:** `frag/body.html`. **Kiểu dáng:** `frag/redesign.css`; **tương tác:** `frag/ui.js`. `%APP%` là địa chỉ gốc của dashboard (`/dashboard`), `%ASSETS%` là
  thư mục SVG; cả hai được `build.mjs` điền vào. Nếu dashboard đổi chỗ, đổi `URLS.app` trong `build.mjs`,
  `DASHBOARD_BASE` trong `resources/js/lib/routes.js` và các route trong `routes/web.php`.
* **Chữ trên bảng LED 3D:** `frag/tex.js` (`texSign`), tên thương hiệu 3D và tên chương ở thanh bên phải: `frag/js.mjs`.
* **Số liệu đang dùng:** 1.283 camera (`docs/cctv-sources.md`), 04 mô hình AI (`resources/js/lib/monitoring.js`),
  mốc dự báo 1 / 6 / 24 giờ và quy tắc cảnh báo h = 6 (README chính). Trang nói đúng như dashboard nói: AI chờ kết
  nối, số liệu PM2.5 và sự kiện là dữ liệu minh họa gắn nhãn DEMO — giữ tinh thần đó khi sửa chữ.
* Lớp tiền cảnh luôn nằm *trước* chữ, nên `frag/urban.css` giữ chúng ra khỏi các chỗ trang đặt chữ (xem phần đầu
  file đó) — thêm nội dung mới ở sát đáy màn hình thì nên kiểm tra lại.

## Hiệu năng

Cảnh bị giới hạn bởi số điểm ảnh phải tô (GPU), không phải bởi JavaScript, nên mọi thứ xoay quanh việc giữ số
điểm ảnh vừa đủ:

* **Tỉ lệ điểm ảnh:** `DPR_CAP` 1,8 (1,4 trên máy cảm ứng) nhân với `PERF.scale` do `frag/governor.js` điều khiển.
  Hạ nhanh khi khung hình chậm (sàn 0,55), nâng lại bằng *thử từng bậc* sau thời gian chờ; bậc thử mà chậm thì quay
  về đúng mức đã chạy ổn và chờ lâu gấp đôi (tối đa 240 s). Một khung hình đứng hình (biên dịch shader, đổi cỡ) chỉ
  tính là một khung chậm, và vài khung ngay sau khi đổi cỡ không được tính. Màn 60 Hz không bao giờ báo dưới
  16,7 ms nên bản gốc (ngưỡng nâng cố định 13,8 ms) không bao giờ nâng lại được.
* **Ba canvas vải** (thẻ dọc) cũng vẽ ở đúng tỉ lệ đó (`clothRatio()` trong `frag/cards.js`), và được chỉnh lại mỗi khi
  bộ điều độ đổi mức. Trước đây chúng có trần riêng là 2 và không nghe bộ điều độ, trong khi ở màn retina chúng
  tốn nhiều điểm ảnh hơn cả canvas chính.
* **Hoạt ảnh chỉ dùng transform / opacity:** thanh nạp, vạch trên thanh chương bên phải và hàng "Quy trình" khi rê chuột
  không còn đổi `right` / `width` / `padding` (mỗi khung hình là một lần dàn trang lại). Hai chỗ còn đổi kích thước
  là vòng con trỏ (`.cur-dot`, viền 1 px sẽ dày lên nếu co giãn) và ba gạch của nút menu: cả hai là phần tử `fixed`,
  nhỏ, không có con. `tests/frontend/landing-perf.test.js` giữ danh sách đó cố định.
* Từ `.word` được trả lại lớp compositor (`will-change`) sau khi hiện xong; `Math.hypot` trong vòng lặp từng nút
  của vải và từng texel của bản đồ pháp tuyến đã đổi sang căn bậc hai viết tay (cùng kết quả đến từng bit khi lưu).
* **Đèn điểm:** three.js tính từng đèn điểm trên mọi điểm ảnh có ánh sáng, đèn có với tới điểm đó hay không, nên mỗi
  đèn tốn cỡ 1,1 ms (≈ 3 % khung hình) ở 1280×720 trên iGPU Intel; tắt cả 9 đèn điểm lúc chạy thì nhanh hơn ≈ 40 %.
  Hai đèn xanh — ánh dưới bảng toà nhà và đèn "fill" phủ bậc thang — đã bỏ (còn 7). Cùng một khung hình, ảnh lệch
  trung bình dưới 0,3 trên 255 ở cả 6 chương, ô 64 px lệch nhiều nhất 7 mức (bảng toà nhà, chương 4), và nhanh thêm
  khoảng 3–6 % (đo xen kẽ nhiều vòng; GPU dùng chung với việc khác nên sai số cỡ ±3 %). Bảy đèn còn lại mỗi cái chiếu
  một chỗ khác nhau: đèn xanh "trăng" là đèn lớn nhất khung hình (≈ 1,2 trên 255 ở hero), bốn đèn đường chỉ có tác dụng
  ở chương 0–3, đèn sảnh chỉ thấy ở chương 4–5. `tests/frontend/landing-perf.test.js` giữ con số 7.
  Đã thử mà không giữ: gộp hai đèn ở má bậc thang làm một, gộp đèn sảnh vào đèn bậc thang (đo không thấy nhanh thêm
  rõ ràng, trong khi ảnh lệch tới 13 mức ở ô xấu nhất); bỏ qua đèn ngoài tầm bằng một câu `if` trong shader (không
  nhanh hơn). Không làm: bật / tắt đèn theo chương, vì đổi số đèn buộc three.js dựng lại shader. Thời gian nạp lần
  đầu gần như không đổi (≈ 13 s; liên kết chương trình shader vẫn chiếm ≈ 70 % thời gian bận).

### Phần khung hình ngoài đèn

Đo bằng truy vấn thời gian GPU (`EXT_disjoint_timer_query_webgl2`) trên iGPU Intel thật, ở hero, 1280×720, `?adapt=0`.

**Trước khi sửa**, mỗi khung ≈ 40 ms và phần lớn không phải đèn: cái giá cố định của lượt vẽ cảnh (xoá, rồi "resolve" bộ đệm đa mẫu RGBA16F, cả màu lẫn độ sâu) ≈ 9,8 ms (24 %); bảy đèn ≈ 6,2 ms; mặt lát đường ≈ 5,8 ms, trong đó ≈ 3,7 ms là điểm ảnh bị tô đủ đèn rồi bị vẽ đè; sáu tấm tiền cảnh phủ cả khung ≈ 3,3–4,7 ms (gần một nửa số ô của chúng trống); dán khung nhìn của thẻ ≈ 3,5 ms; chuỗi hậu kỳ (bloom + ghép) ≈ 4 ms; các lệnh xoá thừa ≈ 1–2 ms. Sáu chỗ cắt, mỗi chỗ cho đúng từng điểm ảnh như cũ:

1. **Mặt lát vẽ sau cùng** (`renderOrder = 1`, `frag/world1.js`). three.js vẽ mesh đặc theo nhóm vật liệu, theo thứ tự vật liệu ra đời; vật liệu của mặt lát ra đời đầu tiên nên mọi điểm ảnh của nó bị tính đủ bảy đèn rồi bị đường, bệ, toà nhà, cây vẽ đè. Vẽ sau cùng thì phép thử độ sâu loại chúng trước khi tô.
2. **Tấm tiền cảnh chỉ vẽ ô có nội dung** (`litCells`, `frag/world4.js`). Mỗi tấm phủ cả khung, nhưng cỏ, rào chắn, cành chỉ chiếm một nửa texture, và phép thử alpha vẫn lấy mẫu texture ở từng điểm ảnh của nửa trống rồi mới bỏ đi. Ô nào mà trong vòng 16 texel quanh nó không texel nào có alpha thì không vẽ; đỉnh giữ nguyên, nên chuyển động lắc và viền mềm không đổi. Giá phải trả là lúc nạp trang phải đọc lại kênh alpha của sáu canvas (`getImageData`): trang nạp chậm thêm cỡ 0,3 s (4 vòng xen kẽ có và không có `litCells`, cùng một trang: chênh theo cặp trung vị +0,2 s ở lần đầu khi chưa có bộ nhớ đệm shader, +0,3 s ở lần sau; trong sai số của từng lần đo nhưng gần như vòng nào cũng chậm hơn). Hồ sơ CPU ghi tới 3 s tự thân trong `litCells`, nhưng nhiều khả năng đó phần lớn là chờ GPU vẽ xong các canvas, việc mà đằng nào cũng phải làm; con số thật là phép so xen kẽ trên.
3. **Khung nhìn thẻ là một quad nằm trong lượt vẽ cảnh** (`frag/cardview.js`), không dán sau lượt đó nữa: mỗi `render()` vào bộ đệm đa mẫu kết thúc bằng một lần resolve cả khung 1280×720, dù chỉ dán 205×128 điểm ảnh. Giờ chỉ resolve một lần. `?cards=blit` trả lại cách dán cũ để so sánh.
4. **Bỏ lệnh xoá thừa** (`frag/render.js`). `render()` tự xoá thứ nó sắp vẽ vào, nên các lệnh `clear` gọi tay ngay trước đó (bộ đệm cảnh, bộ đệm từng thẻ, từng lượt quad hậu kỳ) không làm thêm gì. Chỉ lượt cộng dồn (additive) của bloom phải giữ, vì nó cộng lên đúng màu xoá mà `render()` vừa đặt.
5. **Không resolve độ sâu của bộ đệm cảnh** (`frag/render.js`). three.js r149 resolve cả màu lẫn độ sâu sau mỗi `render()` vào đích đa mẫu, mà không ai đọc độ sâu đó. Cờ `__ignoreDepthValues` (đường WebXR của chính three.js dùng nó) bỏ phần ấy đi; cờ mất khi đích bị dựng lại hoặc đổi cỡ nên được đặt lại mỗi khung. Đây là chỗ phụ thuộc phiên bản: nếu bản three.js sau này đổi tên hay bỏ cờ, hình vẫn đúng, chỉ chậm lại ≈ 2 ms vì độ sâu được resolve trở lại.
6. **Khung của ba tấm vải chạy giữa lượt vẽ cảnh** (`frag/clothsched.js`; ba tấm vải chỉ chạy khi nằm trong tầm nhìn, tức chỉ ở chương 2). Mỗi tấm vải mỗi khung tính sóng, dựng nếp gấp rồi vẽ hai lệnh, cỡ 3 ms JavaScript, và trước đây chạy như một callback `requestAnimationFrame` riêng nối đuôi vòng lặp của cảnh. Hồ sơ CPU cho thấy luồng chính gần như luôn đứng chờ trong các lệnh GL (≈ 14 ms mỗi khung nằm trong `uniformMatrix4fv`, một lệnh chỉ ghi vài chục byte): khung bị GPU kìm chứ không phải CPU. JavaScript nằm ngoài dòng lệnh vẽ của cảnh vì thế không chạy song song với GPU mà cộng thẳng vào khung — GPU rảnh trong lúc luồng chính tính nếp vải, rồi luồng chính chờ GPU vẽ cảnh; ở chương có đủ ba tấm đó là ≈ 7,6 ms mỗi khung. Giờ ba khung vải chạy từ trong dòng lệnh vẽ (`onBeforeRender` của mặt lát, khoảng hai phần ba đường), ngay sau `gl.flush()` để GPU nhận phần đã gửi và vẽ tiếp cảnh trong khi luồng chính tính vải. Cùng mô phỏng, cùng lệnh vẽ, cùng mốc thời gian mà khung vải vẫn được cấp. Không `flush` thì được ≈ 1 ms, có `flush` ≈ 4 ms. Nếu mặt lát không nằm trong tầm nhìn, khung vải chạy ngay sau lượt vẽ cảnh như trước. `?cloth=raf` trả lại cách cũ.

**Kết quả.** Cùng một trang, bật cả sáu so với bật lại cả sáu cách cũ bằng núm lúc chạy, xen kẽ ABBA. Hai cách đo: GPU mỗi khung từ truy vấn thời gian (5 vòng × 60 khung, chỉ năm chỗ cắt đầu, vì vải không nằm trong lượt vẽ cảnh), và thời gian thật mỗi khung không gắn truy vấn nào (6 vòng × 4 s, đủ sáu chỗ cắt):

| Chương | GPU mỗi khung, cũ → mới | Thời gian thật mỗi khung, cũ → mới | fps |
| --- | --- | --- | --- |
| 0 hero | 45,6 → 29,9 ms (−34 %) | 48,0 → 35,7 ms (−26 %) | 20,8 → 28,0 |
| 1 | 40,7 → 27,9 ms (−31 %) | 44,5 → 35,3 ms (−21 %) | 22,5 → 28,3 |
| 2 | 35,6 → 28,5 ms (−20 %) | 50,0 → 38,7 ms (−23 %) | 20,0 → 25,8 |
| 3 | 36,3 → 27,6 ms (−24 %) | 41,3 → 36,7 ms (−11 %) | 24,2 → 27,3 |
| 4 | 25,2 → 20,6 ms (−18 %) | 45,5 → 35,7 ms (−22 %) | 22,0 → 28,0 |
| 5 | 37,0 → 27,3 ms (−26 %) | 38,5 → 34,8 ms (−10 %) | 26,0 → 28,7 |

Riêng từng chỗ ở hero (GPU): mặt lát ≈ 5 ms, tiền cảnh ≈ 5, thẻ ≈ 4, độ sâu ≈ 4, lệnh xoá ≈ 2; cộng lại hơi nhiều hơn tổng vì chúng chồng lên nhau. Riêng khung vải (thời gian thật, chương 2, 10 vòng đối đầu): 41,3 → 38,1 ms, hơn kém trung vị theo cặp +2,9 ms (từ −1,2 đến +5,1); lúc đo thử riêng, có `flush` được ≈ 4 ms. Máy đo còn chạy việc khác (xem "Lưu ý khi đo") nên mỗi số GPU sai cỡ ±10 %, mỗi số thời gian thật cỡ ±2–3 ms; các hàng của bảng được đo ở những lượt khác nhau, nên so cũ với mới trong cùng một hàng, đừng so giữa các hàng. Lần đo cuối, trên bản trang hiện tại và lúc máy rảnh hơn (không còn việc khác chạy cùng), trang đạt 37,9 fps ở hero và 36,5 fps ở chương 2 (khung 26,4 và 27,4 ms, không gắn truy vấn nào).

**Chứng minh "giữ nguyên hình".** Cùng một trang, đồng hồ đóng băng (và hoạt ảnh CSS đóng băng, vì ≈ 18 % điểm ảnh của chương 2 là hoạt ảnh CSS của trang), bật lại từng cách cũ — rồi cả sáu cùng lúc — và so từng điểm ảnh với cách mới, ở cả sáu chương: lệch **0** ở mọi lượt so (trung bình 0, lớn nhất 0; lượt đối chứng "cùng cách mới, chụp hai lần" cũng cho 0, nên phép đo không tự sinh nhiễu). Với vải, đóng băng đồng hồ cũng đóng băng mô phỏng, nên phép thử chỉ nói rằng cùng một trạng thái vải thì vẽ ra cùng điểm ảnh; việc mô phỏng không bị đụng tới là do cách làm (cùng hàm, cùng mốc thời gian), không phải do phép đo. Hai bản build khác nhau thì không so được từng điểm ảnh (lá, sương, gợn nước, vải khởi tạo từ `Math.random`), nên đừng thử so như vậy. `tests/frontend/landing-perf.test.js` ghim cấu trúc của sáu chỗ cắt trong mã nguồn (không ghim con số hiệu năng), để lần sửa sau không vô tình gỡ một chỗ.

**Còn lại gì.** Ở hero sau sáu chỗ cắt, GPU trung bình ≈ 31 ms mỗi khung (trung vị 28,8): lượt vẽ cảnh 27,3 ms (88 %), chuỗi hậu kỳ ≈ 3,7 ms (12 %: ghép cuối 2,0 + bloom 1,7). Trong lượt vẽ cảnh không còn chỗ nào nổi lên. Theo từng lệnh vẽ (tổng 24,4 ms) là một cái đuôi dài của mesh có ánh sáng, mỗi cái dưới 8 %: bậc thang 1,9 ms, dãy nhà cao hai bên đại lộ (ba mesh) ≈ 3,5, mặt lát 1,4 (từ 5,8), bệ và gờ bệ 1,7, thành bậc 1,1, cổng giàn 0,8, đường 0,8…; cộng với ≈ 3 ms xoá + resolve cố định của bộ đệm đa mẫu, và chuỗi hậu kỳ (16 lượt quad) 3,4 ms. Ở chương 2 cảnh là 23,1 ms trên 26,6 ms, cùng hình dạng (bậc thang 2,4; cổng giàn 2,0 vì ở gần hơn).
Tỉ lệ theo số điểm ảnh: đo hero ở dpr 1 / 0,5 / 0,25 (100 / 25 / 6 % số điểm ảnh) cho 34,4 / 15,8 / 10,0 ms mỗi khung, tức khung ≈ 9,6 ms cố định + ≈ 24,8 ms tỉ lệ với số điểm ảnh: ≈ 72 % khung phụ thuộc độ phân giải. Phần cố định gồm ≈ 3 ms của trang (khung mà three.js không vẽ gì tốn 2,3–3,0 ms) và ≈ 6,6 ms còn lại, chủ yếu là việc three.js dựng và gửi lệnh GL cho mỗi lệnh vẽ; đó là sàn của bộ điều độ — hạ độ phân giải không đưa khung xuống dưới cỡ 10 ms ở máy này.
Ngoài WebGL (đo lại trên bản trang hiện tại, 6 vòng ghép cặp, sai số cỡ ±1,5 ms): ẩn lớp hạt phim và vignette không đổi gì đo được (+1,6 ms ở hero, +0,6 ms ở chương 2, tức không nhanh hơn); ẩn cả các lớp DOM, chỉ để lại canvas, không nhanh hơn ở hero (+0,1 ms) và nhanh hơn ≈ 1,5 ms ở chương 2 (sáu vòng đều nhanh hơn, từ 1,1 đến 2,4 ms; kể cả ba canvas vải; bản trang trước đó ra ≈ 3 ms). Việc hiện canvas (WebGL vẫn vẽ, compositor không hiện) ≤ 1 ms ở hero, trong sai số (đo ở bản trang trước).

**Còn cắt được gì, và giá phải trả (chưa làm — đổi hình).**

| Cách | GPU | Thời gian thật | Hình đổi bao nhiêu |
| --- | --- | --- | --- |
| MSAA 2 → 0 (`samples` của bộ đệm cảnh; bộ điều độ đã tự làm vậy khi `scale` ≤ 0,78) | −13 % / −15 % (≈ 3,3 / 3,8 ms) | −3,8 / −1,3 ms (−10 % / −4 %) | 0,7–3,6 % điểm ảnh lệch hơn 3/255 tuỳ chương (lớn nhất 211): răng cưa ở cạnh tương phản cao, nhiều nhất ở hero (3,6 %) và chương 3 (3,1 %) |
| Anisotropy 16 → 4 (chặn `maxAniso`; ảnh hưởng mặt lát, bệ, bảng) | −4 % / −6 % (≈ 1,0 / 1,5 ms; ở hero lẫn trong nhiễu, vòng nào cũng nhanh hơn chỉ ở chương 2) | chưa đo sạch (bật / tắt lúc chạy dựng lại ≈ 20 texture nên thời gian thật bị nhiễu) | gần như không đổi: trung bình ≤ 0,011/255 ở cả sáu chương, ≤ 0,04 % điểm ảnh lệch hơn 3/255 (lớn nhất 98, ở vài điểm ảnh) |

Số GPU: 10 vòng ABBA × 60 khung, hero / chương 2; số hình: so từng điểm ảnh với đồng hồ và CSS đóng băng. Trước sáu chỗ cắt, MSAA 2 → 0 đáng ≈ 9,9 ms; giờ chỉ còn ≈ 3,3 ms vì các lần resolve thừa mà nó từng kéo theo đã hết. Hạ cả độ phân giải thì bộ điều độ đã lo (sàn ≈ 10 ms mỗi khung, xem trên). Vải: giảm nhịp hay thay `Math.tanh` chỉ lấy được tối đa phần vải còn lại (≈ 3,8 ms ở chương 2), mà đổi chuyển động hoặc không còn giống từng bit — không đáng. Dãy nhà cao hai bên đại lộ (ba mesh, ≈ 3,5 ms ở hero) dùng vật liệu PBR đủ bảy đèn dù ở xa dưới sương; một vật liệu rẻ hơn sẽ đổi hình, và tôi chưa đo.

**Đã thử mà không giữ:** sắp mesh đặc từ gần ra xa (không giống từng điểm ảnh, và không nhanh thêm khi mặt lát đã vẽ sau cùng); viết lại hai vòng lặp của vải (`stepSim`, `compose`) cho giống từng bit như cũ (nhanh thêm chỉ ×1,2 và ×1,1; `Math.tanh` là phần chính của `compose`, ≈ 90 ns một nút, mà thay nó thì không còn giống từng bit).

**Lưu ý khi đo.** Máy đo là máy dùng chung: lúc đo còn có việc khác chạy cùng (một trình giả lập Android, một lần đo hiệu năng khác), nên cùng một cấu hình khi 28 fps khi 17 fps tuỳ lúc; chỉ tin hiệu số theo cặp trong cùng một trang và cùng một lượt đo ngắn, đừng so số tuyệt đối giữa các lần chạy. Truy vấn thời gian GPU tự nó làm khung chậm đi (≈ 20 fps thay vì 26–29), nên cột thời gian thật ở trên là phép kiểm tra chéo. Một lượt đo sáu chương liền nhau từng cho chương 4 và 5 những số vô lý (0,9–13 fps, lớp dàn trang tới 55 ms mỗi khung); chạy lại riêng thì bình thường (28 fps, dàn trang ≈ 1 ms), nên nghi do việc khác trên máy chứ không phải trang, và lượt đó đã bỏ.

Núm chỉnh qua địa chỉ: `?adapt=0` khoá bộ điều độ ở độ phân giải đầy đủ, `?dpr=N` đổi trần, `?q=low`, `?post=0`,
`?shadow=0`, `?cards=blit` (dán khung nhìn thẻ sau lượt vẽ cảnh như bản gốc, để so sánh), `?cloth=raf` (khung của ba tấm vải chạy như callback `requestAnimationFrame` riêng, như bản gốc). Khi đo bằng Chrome không đầu, nhớ cho nó dùng GPU thật (đừng ép SwiftShader), nếu không thì mọi số liệu
GPU đều vô nghĩa.

Chưa làm, vì đụng tới thiết kế hoặc phụ thuộc: lần đầu vào trang (chưa có bộ nhớ đệm shader) nạp cỡ 11–12 s, lần
sau cỡ 5–6 s (đo ở bản trang hiện tại, tám lần nạp, có và không có `litCells`); chênh khoảng 6 s là biên dịch shader (26 chương trình, 10 đèn).
Cách gọn nhất là nâng three.js lên bản có `compileAsync` hoặc bớt biến thể vật liệu.

## Kiểm tra nhanh

`/landing/index.html?shot=0…5` dựng sẵn từng chương để chụp (cần chờ ~15 s với bộ dựng hình phần mềm).
Tay cầm gỡ lỗi: `window.__kage` (có `CARDS`, `anchors()`, `findLight`, `placeGlows`, `cardQuads(bật/tắt)`, `clothMid(bật/tắt)`).
Font Be Vietnam Pro (chữ) và DM Mono (số, nhãn) nạp từ Google Fonts, nên trang cần Internet để có đúng kiểu chữ.
Máy không dựng được WebGL vẫn dùng được: trang chuyển sang bản tĩnh (`.no-webgl`), giữ nguyên chữ và mọi liên kết
vào dashboard; có thể thử bằng cờ `--disable-3d-apis` của Chrome.
