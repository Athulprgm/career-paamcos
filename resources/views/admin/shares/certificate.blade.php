@php
    $details = $shareTransaction->certificateDetails();
    $logoPath = public_path('logo-transparent.png');
    $logoSrc = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
        : asset('logo-transparent.png');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digital Share Certificate — {{ $details['certificate_number'] }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 0;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            color: #111111;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
        }

        /* Screen Toolbar */
        .cert-toolbar {
            width: 297mm;
            margin: 5mm auto 3mm auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 4mm;
            padding: 2.5mm 4mm;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 2mm;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.08);
            font-size: 10pt;
        }

        .cert-toolbar-meta {
            display: flex;
            align-items: center;
            gap: 3mm;
            color: #334155;
            font-weight: 600;
        }

        .cert-toolbar-badge {
            display: inline-block;
            padding: 0.8mm 2.4mm;
            background: #dcfce7;
            color: #14532d;
            border: 1px solid #86efac;
            border-radius: 1.5mm;
            font-size: 8.5pt;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        .cert-toolbar-actions {
            display: flex;
            align-items: center;
            gap: 2.5mm;
        }

        .cert-btn {
            appearance: none;
            border: 1px solid transparent;
            border-radius: 1.5mm;
            padding: 1.8mm 4mm;
            font-size: 9.5pt;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            line-height: 1.2;
        }

        .cert-btn-primary {
            background: #143d11;
            color: #ffffff;
        }

        .cert-btn-primary:hover {
            background: #1b5117;
        }

        .cert-btn-secondary {
            background: #ffffff;
            color: #143d11;
            border-color: #143d11;
        }

        .cert-btn-secondary:hover {
            background: #f0fdf4;
        }

        .cert-btn-ghost {
            background: #ffffff;
            color: #475569;
            border-color: #cbd5e1;
        }

        .cert-btn-ghost:hover {
            background: #f8fafc;
        }

        /* A4 Landscape Sheet (Exact 297mm x 210mm) */
        .cert-stage {
            width: 297mm;
            margin: 0 auto 8mm auto;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.22);
            background: #ffffff;
        }

        .cert-page {
            width: 297mm;
            height: 210mm;
            padding: 2mm;
            background: #ffffff;
            overflow: hidden;
            page-break-after: avoid;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* Outer dark forest green frame + white dotted bead line + inner thin green border */
        .cert-green-band {
            width: 100%;
            height: 100%;
            background: #153d12;
            padding: 2mm;
            display: flex;
        }

        .cert-dotted-ring {
            width: 100%;
            height: 100%;
            border: 0.75mm dotted #ffffff;
            padding: 2mm;
            display: flex;
        }

        .cert-white-gap {
            width: 100%;
            height: 100%;
            background: #ffffff;
            padding: 1.4mm;
            display: flex;
        }

        .cert-inner-canvas {
            width: 100%;
            height: 100%;
            border: 0.45mm solid #153d12;
            position: relative;
            overflow: hidden;
            background: #ffffff;
        }

        /* Repeating diagonal PAAMSCS watermark (SVG foreground ensures print fidelity) */
        .cert-bg-pattern {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
        }

        /* Center grayscale emblem watermark */
        .cert-watermark-logo {
            position: absolute;
            left: 50%;
            top: 57%;
            transform: translate(-50%, -50%);
            width: 78mm;
            height: 78mm;
            object-fit: contain;
            opacity: 0.13;
            filter: grayscale(100%);
            z-index: 1;
            pointer-events: none;
        }

        /* Foreground Content Layer */
        .cert-content {
            position: relative;
            z-index: 2;
            width: 100%;
            height: 100%;
            padding: 4.5mm 10mm 4mm 10mm;
        }

        /* Header */
        .cert-header {
            position: relative;
            min-height: 27mm;
            padding-left: 28mm;
            padding-right: 4mm;
            text-align: center;
        }

        .cert-logo {
            position: absolute;
            left: 0;
            top: 0;
            width: 26mm;
            height: 26mm;
            object-fit: contain;
        }

        .cert-society-name {
            color: #191d6e;
            font-size: 16.5pt;
            font-weight: 800;
            letter-spacing: 0.01em;
            line-height: 1.15;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .cert-reg-line {
            color: #b51d1d;
            font-size: 10.5pt;
            font-weight: 700;
            letter-spacing: 0.015em;
            line-height: 1.25;
            margin-top: 1mm;
            text-transform: uppercase;
        }

        .cert-office-address {
            color: #111111;
            font-size: 8.5pt;
            font-weight: 700;
            line-height: 1.35;
            margin-top: 1.2mm;
            text-transform: uppercase;
        }

        .cert-contact-line {
            color: #111111;
            font-size: 8.5pt;
            font-weight: 600;
            line-height: 1.3;
            margin-top: 0.5mm;
        }

        /* Date / Title / Certificate No. Row */
        .cert-title-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            margin-top: 2mm;
            padding: 0 6mm;
        }

        .cert-meta-box {
            width: 62mm;
            display: flex;
            align-items: baseline;
            font-size: 10pt;
            font-weight: 700;
            color: #111111;
            padding-top: 0.5mm;
        }

        .cert-meta-label {
            width: 14mm;
            flex-shrink: 0;
        }

        .cert-meta-colon {
            width: 4mm;
            flex-shrink: 0;
        }

        .cert-meta-value {
            flex: 1;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
        }

        .cert-main-title {
            flex: 1;
            text-align: center;
            font-family: Georgia, 'Times New Roman', serif;
            font-size: 17pt;
            font-weight: 700;
            color: #b51d1d;
            letter-spacing: 0.04em;
            line-height: 1.15;
            padding-top: 2mm;
            text-transform: uppercase;
        }

        /* Declaration Paragraph */
        .cert-declaration {
            margin: 3mm 12mm 0 12mm;
            text-align: center;
            font-size: 10pt;
            font-weight: 600;
            line-height: 1.45;
            color: #111111;
        }

        /* Two-Column Data Grid */
        .cert-fields-grid {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8mm;
            margin: 6.5mm 6mm 0 6mm;
        }

        .cert-col-left {
            width: 47%;
        }

        .cert-col-right {
            width: 49%;
        }

        .cert-field-row {
            display: flex;
            align-items: flex-start;
            margin-bottom: 4.5mm;
            font-size: 10pt;
            line-height: 1.35;
        }

        .cert-col-left .cert-field-row {
            margin-bottom: 6mm;
        }

        .cert-field-label {
            width: 38mm;
            flex-shrink: 0;
            font-weight: 700;
            color: #111111;
            text-transform: uppercase;
            letter-spacing: 0.015em;
        }

        .cert-col-left .cert-field-label {
            width: 34mm;
        }

        .cert-field-colon {
            width: 4.5mm;
            flex-shrink: 0;
            font-weight: 700;
            color: #111111;
        }

        .cert-field-value {
            flex: 1;
            min-width: 0;
            font-weight: 600;
            color: #111111;
            word-break: break-word;
            overflow-wrap: break-word;
        }

        .cert-field-value--multiline {
            white-space: pre-line;
            line-height: 1.3;
            font-size: 9.5pt;
        }

        .cert-field-value--words {
            font-size: 9.2pt;
            line-height: 1.32;
        }

        .cert-field-value--strong {
            font-weight: 700;
            color: #0f172a;
        }

        /* Signature & Footer */
        .cert-footer {
            position: absolute;
            left: 10mm;
            right: 10mm;
            bottom: 3.5mm;
        }

        .cert-signature-block {
            width: 74mm;
            margin-left: auto;
            margin-right: 12mm;
            margin-bottom: 3.5mm;
            text-align: center;
        }

        .cert-signature-space {
            height: 12mm;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            padding-bottom: 1mm;
            font-size: 8.5pt;
            font-weight: 600;
            color: #475569;
        }

        .cert-signature-title {
            font-size: 10pt;
            font-weight: 700;
            letter-spacing: 0.02em;
            color: #111111;
            text-transform: uppercase;
        }

        .cert-bottom-ref {
            text-align: center;
            font-size: 8pt;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #334155;
        }

        @media print {
            html, body {
                width: 297mm;
                height: 210mm;
                background: #ffffff;
                overflow: hidden;
            }

            .no-print {
                display: none !important;
            }

            .cert-stage {
                width: 297mm;
                height: 210mm;
                margin: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="cert-toolbar no-print">
        <div class="cert-toolbar-meta">
            <span class="cert-toolbar-badge">A4 Landscape &bull; Print Ready</span>
            <span>Certificate No: {{ $details['certificate_number'] }}</span>
        </div>
        <div class="cert-toolbar-actions">
            <button type="button" onclick="window.print()" class="cert-btn cert-btn-primary">Print Certificate</button>
            <button type="button" onclick="window.print()" class="cert-btn cert-btn-secondary" title="Select 'Save as PDF' in the print destination">Download PDF</button>
            <button type="button" onclick="window.close()" class="cert-btn cert-btn-ghost">Close</button>
        </div>
    </div>

    <div class="cert-stage">
        <div class="cert-page">
            <div class="cert-green-band">
                <div class="cert-dotted-ring">
                    <div class="cert-white-gap">
                        <div class="cert-inner-canvas">
                            {{-- Repeating diagonal PAAMSCS watermark --}}
                            <svg class="cert-bg-pattern" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                <defs>
                                    <pattern id="paamscs-watermark" width="130" height="75" patternUnits="userSpaceOnUse" patternTransform="rotate(-30)">
                                        <text x="10" y="32" fill="#9c9774" fill-opacity="0.21" font-family="Segoe UI, Arial, sans-serif" font-size="13" font-weight="700" letter-spacing="1.5">PAAMSCS</text>
                                        <text x="72" y="68" fill="#9c9774" fill-opacity="0.21" font-family="Segoe UI, Arial, sans-serif" font-size="13" font-weight="700" letter-spacing="1.5">PAAMSCS</text>
                                    </pattern>
                                </defs>
                                <rect width="100%" height="100%" fill="url(#paamscs-watermark)" />
                            </svg>

                            {{-- Center circular emblem watermark --}}
                            <img src="{{ $logoSrc }}" alt="" class="cert-watermark-logo" aria-hidden="true">

                            <div class="cert-content">
                                {{-- Header --}}
                                <div class="cert-header">
                                    <img src="{{ $logoSrc }}" alt="Pristine Agro Co-operative Society Logo" class="cert-logo">
                                    <div class="cert-society-name">
                                        PRISTINE AGRO AND ALLIED MULTISTATE CO-OPERATIVE SOCIETY LTD.
                                    </div>
                                    <div class="cert-reg-line">
                                        MSCS/CR/1725/2026/MINISTRY CO-OPERATION | GOVT. OF INDIA
                                    </div>
                                    <div class="cert-office-address">
                                        ADMINISTRATIVE OFFICE: KM 3/1813 INDRAPADMAM,<br>
                                        BEHIND OLD MUNICIPAL BUSSTAND, KANHANGAD, 671315, KASARAGOD, KERALA.<br>
                                        +91 9497 457 125, 9497 628 324
                                    </div>
                                    <div class="cert-contact-line">
                                        www.paamscs.in &nbsp; Email: paamscooperative@gmail.com
                                    </div>
                                </div>

                                {{-- Date / Title / Certificate No. --}}
                                <div class="cert-title-row">
                                    <div class="cert-meta-box">
                                        <span class="cert-meta-label">Date</span>
                                        <span class="cert-meta-colon">:</span>
                                        <span class="cert-meta-value">{{ $details['issue_date'] }}</span>
                                    </div>

                                    <div class="cert-main-title">SHARE CERTIFICATE</div>

                                    <div class="cert-meta-box">
                                        <span class="cert-meta-label">No.</span>
                                        <span class="cert-meta-colon">:</span>
                                        <span class="cert-meta-value">{{ $details['certificate_number'] }}</span>
                                    </div>
                                </div>

                                {{-- Declaration --}}
                                <div class="cert-declaration">
                                    This is to Certify that the person named in this certificate is the registered shareholder of Pristine Agro and Allied
                                    Multistate Co-Operative Society, Registered by Govt. of India MSCS/CR/1725/2026, holding fully paid-up
                                    shares of Rs. {{ $details['share_price'] }}/- Only each, subject to the bye-laws of the Said Society.
                                </div>

                                {{-- Two-Column Certificate Fields --}}
                                <div class="cert-fields-grid">
                                    <div class="cert-col-left">
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">BRANCH</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--strong">{{ $details['branch_name'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">NAME</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--strong">{{ $details['holder_name'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">ADDRESS</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--multiline">{{ $details['address'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">AGE / GENDER</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value">{{ $details['age_gender'] }}</span>
                                        </div>
                                    </div>

                                    <div class="cert-col-right">
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">MEMBERSHIP NO</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--strong">{{ $details['membership_no'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">NOMINEE NAME</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value">{{ $details['nominee_name'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">RELATION</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value">{{ $details['nominee_relation'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">SHARE UNIT</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--strong">{{ $details['share_units'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">SHARE AMOUNT</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--strong">{{ $details['share_amount'] }}</span>
                                        </div>
                                        <div class="cert-field-row">
                                            <span class="cert-field-label">AMOUNT IN WORDS</span>
                                            <span class="cert-field-colon">:</span>
                                            <span class="cert-field-value cert-field-value--words">{{ $details['amount_in_words'] }}</span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Signature & Audit Reference Footer --}}
                                <div class="cert-footer">
                                    <div class="cert-signature-block">
                                        <div class="cert-signature-space"></div>
                                        <div class="cert-signature-title">AUTHORISED SIGNATURE &amp; SEAL</div>
                                    </div>
                                    <div class="cert-bottom-ref">
                                        &mdash;&mdash; Txn: {{ $details['transaction_number'] }}
                                        &bull; Account: {{ $details['share_account_number'] }}
                                        @if($details['distinctive_range'])
                                            &bull; Distinctive Nos: {{ $details['distinctive_range'] }}
                                        @endif
                                        &mdash;&mdash;
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
