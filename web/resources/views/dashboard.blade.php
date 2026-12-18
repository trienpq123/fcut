<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body class="redesign-page">
<header class="site-nav"><a class="site-logo" href="{{ route('dashboard') }}"><span aria-hidden="true">✦</span> TỬ CHIẾN CLIPS</a>@php($busyVideos = $videos->whereIn('status', ['queued', 'processing'])->count())<nav aria-label="Điều hướng"><a class="nav-active" href="{{ route('projects.index') }}"><span aria-hidden="true">▣</span> Quản lý project</a><a href="#cat-nhanh"><span aria-hidden="true">✂</span> Studio cắt nhanh</a><a href="#hang-doi"><span aria-hidden="true">▤</span> VOD & clip</a><a href="#highlight"><span aria-hidden="true">⇪</span> Ghép & xuất</a></nav><div class="site-nav-actions"><span class="queue-pill {{ $busyVideos ? 'queue-pill-busy' : '' }}" title="Theo các VOD của tài khoản này">{{ $busyVideos ? 'Hàng đợi: '.$busyVideos.' VOD đang xử lý' : 'Hàng đợi: trống' }}</span><span class="account-name">{{ auth()->user()->name }}</span><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Đăng xuất</button></form></div></header>
<main class="site-main dashboard-main">
    <section class="dashboard-hero"><div><p class="site-kicker">WORKSPACE / QUẢN LÝ PROJECT</p><h1>Biến VOD thành<br>những pha đáng nhớ.</h1><p>Quản lý project, cắt nhanh VOD và xem lại những khoảnh khắc đáng chú ý.</p></div><a class="site-button site-button-primary" href="{{ route('projects.index') }}">Tạo project</a></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="project-section"><div class="dashboard-heading"><h2>Project highlight của bạn <span class="number-badge">{{ $projects->count() }}</span></h2><div class="dashboard-heading-actions">@if ($projects->isNotEmpty())<input class="project-search" type="search" placeholder="Tìm tên project…" aria-label="Tìm tên project" data-project-search>@endif<a href="{{ route('projects.index') }}">Xem tất cả project ↗</a></div></div><div class="project-grid" data-project-grid>@forelse ($projects as $project)<a class="project-tile" href="{{ route('projects.show', $project) }}" data-project-name="{{ mb_strtolower($project->name) }}" @if ($loop->index >= 6) hidden @endif><div class="project-art" aria-hidden="true"><span>✦</span><small>PROJECT HIGHLIGHT</small></div><div class="project-info"><strong>{{ $project->name }}</strong><small>Đã tạo {{ $project->created_at->format('d/m/Y') }}</small><span>Mở project ↗</span></div></a>@empty<div class="project-empty"><strong>Chưa có project nào</strong><p>Tạo project để bắt đầu sắp xếp video của bạn.</p><a class="site-button site-button-outline" href="{{ route('projects.index') }}">Tạo project đầu tiên</a></div>@endforelse</div><p class="project-empty-search" data-project-empty hidden>Không tìm thấy project phù hợp.</p></section>
    <section id="cat-nhanh" class="dashboard-panel upload-panel" aria-labelledby="upload-title"><div><span class="site-kicker">TỰ ĐỘNG CẮT NHANH</span><h2 id="upload-title">Upload VOD để tìm các pha</h2><p>MP4 hoặc MOV · tối đa 2GB · xử lý nền.</p><p>Video được đưa vào thư viện VOD; tính năng đưa video vào project sẽ được bổ sung sau.</p></div><form method="post" action="{{ route('vods.store') }}" enctype="multipart/form-data" class="upload-form">@csrf<label class="file-picker"><span>Chọn video từ máy</span><input type="file" name="vod" accept="video/mp4,video/quicktime,.mp4,.mov" required></label><button class="site-button site-button-primary" type="submit">Cắt video tự động</button></form></section>
    <section class="notice"><strong>Đọc kết quả đúng cách.</strong> Candidate uncertain luôn cần xem lại frame; detector hiện từng bỏ sót biểu tượng ở video1 khoảng 2,4s và 14,4s, nên danh sách này không phải toàn bộ pha hay xác nhận Headshot/1v4.</section>
    @php($editorUrl = $projects->isNotEmpty() ? route('projects.show', $projects->first()) : route('projects.index'))
    <section id="hang-doi" class="library dashboard-library"><div class="dashboard-heading"><h2>Hàng đợi Worker & VOD đã phân tích</h2><span class="queue-count">{{ $videos->count() }} VOD{{ $busyVideos ? ' · '.$busyVideos.' đang xử lý' : '' }}</span></div>
        @forelse ($videos as $video)
            @include('partials.vod-card', ['video' => $video, 'editorUrl' => $editorUrl])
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
function progressPercent(p){
    // Scan is the long stage; confirm and cut fill the rest of the bar.
    if(p.stage==='scan'&&Number(p.total_seconds)>0)return Math.min(80,Math.round(80*Number(p.scanned_seconds)/Number(p.total_seconds)));
    if(p.stage==='confirm')return 80+Math.round(15*(Number(p.candidates_done)||0)/Math.max(1,Number(p.candidates_total)||0));
    if(p.stage==='cut')return 95;
    return null;
}
function progressText(data){
    if(!['queued','processing'].includes(data.status))return ['đã xong — tải lại trang để xem kết quả',''];
    if(data.status==='queued')return ['đang chờ worker',''];
    const p=data.progress;if(!p)return ['đang xử lý (chưa có thông tin tiến độ)',''];
    const detail=`Đã chạy ${videoTime(p.elapsed_seconds)} · đọc audio ${videoTime(p.audio_seconds)} · quét ${videoTime(p.scan_seconds)} · OCR cộng dồn ${videoTime(p.ocr_seconds)} (${p.ocr_calls||0} lượt, ${p.workers||1} tiến trình).`;
    if(p.stage==='audio')return ['đang đọc audio',detail];
    if(p.stage==='scan'){const total=Number(p.total_seconds)>0?` / ${videoTime(p.total_seconds)}`:'';return [`đang quét frame ${videoTime(p.scanned_seconds)}${total}`,detail]}
    if(p.stage==='confirm')return [`đang xác minh ${p.candidates_done||0}/${p.candidates_total||0} pha`,detail];
    if(p.stage==='cut')return ['đang cắt clip',detail];
    return ['đang chuẩn bị video',detail];
}
async function updateProgress(element){
    const card=element.closest('.vod-card');
    const text=card.querySelector('[data-progress-text]'),label=card.querySelector('[data-progress-label]'),bar=card.querySelector('[data-progress-bar]');
    let done=false;
    try {
        const response=await fetch(element.dataset.progressUrl,{headers:{'Accept':'application/json'},cache:'no-store'});
        if(!response.ok)throw new Error('unavailable');
        const data=await response.json();
        const [short,detail]=progressText(data);
        const percent=data.progress?progressPercent(data.progress):null;
        text.textContent=percent!==null?`${short} (${percent}%)`:short;text.title=detail;
        if(percent!==null){bar.style.width=`${percent}%`;label.textContent=`Đang xử lý ${percent}%`}
        done=!['queued','processing'].includes(data.status);
        if(done){bar.style.width='100%';label.textContent='Đã xong'}
    } catch (_) { text.textContent='chưa lấy được tiến độ; trạng thái xử lý không thay đổi'; }
    if(!done)setTimeout(()=>updateProgress(element),5000);
}
document.querySelectorAll('[data-progress-url]').forEach(updateProgress);
const search=document.querySelector('[data-project-search]');
if(search){search.addEventListener('input',()=>{
    const query=search.value.trim().toLowerCase();let shown=0;
    document.querySelectorAll('[data-project-name]').forEach((tile,index)=>{
        const visible=query?tile.dataset.projectName.includes(query):index<6;
        tile.hidden=!visible;if(visible)shown++;
    });
    document.querySelector('[data-project-empty]').hidden=shown>0;
});}
</script>
</body>
</html>
