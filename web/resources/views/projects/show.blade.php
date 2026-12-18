<!doctype html>
<html lang="vi" data-theme="light">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>{{ $project->name }} · Tử Chiến Clips</title><link rel="stylesheet" href="{{ route('app.css') }}"></head>
@php
    $hotLabels = ['Headshot', 'Head Reaper', 'Double', 'Triple', 'Quadra', 'Kill'];
    $statusLabels = ['uploaded' => 'Chưa cắt', 'queued' => 'Đang chờ', 'processing' => 'Đang cắt', 'completed' => 'Đã cắt', 'no_events' => 'Không có pha', 'error' => 'Lỗi'];
    $cuttable = ['uploaded', 'error', 'no_events'];
    $clipData = $clips->map(fn ($clip) => [
        'id' => $clip->id,
        'label' => $clip->label ?: 'Candidate',
        'start' => (float) $clip->start_seconds,
        'end' => (float) $clip->end_seconds,
        'video' => $clip->video?->original_name ?? 'VOD',
        'src' => route('clips.file', $clip->id),
        'edit' => route('clips.edit', $clip->id),
    ])->values();
    $videoData = $videos->map(fn ($video) => [
        'id' => $video->id,
        'name' => $video->original_name,
        'status' => $video->status,
        'src' => route('projects.videos.file', [$project, $video]),
    ])->values();
    $labelCounts = $clips->groupBy(fn ($clip) => $clip->label ?: 'Candidate')->map->count()->sortDesc();
    $startTab = $clips->isEmpty() ? 'videos' : 'clips';
@endphp
<body class="redesign-page nle-page">
<header class="nle-top">
    <a class="nle-back" href="{{ route('dashboard') }}">← Trang chủ</a>
    <strong class="nle-title"><span aria-hidden="true">✦</span> {{ $project->name }}</strong>
    <span class="site-badge">{{ $videos->count() }} video · Auto-Cut: {{ $clips->count() }} pha</span>
    <details class="nle-rename"><summary>Đổi tên</summary><form method="post" action="{{ route('projects.update', $project) }}">@csrf @method('PUT')<input name="name" maxlength="120" required value="{{ old('name', $project->name) }}" aria-label="Tên project"><button class="site-button site-button-outline site-button-small" type="submit">Lưu</button></form></details>
    <span class="nle-save" data-save-status>Timeline lưu trên server</span>
    <button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button>
    <button class="site-button site-button-primary site-button-small" type="button" data-export title="Ghép các pha trên track Video chính theo thứ tự">⇪ Xuất video</button>
