<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Bảng điều hành CCTV giao thông và các mô hình AI phát hiện sự cố, giám sát và cảnh báo lũ lụt.">
    <meta name="theme-color" content="#050810">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Airscope - Giám sát sự cố đô thị</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
    <div id="app" data-operator="{{ auth()->user()?->canOperate() ? 'yes' : 'no' }}" data-user="{{ auth()->user()?->canOperate() ? auth()->user()->name : '' }}" data-role="{{ auth()->user()?->canOperate() ? (\App\Models\User::ROLE_LABELS[auth()->user()->role] ?? '') : '' }}"></div>
    <noscript>Vui lòng bật JavaScript để sử dụng dashboard Airscope.</noscript>
</body>
</html>
