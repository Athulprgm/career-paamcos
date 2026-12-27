<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digital Share Certificate — {{ $shareTransaction->certificate_number }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            background: #f1f5f9;
            color: #0f172a;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cert-wrapper {
            max-width: 1024px;
            margin: 20px auto;
            padding: 0 12px;
        }
        .cert-canvas {
            position: relative;
            width: 100%;
            aspect-ratio: 1024 / 682;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 12px 32px rgba(9, 88, 42, 0.16);
            background: #ffffff;
            container-type: inline-size;
        }
        .cert-bg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: fill;
            display: block;
            user-select: none;
            pointer-events: none;
        }
        .cert-pill {
            position: absolute;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 0.45cqw;
            color: #09582a;
            font-weight: 700;
            font-size: 1.10cqw;
            line-height: 1.1;
            text-align: center;
            white-space: nowrap;
            overflow: visible;
        }
        .cert-pill-code {
            font-family: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
            letter-spacing: 0.02em;
            font-size: 1.08cqw;
        }
        .cert-pill-seal {
            font-size: 1.05cqw;
            font-weight: 800;
        }
        .cert-declaration {
            position: absolute;
            left: 7.13%;
            top: 47.51%;
            width: 85.64%;
            height: 12.90%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.4cqw 1.4cqw;
            text-align: center;
            color: #1b2a1e;
            font-size: 1.20cqw;
            line-height: 1.38;
        }
        .cert-declaration strong {
            color: #09582a;
            font-weight: 700;
        }
        .cert-declaration .cert-words {
            font-style: italic;
            color: #37474f;
        }
        @media print {
            @page {
                size: landscape;
                margin: 8mm;
            }
            body {
                background: #ffffff;
            }
            .cert-wrapper {
                max-width: 100%;
                margin: 0;
                padding: 0;
            }
            .cert-canvas {
                border-radius: 0;
                box-shadow: none;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="container no-print pt-3 pb-1 text-end" style="max-width: 1024px;">
        <button onclick="window.print()" class="btn btn-success btn-sm">Print Share Certificate</button>
        <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">Close</button>
    </div>

    <div class="cert-wrapper">
        <div class="cert-canvas">
            <img
                src="{{ asset('images/share-certificate-template.jpg') }}"
                alt="Pristine Agro Digital Share Certificate"
                class="cert-bg"
            >

            {{-- 1. Certificate No. --}}
            <div class="cert-pill cert-pill-code" title="{{ $shareTransaction->certificate_number }}" style="left: 15.53%; top: 39.59%; width: 16.41%; height: 3.23%;">
                {{ $shareTransaction->certificate_number }}
            </div>

            {{-- 2. Share Account --}}
            <div class="cert-pill cert-pill-code" title="{{ $shareTransaction->shareAccount?->share_account_number ?? '' }}" style="left: 44.53%; top: 39.59%; width: 16.50%; height: 3.23%;">
                {{ $shareTransaction->shareAccount?->share_account_number ?? '—' }}
            </div>

            {{-- 3. Issue Date --}}
            <div class="cert-pill" style="left: 73.73%; top: 39.59%; width: 16.80%; height: 3.23%;">
                {{ $shareTransaction->approved_at?->format('d M Y') ?? '—' }}
            </div>

            {{-- 4. Center Declaration Statement --}}
            <div class="cert-declaration">
                <div>
                    This is to certify that
                    <strong>{{ $shareTransaction->holder_name }}</strong>
                    ({{ $shareTransaction->holder_code }}, {{ $shareTransaction->holder_type }}){{ $shareTransaction->branch ? ', attached to ' . $shareTransaction->branch->name . ' Branch,' : '' }}
                    is the registered holder of
                    <strong>{{ number_format($shareTransaction->shares_count) }}</strong>
                    fully paid-up Ordinary Equity Shares of face value
                    <strong>₹{{ number_format((float) $shareTransaction->share_price, 2) }}</strong>
                    each, totaling
                    <strong>₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($shareTransaction->amount, 2) }}</strong>.
                    Distinctive Nos: <strong>{{ $shareTransaction->distinctive_range_label }}</strong>.
                    <span class="cert-words">({{ \App\Services\CurrencyFormatter::toWords((float) $shareTransaction->amount, true) }} Only)</span>
                </div>
            </div>

            {{-- 5. Shares Allotted (This Tranche) --}}
            <div class="cert-pill" style="left: 16.02%; top: 69.79%; width: 15.92%; height: 2.93%;">
                {{ number_format($shareTransaction->shares_count) }} Shares
            </div>

            {{-- 6. Cumulative Shareholding --}}
            <div class="cert-pill" style="left: 44.92%; top: 69.21%; width: 17.48%; height: 3.23%;">
                {{ number_format($shareTransaction->balance_after_shares) }} Shares
            </div>

            {{-- 7. Payment Receipt Ref. --}}
            <div class="cert-pill cert-pill-code" title="{{ $shareTransaction->receipt_number ?? '' }}" style="left: 75.29%; top: 68.62%; width: 15.72%; height: 3.23%;">
                {{ $shareTransaction->receipt_number ?: '—' }}
            </div>

            {{-- 8. Authorized By --}}
            <div class="cert-pill" style="left: 9.28%; top: 84.46%; width: 23.05%; height: 3.23%;">
                {{ $shareTransaction->approver?->name ?? 'Society Administrator' }}
            </div>

            {{-- 9. Official Share Seal --}}
            <div class="cert-pill cert-pill-seal" style="left: 45.31%; top: 88.12%; width: 9.28%; height: 3.23%;">
                ₹{{ number_format((float) $shareTransaction->share_price, 0) }} / Share
            </div>

            {{-- 10. Transaction Ref. --}}
            <div class="cert-pill" style="left: 67.48%; top: 83.87%; width: 23.05%; height: 3.23%;">
                {{ $shareTransaction->transaction_number }}
            </div>
        </div>
    </div>
</body>
</html>
