<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found (404) — {{ config('app.name', 'Pristine Agro') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('multicred_theme');
                if (theme === 'dark' || (!theme && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    <style>
        :root { --bg: #F8FAF9; --card: #FFFFFF; --text: #0F172A; --muted: #64748B; --border: #E2E8E4; --accent: #14532D; --accent-hover: #0F3F22; }
        html.dark { --bg: #090F0C; --card: #111A15; --text: #F8FAFC; --muted: #94A3B8; --border: #1E2C24; --accent: #059669; --accent-hover: #10B981; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, sans-serif;
            background: var(--bg); color: var(--text);
        }
        .card {
            width: 100%; max-width: 460px; background: var(--card); border: 1px solid var(--border);
            border-radius: 16px; padding: 40px 32px; text-align: center; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }
        .code { font-size: 3.5rem; font-weight: 800; line-height: 1; color: var(--accent); letter-spacing: -0.04em; margin: 12px 0 8px; }
        h1 { font-size: 1.25rem; margin: 0 0 10px; font-weight: 700; }
        p { font-size: 0.9rem; color: var(--muted); line-height: 1.55; margin: 0 0 24px; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; padding: 10px 18px;
            border-radius: 8px; font-size: 0.875rem; font-weight: 600; text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .btn-primary { background: var(--accent); color: #fff; }
        .btn-primary:hover { background: var(--accent-hover); }
        .btn-secondary { border: 1px solid var(--border); color: var(--text); background: transparent; }
        .btn-secondary:hover { background: rgba(100, 116, 139, 0.1); }
        img.logo { width: 48px; height: 48px; object-fit: contain; border-radius: 10px; }
    </style>
</head>
<body>
    <div class="card">
        @if(file_exists(public_path('logo.png')))
            <img src="{{ asset('logo.png') }}" alt="{{ config('app.name', 'Pristine Agro') }}" class="logo">
        @endif
        <div class="code">404</div>
        <h1>Page or Portal Not Found</h1>
        <p>The page or branch portal URL you requested does not exist or may have been moved. Please check the URL or return to a valid sign-in portal.</p>
        <div class="actions">
            <a href="{{ route('welcome') }}" class="btn btn-primary">Go to Home / Portal</a>
            <a href="{{ route('agent.login') }}" class="btn btn-secondary">Agent Login</a>
        </div>
    </div>
</body>
</html>
