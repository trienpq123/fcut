@php
    $statusLabel = ['queued' => 'Đang chờ', 'processing' => 'Đang xử lý', 'completed' => 'Hoàn thành', 'no_events' => 'Không có pha', 'error' => 'Lỗi'][$video->status] ?? $video->status;
    $busy = in_array($video->status, ['queued', 'processing'], true);
    $icons = [
        'completed' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 12.5l2.5 2.5 4.5-5"/>',
        'processing' => '<path d="M20 12a8 8 0 0 1-14.6 4.5M4 12a8 8 0 0 1 14.6-4.5"/><path d="M18.6 3.5v4h-4M5.4 20.5v-4h4"/>',
        'queued' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
        'error' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
        'no_events' => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
    ];
    $subtitle = match ($video->status) {
        'completed' => $video->clips->count().' clip đề xuất',
        'no_events' => 'không quan sát được pha đủ tín hiệu, không tự bịa clip',
        'queued' => 'đang chờ worker',
        default => 'đang chờ thông tin tiến độ',
    };
@endphp
<article class="vod-card vod-{{ $video->status }}">
    <div class="vod-meta">
        <span class="vod-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$video->status] ?? $icons['queued'] !!}</svg></span>
        <div class="vod-title">
            <h3>{{ $video->original_name }}</h3>
            @if ($video->status === 'error')
                <p class="vod-sub vod-sub-error" title="{{ $video->error_message }}">{{ $video->error_message ?: 'Xử lý thất bại.' }}</p>
            @else
                <p class="vod-sub">{{ $video->created_at->format('d/m/Y H:i') }} · <span @if ($busy) data-progress-text @endif>{{ $subtitle }}</span></p>
            @endif
        </div>
        <div class="vod-actions">
            <span class="status-pill status-pill-{{ $video->status }}" @if ($busy) data-progress-label @endif>{{ $statusLabel }}</span>
            @if ($video->status === 'completed' && $video->clips->isNotEmpty())
                <a class="vod-action" href="{{ $editorUrl }}">Chọn timeline <span aria-hidden="true">↗</span></a>
            @elseif ($video->status === 'error')
                <form method="post" action="{{ route('vods.retry', $video) }}">@csrf<button class="vod-action vod-action-outline" type="submit"><span aria-hidden="true">⟳</span> Thử lại</button></form>
            @endif
        </div>
    </div>
    @if ($busy)
        <div class="progress-track" aria-hidden="true"><span data-progress-bar></span></div>
        <span hidden data-progress-url="{{ route('vods.progress', $video) }}"></span>
    @endif
    @if ($video->clips->isNotEmpty())
        <p class="clip-hint">Candidate cần review — bấm <b>▶</b> để xem nhanh, bấm mốc thời gian để <b>Review</b>, bấm <b>＋ Ghép</b> để đưa vào highlight.</p>
        <div class="clip-tiles">@foreach ($video->clips->take(8) as $clip)@include('partials.clip-card', ['clip' => $clip, 'videoName' => $video->original_name])@endforeach</div>
        @if ($video->clips->count() > 8)
            <details class="clip-more"><summary>Xem thêm {{ $video->clips->count() - 8 }} clip</summary><div class="clip-tiles">@foreach ($video->clips->slice(8) as $clip)@include('partials.clip-card', ['clip' => $clip, 'videoName' => $video->original_name])@endforeach</div></details>
        @endif
        @if ($video->status === 'error')<p class="field-help">Các clip từ lần trước vẫn được giữ; lần thử lại có thể tạo thêm clip trùng.</p>@endif
    @endif
</article>
