<!doctype html>
<html lang="vi" data-theme="light">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $project->name }} · Tử Chiến Clips</title><link rel="stylesheet" href="{{ route('app.css') }}"></head>
<body>
<header class="topbar"><a class="wordmark" href="{{ route('dashboard') }}">TỬ CHIẾN <span>CLIPS</span></a><div class="top-actions"><button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button><a class="text-button" href="{{ route('projects.index') }}">← Danh sách project</a></div></header>
<main class="workspace">
    <section class="section-head"><div><span class="section-kicker">PROJECT</span><h1>{{ $project->name }}</h1><p>Thư viện video và timeline sẽ được bổ sung ở các task tiếp theo.</p></div></section>
    @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('projects.update', $project) }}" class="upload-panel">@csrf @method('PUT')<label>Tên project <input name="name" maxlength="120" required value="{{ old('name', $project->name) }}"></label><button class="button button-primary" type="submit">Đổi tên</button></form>
</main>
<script>const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});</script>
</body></html>
