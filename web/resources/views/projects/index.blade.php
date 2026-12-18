<!doctype html>
<html lang="vi" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Project của bạn · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ route('app.css') }}">
</head>
<body class="redesign-page project-list-page">
<header class="project-list-nav">
    <a class="site-logo" href="{{ route('dashboard') }}"><span aria-hidden="true">✦</span> TỬ CHIẾN CLIPS</a>
    <div class="project-list-nav-actions">
        <a class="project-list-back" href="{{ route('dashboard') }}">← Về thư viện</a>
        <button class="theme-button" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối">◐</button>
    </div>
</header>
<main class="project-list-main">
    <div class="project-list-intro">
        <h1>Project của bạn</h1>
        <p>Mỗi project là một nơi để lưu video, chọn pha và dựng clip của bạn.</p>
    </div>

    <section class="project-create" aria-labelledby="create-title">
        <div class="project-create-copy">
            <div class="project-create-icon" aria-hidden="true">＋</div>
            <div><h2 id="create-title">Tạo project mới</h2><p>Đặt tên để bắt đầu. Bạn có thể đổi tên sau.</p></div>
        </div>
        @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('projects.store') }}" class="project-create-form">
            @csrf
            <label for="project-name">Tên project</label>
            <div class="project-create-fields">
                <input id="project-name" name="name" maxlength="120" required value="{{ old('name') }}" placeholder="Ví dụ: Highlight Tử Chiến">
                <button class="site-button site-button-primary" type="submit">Tạo project</button>
            </div>
        </form>
    </section>

    <section class="project-list-section" aria-labelledby="projects-title">
        <div class="project-list-heading"><h2 id="projects-title">Project đã tạo</h2><span>{{ $projects->count() }} project</span></div>
        <div class="project-list-grid">
            @forelse ($projects as $project)
                <a class="project-list-card" href="{{ route('projects.show', $project) }}">
                    <span class="project-card-icon" aria-hidden="true">▶</span>
                    <span class="project-card-content"><strong>{{ $project->name }}</strong><small>Cập nhật {{ $project->updated_at->format('d/m/Y') }}</small></span>
                    <span class="project-card-action">Mở project <span aria-hidden="true">→</span></span>
                </a>
            @empty
                <div class="project-list-empty"><strong>Chưa có project nào</strong><p>Đặt tên ở phía trên để tạo project đầu tiên của bạn.</p></div>
            @endforelse
        </div>
    </section>
</main>
<script>
const root=document.documentElement;const saved=localStorage.getItem('theme');if(saved)root.dataset.theme=saved;document.querySelector('[data-theme-toggle]').addEventListener('click',()=>{const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;localStorage.setItem('theme',next)});
</script>
</body>
</html>
