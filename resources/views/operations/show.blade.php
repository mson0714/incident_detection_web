@extends('operations.layout')
@section('title', 'Xác minh cảnh báo')
@section('content')
<a href="{{ route('ops.events') }}">← Danh sách cảnh báo</a>
<header class="ops-heading"><div><p class="ops-kicker">{{ ['no_helmet' => 'NO HELMET AI', 'traffic_accident' => 'ACCIDENT AI', 'flood' => 'FLOOD AI'][$event->event_type] ?? 'RED LIGHT AI' }} / XÁC MINH</p><h1>{{ $event->camera }}</h1>
    <code>{{ $event->worker_event_id }}</code></div>
    <span class="ops-status" data-state="{{ $event->status }}">{{ \App\Models\TrafficEvent::STATUSES[$event->status] }}</span>
</header>
<div class="ops-grid">
    <section class="ops-panel"><h2>Ảnh bằng chứng</h2>
        @if ($hasEvidence)
            <a href="{{ route('ops.evidence', $event) }}" target="_blank" rel="noopener"><img class="ops-photo" src="{{ route('ops.evidence', $event) }}" alt="{{ ['no_helmet' => 'Ảnh đã đánh dấu vùng đầu cần xác minh.', 'traffic_accident' => 'Khung hình tại thời điểm model xác nhận tai nạn.', 'flood' => 'Khung hình lúc model xác nhận nghi vấn ngập.'][$event->event_type] ?? 'Ảnh phương tiện tại vạch dừng, hướng '.$event->approach.'.' }} Mở ảnh gốc."></a>
        @else <p class="ops-empty" role="status">Ảnh bằng chứng hiện không khả dụng; thông tin và lịch sử của sự kiện vẫn được giữ.</p> @endif
        <dl class="ops-facts">
            <div><dt>Nguồn</dt><dd>{{ $event->sourceLabel() }} · {{ $event->camera }}</dd></div>
            @if ($event->event_type === 'no_helmet')
                <div><dt>Loại ứng viên</dt><dd>Vùng đầu được model phân loại không đội mũ</dd></div>
                <div><dt>Độ tin cậy</dt><dd>{{ round($event->vehicle_confidence * 100) }}% cho vùng đầu; không phải accuracy toàn model</dd></div>
                @if ($event->source_kind === 'live')
                    <div><dt>Cách xác nhận</dt><dd>Camera trực tiếp; vùng đầu đã qua kiểm tra lại và được thấy ở {{ $event->helmetRun?->report['detections'][0]['hits'] ?? 2 }}/{{ $event->helmetRun?->report['detections'][0]['window'] ?? 3 }} khung liền nhau (configs/live.yaml)</dd></div>
                    <div><dt>Giới hạn</dt><dd>Model chưa xác định người đang đi xe máy hoặc đủ căn cứ vi phạm</dd></div>
                @else
                    <div><dt>Giới hạn</dt><dd>Ảnh đơn; model chưa xác định người đang đi xe máy hoặc đủ căn cứ vi phạm</dd></div>
                @endif
            @elseif ($event->event_type === 'traffic_accident')
                <div><dt>Thời điểm xác nhận</dt><dd>Giây {{ number_format($event->video_time_ms / 1000, 1, ',', '.') }} (lần nghi ngờ đầu: {{ number_format($event->detail['timestamp_start'] ?? 0, 1, ',', '.') }} giây)</dd></div>
                <div><dt>Độ tin cậy mô hình</dt><dd>{{ round($event->vehicle_confidence * 100) }}% ở vùng nghi vấn; không phải accuracy toàn model</dd></div>
                <div><dt>Vùng nghi vấn</dt><dd>@isset($event->detail['bbox']) ({{ round($event->detail['bbox']['x1']) }}, {{ round($event->detail['bbox']['y1']) }}) – ({{ round($event->detail['bbox']['x2']) }}, {{ round($event->detail['bbox']['y2']) }}) px @else Chưa có @endisset</dd></div>
            @elseif ($event->event_type === 'flood')
                @php($rule = $event->detail['rule'] ?? [])
                <div><dt>Thời điểm xác nhận</dt><dd>Giây {{ number_format($event->video_time_ms / 1000, 0, ',', '.') }} từ lúc mở camera (khung ngập đầu tiên: giây {{ number_format($event->detail['timestamp_start'] ?? 0, 0, ',', '.') }})</dd></div>
                <div><dt>P(ngập) cao nhất</dt><dd>{{ round($event->vehicle_confidence * 100) }}%; xác suất CLIP trên cả khung hình, không phải accuracy toàn model</dd></div>
                <div><dt>Cách xác nhận</dt><dd>{{ $rule['open_k'] ?? '?' }}/{{ $rule['open_n'] ?? '?' }} lần chấm liên tiếp (mỗi {{ isset($rule['every_sec']) ? number_format($rule['every_sec'], 0) : '?' }} giây) có P(ngập) ≥ {{ isset($rule['threshold']) ? round($rule['threshold'] * 100) : '?' }}%@if (! empty($rule['recent_p'])): {{ collect($rule['recent_p'])->map(fn ($p) => round($p * 100).'%')->join(' · ') }}@endif</dd></div>
                <div><dt>Giới hạn</dt><dd>Model {{ $rule['model'] ?? 'CLIP' }} zero-shot, không huấn luyện thêm; dễ nhầm đường ướt, mặt nước sông hồ và khung tối ban đêm. Không đo độ sâu.</dd></div>
            @else
                @if ($event->source_kind === 'live')
                    <div><dt>Thời điểm</dt><dd>Giây {{ number_format($event->video_time_ms / 1000, 1, ',', '.') }} từ lúc mở camera trực tiếp</dd></div>
                @else
                    <div><dt>Trong clip</dt><dd>{{ number_format($event->video_time_ms / 1000, 2, ',', '.') }} giây từ đầu clip</dd></div>
                @endif
                <div><dt>Hướng / pha đèn</dt><dd>{{ $event->approach }} · Đỏ</dd></div>
                <div><dt>Phương tiện</dt><dd>{{ $event->vehicle_class }} · độ tin cậy nhận diện xe {{ round($event->vehicle_confidence * 100) }}%</dd></div>
            @endif
            @if ($event->created_at)
                <div><dt>Tiếp nhận hồ sơ</dt><dd><time datetime="{{ $event->created_at->toAtomString() }}">{{ $event->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} (VN)</time></dd></div>
            @endif
            <div><dt>Mã hồ sơ</dt><dd><code>{{ $event->id }}</code></dd></div>
        </dl>
        <p class="ops-hint">{{ ['no_helmet' => 'Không suy ra người đi xe máy, loại mũ, cài quai hoặc biển số từ kết quả này.', 'flood' => 'Model chỉ báo nghi vấn ngập trên cả khung hình; cần người xem camera để xác nhận nước có trên mặt đường và mức ảnh hưởng lưu thông.', 'traffic_accident' => 'Model chỉ báo nghi vấn có tai nạn; cần người xem lại video trước khi xác nhận. Thời gian tính từ lúc bắt đầu phát hiện trên camera (hoặc từ đầu video), không phải giờ ghi hình thực.'][$event->event_type] ?? 'Không có giờ ghi hình thực. Thời gian nhận diện trong video không phải thời điểm máy chủ tiếp nhận.' }} Đây không phải biên bản xử phạt.</p>
    </section>
    <section class="ops-panel"><h2>Kết quả xác minh</h2>
        @if ($event->status === 'suspected')
        <form method="post" action="{{ route('ops.review', $event) }}" class="ops-stack">@csrf
            <label for="review-note">Lý do hoặc nhận xét</label>
            <textarea id="review-note" name="note" data-max-length="1000" data-max-label="Lý do hoặc nhận xét" rows="3" placeholder="Bắt buộc nếu báo nhầm">{{ old('_action') === 'review' ? old('note') : '' }}</textarea>
            <input type="hidden" name="_action" value="review">
            <div class="ops-buttons"><button class="ops-primary" name="status" value="confirmed">Xác nhận cảnh báo</button><button name="status" value="false_positive">Báo nhầm</button></div>
        </form>
        @else <p>Đã lưu quyết định. Xem người thực hiện và lý do trong nhật ký.</p> @endif
        <h2 class="ops-subheading">Nhật ký xử lý</h2>
        <form method="post" action="{{ route('ops.note', $event) }}" class="ops-stack">@csrf
            <label for="note">Thêm ghi chú</label>
            <textarea id="note" name="note" required data-max-length="1000" data-max-label="Ghi chú" rows="2">{{ old('_action') === 'note' ? old('note') : '' }}</textarea>
            <input type="hidden" name="_action" value="note"><button>Lưu ghi chú</button>
        </form>
        <ol class="ops-history">@forelse ($actions as $action)
            <li><strong>{{ $action->actor->name }}</strong> · <time datetime="{{ $action->created_at->toAtomString() }}">{{ $action->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} (VN)</time>
                <div>{{ $action->to_status ? \App\Models\TrafficEvent::STATUSES[$action->from_status].' → '.\App\Models\TrafficEvent::STATUSES[$action->to_status] : 'Thêm ghi chú' }}</div>
                @if ($action->note !== null)<p>{{ $action->note }}</p>@endif
            </li>
        @empty<li>Chưa có thao tác của người vận hành.</li>@endforelse</ol>
        @include('operations.pager', ['items' => $actions])
        @can('admin')
            <h2 class="ops-subheading">Quản trị</h2>
            <form method="post" action="{{ route('ops.destroy', $event) }}" class="ops-stack" onsubmit="return confirm('Xóa vĩnh viễn hồ sơ này cùng nhật ký xác minh? Không thể hoàn tác.')">@csrf @method('DELETE')
                <p class="ops-hint">Xóa hồ sơ, nhật ký xử lý và ảnh bằng chứng riêng của sự kiện. Chỉ tài khoản quản trị thấy nút này.</p>
                <button>Xóa hồ sơ</button>
            </form>
        @endcan
    </section>
</div>
@endsection
