<?php

namespace App\Http\Controllers;

use App\Http\Controllers\SuperAdmin\AuthController as SuperAdminAuthController;
use App\Services\AppDistributionService;
use App\Services\SimpleQrGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppDownloadController extends Controller
{
    public function __construct(
        public AppDistributionService $appDistribution,
        public SimpleQrGenerator $qrGenerator
    ) {}

    /**
     * Display the Official Download Page with Direct APK, Google Play status, and QR code.
     */
    public function show(): View
    {
        return view('download.index', array_merge(
            $this->buildBrandingData(),
            [
                'release' => $this->appDistribution->getStatus(),
            ]
        ));
    }

    /**
     * Stream the latest uploaded APK package to the user's device.
     */
    public function downloadApk(): StreamedResponse|RedirectResponse
    {
        if (! $this->appDistribution->hasAvailableApk()) {
            return redirect()
                ->route('app.download')
                ->with('status', 'The latest Android APK is being prepared. Please check back shortly or contact support.');
        }

        return $this->appDistribution->downloadApkResponse();
    }

    /**
     * Route users clicking Google Play: redirect to Play Store if published, else show Coming Soon with APK fallback.
     */
    public function googlePlay(): RedirectResponse|View
    {
        $release = $this->appDistribution->getStatus();

        if ($release['is_play_store_live'] && $release['play_store_url'] !== null) {
            return redirect()->away($release['play_store_url']);
        }

        return view('download.coming-soon', array_merge(
            $this->buildBrandingData(),
            [
                'release' => $release,
            ]
        ));
    }

    /**
     * Serve the crisp SVG QR code pointing to the Official Download Page.
     */
    public function qrCode(Request $request): Response
    {
        $branding = $this->buildBrandingData();
        $size = max(160, min(1024, $request->integer('size', 320)));
        $svg = $this->qrGenerator->toSvg(route('app.download'), $size, 3);

        $headers = [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('download')) {
            $slug = Str::slug($branding['societyShortName']) ?: 'agent-app';
            $headers['Content-Disposition'] = 'attachment; filename="'.$slug.'-download-qr.svg"';
        }

        return response($svg, 200, $headers);
    }

    /**
     * Build shared society branding and contact metadata.
     *
     * @return array{
     *     societyName: string,
     *     societyShortName: string,
     *     societyRegistrationNumber: ?string,
     *     societyEmail: ?string,
     *     societyPhone: ?string,
     *     societyAddress: ?string,
     *     contactEmail: string
     * }
     */
    private function buildBrandingData(): array
    {
        $branding = SuperAdminAuthController::resolveSocietyBranding();

        $configuredMailFrom = trim((string) config('mail.from.address', ''));
        $isPlaceholderMail = $configuredMailFrom === ''
            || str_ends_with(strtolower($configuredMailFrom), '@example.com');

        $contactEmail = ! empty($branding['societyEmail'])
            ? (string) $branding['societyEmail']
            : (! $isPlaceholderMail ? $configuredMailFrom : 'contact@paamcos.in');

        return array_merge($branding, [
            'contactEmail' => $contactEmail,
        ]);
    }
}