</header>
@if (session('status'))<div class="alert alert-success nle-alert" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-error nle-alert" role="alert">{{ $errors->first() }}</div>@endif
<main class="nle-body">
    <aside class="nle-panel nle-library" aria-label="Thư viện">
        <div class="nle-tabs" role="tablist">
            <button type="button" role="tab" aria-selected="{{ $startTab === 'videos' ? 'true' : 'false' }}" data-tab="videos">⬆ Video gốc ({{ $videos->count() }})</button>
            <button type="button" role="tab" aria-selected="{{ $startTab === 'clips' ? 'true' : 'false' }}" data-tab="clips">▶ Pha đã cắt ({{ $clips->count() }})</button>
            <button type="button" role="tab" aria-selected="false" data-tab="effects">✦ Hiệu ứng</button>
            <button type="button" role="tab" aria-selected="false" data-tab="audio">♪ Âm thanh</button>
            <button type="button" role="tab" aria-selected="false" data-tab="color">◐ Màu</button>
        </div>

        <div class="nle-tab-panel" data-panel="videos" @if ($startTab !== 'videos') hidden @endif>
            <form method="post" action="{{ route('projects.videos.store', $project) }}" enctype="multipart/form-data" class="nle-upload">@csrf
                <label class="nle-drop"><strong>⬆ Upload video vào project</strong><small>MP4/MOV · tối đa 10 file, tổng dưới 2GB mỗi lần · chỉ lưu, chưa cắt</small><input type="file" name="vods[]" accept="video/mp4,video/quicktime,.mp4,.mov" multiple required data-upload-input></label>
                <button class="site-button site-button-outline site-button-small" type="submit">Upload</button>
            </form>
            <form method="post" action="{{ route('projects.videos.cut', $project) }}" class="nle-cut">@csrf
                <label for="cut-video">Cắt nhanh video</label>
                <div class="nle-cut-row">
                    <select id="cut-video" name="video_id" required @disabled($videos->whereIn('status', $cuttable)->isEmpty())>
                        @forelse ($videos->whereIn('status', $cuttable) as $video)
                            <option value="{{ $video->id }}">{{ $video->original_name }} — {{ $statusLabels[$video->status] }}</option>
                        @empty
                            <option value="">Không có video chờ cắt</option>
                        @endforelse
                    </select>
                    <button class="site-button site-button-primary site-button-small" type="submit" @disabled($videos->whereIn('status', $cuttable)->isEmpty())>✂ Cắt nhanh</button>
                </div>
                <small>Cắt xong, các pha tự vào track Video chính (thay đúng chỗ nếu video gốc đang ở timeline). Lỗi hoặc không có pha thì timeline giữ nguyên.</small>
            </form>
            <ul class="nle-video-list">
                @forelse ($videos as $video)
                    @php($busy = in_array($video->status, ['queued', 'processing'], true))
                    <li class="nle-video" data-video-row="{{ $video->id }}">
                        <div class="nle-video-head"><strong title="{{ $video->original_name }}">{{ $video->original_name }}</strong><span class="status-pill status-pill-{{ $video->status === 'uploaded' ? 'no_events' : $video->status }}" @if ($busy) data-progress-label @endif>{{ $statusLabels[$video->status] ?? $video->status }}</span></div>
                        <small @if ($busy) data-progress-text @endif>{{ $video->created_at->format('d/m/Y H:i') }}@if ($video->status === 'completed') · {{ $video->clips_count }} pha @endif</small>
                        @if ($busy)<div class="progress-track" aria-hidden="true"><span data-progress-bar></span></div><span hidden data-progress-url="{{ route('vods.progress', $video) }}"></span>@endif
                        @if ($video->status === 'error')<p class="vod-sub-error" title="{{ $video->error_message }}">{{ $video->error_message }}</p>@elseif ($video->status === 'no_events')<p class="nle-note">{{ $video->error_message ?: 'Không quan sát được pha đủ tín hiệu.' }}</p>@endif
                        <div class="nle-video-actions">
                            <button type="button" class="vod-action vod-action-outline" data-preview-video="{{ $video->id }}">▶ Xem</button>
                            <button type="button" class="vod-action vod-action-outline" data-add-video="{{ $video->id }}">＋ Timeline</button>
                            @if (in_array($video->status, $cuttable, true))<form method="post" action="{{ route('projects.videos.cut', $project) }}">@csrf<input type="hidden" name="video_id" value="{{ $video->id }}"><button class="vod-action" type="submit">✂ {{ $video->status === 'uploaded' ? 'Cắt nhanh' : 'Cắt lại' }}</button></form>@endif
                        </div>
                    </li>
                @empty
                    <li class="nle-empty"><strong>Chưa có video</strong><p>Upload video ở trên, rồi chọn video để cắt nhanh.</p></li>
                @endforelse
            </ul>
        </div>

        <div class="nle-tab-panel" data-panel="clips" @if ($startTab !== 'clips') hidden @endif>
            <p class="nle-hint">Pha từ các video đã cắt của project. Kéo xuống track Video chính hoặc bấm ＋.</p>
            <div class="nle-filters">
                <button type="button" class="nle-filter is-active" data-filter="">Tất cả ({{ $clips->count() }})</button>
                @foreach ($labelCounts as $label => $count)
                    <button type="button" class="nle-filter" data-filter="{{ $label }}">{{ $label }} ({{ $count }})</button>
                @endforeach
            </div>
            @if ($clips->isEmpty())
                <div class="nle-empty"><strong>Chưa có pha nào</strong><p>Vào tab Video gốc, upload video và bấm Cắt nhanh.</p></div>
            @endif
            <div class="nle-clip-grid" data-clip-grid>
                @foreach ($clips as $clip)
                    @php($label = $clip->label ?: 'Candidate')
                    <article class="nle-clip {{ in_array($label, $hotLabels, true) ? 'is-hot' : '' }}" draggable="true" data-clip-id="{{ $clip->id }}" data-label="{{ $label }}" tabindex="0" aria-label="{{ $label }} {{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }} giây">
                        <div class="nle-thumb"><img src="{{ route('clips.thumb', $clip->id) }}" alt="" loading="lazy" decoding="async" onerror="this.remove()"><span class="nle-tag">{{ mb_strtoupper($label) }}</span><span class="nle-thumb-time">{{ number_format($clip->end_seconds - $clip->start_seconds, 1, ',', '.') }}s</span></div>
                        <div class="nle-clip-meta"><strong>{{ number_format($clip->start_seconds, 1, ',', '.') }}–{{ number_format($clip->end_seconds, 1, ',', '.') }}s</strong><small>{{ $clip->video?->original_name }} · {{ $clip->review_required ? 'Chưa chắc chắn' : 'Đã xác nhận' }}</small></div>
                        <button type="button" class="nle-add" data-add aria-label="Thêm vào timeline">＋</button>
                    </article>
                @endforeach
            </div>
        </div>
        @foreach (['effects' => 'Hiệu ứng (slow-mo, rung màn hình, zoom)', 'audio' => 'Âm thanh (nhạc nền, SFX, khớp nhịp)', 'color' => 'Bộ lọc màu (template, tương phản, bão hòa)'] as $tab => $title)
            <div class="nle-tab-panel" data-panel="{{ $tab }}" hidden><div class="nle-soon"><span class="nle-soon-badge">Sắp có</span><p>{{ $title }} chưa có chức năng thật; sẽ làm ở task tiếp theo.</p></div></div>
        @endforeach
    </aside>

    <section class="nle-panel nle-preview" aria-label="Trình phát">
        <div class="nle-panel-head"><span>Trình phát — <b data-preview-title>chưa chọn</b></span><button type="button" class="nle-ratio" data-ratio title="Đổi khung xem trước">16:9</button></div>
        <div class="nle-stage" data-stage><video playsinline preload="auto" data-player></video><p class="nle-stage-empty" data-stage-empty>Chọn một pha hoặc video gốc để xem trước, hoặc bấm ▶ để phát timeline.</p></div>
        <div class="nle-transport">
            <span class="nle-time" data-time>00:00.00 / 00:00.00</span>
            <div class="nle-transport-buttons"><button type="button" data-step="-1" aria-label="Lùi 1 khung hình">−1f</button><button type="button" class="nle-play" data-play aria-label="Phát/tạm dừng">▶</button><button type="button" data-step="1" aria-label="Tiến 1 khung hình">+1f</button></div>
            <span class="nle-mode" data-mode>—</span>
        </div>
    </section>

    <aside class="nle-panel nle-inspector" aria-label="Chi tiết và chỉnh sửa">
        <div class="nle-panel-head"><span>Chi tiết & chỉnh sửa</span></div>
        <div class="nle-inspect" data-inspect><p class="nle-hint">Chọn một pha để xem chi tiết.</p></div>
        <div class="nle-soon-block"><div class="nle-soon-title">Gợi ý thông minh <span class="nle-soon-badge">Sắp có</span></div><p>Gợi ý màu và nhạc theo loại pha.</p></div>
        <div class="nle-soon-block"><div class="nle-soon-title">Điều chỉnh màu đồng đều <span class="nle-soon-badge">Sắp có</span></div>
            <label>Tương phản <input type="range" disabled value="50"></label><label>Bão hòa <input type="range" disabled value="50"></label></div>
        <div class="nle-soon-block"><div class="nle-soon-title">Âm lượng đồng đều <span class="nle-soon-badge">Sắp có</span></div>
            <label>Nhạc nền <input type="range" disabled value="70"></label><label>Tiếng game <input type="range" disabled value="90"></label></div>
    </aside>
