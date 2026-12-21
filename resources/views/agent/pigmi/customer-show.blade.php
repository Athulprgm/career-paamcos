@extends('superadmin.layouts.app')

@section('page-title', 'Customer Pigmi Ledger — '.$pigmiCustomerAccount->pigmi_account_number)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $pigmiCustomerAccount->customer?->name }} — Pigmi Ledger</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $pigmiCustomerAccount->pigmi_account_number }} &bull; {{ $pigmiCustomerAccount->customer?->customer_number }} &bull; {{ $pigmiCustomerAccount->customer?->mobile }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editCustomerModal">
            <i class="bi bi-pencil me-1"></i> Edit Customer
        </button>
        <a href="{{ route('agent.pigmi.dashboard') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Pigmi Portal
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm mb-4">
        <ul class="mb-0 ps-3 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Daily Expected</div>
                <div class="stat-value num-tabular">₹{{ number_format((float) ($pigmiCustomerAccount->daily_expected_amount ?? 0), 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Target Amount</div>
                <div class="stat-value num-tabular">
                    {{ (float) $pigmiCustomerAccount->target_amount > 0 ? '₹'.number_format((float) $pigmiCustomerAccount->target_amount, 2) : 'Open Daily' }}
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Verified Deposits</div>
                <div class="stat-value num-tabular text-success">₹{{ number_format((float) $pigmiCustomerAccount->total_verified_deposits, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Outstanding Balance</div>
                <div class="stat-value num-tabular">
                    {{ (float) $pigmiCustomerAccount->target_amount > 0 ? '₹'.number_format((float) $pigmiCustomerAccount->outstanding_balance, 2) : 'Open-ended' }}
                </div>
                <div class="small text-primary mt-1">
                    Interest: {{ number_format((float) ($pigmiCustomerAccount->interest_rate ?? 0), 2) }}% p.a. (+₹{{ number_format($pigmiCustomerAccount->calculateAccruedInterest(), 2) }})
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmed Ledger -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold">Confirmed Ledger ({{ $ledgerEntries->count() }})</h6>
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
                </tr>
            </thead>
            <tbody>
                @forelse($ledgerEntries as $entry)
                    <tr>
                        <td>{{ $entry->collection_date?->format('d M Y') }}</td>
                        <td class="font-monospace">
                            <a href="{{ route('agent.pigmi.collections.receipt', $entry->pigmi_collection_id) }}" target="_blank" class="fw-semibold text-decoration-none">
                                {{ $entry->receipt_number }}
                            </a>
                        </td>
                        <td><span class="badge bg-light text-dark border">{{ $entry->payment_method === 'CASH' ? 'Cash' : 'UPI QR' }}</span></td>
                        <td class="font-monospace">{{ $entry->utr_number }}</td>
                        <td class="text-end fw-bold text-success num-tabular">+₹{{ number_format((float) $entry->amount, 2) }}</td>
                        <td class="text-end num-tabular">₹{{ number_format((float) $entry->outstanding_after, 2) }}</td>
                        <td class="small">{{ $entry->verifier?->name ?? 'System' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No verified deposits recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- All Submissions -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold">All Submissions ({{ $submissions->count() }})</h6>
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
                        <td class="font-monospace fw-semibold">{{ $sub->collection_number }}</td>
                        <td>{{ $sub->collection_date?->format('d M Y') }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $sub->payment_method === 'CASH' ? 'Cash' : 'UPI QR' }}</span></td>
                        <td class="font-monospace">{{ $sub->utr_number }}</td>
                        <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $sub->amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $sub->isVerified() ? 'bg-success' : ($sub->isRejected() ? 'bg-danger' : 'bg-warning text-dark') }}">
                                {{ $sub->status }}
                            </span>
                        </td>
                        <td class="small">{{ $sub->rejection_reason ?? $sub->verification_remarks ?? $sub->remarks ?? '—' }}</td>
                        <td class="text-end">
                            @if($sub->isVerified())
                                <a href="{{ route('agent.pigmi.collections.receipt', $sub) }}" target="_blank" class="btn btn-outline-dark btn-sm py-0 px-2">Receipt</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No submissions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Edit Customer Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('agent.pigmi.customers.update', $pigmiCustomerAccount) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Pigmi Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" value="{{ old('name', $pigmiCustomerAccount->customer?->name) }}" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Mobile *</label>
                    <input type="text" name="mobile" value="{{ old('mobile', $pigmiCustomerAccount->customer?->mobile) }}" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Suggested Daily Amount (₹) (Optional)</label>
                    <input type="number" step="0.01" min="0" name="daily_expected_amount" value="{{ old('daily_expected_amount', $pigmiCustomerAccount->daily_expected_amount) }}" class="form-control" placeholder="Varies daily (optional)">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Target Amount (₹) (Optional)</label>
                    <input type="number" step="0.01" min="0" name="target_amount" value="{{ old('target_amount', (float) $pigmiCustomerAccount->target_amount > 0 ? $pigmiCustomerAccount->target_amount : '') }}" class="form-control" placeholder="Leave blank for open-ended daily Pigmi">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Interest Rate (% p.a.) (Optional)</label>
                    <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ old('interest_rate', number_format((float) ($pigmiCustomerAccount->interest_rate ?? 0), 2, '.', '')) }}" class="form-control" placeholder="0.00">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Email (Optional)</label>
                    <input type="email" name="email" value="{{ old('email', $pigmiCustomerAccount->customer?->email) }}" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Address (Optional)</label>
                    <input type="text" name="address" value="{{ old('address', $pigmiCustomerAccount->customer?->address) }}" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">PIN Code (Optional)</label>
                    <input type="text" name="pin_code" value="{{ old('pin_code', $pigmiCustomerAccount->customer?->pin_code) }}" class="form-control">
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Notes (Optional)</label>
                    <textarea name="notes" rows="2" class="form-control">{{ old('notes', $pigmiCustomerAccount->notes) }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Update Customer</button>
            </div>
        </form>
    </div>
</div>
@endsection
