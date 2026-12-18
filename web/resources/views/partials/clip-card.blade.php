@php
    $label = $clip->label ?: 'Candidate';
    $range = number_format((float) $clip->start_seconds, 1, ',', '.').'–'.number_format((float) $clip->end_seconds, 1, ',', '.').'s';
    $length = number_format(max(0, (float) $clip->end_seconds - (float) $clip->start_seconds), 1, ',', '.').'s';
    $hot = in_array($label, ['Headshot', 'Head Reaper', 'Double', 'Triple', 'Quadra', 'Kill'], true);
@endphp
<article class="clip-tile">
    <div class="clip-thumb">
        <img src="{{ route('clips.thumb', $clip) }}" alt="Khung hình {{ $label }} {{ $range }}" loading="lazy" decoding="async" onerror="this.remove()">
        <span class="clip-badge {{ $hot ? 'is-hot' : '' }}">{{ mb_strtoupper($label) }}</span>
        <button type="button" class="clip-play" data-play-src="{{ route('clips.file', $clip) }}" aria-label="Xem nhanh {{ $label }} {{ $range }}"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></button>
        <span class="clip-overlay-time">{{ $range }}</span>
    </div>
    <div class="clip-foot">
        <div class="clip-foot-text"><a class="clip-range" href="{{ route('clips.edit', $clip) }}" title="Review: mở editor clip">{{ $range }}</a><small>{{ $length }} · {{ $clip->review_required ? 'Chưa chắc chắn' : 'Đã xác nhận' }}</small></div>
        <button type="button" class="clip-merge" data-merge-add="{{ $clip->id }}" data-merge-label="{{ $videoName }} · {{ $label }} {{ $range }}" aria-pressed="false">＋ Ghép</button>
    </div>
</article>