</main>

<section class="nle-timeline" aria-label="Timeline">
    <div class="nle-toolbar">
        <button type="button" disabled title="Sắp có">✂ Tách</button>
        <button type="button" data-remove disabled>🗑 Xóa</button>
        <button type="button" disabled title="Sắp có">♪ Khớp nhịp Beat-sync</button>
        <span class="nle-toolbar-note" data-timeline-summary>Timeline trống</span>
    </div>
    <div class="nle-tracks">
        <div class="nle-track-label">Thời gian</div><div class="nle-ruler" data-ruler></div>
        <div class="nle-track-label">✦ Hiệu ứng</div><div class="nle-track nle-track-soon">Track hiệu ứng (slow-mo, rung) — sắp có</div>
        <div class="nle-track-label">▶ Video chính</div><div class="nle-track nle-track-video" data-track><span class="nle-track-empty" data-track-empty>Kéo pha hoặc video gốc vào đây</span></div>
        <div class="nle-track-label">♪ Nhạc nền</div><div class="nle-track nle-track-soon">Track nhạc nền — sắp có (cần nhạc được cấp quyền)</div>
    </div>
</section>
<form method="post" action="{{ route('highlights.store') }}" data-export-form hidden>@csrf</form>

<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
const CLIPS=new Map(@json($clipData).map(c=>[c.id,c]));
const VIDEOS=new Map(@json($videoData).map(v=>[v.id,v]));
const HOT=@json($hotLabels);
const TIMELINE_URL=@json(route('projects.timeline', $project));
const CSRF=document.querySelector('meta[name="csrf-token"]').content;
const PX_PER_SECOND=18, FRAME=1/30, VIDEO_PLACEHOLDER_SECONDS=10, MAX_EXPORT={{ \App\Services\HighlightService::MAX_CLIPS }};
const player=document.querySelector('[data-player]'), track=document.querySelector('[data-track]');
let timeline=@json($timeline), version={{ (int) $project->timeline_version }};
let selectedItem=null, playIndex=-1, current=null;
const fmt=s=>{s=Math.max(0,s||0);const m=Math.floor(s/60),r=s-m*60;return `${String(m).padStart(2,'0')}:${r.toFixed(2).padStart(5,'0')}`};
const itemData=item=>item.type==='clip'?CLIPS.get(item.id):VIDEOS.get(item.id);
const itemSeconds=item=>item.type==='clip'?Math.max(0.1,itemData(item).end-itemData(item).start):null;
const itemTitle=item=>item.type==='clip'?`${itemData(item).label} ${itemData(item).start.toFixed(1)}–${itemData(item).end.toFixed(1)}s`:`Video gốc · ${itemData(item).name}`;

