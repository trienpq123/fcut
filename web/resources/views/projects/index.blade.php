<!doctype html>
<html lang="vi" data-theme="light">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Project · Tử Chiến Clips</title><link rel="stylesheet" href="{{ route('app.css') }}"></head>
<body>
<header class="topbar"><a class="wordmark" href="{{ route('dashboard') }}">TỬ CHIẾN <span>CLIPS</span></a><div class="top-actions"><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><a class="text-button" href="{{ route('dashboard') }}">← Về thư viện</a></div></header>
<main class="workspace">
    <section class="section-head"><div><span class="section-kicker">PROJECT</span><h1>Project của bạn</h1><p>Tạo project để chuẩn bị dựng video.</p></div></section>
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('projects.store') }}" class="upload-panel">@csrf<label>Tên project <input name="name" maxlength="120" required value="{{ old('name') }}"></label><button class="button button-primary" type="submit">Tạo project</button></form>
    <section class="library"><div class="clip-grid">@forelse ($projects as $project)<a class="clip-card" href="{{ route('projects.show', $project) }}"><strong>{{ $project->name }}</strong><small>Mở project ↗</small></a>@empty<p>Chưa có project nào.</p>@endforelse</div></section>
</main>
<script>const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});</script>
</body></html>
