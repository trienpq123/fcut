<!doctype html>
<html lang="vi" data-theme="light">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $project->name }} · Tử Chiến Clips</title><link rel="stylesheet" href="{{ route('app.css') }}"></head>
@php
    $hotLabels = ['Headshot', 'Head Reaper', 'Double', 'Triple', 'Quadra', 'Kill'];
    $clipData = $clips->map(fn ($clip) => [
        'id' => $clip->id,
        'label' => $clip->label ?: 'Candidate',
        'start' => (float) $clip->start_seconds,
        'end' => (float) $clip->end_seconds,
        'video' => $clip->video?->original_name ?? 'VOD',
        'src' => route('clips.file', $clip),
        'edit' => route('clips.edit', $clip),
    ])->values();
    $labelCounts = $clips->groupBy(fn ($clip) => $clip->label ?: 'Candidate')->map->count()->sortDesc();
@endphp
<body class="redesign-page nle-page">
<header class="nle-top">
    <a class="nle-back" href="{{ route('projects.index') }}">← Project</a>
    <strong class="nle-title"><span aria-hidden="true">✦</span> {{ $project->name }}</strong>
    <span class="site-badge">Auto-Cut: {{ $clips->count() }} pha</span>
    <details class="nle-rename"><summary>Đổi tên</summary><form method="post" action="{{ route('projects.update', $project) }}">@csrf @method('PUT')<input name="name" maxlength="120" required value="{{ old('name', $project->name) }}" aria-label="Tên project"><button class="site-button site-button-outline site-button-small" type="submit">Lưu</button></form></details>
    <span class="nle-save" data-save-status>Timeline lưu trên trình duyệt này</span>
    <button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button>
    <button class="site-button site-button-primary site-button-small" type="button" data-export title="Ghép các pha trên track Video chính theo thứ tự (2–20 pha)">⇪ Xuất video</button>
</header>
@if (session('status'))<div class="alert alert-success nle-alert" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-error nle-alert" role="alert">{{ $errors->first() }}</div>@endif
<main class="nle-body">
    <aside class="nle-panel nle-library" aria-label="Thư viện">
        <div class="nle-tabs" role="tablist">
            <button type="button" role="tab" aria-selected="true" data-tab="clips">▶ Pha đã cắt</button>
            <button type="button" role="tab" aria-selected="false" data-tab="effects">✦ Hiệu ứng</button>
            <button type="button" role="tab" aria-selected="false" data-tab="audio">♪ Âm thanh</button>
            <button type="button" role="tab" aria-selected="false" data-tab="color">◐ Bộ lọc màu</button>
        </div>
        <div class="nle-tab-panel" data-panel="clips">
            <p class="nle-hint">Kéo pha xuống track Video chính hoặc bấm ＋. Hiện lấy pha từ mọi VOD của bạn; gắn VOD vào project sẽ có ở task sau.</p>
            <div class="nle-filters">
                <button type="button" class="nle-filter is-active" data-filter="">Tất cả ({{ $clips->count() }})</button>
                @foreach ($labelCounts as $label => $count)
                    <button type="button" class="nle-filter" data-filter="{{ $label }}">{{ $label }} ({{ $count }})</button>
                @endforeach
            </div>
            @if ($clips->isEmpty())
                <div class="nle-empty"><strong>Chưa có pha nào</strong><p>Upload VOD ở workspace để hệ thống cắt pha.</p></div>
            @endif
            <div class="nle-clip-grid" data-clip-grid>
                @foreach ($clips as $clip)
                    @php($label = $clip->label ?: 'Candidate')
                    <article class="nle-clip {{ in_array($label, $hotLabels, true) ? 'is-hot' : '' }}" draggable="true" data-clip-id="{{ $clip->id }}" data-label="{{ $label }}" tabindex="0" aria-label="{{ $label }} {{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }} giây">
                        <div class="nle-thumb"><video muted playsinline preload="none" data-thumb="{{ route('clips.file', $clip) }}#t=0.5"></video><span class="nle-tag">{{ $label }}</span></div>
                        <div class="nle-clip-meta"><strong>{{ number_format($clip->start_seconds, 1) }}–{{ number_format($clip->end_seconds, 1) }}s</strong><small>{{ $clip->video?->original_name }}</small></div>
                        <button type="button" class="nle-add" data-add aria-label="Thêm vào timeline">＋</button>
                    </article>
                @endforeach
            </div>
            <a class="nle-upload-more" href="{{ route('dashboard') }}#cat-nhanh">＋ Upload & cắt thêm</a>
        </div>
        @foreach (['effects' => 'Hiệu ứng (slow-mo, rung màn hình, zoom)', 'audio' => 'Âm thanh (nhạc nền, SFX, khớp nhịp)', 'color' => 'Bộ lọc màu (template, tương phản, bão hòa)'] as $tab => $title)
            <div class="nle-tab-panel" data-panel="{{ $tab }}" hidden><div class="nle-soon"><span class="nle-soon-badge">Sắp có</span><p>{{ $title }} chưa có chức năng thật; sẽ làm ở task tiếp theo.</p></div></div>
        @endforeach
    </aside>

    <section class="nle-panel nle-preview" aria-label="Trình phát">
        <div class="nle-panel-head"><span>Trình phát — <b data-preview-title>chưa chọn pha</b></span><button type="button" class="nle-ratio" data-ratio title="Đổi khung xem trước">16:9</button></div>
        <div class="nle-stage" data-stage><video playsinline data-player></video><p class="nle-stage-empty" data-stage-empty>Chọn một pha ở thư viện hoặc thêm pha vào timeline để xem trước.</p></div>
        <div class="nle-transport">
            <span class="nle-time" data-time>00:00.00 / 00:00.00</span>
            <div class="nle-transport-buttons"><button type="button" data-step="-1" aria-label="Lùi 1 khung hình">−1f</button><button type="button" class="nle-play" data-play aria-label="Phát/tạm dừng">▶</button><button type="button" data-step="1" aria-label="Tiến 1 khung hình">+1f</button></div>
            <span class="nle-mode" data-mode>Pha đang chọn</span>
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
        <div class="nle-track-label">▶ Video chính</div><div class="nle-track nle-track-video" data-track><span class="nle-track-empty" data-track-empty>Kéo pha vào đây</span></div>
        <div class="nle-track-label">♪ Nhạc nền</div><div class="nle-track nle-track-soon">Track nhạc nền — sắp có (cần nhạc được cấp quyền)</div>
    </div>