// Tabs and filters
document.querySelectorAll('[data-tab]').forEach(tab=>tab.addEventListener('click',()=>{
    document.querySelectorAll('[data-tab]').forEach(t=>t.setAttribute('aria-selected',String(t===tab)));
    document.querySelectorAll('[data-panel]').forEach(p=>p.hidden=p.dataset.panel!==tab.dataset.tab);
}));
document.querySelectorAll('[data-filter]').forEach(btn=>btn.addEventListener('click',()=>{
    document.querySelectorAll('[data-filter]').forEach(b=>b.classList.toggle('is-active',b===btn));
    document.querySelectorAll('.nle-clip').forEach(card=>card.hidden=!!btn.dataset.filter&&card.dataset.label!==btn.dataset.filter);
}));

// Preview
function showItem(item,mode){
    const data=itemData(item);current=item;player.src=data.src;
    document.querySelector('[data-stage-empty]').hidden=true;
    document.querySelector('[data-preview-title]').textContent=itemTitle(item);
    document.querySelector('[data-mode]').textContent=mode;
    inspect(item);
}
function inspect(item){
    const box=document.querySelector('[data-inspect]');box.replaceChildren();const data=itemData(item);
    const rows=item.type==='clip'
        ?[['Loại pha',data.label],['Nguồn VOD',data.video],['Mốc trong VOD',`${data.start.toFixed(1)}–${data.end.toFixed(1)}s`],['Độ dài',`${itemSeconds(item).toFixed(1)}s`]]
        :[['Video gốc',data.name],['Trạng thái',{uploaded:'Chưa cắt',queued:'Đang chờ',processing:'Đang cắt',completed:'Đã cắt',no_events:'Không có pha',error:'Lỗi'}[data.status]||data.status]];
    const dl=document.createElement('dl');rows.forEach(([k,v])=>{const dt=document.createElement('dt');dt.textContent=k;const dd=document.createElement('dd');dd.textContent=v;dl.append(dt,dd)});box.append(dl);
    if(item.type==='clip'){const a=document.createElement('a');a.className='site-button site-button-outline site-button-small';a.href=data.edit;a.textContent='Mở editor clip ↗ (trim, caption, màu, export)';box.append(a)}
}
const offsetOf=index=>timeline.slice(0,index).reduce((s,item)=>s+(itemSeconds(item)??0),0);
function updateTime(){
    const inTimeline=playIndex>=0;const offset=inTimeline?offsetOf(playIndex):0;
    const total=inTimeline?offsetOf(timeline.length):(player.duration||0);
    document.querySelector('[data-time]').textContent=`${fmt(offset+(player.currentTime||0))} / ${fmt(total)}`;
}
player.addEventListener('timeupdate',updateTime);player.addEventListener('loadedmetadata',updateTime);
player.addEventListener('play',()=>document.querySelector('[data-play]').textContent='❚❚');
player.addEventListener('pause',()=>document.querySelector('[data-play]').textContent='▶');
// Timeline playback works like an NLE playhead: start at any item and keep
// going through the following items until the end of the main track.
const preloader=document.createElement('video');preloader.preload='auto';preloader.muted=true;
let timelineFinished=false;
player.addEventListener('ended',()=>{
    if(playIndex>=0&&playIndex<timeline.length-1){playTimeline(playIndex+1);return}
    if(playIndex>=0){timelineFinished=true;document.querySelector('[data-mode]').textContent='Hết timeline · bấm ▶ để phát lại'}
});
function playTimeline(index){
    if(index<0||index>=timeline.length)return;
    playIndex=index;timelineFinished=false;markPlaying(index);
    showItem(timeline[index],`Timeline ${index+1}/${timeline.length}`);
    player.play().catch(()=>{});
    const next=timeline[index+1];
    if(next){const src=itemData(next).src;if(preloader.dataset.src!==src){preloader.dataset.src=src;preloader.src=src}}
}
document.querySelector('[data-play]').addEventListener('click',()=>{
    if(timelineFinished&&timeline.length)return playTimeline(0);
    if(!player.paused){player.pause();return}
    if(timeline.length&&playIndex<0&&!current)return playTimeline(0);
    if(player.src&&!player.ended)return player.play().catch(()=>{});
    if(playIndex>=0)return playTimeline(playIndex+1<timeline.length?playIndex+1:0);
    if(timeline.length)return playTimeline(0);
    if(current)player.play().catch(()=>{});
});
document.querySelectorAll('[data-step]').forEach(b=>b.addEventListener('click',()=>{if(!player.src)return;player.pause();player.currentTime=Math.max(0,player.currentTime+Number(b.dataset.step)*FRAME)}));
document.querySelector('[data-ratio]').addEventListener('click',e=>{const stage=document.querySelector('[data-stage]');stage.classList.toggle('is-vertical');e.target.textContent=stage.classList.contains('is-vertical')?'9:16':'16:9'});

