@extends('superadmin.layouts.app')

@section('page-title', 'Customer Pigmi Ledger — '.$pigmiCustomerAccount->pigmi_account_number)

@section('content')
@php
    $cust = $pigmiCustomerAccount->customer;
    $kyc = $cust?->kyc;
    $phoneDigits = preg_replace('/\D+/', '', (string) ($cust?->mobile ?? ''));
    $waDigits = strlen($phoneDigits) === 10 ? '91'.$phoneDigits : $phoneDigits;
    $targetAmt = (float) $pigmiCustomerAccount->target_amount;
    $verifiedAmt = (float) $pigmiCustomerAccount->total_verified_deposits;
    $outstandingAmt = (float) $pigmiCustomerAccount->outstanding_balance;
    $availableAmt = max(0.0, round($outstandingAmt - (float) $pendingAmount, 2));
    $canCollect = $pigmiCustomerAccount->isActive() && ($targetAmt <= 0 || $availableAmt > 0);
    $goalPct = $targetAmt > 0 ? min(100, round(($verifiedAmt / $targetAmt) * 100)) : 0;
    $lastVisitText = $collectedToday
        ? 'Paid today'
        : ($daysSinceLast === null ? 'No visits yet' : ($daysSinceLast === 0 ? 'Visited today' : ($daysSinceLast === 1 ? 'Last visit yesterday' : "Last visit {$daysSinceLast} days ago")));
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $cust?->name }} — Saver Profile</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $pigmiCustomerAccount->pigmi_account_number }} &bull; {{ $cust?->customer_number }} &bull; {{ $cust?->mobile }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('agent.pigmi.customers.edit', $pigmiCustomerAccount) }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit Customer
        </a>
        <a href="{{ route('agent.pigmi.customers.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> My Customers
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Hero Saver Card -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #1C3A2A, #0A1510); color: #fff; border-radius: 22px;">
    <div class="card-body p-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="rounded-4 d-flex align-items-center justify-content-center fw-bold fs-4 flex-shrink-0" style="width: 56px; height: 56px; background: #C8F44D; color: #10201A;">
                        {{ strtoupper(substr((string) ($cust?->name ?? 'C'), 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                        <h4 class="fw-bold mb-1 text-truncate">{{ $cust?->name }}</h4>
                        <div class="small" style="color: rgba(255,255,255,0.75);">
                            {{ $lastVisitText }} &bull; <span class="font-monospace">{{ $pigmiCustomerAccount->pigmi_account_number }}</span>
                        </div>
                    </div>
                    <span class="badge rounded-pill ms-auto px-3 py-1 {{ $collectedToday ? '' : ($pigmiCustomerAccount->isActive() ? 'bg-warning text-dark' : 'bg-secondary') }}"
                          style="{{ $collectedToday ? 'background: #C8F44D; color: #10201A;' : '' }}">
                        {{ $collectedToday ? 'Paid today' : ($pigmiCustomerAccount->isActive() ? 'Waiting' : $pigmiCustomerAccount->status) }}
                    </span>
                </div>

                <div class="row g-3 p-3 rounded-4 mb-3" style="background: rgba(255,255,255,0.07); border: 1px solid rgba(255,255,255,0.12);">
                    <div class="col-6 col-sm-4">
                        <div class="small" style="color: rgba(255,255,255,0.68);">Saved So Far</div>
                        <div class="fs-4 fw-bold num-tabular" style="color: #C8F44D;">₹{{ number_format($verifiedAmt, 2) }}</div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="small" style="color: rgba(255,255,255,0.68);">{{ $targetAmt > 0 ? 'Still to Save' : 'Saves Daily' }}</div>
                        <div class="fs-4 fw-bold num-tabular">
                            @if($targetAmt > 0)
                                ₹{{ number_format($outstandingAmt, 2) }}
                            @elseif($pigmiCustomerAccount->daily_expected_amount)
                                ₹{{ number_format((float) $pigmiCustomerAccount->daily_expected_amount, 0) }}
                            @else
                                Flexible
                            @endif
                        </div>
                    </div>
                    <div class="col-12 col-sm-4">
                        <div class="small" style="color: rgba(255,255,255,0.68);">With Accrued Interest</div>
                        <div class="fs-5 fw-bold num-tabular">₹{{ number_format($totalWithInterest, 2) }}</div>
                        <div class="small" style="color: rgba(255,255,255,0.65);">{{ number_format((float) ($pigmiCustomerAccount->interest_rate ?? 0), 2) }}% p.a. (+₹{{ number_format($accruedInterest, 2) }})</div>
                    </div>
                </div>

                @if($targetAmt > 0)
                    <div class="d-flex justify-content-between small mb-1">
                        <span style="color: rgba(255,255,255,0.72);">Goal Progress</span>
                        <span class="fw-bold" style="color: #C8F44D;">{{ $goalPct }}% of ₹{{ number_format($targetAmt, 0) }}</span>
                    </div>
                    <div class="progress" style="height: 8px; background: rgba(255,255,255,0.14); border-radius: 999px;">
                        <div class="progress-bar" style="width: {{ $goalPct }}%; background: #C8F44D; border-radius: 999px;"></div>
                    </div>
                @endif
            </div>

            <div class="col-lg-5">
                <div class="d-grid gap-2">
                    @if($canCollect)
                        <a href="{{ route('agent.pigmi.collect', ['accountId' => $pigmiCustomerAccount->id]) }}"
                           class="btn fw-bold py-2" style="background: #C8F44D; color: #10201A;">
                            <i class="bi bi-qr-code-scan me-1"></i> Collect from {{ $cust?->name }}
                        </a>
                    @else
                        <button type="button" class="btn btn-outline-light py-2" disabled>
                            <i class="bi bi-check-circle me-1"></i> {{ $pigmiCustomerAccount->status }}
                        </button>
                    @endif
                    <div class="row g-2">
                        @if($phoneDigits)
                            <div class="col-6">
                                <a href="tel:{{ $phoneDigits }}" class="btn btn-outline-light w-100 btn-sm py-2">
                                    <i class="bi bi-telephone me-1"></i> Call
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener" class="btn btn-outline-light w-100 btn-sm py-2">
                                    <i class="bi bi-whatsapp me-1"></i> WhatsApp
                                </a>
                            </div>
                        @endif
                    </div>
                    <a href="{{ route('agent.pigmi.customers.edit', $pigmiCustomerAccount) }}" class="btn btn-sm text-white-50 border border-light border-opacity-25 py-2">
                        <i class="bi bi-pencil-square me-1"></i> Edit Profile, Plan &amp; KYC
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Profile & Plan Details -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold">Customer &amp; Account Details</h6>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-6 col-md-3">
                <div class="text-muted">Customer ID</div>
                <div class="fw-semibold font-monospace">{{ $cust?->customer_number }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Mobile</div>
                <div class="fw-semibold font-monospace">{{ $cust?->mobile }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Email</div>
                <div class="fw-semibold">{{ $cust?->email ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Usual Daily Saving</div>
                <div class="fw-semibold num-tabular">{{ $pigmiCustomerAccount->daily_expected_amount ? '₹'.number_format((float) $pigmiCustomerAccount->daily_expected_amount, 2) : 'Flexible' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Pending Verification</div>
                <div class="fw-semibold num-tabular {{ $pendingAmount > 0 ? 'text-warning-emphasis' : '' }}">
                    ₹{{ number_format((float) $pendingAmount, 2) }} ({{ $pendingCount }})
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Date of Birth / Age</div>
                <div class="fw-semibold">
                    @if($cust?->date_of_birth)
                        {{ $cust->date_of_birth->format('d M Y') }} ({{ $cust->date_of_birth->age }} yrs)
                    @else
                        —
                    @endif
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">KYC Document</div>
                <div class="fw-semibold font-monospace">
                    @if($kyc && $kyc->id_number)
                        {{ $idTypes[$kyc->id_type] ?? $kyc->id_type }}: {{ $kyc->id_number }}
                    @else
                        —
                    @endif
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Branch</div>
                <div class="fw-semibold">{{ $pigmiCustomerAccount->branch?->name ?: 'Head Office' }}</div>
            </div>
            @if($cust?->address || $cust?->pin_code)
                <div class="col-12 col-md-6">
                    <div class="text-muted">Address</div>
                    <div class="fw-semibold">{{ trim(($cust?->address ?? '').($cust?->pin_code ? ', PIN '.$cust->pin_code : ''), ', ') }}</div>
                </div>
            @endif
            @if($pigmiCustomerAccount->notes)
                <div class="col-12 col-md-6">
                    <div class="text-muted">Visit Notes</div>
                    <div class="fw-semibold">{{ $pigmiCustomerAccount->notes }}</div>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Confirmed Savings Passbook -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Confirmed Savings Passbook ({{ $ledgerEntries->count() }})</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 text-nowrap">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Receipt #</th>
                    <th>Mode</th>
                    <th>Reference / UTR</th>
                    <th class="text-end">Amount (₹)</th>
                    <th class="text-end">Outstanding After (₹)</th>
                    <th>Verified By</th>
                    <th class="text-end">Downloads</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ledgerEntries as $entry)
                    <tr>
                        <td>{{ $entry->collection_date?->format('d M Y') }}</td>
                        <td class="font-monospace">
                            <a href="{{ route('agent.pigmi.collections.receipt', $entry->pigmi_collection_id) }}" class="fw-semibold text-decoration-none">
                                {{ $entry->receipt_number }}
                            </a>
                        </td>
                        <td><span class="badge bg-light text-dark border">{{ $entry->payment_method === 'CASH' ? 'Cash' : 'UPI QR' }}</span></td>
                        <td class="font-monospace">{{ $entry->utr_number }}</td>
                        <td class="text-end fw-bold text-success num-tabular">+₹{{ number_format((float) $entry->amount, 2) }}</td>
                        <td class="text-end num-tabular">₹{{ number_format((float) $entry->outstanding_after, 2) }}</td>
                        <td class="small">{{ $entry->verifier?->name ?? 'System' }}</td>
                        <td class="text-end">
                            <a href="{{ route('agent.pigmi.collections.receipt.pdf', $entry->pigmi_collection_id) }}" class="btn btn-outline-dark btn-sm py-0 px-2">PDF</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No verified deposits recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- All Visits & Submissions -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">All Visits &amp; Submissions ({{ $submissions->count() }})</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 text-nowrap">
            <thead class="table-light">
                <tr>
                    <th>Collection #</th>
                    <th>Date</th>
                    <th>Mode</th>
                    <th>Ref / UTR</th>
                    <th class="text-end">Amount (₹)</th>
                    <th>Status</th>
                    <th>Notes</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($submissions as $sub)
                    <tr>
                        <td class="font-monospace fw-semibold">
                            <a href="{{ route('agent.pigmi.collections.show', $sub) }}" class="text-decoration-none">{{ $sub->collection_number }}</a>
                        </td>
                        <td>{{ $sub->collection_date?->format('d M Y') }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $sub->payment_method === 'CASH' ? 'Cash' : 'UPI QR' }}</span></td>
                        <td class="font-monospace">{{ $sub->utr_number }}</td>
                        <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $sub->amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $sub->isVerified() ? 'bg-success' : ($sub->isRejected() ? 'bg-danger' : ($sub->status === 'REVERSED' ? 'bg-secondary' : 'bg-warning text-dark')) }}">
                                {{ $sub->status }}
                            </span>
                        </td>
                        <td class="small">{{ $sub->rejection_reason ?? $sub->verification_remarks ?? $sub->remarks ?? '—' }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('agent.pigmi.collections.show', $sub) }}" class="btn btn-outline-secondary py-0 px-2">Details</a>
                                @if(! $sub->isRejected() && $sub->status !== 'REVERSED')
                                    <a href="{{ route('agent.pigmi.collections.receipt', $sub) }}" class="btn btn-outline-dark py-0 px-2">
                                        {{ $sub->isPending() ? 'Ack' : 'Receipt' }}
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No submissions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
