<?php

return [
    // OpenCCTV pages (Vietnam). Playback resolves the public HCMC snapshot image on select.
    'catalog_path' => base_path('docs/data/opencctv-vietnam-traffic.csv'),

    // Public live video cameras: HLS playlists on whitelisted origins (Seattle SDOT, DelDOT) and YouTube live ids.
    // Set CCTV_LIVE_CATALOG_PATH to an empty string to hide them.
    'live_catalog_path' => env('CCTV_LIVE_CATALOG_PATH', base_path('docs/data/live-hls-cameras.csv')) ?: null,

    // yt-dlp executable used to resolve a YouTube live to its HLS playlist for the AI services (null disables it).
    'yt_dlp_path' => env('CCTV_YT_DLP_PATH', 'yt-dlp') ?: null,

    'catalog_updated_at' => '2026-10-25',
];