// Library: clips and source videos
document.querySelectorAll('.nle-clip').forEach(card=>{
    const item={type:'clip',id:Number(card.dataset.clipId)};
    card.addEventListener('click',e=>{if(e.target.closest('[data-add]'))return;playIndex=-1;markPlaying(-1);showItem(item,'Pha đang chọn')});
    card.addEventListener('keydown',e=>{if(e.key==='Enter'){playIndex=-1;markPlaying(-1);showItem(item,'Pha đang chọn')}});
    card.querySelector('[data-add]').addEventListener('click',()=>addItem(item));
    card.addEventListener('dragstart',e=>{e.dataTransfer.setData('text/plain',`clip:${item.id}`);e.dataTransfer.effectAllowed='copy'});
});
document.querySelectorAll('[data-preview-video]').forEach(b=>b.addEventListener('click',()=>{playIndex=-1;markPlaying(-1);showItem({type:'video',id:Number(b.dataset.previewVideo)},'Video gốc')}));
document.querySelectorAll('[data-add-video]').forEach(b=>b.addEventListener('click',()=>addItem({type:'video',id:Number(b.dataset.addVideo)})));

// Timeline, saved on the server with optimistic versioning.
let saveTimer=null;
function save(){clearTimeout(saveTimer);document.querySelector('[data-save-status]').textContent='Đang lưu…';saveTimer=setTimeout(persist,400)}
async function persist(){
    try {
        const response=await fetch(TIMELINE_URL,{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({version,items:timeline})});
        if(response.status===409){alert('Timeline vừa được cập nhật (ví dụ một video cắt xong đã đẩy pha vào). Trang sẽ tải lại để lấy bản mới nhất.');location.reload();return}
        if(!response.ok)throw new Error(String(response.status));
        version=(await response.json()).version;
        document.querySelector('[data-save-status]').textContent=`Đã lưu lên server · ${new Date().toLocaleTimeString('vi-VN')}`;
    } catch (_) { document.querySelector('[data-save-status]').textContent='Chưa lưu được — kiểm tra kết nối rồi thao tác lại'; }
}
function addItem(item,at=timeline.length){timeline.splice(at,0,item);save();render()}
function markPlaying(index){track.querySelectorAll('.nle-item').forEach((el,i)=>{el.classList.toggle('is-playing',i===index);if(i===index)el.scrollIntoView({block:'nearest',inline:'nearest'})})}
function render(){
    track.querySelectorAll('.nle-item').forEach(el=>el.remove());
    document.querySelector('[data-track-empty]').hidden=timeline.length>0;
    timeline.forEach((item,index)=>{
        const el=document.createElement('div');const seconds=itemSeconds(item);
        el.className='nle-item'+(item.type==='video'?' is-source':'')+(item.type==='clip'&&HOT.includes(itemData(item).label)?' is-hot':'')+(selectedItem===index?' is-selected':'')+(playIndex===index?' is-playing':'');
        el.style.width=`${Math.max(64,(seconds??VIDEO_PLACEHOLDER_SECONDS)*PX_PER_SECOND)}px`;el.draggable=true;el.tabIndex=0;el.dataset.index=index;
        const b=document.createElement('b');b.textContent=itemTitle(item);const s=document.createElement('small');s.textContent=seconds===null?'chưa cắt':`${seconds.toFixed(1)}s`;el.append(b,s);
        el.addEventListener('click',()=>{selectedItem=index;render();playTimeline(index)});
        el.addEventListener('dragstart',e=>{e.dataTransfer.setData('text/plain',`move:${index}`);e.dataTransfer.effectAllowed='move'});
        track.append(el);
    });
    renderRuler();
    const clips=timeline.filter(i=>i.type==='clip').length, sources=timeline.length-clips;
    document.querySelector('[data-timeline-summary]').textContent=timeline.length?`${clips} pha${sources?` · ${sources} video gốc chưa cắt`:''} · ${fmt(offsetOf(timeline.length))} · xuất tối đa ${MAX_EXPORT} pha`:'Timeline trống';
    document.querySelector('[data-remove]').disabled=selectedItem===null;
}
function renderRuler(){
    const ruler=document.querySelector('[data-ruler]');ruler.replaceChildren();
    const total=Math.max(30,timeline.reduce((s,i)=>s+(itemSeconds(i)??VIDEO_PLACEHOLDER_SECONDS),0));const step=total<=60?5:total<=180?10:30;
    ruler.style.width=`${total*PX_PER_SECOND}px`;
    for(let t=0;t<=total;t+=step){const mark=document.createElement('span');mark.style.left=`${t*PX_PER_SECOND}px`;mark.textContent=fmt(t).slice(0,5);ruler.append(mark)}
}
function dropIndex(e){const items=[...track.querySelectorAll('.nle-item')];const hit=items.find(el=>{const r=el.getBoundingClientRect();return e.clientX<r.left+r.width/2});return hit?Number(hit.dataset.index):timeline.length}
track.addEventListener('dragover',e=>{e.preventDefault();track.classList.add('is-over')});
track.addEventListener('dragleave',()=>track.classList.remove('is-over'));
track.addEventListener('drop',e=>{
    e.preventDefault();track.classList.remove('is-over');const data=e.dataTransfer.getData('text/plain');let at=dropIndex(e);
    if(data.startsWith('clip:'))addItem({type:'clip',id:Number(data.slice(5))},at);
    else if(data.startsWith('move:')){const from=Number(data.slice(5));const [item]=timeline.splice(from,1);if(at>from)at--;timeline.splice(at,0,item);selectedItem=at;save();render()}
});
function removeSelected(){if(selectedItem===null)return;timeline.splice(selectedItem,1);selectedItem=null;playIndex=-1;save();render()}
document.querySelector('[data-remove]').addEventListener('click',removeSelected);
document.addEventListener('keydown',e=>{if((e.key==='Delete'||e.key==='Backspace')&&document.activeElement?.classList.contains('nle-item')){e.preventDefault();removeSelected()}});

