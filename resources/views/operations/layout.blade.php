<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#0b121f">
    <title>@yield('title') · AirScope</title>
    @vite('resources/css/app.css')
</head>
<body class="ops">
    <header class="ops-bar"><div>
        <a class="ops-brand" href="/dashboard">AIRSCOPE <span>/ VẬN HÀNH</span></a>
        @can('operate-redlight')
            <nav><a href="{{ route('ops.events') }}">Kho cảnh báo</a> · <a href="/dashboard#incident-accident">Tai nạn</a> · <a href="{{ route('ops.analyze') }}">Red Light</a> · <a href="/van-hanh/no-helmet">No Helmet</a> · <a href="/dashboard#incident-flood">Ngập lụt</a></nav>
            <form method="post" action="{{ route('logout') }}">@csrf <span>{{ auth()->user()->name }} · {{ \App\Models\User::ROLE_LABELS[auth()->user()->role] ?? auth()->user()->role }}</span><button>Đăng xuất</button></form>
        @endcan
    </div></header>
    <main class="ops-main">
        @if (session('success')) <p class="ops-message" role="status">{{ session('success') }}</p> @endif
        @if ($errors->any()) <div class="ops-error" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
        @yield('content')
    </main>
</body>
</html>
