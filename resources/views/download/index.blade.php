@extends('download.layout')

@section('title', 'Official Agent App Download')
@section('meta_description', 'Download the official ' . $societyShortName . ' Field Agent Android application via direct APK or Google Play.')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">

    @if(session('status'))
        <div role="status" class="mb-6 rounded-xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2.5">
            <svg class="w-5 h-5 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
            </svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    <!-- Hero -->
    <section class="relative overflow-hidden rounded-3xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 shadow-xs p-7 sm:p-10 mb-8">
        <div class="absolute -top-24 -right-24 w-72 h-72 rounded-full bg-emerald-500/10 blur-3xl pointer-events-none" aria-hidden="true"></div>
        <div class="relative grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-8">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 mb-5">
                    <span class="w-2 h-2 rounded-full bg-emerald-600 dark:bg-emerald-400"></span>
                    <span>Official Download Page &bull; Verified Release</span>
                </div>

                <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-gray-900 dark:text-white leading-tight">
                    {{ $societyShortName }} Field Agent App
                </h1>

                <p class="mt-3 text-sm sm:text-base text-gray-600 dark:text-gray-300 leading-relaxed max-w-2xl">
                    Manage Pigmi collections, deposit schemes, member leads, receipts, and commissions securely on your Android device. Choose your preferred verified installation method below.
                </p>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    @if($release['has_apk'])
                        <a href="{{ route('app.download.apk') }}"
                           class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 shadow-xs transition-colors">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3" />
                            </svg>
                            <span>Download APK{{ $release['apk_version'] ? ' (v' . $release['apk_version'] . ')' : '' }}</span>
                        </a>
                    @else
                        <span class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-sm font-semibold text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-[#19251E] border border-gray-200 dark:border-white/10 cursor-not-allowed">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>APK Upload Pending</span>
                        </span>
                    @endif

                    <a href="{{ route('app.download.google-play') }}"
                       class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-sm font-semibold bg-gray-900 hover:bg-gray-800 dark:bg-white dark:hover:bg-gray-100 text-white dark:text-gray-900 transition-colors">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M3.609 1.814L13.792 12 3.61 22.186a2.37 2.37 0 01-.61-1.608V3.422c0-.617.224-1.186.609-1.608zm10.89 10.893l2.302 2.302-10.937 6.333 8.635-8.635zm3.199-3.198l2.807 1.626a1 1 0 010 1.73l-2.808 1.626L15.206 12l2.492-2.491zM5.864 2.658L16.8 8.99l-2.302 2.302-8.634-8.634z"/>
                        </svg>
                        <span>Google Play</span>
                        @if($release['is_play_store_live'])
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-500/20 text-emerald-300 dark:bg-emerald-600/15 dark:text-emerald-700">Live</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-400/20 text-amber-200 dark:bg-amber-500/15 dark:text-amber-700">Coming Soon</span>
                        @endif
                    </a>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-gray-500 dark:text-gray-400">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        Android {{ $release['min_android_version'] }}+
                    </span>
                    @if($release['apk_formatted_size'])
                        <span>Package Size: <strong class="text-gray-700 dark:text-gray-200">{{ $release['apk_formatted_size'] }}</strong></span>
                    @endif
                    @if($release['apk_updated_at'])
                        <span>Updated: <strong class="text-gray-700 dark:text-gray-200">{{ $release['apk_updated_at']->format('d M Y') }}</strong></span>
                    @endif
                </div>
            </div>

            <!-- QR Code Card inside Hero -->
            <div class="lg:col-span-4 flex flex-col items-center">
                <div class="w-full max-w-[260px] rounded-2xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-5 text-center">
                    <div class="mx-auto w-44 h-44 rounded-xl bg-white p-2 border border-gray-200 shadow-2xs flex items-center justify-center">
                        <img src="{{ route('app.download.qr', ['size' => 240]) }}"
                             alt="QR code for the Official {{ $societyShortName }} Download Page"
                             class="w-full h-full object-contain" />
                    </div>
                    <p class="mt-3 text-xs font-semibold text-gray-800 dark:text-gray-100">Scan to open on your phone</p>
                    <p class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">Always opens this official download page</p>
                    <div class="mt-3 flex items-center justify-center gap-2">
                        <button type="button"
                                data-copy-text="{{ $release['download_page_url'] }}"
                                class="inline-flex items-center gap-1 h-8 px-3 rounded-lg text-[11px] font-medium cursor-pointer bg-white dark:bg-[#111A15] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-white/10 transition-colors">
                            <span data-copy-label>Copy Link</span>
                        </button>
                        <a href="{{ route('app.download.qr', ['size' => 512, 'download' => 1]) }}"
                           class="inline-flex items-center gap-1 h-8 px-3 rounded-lg text-[11px] font-medium bg-white dark:bg-[#111A15] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-white/10 transition-colors">
                            <span>Save QR</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Two Primary Distribution Paths: Download APK & Google Play -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">

        <!-- Direct APK Card -->
        <section class="rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200/80 dark:border-emerald-500/30 flex items-center justify-center text-emerald-700 dark:text-emerald-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-gray-900 dark:text-white">Download APK</h2>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Latest direct Android installer</p>
                        </div>
                    </div>
                    @if($release['has_apk'])
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 shrink-0">
                            Latest APK
                        </span>
                    @else
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-gray-100 dark:bg-[#1B261F] text-gray-600 dark:text-gray-300 shrink-0">
                            Pending
                        </span>
                    @endif
                </div>

                @if($release['has_apk'])
                    <dl class="grid grid-cols-2 gap-3 rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4 text-xs mb-4">
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Version</dt>
                            <dd class="font-semibold text-gray-900 dark:text-white mt-0.5">
                                v{{ $release['apk_version'] ?? 'Latest' }}@if($release['apk_build_number']) <span class="font-normal text-gray-500">({{ $release['apk_build_number'] }})</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">File Size</dt>
                            <dd class="font-semibold text-gray-900 dark:text-white mt-0.5">{{ $release['apk_formatted_size'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Requirements</dt>
                            <dd class="font-semibold text-gray-900 dark:text-white mt-0.5">Android {{ $release['min_android_version'] }}+</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Released</dt>
                            <dd class="font-semibold text-gray-900 dark:text-white mt-0.5">{{ $release['apk_updated_at'] ? $release['apk_updated_at']->format('d M Y') : 'Current' }}</dd>
                        </div>
                    </dl>

                    @if($release['apk_release_notes'])
                        <div class="mb-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">What&rsquo;s New</h3>
                            <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed whitespace-pre-line">{{ $release['apk_release_notes'] }}</p>
                        </div>
                    @endif

                    @if($release['apk_sha256'])
                        <div class="mb-5 rounded-lg bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 px-3 py-2 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 block">SHA-256 Checksum</span>
                                <code class="text-[11px] font-mono text-gray-700 dark:text-gray-300 truncate block">{{ $release['apk_sha256'] }}</code>
                            </div>
                            <button type="button"
                                    data-copy-text="{{ $release['apk_sha256'] }}"
                                    class="shrink-0 h-7 px-2.5 rounded-md text-[11px] font-medium cursor-pointer bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-[#1E2E25]">
                                <span data-copy-label>Copy</span>
                            </button>
                        </div>
                    @endif
                @else
                    <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-5">
                        The latest signed Android APK package has not been uploaded yet. Please check back shortly or contact central administration at
                        <a href="mailto:{{ $contactEmail }}" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">{{ $contactEmail }}</a>.
                    </p>
                @endif
            </div>

            @if($release['has_apk'])
                <a href="{{ route('app.download.apk') }}"
                   class="w-full inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 transition-colors">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3" />
                    </svg>
                    <span>Download Latest APK</span>
                </a>
            @else
                <button type="button" disabled
                        class="w-full inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-sm font-semibold text-gray-400 dark:text-gray-500 bg-gray-100 dark:bg-[#19251E] border border-gray-200 dark:border-white/10 cursor-not-allowed">
                    <span>APK Not Yet Available</span>
                </button>
            @endif
        </section>

        <!-- Google Play Card -->
        <section class="rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-gray-900 dark:bg-white/10 flex items-center justify-center text-white shrink-0">
                            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M3.609 1.814L13.792 12 3.61 22.186a2.37 2.37 0 01-.61-1.608V3.422c0-.617.224-1.186.609-1.608zm10.89 10.893l2.302 2.302-10.937 6.333 8.635-8.635zm3.199-3.198l2.807 1.626a1 1 0 010 1.73l-2.808 1.626L15.206 12l2.492-2.491zM5.864 2.658L16.8 8.99l-2.302 2.302-8.634-8.634z"/>
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-gray-900 dark:text-white">Google Play</h2>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Official Play Store channel</p>
                        </div>
                    </div>

                    @if($release['is_play_store_live'])
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 shrink-0">
                            Published
                        </span>
                    @else
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30 shrink-0">
                            Coming Soon
                        </span>
                    @endif
                </div>

                @if($release['is_play_store_live'])
                    <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-5">
                        The {{ $societyShortName }} Field Agent App is live on Google Play. Install directly through the Play Store to receive automatic updates and Play Protect verification.
                    </p>
                @else
                    <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-4">
                        Our Google Play Store listing is currently <strong>unpublished / coming soon</strong> while review and release preparation are being finalized.
                    </p>
                    <div class="rounded-xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200/80 dark:border-amber-500/25 p-4 text-xs sm:text-sm text-amber-900 dark:text-amber-200 mb-5">
                        <strong>Need the app right now?</strong> Use the verified <strong>Download APK</strong> option on this page — clicking Google Play will also take you to our Coming Soon screen with a direct APK download fallback.
                    </div>
                @endif
            </div>

            <a href="{{ route('app.download.google-play') }}"
               class="w-full inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-sm font-semibold bg-gray-900 hover:bg-gray-800 dark:bg-white dark:hover:bg-gray-100 text-white dark:text-gray-900 transition-colors">
                @if(file_exists(public_path('images/mail/badge-google-play.png')))
                    <img src="{{ asset('images/mail/badge-google-play.png') }}" alt="" class="h-6 w-auto rounded-xs" />
                @endif
                <span>{{ $release['is_play_store_live'] ? 'Open Google Play Store' : 'Google Play (Coming Soon)' }}</span>
            </a>
        </section>
    </div>

    <!-- Safe Installation Steps -->
    <section class="rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-5">
            <div>
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">How to Install the APK on Android</h2>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400">Follow these three quick steps when installing via direct APK</p>
            </div>
            <a href="{{ route('privacy-policy.app') }}" class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">
                View Mobile App Privacy Policy &rarr;
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <div class="w-7 h-7 rounded-lg bg-emerald-700 text-white text-xs font-bold flex items-center justify-center mb-3">1</div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1">Download the Latest APK</h3>
                <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                    Tap <strong>Download Latest APK</strong> above from this official page or after scanning our verified QR code.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <div class="w-7 h-7 rounded-lg bg-emerald-700 text-white text-xs font-bold flex items-center justify-center mb-3">2</div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1">Allow Browser Installation</h3>
                <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                    When Android prompts, allow your browser to install apps from this source, then tap <strong>Install</strong>.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <div class="w-7 h-7 rounded-lg bg-emerald-700 text-white text-xs font-bold flex items-center justify-center mb-3">3</div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1">Sign In as Field Agent</h3>
                <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                    Open the app and sign in using the Agent ID / email and password sent to your registered email address.
                </p>
            </div>
        </div>
    </section>

</div>
@endsection
