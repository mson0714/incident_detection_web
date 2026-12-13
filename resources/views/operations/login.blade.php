@extends('operations.layout')
@section('title', 'Đăng nhập nội bộ')
@section('content')
<section class="ops-login">
    <p class="ops-kicker">AIRSCOPE / PHÒNG VẬN HÀNH</p>
    <h1>Đăng nhập nội bộ</h1>
    <p>Đăng nhập để bật model trên camera, xem ảnh bằng chứng và xác minh cảnh báo.</p>
    <form method="post" action="{{ route('login') }}" class="ops-stack">
        @csrf
        <label>Email nội bộ<input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="username" autofocus></label>
        <label>Mật khẩu<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="ops-primary">Đăng nhập</button>
    </form>
    <p>Chưa có tài khoản? <a href="{{ route('register') }}">Đăng ký</a></p>
    <a href="/dashboard">← Về tổng quan công khai</a>
</section>
@endsection
