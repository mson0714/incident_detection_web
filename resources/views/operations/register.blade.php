@extends('operations.layout')
@section('title', 'Đăng ký tài khoản')
@section('content')
<section class="ops-login">
    <p class="ops-kicker">AIRSCOPE / PHÒNG VẬN HÀNH</p>
    <h1>Đăng ký tài khoản</h1>
    <p>Tài khoản mới có vai trò người vận hành: xem camera, bật model, xem bằng chứng, xác minh và ghi chú cảnh báo. Quyền xóa chỉ dành cho quản trị.</p>
    <form method="post" action="{{ route('register') }}" class="ops-stack">
        @csrf
        <label>Họ tên<input type="text" name="name" value="{{ old('name') }}" required data-max-length="120" data-max-label="Họ tên" autocomplete="name" autofocus></label>
        <label>Email<input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="username"></label>
        <label>Mật khẩu (ít nhất 8 ký tự)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Nhập lại mật khẩu<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
        <button class="ops-primary">Tạo tài khoản</button>
    </form>
    <a href="{{ route('login') }}">Đã có tài khoản? Đăng nhập</a>
</section>
@endsection
