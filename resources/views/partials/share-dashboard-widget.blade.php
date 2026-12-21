@php
    $fmt = \App\Services\CurrencyFormatter::class;
    $shareSummary = $shareSummary ?? [
        'total_shareholders' => 0,
        'agent_shareholders' => 0,
        'customer_shareholders' => 0,
        'total_approved_shares' => 0,
        'total_share_capital' => 0.0,
        'pending_purchases_count' => 0,
        'pending_purchases_amount' => 0.0,
        'recent_transactions' => collect(),
    ];
@endphp

<div class="mx-card">
    <div class="mx-card-head mb-3">
        <div>
            <h3 class="mx-card-title">Share Capital &amp; Shareholder Overview</h3>
            <p class="mx-card-sub">Member equity ledger (₹100/share &bull; Agent min 5 &bull; Customer min 1)</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.shares.create') }}" class="mx-pill-btn primary py-1 px-2" style="font-size: 0.72rem;">
                <i class="bi bi-plus-lg"></i> Allocate Shares
            </a>
            <a href="{{ route('admin.shares.index') }}" class="mx-more-btn" title="Shareholders Registry">
                <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- 6 Share Metrics Grid -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.shares.index') }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Total Shareholders</div>
                <div class="mx-mini-val">{{ number_format($shareSummary['total_shareholders']) }}</div>
                <div class="mx-mini-sub">Active equity holders</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.shares.index', ['holder_type' => 'AGENT']) }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Agent Shareholders</div>
                <div class="mx-mini-val">{{ number_format($shareSummary['agent_shareholders']) }}</div>
                <div class="mx-mini-sub">Min 5 shares</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.shares.index', ['holder_type' => 'CUSTOMER']) }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Customer Holders</div>
                <div class="mx-mini-val">{{ number_format($shareSummary['customer_shareholders']) }}</div>
                <div class="mx-mini-sub">Min 1 share</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.shares.index') }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Approved Shares</div>
                <div class="mx-mini-val text-success">{{ number_format($shareSummary['total_approved_shares']) }}</div>
                <div class="mx-mini-sub">Issued units</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.reports.shares') }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Share Capital</div>
                <div class="mx-mini-val">₹{{ $fmt::formatIndianNumber($shareSummary['total_share_capital'], 0) }}</div>
                <div class="mx-mini-sub">₹100 / share</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('admin.shares.transactions', ['status' => 'PENDING_VERIFICATION']) }}" class="mx-mini-card text-decoration-none d-block h-100">
                <div class="mx-mini-title">Pending Purchases</div>
                <div class="mx-mini-val text-warning-emphasis">{{ number_format($shareSummary['pending_purchases_count']) }}</div>
                <div class="mx-mini-sub">₹{{ $fmt::formatIndianNumber($shareSummary['pending_purchases_amount'], 0) }}</div>
            </a>
        </div>
    </div>

    <!-- Recent Share Transactions -->
    @if($shareSummary['recent_transactions']->isNotEmpty())
        <div class="table-responsive border-0 shadow-none">
            <table class="mx-table">
                <thead>
                    <tr>
                        <th>Txn #</th>
                        <th>Shareholder</th>
                        <th class="text-end">Shares</th>
                        <th class="text-end">Amount (₹)</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($shareSummary['recent_transactions'] as $tx)
                        <tr>
                            <td>
                                <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="mx-code text-decoration-none">
                                    {{ $tx->transaction_number }}
                                </a>
                            </td>
                            <td>
                                <div class="fw-semibold" style="color: var(--text-heading);">{{ $tx->holder_name }}</div>
                                <div style="font-size: 0.7rem; color: var(--text-muted);">{{ $tx->holder_type }} &bull; {{ $tx->holder_code }}</div>
                            </td>
                            <td class="text-end fw-bold num-tabular">{{ number_format($tx->shares_count) }}</td>
                            <td class="text-end fw-bold num-tabular" style="color: var(--text-heading);">₹{{ $fmt::formatIndianNumber((float) $tx->amount, 2) }}</td>
                            <td>
                                <span class="{{ $tx->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $tx->status) }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="mx-pill-btn ghost py-1 px-2" style="font-size: 0.7rem;">
                                    View
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="mx-empty py-3">
            <div class="fw-bold mb-1" style="color: var(--text-heading);">No Share Transactions Recorded Yet</div>
            <p class="small mb-2">Allocate initial shares for an Agent (min. 5) or Customer (min. 1) to build society share capital.</p>
            <a href="{{ route('admin.shares.create') }}" class="mx-pill-btn primary py-1 px-3" style="font-size: 0.75rem;">
                <i class="bi bi-plus-lg"></i> Record First Share Purchase
            </a>
        </div>
    @endif
</div>
