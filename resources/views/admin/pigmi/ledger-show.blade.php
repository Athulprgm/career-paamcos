@extends('superadmin.layouts.app')

@section('page-title', 'Customer Ledger — '.$pigmiCustomerAccount->pigmi_account_number)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $pigmiCustomerAccount->customer?->name }} — Pigmi Ledger</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $pigmiCustomerAccount->pigmi_account_number }} &bull; {{ $pigmiCustomerAccount->customer?->customer_number }}</div>
    </div>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer me-1"></i> Print Statement</button>
        <a href="{{ route('admin.pigmi.ledger') }}" class="btn btn-outline-dark btn-sm">Back to Ledger</a>
    </div>
</div>

@include('admin.pigmi._nav')

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Target Amount</div>
                <div class="stat-value num-tabular">₹{{ number_format((float) $pigmiCustomerAccount->target_amount, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Verified Deposits</div>
                <div class="stat-value num-tabular text-success">₹{{ number_format((float) $pigmiCustomerAccount->total_verified_deposits, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Outstanding Balance</div>
                <div class="stat-value num-tabular">₹{{ number_format((float) $pigmiCustomerAccount->outstanding_balance, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Interest Rate &amp; Accrued</div>
                <div class="stat-value num-tabular text-primary">{{ number_format((float) ($pigmiCustomerAccount->interest_rate ?? 0), 2) }}% p.a.</div>
                <div class="small text-muted">Accrued: ₹{{ number_format((float) ($accruedInterest ?? 0), 2) }} &bull; Total: ₹{{ number_format((float) ($totalWithInterest ?? $pigmiCustomerAccount->total_verified_deposits), 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Assigned Agent</div>
                <div class="fw-bold">{{ $pigmiCustomerAccount->assignedAgent?->name ?? 'Unassigned' }}</div>
                <div class="small text-muted font-monospace">{{ $pigmiCustomerAccount->assignedAgent?->agent_id }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmed Ledger Table -->
<div class="card mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold">Confirmed Customer Ledger (Verified Payments Only)</h6>
    </div>
    <div class="card-body p-0">
        @if($ledgerEntries->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Collection Date</th>
                            <th>Receipt #</th>
                            <th>Collection Agent</th>
                            <th>Method</th>
                            <th>UPI Reference (UTR)</th>
                            <th class="text-end">Amount (₹)</th>
                            <th class="text-end">Outstanding After (₹)</th>
                            <th>Verified By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ledgerEntries as $entry)
                            <tr>
                                <td>
                                    <div>{{ $entry->collection_date?->format('d M Y') }}</div>
                                    @if($entry->collection?->created_at)
                                        <div class="small text-muted">{{ $entry->collection->created_at->timezone('Asia/Kolkata')->format('h:i A') }}</div>
                                    @endif
                                </td>
                                <td class="font-monospace">
                                    <a href="{{ route('admin.pigmi.collections.receipt', $entry->pigmi_collection_id) }}" target="_blank" class="text-decoration-none fw-semibold">
                                        {{ $entry->receipt_number }}
                                    </a>
                                </td>
                                <td>{{ $entry->agent?->name }} <span class="text-muted small font-monospace">({{ $entry->agent?->agent_id }})</span></td>
                                <td><span class="badge bg-light text-dark border">{{ $entry->payment_method }}</span></td>
                                <td class="font-monospace">{{ $entry->utr_number }}</td>
                                <td class="text-end fw-bold text-success num-tabular">+₹{{ number_format((float) $entry->amount, 2) }}</td>
                                <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $entry->outstanding_after, 2) }}</td>
                                <td>
                                    <div>{{ $entry->verifier?->name ?? 'Admin' }}</div>
                                    <div class="small text-muted">{{ $entry->verified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 text-center text-muted">No verified Pigmi ledger entries yet. Pending and rejected submissions do not alter the confirmed ledger.</div>
        @endif
    </div>
</div>

<!-- Complete Submission History (including Pending & Rejected) -->
<div class="card">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold">All Payment Submissions History</h6>
    </div>
    <div class="card-body p-0">
        @if($allSubmissions->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Collection #</th>
                            <th>Date</th>
                            <th>Agent</th>
                            <th>UTR Reference</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Status</th>
                            <th>Notes / Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($allSubmissions as $sub)
                            <tr>
                                <td class="font-monospace">{{ $sub->collection_number }}</td>
                                <td>{{ $sub->collection_date?->format('d M Y') }}</td>
                                <td>{{ $sub->agent?->name }}</td>
                                <td class="font-monospace">{{ $sub->utr_number }}</td>
                                <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $sub->amount, 2) }}</td>
                                <td>
                                    <span class="badge {{ $sub->isVerified() ? 'bg-success' : ($sub->isRejected() ? 'bg-danger' : 'bg-warning text-dark') }}">{{ $sub->status }}</span>
                                </td>
                                <td class="small">{{ $sub->rejection_reason ?? $sub->verification_remarks ?? $sub->remarks ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 text-center text-muted">No payment submissions recorded for this customer yet.</div>
        @endif
    </div>
</div>
@endsection
