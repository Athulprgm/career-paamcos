@php
    $defaultSocietyName = 'Pristine Agro & Allied Multi State Co-operative Society Ltd.';
    $defaultRegNumber   = 'MSCS/CR/1725/2026';
    $bankFullName       = $defaultSocietyName;
    $bankRegNumber      = $defaultRegNumber;
    $bankSupportEmail   = config('mail.from.address', 'contact@paamcos.in');

    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
            $bankFullName     = (string) (\App\Models\Setting::get('society.name', $defaultSocietyName) ?: $defaultSocietyName);
            $bankRegNumber    = (string) (\App\Models\Setting::get('society.registration_number', $defaultRegNumber) ?: $defaultRegNumber);
            $settingEmail     = (string) \App\Models\Setting::get('society.email', '');
            if ($settingEmail !== '' && str_ends_with(strtolower($settingEmail), '@paamcos.in')) {
                $bankSupportEmail = $settingEmail;
            }
        }
    } catch (\Throwable $e) {
        // Fallback cleanly during isolated view renders
    }

    $appUrl = (string) config('app.url', '');
    $parsedAppHost = parse_url($appUrl, PHP_URL_HOST);
    $fromDomain = str_contains((string) $bankSupportEmail, '@')
        ? substr(strrchr((string) $bankSupportEmail, '@'), 1)
        : 'paamcos.in';
    $portalDomain = ($parsedAppHost && ! in_array(strtolower($parsedAppHost), ['localhost', '127.0.0.1', '::1'], true))
        ? $parsedAppHost
        : ($fromDomain ?: 'paamcos.in');

    $canEmbed = isset($message)
        && is_object($message)
        && method_exists($message, 'embed')
        && ! app()->runningUnitTests()
        && (! request() || ! request()->routeIs('mail.preview*'));

    $logoCandidates = [
        'images/mail/real-bank-logo.png',
        'logo-sm.png',
        'logo-transparent.png',
        'logo.png',
    ];

    $bankLogoRelative = null;
    foreach ($logoCandidates as $candidate) {
        if (file_exists(public_path($candidate))) {
            $bankLogoRelative = $candidate;
            break;
        }
    }

    $bankLogoSrc = $bankLogoRelative !== null
        ? ($canEmbed ? $message->embed(public_path($bankLogoRelative)) : asset($bankLogoRelative))
        : null;

    $resolvedAppStoreUrl  = (!empty($appStoreUrl) && $appStoreUrl !== '#') ? $appStoreUrl : null;
    $resolvedPlayStoreUrl = (!empty($playStoreUrl) && $playStoreUrl !== '#')
        ? $playStoreUrl
        : (($showAppBadges ?? false) ? route('app.download.google-play') : null);
    $showAppBadges = (bool) ($showAppBadges ?? false) && ($resolvedAppStoreUrl !== null || $resolvedPlayStoreUrl !== null);

    $appStoreBadgePath  = public_path('images/mail/badge-app-store.png');
    $playStoreBadgePath = public_path('images/mail/badge-google-play.png');
    $appStoreBadgeSrc   = ($showAppBadges && $resolvedAppStoreUrl && file_exists($appStoreBadgePath))
        ? ($canEmbed ? $message->embed($appStoreBadgePath) : asset('images/mail/badge-app-store.png'))
        : null;
    $playStoreBadgeSrc  = ($showAppBadges && $resolvedPlayStoreUrl && file_exists($playStoreBadgePath))
        ? ($canEmbed ? $message->embed($playStoreBadgePath) : asset('images/mail/badge-google-play.png'))
        : null;
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="en" xml:lang="en" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="x-apple-disable-message-reformatting" />
    <meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no" />
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <style type="text/css">
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        .mso-hide { mso-hide: all !important; }
    </style>
    <![endif]-->
    <style type="text/css">
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; border-collapse: collapse; }
        img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; }
        body {
            height: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;
            background-color: #ECECEC;
            color: #2D3748;
            -webkit-font-smoothing: antialiased;
        }

        .cta-btn:hover { background-color: #16281F !important; }

        @media only screen and (max-width: 620px) {
            .canvas-pad { padding: 0 !important; }
            .email-container { width: 100% !important; max-width: 100% !important; }
            .card-header-inner { padding: 28px 20px 20px 20px !important; }
            .card-content-inner { padding: 28px 20px 34px 20px !important; }
            .footer-band-pad { padding: 28px 20px 32px 20px !important; }
            .spec-cell { display: block !important; width: 100% !important; padding-bottom: 14px !important; }
            .spec-cell-last { padding-bottom: 0 !important; }
            .spec-spacer { display: none !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #ECECEC; color: #2D3748; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;">
    <!-- PREHEADER -->
    <div class="mso-hide" style="display: none; max-height: 0px; overflow: hidden; mso-hide: all;">
        {{ $preheader ?? 'Notification from ' . $bankFullName }}
    </div>

    <!-- OUTER GREY CANVAS -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#ECECEC" style="background-color: #ECECEC; table-layout: fixed;">
        <tr>
            <td align="center" class="canvas-pad" style="padding: 24px 12px;">
                <!--[if mso]>
                <table role="presentation" align="center" border="0" cellspacing="0" cellpadding="0" width="600">
                <tr>
                <td>
                <![endif]-->

                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="600" class="email-container" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: #FFFFFF; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;">

                    <!-- TOP SOFT-TINTED OFFICIAL BANK HEADER & HERO BAND -->
                    <tr>
                        <td align="center" bgcolor="#F3F5FB" class="card-header-inner" style="background-color: #F3F5FB; padding: 34px 44px @hasSection('hero') 38px @else 24px @endif 44px; text-align: center;">
                            @if($bankLogoSrc)
                                <a href="{{ config('app.url', url('/')) }}" target="_blank" style="display: inline-block; text-decoration: none;">
                                    <img src="{{ $bankLogoSrc }}" alt="{{ $bankFullName }}" width="80" height="80" style="display: block; width: 80px; height: 80px; border-radius: 50%; margin: 0 auto; border: 0;" />
                                </a>
                            @else
                                <div style="width: 64px; height: 64px; line-height: 64px; border-radius: 50%; background-color: #0B5D31; color: #FFFFFF; font-size: 22px; font-weight: 700; text-align: center; margin: 0 auto;">P</div>
                            @endif

                            <div style="margin-top: 12px; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 15.5px; font-weight: 700; color: #0A4D29; letter-spacing: -0.01em; line-height: 1.35;">
                                {{ $bankFullName }}
                            </div>
                            <div style="margin-top: 4px; font-size: 10px; font-weight: 700; letter-spacing: 0.09em; text-transform: uppercase; color: #64748B;">
                                Reg. No: {{ $bankRegNumber }} &bull; {{ config('app.name', 'Pristine Agro') }}
                            </div>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 22px 0 @hasSection('hero') 26px @else 0 @endif 0;">
                                <tr>
                                    <td style="border-top: 1px solid #B8C0CC; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                                </tr>
                            </table>

                            @yield('hero')
                        </td>
                    </tr>

                    <!-- WHITE CONTENT BODY -->
                    <tr>
                        <td bgcolor="#FFFFFF" class="card-content-inner" style="background-color: #FFFFFF; padding: 34px 44px 40px 44px;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- BOTTOM SOFT-TINTED OFFICIAL FOOTER BAND -->
                    <tr>
                        <td align="center" bgcolor="#F3F5FB" class="footer-band-pad" style="background-color: #F3F5FB; padding: 32px 44px 36px 44px; text-align: center;">
                            <p style="margin: 0 auto; max-width: 465px; font-size: 12px; line-height: 1.75; color: #4A5568;">
                                Automated notification from <strong>{{ rtrim($bankFullName, '.') }}.</strong> Always verify you are accessing the official portal at
                                <a href="{{ config('app.url', url('/')) }}" target="_blank" style="color: #0D7A43; text-decoration: underline; font-weight: 600;">{{ $portalDomain }}</a>.
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 24px 0 20px 0;">
                                <tr>
                                    <td style="border-top: 1px solid #B8C0CC; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                                </tr>
                            </table>

                            @if($showAppBadges)
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto 18px auto;">
                                <tr>
                                    @if($resolvedAppStoreUrl)
                                    <td align="center" style="padding: 0 6px;">
                                        <a href="{{ $resolvedAppStoreUrl }}" target="_blank" title="Download on the App Store" style="display: inline-block; text-decoration: none;">
                                            @if($appStoreBadgeSrc)
                                                <img src="{{ $appStoreBadgeSrc }}" alt="Download on the App Store" width="128" height="39" style="display: block; width: 128px; height: 39px; border: 0;" />
                                            @else
                                                <span style="display: inline-block; background-color: #0C0E10; color: #FFFFFF; font-size: 11.5px; font-weight: 700; padding: 9px 14px; border-radius: 6px;">App Store</span>
                                            @endif
                                        </a>
                                    </td>
                                    @endif
                                    @if($resolvedPlayStoreUrl)
                                    <td align="center" style="padding: 0 6px;">
                                        <a href="{{ $resolvedPlayStoreUrl }}" target="_blank" title="Get it on Google Play" style="display: inline-block; text-decoration: none;">
                                            @if($playStoreBadgeSrc)
                                                <img src="{{ $playStoreBadgeSrc }}" alt="Get it on Google Play" width="133" height="39" style="display: block; width: 133px; height: 39px; border: 0;" />
                                            @else
                                                <span style="display: inline-block; background-color: #0C0E10; color: #FFFFFF; font-size: 11.5px; font-weight: 700; padding: 9px 14px; border-radius: 6px;">Google Play</span>
                                            @endif
                                        </a>
                                    </td>
                                    @endif
                                </tr>
                            </table>
                            @endif

                            <div style="font-size: 11px; line-height: 1.55; color: #64748B;">
                                <strong>{{ $bankFullName }}</strong><br />
                                Support: <a href="mailto:{{ $bankSupportEmail }}" style="color: #0D7A43; text-decoration: none;">{{ $bankSupportEmail }}</a> &bull; &copy; {{ date('Y') }} All rights reserved.
                            </div>
                        </td>
                    </tr>

                </table>

                <!--[if mso]>
                </td>
                </tr>
                </table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
