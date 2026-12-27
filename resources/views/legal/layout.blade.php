<!DOCTYPE html>
<html lang="en" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#14532D">
    <title>@yield('title') — {{ $societyShortName }}</title>
    <meta name="description" content="@yield('meta_description')">
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Pre-paint Theme Initialization (shared with Login) -->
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
            --policy-bg: #F8FAFC;
            --policy-ink: #0F172A;
        }

        html.dark,
        [data-theme="dark"] {
            color-scheme: dark;
            --policy-bg: #090F0C;
            --policy-ink: #F8FAFC;
        }

        body {
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--policy-bg);
            color: var(--policy-ink);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .theme-icon-sun { display: none; }
        .theme-icon-moon { display: inline-flex; }
        html.dark .theme-icon-sun { display: inline-flex; }
        html.dark .theme-icon-moon { display: none; }

        @media print {
            body {
                background: #FFFFFF !important;
                color: #0F172A !important;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col transition-colors duration-200">

    <!-- Sticky Header -->
    <header class="sticky top-0 z-30 border-b border-gray-200/80 dark:border-white/10 bg-white/90 dark:bg-[#0D1611]/90 backdrop-blur-md print:hidden">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('login') }}" class="flex items-center gap-3 min-w-0 group" title="{{ $societyName }}">
                @if(file_exists(public_path('logo.png')))
                    <img src="{{ asset('logo.png') }}" alt="{{ $societyShortName }} Logo" class="w-9 h-9 rounded-full object-contain bg-white border border-gray-200 dark:border-white/10 shrink-0 transition-transform group-hover:scale-105">
                @elseif(file_exists(public_path('logo-transparent.png')))
                    <img src="{{ asset('logo-transparent.png') }}" alt="{{ $societyShortName }} Logo" class="w-9 h-9 object-contain shrink-0">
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
                        Privacy &amp; Data Protection
                    </div>
                </div>
            </a>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <button
                    type="button"
                    id="printPolicyBtn"
                    class="hidden sm:inline-flex items-center gap-1.5 h-8 px-3 rounded-lg text-xs font-medium cursor-pointer bg-white dark:bg-[#15221B] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-white/10 transition-colors"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    <span>Print</span>
                </button>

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
                        <span class="hidden sm:inline">Dark</span>
                    </span>
                    <span class="theme-icon-sun items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <span class="hidden sm:inline">Light</span>
                    </span>
                </button>

                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg text-xs font-semibold bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white transition-colors"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    <span>Login</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10">

        <!-- Policy Switcher Navigation -->
        <nav aria-label="Privacy policy type" class="mb-6 print:hidden">
            <div class="inline-flex flex-wrap gap-1.5 p-1.5 rounded-xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 shadow-2xs">
                <a
                    href="{{ route('privacy-policy.software') }}"
                    @if($activePolicy === 'software') aria-current="page" @endif
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors {{ $activePolicy === 'software' ? 'bg-emerald-700 text-white dark:bg-emerald-600 shadow-2xs' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-[#1A2820]' }}"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                    <span>Software Privacy Policy</span>
                </a>
                <a
                    href="{{ route('privacy-policy.app') }}"
                    @if($activePolicy === 'app') aria-current="page" @endif
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors {{ $activePolicy === 'app' ? 'bg-emerald-700 text-white dark:bg-emerald-600 shadow-2xs' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-[#1A2820]' }}"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                    <span>Mobile App Privacy Policy</span>
                </a>
            </div>
        </nav>

        <!-- Document Header Banner -->
        <section class="rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-8 shadow-xs mb-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="max-w-3xl">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 mb-3">
                        @yield('badge')
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-gray-900 dark:text-white">
                        @yield('heading')
                    </h1>
                    <p class="mt-2.5 text-sm sm:text-base text-gray-600 dark:text-gray-300 leading-relaxed">
                        @yield('summary')
                    </p>
                </div>

                <div class="flex flex-col gap-1.5 text-xs text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 rounded-xl p-4 shrink-0 sm:min-w-52">
                    <div class="flex items-center justify-between gap-4">
                        <span class="font-medium text-gray-500 dark:text-gray-400">Effective Date</span>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $effectiveDate }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <span class="font-medium text-gray-500 dark:text-gray-400">Last Updated</span>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $lastUpdated }}</span>
                    </div>
                    @if($societyRegistrationNumber)
                        <div class="pt-1.5 mt-1 border-t border-gray-200 dark:border-white/10 flex items-center justify-between gap-4">
                            <span class="font-medium text-gray-500 dark:text-gray-400">Reg. No.</span>
                            <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $societyRegistrationNumber }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <!-- Content Grid: Sticky TOC + Policy Article -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <aside class="lg:col-span-3 lg:sticky lg:top-24 print:hidden">
                <div class="rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-5 shadow-2xs">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
                        On This Page
                    </h2>
                    <nav aria-label="Table of contents" class="flex flex-col gap-1.5 text-sm">
                        @yield('toc')
                    </nav>
                </div>
            </aside>

            <article class="lg:col-span-9 flex flex-col gap-6">
                @yield('content')
            </article>
        </div>
    </main>

    <!-- Footer -->
    <footer class="mt-10 border-t border-gray-200 dark:border-white/10 bg-white dark:bg-[#0D1611] print:border-t print:bg-white">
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
            <nav aria-label="Footer links" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 print:hidden">
                <a href="{{ route('privacy-policy.software') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors {{ $activePolicy === 'software' ? 'font-semibold text-emerald-700 dark:text-emerald-400' : '' }}">
                    Software Privacy Policy
                </a>
                <span class="text-gray-300 dark:text-gray-700" aria-hidden="true">&bull;</span>
                <a href="{{ route('privacy-policy.app') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors {{ $activePolicy === 'app' ? 'font-semibold text-emerald-700 dark:text-emerald-400' : '' }}">
                    Mobile App Privacy Policy
                </a>
                <span class="text-gray-300 dark:text-gray-700" aria-hidden="true">&bull;</span>
                <a href="{{ route('login') }}" class="hover:text-emerald-700 dark:hover:text-emerald-400 hover:underline transition-colors">
                    Portal Login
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
            const printPolicyBtn = document.getElementById('printPolicyBtn');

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

            if (printPolicyBtn) {
                printPolicyBtn.addEventListener('click', function () {
                    window.print();
                });
            }
        });
    </script>
</body>
</html>
