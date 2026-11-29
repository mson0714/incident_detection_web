<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Dashboard theo dõi PM2.5, dự báo theo trạm và lịch sử cảnh báo đô thị.">
    <meta name="theme-color" content="#050810">
    <title>Airscope - Giám sát chất lượng không khí</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
    <div id="app" data-operator="{{ auth()->user()?->canOperate() ? 'yes' : 'no' }}"></div>
    <noscript>Vui lòng bật JavaScript để sử dụng dashboard Airscope.</noscript>
</body>
</html>
