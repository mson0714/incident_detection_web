<?php

$clips = env('REDLIGHT_DEMO_DIR', base_path('../red_light_ai/data/demo_clips'));

return [
    'url' => env('REDLIGHT_WORKER_URL', 'http://127.0.0.1:8091'),
    'token' => env('REDLIGHT_API_TOKEN', ''),
    'max_mb' => (int) env('REDLIGHT_WEB_MAX_MB', 32),
    'max_frames' => (int) env('REDLIGHT_WEB_MAX_FRAMES', 1800),
    'samples' => [
        'silva_day_through' => [env('REDLIGHT_SILVA_CLIP', base_path('../red_light_ai/data/raw/silva_traffic_eval/video3.mp4')), '100a49369dd642c5c460eda0354ab2ca85c0975de104322f69f76e29c7eefe90', 'Silva', 'Vạch dừng trên mặt đường.'],
        'sdot_cmr0003' => [$clips.'/CMR-0003.mp4', 'a388603065f326ab5c5e0c5ce4a499c45a878bf56d12ff3e56d1a83323798a61', 'Seattle SDOT · CMR-0003', 'Vạch dừng trên mặt đường.'],
        'sdot_cmr0310' => [$clips.'/CMR-0310.mp4', '5773c8f65ebd4a5c9adbd50aff3b492c571daf2d0e117b41627534043e32d755', 'Seattle SDOT · CMR-0310', 'Vạch tham chiếu theo mép vạch bộ hành, bị che một phần.'],
        'deldot_kcam031' => [$clips.'/KCAM031.mp4', '9be7d98e4a203e4d29df5948ed0d2b9fe3cc59cdab5c5244e7e5824eeb215245', 'DelDOT · KCAM031', 'Vạch dừng trên mặt đường.'],
        'deldot_kcam181' => [$clips.'/KCAM181.mp4', '2e3a21b0627bb1f4e4b987ae031c55717d2453c5362d3185e2383418fabf1b57', 'DelDOT · KCAM181', 'Vạch dừng trên mặt đường.'],
        'deldot_kcam184' => [$clips.'/KCAM184.mp4', 'f13cf517c1aeb81f9cb762c9c98e112a93fa918a778465c8d7b007c28b5ef65f', 'DelDOT · KCAM184', 'Vạch tham chiếu ước lượng ở giao lộ xa.'],
        'deldot_ncam035' => [$clips.'/NCAM035.mp4', 'cf8efc8fee4bb953a8a693e933ebda46ef4217828c88d5c94d8d8e2d48861639', 'DelDOT · NCAM035', 'Vạch dừng trên mặt đường.'],
        'deldot_ncam040' => [$clips.'/NCAM040.mp4', '7a1a86f8f5d3aa8039fa84b797bb70997ae9d8bc8b7c09cf5624ce699c68876d', 'DelDOT · NCAM040', 'Vạch tham chiếu ước lượng ở giao lộ xa.'],
        'deldot_ncam077' => [$clips.'/NCAM077.mp4', '20a2a576e82009fd0dcd51a683e7f016445840c50d4ff74fe1e2d592a303e697', 'DelDOT · NCAM077', 'Vạch tham chiếu ước lượng ở giao lộ xa.'],
        'deldot_kcam005' => [$clips.'/KCAM005.mp4', 'fa320cb57258f65e29155da68775320714b37d31756807cc374f9e8ad368845d', 'DelDOT · KCAM005', 'Vạch dừng trên mặt đường.'],
    ],
];