// Export = existing highlight merge of the clip items, in timeline order.
document.querySelector('[data-export]').addEventListener('click',()=>{
    const ids=[...new Set(timeline.filter(i=>i.type==='clip').map(i=>i.id))];
    if(ids.length<2){alert(`Cần ít nhất 2 pha trên track Video chính để xuất (hiện có ${ids.length}). Video gốc chưa cắt không được ghép.`);return}
    if(ids.length>MAX_EXPORT){alert(`Timeline có ${ids.length} pha; mỗi lần xuất tối đa ${MAX_EXPORT} pha. Hãy bớt pha rồi xuất lại.`);return}
    const notes=[];
    if(timeline.some(i=>i.type==='video'))notes.push('Timeline có video gốc chưa cắt; bản xuất chỉ ghép các pha.');
    if(ids.length!==timeline.filter(i=>i.type==='clip').length)notes.push('Pha lặp lại trên timeline chỉ được ghép một lần.');
    const seconds=ids.reduce((sum,id)=>sum+Math.max(0.1,CLIPS.get(id).end-CLIPS.get(id).start),0);
    // Phase1-Bo-Sung-Rule: a TikTok highlight should be under 60s; ask before going over.
    if(seconds>60)notes.push(`Bản xuất dài khoảng ${fmt(seconds).slice(0,5)} (${ids.length} pha); highlight TikTok nên dưới 60 giây. Ghép dài sẽ mất nhiều phút.`);
    if(notes.length&&!confirm(notes.join('\n')+'\n\nVẫn xuất video?'))return;
    const form=document.querySelector('[data-export-form]');form.querySelectorAll('input[name^="clip_ids"],input[name^="order"]').forEach(i=>i.remove());
    ids.forEach((id,i)=>{for(const [name,value] of [['clip_ids[]',id],[`order[${id}]`,i+1]]){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input)}});
    form.submit();
});