</section>
<form method="post" action="{{ route('highlights.store') }}" data-export-form hidden>@csrf</form>

<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
const CLIPS=new Map(@json($clipData).map(c=>[c.id,c]));
const HOT=@json($hotLabels);
const STORE_KEY='fcut-timeline-{{ $project->id }}';
const PX_PER_SECOND=18, FRAME=1/30;
const player=document.querySelector('[data-player]'), track=document.querySelector('[data-track]');
let timeline=(JSON.parse(localStorage.getItem(STORE_KEY)||'[]')).filter(id=>CLIPS.has(id));
let selectedItem=null, playIndex=-1, current=null;
const fmt=s=>{s=Math.max(0,s||0);const m=Math.floor(s/60),r=s-m*60;return `${String(m).padStart(2,'0')}:${r.toFixed(2).padStart(5,'0')}`};
const dur=c=>Math.max(0.1,c.end-c.start);

// Tabs
document.querySelectorAll('[data-tab]').forEach(tab=>tab.addEventListener('click',()=>{
    document.querySelectorAll('[data-tab]').forEach(t=>t.setAttribute('aria-selected',String(t===tab)));
    document.querySelectorAll('[data-panel]').forEach(p=>p.hidden=p.dataset.panel!==tab.dataset.tab);
}));
// Filters
document.querySelectorAll('[data-filter]').forEach(btn=>btn.addEventListener('click',()=>{
    document.querySelectorAll('[data-filter]').forEach(b=>b.classList.toggle('is-active',b===btn));
    document.querySelectorAll('.nle-clip').forEach(card=>card.hidden=!!btn.dataset.filter&&card.dataset.label!==btn.dataset.filter);
}));
// Lazy thumbnails: only load a clip's first frame when its card is visible.
const thumbObserver=new IntersectionObserver(entries=>entries.forEach(entry=>{
    if(!entry.isIntersecting)return;const v=entry.target;v.preload='metadata';v.src=v.dataset.thumb;thumbObserver.unobserve(v);
}),{rootMargin:'200px'});
document.querySelectorAll('[data-thumb]').forEach(v=>thumbObserver.observe(v));

