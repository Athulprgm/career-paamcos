@extends('superadmin.layouts.app')

@section('page-title', 'Deposits Amount Collection')

@section('content')
@php
    $allowCash = (bool) ($usage['allow_cash'] ?? true);
    $allowUpi = (bool) ($usage['allow_upi'] ?? true);
    $defaultMethod = old('payment_method', $allowUpi && ! empty($qrConfig['qr_enabled']) ? 'UPI_QR' : ($allowCash ? 'CASH' : 'UPI_QR'));
    $isCollectable = $selectedDetail
        ? ((bool) $selectedDetail['allows_collection'] && ((bool) $selectedDetail['is_one_time'] || (float) $selectedDetail['next_due_amount'] > 0 || (float) $selectedDetail['overdue_amount'] > 0))
        : false;
    $initialAmtVal = old('amount', ($defaultAmount !== null && $defaultAmount > 0) ? number_format((float) $defaultAmount, 2, '.', '') : '');
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Deposits Amount Collection</h1>
        <div class="page-breadcrumb">Pigmi Collection / Collect authorized deposit scheme installments &amp; view full history</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('agent.pigmi.deposits.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-layers me-1"></i> Deposit Accounts
        </a>
        <a href="{{ route('agent.pigmi.deposit-collections.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-journal-check me-1"></i> History
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Overview Strip -->
<div class="row g-3 mb-4 text-center">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
            <div class="fs-4 fw-bold num-tabular">{{ $overview['accounts'] }}</div>
            <div class="small text-muted">Accounts</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
            <div class="fs-4 fw-bold num-tabular">{{ $overview['schemes'] }}</div>
            <div class="small text-muted">Schemes</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
            <div class="fs-4 fw-bold num-tabular text-warning-emphasis">{{ $overview['due_today'] }}</div>
            <div class="small text-muted">Due Today</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
            <div class="fs-4 fw-bold num-tabular text-danger">{{ $overview['overdue'] }}</div>
            <div class="small text-muted">Overdue</div>
        </div></div>
    </div>
</div>

<!-- Customer & Deposit Selector -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('agent.pigmi.deposits.collect') }}" class="row g-2 align-items-end">
            <div class="col-md-9">
                <label class="form-label fw-semibold small mb-1">Select Customer &amp; Deposit Account</label>
                <select name="deposit_id" class="form-select" onchange="this.form.submit()">
                    <option value="">-- Choose an assigned deposit account --</option>
                    @foreach($allDeposits as $dep)
                        <option value="{{ $dep['deposit_id'] }}" {{ (int) $selectedDepositId === (int) $dep['deposit_id'] ? 'selected' : '' }}>
                            {{ $dep['customer']['name'] }} ({{ $dep['customer']['mobile'] }}) — {{ $dep['scheme']['name'] }} ({{ $dep['deposit_number'] }})
                            @if($dep['overdue_amount'] > 0) [OVERDUE ₹{{ number_format((float) $dep['overdue_amount'], 0) }}]
                            @elseif($dep['is_due_today']) [DUE TODAY] @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-dark flex-fill">Load Account</button>
                @if($selectedDepositId)
                    <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-outline-secondary">Clear</a>
                @endif
            </div>
        </form>

        @if($customerDeposits->count() > 1)
            <div class="mt-3 pt-3 border-top">
                <div class="small text-muted fw-semibold mb-2">Other deposit accounts for this customer ({{ $customerDeposits->count() }}):</div>
                <div class="d-flex flex-wrap gap-1">
                    @foreach($customerDeposits as $cd)
                        <a href="{{ route('agent.pigmi.deposits.collect-account', $cd['deposit_id']) }}"
                           class="btn btn-sm {{ (int) $cd['deposit_id'] === (int) $selectedDepositId ? 'btn-dark' : 'btn-outline-secondary' }}">
                            {{ $cd['scheme']['name'] }} ({{ $cd['deposit_number'] }})
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

