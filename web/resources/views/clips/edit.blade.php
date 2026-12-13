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
            <div class="preview-stage" data-color="{{ $settings['color'] ?? 'giat-giat' }}">
                <video id="clip-preview" class="preview-video" controls preload="metadata" src="{{ route('clips.file', $clip) }}"></video>
                <p id="preview-caption" class="preview-caption">{{ $settings['caption'] ?? '' }}</p>
            </div>
            <p class="preview-note">Preview dùng clip thật và playback local. Caption/màu/slow-mo phản hồi trên preview; chưa ghép nhạc hoặc tạo file mới.</p>
        </div>
        <form method="post" action="{{ route('clips.update', $clip) }}" class="editor-form">
            @csrf @method('PUT')
            <label>Caption tiếng Việt <textarea name="caption" rows="3" maxlength="160" data-caption placeholder="Nhập caption nếu cần">{{ old('caption', $settings['caption'] ?? '') }}</textarea></label>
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
            <label class="check-row editor-check"><input type="checkbox" name="slow_mo" value="1" data-slow-mo @checked(old('slow_mo', $settings['slow_mo'] ?? false))> Preview slow-mo 0.5×</label>
            <div class="form-grid">
                <label>Trim đầu (giây)<input type="number" name="trim_start" min="0" step="0.1" required data-trim-start value="{{ old('trim_start', $settings['trim_start'] ?? 0) }}"></label>
                <label>Trim cuối (giây)<input type="number" name="trim_end" min="0" step="0.1" data-trim-end value="{{ old('trim_end', $settings['trim_end'] ?? '') }}" placeholder="Hết clip"></label>
            </div>
            <p class="field-help">Mốc trim tính từ đầu clip, không phải timestamp VOD. Giới hạn theo thời lượng clip thực khi submit.</p>
            <button class="button button-primary" type="submit">Lưu tùy chọn review</button>
        </form>
    </section>
</main>
<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
const video=document.querySelector('#clip-preview'), stage=document.querySelector('.preview-stage'), caption=document.querySelector('[data-caption]'), captionPreview=document.querySelector('#preview-caption'), color=document.querySelector('[data-color-select]'), slow=document.querySelector('[data-slow-mo]'), trimStart=document.querySelector('[data-trim-start]'), trimEnd=document.querySelector('[data-trim-end]');
function syncPreview(){stage.dataset.color=color.value;captionPreview.textContent=caption.value;video.playbackRate=slow.checked?.5:1;}
caption.addEventListener('input',syncPreview);color.addEventListener('change',syncPreview);slow.addEventListener('change',syncPreview);
video.addEventListener('loadedmetadata',()=>{trimStart.max=video.duration.toFixed(1);trimEnd.max=video.duration.toFixed(1);});
video.addEventListener('play',()=>{const start=Number(trimStart.value||0);if(video.currentTime<start)video.currentTime=start;});
video.addEventListener('timeupdate',()=>{const end=Number(trimEnd.value);if(end>0&&video.currentTime>=end){video.pause();video.currentTime=end;}});syncPreview();
</script>
</body>
</html>
