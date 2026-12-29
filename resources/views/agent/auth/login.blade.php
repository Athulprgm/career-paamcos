@php
    $resolvedSocietyName = $societyName ?? 'Pristine Agro & Allied Multi State Co-operative Society Ltd.';
    $resolvedShortName = $societyShortName ?? config('app.name', 'PAAMCO');
    $resolvedRegNumber = $societyRegistrationNumber ?? 'MSCS/CR/1725/2026';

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
    $logoAsset = file_exists(public_path('images/mail/real-bank-logo.png'))
        ? asset('images/mail/real-bank-logo.png')
        : (file_exists(public_path('logo.png')) ? asset('logo.png') : null);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F0EFEA">
    <title>Agent Portal &bull; Sign In | {{ $resolvedShortName }}</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">

    <style>
        [hidden] { display: none !important; }
        :root {
            --bg: #f0efea;
            --tile: #ffffff;
            --input-bg: #f7f6f2;
            --ink-1: #141715;
            --ink-2: #5c635e;
            --ink-3: #8c938e;
            --border: #dfddd5;
            --accent: #0d6a3c;
            --accent-soft: #e9f5ee;
            --btn: #141715;
            --btn-hover: #0b4a2b;
            --ring: rgba(13, 106, 60, 0.16);
            color-scheme: light;
        }

        :root[data-theme="dark"] {
            --bg: #0c0e0d;
            --tile: #141816;
            --input-bg: #1b211e;
            --ink-1: #f2f4f3;
            --ink-2: #9ba59f;
            --ink-3: #68736c;
            --border: #232b26;
            --accent: #34d399;
            --accent-soft: rgba(52, 211, 153, 0.12);
            --btn: #10b981;
            --btn-hover: #059669;
            --ring: rgba(52, 211, 153, 0.22);
            color-scheme: dark;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            background: var(--bg);
            color: var(--ink-1);
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px 18px 36px;
            -webkit-font-smoothing: antialiased;
        }

        .container {
            width: 100%;
            max-width: 920px;
            animation: enter 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        @keyframes enter {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* TOP SWISS BAR */
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
            padding: 0 4px;
        }

        .brand-row {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-row img {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            object-fit: cover;
            background: #ffffff;
            border: 1px solid var(--border);
        }

        .brand-title {
            font-family: 'Manrope', sans-serif;
            font-size: 13.5px;
            font-weight: 800;
            letter-spacing: -0.015em;
            color: var(--ink-1);
            line-height: 1.25;
        }

        .brand-sub {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10.5px;
            color: var(--ink-3);
            margin-top: 2px;
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .reg-pill {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.05em;
            color: var(--ink-2);
            background: var(--tile);
            border: 1px solid var(--border);
            border-radius: 999px;
            padding: 6px 12px;
        }

        .theme-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: 1px solid var(--border);
            background: var(--tile);
            color: var(--ink-2);
            display: grid;
            place-items: center;
            cursor: pointer;
            transition: color 0.15s, transform 0.15s;
        }

        .theme-btn:hover {
            color: var(--ink-1);
            transform: rotate(12deg);
        }

        /* BENTO STAGE */
        .bento-grid {
            display: grid;
            grid-template-columns: 1.08fr 0.92fr;
            gap: 16px;
            align-items: stretch;
        }

        /* LEFT: SIGN-IN SHEET */
        .auth-tile {
            background: var(--tile);
            border: 1px solid var(--border);
            border-radius: 24px;
            padding: 36px 34px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--accent);
            margin-bottom: 10px;
        }

        .eyebrow::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--accent);
        }

        h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: var(--ink-1);
            margin-bottom: 6px;
        }

        .sub {
            font-size: 13.5px;
            line-height: 1.55;
            color: var(--ink-2);
            margin-bottom: 24px;
        }

        .alert {
            padding: 11px 14px;
            border-radius: 12px;
            font-size: 12.5px;
            line-height: 1.45;
            margin-bottom: 18px;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
            border: 1px solid rgba(239, 68, 68, 0.22);
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
            border: 1px solid rgba(16, 185, 129, 0.22);
        }

        .field {
            margin-bottom: 16px;
        }

        .field-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }

        label {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink-1);
        }

        .link {
            font-size: 12px;
            font-weight: 600;
            color: var(--accent);
            text-decoration: none;
        }

        .link:hover {
            text-decoration: underline;
        }

        .input-box {
            position: relative;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: var(--input-bg);
            color: var(--ink-1);
            font: 500 14px 'DM Sans', sans-serif;
            outline: none;
            transition: border-color 0.18s, box-shadow 0.18s, background 0.18s;
        }

        input.has-eye {
            padding-right: 42px;
        }

        input::placeholder {
            color: var(--ink-3);
            font-weight: 400;
        }

        input:focus {
            background: var(--tile);
            border-color: var(--accent);
            box-shadow: 0 0 0 4px var(--ring);
        }

        .eye {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            width: 34px;
            height: 34px;
            border: 0;
            background: transparent;
            color: var(--ink-3);
            border-radius: 8px;
            display: grid;
            place-items: center;
            cursor: pointer;
        }

        .eye:hover {
            color: var(--ink-1);
        }

        [hidden] {
            display: none !important;
        }

        .field-error {
            color: #dc2626;
            font-size: 12px;
            margin-top: 5px;
        }

        .caps-hint {
            font-size: 11px;
            font-weight: 600;
            color: #d97706;
            margin-top: 5px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0 22px;
            font-size: 13px;
            color: var(--ink-2);
            cursor: pointer;
            user-select: none;
        }

        .remember input {
            width: 15px;
            height: 15px;
            accent-color: var(--accent);
            cursor: pointer;
        }

        .btn {
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 12px;
            background: var(--btn);
            color: #ffffff;
            font-family: 'Manrope', sans-serif;
            font-size: 14.5px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            transition: background 0.18s, transform 0.1s, opacity 0.15s;
        }

        :root[data-theme="dark"] .btn {
            color: #052e16;
        }

        .btn:hover {
            background: var(--btn-hover);
        }

        .btn:hover .arrow {
            transform: translateX(3px);
        }

        .btn:active {
            transform: scale(0.99);
        }

        .btn:disabled {
            opacity: 0.72;
            cursor: wait;
        }

        .arrow {
            transition: transform 0.18s ease;
        }

        .spinner {
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* RIGHT: CREATIVE INTERACTIVE LIVE PASS BENTO */
        .right-stack {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .live-pass {
            flex: 1;
            position: relative;
            border-radius: 24px;
            padding: 28px;
            background:
                radial-gradient(circle at 86% 16%, rgba(52, 211, 153, 0.28) 0%, rgba(16, 185, 129, 0.05) 42%, transparent 70%),
                linear-gradient(145deg, #0d3b25 0%, #072315 58%, #04150d 100%);
            color: #f8fafc;
            border: 1px solid rgba(110, 231, 183, 0.18);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.25s ease-out;
            transform-style: preserve-3d;
        }

        .live-pass::after {
            content: "";
            position: absolute;
            right: -60px;
            bottom: -70px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            border: 1px solid rgba(217, 184, 108, 0.16);
            box-shadow: 0 0 0 34px rgba(255, 255, 255, 0.025), 0 0 0 68px rgba(255, 255, 255, 0.015);
            pointer-events: none;
        }

        .pass-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            z-index: 1;
        }

        .pass-badge {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #a7f3d0;
            background: rgba(16, 185, 129, 0.16);
            border: 1px solid rgba(110, 231, 183, 0.25);
            padding: 5px 10px;
            border-radius: 999px;
        }

        .pass-lock {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10.5px;
            color: #86efac;
            opacity: 0.85;
            transition: color 0.2s;
        }

        .pass-lock.ready {
            color: #fde68a;
        }

        .pass-mid {
            margin: 34px 0 28px;
            position: relative;
            z-index: 1;
        }

        .pass-label {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 9.5px;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #7ca890;
            margin-bottom: 8px;
        }

        .pass-id {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 20px;
            font-weight: 600;
            letter-spacing: 0.08em;
            color: #ffffff;
            word-break: break-all;
            min-height: 28px;
        }

        .pass-bottom {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 16px;
            position: relative;
            z-index: 1;
        }

        .pass-meta-val {
            font-family: 'Manrope', sans-serif;
            font-size: 12.5px;
            font-weight: 700;
            color: #e2e8f0;
            margin-top: 2px;
        }

        .mini-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .mini-tile {
            background: var(--tile);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 18px 20px;
        }

        .mini-kicker {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--accent);
            margin-bottom: 6px;
        }

        .mini-val {
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 800;
            color: var(--ink-1);
            letter-spacing: -0.015em;
        }

        .mini-desc {
            font-size: 11.5px;
            color: var(--ink-2);
            margin-top: 3px;
        }

        .login-footer {
            margin-top: 20px;
            padding: 12px 4px 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 11.5px;
            color: var(--ink-3);
        }

        .policy-links {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .policy-links a {
            color: var(--ink-2);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.15s;
        }

        .policy-links a:hover {
            color: var(--accent);
            text-decoration: underline;
        }

        @media (max-width: 820px) {
            .bento-grid {
                grid-template-columns: 1fr;
            }
            .right-stack {
                display: none;
            }
            .reg-pill {
                display: none;
            }
            .auth-tile {
                padding: 28px 22px;
            }
            .login-footer {
                justify-content: center;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">

        <!-- TOP BAR -->
        <header class="topbar">
            <a href="{{ route('welcome') }}" class="brand-row" style="text-decoration: none; color: inherit;">
                @if($logoAsset)
                    <img src="{{ $logoAsset }}" alt="{{ $resolvedSocietyName }}">
                @endif
                <div>
                    <div class="brand-title">{{ $resolvedSocietyName }}</div>
                    <div class="brand-sub">Common Agent Workspace</div>
                </div>
            </a>
            <div class="top-actions">
                @if($resolvedRegNumber)
                    <span class="reg-pill">{{ $resolvedRegNumber }}</span>
                @endif
                <button type="button" class="theme-btn" id="themeToggle" title="Toggle theme" aria-label="Toggle theme">
                    <svg id="sunIcon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    <svg id="moonIcon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
            </div>
        </header>

        <!-- BENTO STAGE -->
        <div class="bento-grid">

            <!-- LEFT: SIGN-IN FORM -->
            <main class="auth-tile">
                <div class="eyebrow">Free Field Access</div>
                <h1>Agent Portal</h1>
                <p class="sub">Sign in with your Agent ID, Member Code, or registered email.</p>

                @if($topAlertError)
                    <div class="alert alert-error" role="alert">{{ $topAlertError }}</div>
                @endif

                @if(session('success') || session('status'))
                    <div class="alert alert-success" role="alert">{{ session('success') ?? session('status') }}</div>
                @endif

                <form method="POST" action="{{ route('agent.login.post') }}" id="agentLoginForm" novalidate>
                    @csrf

                    <div class="field">
                        <div class="field-head">
                            <label for="uid">Agent ID, Member Code or email</label>
                        </div>
                        <div class="input-box">
                            <input
                                id="uid"
                                name="login"
                                type="text"
                                autocomplete="username"
                                autofocus
                                value="{{ old('login', old('email')) }}"
                                placeholder="AGT202600147 or agent@example.com"
                                required
                            >
                        </div>
                        @if($showLoginFieldError)
                            <div class="field-error">{{ $loginError }}</div>
                        @endif
                    </div>

                    <div class="field">
                        <div class="field-head">
                            <label for="pw">Password</label>
                            <a href="{{ route('password.request', ['portal' => 'agent']) }}" class="link">Forgot password?</a>
                        </div>
                        <div class="input-box">
                            <input
                                id="pw"
                                name="password"
                                type="password"
                                class="has-eye"
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                required
                            >
                            <button class="eye" id="eye" type="button" aria-label="Show password" aria-pressed="false">
                                <svg id="e1" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg id="e2" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 4.4-1M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                            </button>
                        </div>
                        @if($passwordError)
                            <div class="field-error">{{ $passwordError }}</div>
                        @endif
                        <div id="capsHint" class="caps-hint" hidden>Caps Lock is on</div>
                    </div>

                    <label class="remember">
                        <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                        <span>Remember this session</span>
                    </label>

                    <button class="btn" type="submit" id="submitAgentLoginBtn">
                        <svg id="submitSpinner" class="spinner" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden><circle cx="12" cy="12" r="10" stroke-opacity=".25"/><path d="M12 2a10 10 0 0 1 10 10" stroke-linecap="round"/></svg>
                        <span id="btnText">Sign In to Agent Portal</span>
                        <svg id="btnArrow" class="arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </button>
                </form>
            </main>

            <!-- RIGHT: INTERACTIVE LIVE AGENT PASS + MINI BENTO -->
            <aside class="right-stack" aria-hidden="true">
                <div class="live-pass" id="livePass">
                    <div class="pass-top">
                        <span class="pass-badge">Digital Pass</span>
                        <span class="pass-lock" id="passLock">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <span id="passLockText">Awaiting Key</span>
                        </span>
                    </div>

                    <div class="pass-mid">
                        <div class="pass-label">Active Identifier</div>
                        <div class="pass-id" id="livePassId">AGT &middot;&middot;&middot;&middot; &middot;&middot;&middot;&middot;</div>
                    </div>

                    <div class="pass-bottom">
                        <div>
                            <div class="pass-label" style="margin-bottom: 2px;">Operating Mode</div>
                            <div class="pass-meta-val">Free Field Advisor</div>
                        </div>
                        <div style="text-align: right;">
                            <div class="pass-label" style="margin-bottom: 2px;">Society</div>
                            <div class="pass-meta-val">{{ $resolvedShortName }}</div>
                        </div>
                    </div>
                </div>

                <div class="mini-row">
                    <div class="mini-tile">
                        <div class="mini-kicker">01 &middot; Security</div>
                        <div class="mini-val">Encrypted Auth</div>
                        <div class="mini-desc">Protected private session</div>
                    </div>
                    <div class="mini-tile">
                        <div class="mini-kicker">02 &middot; Mobility</div>
                        <div class="mini-val">Zero Branch Lock</div>
                        <div class="mini-desc">Sign in from anywhere</div>
                    </div>
                </div>
            </aside>

        </div>

        <footer class="login-footer">
            <span>&copy; {{ date('Y') }} {{ $resolvedShortName }}</span>
            <nav class="policy-links" aria-label="Privacy policies">
                <a href="{{ route('app.download') }}">Download App</a>
                <span aria-hidden="true">&bull;</span>
                <a href="{{ route('privacy-policy.software') }}">Software Privacy Policy</a>
                <span aria-hidden="true">&bull;</span>
                <a href="{{ route('privacy-policy.app') }}">App Privacy Policy</a>
            </nav>
        </footer>
    </div>

    <script>
    (function () {
        var root = document.documentElement;
        var themeToggle = document.getElementById('themeToggle');
        var sunIcon = document.getElementById('sunIcon');
        var moonIcon = document.getElementById('moonIcon');

        function applyTheme(theme) {
            if (theme === 'dark') {
                root.setAttribute('data-theme', 'dark');
                if (sunIcon) {
                    sunIcon.removeAttribute('hidden');
                    sunIcon.style.display = 'block';
                }
                if (moonIcon) {
                    moonIcon.setAttribute('hidden', '');
                    moonIcon.style.display = 'none';
                }
            } else {
                root.removeAttribute('data-theme');
                if (sunIcon) {
                    sunIcon.setAttribute('hidden', '');
                    sunIcon.style.display = 'none';
                }
                if (moonIcon) {
                    moonIcon.removeAttribute('hidden');
                    moonIcon.style.display = 'block';
                }
            }
        }

        try {
            if (localStorage.getItem('agent_login_theme') === 'dark') applyTheme('dark');
        } catch (e) {}

        if (themeToggle) {
            themeToggle.addEventListener('click', function () {
                var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                applyTheme(next);
                try { localStorage.setItem('agent_login_theme', next); } catch (e) {}
            });
        }

        // Live Interactive Digital Pass Sync
        var uid = document.getElementById('uid');
        var pw = document.getElementById('pw');
        var livePassId = document.getElementById('livePassId');
        var passLock = document.getElementById('passLock');
        var passLockText = document.getElementById('passLockText');
        var livePass = document.getElementById('livePass');

        if (uid && livePassId) {
            var syncId = function () {
                var val = uid.value.trim();
                if (!val) {
                    livePassId.innerHTML = 'AGT &middot;&middot;&middot;&middot; &middot;&middot;&middot;&middot;';
                } else {
                    livePassId.textContent = val.length > 22 ? val.slice(0, 22) + '…' : val.toUpperCase();
                }
            };
            uid.addEventListener('input', syncId);
            syncId();
        }

        if (pw && passLock && passLockText) {
            pw.addEventListener('input', function () {
                var ready = pw.value.length >= 6;
                passLock.classList.toggle('ready', ready);
                passLockText.textContent = ready ? 'Passkey Ready' : (pw.value.length > 0 ? 'Entering Key…' : 'Awaiting Key');
            });
        }

        // Subtle 3D tilt on the Digital Pass
        if (livePass) {
            livePass.addEventListener('mousemove', function (e) {
                var rect = livePass.getBoundingClientRect();
                var x = (e.clientX - rect.left) / rect.width - 0.5;
                var y = (e.clientY - rect.top) / rect.height - 0.5;
                livePass.style.transform = 'perspective(700px) rotateY(' + (x * 7).toFixed(2) + 'deg) rotateX(' + (-y * 7).toFixed(2) + 'deg)';
            });
            livePass.addEventListener('mouseleave', function () {
                livePass.style.transform = 'perspective(700px) rotateY(0deg) rotateX(0deg)';
            });
        }

        // Eye toggle
        var eye = document.getElementById('eye');
        var e1 = document.getElementById('e1');
        var e2 = document.getElementById('e2');
        if (eye && pw) {
            eye.addEventListener('click', function () {
                var show = pw.type === 'password';
                pw.type = show ? 'text' : 'password';
                if (e1) e1.hidden = show;
                if (e2) e2.hidden = !show;
                eye.setAttribute('aria-pressed', String(show));
                pw.focus();
            });
        }

        // Caps Lock
        var capsHint = document.getElementById('capsHint');
        if (pw && capsHint) {
            var checkCaps = function (e) {
                capsHint.hidden = !(e.getModifierState && e.getModifierState('CapsLock'));
            };
            pw.addEventListener('keydown', checkCaps);
            pw.addEventListener('keyup', checkCaps);
            pw.addEventListener('blur', function () { capsHint.hidden = true; });
        }

        // Submit loading state
        var form = document.getElementById('agentLoginForm');
        var submitBtn = document.getElementById('submitAgentLoginBtn');
        var spinner = document.getElementById('submitSpinner');
        var arrow = document.getElementById('btnArrow');
        var btnText = document.getElementById('btnText');
        if (form && submitBtn) {
            form.addEventListener('submit', function () {
                if (submitBtn.disabled) return false;
                submitBtn.disabled = true;
                if (spinner) spinner.hidden = false;
                if (arrow) arrow.hidden = true;
                if (btnText) btnText.textContent = 'Signing in...';
            });
            window.addEventListener('pageshow', function () {
                submitBtn.disabled = false;
                if (spinner) spinner.hidden = true;
                if (arrow) arrow.hidden = false;
                if (btnText) btnText.textContent = 'Sign In to Agent Portal';
            });
        }
    })();
    </script>
</body>
</html>
