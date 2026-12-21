@php
    $shareAccount = $shareAccount ?? $agent?->shareAccount;
    $approvedShareInvoices = $approvedShareInvoices ?? collect();
    $pendingShareCount = (int) ($pendingShareCount ?? 0);
    $isAdminContext = (bool) ($isAdminContext ?? false);
    $isStandaloneCard = (bool) ($isStandaloneCard ?? false);
    $signedUrls = $signedUrls ?? [];

    $totalShares = (int) ($shareAccount?->total_shares ?? 0);
    $totalCapital = (float) ($shareAccount?->total_amount ?? 0);
    $faceValue = (float) ($shareAccount?->share_price ?? \App\Models\ShareAccount::SHARE_VALUE);
    $accountNo = $shareAccount?->share_account_number ?? 'Not Allotted';
    $holderCode = (string) ($agent->member_code ?? $agent->agent_id ?? ('AGT#' . $agent->id));
    $hasActiveShares = $totalShares > 0;
    $cardStatus = $shareAccount?->status ?? \App\Models\ShareAccount::STATUS_PENDING;
    $distinctiveRanges = $approvedShareInvoices
        ->map(fn ($tx) => $tx->distinctive_range_label)
        ->filter()
        ->values();
@endphp

<div class="modern-section-card share-card-wrapper">
    <div class="modern-card-header flex-wrap">
        <div class="d-flex align-items-center gap-2">
            <div class="icon-badge-box icon-badge-emerald">
                <i class="bi bi-pie-chart-fill"></i>
            </div>
            <div>
                <h6 class="fw-bold text-heading mb-0">Digital Equity Share Card &amp; Invoices</h6>
                <small class="text-muted">Official Society Shareholding &amp; Approved Allotments</small>
            </div>
        </div>
        @if(! $isStandaloneCard)
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @if($isAdminContext)
                    @if($shareAccount)
                        <a href="{{ route('admin.shares.show', $shareAccount) }}" class="btn btn-outline-dark btn-sm rounded-pill px-3">
                            <i class="bi bi-journal-text me-1"></i> Ledger
                        </a>
                    @endif
                    <a href="{{ route('admin.shares.create', ['holder_type' => 'AGENT', 'holder_id' => $agent->id]) }}" class="btn btn-success btn-sm rounded-pill px-3">
                        <i class="bi bi-plus-circle me-1"></i> {{ $hasActiveShares ? 'Add Shares' : 'Allocate Shares' }}
                    </a>
                @else
                    <a href="{{ route('agent.shares.card') }}" target="_blank" class="btn btn-outline-dark btn-sm rounded-pill px-3">
                        <i class="bi bi-printer me-1"></i> Print Share Card
                    </a>
                    <a href="{{ route('agent.shares.index') }}" class="btn btn-success btn-sm rounded-pill px-3">
                        <i class="bi bi-pie-chart me-1"></i> Buy / Manage Shares
                    </a>
                @endif
            </div>
        @endif
    </div>

    <div class="modern-card-body">
        <!-- Digital Share Card Visual -->
        <div class="rounded-4 p-4 text-white mb-4 position-relative overflow-hidden shadow-sm"
             style="background: radial-gradient(circle at 90% 10%, rgba(52, 211, 153, 0.25) 0%, transparent 45%), radial-gradient(circle at 8% 92%, rgba(251, 191, 36, 0.14) 0%, transparent 42%), linear-gradient(135deg, #062c1e 0%, #14532d 55%, #0f766e 100%);">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <div class="text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.14em; color: #a7f3d0;">
                        Pristine Agro Co-operative Society
                    </div>
                    <h5 class="fw-bold mb-0 mt-1 text-white">Member Equity Share Card</h5>
                </div>
                <span class="badge rounded-pill px-3 py-2 fw-semibold"
                      style="background: rgba(255,255,255,0.16); color: #ffffff; border: 1px solid rgba(255,255,255,0.28); font-size: 0.72rem;">
                    @if($hasActiveShares)
                        <i class="bi bi-patch-check-fill text-warning me-1"></i> {{ $cardStatus }} SHAREHOLDER
                    @elseif($pendingShareCount > 0)
                        <i class="bi bi-hourglass-split text-warning me-1"></i> PENDING APPROVAL ({{ $pendingShareCount }})
                    @else
                        <i class="bi bi-info-circle me-1"></i> NO SHARES ALLOTTED
                    @endif
                </span>
            </div>

            <div class="row g-3 align-items-end mb-3">
                <div class="col-sm-6 col-md-4">
                    <div style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; color: rgba(255,255,255,0.72);">Share Account #</div>
                    <div class="font-monospace fw-bold fs-6 text-white">{{ $accountNo }}</div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; color: rgba(255,255,255,0.72);">Approved Shares</div>
                    <div class="fw-bold fs-4 num-tabular text-white">{{ number_format($totalShares) }} <span class="fs-6 fw-normal" style="color: #a7f3d0;">Units</span></div>
                </div>
                <div class="col-sm-12 col-md-4 text-md-end">
                    <div style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; color: rgba(255,255,255,0.72);">Share Capital Value</div>
                    <div class="fw-bold fs-4 num-tabular" style="color: #fde68a;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totalCapital, 2) }}</div>
                </div>
            </div>

            <div class="pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2 small"
                 style="border-top: 1px dashed rgba(255,255,255,0.25); color: rgba(255,255,255,0.88);">
                <div>
                    <span class="fw-semibold">{{ $agent->name }}</span>
                    <span class="font-monospace ms-1" style="color: #a7f3d0;">({{ $holderCode }})</span>
                </div>
                <div class="d-flex flex-wrap gap-3">
                    <span>Face Value: <strong>₹{{ number_format($faceValue, 2) }}</strong></span>
                    <span>Certificates: <strong>{{ $approvedShareInvoices->count() }}</strong></span>
                    @if($shareAccount?->first_allotted_at)
                        <span>Allotted: <strong>{{ $shareAccount->first_allotted_at->format('d M Y') }}</strong></span>
                    @endif
                </div>
            </div>

            @if($distinctiveRanges->isNotEmpty())
                <div class="mt-2 small" style="color: #d1fae5; font-size: 0.74rem;">
                    <strong>Distinctive Share Serials:</strong>
                    <span class="font-monospace">{{ $distinctiveRanges->implode(' | ') }}</span>
                </div>
            @endif
        </div>

        <!-- Approved Share Purchase Invoices & Certificates -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h6 class="fw-bold text-heading mb-0 small text-uppercase" style="letter-spacing: 0.06em;">
                Approved Share Invoices &amp; Certificates
            </h6>
            <span class="badge bg-light text-dark border rounded-pill">{{ $approvedShareInvoices->count() }} {{ \Illuminate\Support\Str::plural('Invoice', $approvedShareInvoices->count()) }}</span>
        </div>

        @if($approvedShareInvoices->isNotEmpty())
            <div class="table-responsive border rounded-3">
                <table class="table table-hover align-middle mb-0 text-nowrap small">
                    <thead>
                        <tr>
                            <th>Invoice / Receipt #</th>
                            <th>Certificate #</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Distinctive #</th>
                            <th>Approved Date</th>
                            <th class="text-end">Documents</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($approvedShareInvoices as $inv)
                            @php
                                $invUrl = $signedUrls[$inv->id]['invoice']
                                    ?? ($isAdminContext ? route('admin.shares.transactions.receipt', $inv) : route('agent.shares.receipt', $inv));
                                $certUrl = $signedUrls[$inv->id]['certificate']
                                    ?? ($isAdminContext ? route('admin.shares.transactions.certificate', $inv) : route('agent.shares.certificate', $inv));
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-bold font-monospace">{{ $inv->receipt_number ?: $inv->transaction_number }}</div>
                                    <div class="text-muted font-monospace" style="font-size: 0.72rem;">{{ $inv->transaction_number }}</div>
                                </td>
                                <td class="font-monospace fw-semibold text-success">{{ $inv->certificate_number ?? '—' }}</td>
                                <td class="text-end fw-bold num-tabular">{{ number_format($inv->shares_count) }}</td>
                                <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($inv->amount, 2) }}</td>
                                <td class="font-monospace">{{ $inv->distinctive_range_label ?? '—' }}</td>
                                <td class="text-muted">{{ $inv->approved_at?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ $invUrl }}" target="_blank" class="btn btn-outline-dark btn-sm py-1 px-2" style="font-size: 0.75rem;">
                                            <i class="bi bi-file-earmark-text me-1"></i> Invoice
                                        </a>
                                        @if($inv->certificate_number)
                                            <a href="{{ $certUrl }}" target="_blank" class="btn btn-outline-success btn-sm py-1 px-2" style="font-size: 0.75rem;">
                                                <i class="bi bi-award me-1"></i> Certificate
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-3 bg-light rounded-3 border text-center small text-muted">
                No approved share invoices yet. Once a share purchase is approved by administration, the official invoice and certificate will appear here.
            </div>
        @endif
    </div>
</div>
