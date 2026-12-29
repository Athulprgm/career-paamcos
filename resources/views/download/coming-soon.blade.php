@extends('download.layout')

@section('title', 'Google Play — Coming Soon')
@section('meta_description', 'The ' . $societyShortName . ' Field Agent App is coming soon to Google Play. Download the latest verified APK directly in the meantime.')

@section('content')
<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
    <section class="rounded-3xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 shadow-xs p-7 sm:p-10 text-center">

        <div class="mx-auto w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-500/30 flex items-center justify-center text-amber-600 dark:text-amber-400 mb-5">
            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M3.609 1.814L13.792 12 3.61 22.186a2.37 2.37 0 01-.61-1.608V3.422c0-.617.224-1.186.609-1.608zm10.89 10.893l2.302 2.302-10.937 6.333 8.635-8.635zm3.199-3.198l2.807 1.626a1 1 0 010 1.73l-2.808 1.626L15.206 12l2.492-2.491zM5.864 2.658L16.8 8.99l-2.302 2.302-8.634-8.634z"/>
            </svg>
        </div>

        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30 mb-4">
            <span>Google Play Status &bull; Unpublished</span>
        </div>

        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-gray-900 dark:text-white">
            Coming Soon to Google Play
        </h1>

        <p class="mt-3 text-sm sm:text-base text-gray-600 dark:text-gray-300 leading-relaxed max-w-xl mx-auto">
            The <strong>{{ $societyShortName }} Field Agent App</strong> is not yet published on the Google Play Store. While our Play Store release is being prepared, you can install the latest official version directly using our verified APK package below.
        </p>

        @if($release['has_apk'])
            <div class="mt-6 inline-flex flex-wrap items-center justify-center gap-x-4 gap-y-1 rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300">
                <span>Version: <strong class="text-gray-900 dark:text-white">v{{ $release['apk_version'] ?? 'Latest' }}</strong></span>
                @if($release['apk_formatted_size'])
                    <span>&bull; Size: <strong class="text-gray-900 dark:text-white">{{ $release['apk_formatted_size'] }}</strong></span>
                @endif
                <span>&bull; Android {{ $release['min_android_version'] }}+</span>
            </div>
        @endif

        <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
            @if($release['has_apk'])
                <a href="{{ route('app.download.apk') }}"
                   class="w-full sm:w-auto inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 shadow-xs transition-colors">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3" />
                    </svg>
                    <span>Download APK{{ $release['apk_version'] ? ' (v' . $release['apk_version'] . ')' : '' }}</span>
                </a>
            @else
                <button type="button" disabled
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-sm font-semibold text-gray-400 dark:text-gray-500 bg-gray-100 dark:bg-[#19251E] border border-gray-200 dark:border-white/10 cursor-not-allowed">
                    <span>APK Upload Pending</span>
                </button>
            @endif

            <a href="{{ route('app.download') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-sm font-semibold bg-white dark:bg-[#15221B] hover:bg-gray-100 dark:hover:bg-[#1E2E25] text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-white/10 transition-colors">
                <span>Back to Download Page</span>
            </a>
        </div>

        <p class="mt-7 text-xs text-gray-500 dark:text-gray-400">
            Need assistance installing the app? Contact
            <a href="mailto:{{ $contactEmail }}" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">{{ $contactEmail }}</a>.
        </p>
    </section>
</div>
@endsection
