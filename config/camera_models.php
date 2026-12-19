<?php

// Which catalog cameras each model watches. A camera may feed several models (flood shares the accident cameras): the AI worker of that model pulls the stream,
// and the model's detail page shows the camera with start/stop controls. Ids must exist in the live CCTV catalog
// (docs/data/live-hls-cameras.csv); unknown ids are dropped. "reason" is the siting argument shown to operators.
return [
    'accident' => [
        'live' => 'accident',
        'cameras' => [
            ['id' => 'CMR-0398', 'reason' => 'Nút giao hai trục lớn có đèn tín hiệu, góc chéo nhìn trọn lòng giao lộ và ít đoạn đường xa; đèn đường sáng nên ban đêm vẫn rõ. Bỏ qua dải trên cùng khung hình (ml/accident/zones/CMR-0398.yaml).'],
            ['id' => 'CMR-0087', 'reason' => 'Nút giao có đèn tín hiệu, nhìn chéo từ trên cao nên thấy rõ vạch qua đường và xe đi vào giao lộ. Chọn ngày 19/12/2026 thay cho CMR-0055; lúc chọn trời tối và mưa nên khung hình tối. Bỏ qua dải trên cùng (ml/accident/zones/CMR-0087.yaml).'],
            ['id' => 'CMR-0392', 'reason' => 'Giao lộ rộng có làn xe buýt riêng, nhìn từ trên cao xuống nên xe lớn và rõ, đèn đường sáng nên ban đêm vẫn thấy. Bỏ qua dải trên cùng (ml/accident/zones/CMR-0392.yaml).'],
            ['id' => 'SCAM015', 'reason' => 'Camera của DelDOT (Delaware), khác nguồn với các camera Seattle nên còn dùng được khi luồng Seattle mất tín hiệu. Giao lộ có đèn, 1920x1080, ban ngày hình sắc nét. Là camera PTZ: nếu DelDOT đổi góc quay phải kiểm tra lại vùng bỏ qua (ml/accident/zones/SCAM015.yaml).'],
        ],
    ],
    'redlight' => [
        'live' => 'redlight',
        'cameras' => [
            ['id' => 'CMR-0003', 'reason' => 'Camera cố định nhìn dọc trục đường, thấy vạch qua đường và cụm đèn ở giao lộ phía trước. Vạch gợi ý của worker không khớp góc hiện tại: kẻ lại 5 điểm một lần rồi bấm “Lưu vạch này cho camera”. Cụm đèn to ở tiền cảnh thuộc giao lộ dưới chân camera, không dùng được.'],
            ['id' => 'KCAM184', 'reason' => 'Nút giao có cột đèn vươn ngang đường, thấy cả cụm đèn và vạch qua đường trong cùng khung, luồng 1080p; camera PTZ nên nếu góc đổi phải kẻ lại vạch.'],
        ],
    ],
    'helmet' => [
        'live' => 'helmet',
        // Picked on 13/12/2026 from live YouTube cams in motorbike-heavy cities: frames grabbed from each and run through
        // the helmet worker; these two were the only ones where it found heads (Vietnamese public cams are not available).
        'cameras' => [
            ['id' => 'yOovd4U8f8c', 'reason' => 'Dòng xe máy đi sát camera, đầu người đủ lớn trong khung 1080p để model nhận ra; là camera trong danh mục giống điều kiện giao thông Việt Nam nhất.'],
            ['id' => 'yznpQlk0exE', 'reason' => 'Giao lộ đông xe máy và xe ba bánh ở Davao, góc thấp ngang tầm đường nên thấy rõ người lái; dự phòng khi camera kia mất tín hiệu.'],
        ],
        'note' => 'Khi bật, worker Helmet chạy ngầm khoảng 1 khung hình mỗi giây, kể cả khi đóng trang. Người không đội mũ chỉ được gửi vào lịch sử để xác minh sau khi qua 4 lớp lọc: độ tin cậy, kích thước đầu, kiểm tra lại trên ảnh phóng to, và thấy lại ở 2 trong 3 khung liền nhau.',
    ],
    'flood' => [
        'live' => 'flood',
        // Same cameras as the accident model (13/12/2026): CLIP scores them 1-6% (far below 90%), so the live demo shows
        // the model confirming a dry road; the flooded case is shown on pre-recorded clips further down the page.
        'cameras' => [
            ['id' => 'CMR-0398', 'reason' => 'Dùng chung với model Tai nạn: góc chéo nhìn trọn lòng giao lộ nên nước đọng trên mặt đường sẽ hiện rõ. Khi chạy thử 13/12, CLIP chấm P(ngập) 1–6%, nghĩa là xác nhận đường khô.'],
            ['id' => 'CMR-0392', 'reason' => 'Dùng chung với model Tai nạn: nhìn từ trên cao xuống giao lộ, ít trời trong khung. Đo ngày 19/12 trên mặt đường ướt ban đêm, CLIP chấm P(ngập) khoảng 2%, nghĩa là xác nhận đường không ngập.'],
        ],
        'note' => 'Khi bật, worker Ngập lụt (CLIP zero-shot) chạy ngầm, chấm 1 khung mỗi 10 giây kể cả khi đóng trang. Cảnh báo chỉ mở khi 3 trong 4 lần chấm gần nhất có P(ngập) ≥ 90%, khoảng 30 giây; mỗi đợt ngập báo một lần, hiện popup và lưu vào lịch sử. Camera đang khô nên model sẽ xác nhận không ngập; trường hợp có ngập xem ở video test bên dưới.',
    ],
];
