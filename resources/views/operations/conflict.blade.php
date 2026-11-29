@extends('operations.layout')
@section('title', 'Hồ sơ đã thay đổi')
@section('content')
<section class="ops-login">
    <p class="ops-kicker">XÁC MINH / HỒ SƠ ĐÃ THAY ĐỔI</p>
    <h1>Cảnh báo đã được xử lý</h1>
    <p>Quyết định của bạn chưa được lưu. Mở lại hồ sơ để xem trạng thái, người thực hiện và thời điểm mới nhất.</p>
    <a class="ops-primary" href="{{ route('ops.show', $event) }}">Tải lại hồ sơ</a>
</section>
@endsection
