@php
    $recipientName = $recipientName ?? 'Rahul Menon';
    $identifier    = $identifier ?? 'AGT 2026 00147';
    $roleOrRank    = $roleOrRank ?? 'Associate';
    $accountType   = $accountType ?? 'Agent';
    $loginEmail    = $loginEmail ?? '';
    $rawPassword   = $rawPassword ?? '';
    $loginUrl      = !empty($loginUrl) ? $loginUrl : route('agent.login');
    $customMessage = $customMessage ?? null;
    $magicLoginUrl = $magicLoginUrl ?? null;

    $downloadPageUrl      = !empty($downloadPageUrl) ? $downloadPageUrl : route('app.download');
    $resolvedAppStoreUrl  = (!empty($appStoreUrl) && $appStoreUrl !== '#' && $appStoreUrl !== $loginUrl) ? $appStoreUrl : null;
    $resolvedPlayStoreUrl = (!empty($playStoreUrl) && $playStoreUrl !== '#' && $playStoreUrl !== $loginUrl) ? $playStoreUrl : route('app.download.google-play');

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

    $isPending             = str_contains(strtolower($accountType), 'pending');
    $isPlaceholderPassword = str_starts_with(trim($rawPassword), '(');

    $cleanId     = trim(preg_replace('/\s+/', ' ', (string) $identifier));
    $formattedId = $cleanId !== ''
        ? (str_contains($cleanId, ' ') ? $cleanId : trim(chunk_split($cleanId, 4, ' ')))
        : '—';

    $parsedHost = parse_url($loginUrl, PHP_URL_HOST);
    $fromDomain = str_contains((string) $bankSupportEmail, '@')
        ? substr(strrchr((string) $bankSupportEmail, '@'), 1)
        : 'paamcos.in';
    $domainHost = ($parsedHost && ! in_array(strtolower($parsedHost), ['localhost', '127.0.0.1', '::1'], true))
        ? $parsedHost
        : ($fromDomain ?: 'paamcos.in');

    $canEmbed = isset($message)
        && is_object($message)
        && method_exists($message, 'embed')
        && ! app()->runningUnitTests()
        && (! request() || ! request()->routeIs('mail.preview*'));

    $resolveMailAsset = function (string $relativePath) use ($canEmbed, $message): ?string {
        $fullPath = public_path($relativePath);
        if (! file_exists($fullPath)) {
            return null;
        }

        return $canEmbed ? $message->embed($fullPath) : asset($relativePath);
    };

    $bankLogoSrc = $resolveMailAsset('images/mail/real-bank-logo.png')
        ?: $resolveMailAsset('logo-sm.png')
        ?: $resolveMailAsset('logo-transparent.png')
        ?: $resolveMailAsset('logo.png');
    $appStoreBadgeSrc   = $resolvedAppStoreUrl ? $resolveMailAsset('images/mail/badge-app-store.png') : null;
    $playStoreBadgeSrc  = $resolvedPlayStoreUrl ? $resolveMailAsset('images/mail/badge-google-play.png') : null;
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
        img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; display: block; }
        body {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            background-color: #ECECEC;
            color: #2D3748;
            font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .dark-btn:hover { background-color: #16281F !important; }

        @media only screen and (max-width: 620px) {
            .canvas-pad { padding: 0 !important; }
            .email-container { width: 100% !important; max-width: 100% !important; }
            .top-band-pad { padding: 28px 20px 32px 20px !important; }
            .body-band-pad { padding: 30px 20px 34px 20px !important; }
            .footer-band-pad { padding: 28px 20px 32px 20px !important; }
            .bank-title { font-size: 13.5px !important; }
            .hero-heading { font-size: 23px !important; }
            .split-col-left { display: block !important; width: 100% !important; padding: 0 0 16px 0 !important; }
            .split-col-right { display: block !important; width: 100% !important; padding: 0 !important; }
            .service-img { width: 100% !important; max-width: 100% !important; height: auto !important; }
            .meta-col { display: block !important; width: 100% !important; padding: 0 0 12px 0 !important; }
            .meta-col-last { display: block !important; width: 100% !important; padding: 0 !important; }
            .cred-col { display: block !important; width: 100% !important; padding: 0 0 14px 0 !important; }
            .cred-col-last { display: block !important; width: 100% !important; padding: 0 !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #ECECEC; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;">

    <!-- PREHEADER -->
    <div class="mso-hide" style="display: none; max-height: 0px; overflow: hidden; mso-hide: all;">
        Welcome, {{ $recipientName }}. Your Free Field Agent Account ({{ $formattedId }}) with {{ rtrim($bankFullName, '.') }} is ready.
    </div>

    <!-- OUTER GREY CANVAS -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#ECECEC" style="background-color: #ECECEC; margin: 0; padding: 0;">
        <tr>
            <td align="center" class="canvas-pad" style="padding: 24px 12px;">
                <!--[if mso]>
                <table role="presentation" align="center" border="0" cellspacing="0" cellpadding="0" width="600">
                <tr>
                <td>
                <![endif]-->

                <!-- MAIN 600PX EDITORIAL COLUMN -->
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="600" class="email-container" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: #FFFFFF; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif;">

                    <!-- ========================================================= -->
                    <!-- 1. TOP SOFT-TINTED OFFICIAL BANK MASTHEAD & HERO BAND     -->
                    <!-- ========================================================= -->
                    <tr>
                        <td align="center" bgcolor="#F3F5FB" class="top-band-pad" style="background-color: #F3F5FB; padding: 34px 44px 40px 44px; text-align: center;">

                            <!-- REAL OFFICIAL SOCIETY / BANK CREST LOGO -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
                                <tr>
                                    <td align="center">
                                        @if($bankLogoSrc)
                                            <a href="{{ $loginUrl }}" target="_blank" style="display: inline-block; text-decoration: none;">
                                                <img src="{{ $bankLogoSrc }}" alt="{{ $bankFullName }}" width="80" height="80" style="display: block; width: 80px; height: 80px; border-radius: 50%; margin: 0 auto; border: 0;" />
                                            </a>
                                        @else
                                            <div style="width: 64px; height: 64px; line-height: 64px; border-radius: 50%; background-color: #0B5D31; color: #FFFFFF; font-size: 24px; font-weight: 700; text-align: center; margin: 0 auto;">P</div>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-top: 12px;">
                                        <div class="bank-title" style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 15.5px; font-weight: 700; color: #0A4D29; letter-spacing: -0.01em; line-height: 1.35;">
                                            {{ $bankFullName }}
                                        </div>
                                        @if(!empty($bankRegNumber))
                                            <div style="font-size: 10.5px; font-weight: 700; letter-spacing: 0.09em; text-transform: uppercase; color: #64748B; margin-top: 4px;">
                                                Reg. No: {{ $bankRegNumber }}
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <!-- THIN HORIZONTAL RULE -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 22px 0 26px 0;">
                                <tr>
                                    <td style="border-top: 1px solid #B8C0CC; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                                </tr>
                            </table>

                            <!-- SUBTLE STATUS MICRO-EYEBROW -->
                            <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #64748B; margin-bottom: 10px;">
                                AGENT ACCOUNT &nbsp;&bull;&nbsp;
                                @if($isPending)
                                    <span style="color: #B45309;">REGISTRATION PENDING APPROVAL</span>
                                @else
                                    <span style="color: #0D7A43;">ACCOUNT ACTIVATED</span>
                                @endif
                            </div>

                            <!-- 2-LINE CENTERED ACCENT HEADLINE -->
                            <h1 class="hero-heading" style="margin: 0 0 16px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 27px; line-height: 1.24; font-weight: 700; color: #0D7A43; letter-spacing: -0.02em;">
                                Welcome, {{ $recipientName }}<br />
                                Co-operative Banking &amp; Finance
                            </h1>

                            <!-- CENTERED INTRO PARAGRAPH (FREE FIELD — ZERO BRANCH ASSIGNMENT) -->
                            <p style="margin: 0 auto 26px auto; max-width: 455px; font-size: 13px; line-height: 1.75; color: #4A5568; font-weight: 400;">
                                Your official <strong style="color: #1E293B;">Free Field</strong> Agent Account (<strong style="color: #1E293B;">{{ $formattedId }}</strong>) has been provisioned with the designation of <strong style="color: #1E293B;">{{ strtoupper($roleOrRank ?: 'Associate') }}</strong>. Access your dedicated portal below to open deposit schemes, serve members anywhere, and track your commissions.
                            </p>

                            <!-- COMPACT DARK CHARCOAL-FOREST CTA BUTTON -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
                                <tr>
                                    <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
                                        <a href="{{ $magicLoginUrl ?: $loginUrl }}" target="_blank" class="dark-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12.5px; font-weight: 700; letter-spacing: 0.01em; text-decoration: none; padding: 12px 28px; border-radius: 2px;">
                                            Sign in to Agent Portal
                                        </a>
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- ========================================================= -->
                    <!-- 2. PURE WHITE EDITORIAL BODY: CREDENTIALS & SERVICES      -->
                    <!-- ========================================================= -->
                    <tr>
                        <td bgcolor="#FFFFFF" class="body-band-pad" style="background-color: #FFFFFF; padding: 38px 42px 42px 42px;">

                            @if(!empty($customMessage))
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 26px;">
                                <tr>
                                    <td bgcolor="#F3F5FB" style="background-color: #F3F5FB; border-left: 3px solid #0D7A43; padding: 14px 18px; font-size: 12.5px; line-height: 1.6; color: #334155;">
                                        <strong style="color: #0D7A43;">Official Notice:</strong> {{ $customMessage }}
                                    </td>
                                </tr>
                            </table>
                            @endif

                            <!-- EXECUTIVE FREE-FIELD AGENT CREDENTIALS CARD -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 36px;">
                                <!-- Top Identity Row: Agent ID | Rank | Free Field Scope -->
                                <tr>
                                    <td style="padding: 16px 22px; border-bottom: 1px solid #E2E8F0;">
                                        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                            <tr>
                                                <td width="40%" class="meta-col" valign="top" style="vertical-align: top; padding-right: 10px;">
                                                    <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Agent ID</div>
                                                    <div style="font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 13.5px; font-weight: 700; letter-spacing: 0.06em; color: #0F172A;">{{ $formattedId }}</div>
                                                </td>
                                                <td width="32%" class="meta-col" valign="top" style="vertical-align: top; padding-right: 10px;">
                                                    <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Designation</div>
                                                    <div style="font-size: 12.5px; font-weight: 700; color: #0F172A;">{{ strtoupper($roleOrRank ?: 'Associate') }}</div>
                                                </td>
                                                <td width="28%" class="meta-col-last" valign="top" style="vertical-align: top;">
                                                    <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Operating Mode</div>
                                                    <div style="font-size: 12px; font-weight: 700; color: #0D7A43;">FREE FIELD</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <!-- Bottom Credentials Row: Login Email | Temporary Password -->
                                <tr>
                                    <td style="padding: 18px 22px;">
                                        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                            <tr>
                                                <td width="52%" class="cred-col" valign="top" style="vertical-align: top; padding-right: 14px;">
                                                    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 5px;">
                                                        Login Email
                                                    </div>
                                                    <div style="font-size: 13.5px; font-weight: 600; color: #1E293B; word-break: break-all;">
                                                        {{ $loginEmail }}
                                                    </div>
                                                </td>
                                                <td width="48%" class="cred-col-last" valign="top" style="vertical-align: top;">
                                                    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 5px;">
                                                        {{ $isPlaceholderPassword ? 'Account Password' : 'Temporary Password' }}
                                                        @if(!$isPlaceholderPassword)
                                                            &nbsp;<span style="color: #0D7A43; font-size: 9px; font-weight: 700;">(CHANGE ON LOGIN)</span>
                                                        @endif
                                                    </div>
                                                    <div style="font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 14px; font-weight: 700; letter-spacing: 0.04em; color: #111827; word-break: break-all;">
                                                        {{ $rawPassword }}
                                                    </div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- CENTERED SECTION HEADING -->
                            <h2 style="margin: 0 0 22px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 20px; line-height: 1.24; font-weight: 700; color: #0D7A43; text-align: center; letter-spacing: -0.02em;">
                                Services
                            </h2>

                            <!-- FEATURE SUMMARY GRID -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td width="48%" class="split-col-left" valign="top" style="vertical-align: top; padding: 18px; background-color: #F8FAFC; border: 1px solid #E2E8F0;">
                                        <h3 style="margin: 0 0 8px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 15.5px; line-height: 1.3; font-weight: 700; color: #0D7A43;">
                                            Deposits &amp; Commission
                                        </h3>
                                        <p style="margin: 0 0 14px 0; font-size: 12.5px; line-height: 1.65; color: #4A5568;">
                                            Enroll members across Fixed, Recurring, and Co-operative deposit schemes anywhere as an independent Free Field advisor while tracking commissions.
                                        </p>
                                        <a href="{{ $loginUrl }}" target="_blank" style="color: #0D7A43; font-size: 12px; font-weight: 700; text-decoration: underline;">
                                            Open Workspace &rarr;
                                        </a>
                                    </td>
                                    <td width="4%" class="spec-spacer">&nbsp;</td>
                                    <td width="48%" class="split-col-right" valign="top" style="vertical-align: top; padding: 18px; background-color: #F8FAFC; border: 1px solid #E2E8F0;">
                                        <h3 style="margin: 0 0 8px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 15.5px; line-height: 1.3; font-weight: 700; color: #0D7A43;">
                                            Get the Agent App
                                        </h3>
                                        <p style="margin: 0 0 14px 0; font-size: 12.5px; line-height: 1.65; color: #4A5568;">
                                            Manage your depositor portfolio on the move, submit field collections seamlessly, and monitor career rank progression from your mobile device.
                                        </p>
                                        <a href="{{ $downloadPageUrl }}" target="_blank" style="color: #0D7A43; font-size: 12px; font-weight: 700; text-decoration: underline;">
                                            Download App &rarr;
                                        </a>
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- ========================================================= -->
                    <!-- 4. BOTTOM SOFT-TINTED SECURITY & OFFICIAL FOOTER BAND     -->
                    <!-- ========================================================= -->
                    <tr>
                        <td align="center" bgcolor="#F3F5FB" class="footer-band-pad" style="background-color: #F3F5FB; padding: 34px 44px 36px 44px; text-align: center;">

                            <!-- CENTERED SECURITY PARAGRAPH WITH INLINE UNDERLINED LINK -->
                            <p style="margin: 0 auto; max-width: 475px; font-size: 12.5px; line-height: 1.78; color: #334155;">
                                <strong style="color: #1E293B;">Security guidelines:</strong> Please update your temporary password in Profile Settings right after signing in and never share your credentials or OTP. Always sign in exclusively through our verified official portal at
                                <a href="{{ $loginUrl }}" target="_blank" style="color: #0D7A43; text-decoration: underline; font-weight: 600;">{{ $domainHost }}</a>.
                            </p>

                            <!-- THIN HORIZONTAL RULE -->
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 26px 0 22px 0;">
                                <tr>
                                    <td style="border-top: 1px solid #B8C0CC; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                                </tr>
                            </table>

                            @if($resolvedAppStoreUrl || $resolvedPlayStoreUrl)
                            <!-- OFFICIAL APP STORE & GOOGLE PLAY BADGES -->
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

                            <!-- OFFICIAL SOCIETY COPYRIGHT -->
                            <div style="font-size: 11px; line-height: 1.55; color: #64748B;">
                                <strong>{{ $bankFullName }}</strong><br />
                                Support: <a href="mailto:{{ $bankSupportEmail }}" style="color: #0D7A43; text-decoration: none;">{{ $bankSupportEmail }}</a> &bull; &copy; {{ date('Y') }} All rights reserved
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
