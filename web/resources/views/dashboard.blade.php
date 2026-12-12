<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body>
<header class="topbar"><a class="wordmark" href="{{ route('dashboard') }}">TỬ CHIẾN <span>CLIPS</span></a><div class="top-actions"><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><span>{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Đăng xuất</button></form></div></header>
<main class="workspace">
    <section class="hero"><div><span class="eyebrow">WORKSPACE / 01</span><h1>Biến VOD thành<br><em>những pha đáng nhớ.</em></h1><p>Upload một video Free Fire, bấm Cắt và theo dõi trạng thái thật của worker.</p></div><div class="hero-mark" aria-hidden="true">✦</div></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="upload-panel" aria-labelledby="upload-title"><div><span class="section-kicker">BẮT ĐẦU</span><h2 id="upload-title">Upload VOD để cắt</h2><p>MP4 hoặc MOV · tối đa 2GB · xử lý nền, không khóa trang.</p></div><form method="post" action="{{ route('vods.store') }}" enctype="multipart/form-data" class="upload-form">@csrf<label class="file-picker"><span>Chọn video</span><input type="file" name="vod" accept="video/mp4,video/quicktime,.mp4,.mov" required></label><button class="button button-primary" type="submit">Cắt video <span aria-hidden="true">↗</span></button></form></section>
    <section class="notice"><strong>Đọc kết quả đúng cách.</strong> Candidate uncertain luôn cần xem lại frame; detector hiện từng bỏ sót biểu tượng ở video1 khoảng 2,4s và 14,4s, nên danh sách này không phải toàn bộ pha hay xác nhận Headshot/1v4.</section>
    <section class="library"><div class="section-head"><div><span class="section-kicker">LIBRARY</span><h2>VOD & clip đã tạo</h2></div><span class="count">{{ $videos->count() }} VOD</span></div>
        @forelse ($videos as $video)
            <article class="vod-card"><div class="vod-meta"><div><h3>{{ $video->original_name }}</h3><p>Đăng {{ $video->created_at->format('d/m/Y H:i') }} · {{ $video->event_count ?? '—' }} candidate</p></div><span class="status status-{{ $video->status }}">{{ ['queued'=>'Đang chờ','processing'=>'Đang xử lý','completed'=>'Hoàn thành','no_events'=>'Không có pha quan sát được','error'=>'Lỗi'][$video->status] ?? $video->status }}</span></div>@if ($video->status === 'error')<p class="error-detail">{{ $video->error_message }}</p>@elseif ($video->status === 'no_events')<p class="empty-note">Worker không quan sát được tín hiệu đủ mạnh; không tự bịa clip.</p>@elseif ($video->clips->isNotEmpty())<div class="clip-grid">@foreach ($video->clips as $clip)<a class="clip-card" href="{{ route('clips.file', $clip) }}"><span class="clip-label">{{ $clip->label ?: 'Candidate' }} · review</span><strong>{{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s</strong><small>Score chưa xác minh · mở video ↗</small></a>@endforeach</div>@else<p class="empty-note">{{ $video->status === 'queued' ? 'Đang xếp hàng xử lý…' : 'Worker đang tạo clip…' }}</p>@endif</article>
        @empty
            <div class="empty-state"><span class="empty-icon">＋</span><h3>Chưa có VOD nào</h3><p>Chọn một video ở trên để bắt đầu.</p></div>
        @endforelse
    </section>
</main>
<script>const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});</script>
</body>
</html>
