@extends('operations.layout')
@section('title', 'Cảnh báo vượt đèn đỏ')
@section('content')
<div class="ops-heading"><div>
    <p class="ops-kicker">RED LIGHT AI / HỒ SƠ TỪ CLIP</p>
    <h1>Cảnh báo vượt đèn đỏ</h1>
    <p>Ứng viên do worker trả về từ clip đã xử lý. Clip mẫu có nhãn riêng; các khung CCTV trực tiếp không được lưu ở đây.</p>
</div><a class="ops-primary" href="{{ route('ops.analyze') }}">Phân tích clip</a></div>
<form class="ops-filters" method="get" action="{{ route('ops.events') }}">
    <label>Trạng thái<select name="status"><option value="">Tất cả trạng thái</option>
        @foreach (\App\Models\TrafficEvent::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
    </select></label>
    <label>Loại nguồn<select name="source"><option value="">Tất cả clip</option>
        @foreach (\App\Models\TrafficEvent::SOURCES as $value => $label)<option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>@endforeach
    </select></label>
    <label>Mã camera<input name="camera" value="{{ $filters['camera'] ?? '' }}" placeholder="Nhập chính xác mã camera" maxlength="200"></label>
    <button>Lọc</button><a href="{{ route('ops.events') }}">Xóa bộ lọc</a>
</form>
<ul class="ops-items">
    @forelse ($events as $event)
        <li><a href="{{ route('ops.show', $event) }}">
            <div><strong>{{ $event->camera }}</strong><code>{{ $event->worker_event_id }}</code></div>
            <div><b>{{ number_format($event->video_time_ms / 1000, 2, ',', '.') }} giây trong clip</b><small>{{ \App\Models\TrafficEvent::SOURCES[$event->source_kind] }} · hồ sơ {{ substr($event->id, 0, 10) }}</small></div>
            <span class="ops-status" data-state="{{ $event->status }}">{{ \App\Models\TrafficEvent::STATUSES[$event->status] }}</span>
        </a></li>
    @empty
        <li class="ops-empty">Không có cảnh báo phù hợp. Hãy đổi bộ lọc hoặc phân tích một clip có ứng viên vượt đèn đỏ.</li>
    @endforelse
</ul>
@include('operations.pager', ['items' => $events])
@endsection
