@php($chipLabel = $clip->label ?: 'Candidate')
<a class="clip-chip {{ in_array($chipLabel, ['Headshot', 'Head Reaper', 'Double', 'Triple', 'Quadra', 'Kill'], true) ? 'clip-chip-hot' : '' }}" href="{{ route('clips.edit', $clip) }}" title="Mở editor review"><span>{{ $chipLabel }}</span><strong>{{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s</strong></a>
