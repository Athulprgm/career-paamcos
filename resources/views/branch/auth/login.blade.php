@php
    $resolvedSocietyName = $societyName ?? 'Pristine Agro & Allied Multi State Co-operative Society Ltd.';
    $resolvedShortName = $societyShortName ?? config('app.name', 'PAAMCO');
    $resolvedRegNumber = $societyRegistrationNumber ?? null;

    $loginError = $errors->first('login') ?: $errors->first('email');
    $passwordError = $errors->first('password');
    $isMissingLoginError = is_string($loginError) && str_starts_with($loginError, 'Please provide');
    $topAlertError = session('error');
    if (! $topAlertError && $loginError && ! $isMissingLoginError) {
        $topAlertError = $loginError;
    }
    if (! $topAlertError && $errors->any() && ! $isMissingLoginError && ! $passwordError) {
        $topAlertError = $errors->first();
    }
    $showLoginFieldError = $loginError && ($isMissingLoginError || $loginError !== $topAlertError);
    $hasAuthFailure = (bool) ($loginError && ! $isMissingLoginError);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#07110d">
    <title>{{ $branch->name }} &bull; Branch Sign In | {{ $resolvedShortName }}</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

    <!-- Google Fonts: Instrument Serif & Manrope -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg: #07110d;
            --text: #ecf2ee;
            --muted: #8ea39a;
            --ph: #5f756b;
            --line: #1f332b;
            --wm: #14251e;
            --accent: #d9b86c;
            --btn: #ecf2ee;
            --on-btn: #07110d;
            --ring: rgba(217, 184, 108, .22);
            color-scheme: dark;
            box-sizing: border-box;
            padding-top: env(safe-area-inset-top, 0px);
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }

        :root[data-theme="light"] {
            --bg: #f5f7f6;
            --text: #0a1c16;
            --muted: #5f706a;
            --ph: #8c9a94;
            --line: #d6dedb;
            --wm: #dfe6e3;
            --accent: #0b6b4f;
            --btn: #0a1c16;
            --on-btn: #f5f7f6;
            --ring: rgba(11, 107, 79, .18);
            color-scheme: light;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            min-height: 100%;
        }

        body {
            background: var(--bg);
            color: var(--text);
            font: 400 15px/1.55 'Manrope', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            transition: background .25s ease, color .25s ease;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Background Watermark */
        .wm {
            position: absolute;
            inset: 0;
            display: grid;
            place-items: center;
            pointer-events: none;
            user-select: none;
            overflow: hidden;
            z-index: 0;
        }

        .wm span {
            font: 400 clamp(100px, 24vw, 380px)/1 "Instrument Serif", serif;
            letter-spacing: .02em;
            color: transparent;
            -webkit-text-stroke: 1.5px var(--wm);
            transition: color .4s, -webkit-text-stroke-color .4s, transform .3s ease-out;
            white-space: nowrap;
        }

        .wm.match span {
            color: color-mix(in srgb, var(--accent) 14%, transparent);
            -webkit-text-stroke-color: var(--accent);
        }

        /* Cover Image Banner on Top */
        .cover {
            width: 100%;
            height: clamp(210px, 30vh, 280px);
            position: relative;
            background-color: #04261c;
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            overflow: hidden;
            border-bottom: 1px solid var(--line);
            z-index: 1;
        }

        .cover::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(3, 20, 15, 0.05) 50%, rgba(7, 17, 13, 0.75) 100%);
            pointer-events: none;
        }

        :root[data-theme="light"] .cover::after {
            background: linear-gradient(180deg, rgba(245, 247, 246, 0.02) 50%, rgba(245, 247, 246, 0.55) 100%);
        }

        /* Header / Branding below cover */
        header, main {
            position: relative;
            z-index: 2;
        }

        header {
            display: flex;
            align-items: center;
            padding: 24px 32px 14px;
            max-width: 1100px;
            width: 100%;
            margin: 0 auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font: 600 14px/1.25 'Manrope', sans-serif;
            text-decoration: none;
            color: var(--text);
            transition: opacity .2s;
        }

        .brand:hover {
            opacity: .88;
        }

        .brand img {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: block;
            object-fit: cover;
            border: 1px solid var(--line);
            background: #fff;
        }

        .brand-fallback {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--accent);
            color: var(--on-btn);
            font-weight: 700;
            font-size: 18px;
        }

        /* Main Form Area */
        main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px 24px 48px;
        }

        form {
            width: 100%;
            max-width: 400px;
            margin: 0 auto;
        }

        h1 {
            margin: 0 0 10px;
            font: 400 clamp(42px, 6vw, 58px)/1 "Instrument Serif", serif;
            letter-spacing: -.015em;
            text-align: center;
            color: var(--text);
        }

        .sub {
            margin: 0 0 36px;
            color: var(--muted);
            text-align: center;
            font-size: 14px;
            line-height: 1.5;
        }

        /* Alerts */
        .alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 24px;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.12);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.28);
        }

        .alert-warn {
            background: rgba(245, 158, 11, 0.12);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.28);
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.28);
        }

        .field-error {
            color: #ef4444;
            font-size: 12px;
            font-weight: 500;
            margin-top: 6px;
        }

        /* Inputs */
        label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 4px;
            color: var(--text);
        }

        .row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
        }

        .f {
            position: relative;
            margin-bottom: 8px;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            height: 50px;
            background: transparent;
            color: var(--text);
            border: 0;
            border-bottom: 1.5px solid var(--line);
            border-radius: 0;
            padding: 0 40px 0 0;
            font: 500 16px 'Manrope', sans-serif;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        input::placeholder {
            color: var(--ph);
            font-weight: 400;
        }

        input:focus {
            border-color: var(--accent);
            box-shadow: 0 1.5px 0 var(--accent);
        }

        [hidden] {
            display: none !important;
        }

        .eye svg[hidden] {
            display: none !important;
        }

        .eye {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: none;
            color: var(--muted);
            border-radius: 10px;
            cursor: pointer;
            transition: color .2s;
        }

        .eye:hover {
            color: var(--text);
        }

        .caps-hint {
            font-size: 11px;
            font-weight: 700;
            color: #f59e0b;
            letter-spacing: .04em;
            margin-top: 4px;
        }

        a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
            transition: color .2s;
        }

        a:hover {
            text-decoration: underline;
        }

        .check {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 22px 0 28px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            user-select: none;
        }

        .check input {
            width: 18px;
            height: 18px;
            margin: 0;
            accent-color: var(--accent);
            cursor: pointer;
        }

        .btn {
            width: 100%;
            height: 54px;
            border: 0;
            border-radius: 999px;
            background: var(--btn);
            color: var(--on-btn);
            font: 700 15px 'Manrope', sans-serif;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: opacity .2s, transform .1s, background .2s;
        }

        .btn:hover {
            opacity: .92;
        }

        .btn:active {
            transform: scale(.99);
        }

        .btn:disabled {
            opacity: .7;
            cursor: wait;
        }

        .spinner {
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border-width: 0;
        }

        .branch-footer {
            position: relative;
            z-index: 2;
            padding: 18px 24px 28px;
            text-align: center;
            font-size: 12px;
            color: var(--muted);
        }

        .branch-footer nav {
            margin-top: 6px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .branch-footer a {
            color: var(--muted);
            font-weight: 500;
            text-decoration: none;
        }

        .branch-footer a:hover {
            color: var(--accent);
            text-decoration: underline;
        }

        @media (max-width: 520px) {
            header {
                padding: 16px 20px;
            }
            .brand span {
                max-width: 160px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>

    <!-- Watermark Background -->
    <div class="wm" id="wm" aria-hidden="true">
        <span>{{ $branch->code }}</span>
    </div>

    <!-- Top Cover Image Banner -->
    <div class="cover" id="cover"></div>

    <!-- Branding -->
    <header>
        <a class="brand" href="{{ route('login') }}" title="{{ $resolvedSocietyName }}">
            @if(file_exists(public_path('logo.png')))
                <img src="{{ asset('logo.png') }}" alt="PAAMCO logo">
            @elseif(file_exists(public_path('logo-transparent.png')))
                <img src="{{ asset('logo-transparent.png') }}" alt="PAAMCO logo">
            @else
                <div class="brand-fallback">{{ substr($resolvedShortName, 0, 1) }}</div>
            @endif
            <span>PAAMCO Multi-State<br>Banking System</span>
        </a>
    </header>

    <!-- Main Sign In Form Area -->
    <main>
        <form method="POST" action="{{ route('branch.login.post', ['code' => $branch->code]) }}" id="f" novalidate>
            @csrf

            <!-- Semantic Marker for Screen Readers & Tests -->
            <span class="sr-only">Branch Sign In</span>

            <h1>{{ $branch->name }}</h1>
            <p class="sub">Sign in with your branch administrator, staff or agent credentials.</p>

            <!-- Status & Error Alerts -->
            @if(! $branch->is_active)
                <div class="alert alert-warn" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <div><strong>Notice:</strong> This branch is currently marked as inactive. Only authorized administrators may log in.</div>
                </div>
            @endif

            @if($topAlertError)
                <div class="alert alert-error" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <div>{{ $topAlertError }}</div>
                </div>
            @endif

            @if(session('success') || session('status'))
                <div class="alert alert-success" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <div>{{ session('success') ?? session('status') }}</div>
                </div>
            @endif

            <!-- Identifier Field -->
            <label for="uid">User ID, email or branch code</label>
            <div class="f">
                <input
                    id="uid"
                    name="login"
                    type="text"
                    autocomplete="username"
                    autofocus
                    value="{{ old('login', old('email')) }}"
                    placeholder="{{ $branch->email ?: 'kl14@gmail.com' }} or {{ $branch->code }}"
                    required
                >
            </div>
            @if($showLoginFieldError)
                <div class="field-error">{{ $loginError }}</div>
            @endif

            <div style="height: 20px"></div>

            <!-- Password Field -->
            <div class="row">
                <label for="pw">Password</label>
                <a href="{{ route('password.request', ['portal' => 'branch', 'branch' => $branch->code]) }}" style="font-size: 13px">Forgot password?</a>
            </div>
            <div class="f">
                <input
                    id="pw"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    placeholder="Enter your portal password"
                    required
                >
                <button class="eye" id="eye" type="button" aria-label="Show password" aria-pressed="false">
                    <svg id="e1" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: block;"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg id="e2" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden style="display: none;"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 4.4-1M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                </button>
            </div>
            @if($passwordError)
                <div class="field-error">{{ $passwordError }}</div>
            @endif
            <div id="capsHint" class="caps-hint" hidden>CAPS LOCK IS ON</div>

            <!-- Remember Session -->
            <label class="check">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                <span>Remember this session</span>
            </label>

            <!-- Submit Button -->
            <button class="btn" type="submit" id="submitBranchLoginBtn">
                <svg id="submitSpinner" class="spinner" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden><circle cx="12" cy="12" r="10" stroke-opacity=".25"/><path d="M12 2a10 10 0 0 1 10 10" stroke-linecap="round"/></svg>
                <span id="btnText">Sign In to {{ $branch->name }}</span>
                <svg id="btnArrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
        </form>
    </main>

    <footer class="branch-footer">
        <p>&copy; {{ date('Y') }} {{ $resolvedShortName }}</p>
        <nav aria-label="Privacy policies">
            <a href="{{ route('privacy-policy.software') }}">Software Privacy Policy</a>
            <span aria-hidden="true">&bull;</span>
            <a href="{{ route('privacy-policy.app') }}">App Privacy Policy</a>
        </nav>
    </footer>

    <!-- Interactive Script Layer -->
    <script>
    (function () {
        var r = document.documentElement;

        try {
            var savedTheme = localStorage.getItem('theme') || localStorage.getItem('multicred_theme');
            if (savedTheme) {
                r.setAttribute('data-theme', savedTheme);
            }
        } catch (e) {}

        // Password Show / Hide
        var pw = document.getElementById('pw');
        var eye = document.getElementById('eye');
        var e1 = document.getElementById('e1');
        var e2 = document.getElementById('e2');
        if (eye && pw) {
            eye.onclick = function () {
                var show = pw.type === 'password';
                pw.type = show ? 'text' : 'password';
                if (e1) {
                    e1.hidden = show;
                    e1.style.display = show ? 'none' : 'block';
                }
                if (e2) {
                    e2.hidden = !show;
                    e2.style.display = show ? 'block' : 'none';
                }
                eye.setAttribute('aria-pressed', String(show));
                eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                pw.focus();
            };
        }

        // Caps Lock Indicator
        var capsHint = document.getElementById('capsHint');
        if (pw && capsHint) {
            var checkCaps = function (e) {
                if (e.getModifierState && e.getModifierState('CapsLock')) {
                    capsHint.hidden = false;
                } else {
                    capsHint.hidden = true;
                }
            };
            pw.addEventListener('keydown', checkCaps);
            pw.addEventListener('keyup', checkCaps);
            pw.addEventListener('blur', function () {
                capsHint.hidden = true;
            });
        }

        // Watermark live highlight
        var uid = document.getElementById('uid');
        var wm = document.getElementById('wm');
        var branchCode = '{{ strtoupper($branch->code) }}';
        if (uid && wm) {
            uid.addEventListener('input', function () {
                var val = uid.value.trim().toUpperCase();
                wm.classList.toggle('match', val === branchCode);
            });
        }

        // Top Cover Graphic
        var defaultArt = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 360" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="s" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#04261c"/><stop offset=".55" stop-color="#0d5a43"/><stop offset="1" stop-color="#e9cf8f"/></linearGradient></defs><rect width="1200" height="360" fill="url(#s)"/><circle cx="850" cy="180" r="140" fill="#f6e2a3" opacity=".9"/><path d="M0 240C200 180 400 270 600 220S950 180 1200 230V360H0Z" fill="#0b5a42"/><path d="M0 270C220 220 450 300 700 250S1050 230 1200 270V360H0Z" fill="#08432f"/><path d="M0 300C240 260 500 330 750 280S1050 260 1200 300V360H0Z" fill="#052e21"/><path d="M0 330C280 300 550 350 800 320S1100 300 1200 330V360H0Z" fill="#03190f"/></svg>';
        var coverEl = document.getElementById('cover');
        if (coverEl) {
            coverEl.style.backgroundImage = 'url("data:image/svg+xml,' + encodeURIComponent(defaultArt) + '")';
        }

        // Submit Button Loading State
        var form = document.getElementById('f');
        var submitBtn = document.getElementById('submitBranchLoginBtn');
        var spinner = document.getElementById('submitSpinner');
        var arrow = document.getElementById('btnArrow');
        var btnText = document.getElementById('btnText');

        if (form && submitBtn) {
            form.onsubmit = function () {
                if (submitBtn.disabled) return false;
                submitBtn.disabled = true;
                if (spinner) spinner.hidden = false;
                if (arrow) arrow.hidden = true;
                if (btnText) btnText.textContent = 'Signing in...';
                return true;
            };

            window.addEventListener('pageshow', function () {
                submitBtn.disabled = false;
                if (spinner) spinner.hidden = true;
                if (arrow) arrow.hidden = false;
                if (btnText) btnText.textContent = 'Sign In to {{ addslashes($branch->name) }}';
            });
        }
    })();
    </script>
</body>
</html>