// Preview
function showClip(clip,mode){
    current=clip;player.src=clip.src;
    document.querySelector('[data-stage-empty]').hidden=true;
    document.querySelector('[data-preview-title]').textContent=`${clip.label} ${clip.start.toFixed(1)}–${clip.end.toFixed(1)}s`;
    document.querySelector('[data-mode]').textContent=mode;
    inspect(clip);
}
function inspect(clip){
    const box=document.querySelector('[data-inspect]');box.replaceChildren();
    const rows=[['Loại pha',clip.label],['Nguồn VOD',clip.video],['Mốc trong VOD',`${clip.start.toFixed(1)}–${clip.end.toFixed(1)}s`],['Độ dài',`${dur(clip).toFixed(1)}s`]];
    const dl=document.createElement('dl');rows.forEach(([k,v])=>{const dt=document.createElement('dt');dt.textContent=k;const dd=document.createElement('dd');dd.textContent=v;dl.append(dt,dd)});
    const a=document.createElement('a');a.className='site-button site-button-outline site-button-small';a.href=clip.edit;a.textContent='Mở editor clip ↗ (trim, caption, màu, export)';
    box.append(dl,a);
}
function timelineOffset(index){return timeline.slice(0,index).reduce((s,id)=>s+dur(CLIPS.get(id)),0)}
function totalDuration(){return timelineOffset(timeline.length)}
function updateTime(){
    const inTimeline=playIndex>=0;const offset=inTimeline?timelineOffset(playIndex):0;
    const total=inTimeline?totalDuration():(player.duration||0);
    document.querySelector('[data-time]').textContent=`${fmt(offset+(player.currentTime||0))} / ${fmt(total)}`;
}
player.addEventListener('timeupdate',updateTime);player.addEventListener('loadedmetadata',updateTime);
player.addEventListener('play',()=>document.querySelector('[data-play]').textContent='❚❚');
player.addEventListener('pause',()=>document.querySelector('[data-play]').textContent='▶');
player.addEventListener('ended',()=>{if(playIndex>=0&&playIndex<timeline.length-1){playTimeline(playIndex+1)}else{playIndex=-1;}});
function playTimeline(index){playIndex=index;highlight(index);showClip(CLIPS.get(timeline[index]),`Timeline ${index+1}/${timeline.length}`);player.play().catch(()=>{})}
document.querySelector('[data-play]').addEventListener('click',()=>{
    if(!player.paused){player.pause();return}
    if(player.src&&player.currentTime>0&&!player.ended){player.play().catch(()=>{});return}
    if(timeline.length)playTimeline(0);else if(current){playIndex=-1;player.play().catch(()=>{})}
});
document.querySelectorAll('[data-step]').forEach(b=>b.addEventListener('click',()=>{if(!player.src)return;player.pause();player.currentTime=Math.max(0,player.currentTime+Number(b.dataset.step)*FRAME)}));
document.querySelector('[data-ratio]').addEventListener('click',e=>{const stage=document.querySelector('[data-stage]');stage.classList.toggle('is-vertical');e.target.textContent=stage.classList.contains('is-vertical')?'9:16':'16:9'});

// Library cards
document.querySelectorAll('.nle-clip').forEach(card=>{
    const clip=CLIPS.get(Number(card.dataset.clipId));
    card.addEventListener('click',e=>{if(e.target.closest('[data-add]'))return;playIndex=-1;showClip(clip,'Pha đang chọn')});
    card.addEventListener('keydown',e=>{if(e.key==='Enter'){playIndex=-1;showClip(clip,'Pha đang chọn')}});
    card.querySelector('[data-add]').addEventListener('click',()=>addToTimeline(clip.id));
    card.addEventListener('dragstart',e=>{e.dataTransfer.setData('text/plain',`clip:${clip.id}`);e.dataTransfer.effectAllowed='copy'});
});

