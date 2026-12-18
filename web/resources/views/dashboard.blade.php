<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body class="redesign-page">
<header class="site-nav"><a class="site-logo" href="{{ route('dashboard') }}"><span aria-hidden="true">✦</span> TỬ CHIẾN CLIPS</a><nav aria-label="Điều hướng"><a class="nav-active" href="{{ route('projects.index') }}">Quản lý project</a><a href="#cat-nhanh">Cắt nhanh</a><a href="#hang-doi">VOD & clip</a><a href="#highlight">Highlight</a></nav><div class="site-nav-actions"><span class="account-name">{{ auth()->user()->name }}</span><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Đăng xuất</button></form></div></header>
<main class="site-main dashboard-main">
    <section class="dashboard-hero"><div><p class="site-kicker">WORKSPACE / QUẢN LÝ PROJECT</p><h1>Biến VOD thành<br>những pha đáng nhớ.</h1><p>Quản lý project, cắt nhanh VOD và xem lại những khoảnh khắc đáng chú ý.</p></div><a class="site-button site-button-primary" href="{{ route('projects.index') }}">Tạo project</a></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="project-section"><div class="dashboard-heading"><h2>Project highlight của bạn <span class="number-badge">{{ $projects->count() }}</span></h2><a href="{{ route('projects.index') }}">Xem tất cả project ↗</a></div><div class="project-grid">@forelse ($projects->take(6) as $project)<a class="project-tile" href="{{ route('projects.show', $project) }}"><div class="project-art" aria-hidden="true"><span>✦</span><small>PROJECT HIGHLIGHT</small></div><div class="project-info"><strong>{{ $project->name }}</strong><small>Đã tạo {{ $project->created_at->format('d/m/Y') }}</small><span>Mở project ↗</span></div></a>@empty<div class="project-empty"><strong>Chưa có project nào</strong><p>Tạo project để bắt đầu sắp xếp video của bạn.</p><a class="site-button site-button-outline" href="{{ route('projects.index') }}">Tạo project đầu tiên</a></div>@endforelse</div></section>
    <section id="cat-nhanh" class="dashboard-panel upload-panel" aria-labelledby="upload-title"><div><span class="site-kicker">TỰ ĐỘNG CẮT NHANH</span><h2 id="upload-title">Upload VOD để tìm các pha</h2><p>MP4 hoặc MOV · tối đa 2GB · xử lý nền.</p><p>Video được đưa vào thư viện VOD; tính năng đưa video vào project sẽ được bổ sung sau.</p></div><form method="post" action="{{ route('vods.store') }}" enctype="multipart/form-data" class="upload-form">@csrf<label class="file-picker"><span>Chọn video từ máy</span><input type="file" name="vod" accept="video/mp4,video/quicktime,.mp4,.mov" required></label><button class="site-button site-button-primary" type="submit">Cắt video tự động</button></form></section>
    <section class="notice"><strong>Đọc kết quả đúng cách.</strong> Candidate uncertain luôn cần xem lại frame; detector hiện từng bỏ sót biểu tượng ở video1 khoảng 2,4s và 14,4s, nên danh sách này không phải toàn bộ pha hay xác nhận Headshot/1v4.</section>
    <section id="hang-doi" class="library dashboard-library"><div class="dashboard-heading"><h2>Hàng đợi & VOD đã phân tích</h2><span>{{ $videos->count() }} VOD</span></div>
        @forelse ($videos as $video)
        <article class="vod-card"><div class="vod-meta"><div><h3>{{ $video->original_name }}</h3><p>Đăng {{ $video->created_at->format('d/m/Y H:i') }} · {{ $video->event_count ?? '—' }} candidate</p></div><span class="status status-{{ $video->status }}">{{ ['queued'=>'Đang chờ','processing'=>'Đang xử lý','completed'=>'Hoàn thành','no_events'=>'Không có pha quan sát được','error'=>'Lỗi'][$video->status] ?? $video->status }}</span></div>@if ($video->status === 'error')<p class="error-detail">{{ $video->error_message }}</p>@elseif ($video->status === 'no_events')<p class="empty-note">Worker không quan sát được tín hiệu đủ mạnh; không tự bịa clip.</p>@elseif ($video->clips->isNotEmpty())<div class="clip-grid">@foreach ($video->clips as $clip)<a class="clip-card" href="{{ route('clips.edit', $clip) }}"><span class="clip-label">{{ $clip->label ?: 'Candidate' }} · review</span><strong>{{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s</strong><small>Mở editor review ↗</small></a>@endforeach</div>@else<p class="empty-note">{{ $video->status === 'queued' ? 'Đang xếp hàng xử lý…' : 'Worker đang tạo clip…' }}</p>@endif</article>
        @if (in_array($video->status, ['queued', 'processing'], true))
            <p class="field-help" data-progress-url="{{ route('vods.progress', $video) }}" aria-live="polite">Đang chờ thông tin tiến độ…</p>
        @endif
        @if ($video->status === 'error')
            <form method="post" action="{{ route('vods.retry', $video) }}">@csrf<button class="button button-secondary" type="submit">Thử cắt lại</button></form>
            @if ($video->clips->isNotEmpty())<p class="field-help">Các clip từ lần trước vẫn được giữ; lần thử lại có thể tạo thêm clip trùng.</p>@endif
        @endif
        @empty
            <div class="empty-state"><span class="empty-icon">＋</span><h3>Chưa có VOD nào</h3><p>Chọn một video ở trên để bắt đầu.</p></div>
        @endforelse
    </section>
    <section id="highlight" class="highlight-panel" aria-labelledby="highlight-title">
        <div class="section-head"><div><span class="section-kicker">HIGHLIGHT / 2.4</span><h2 id="highlight-title">Ghép nhiều clip</h2></div><span class="count">Giữ thứ tự bạn nhập</span></div>
        <p class="field-help">Chọn từ hai clip của tài khoản này, nhập số thứ tự rồi ghép thành một file mới. Worker ưu tiên bản export đã hoàn thành; clip chưa export dùng bản gốc.</p>
        <form method="post" action="{{ route('highlights.store') }}" class="highlight-form">
            @csrf
            @foreach ($videos as $video)
                @foreach ($video->clips as $clip)
                    <label class="highlight-choice"><input type="checkbox" name="clip_ids[]" value="{{ $clip->id }}"><span>{{ $video->original_name }} · {{ $clip->label ?: 'Candidate' }} · {{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s</span><input type="number" name="order[{{ $clip->id }}]" min="1" max="20" value="{{ $loop->parent->index + $loop->index + 1 }}" aria-label="Thứ tự clip {{ $clip->id }}"></label>
                @endforeach
            @endforeach
            <button class="button button-primary" type="submit">Ghép highlight ↗</button>
        </form>
        @if ($highlights->isNotEmpty())
            <div class="highlight-results">
                @foreach ($highlights as $highlight)
                    <div class="highlight-result"><span>Highlight #{{ $highlight->id }} · {{ count($highlight->clip_ids ?? []) }} clip</span><span class="status status-{{ $highlight->status }}">{{ ['queued' => 'Đang chờ', 'processing' => 'Đang ghép', 'completed' => 'Hoàn thành', 'error' => 'Lỗi'][$highlight->status] ?? $highlight->status }}</span>@if ($highlight->status === 'completed')<a class="text-button" href="{{ route('highlights.file', $highlight) }}">Tải highlight ↗</a>@elseif ($highlight->status === 'error')<small class="error-detail">{{ $highlight->error_message }}</small>@endif</div>
                @endforeach
            </div>
        @endif
    </section>
</main>
<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
function videoTime(value){const seconds=Math.max(0,Math.floor(Number(value)||0));return `${Math.floor(seconds/60)}:${String(seconds%60).padStart(2,'0')}`;}
async function updateProgress(element){
    try {
        const response=await fetch(element.dataset.progressUrl,{headers:{'Accept':'application/json'},cache:'no-store'});
        if(!response.ok)throw new Error('unavailable');
        const data=await response.json();
        if(!['queued','processing'].includes(data.status)){element.textContent='Đã cập nhật trạng thái; tải lại trang để xem kết quả.';return;}
        if(data.status==='queued'){element.textContent='Đang chờ worker.';}
        else if(!data.progress){element.textContent='Worker chưa gửi thông tin tiến độ (có thể job bắt đầu từ phiên bản cũ).';}
        else {
            const p=data.progress;
            if(p.stage==='audio')element.textContent='Đang đọc audio; chưa bắt đầu quét hình.';
            else if(p.stage==='scan'){
                const total=Number(p.total_seconds)>0?` / khoảng ${videoTime(p.total_seconds)}`:'';
                const speed=Number(p.elapsed_seconds)>0?` · tốc độ trung bình ${(Number(p.scanned_seconds)/Number(p.elapsed_seconds)).toFixed(2)}×`:'';
                element.textContent=`Đã quét ${videoTime(p.scanned_seconds)}${total} video · đã chạy ${videoTime(p.elapsed_seconds)}${speed} · đọc audio ${videoTime(p.audio_seconds)} · quét ${videoTime(p.scan_seconds)} · OCR cộng dồn ${videoTime(p.ocr_seconds)} (${p.ocr_calls||0} lượt, ${p.workers||1} tiến trình song song). Thời lượng nguồn là ước tính; tốc độ tính cả thời gian đọc audio; OCR cộng dồn các tiến trình nên có thể lớn hơn thời gian quét.`;
            } else if(p.stage==='confirm')element.textContent=`Đang xác minh candidate ${p.candidates_done||0}/${p.candidates_total||0} · đã chạy ${videoTime(p.elapsed_seconds)} · đọc audio ${videoTime(p.audio_seconds)} · quét ${videoTime(p.scan_seconds)} · OCR cộng dồn ${videoTime(p.ocr_seconds)}.`;
            else if(p.stage==='cut')element.textContent='Đã quét xong; đang cắt clip.';
            else element.textContent='Worker đang chuẩn bị video.';
        }
    } catch (_) { element.textContent='Chưa lấy được tiến độ; trạng thái xử lý không thay đổi.'; }
    setTimeout(()=>updateProgress(element),5000);
}
document.querySelectorAll('[data-progress-url]').forEach(updateProgress);
</script>
</body>
</html>
