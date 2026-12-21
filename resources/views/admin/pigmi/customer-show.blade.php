@extends('superadmin.layouts.app')

@section('page-title', 'Customer Details — '.$customer->name)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $customer->name }}</h1>
        <div class="page-breadcrumb">
            Pigmi &amp; Collection / Customer Details &bull;
            <span class="font-monospace">{{ $customer->customer_number }}</span> &bull;
            {{ $customer->mobile }}
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap d-print-none">
        @if($pigmiAccount)
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editPigmiAccountModal">
                <i class="bi bi-pencil me-1"></i> Edit Pigmi Account
            </button>
            <a href="{{ route('admin.pigmi.ledger.show', $pigmiAccount) }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-journal-text me-1"></i> Full Ledger
            </a>
        @endif
        <button onclick="window.print()" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="{{ route('admin.pigmi.customers', ['tab' => $activeTab]) }}" class="btn btn-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Customers
        </a>
    </div>
</div>

@include('admin.pigmi._nav')

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<!-- Customer Profile Overview -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><i class="bi bi-person-vcard me-2"></i>Customer Profile</h6>
        <span class="badge {{ $customer->status === 'ACTIVE' ? 'bg-success' : 'bg-secondary' }}">{{ $customer->status }}</span>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-6 col-md-3">
                <div class="text-muted">Customer Number</div>
                <div class="fw-semibold font-monospace">{{ $customer->customer_number }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Mobile</div>
                <div class="fw-semibold font-monospace">{{ $customer->mobile }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Email</div>
                <div class="fw-semibold">{{ $customer->email ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Branch</div>
                <div class="fw-semibold">{{ $customer->branch?->name ?? 'Free Field / Head Office' }}</div>
            </div>
            <div class="col-12 col-md-6">
                <div class="text-muted">Address</div>
                <div class="fw-semibold">
                    {{ $customer->address ?: '—' }}
                    @if($customer->pin_code)
                        <span class="text-muted">({{ $customer->pin_code }})</span>
                    @endif
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Primary Agent</div>
                <div class="fw-semibold">{{ $customer->agent?->name ?? '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Enrolled / Joined</div>
                <div class="fw-semibold">{{ $customer->created_at?->format('d M Y') ?? '—' }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Separate Summary Cards: Daily Collection vs Deposits Collection -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold small text-uppercase text-primary"><i class="bi bi-calendar2-check me-1"></i> Daily Collection (Pigmi)</span>
                @if($pigmiAccount)
                    <span class="badge {{ $pigmiAccount->status === 'ACTIVE' ? 'bg-success' : ($pigmiAccount->status === 'COMPLETED' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $pigmiAccount->status }}</span>
                @else
                    <span class="badge bg-light text-muted border">Not Enrolled</span>
                @endif
            </div>
            <div class="card-body">
                @if($pigmiAccount)
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="text-muted small">Pigmi A/C #</div>
                            <div class="fw-bold font-monospace">{{ $pigmiAccount->pigmi_account_number }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Assigned Daily Agent</div>
                            <div class="fw-semibold">{{ $pigmiAccount->assignedAgent?->name ?? 'Unassigned' }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Verified Daily Deposits</div>
                            <div class="fs-5 fw-bold text-success num-tabular">₹{{ number_format((float) $pigmiAccount->total_verified_deposits, 2) }}</div>
                            @if($pigmiPendingSum > 0)
                                <div class="small text-warning-emphasis">+₹{{ number_format($pigmiPendingSum, 2) }} pending</div>
                            @endif
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Interest ({{ number_format((float) ($pigmiAccount->interest_rate ?? 0), 2) }}% p.a.)</div>
                            <div class="fw-bold text-primary num-tabular">+₹{{ number_format($pigmiAccruedInterest, 2) }}</div>
                            <div class="small text-muted">Total: ₹{{ number_format($pigmiTotalWithInterest, 2) }}</div>
                        </div>
                    </div>
                @else
                    <div class="text-muted small py-2">This customer does not have a Daily Collection (Pigmi) account.</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold small text-uppercase text-success"><i class="bi bi-layers me-1"></i> Deposits Collection (Schemes)</span>
                <span class="badge bg-dark">{{ $deposits->count() }} {{ Str::plural('Account', $deposits->count()) }}</span>
            </div>
            <div class="card-body">
                @if($deposits->isNotEmpty())
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="text-muted small">Active / Total Deposits</div>
                            <div class="fs-5 fw-bold num-tabular">{{ $deposits->where('status', 'ACTIVE')->count() }} / {{ $deposits->count() }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Total Verified Collected</div>
                            <div class="fs-5 fw-bold text-success num-tabular">₹{{ number_format($depositsTotalCollected, 2) }}</div>
                            @if($depositsPendingSum > 0)
                                <div class="small text-warning-emphasis">+₹{{ number_format($depositsPendingSum, 2) }} pending</div>
                            @endif
                        </div>
                        <div class="col-12">
                            <div class="text-muted small">Deposit Submissions</div>
                            <div class="fw-semibold">{{ $depositSubmissions->count() }} total {{ Str::plural('submission', $depositSubmissions->count()) }}</div>
                        </div>
                    </div>
                @else
                    <div class="text-muted small py-2">This customer has no Scheme Deposit accounts.</div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Separate Collection Tabs -->
<ul class="nav nav-pills gap-2 mb-3 d-print-none">
    <li class="nav-item">
        <a href="{{ route('admin.pigmi.customers.show', ['customer' => $customer->id, 'tab' => 'daily']) }}"
           class="nav-link {{ $activeTab === 'daily' ? 'active bg-dark text-white fw-semibold' : 'bg-white text-dark border' }}">
            <i class="bi bi-calendar2-check me-1"></i> Daily Collection (Pigmi)
            <span class="badge {{ $activeTab === 'daily' ? 'bg-light text-dark' : 'bg-dark text-white' }} ms-1">{{ $pigmiCollections->count() }}</span>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.pigmi.customers.show', ['customer' => $customer->id, 'tab' => 'deposits']) }}"
           class="nav-link {{ $activeTab === 'deposits' ? 'active bg-dark text-white fw-semibold' : 'bg-white text-dark border' }}">
            <i class="bi bi-layers me-1"></i> Deposits Collection (Schemes)
            <span class="badge {{ $activeTab === 'deposits' ? 'bg-light text-dark' : 'bg-dark text-white' }} ms-1">{{ $deposits->count() }}</span>
        </a>
    </li>
</ul>

@if($activeTab === 'daily')
    @if($pigmiAccount)
        <!-- Daily Pigmi Account Details -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Daily Pigmi Account Details</h6>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Suggested Daily Amount</div>
                        <div class="fw-bold num-tabular">{{ $pigmiAccount->daily_expected_amount ? '₹'.number_format((float) $pigmiAccount->daily_expected_amount, 2) : 'Open / Varies' }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Target Balance</div>
                        <div class="fw-bold num-tabular">{{ (float) $pigmiAccount->target_amount > 0 ? '₹'.number_format((float) $pigmiAccount->target_amount, 2) : 'Open-ended Daily' }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Outstanding Balance</div>
                        <div class="fw-bold num-tabular">{{ (float) $pigmiAccount->target_amount > 0 ? '₹'.number_format((float) $pigmiAccount->outstanding_balance, 2) : 'Open-ended' }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Last Daily Collection</div>
                        <div class="fw-semibold">{{ $pigmiAccount->last_collection_date?->format('d M Y') ?? '—' }}</div>
                    </div>
                    @if($pigmiAccount->notes)
                        <div class="col-12">
                            <div class="text-muted">Notes</div>
                            <div>{{ $pigmiAccount->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Confirmed Daily Pigmi Ledger -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Confirmed Daily Collection Ledger (Verified)</h6>
                <span class="small text-muted">{{ $pigmiLedgerEntries->count() }} {{ Str::plural('entry', $pigmiLedgerEntries->count()) }}</span>
            </div>
            <div class="card-body p-0">
                @if($pigmiLedgerEntries->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <thead class="table-light">
                                <tr>
                                    <th>Collection Date</th>
                                    <th>Receipt #</th>
                                    <th>Agent</th>
                                    <th>Method</th>
                                    <th>UTR / Ref</th>
                                    <th class="text-end">Amount (₹)</th>
                                    <th class="text-end">Outstanding After (₹)</th>
                                    <th>Verified By</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pigmiLedgerEntries as $entry)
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
                                        <td class="font-monospace">{{ $entry->utr_number ?: '—' }}</td>
                                        <td class="text-end fw-bold text-success num-tabular">+₹{{ number_format((float) $entry->amount, 2) }}</td>
                                        <td class="text-end num-tabular">₹{{ number_format((float) $entry->outstanding_after, 2) }}</td>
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
                    <div class="p-4 text-center text-muted">No verified daily Pigmi ledger entries yet.</div>
                @endif
            </div>
        </div>

        <!-- All Daily Collection Submissions -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">All Daily Collection Submissions</h6>
                <span class="small text-muted">{{ $pigmiCollections->count() }} {{ Str::plural('submission', $pigmiCollections->count()) }}</span>
            </div>
            <div class="card-body p-0">
                @if($pigmiCollections->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <thead class="table-light">
                                <tr>
                                    <th>Collection #</th>
                                    <th>Date</th>
                                    <th>Agent</th>
                                    <th>Method</th>
                                    <th>UTR / Ref</th>
                                    <th class="text-end">Amount (₹)</th>
                                    <th>Proof</th>
                                    <th>Status</th>
                                    <th>Remarks / Reason</th>
                                    <th class="text-end">Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pigmiCollections as $col)
                                    <tr>
                                        <td class="font-monospace fw-semibold">{{ $col->collection_number }}</td>
                                        <td>
                                            <div>{{ $col->collection_date?->format('d M Y') }}</div>
                                            @if($col->transaction_date || $col->transaction_time)
                                                <div class="small text-primary">
                                                    Txn: {{ $col->transaction_date?->format('d M Y') ?? '—' }}
                                                    @if($col->transaction_time)
                                                        {{ \Carbon\Carbon::createFromFormat('H:i:s', strlen($col->transaction_time) === 5 ? $col->transaction_time.':00' : $col->transaction_time, 'Asia/Kolkata')->format('h:i A') }} IST
                                                    @endif
                                                </div>
                                            @elseif($col->created_at)
                                                <div class="small text-muted">{{ $col->created_at->timezone('Asia/Kolkata')->format('h:i A') }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $col->agent?->name ?? '—' }}</td>
                                        <td><span class="badge bg-light text-dark border">{{ $col->payment_method }}</span></td>
                                        <td class="font-monospace">{{ $col->utr_number ?: '—' }}</td>
                                        <td class="text-end fw-bold num-tabular">₹{{ number_format((float) $col->amount, 2) }}</td>
                                        <td>
                                            @if($col->screenshot_url)
                                                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#pigmiProofModal{{ $col->id }}">
                                                    <i class="bi bi-image"></i> View
                                                </button>
                                            @else
                                                <span class="text-muted small">None</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $col->status === 'VERIFIED' ? 'bg-success' : ($col->status === 'PENDING' ? 'bg-warning text-dark' : ($col->status === 'REVERSED' ? 'bg-secondary' : 'bg-danger')) }}">
                                                {{ $col->status }}
                                            </span>
                                        </td>
                                        <td class="small">{{ $col->rejection_reason ?? $col->verification_remarks ?? $col->remarks ?? '—' }}</td>
                                        <td class="text-end">
                                            @if($col->isVerified())
                                                <a href="{{ route('admin.pigmi.collections.receipt', $col) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                                                    <i class="bi bi-receipt"></i> Receipt
                                                </a>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @foreach($pigmiCollections as $col)
                        @if($col->screenshot_url)
                            <div class="modal fade" id="pigmiProofModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Payment Proof — {{ $col->collection_number }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body text-center">
                                            <img src="{{ $col->screenshot_url }}" alt="Payment Proof" class="img-fluid rounded border">
                                            <div class="small text-muted mt-2 font-monospace">UTR: {{ $col->utr_number ?: '—' }} &bull; ₹{{ number_format((float) $col->amount, 2) }}</div>
                                        </div>
                                        <div class="modal-footer">
                                            <a href="{{ $col->screenshot_url }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                                <i class="bi bi-box-arrow-up-right"></i> Open Full Image
                                            </a>
                                            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                @else
                    <div class="p-4 text-center text-muted">No daily collection submissions recorded yet.</div>
                @endif
            </div>
        </div>
    @else
        <div class="card border-0 shadow-sm">
            <div class="card-body p-5 text-center text-muted">
                This customer is not enrolled in Daily Collection (Pigmi).
            </div>
        </div>
    @endif
@else
    <!-- Deposits Collection: Scheme Deposit Accounts -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">Scheme Deposit Accounts</h6>
            <span class="small text-muted">{{ $depositSummaries->count() }} {{ Str::plural('account', $depositSummaries->count()) }}</span>
        </div>
        <div class="card-body p-0">
            @if($depositSummaries->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead class="table-light">
                            <tr>
                                <th>Deposit #</th>
                                <th>Scheme &amp; Frequency</th>
                                <th>Collection Agent</th>
                                <th class="text-end">Installment / Principal (₹)</th>
                                <th class="text-end">Paid (₹)</th>
                                <th class="text-end">Outstanding (₹)</th>
                                <th class="text-end">Maturity (₹)</th>
                                <th>Next Due</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($depositSummaries as $sum)
                                @php
                                    $depModel = $sum['model'];
                                    $assignedCollection = $depositAssignments
                                        ->first(fn ($a) => (int) $a->deposit_id === (int) $depModel->id || $a->account_type === \App\Models\CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS);
                                    $colAgent = $assignedCollection?->agent ?? $depModel->agent;
                                @endphp
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $sum['deposit_number'] }}</td>
                                    <td>
                                        <div class="fw-medium">{{ $sum['scheme']['name'] }}</div>
                                        <div class="small text-muted">{{ $sum['frequency'] }} &bull; {{ $sum['tenure'] }} {{ $sum['tenure_unit'] }}</div>
                                    </td>
                                    <td>
                                        @if($colAgent)
                                            <div>{{ $colAgent->name }}</div>
                                            <div class="small text-muted font-monospace">{{ $colAgent->agent_id }}</div>
                                        @else
                                            <span class="badge bg-secondary">Unassigned</span>
                                        @endif
                                    </td>
                                    <td class="text-end num-tabular fw-semibold">₹{{ number_format($sum['installment_amount'], 2) }}</td>
                                    <td class="text-end num-tabular text-success fw-semibold">
                                        ₹{{ number_format($sum['total_paid_amount'], 2) }}
                                        @if($sum['pending_verification_amount'] > 0)
                                            <div class="small text-warning-emphasis">+₹{{ number_format($sum['pending_verification_amount'], 2) }} pending</div>
                                        @endif
                                    </td>
                                    <td class="text-end num-tabular">₹{{ number_format($sum['outstanding_balance'], 2) }}</td>
                                    <td class="text-end num-tabular">₹{{ number_format($sum['maturity_amount'], 2) }}</td>
                                    <td class="small">{{ $sum['next_due_date'] ? \Carbon\Carbon::parse($sum['next_due_date'])->format('d M Y') : '—' }}</td>
                                    <td>
                                        <span class="badge {{ $sum['status'] === 'ACTIVE' ? 'bg-success' : ($sum['status'] === 'MATURED' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $sum['status'] }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-4 text-center text-muted">No scheme deposit accounts found for this customer.</div>
            @endif
        </div>
    </div>

    <!-- Deposits Collection Submissions -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">Deposit Collection Submissions</h6>
            <span class="small text-muted">{{ $depositSubmissions->count() }} {{ Str::plural('submission', $depositSubmissions->count()) }}</span>
        </div>
        <div class="card-body p-0">
            @if($depositSubmissions->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead class="table-light">
                            <tr>
                                <th>Collection #</th>
                                <th>Receipt #</th>
                                <th>Deposit # / Scheme</th>
                                <th>Date</th>
                                <th>Mode / Method</th>
                                <th>UTR / Ref</th>
                                <th class="text-end">Amount (₹)</th>
                                <th>Proof</th>
                                <th>Status</th>
                                <th>Agent</th>
                                <th>Verified / Rejected By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($depositSubmissions as $sub)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $sub->collection_number }}</td>
                                    <td class="font-monospace">{{ $sub->receipt_number ?: '—' }}</td>
                                    <td>
                                        <div class="font-monospace fw-semibold">{{ $sub->deposit?->deposit_number }}</div>
                                        <div class="small text-muted">{{ $sub->scheme?->name }}</div>
                                    </td>
                                     <td>
                                         <div>{{ $sub->collection_date?->format('d M Y') }}</div>
                                         @if($sub->transaction_date || $sub->transaction_time)
                                             <div class="small text-primary">
                                                 Txn: {{ $sub->transaction_date?->format('d M Y') ?? '—' }}
                                                 @if($sub->transaction_time)
                                                     {{ \Carbon\Carbon::createFromFormat('H:i:s', strlen($sub->transaction_time) === 5 ? $sub->transaction_time.':00' : $sub->transaction_time, 'Asia/Kolkata')->format('h:i A') }} IST
                                                 @endif
                                             </div>
                                         @elseif($sub->created_at)
                                             <div class="small text-muted">{{ $sub->created_at->timezone('Asia/Kolkata')->format('h:i A') }}</div>
                                         @endif
                                     </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">{{ $sub->collection_mode }}</span>
                                        <span class="badge bg-light text-dark border">{{ $sub->payment_method }}</span>
                                    </td>
                                    <td class="font-monospace">{{ $sub->utr_number ?: '—' }}</td>
                                    <td class="text-end fw-bold num-tabular">₹{{ number_format((float) $sub->amount, 2) }}</td>
                                    <td>
                                        @if($sub->screenshot_url)
                                            <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#depositProofModal{{ $sub->id }}">
                                                <i class="bi bi-image"></i> View
                                            </button>
                                        @else
                                            <span class="text-muted small">None</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $sub->status === 'VERIFIED' ? 'bg-success' : ($sub->status === 'PENDING' ? 'bg-warning text-dark' : ($sub->status === 'REVERSED' ? 'bg-secondary' : 'bg-danger')) }}">
                                            {{ $sub->status }}
                                        </span>
                                    </td>
                                    <td>{{ $sub->agent?->name ?? '—' }}</td>
                                    <td class="small">
                                        @if($sub->isVerified())
                                            <div>{{ $sub->verifiedBy?->name ?? 'Admin' }}</div>
                                            <div class="text-muted">{{ $sub->verified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
                                        @elseif($sub->isRejected())
                                            <div class="text-danger">{{ $sub->rejectedBy?->name ?? 'Admin' }}</div>
                                            <div class="text-muted">{{ $sub->rejection_reason }}</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @foreach($depositSubmissions as $sub)
                    @if($sub->screenshot_url)
                        <div class="modal fade" id="depositProofModal{{ $sub->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Payment Proof — {{ $sub->collection_number }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body text-center">
                                        <img src="{{ $sub->screenshot_url }}" alt="Payment Proof" class="img-fluid rounded border">
                                        <div class="small text-muted mt-2 font-monospace">UTR: {{ $sub->utr_number ?: '—' }} &bull; ₹{{ number_format((float) $sub->amount, 2) }}</div>
                                    </div>
                                    <div class="modal-footer">
                                        <a href="{{ $sub->screenshot_url }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-box-arrow-up-right"></i> Open Full Image
                                        </a>
                                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            @else
                <div class="p-4 text-center text-muted">No deposit collection submissions recorded yet.</div>
            @endif
        </div>
    </div>
@endif

@if($pigmiAccount)
<!-- Edit Pigmi Account Modal -->
<div class="modal fade" id="editPigmiAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.pigmi.customers.update', $pigmiAccount) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Update Pigmi Account — {{ $customer->name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Assigned Collection Agent</label>
                    <select name="assigned_agent_id" class="form-select">
                        <option value="">-- Unassigned --</option>
                        @foreach($pigmiAgents as $ag)
                            <option value="{{ $ag->id }}" {{ (int) $pigmiAccount->assigned_agent_id === (int) $ag->id ? 'selected' : '' }}>
                                {{ $ag->name }} ({{ $ag->agent_id }})
                            </option>
                        @endforeach
                    </select>
                </div>
                @php $hasTarget = (float) $pigmiAccount->target_amount > 0; @endphp
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label mb-0">Target / Committed Balance (₹)</label>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="enable_target" value="0">
                            <input class="form-check-input pigmi-target-toggle" type="checkbox" name="enable_target"
                                   id="showEditTargetToggle" value="1"
                                   data-target="#showEditTargetWrap"
                                   data-hint="#showEditTargetOffHint"
                                   {{ $hasTarget ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="showEditTargetToggle">ON / OFF</label>
                        </div>
                    </div>
                    <div id="showEditTargetOffHint" class="small text-muted {{ $hasTarget ? 'd-none' : '' }}">
                        Target is <strong>OFF</strong> — open-ended daily Pigmi.
                    </div>
                    <div id="showEditTargetWrap" class="{{ $hasTarget ? '' : 'd-none' }} mt-1">
                        <input type="number" step="0.01" min="0" name="target_amount" value="{{ $hasTarget ? (float) $pigmiAccount->target_amount : '' }}" class="form-control" placeholder="Enter target amount (₹)">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Suggested Daily Amount (₹)</label>
                    <input type="number" step="0.01" min="0" name="daily_expected_amount" value="{{ $pigmiAccount->daily_expected_amount }}" class="form-control" placeholder="Optional">
                </div>
                <div class="mb-3">
                    <label class="form-label">Interest Rate (% p.a.)</label>
                    <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ number_format((float) ($pigmiAccount->interest_rate ?? 0), 2, '.', '') }}" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label">Account Status</label>
                    <select name="status" class="form-select" required>
                        <option value="ACTIVE" {{ $pigmiAccount->status === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                        <option value="COMPLETED" {{ $pigmiAccount->status === 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                        <option value="INACTIVE" {{ $pigmiAccount->status === 'INACTIVE' ? 'selected' : '' }}>INACTIVE</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="2" class="form-control">{{ $pigmiAccount->notes }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('.pigmi-target-toggle').forEach(function(toggle) {
    toggle.addEventListener('change', function() {
        var wrap = document.querySelector(this.dataset.target);
        var hint = document.querySelector(this.dataset.hint);
        if (wrap) wrap.classList.toggle('d-none', !this.checked);
        if (hint) hint.classList.toggle('d-none', this.checked);
    });
});
</script>
@endpush
