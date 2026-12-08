@extends('operations.layout')
@section('title', 'Xác minh cảnh báo')
@section('content')
<a href="{{ route('ops.events') }}">← Danh sách cảnh báo</a>
<header class="ops-heading"><div><p class="ops-kicker">{{ $event->event_type === 'no_helmet' ? 'NO HELMET AI' : 'RED LIGHT AI' }} / XÁC MINH</p><h1>{{ $event->camera }}</h1>
    <code>{{ $event->worker_event_id }}</code></div>
    <span class="ops-status" data-state="{{ $event->status }}">{{ \App\Models\TrafficEvent::STATUSES[$event->status] }}</span>
</header>
<div class="ops-grid">
    <section class="ops-panel"><h2>Ảnh bằng chứng</h2>
        @if ($hasEvidence)
            <a href="{{ route('ops.evidence', $event) }}" target="_blank" rel="noopener"><img class="ops-photo" src="{{ route('ops.evidence', $event) }}" alt="{{ $event->event_type === 'no_helmet' ? 'Ảnh đã đánh dấu vùng đầu cần xác minh.' : 'Ảnh phương tiện tại vạch dừng, hướng '.$event->approach.'.' }} Mở ảnh gốc."></a>
        @else <p class="ops-empty" role="status">Ảnh bằng chứng hiện không khả dụng; thông tin và lịch sử của sự kiện vẫn được giữ.</p> @endif
        <dl class="ops-facts">
            <div><dt>Nguồn</dt><dd>{{ $event->sourceLabel() }} · {{ $event->camera }}</dd></div>
            @if ($event->event_type === 'no_helmet')
                <div><dt>Loại ứng viên</dt><dd>Vùng đầu được model phân loại không đội mũ</dd></div>
                <div><dt>Độ tin cậy</dt><dd>{{ round($event->vehicle_confidence * 100) }}% cho vùng đầu; không phải accuracy toàn model</dd></div>
                <div><dt>Giới hạn</dt><dd>Ảnh đơn; model chưa xác định người đang đi xe máy hoặc đủ căn cứ vi phạm</dd></div>
            @else
                <div><dt>Trong clip</dt><dd>{{ number_format($event->video_time_ms / 1000, 2, ',', '.') }} giây từ đầu clip</dd></div>
                <div><dt>Hướng / pha đèn</dt><dd>{{ $event->approach }} · Đỏ</dd></div>
                <div><dt>Phương tiện</dt><dd>{{ $event->vehicle_class }} · độ tin cậy nhận diện xe {{ round($event->vehicle_confidence * 100) }}%</dd></div>
            @endif
            <div><dt>Mã hồ sơ</dt><dd><code>{{ $event->id }}</code></dd></div>
        </dl>
        <p class="ops-hint">{{ $event->event_type === 'no_helmet' ? 'Không suy ra người đi xe máy, loại mũ, cài quai hoặc biển số từ kết quả này.' : 'Không có giờ ghi hình thực. Thời gian nhận diện trong video không phải thời điểm máy chủ tiếp nhận.' }} Đây không phải biên bản xử phạt.</p>
    </section>
    <section class="ops-panel"><h2>Kết quả xác minh</h2>
        @if ($event->status === 'suspected')
        <form method="post" action="{{ route('ops.review', $event) }}" class="ops-stack">@csrf
            <label for="review-note">Lý do hoặc nhận xét</label>
            <textarea id="review-note" name="note" maxlength="1000" rows="3" placeholder="Bắt buộc nếu báo nhầm">{{ old('_action') === 'review' ? old('note') : '' }}</textarea>
            <input type="hidden" name="_action" value="review">
            <div class="ops-buttons"><button class="ops-primary" name="status" value="confirmed">Xác nhận cảnh báo</button><button name="status" value="false_positive">Báo nhầm</button></div>
        </form>
        @else <p>Đã lưu quyết định. Xem người thực hiện và lý do trong nhật ký.</p> @endif
        <h2 class="ops-subheading">Nhật ký xử lý</h2>
        <form method="post" action="{{ route('ops.note', $event) }}" class="ops-stack">@csrf
            <label for="note">Thêm ghi chú</label>
            <textarea id="note" name="note" required maxlength="1000" rows="2">{{ old('_action') === 'note' ? old('note') : '' }}</textarea>
            <input type="hidden" name="_action" value="note"><button>Lưu ghi chú</button>
        </form>
        <ol class="ops-history">@forelse ($actions as $action)
            <li><strong>{{ $action->actor->name }}</strong> · <time datetime="{{ $action->created_at->toAtomString() }}">{{ $action->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} (VN)</time>
                <div>{{ $action->to_status ? \App\Models\TrafficEvent::STATUSES[$action->from_status].' → '.\App\Models\TrafficEvent::STATUSES[$action->to_status] : 'Thêm ghi chú' }}</div>
                @if ($action->note !== null)<p>{{ $action->note }}</p>@endif
            </li>
        @empty<li>Chưa có thao tác của người vận hành.</li>@endforelse</ol>
        @include('operations.pager', ['items' => $actions])
    </section>
</div>
@endsection
