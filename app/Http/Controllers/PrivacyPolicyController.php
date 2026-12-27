<?php

namespace App\Http\Controllers;

use App\Http\Controllers\SuperAdmin\AuthController as SuperAdminAuthController;
use Illuminate\View\View;

class PrivacyPolicyController extends Controller
{
    /**
     * Display the Privacy Policy for the web management software and portals.
     */
    public function software(): View
    {
        return view('legal.privacy-software', $this->buildViewData('software'));
    }

    /**
     * Display the Privacy Policy for the Field Agent mobile application.
     */
    public function app(): View
    {
        return view('legal.privacy-app', $this->buildViewData('app'));
    }

    /**
     * Build shared branding and metadata for the privacy policy pages.
     *
     * @return array{
     *     activePolicy: string,
     *     societyName: string,
     *     societyShortName: string,
     *     societyRegistrationNumber: ?string,
     *     societyEmail: ?string,
     *     societyPhone: ?string,
     *     societyAddress: ?string,
     *     contactEmail: string,
     *     portalDomain: string,
     *     effectiveDate: string,
     *     lastUpdated: string
     * }
     */
    private function buildViewData(string $activePolicy): array
    {
        $branding = SuperAdminAuthController::resolveSocietyBranding();

        $configuredMailFrom = trim((string) config('mail.from.address', ''));
        $isPlaceholderMail = $configuredMailFrom === ''
            || str_ends_with(strtolower($configuredMailFrom), '@example.com');

        $contactEmail = ! empty($branding['societyEmail'])
            ? (string) $branding['societyEmail']
            : (! $isPlaceholderMail ? $configuredMailFrom : 'contact@paamcos.in');

        $parsedAppHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        $portalDomain = ($parsedAppHost && ! in_array(strtolower($parsedAppHost), ['localhost', '127.0.0.1', '::1'], true))
            ? $parsedAppHost
            : 'paamcos.in';

        return array_merge($branding, [
            'activePolicy' => $activePolicy,
            'contactEmail' => $contactEmail,
            'portalDomain' => $portalDomain,
            'effectiveDate' => 'December 21, 2026',
            'lastUpdated' => 'December 21, 2026',
        ]);
    }
}
