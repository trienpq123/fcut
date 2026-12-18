<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editor review · {{ $clip->label ?: 'Candidate' }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body>
<header class="topbar"><a class="wordmark" href="{{ route('dashboard') }}">TỬ CHIẾN <span>CLIPS</span></a><div class="top-actions"><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><a class="text-button" href="{{ route('dashboard') }}">← Về thư viện</a></div></header>
<main class="workspace editor-page">
    <section class="editor-heading"><div><span class="eyebrow">EDITOR / REVIEW</span><h1>{{ $clip->label ?: 'Candidate' }}</h1><p>Clip {{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s · các tùy chọn chỉ lưu JSON review, chưa render/export.</p></div></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="editor-layout">
        <div class="preview-shell">
            <div class="preview-stage" data-color="{{ $settings['color'] ?? 'giat-giat' }}" data-duration="{{ max(0, (float) $clip->end_seconds - (float) $clip->start_seconds) }}">
                <video id="clip-preview" class="preview-video" controls preload="metadata" src="{{ route('clips.file', $clip) }}"></video>
                <p id="preview-caption" class="preview-caption">{{ $settings['caption'] ?? '' }}</p>
            </div>
            <p class="preview-note">Preview dùng clip thật và playback local. Caption/màu/slow-mo phản hồi trên preview; chưa ghép nhạc hoặc tạo file mới.</p>
        </div>
        <form method="post" action="{{ route('clips.update', $clip) }}" class="editor-form">
            @csrf @method('PUT')
            <label>Caption tiếng Việt <textarea name="caption" rows="3" maxlength="72" data-caption placeholder="Nhập caption nếu cần">{{ old('caption', $settings['caption'] ?? '') }}</textarea></label>
            <label>Bố cục khi export
                <select name="layout">
                    <option value="original" @selected(old('layout', $settings['layout'] ?? 'original') === 'original')>Giữ nguyên clip</option>
                    <option value="blur_16x9" @selected(old('layout', $settings['layout'] ?? 'original') === 'blur_16x9')>Bỏ viền 16:9, nền mờ – giữ toàn khung</option>
                    <option value="large_16x9" @selected(old('layout', $settings['layout'] ?? 'original') === 'large_16x9')>Bỏ viền 16:9, gameplay lớn hơn – cắt hai mép</option>
                </select>
            </label>
            <p class="field-help">Hai lựa chọn bỏ viền chỉ dùng cho clip ngang 16:9 đã được đệm đen ở giữa bởi bước cắt; không dùng với video dọc thật hoặc nguồn tỷ lệ khác. Bản lớn cắt hai mép nên có thể mất HUD/kill feed. Preview vẫn hiện clip gốc; xem bản export để kiểm tra.</p>
            <div class="form-grid">
                <label>Màu hiển thị
                    <select name="color" data-color-select>
                        <option value="giat-giat" @selected(old('color', $settings['color'] ?? 'giat-giat') === 'giat-giat')>Giật Giật</option>
                        <option value="cinematic" @selected(old('color', $settings['color'] ?? 'giat-giat') === 'cinematic')>Cinematic</option>
                    </select>
                </label>
                <label>Nhạc
                    <select name="music"><option value="none">Không dùng nhạc (chưa có asset hợp lệ)</option></select>
                </label>
            </div>
            <label class="check-row editor-check"><input type="checkbox" name="slow_mo" value="1" data-slow-mo @checked(old('slow_mo', $settings['slow_mo'] ?? false))> Preview slow-mo 0,8× (bảo thủ, chưa có FPS nguồn)</label>
            <div class="trim-panel">
                <div class="trim-heading"><span>Trim khoảng preview</span><output data-trim-output>0,0–{{ number_format($settings['trim_end'] ?? max(0, (float) $clip->end_seconds - (float) $clip->start_seconds), 1, ',', '') }}s</output></div>
                <label class="range-label">Kéo đầu clip<input type="range" min="0" max="{{ max(0, (float) $clip->end_seconds - (float) $clip->start_seconds) }}" step="0.1" data-trim-start-range value="{{ old('trim_start', $settings['trim_start'] ?? 0) }}"></label>
                <label class="range-label">Kéo cuối clip<input type="range" min="0" max="{{ max(0, (float) $clip->end_seconds - (float) $clip->start_seconds) }}" step="0.1" data-trim-end-range value="{{ old('trim_end', $settings['trim_end'] ?? max(0, (float) $clip->end_seconds - (float) $clip->start_seconds)) }}"></label>
                <div class="form-grid">
                    <label>Trim đầu (giây)<input type="number" name="trim_start" min="0" step="0.1" required data-trim-start value="{{ old('trim_start', $settings['trim_start'] ?? 0) }}"></label>
                    <label>Trim cuối (giây)<input type="number" name="trim_end" min="0" step="0.1" data-trim-end value="{{ old('trim_end', $settings['trim_end'] ?? '') }}" placeholder="Hết clip"></label>
                </div>
            </div>
            <p class="field-help">Mốc trim tính từ đầu clip, không phải timestamp VOD. Range và số đồng bộ theo duration metadata thật; nếu chưa tải metadata, dùng duration manifest làm gợi ý.</p>
            <button class="button button-primary" type="submit">Lưu tùy chọn review</button>
        </form>
    </section>
    <section class="export-panel" aria-labelledby="export-title">
        <div><span class="section-kicker">EXPORT / 01</span><h2 id="export-title">Render bản đã chỉnh</h2><p>Worker dùng JSON hiện tại, tạo file H.264 1080×1920 mới và giữ clip nguồn.</p></div>
        @if ($clip->export_status === 'completed')
            <a class="button button-secondary" href="{{ route('clips.export.file', $clip) }}">Tải file export ↗</a>
            <form method="post" action="{{ route('clips.export', $clip) }}">@csrf<button class="button button-primary" type="submit">Export lại với tùy chọn đã lưu</button></form>
        @elseif (in_array($clip->export_status, ['queued', 'processing'], true))
            <span class="status status-processing">{{ $clip->export_status === 'queued' ? 'Đang chờ export' : 'Đang render' }}</span>
        @elseif ($clip->export_status === 'error')
            <p class="error-detail">Export lỗi: {{ $clip->export_error }}</p>
        @else
            <form method="post" action="{{ route('clips.export', $clip) }}">@csrf<button class="button button-primary" type="submit">Export clip</button></form>
        @endif
    </section>
</main>
<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
const video=document.querySelector('#clip-preview'), stage=document.querySelector('.preview-stage'), caption=document.querySelector('[data-caption]'), captionPreview=document.querySelector('#preview-caption'), color=document.querySelector('[data-color-select]'), slow=document.querySelector('[data-slow-mo]'), trimStart=document.querySelector('[data-trim-start]'), trimEnd=document.querySelector('[data-trim-end]'), trimStartRange=document.querySelector('[data-trim-start-range]'), trimEndRange=document.querySelector('[data-trim-end-range]'), trimOutput=document.querySelector('[data-trim-output]');
let actualDuration=Number(stage.dataset.duration||0);
function effectiveEnd(){return trimEnd.value===''?actualDuration:Number(trimEnd.value);}
function syncTrim(changed){const duration=Math.max(actualDuration,.1);let start=Math.max(0,Math.min(duration,Number(trimStart.value||0))),end=Math.max(0,Math.min(duration,effectiveEnd()||duration));if(end<=start){if(changed==='start'){start=Math.max(0,Math.min(start,duration-.1));end=Math.min(duration,start+.1);}else{end=Math.max(.1,Math.min(duration,end));start=Math.max(0,end-.1);}}trimStart.value=start.toFixed(1);trimStartRange.value=start;trimEndRange.value=end;if(trimEnd.value!=='')trimEnd.value=end.toFixed(1);trimStartRange.max=duration;trimEndRange.max=duration;trimOutput.value=`${start.toFixed(1)}–${end.toFixed(1)}s`;if(video.currentTime<start)video.currentTime=start;if(video.currentTime>end){video.pause();video.currentTime=end;}}
function syncPreview(){stage.dataset.color=color.value;captionPreview.textContent=caption.value;video.playbackRate=slow.checked?.8:1;syncTrim();}
caption.addEventListener('input',syncPreview);color.addEventListener('change',syncPreview);slow.addEventListener('change',syncPreview);
trimStartRange.addEventListener('input',()=>{trimStart.value=trimStartRange.value;syncTrim('start');});trimEndRange.addEventListener('input',()=>{trimEnd.value=trimEndRange.value;syncTrim('end');});trimStart.addEventListener('input',()=>syncTrim('start'));trimEnd.addEventListener('input',()=>syncTrim('end'));
video.addEventListener('loadedmetadata',()=>{actualDuration=video.duration;trimStart.max=actualDuration.toFixed(1);trimEnd.max=actualDuration.toFixed(1);trimStartRange.max=actualDuration.toFixed(1);trimEndRange.max=actualDuration.toFixed(1);syncTrim();});
video.addEventListener('play',()=>{const start=Number(trimStart.value||0),end=effectiveEnd();if(video.currentTime<start||video.currentTime>=end)video.currentTime=start;});
video.addEventListener('timeupdate',()=>{const end=effectiveEnd();if(end>0&&video.currentTime>=end){video.pause();video.currentTime=end;}});video.addEventListener('seeked',()=>{const start=Number(trimStart.value||0),end=effectiveEnd();if(video.currentTime<start)video.currentTime=start;if(video.currentTime>end){video.pause();video.currentTime=end;}});syncPreview();
</script>
</body>
</html>
