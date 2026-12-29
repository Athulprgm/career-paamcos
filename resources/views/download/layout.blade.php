<!DOCTYPE html>
<html lang="en" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#14532D">
    <title>@yield('title') — {{ $societyShortName }}</title>
    <meta name="description" content="@yield('meta_description', 'Official Android mobile application download portal for ' . $societyName . ' field agents.')">
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Pre-paint Theme Initialization (shared across portal pages) -->
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('multicred_theme');
                if (!theme) {
                    theme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
                }
                var metaTheme = document.querySelector('meta[name="theme-color"]');
                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                    document.documentElement.setAttribute('data-bs-theme', 'dark');
                    if (metaTheme) metaTheme.setAttribute('content', '#090F0C');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.setAttribute('data-theme', 'light');
                    document.documentElement.setAttribute('data-bs-theme', 'light');
                    if (metaTheme) metaTheme.setAttribute('content', '#14532D');
                }
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            color-scheme: light;
            --dl-bg: #F8FAFC;
            --dl-ink: #0F172A;
        }

        html.dark,
        [data-theme="dark"] {
            color-scheme: dark;
            --dl-bg: #090F0C;
            --dl-ink: #F8FAFC;
        }

        body {
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--dl-bg);
            color: var(--dl-ink);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .theme-icon-sun { display: none; }
        .theme-icon-moon { display: inline-flex; }
        html.dark .theme-icon-sun { display: inline-flex; }
        html.dark .theme-icon-moon { display: none; }
    </style>
</head>
<body class="min-h-screen flex flex-col transition-colors duration-200">

    <!-- Sticky Official Header -->
    <header class="sticky top-0 z-30 border-b border-gray-200/80 dark:border-white/10 bg-white/90 dark:bg-[#0D1611]/90 backdrop-blur-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('app.download') }}" class="flex items-center gap-3 min-w-0 group" title="{{ $societyName }}">
                @if(file_exists(public_path('images/mail/real-bank-logo.png')))
                    <img src="{{ asset('images/mail/real-bank-logo.png') }}" alt="{{ $societyShortName }} Logo" class="w-9 h-9 rounded-full object-contain bg-white border border-gray-200 dark:border-white/10 shrink-0 transition-transform group-hover:scale-105">
                @elseif(file_exists(public_path('logo.png')))
                    <img src="{{ asset('logo.png') }}" alt="{{ $societyShortName }} Logo" class="w-9 h-9 rounded-full object-contain bg-white border border-gray-200 dark:border-white/10 shrink-0 transition-transform group-hover:scale-105">
                @else
                    <div class="w-9 h-9 rounded-lg bg-emerald-700 text-white flex items-center justify-center font-bold text-sm shrink-0">
                        {{ substr($societyShortName, 0, 1) }}
                    </div>
                @endif
                <div class="min-w-0">
                    <div class="text-sm font-bold tracking-tight text-gray-900 dark:text-white truncate">
                        {{ $societyShortName }}
                    </div>
                    <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate hidden sm:block">
                        Official App Download Center
                    </div>
                </div>
            </a>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a
                    href="{{ route('agent.login') }}"
                    class="hidden sm:inline-flex items-center gap-1.5 h-8 px-3 rounded-lg text-xs font-medium bg-white dark:bg-[#15221B] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-white/10 transition-colors"
                >
                    <span>Agent Login</span>
                </a>

                <button
                    type="button"
                    id="themeToggleBtn"
                    aria-label="Toggle Light or Dark Theme"
                    aria-pressed="false"
                    title="Switch Light / Dark Theme"
                    class="inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg text-xs font-medium cursor-pointer bg-white dark:bg-[#15221B] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-white/10 transition-colors"
                >
                    <span class="theme-icon-moon items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                        <span>Dark</span>
                    </span>
                    <span class="theme-icon-sun items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <span>Light</span>
                    </span>
                </button>
            </div>
        </div>
    </header>

    <main class="grow">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="mt-10 border-t border-gray-200 dark:border-white/10 bg-white dark:bg-[#0D1611]">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-gray-500 dark:text-gray-400">
            <div class="text-center sm:text-left">
                <p class="font-semibold text-gray-700 dark:text-gray-200">{{ $societyName }}</p>
                <p class="mt-0.5">
                    &copy; {{ date('Y') }} {{ $societyShortName }}.
                    @if($societyRegistrationNumber)
                        Reg. No: {{ $societyRegistrationNumber }}.
                    @endif
                    All rights reserved.
                </p>
            </div>
            <nav aria-label="Footer links" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
                <a href="{{ route('app.download') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors">
                    Download App
                </a>
                <span class="text-gray-300 dark:text-gray-700" aria-hidden="true">&bull;</span>
                <a href="{{ route('privacy-policy.app') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors">
                    App Privacy Policy
                </a>
                <span class="text-gray-300 dark:text-gray-700" aria-hidden="true">&bull;</span>
                <a href="{{ route('privacy-policy.software') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors">
                    Software Privacy Policy
                </a>
                <span class="text-gray-300 dark:text-gray-700" aria-hidden="true">&bull;</span>
                <a href="{{ route('agent.login') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors">
                    Agent Login
                </a>
            </nav>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const themeToggleBtn = document.getElementById('themeToggleBtn');
            const syncThemeState = function () {
                if (themeToggleBtn) {
                    themeToggleBtn.setAttribute('aria-pressed', document.documentElement.classList.contains('dark') ? 'true' : 'false');
                }
            };
            syncThemeState();

            if (themeToggleBtn) {
                themeToggleBtn.addEventListener('click', function () {
                    const isDark = document.documentElement.classList.contains('dark');
                    const next = isDark ? 'light' : 'dark';
                    const metaTheme = document.querySelector('meta[name="theme-color"]');

                    if (next === 'dark') {
                        document.documentElement.classList.add('dark');
                        document.documentElement.setAttribute('data-theme', 'dark');
                        document.documentElement.setAttribute('data-bs-theme', 'dark');
                        if (metaTheme) metaTheme.setAttribute('content', '#090F0C');
                    } else {
                        document.documentElement.classList.remove('dark');
                        document.documentElement.setAttribute('data-theme', 'light');
                        document.documentElement.setAttribute('data-bs-theme', 'light');
                        if (metaTheme) metaTheme.setAttribute('content', '#14532D');
                    }

                    try {
                        localStorage.setItem('multicred_theme', next);
                    } catch (e) {}

                    syncThemeState();
                });
            }

            document.querySelectorAll('[data-copy-text]').forEach(function (button) {
                button.addEventListener('click', function () {
                    const value = button.getAttribute('data-copy-text') || '';
                    const labelEl = button.querySelector('[data-copy-label]');
                    const original = labelEl ? labelEl.textContent : '';
                    if (!value || !navigator.clipboard) {
                        return;
                    }
                    navigator.clipboard.writeText(value).then(function () {
                        if (labelEl) {
                            labelEl.textContent = 'Copied!';
                            setTimeout(function () {
                                labelEl.textContent = original;
                            }, 1800);
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>
