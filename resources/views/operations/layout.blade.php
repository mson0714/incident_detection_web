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
    <script>
        (() => {
            const fields = document.querySelectorAll('[data-max-length]');
            if (!fields.length) return;
            const checkField = (field) => {
                const max = Number(field.dataset.maxLength);
                const len = Array.from(field.value).length;
                const form = field.form;
                if (!form || !Number.isFinite(max)) return true;
                let alertBox = Array.from(form.querySelectorAll('[data-max-alert]')).find((el) => el.dataset.maxAlert === field.name);
                if (len > max) {
                    const label = field.dataset.maxLabel || 'Trường này';
                    if (!alertBox) {
                        alertBox = document.createElement('p');
                        alertBox.className = 'ops-error';
                        alertBox.setAttribute('role', 'alert');
                        alertBox.dataset.maxAlert = field.name;
                        alertBox.style.cssText = 'flex-basis:100%;margin:0;padding:10px 14px;border-radius:7px';
                        const anchor = field.closest('label') || field;
                        if (form.classList.contains('ops-filters')) form.appendChild(alertBox);
                        else anchor.after(alertBox);
                    }
                    alertBox.textContent = `${label} vượt giới hạn ${max.toLocaleString('vi-VN')} ký tự (đang nhập ${len.toLocaleString('vi-VN')}/${max.toLocaleString('vi-VN')}). Vui lòng rút ngắn trước khi gửi.`;
                    field.setAttribute('aria-invalid', 'true');
                    return false;
                }
                if (alertBox) alertBox.remove();
                field.removeAttribute('aria-invalid');
                return true;
            };
            fields.forEach((field) => field.addEventListener('input', () => checkField(field)));
            const forms = new Set(Array.from(fields, (f) => f.form).filter(Boolean));
            forms.forEach((form) => {
                form.addEventListener('submit', (event) => {
                    const invalid = Array.from(form.querySelectorAll('[data-max-length]')).filter((f) => !checkField(f));
                    if (invalid.length) {
                        event.preventDefault();
                        invalid[0].focus();
                    }
                });
            });
        })();
    </script>
</body>
</html>