// Timeline
function save(){localStorage.setItem(STORE_KEY,JSON.stringify(timeline));document.querySelector('[data-save-status]').textContent=`Đã lưu trên trình duyệt này · ${new Date().toLocaleTimeString('vi-VN')}`}
function addToTimeline(id,at=timeline.length){timeline.splice(at,0,id);save();render()}
function highlight(index){track.querySelectorAll('.nle-item').forEach((el,i)=>el.classList.toggle('is-playing',i===index))}
function render(){
    track.querySelectorAll('.nle-item').forEach(el=>el.remove());
    document.querySelector('[data-track-empty]').hidden=timeline.length>0;
    timeline.forEach((id,index)=>{
        const clip=CLIPS.get(id);const item=document.createElement('div');
        item.className='nle-item'+(HOT.includes(clip.label)?' is-hot':'')+(selectedItem===index?' is-selected':'');
        item.style.width=`${Math.max(64,dur(clip)*PX_PER_SECOND)}px`;item.draggable=true;item.tabIndex=0;item.dataset.index=index;
        const b=document.createElement('b');b.textContent=`${clip.label} ${clip.start.toFixed(1)}–${clip.end.toFixed(1)}s`;
        const s=document.createElement('small');s.textContent=`${dur(clip).toFixed(1)}s`;item.append(b,s);
        item.addEventListener('click',()=>{selectedItem=index;render();showClip(clip,`Timeline ${index+1}/${timeline.length}`)});
        item.addEventListener('dragstart',e=>{e.dataTransfer.setData('text/plain',`move:${index}`);e.dataTransfer.effectAllowed='move'});
        track.append(item);
    });
    renderRuler();
    const total=totalDuration();
    document.querySelector('[data-timeline-summary]').textContent=timeline.length?`${timeline.length} pha · ${fmt(total)} · xuất cần 2–20 pha`:'Timeline trống';
    document.querySelector('[data-remove]').disabled=selectedItem===null;
}
function renderRuler(){
    const ruler=document.querySelector('[data-ruler]');ruler.replaceChildren();
    const total=Math.max(30,totalDuration());const step=total<=60?5:total<=180?10:30;
    ruler.style.width=`${total*PX_PER_SECOND}px`;
    for(let t=0;t<=total;t+=step){const mark=document.createElement('span');mark.style.left=`${t*PX_PER_SECOND}px`;mark.textContent=fmt(t).slice(0,5);ruler.append(mark)}
}
function dropIndex(e){const items=[...track.querySelectorAll('.nle-item')];const hit=items.find(el=>{const r=el.getBoundingClientRect();return e.clientX<r.left+r.width/2});return hit?Number(hit.dataset.index):timeline.length}
track.addEventListener('dragover',e=>{e.preventDefault();track.classList.add('is-over')});
track.addEventListener('dragleave',()=>track.classList.remove('is-over'));
track.addEventListener('drop',e=>{
    e.preventDefault();track.classList.remove('is-over');const data=e.dataTransfer.getData('text/plain');let at=dropIndex(e);
    if(data.startsWith('clip:')){addToTimeline(Number(data.slice(5)),at)}
    else if(data.startsWith('move:')){const from=Number(data.slice(5));const [id]=timeline.splice(from,1);if(at>from)at--;timeline.splice(at,0,id);selectedItem=at;save();render()}
});
function removeSelected(){if(selectedItem===null)return;timeline.splice(selectedItem,1);selectedItem=null;playIndex=-1;save();render()}
document.querySelector('[data-remove]').addEventListener('click',removeSelected);
document.addEventListener('keydown',e=>{if((e.key==='Delete'||e.key==='Backspace')&&document.activeElement?.classList.contains('nle-item')){e.preventDefault();removeSelected()}});

// Export = existing highlight merge, in timeline order (2-20 clips, no duplicates).
document.querySelector('[data-export]').addEventListener('click',()=>{
    const ids=[...new Set(timeline)];
    if(ids.length<2||ids.length>20){alert('Xuất video cần 2–20 pha khác nhau trên track Video chính.');return}
    if(ids.length!==timeline.length&&!confirm('Timeline có pha lặp lại; bản xuất chỉ giữ mỗi pha một lần. Tiếp tục?'))return;
    const form=document.querySelector('[data-export-form]');form.querySelectorAll('input[name^="clip_ids"],input[name^="order"]').forEach(i=>i.remove());
    ids.forEach((id,i)=>{for(const [name,value] of [['clip_ids[]',id],[`order[${id}]`,i+1]]){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input)}});
    form.submit();
});
render();
</script>
</body></html>