@if(! $selectedDetail)
    <!-- Prioritized Quick Due Customers -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold">Head Office Assigned Customers ({{ $allDeposits->count() }})</h6>
        </div>
        @if($allDeposits->isEmpty())
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                No deposit collection customers assigned to you yet.
            </div>
        @else
            <div class="list-group list-group-flush">
                @foreach($allDeposits as $dep)
                    @php
                        $isFullyPaid = (float) $dep['outstanding_balance'] <= 0;
                        $hasOverdue = ! $isFullyPaid && (float) $dep['overdue_amount'] > 0;
                        $dueAmt = $isFullyPaid ? 0.0 : ((float) $dep['next_due_amount'] > 0 ? (float) $dep['next_due_amount'] : (float) $dep['installment_amount']);
                    @endphp
                    <a href="{{ route('agent.pigmi.deposits.collect-account', $dep['deposit_id']) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-3 py-3">
                        <div class="min-w-0">
                            <div class="fw-bold text-dark">{{ $dep['customer']['name'] }}</div>
                            <div class="small text-muted">{{ $dep['scheme']['name'] }} &bull; <span class="font-monospace">{{ $dep['deposit_number'] }}</span></div>
                            <div class="small text-muted">Installment ₹{{ number_format((float) $dep['installment_amount'], 2) }} &bull; Outstanding ₹{{ number_format((float) $dep['outstanding_balance'], 2) }}</div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <div class="fw-bold num-tabular {{ $isFullyPaid ? 'text-success' : '' }}">₹{{ number_format($dueAmt, 2) }}</div>
                            <span class="badge {{ $isFullyPaid ? 'bg-success-subtle text-success' : ($hasOverdue ? 'bg-danger-subtle text-danger' : ($dep['is_due_today'] ? 'bg-warning-subtle text-warning-emphasis' : 'bg-light text-dark border')) }}">
                                {{ $isFullyPaid ? 'PAID' : ($hasOverdue ? 'OVERDUE' : ($dep['is_due_today'] ? 'DUE TODAY' : $dep['status'])) }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@else
    <!-- Selected Amount Summary Banner -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-3">
            <div class="row g-2 text-center">
                <div class="col-6 col-md-3">
                    <div class="small text-muted">Installment</div>
                    <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $selectedDetail['installment_amount'], 2) }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="small text-muted">Next Due</div>
                    <div class="fs-5 fw-bold num-tabular {{ $selectedDetail['is_due_today'] && $selectedDetail['outstanding_balance'] > 0 ? 'text-warning-emphasis' : '' }}">
                        ₹{{ number_format((float) ($selectedDetail['outstanding_balance'] <= 0 ? 0 : ($selectedDetail['next_due_amount'] > 0 ? $selectedDetail['next_due_amount'] : $selectedDetail['installment_amount'])), 2) }}
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="small text-muted">{{ $selectedDetail['overdue_amount'] > 0 ? 'Overdue' : 'Total Paid' }}</div>
                    <div class="fs-5 fw-bold num-tabular {{ $selectedDetail['overdue_amount'] > 0 ? 'text-danger' : 'text-success' }}">
                        ₹{{ number_format((float) ($selectedDetail['overdue_amount'] > 0 ? $selectedDetail['overdue_amount'] : $selectedDetail['total_paid_amount']), 2) }}
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="small text-muted">Outstanding</div>
                    <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $selectedDetail['outstanding_balance'], 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3-Tab Switcher (Collect / Full Details / History) -->
    @php $historyCount = count($selectedDetail['submissions'] ?? []) + count($selectedDetail['payment_history'] ?? []); @endphp
    <ul class="nav nav-pills mb-3 gap-2" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'collect' ? 'active bg-dark' : 'text-dark bg-white border' }}" data-bs-toggle="pill" data-bs-target="#tabCollect" type="button">
                <i class="bi bi-cash-stack me-1"></i> Collect
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'details' ? 'active bg-dark' : 'text-dark bg-white border' }}" data-bs-toggle="pill" data-bs-target="#tabDetails" type="button">
                <i class="bi bi-info-circle me-1"></i> Full Details
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'history' ? 'active bg-dark' : 'text-dark bg-white border' }}" data-bs-toggle="pill" data-bs-target="#tabHistory" type="button">
                <i class="bi bi-clock-history me-1"></i> History ({{ $historyCount }})
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Collect -->
        <div class="tab-pane fade {{ $activeTab === 'collect' ? 'show active' : '' }}" id="tabCollect">
            <form method="POST" action="{{ route('agent.pigmi.deposits.store', $selectedDetail['deposit_id']) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-4">
                                <h6 class="fw-bold mb-3">Collect Deposit Amount</h6>

                                @if(! $isCollectable)
                                    <div class="alert alert-success small mb-3">
                                        <i class="bi bi-check-circle-fill me-1"></i>
                                        {{ $selectedDetail['outstanding_balance'] <= 0 ? 'Deposit is fully paid. No further payments due.' : 'Payment for this month is already completed. Next payment is due next month.' }}
                                    </div>
                                @endif

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Collection Type</label>
                                    <select name="collection_mode" id="depModeSelect" class="form-select">
                                        @foreach(['CURRENT' => 'Current Due', 'OVERDUE' => 'Overdue', 'ADVANCE' => 'Advance', 'PARTIAL' => 'Partial', 'MULTIPLE' => 'Multiple Installments', 'ONE_TIME' => 'One-Time Deposit'] as $mVal => $mLabel)
                                            <option value="{{ $mVal }}" {{ old('collection_mode', $defaultMode) === $mVal ? 'selected' : '' }}>{{ $mLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3" id="depInstallmentWrap" style="{{ old('collection_mode', $defaultMode) === 'MULTIPLE' ? '' : 'display: none;' }}">
                                    <label class="form-label fw-semibold small">Installment Count</label>
                                    <div class="input-group input-group-sm" style="max-width: 180px;">
                                        <button type="button" class="btn btn-outline-dark" id="depInstDec">-</button>
                                        <input type="number" name="installment_count" id="depInstCount" value="{{ old('installment_count', 1) }}" min="1" max="120" class="form-control text-center fw-bold">
                                        <button type="button" class="btn btn-outline-dark" id="depInstInc">+</button>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-semibold small">Collection Amount (₹)</label>
                                    <div class="input-group input-group-lg">
                                        <span class="input-group-text fw-bold">₹</span>
                                        <input type="number" step="0.01" min="1" name="amount" id="depAmountInput" value="{{ $initialAmtVal }}" class="form-control fw-bold num-tabular" required>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    @if($selectedDetail['next_due_amount'] > 0)
                                        <button type="button" class="btn btn-outline-secondary btn-sm dep-chip" data-amt="{{ $selectedDetail['next_due_amount'] }}">Next Due (₹{{ number_format((float) $selectedDetail['next_due_amount'], 0) }})</button>
                                    @endif
                                    @if($selectedDetail['installment_amount'] > 0)
                                        <button type="button" class="btn btn-outline-secondary btn-sm dep-chip" data-amt="{{ $selectedDetail['installment_amount'] }}">1x (₹{{ number_format((float) $selectedDetail['installment_amount'], 0) }})</button>
                                    @endif
                                    @if($selectedDetail['overdue_amount'] > 0)
                                        <button type="button" class="btn btn-outline-danger btn-sm dep-chip" data-amt="{{ $selectedDetail['overdue_amount'] }}" data-mode="OVERDUE">Overdue (₹{{ number_format((float) $selectedDetail['overdue_amount'], 0) }})</button>
                                    @endif
                                    @if($selectedDetail['outstanding_balance'] > 0)
                                        <button type="button" class="btn btn-outline-dark btn-sm dep-chip" data-amt="{{ $selectedDetail['outstanding_balance'] }}">Full (₹{{ number_format((float) $selectedDetail['outstanding_balance'], 0) }})</button>
                                    @endif
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Collection Date (IST)</label>
                                    <input type="date" name="collection_date" value="{{ old('collection_date', $nowIst->toDateString()) }}" max="{{ $nowIst->toDateString() }}" class="form-control form-control-sm">
                                </div>

                                <div class="mb-0">
                                    <label class="form-label fw-semibold small">Remarks (Optional)</label>
                                    <textarea name="remarks" rows="2" class="form-control form-control-sm" placeholder="Collection notes">{{ old('remarks') }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-4">
                                <h6 class="fw-bold mb-3">Payment Mode &amp; Proof</h6>

                                @if(! $allowCash && ! $allowUpi)
                                    <div class="alert alert-danger small">Both Cash and UPI collections are disabled for your account.</div>
                                @else
                                    <div class="btn-group w-100 mb-3" role="group">
                                        @if($allowUpi)
                                            <input type="radio" class="btn-check" name="payment_method" id="depModeUpi" value="UPI_QR" {{ $defaultMethod !== 'CASH' ? 'checked' : '' }}>
                                            <label class="btn btn-outline-dark" for="depModeUpi"><i class="bi bi-qr-code-2 me-1"></i>UPI QR</label>
                                        @endif
                                        @if($allowCash)
                                            <input type="radio" class="btn-check" name="payment_method" id="depModeCash" value="CASH" {{ $defaultMethod === 'CASH' ? 'checked' : '' }}>
                                            <label class="btn btn-outline-dark" for="depModeCash"><i class="bi bi-cash-stack me-1"></i>Cash</label>
                                        @endif
                                    </div>

                                    <div id="depUpiSection" style="{{ $defaultMethod === 'CASH' ? 'display: none;' : '' }}">
                                        @include('agent.pigmi._upi-proof', [
                                            'prefix' => 'dep',
                                            'qrConfig' => $qrConfig,
                                            'initialAmount' => is_numeric($initialAmtVal) ? (float) $initialAmtVal : null,
                                            'nowIst' => $nowIst,
                                        ])
                                    </div>

                                    <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold mt-2" {{ ! $isCollectable ? 'disabled' : '' }}>
                                        <i class="bi bi-check2-circle me-1"></i>
                                        {{ $isCollectable ? 'Submit Deposit Collection' : 'Paid For This Month' }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Tab 2: Full Details -->
        <div class="tab-pane fade {{ $activeTab === 'details' ? 'show active' : '' }}" id="tabDetails">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom">
                        <div>
                            <h5 class="fw-bold mb-1">{{ $selectedDetail['customer']['name'] }}</h5>
                            <div class="small text-muted">Cust No: {{ $selectedDetail['customer']['customer_number'] ?: '—' }} &bull; {{ $selectedDetail['customer']['mobile'] }}</div>
                            @if($selectedDetail['customer']['email'])
                                <div class="small text-muted">{{ $selectedDetail['customer']['email'] }}</div>
                            @endif
                        </div>
                        <span class="badge {{ $selectedDetail['overdue_amount'] > 0 ? 'bg-danger' : 'bg-success' }}">
                            {{ $selectedDetail['overdue_amount'] > 0 ? 'OVERDUE' : $selectedDetail['status'] }}
                        </span>
                    </div>
                    <div class="row g-3 small">
                        <div class="col-6 col-md-3"><div class="text-muted">Deposit No</div><div class="fw-bold font-monospace">{{ $selectedDetail['deposit_number'] }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Scheme</div><div class="fw-bold">{{ $selectedDetail['scheme']['name'] }} {{ $selectedDetail['scheme']['code'] ? '('.$selectedDetail['scheme']['code'].')' : '' }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Frequency</div><div class="fw-bold">{{ $selectedDetail['frequency'] }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Tenure</div><div class="fw-bold">{{ $selectedDetail['tenure'] }} {{ $selectedDetail['tenure_unit'] }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Interest Rate</div><div class="fw-bold">{{ number_format((float) $selectedDetail['interest_rate'], 2) }}% p.a.</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Installment</div><div class="fw-bold num-tabular">₹{{ number_format((float) $selectedDetail['installment_amount'], 2) }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Total Paid</div><div class="fw-bold text-success num-tabular">₹{{ number_format((float) $selectedDetail['total_paid_amount'], 2) }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Outstanding</div><div class="fw-bold num-tabular">₹{{ number_format((float) $selectedDetail['outstanding_balance'], 2) }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Installments</div><div class="fw-bold">{{ $selectedDetail['paid_installments_count'] }}/{{ $selectedDetail['total_installments_count'] }} paid ({{ $selectedDetail['pending_installments_count'] }} pending)</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Next Due</div><div class="fw-bold">{{ $selectedDetail['next_due_date'] ? $selectedDetail['next_due_date'].' (₹'.number_format((float) $selectedDetail['next_due_amount'], 2).')' : 'None' }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Pending Verification</div><div class="fw-bold text-warning-emphasis num-tabular">₹{{ number_format((float) $selectedDetail['pending_verification_amount'], 2) }}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Start / Maturity</div><div class="fw-bold">{{ $selectedDetail['start_date'] ?: '—' }} &rarr; {{ $selectedDetail['maturity_date'] ?: '—' }}</div></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: History -->
        <div class="tab-pane fade {{ $activeTab === 'history' ? 'show active' : '' }}" id="tabHistory">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Submissions ({{ count($selectedDetail['submissions'] ?? []) }})</h6></div>
                        <div class="list-group list-group-flush">
                            @forelse(($selectedDetail['submissions'] ?? []) as $sub)
                                <a href="{{ route('agent.pigmi.deposit-collections.show', $sub['id']) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-semibold small font-monospace">{{ $sub['collection_number'] }} &bull; ₹{{ number_format((float) $sub['amount'], 2) }}</div>
                                        <div class="small text-muted">{{ $sub['collection_date'] }} &bull; {{ $sub['payment_method'] }} ({{ $sub['collection_mode'] }})</div>
                                    </div>
                                    <span class="badge {{ $sub['status'] === 'VERIFIED' ? 'bg-success' : ($sub['status'] === 'REJECTED' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ $sub['status'] }}</span>
                                </a>
                            @empty
                                <div class="p-4 text-center text-muted small">No submissions recorded for this deposit yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Verified Payment History ({{ count($selectedDetail['payment_history'] ?? []) }})</h6></div>
                        <div class="list-group list-group-flush">
                            @forelse(($selectedDetail['payment_history'] ?? []) as $pay)
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-semibold small font-monospace">{{ $pay['payment_number'] }} &bull; ₹{{ number_format((float) $pay['amount'], 2) }}</div>
                                        <div class="small text-muted">{{ $pay['payment_date'] }} &bull; {{ $pay['payment_method'] }}{{ $pay['reference_number'] ? ' • '.$pay['reference_number'] : '' }}</div>
                                    </div>
                                    <span class="badge bg-success-subtle text-success">PAID</span>
                                </div>
                            @empty
                                <div class="p-4 text-center text-muted small">No verified payment ledger entries yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const instAmt = {{ (float) $selectedDetail['installment_amount'] }};
        const depNum = @json($selectedDetail['deposit_number']);
        const modeSelect = document.getElementById('depModeSelect');
        const instWrap = document.getElementById('depInstallmentWrap');
        const instCount = document.getElementById('depInstCount');
        const amtInput = document.getElementById('depAmountInput');
        const upiSection = document.getElementById('depUpiSection');
        const qrPreviewUrl = @json(route('agent.pigmi.bank-qr.preview'));
        const staticQrUrl = @json($qrConfig['qr_image_url'] ?? '');
        let usePrefilledQr = true;
        let lastDynamicSvg = @json($qrConfig['qr_svg_data_uri'] ?? '');
        let qrTimer = null;

        function activeMethod() {
            const checked = document.querySelector('input[name="payment_method"]:checked');
            return checked ? checked.value : 'CASH';
        }

        function renderQr() {
            const qrBox = document.getElementById('depQrDisplayBox');
            const amtLabel = document.getElementById('depQrAmountLabel');
            const hint = document.getElementById('depQrHint');
            const staticBtn = document.getElementById('depQrModeStatic');
            const dynamicBtn = document.getElementById('depQrModeDynamic');
            const amt = parseFloat(amtInput?.value || '0');
            if (amtLabel) amtLabel.textContent = amt > 0 ? `₹${amt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '';
            if (staticBtn && dynamicBtn) {
                staticBtn.className = usePrefilledQr ? 'btn btn-outline-dark' : 'btn btn-dark';
                dynamicBtn.className = usePrefilledQr ? 'btn btn-dark' : 'btn btn-outline-dark';
            }
            if (!qrBox) return;
            if (!usePrefilledQr && staticQrUrl) {
                qrBox.innerHTML = `<img src="${staticQrUrl}" alt="Static Bank UPI QR" class="img-fluid rounded border bg-white p-2" style="max-height:200px;max-width:200px;">`;
                if (hint) hint.textContent = 'Ask the customer to scan and enter the exact amount.';
            } else if (lastDynamicSvg) {
                qrBox.innerHTML = `<img src="${lastDynamicSvg}" alt="Prefilled UPI QR" class="img-fluid rounded border bg-white p-2" style="max-height:200px;max-width:200px;">`;
                if (hint) hint.textContent = 'Ask the customer to scan — the amount fills in automatically.';
            }
        }

        async function refreshQr() {
            if (activeMethod() !== 'UPI_QR') return;
            const amt = parseFloat(amtInput?.value || '0');
            const url = `${qrPreviewUrl}?${amt > 0 ? 'amount=' + encodeURIComponent(amt) + '&' : ''}note=${encodeURIComponent('Deposit ' + depNum)}`;
            try {
                const res = await fetch(url);
                if (!res.ok) return;
                const data = await res.json();
                if (data.qr_svg_data_uri) lastDynamicSvg = data.qr_svg_data_uri;
                renderQr();
            } catch (_) {}
        }

        function scheduleQr() { clearTimeout(qrTimer); qrTimer = setTimeout(refreshQr, 300); }

        modeSelect?.addEventListener('change', function () {
            const isMulti = this.value === 'MULTIPLE';
            if (instWrap) instWrap.style.display = isMulti ? 'block' : 'none';
            if (isMulti && instAmt > 0 && amtInput && instCount) {
                amtInput.value = (instAmt * Math.max(1, parseInt(instCount.value || '1', 10))).toFixed(2);
                scheduleQr();
            }
        });

        function adjustInst(delta) {
            if (!instCount) return;
            const next = Math.max(1, Math.min(120, (parseInt(instCount.value || '1', 10) || 1) + delta));
            instCount.value = next;
            if (instAmt > 0 && amtInput) {
                amtInput.value = (instAmt * next).toFixed(2);
                scheduleQr();
            }
        }
        document.getElementById('depInstDec')?.addEventListener('click', () => adjustInst(-1));
        document.getElementById('depInstInc')?.addEventListener('click', () => adjustInst(1));
        instCount?.addEventListener('input', () => {
            const n = Math.max(1, parseInt(instCount.value || '1', 10) || 1);
            if (instAmt > 0 && amtInput) { amtInput.value = (instAmt * n).toFixed(2); scheduleQr(); }
        });

        document.querySelectorAll('.dep-chip').forEach(btn => {
            btn.addEventListener('click', () => {
                if (amtInput) amtInput.value = parseFloat(btn.dataset.amt || '0').toFixed(2);
                if (btn.dataset.mode && modeSelect) modeSelect.value = btn.dataset.mode;
                scheduleQr();
            });
        });

        amtInput?.addEventListener('input', scheduleQr);
        document.querySelectorAll('input[name="payment_method"]').forEach(r => r.addEventListener('change', () => {
            const isUpi = activeMethod() === 'UPI_QR';
            if (upiSection) upiSection.style.display = isUpi ? 'block' : 'none';
            if (isUpi) scheduleQr();
        }));
        document.getElementById('depQrModeStatic')?.addEventListener('click', () => { usePrefilledQr = false; renderQr(); });
        document.getElementById('depQrModeDynamic')?.addEventListener('click', () => { usePrefilledQr = true; renderQr(); });

        const ssInput = document.getElementById('depScreenshotInput');
        const ssWrap = document.getElementById('depScreenshotPreviewWrap');
        const ssImg = document.getElementById('depScreenshotPreviewImg');
        const ssName = document.getElementById('depScreenshotName');
        ssInput?.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) { ssWrap?.classList.add('d-none'); return; }
            const reader = new FileReader();
            reader.onload = e => {
                if (ssImg) ssImg.src = e.target.result;
                if (ssName) ssName.textContent = file.name;
                ssWrap?.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        });
        document.getElementById('depRemoveScreenshotBtn')?.addEventListener('click', () => {
            if (ssInput) ssInput.value = '';
            ssWrap?.classList.add('d-none');
        });

        const utrInput = document.getElementById('depUtrInput');
        const utrHint = document.getElementById('depUtrHint');
        utrInput?.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 12);
            if (!utrHint) return;
            if (this.value.length === 0) { utrHint.className = 'form-text small text-muted'; utrHint.textContent = 'Optional. If entered, must be exactly 12 digits (0–9).'; }
            else if (this.value.length === 12) { utrHint.className = 'form-text small text-success fw-semibold'; utrHint.textContent = 'Valid 12-digit UTR format.'; }
            else { utrHint.className = 'form-text small text-danger'; utrHint.textContent = `${this.value.length}/12 digits entered.`; }
        });

        document.querySelectorAll('.copy-upi-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                navigator.clipboard?.writeText(btn.dataset.upi || '');
                btn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
                setTimeout(() => { btn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
            });
        });
    })();
    </script>
@endif
@endsection
