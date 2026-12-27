<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $voucher['voucher_category'] }} — {{ $voucher['voucher_number'] }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            background: #f1f5f4;
            color: #0f172a;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .voucher-toolbar {
            max-width: 860px;
            margin: 18px auto 10px;
            padding: 0 12px;
        }
        .voucher-page {
            max-width: 860px;
            margin: 0 auto 28px;
            background: #ffffff;
            border: 1.5px solid #14532d;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 8px 28px rgba(15, 23, 42, 0.08);
        }
        .pride-header {
            background: linear-gradient(135deg, #064e3b 0%, #14532d 100%);
            color: #ffffff;
            padding: 18px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }
        .pride-brand-title {
            font-size: 1.15rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            margin: 0;
            color: #ffffff;
        }
        .pride-brand-sub {
            font-size: 0.76rem;
            color: #d1fae5;
            margin-top: 2px;
        }
        .pride-tag {
            display: inline-block;
            background: rgba(212, 166, 74, 0.2);
            border: 1px solid #d4a64a;
            color: #fef3c7;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 3px 9px;
            border-radius: 4px;
        }
        .voucher-subbar {
            background: #f8faf8;
            border-bottom: 1px solid #cbd5e1;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .voucher-title {
            font-size: 0.95rem;
            font-weight: 800;
            color: #14532d;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }
        .voucher-body {
            padding: 20px 24px 24px;
        }
        .meta-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 12px 14px;
            background: #fcfdfd;
            font-size: 0.82rem;
        }
        .meta-label {
            color: #64748b;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .meta-val {
            font-weight: 700;
            color: #0f172a;
        }
        .pride-table th {
            background: #ecfdf5 !important;
            color: #064e3b;
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-color: #cbd5e1;
        }
        .pride-table td {
            font-size: 0.82rem;
            border-color: #cbd5e1;
            vertical-align: middle;
        }
        .amount-box {
            background: #f0fdf4;
            border: 1px solid #86efac;
            border-radius: 6px;
            padding: 12px 16px;
            font-size: 0.84rem;
        }
        .sign-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
            margin-top: 26px;
            padding-top: 14px;
            border-top: 1px dashed #94a3b8;
            font-size: 0.76rem;
        }
        .sign-cell {
            text-align: center;
            padding-top: 28px;
            border-top: 1px solid #cbd5e1;
            margin-top: 14px;
        }
        .copy-badge {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #14532d;
            color: #14532d;
            background: #ffffff;
        }
        .duplicate-copy {
            display: none;
        }
        body.dual-copy .duplicate-copy {
            display: block;
            margin-top: 20px;
            page-break-before: auto;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm;
            }
            body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .voucher-page {
                max-width: 100%;
                margin: 0 0 12mm 0;
                box-shadow: none;
                border-radius: 0;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="voucher-toolbar no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="small text-muted">
            <strong>Authorized Pride Voucher</strong> &bull; {{ $voucher['voucher_number'] }}
        </div>
        <div class="d-flex gap-2">
            <button type="button" onclick="document.body.classList.toggle('dual-copy')" class="btn btn-outline-success btn-sm">
                Toggle Office + Member Dual Copy
            </button>
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">
                Print / Save PDF
            </button>
            <button type="button" onclick="window.close()" class="btn btn-outline-secondary btn-sm">
                Close
            </button>
        </div>
    </div>

    @foreach(['OFFICE COPY', 'MEMBER / PAYEE COPY'] as $copyIndex => $copyLabel)
    <div class="voucher-page {{ $copyIndex === 1 ? 'duplicate-copy' : '' }}">
        <div class="pride-header">
            <div class="d-flex align-items-center gap-3">
                @if(file_exists(public_path('logo.png')))
                    <div style="width:46px;height:46px;background:#fff;border-radius:6px;padding:3px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <img src="{{ asset('logo.png') }}" alt="Pristine Agro Logo" style="max-width:100%;max-height:100%;object-fit:contain;">
                    </div>
                @endif
                <div>
                    <h1 class="pride-brand-title">PRISTINE AGRO CO-OPERATIVE SOCIETY LTD.</h1>
                    <div class="pride-brand-sub">Multi-State Co-operative Credit &amp; Deposit Division &bull; Branch: {{ $voucher['branch_name'] }} ({{ $voucher['branch_code'] }})</div>
                </div>
            </div>
            <div class="text-end">
                <div class="pride-tag">{{ $voucher['reference_tag'] }}</div>
                <div class="mt-1 font-monospace fw-bold" style="font-size:0.9rem;">{{ $voucher['voucher_number'] }}</div>
            </div>
        </div>

        <div class="voucher-subbar">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="voucher-title">{{ $voucher['voucher_category'] }}</span>
                <span class="badge {{ $voucher['voucher_type_badge'] === 'PAYMENT' ? 'bg-danger' : 'bg-success' }}">{{ $voucher['voucher_type_badge'] }}</span>
                <span class="badge bg-light text-dark border">{{ $voucher['status'] }}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="small text-muted">Voucher Date: <strong class="text-dark">{{ $voucher['voucher_date'] }}</strong></span>
                <span class="copy-badge">{{ $copyLabel }}</span>
            </div>
        </div>

        <div class="voucher-body">
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="meta-box h-100">
                        <div class="meta-label">{{ $voucher['party_label'] }}</div>
                        <div class="meta-val fs-6">{{ $voucher['party_name'] }}</div>
                        <div class="font-monospace text-muted">{{ $voucher['party_code'] }} &bull; {{ $voucher['party_mobile'] }}</div>
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between">
                            <span class="text-muted">Scheme / Product:</span>
                            <span class="fw-semibold">{{ $voucher['scheme_name'] }}</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Nominee / Details:</span>
                            <span class="fw-medium">{{ $voucher['nominee_summary'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="meta-box h-100">
                        <div class="d-flex justify-content-between pb-1">
                            <span class="text-muted">{{ $voucher['account_reference_label'] }}</span>
                            <span class="meta-val font-monospace">{{ $voucher['account_reference'] }}</span>
                        </div>
                        <div class="d-flex justify-content-between pb-1">
                            <span class="text-muted">Payment Mode:</span>
                            <span class="fw-semibold">{{ $voucher['payment_mode'] }}</span>
                        </div>
                        <div class="d-flex justify-content-between pb-1">
                            <span class="text-muted">Reference / UTR:</span>
                            <span class="font-monospace fw-semibold">{{ $voucher['payment_reference'] }}</span>
                        </div>
                        <div class="d-flex justify-content-between pb-1">
                            <span class="text-muted">Advisor / Channel:</span>
                            <span class="fw-medium">{{ $voucher['advisor_name'] }}</span>
                        </div>
                        @if(! empty($voucher['meta_pills']))
                            <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">
                                @foreach($voucher['meta_pills'] as $pillLabel => $pillVal)
                                    <span class="badge bg-white text-dark border" style="font-size:0.7rem;">
                                        <span class="text-muted fw-normal">{{ $pillLabel }}:</span> {{ $pillVal }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <table class="table table-bordered pride-table mb-3">
                <thead>
                    <tr>
                        <th style="width: 30%;">Account Head / Particulars</th>
                        <th>Narration</th>
                        <th class="text-end" style="width: 16%;">Debit (₹)</th>
                        <th class="text-end" style="width: 16%;">Credit (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($voucher['lines'] as $line)
                        <tr>
                            <td class="fw-semibold">{{ $line['account_head'] }}</td>
                            <td class="text-secondary">{{ $line['narration'] }}</td>
                            <td class="text-end font-monospace">
                                {{ $line['debit'] !== null ? '₹'.\App\Services\CurrencyFormatter::formatIndianNumber($line['debit'], 2) : '—' }}
                            </td>
                            <td class="text-end font-monospace">
                                {{ $line['credit'] !== null ? '₹'.\App\Services\CurrencyFormatter::formatIndianNumber($line['credit'], 2) : '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="2" class="text-end text-uppercase small">Ledger Totals</td>
                        <td class="text-end font-monospace">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($voucher['total_debit'], 2) }}</td>
                        <td class="text-end font-monospace">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($voucher['total_credit'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>

            <div class="amount-box d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <div class="text-muted small text-uppercase fw-semibold">Amount in Words</div>
                    <div class="fw-bold text-dark">{{ $voucher['amount_in_words'] }}</div>
                </div>
                <div class="text-end">
                    <div class="text-muted small text-uppercase fw-semibold">{{ $voucher['net_amount_label'] }}</div>
                    <div class="fs-5 fw-bold text-success font-monospace">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($voucher['net_amount'], 2) }}</div>
                </div>
            </div>

            @if(! empty($voucher['remarks']))
                <div class="small text-muted mb-2">
                    <strong>Narration / Remarks:</strong> {{ $voucher['remarks'] }}
                </div>
            @endif

            <div class="sign-grid">
                <div>
                    <div class="text-muted text-center">Prepared By (Maker)</div>
                    <div class="sign-cell">
                        <div class="fw-bold text-dark">{{ $voucher['maker_name'] }}</div>
                        @if($voucher['maker_date'])
                            <div class="text-muted" style="font-size:0.68rem;">{{ $voucher['maker_date'] }}</div>
                        @endif
                    </div>
                </div>
                <div>
                    <div class="text-muted text-center">Verified By (Checker)</div>
                    <div class="sign-cell">
                        <div class="fw-bold text-dark">{{ $voucher['checker_name'] }}</div>
                        @if($voucher['checker_date'])
                            <div class="text-muted" style="font-size:0.68rem;">{{ $voucher['checker_date'] }}</div>
                        @endif
                    </div>
                </div>
                <div>
                    <div class="text-muted text-center">Authorized Signatory</div>
                    <div class="sign-cell">
                        <div class="fw-bold text-dark">{{ $voucher['authorizer_name'] }}</div>
                        @if($voucher['authorizer_date'])
                            <div class="text-muted" style="font-size:0.68rem;">{{ $voucher['authorizer_date'] }}</div>
                        @endif
                    </div>
                </div>
                <div>
                    <div class="text-muted text-center">Receiver / Member</div>
                    <div class="sign-cell">
                        <div class="fw-bold text-dark">{{ $voucher['receiver_label'] }}</div>
                        <div class="text-muted" style="font-size:0.68rem;">Printed {{ now()->format('d M Y, h:i A') }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endforeach
</body>
</html>
