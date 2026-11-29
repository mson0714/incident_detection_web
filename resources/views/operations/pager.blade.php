@if ($items->hasPages())
    <nav class="ops-pages" aria-label="Phân trang">
        @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">← Trang trước</a>@endif
        <span>Trang {{ $items->currentPage() }}</span>
        @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Trang sau →</a>@endif
    </nav>
@endif
