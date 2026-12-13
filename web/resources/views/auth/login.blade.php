<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · Tử Chiến Clips</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-shell">
        <section class="brand-lockup"><span class="eyebrow">TỬ CHIẾN CLIPS</span><h1>Giữ pha hay,<br><em>xem lại thật.</em></h1><p>Upload VOD Free Fire, chờ worker quan sát rồi mở các clip review.</p></section>
        <section class="auth-card" aria-labelledby="login-title">
            <div class="card-heading"><span class="step-dot">01</span><h2 id="login-title">Đăng nhập</h2></div>
            @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
            <form method="post" action="{{ route('login.store') }}" class="stack-form">
                @csrf
                <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
                <label>Mật khẩu<input type="password" name="password" required autocomplete="current-password"></label>
                <label class="check-row"><input type="checkbox" name="remember" value="1"> Giữ đăng nhập</label>
                <button class="button button-primary" type="submit">Vào workspace</button>
            </form>
            <details class="register-panel"><summary>Tạo tài khoản local</summary>
                <form method="post" action="{{ route('register') }}" class="stack-form">
                    @csrf
                    <label>Tên hiển thị<input type="text" name="name" required autocomplete="name"></label>
                    <label>Email<input type="email" name="email" required autocomplete="email"></label>
                    <label>Mật khẩu<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
                    <label>Nhập lại mật khẩu<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
                    <button class="button button-secondary" type="submit">Tạo tài khoản</button>
                </form>
            </details>
        </section>
    </main>
</body>
</html>
