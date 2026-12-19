@extends('operations.layout')
@section('title', 'Kho cảnh báo giao thông')
@section('content')
<div class="ops-heading"><div>
    <p class="ops-kicker">TAI NẠN · MŨ BẢO HIỂM · VƯỢT ĐÈN ĐỎ · NGẬP LỤT / KHO XÁC MINH</p>
    <h1>Cảnh báo giao thông</h1>
    <p>Ứng viên do 4 model gửi về: Tai nạn, Ngập lụt và Mũ bảo hiểm từ camera trực tiếp (Mũ bảo hiểm còn nhận ảnh), Vượt đèn đỏ từ camera hoặc clip. Mọi kết quả đều là nghi vấn, cần người vận hành xác minh.</p>
</div><div><a class="ops-primary" href="/dashboard#incident-accident">Trang Tai nạn</a> <a href="{{ route('ops.analyze') }}">Phân tích Red Light</a> <a href="/van-hanh/no-helmet">Phân tích No Helmet</a> <a href="/dashboard#incident-flood">Trang Ngập lụt</a></div></div>
<form class="ops-filters" method="get" action="{{ route('ops.events') }}">
    <label>Loại cảnh báo<select name="type"><option value="">Tất cả loại</option>
        @foreach (\App\Models\TrafficEvent::TYPES as $value => $label)<option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>@endforeach
    </select></label>
    <label>Trạng thái<select name="status"><option value="">Tất cả trạng thái</option>
        @foreach (\App\Models\TrafficEvent::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
    </select></label>
    <label>Loại nguồn<select name="source"><option value="">Tất cả nguồn</option>
        @foreach (\App\Models\TrafficEvent::SOURCES as $value => $label)<option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>@endforeach
    </select></label>
    <label>Mã camera<input name="camera" value="{{ old('camera', $filters['camera'] ?? '') }}" placeholder="Nhập chính xác mã camera" data-max-length="200" data-max-label="Mã camera"></label>
    <button>Lọc</button><a href="{{ route('ops.events') }}">Xóa bộ lọc</a>
</form>
<ul class="ops-items">
    @forelse ($events as $event)
        <li><a href="{{ route('ops.show', $event) }}">
            <div><strong>{{ \App\Models\TrafficEvent::TYPES[$event->event_type] }} · {{ $event->camera }}</strong><code>{{ $event->worker_event_id }}</code></div>
            <div><b>{{ match ($event->event_type) { 'no_helmet' => 'Vùng đầu cần xác minh', 'traffic_accident' => 'Xác nhận ở giây '.number_format($event->video_time_ms / 1000, 1, ',', '.'), 'flood' => 'Xác nhận ngập ở giây '.number_format($event->video_time_ms / 1000, 0, ',', '.').' từ lúc mở camera', default => number_format($event->video_time_ms / 1000, 2, ',', '.').($event->source_kind === 'live' ? ' giây từ lúc mở camera' : ' giây trong clip') } }}</b><small>{{ $event->sourceLabel() }} · hồ sơ {{ substr($event->id, 0, 10) }}</small></div>
            <span class="ops-status" data-state="{{ $event->status }}">{{ \App\Models\TrafficEvent::STATUSES[$event->status] }}</span>
        </a></li>
    @empty
        <li class="ops-empty">Không có cảnh báo phù hợp. Hãy đổi bộ lọc, bật phát hiện trên camera hoặc chạy một ảnh/clip mẫu.</li>
    @endforelse
</ul>
@include('operations.pager', ['items' => $events])
@endsection
