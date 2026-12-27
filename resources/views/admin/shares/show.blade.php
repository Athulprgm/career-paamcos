@extends('superadmin.layouts.app')

@section('page-title', 'Share Account: ' . $shareAccount->share_account_number)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Shareholding Account: {{ $shareAccount->share_account_number }}</h1>
        <div class="page-breadcrumb">
            <a href="{{ route('admin.shares.index') }}" class="text-decoration-none text-muted">Share Management</a> / {{ $shareAccount->holder_name }}
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-shares') || auth()->user()->hasPermission('manage-shares'))
            <a href="{{ route('admin.shares.create', ['share_account_id' => $shareAccount->id]) }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle me-1"></i> Purchase Additional Shares
            </a>
        @endif
        <a href="{{ route('admin.shares.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Registry
        </a>
    </div>
</div>

<!-- Shareholder Summary -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <div class="small text-muted">Shareholder</div>
                        <h5 class="fw-bold mb-0">{{ $shareAccount->holder_name }}</h5>
                        <div class="small font-monospace text-muted">{{ $shareAccount->holder_code }}</div>
                    </div>
                    <span class="{{ $shareAccount->getStatusBadgeClass() }}">{{ $shareAccount->status }}</span>
                </div>
                <hr class="my-2">
                <div class="small d-flex justify-content-between py-1">
                    <span class="text-muted">Holder Type</span>
                    <span class="fw-semibold">{{ $shareAccount->holder_type }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                    <span class="text-muted">Branch</span>
                    <span class="fw-semibold">{{ $shareAccount->branch?->name ?? 'Free Field' }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                    <span class="text-muted">Phone</span>
                    <span class="fw-semibold">{{ $shareAccount->holder_phone ?? '—' }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card border h-100">
            <div class="card-body d-flex flex-column justify-content-center">
                <div class="small text-muted">Approved Shareholding Balance</div>
                <div class="display-6 fw-bold text-success num-tabular my-1">{{ number_format($shareAccount->total_shares) }} <span class="fs-6 fw-normal text-muted">Shares</span></div>
                <div class="small text-muted">Face Value: ₹{{ number_format((float) $shareAccount->share_price, 2) }} / share</div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card border h-100">
            <div class="card-body d-flex flex-column justify-content-center">
                <div class="small text-muted">Total Approved Share Capital</div>
                <div class="display-6 fw-bold num-tabular my-1">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($shareAccount->total_amount, 2) }}</div>
                <div class="small text-muted">
                    First Allotted: {{ $shareAccount->first_allotted_at?->format('d M Y') ?? 'Pending' }}
                </div>
                <div class="small mt-1">
                    <span class="text-muted">Latest Certificate #:</span>
                    <span class="fw-bold font-monospace text-success">{{ $shareAccount->latest_certificate_number ?? 'Pending Approval' }}</span>
                    @if(count($shareAccount->certificate_numbers) > 1)
                        <span class="text-muted">({{ count($shareAccount->certificate_numbers) }} issued)</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Complete Share Purchase History -->
<div class="card border">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Share Purchase &amp; Allotment History</h6>
        <span class="small text-muted">{{ $shareAccount->transactions->count() }} {{ Str::plural('transaction', $shareAccount->transactions->count()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($shareAccount->transactions->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Txn #</th>
                            <th>Type</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Distinctive #</th>
                            <th>Payment</th>
                            <th>Receipt #</th>
                            <th>Certificate #</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($shareAccount->transactions as $tx)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="fw-bold font-monospace text-decoration-none">
                                        {{ $tx->transaction_number }}
                                    </a>
                                    <div class="small text-muted">{{ $tx->created_at?->format('d M Y') }}</div>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $tx->purchase_type }}</span></td>
                                <td class="text-end fw-bold num-tabular">{{ number_format($tx->shares_count) }}</td>
                                <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
                                <td class="small font-monospace">{{ $tx->distinctive_range_label ?? '—' }}</td>
                                <td class="small">
                                    {{ str_replace('_', ' ', $tx->payment_mode) }}
                                    <div class="text-muted">{{ $tx->payment_date?->format('d M Y') }}</div>
                                </td>
                                <td class="small font-monospace">
                                    <a href="{{ route('admin.shares.transactions.receipt', $tx) }}" target="_blank" class="text-decoration-none">
                                        {{ $tx->receipt_number }}
                                    </a>
                                </td>
                                <td class="small font-monospace">
                                    @if($tx->certificate_number)
                                        <a href="{{ route('admin.shares.transactions.certificate', $tx) }}" target="_blank" class="text-success fw-semibold text-decoration-none">
                                            {{ $tx->certificate_number }}
                                        </a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td><span class="{{ $tx->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $tx->status) }}</span></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="btn btn-outline-dark btn-sm">Details</a>
                                        <a href="{{ route('admin.shares.transactions.receipt', $tx) }}" target="_blank" class="btn btn-outline-secondary btn-sm" title="Receipt">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                        @if($tx->isApproved() && $tx->certificate_number)
                                            <a href="{{ route('admin.shares.transactions.certificate', $tx) }}" target="_blank" class="btn btn-outline-success btn-sm" title="Certificate">
                                                <i class="bi bi-award"></i>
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
            <div class="text-center py-4 text-muted small">No share purchase transactions recorded yet.</div>
        @endif
    </div>
</div>
@endsection
