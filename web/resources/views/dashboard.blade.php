<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body class="redesign-page">
<header class="site-nav"><a class="site-logo" href="{{ route('dashboard') }}"><span aria-hidden="true">✦</span> TỬ CHIẾN CLIPS</a><nav aria-label="Điều hướng"><a class="nav-active" href="{{ route('projects.index') }}"><span aria-hidden="true">▣</span> Quản lý project</a><a href="#project-noi-bat"><span aria-hidden="true">★</span> Project nổi bật</a><a href="#da-cat-nhanh"><span aria-hidden="true">✂</span> Đã cắt nhanh</a><a href="#da-export"><span aria-hidden="true">⇪</span> Đã export</a></nav><div class="site-nav-actions"><span class="queue-pill {{ $busyVideos ? 'queue-pill-busy' : '' }}" title="Theo các video của tài khoản này">{{ $busyVideos ? 'Hàng đợi: '.$busyVideos.' video đang cắt' : 'Hàng đợi: trống' }}</span><span class="account-name">{{ auth()->user()->name }}</span><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Đăng xuất</button></form></div></header>
<main class="site-main dashboard-main">
    <section class="dashboard-hero"><div><p class="site-kicker">WORKSPACE</p><h1>Biến VOD thành<br>những pha đáng nhớ.</h1><p>Tạo project, upload video và cắt nhanh ngay trong project. Trang này tổng hợp project nổi bật, các pha đã cắt và video đã export của bạn.</p></div><a class="site-button site-button-primary" href="{{ route('projects.index') }}">＋ Tạo project</a></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section id="project-noi-bat" class="project-section"><div class="dashboard-heading"><h2>Project nổi bật <span class="number-badge">{{ $projects->count() }}</span></h2><div class="dashboard-heading-actions">@if ($projects->isNotEmpty())<input class="project-search" type="search" placeholder="Tìm tên project…" aria-label="Tìm tên project" data-project-search>@endif<a href="{{ route('projects.index') }}">Xem tất cả project ↗</a></div></div>
        <div class="project-grid" data-project-grid>@forelse ($projects as $project)<a class="project-tile" href="{{ route('projects.show', $project) }}" data-project-name="{{ mb_strtolower($project->name) }}" @if ($loop->index >= 6) hidden @endif>@if ($covers->has($project->id))<div class="project-art project-cover"><img src="{{ route('clips.thumb', $covers[$project->id]->id) }}" alt="" loading="lazy" decoding="async" onerror="this.remove()"><small>{{ $project->clips_count }} pha đã cắt</small></div>@else<div class="project-art" aria-hidden="true"><span>✦</span><small>{{ $project->videos_count ? 'CHƯA CẮT' : 'CHƯA CÓ VIDEO' }}</small></div>@endif<div class="project-info"><strong>{{ $project->name }}</strong><small>{{ $project->videos_count }} video · {{ $project->clips_count }} clip · cập nhật {{ $project->updated_at->format('d/m/Y') }}</small><span>Mở project ↗</span></div></a>@empty<div class="project-empty"><strong>Chưa có project nào</strong><p>Tạo project, rồi upload video và cắt nhanh trong project đó.</p><a class="site-button site-button-outline" href="{{ route('projects.index') }}">Tạo project đầu tiên</a></div>@endforelse</div><p class="project-empty-search" data-project-empty hidden>Không tìm thấy project phù hợp.</p></section>
    <section id="da-cat-nhanh" class="library dashboard-library"><div class="dashboard-heading"><h2>Đã cắt nhanh</h2><span class="queue-count">{{ $videos->count() }} video · {{ $videos->sum(fn ($video) => $video->clips->count()) }} clip</span></div>
        @forelse ($videos as $video)
            @include('partials.vod-card', ['video' => $video])
        @empty
            <div class="empty-state"><span class="empty-icon">✂</span><h3>Chưa có video nào được cắt</h3><p>Vào một project, upload video rồi bấm Cắt nhanh. Clip sẽ hiện ở đây và tự vào timeline của project.</p></div>
        @endforelse
    </section>
    <section id="highlight" class="highlight-panel" aria-labelledby="highlight-title">
        <div class="section-head"><div><span class="section-kicker">GHÉP NHANH</span><h2 id="highlight-title">Ghép nhiều clip</h2></div><span class="count">Giữ thứ tự bạn chọn</span></div>
        <p class="field-help">Bấm <b>＋ Ghép</b> trên thẻ clip để thêm vào danh sách, sắp xếp bằng ↑ ↓ rồi ghép thành một file mới (2–{{ \App\Services\HighlightService::MAX_CLIPS }} clip). Muốn dựng theo timeline thì mở project.</p>
        <form method="post" action="{{ route('highlights.store') }}" class="merge-form" data-merge-form>
            @csrf
            <p class="merge-empty" data-merge-empty>Chưa chọn clip nào.</p>
            <ol class="merge-list" data-merge-list></ol>
            <div class="merge-actions"><span class="merge-count" data-merge-count>0 clip</span><button class="site-button site-button-outline site-button-small" type="button" data-merge-clear>Bỏ chọn hết</button><button class="site-button site-button-primary site-button-small" type="submit" data-merge-submit disabled>Ghép highlight ↗</button></div>
        </form>
    </section>
    <section id="da-export" class="library dashboard-library"><div class="dashboard-heading"><h2>Video đã export</h2><span class="queue-count">{{ $highlights->count() }} highlight · {{ $exports->count() }} clip</span></div>
        @if ($highlights->isEmpty() && $exports->isEmpty())
            <div class="empty-state"><span class="empty-icon">⇪</span><h3>Chưa có video export</h3><p>Ghép highlight, xuất video từ project hoặc export clip trong editor để thấy ở đây.</p></div>
        @else
            <div class="export-grid">
                @foreach ($highlights as $highlight)
                    <article class="export-card"><div class="export-kind">HIGHLIGHT</div><strong>Highlight #{{ $highlight->id }}</strong><small>{{ count($highlight->clip_ids ?? []) }} clip · {{ $highlight->created_at->format('d/m/Y H:i') }}</small>
                        <div class="export-foot"><span class="status-pill status-pill-{{ $highlight->status === 'completed' ? 'completed' : ($highlight->status === 'error' ? 'error' : 'processing') }}">{{ ['queued' => 'Đang chờ', 'processing' => 'Đang ghép', 'completed' => 'Hoàn thành', 'error' => 'Lỗi'][$highlight->status] ?? $highlight->status }}</span>@if ($highlight->status === 'completed')<a class="vod-action" href="{{ route('highlights.file', $highlight) }}">Tải về ↓</a>@endif</div>
                        @if ($highlight->status === 'error')<p class="export-error" title="{{ $highlight->error_message }}">{{ $highlight->error_message }}</p>@endif
                    </article>
                @endforeach
                @foreach ($exports as $clip)
                    <article class="export-card"><div class="export-kind">CLIP · {{ mb_strtoupper($clip->label ?: 'Candidate') }}</div><strong>{{ number_format((float) $clip->start_seconds, 1, ',', '.') }}–{{ number_format((float) $clip->end_seconds, 1, ',', '.') }}s</strong><small>{{ $clip->video?->original_name }} · {{ $clip->updated_at->format('d/m/Y H:i') }}</small>
                        <div class="export-foot"><span class="status-pill status-pill-{{ $clip->export_status === 'completed' ? 'completed' : ($clip->export_status === 'error' ? 'error' : 'processing') }}">{{ ['queued' => 'Đang chờ', 'processing' => 'Đang render', 'completed' => 'Hoàn thành', 'error' => 'Lỗi'][$clip->export_status] ?? $clip->export_status }}</span>@if ($clip->export_status === 'completed')<a class="vod-action" href="{{ route('clips.export.file', $clip) }}">Tải về ↓</a>@endif<a class="vod-action vod-action-outline" href="{{ route('clips.edit', $clip) }}">Editor ↗</a></div>
                        @if ($clip->export_status === 'error')<p class="export-error" title="{{ $clip->export_error }}">{{ $clip->export_error }}</p>@endif
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</main>
</main>
<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
// Quick preview: swap the thumbnail for the clip video in place.
document.querySelectorAll('[data-play-src]').forEach(button=>button.addEventListener('click',()=>{
    const thumb=button.closest('.clip-thumb');const video=document.createElement('video');
    video.src=button.dataset.playSrc;video.controls=true;video.autoplay=true;video.playsInline=true;
    thumb.replaceChildren(video);video.focus();
}));
// Highlight selection tray (kept in this browser until merged).
const MERGE_KEY='fcut-merge-selection', MAX_MERGE={{ \App\Services\HighlightService::MAX_CLIPS }};
const mergeButtons=[...document.querySelectorAll('[data-merge-add]')];
const known=new Map(mergeButtons.map(b=>[Number(b.dataset.mergeAdd),b.dataset.mergeLabel]));
let merge=(JSON.parse(localStorage.getItem(MERGE_KEY)||'[]')).filter(id=>known.has(id));
function renderMerge(){
    localStorage.setItem(MERGE_KEY,JSON.stringify(merge));
    const list=document.querySelector('[data-merge-list]');list.replaceChildren();
    merge.forEach((id,index)=>{
        const li=document.createElement('li');const span=document.createElement('span');span.textContent=known.get(id);li.append(span);
        for(const [text,label,fn] of [['↑','Đưa lên',()=>{if(index>0){[merge[index-1],merge[index]]=[merge[index],merge[index-1]]}}],['↓','Đưa xuống',()=>{if(index<merge.length-1){[merge[index+1],merge[index]]=[merge[index],merge[index+1]]}}],['✕','Bỏ khỏi danh sách',()=>{merge.splice(index,1)}]]){
            const b=document.createElement('button');b.type='button';b.textContent=text;b.setAttribute('aria-label',label);b.addEventListener('click',()=>{fn();renderMerge()});li.append(b);
        }
        for(const [name,value] of [['clip_ids[]',id],[`order[${id}]`,index+1]]){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;li.append(input)}
        list.append(li);
    });
    document.querySelector('[data-merge-empty]').hidden=merge.length>0;
    document.querySelector('[data-merge-count]').textContent=`${merge.length} clip${merge.length&&(merge.length<2||merge.length>MAX_MERGE)?` · cần 2–${MAX_MERGE} clip`:''}`;
    document.querySelector('[data-merge-submit]').disabled=merge.length<2||merge.length>MAX_MERGE;
    mergeButtons.forEach(b=>{const on=merge.includes(Number(b.dataset.mergeAdd));b.setAttribute('aria-pressed',String(on));b.textContent=on?'✓ Đã chọn':'＋ Ghép'});
}
mergeButtons.forEach(b=>b.addEventListener('click',()=>{const id=Number(b.dataset.mergeAdd);const at=merge.indexOf(id);if(at>=0)merge.splice(at,1);else merge.push(id);renderMerge()}));
document.querySelector('[data-merge-clear]').addEventListener('click',()=>{merge=[];renderMerge()});
document.querySelector('[data-merge-form]').addEventListener('submit',()=>localStorage.removeItem(MERGE_KEY));
renderMerge();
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