// Cut progress: when a video finishes, reload so its clips (already on the timeline) appear.
function progressPercent(p){
    if(p.stage==='scan'&&Number(p.total_seconds)>0)return Math.min(80,Math.round(80*Number(p.scanned_seconds)/Number(p.total_seconds)));
    if(p.stage==='confirm')return 80+Math.round(15*(Number(p.candidates_done)||0)/Math.max(1,Number(p.candidates_total)||0));
    if(p.stage==='cut')return 95;
    if(p.stage==='thumbs')return 96+Math.round(3*(Number(p.thumbs_done)||0)/Math.max(1,Number(p.thumbs_total)||0));
    return null;
}
function progressText(data){
    if(data.status==='queued')return 'đang chờ worker';
    const p=data.progress;if(!p)return 'đang cắt (chưa có thông tin tiến độ)';
    if(p.stage==='audio')return 'đang đọc audio';
    if(p.stage==='scan')return `đang quét ${fmt(p.scanned_seconds).slice(0,5)}${Number(p.total_seconds)>0?` / ${fmt(p.total_seconds).slice(0,5)}`:''}`;
    if(p.stage==='confirm')return `đang xác minh ${p.candidates_done||0}/${p.candidates_total||0} ứng viên`;
    if(p.stage==='cut')return 'đang cắt clip';
    if(p.stage==='thumbs')return `đang tạo ảnh xem trước ${p.thumbs_done||0}/${p.thumbs_total||0}`;
    return 'đang chuẩn bị video';
}
async function pollProgress(element){
    const row=element.closest('[data-video-row]');
    try {
        const response=await fetch(element.dataset.progressUrl,{headers:{'Accept':'application/json'},cache:'no-store'});
        if(!response.ok)throw new Error('unavailable');
        const data=await response.json();
        if(!['queued','processing'].includes(data.status)){location.reload();return}
        const percent=data.progress?progressPercent(data.progress):null;
        row.querySelector('[data-progress-text]').textContent=percent!==null?`${progressText(data)} (${percent}%)`:progressText(data);
        if(percent!==null){row.querySelector('[data-progress-bar]').style.width=`${percent}%`;row.querySelector('[data-progress-label]').textContent=`Đang cắt ${percent}%`}
    } catch (_) { row.querySelector('[data-progress-text]').textContent='chưa lấy được tiến độ'; }
    setTimeout(()=>pollProgress(element),5000);
}
document.querySelectorAll('[data-progress-url]').forEach(pollProgress);
render();
</script>
</body></html>
