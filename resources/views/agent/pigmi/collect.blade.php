@extends('superadmin.layouts.app')

@section('page-title', 'Collect Daily Pigmi Saving')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Collect a Saving</h1>
        <div class="page-breadcrumb">Pigmi Collection / Record Cash or UPI QR daily deposit in seconds</div>
    </div>
    <a href="{{ route('agent.pigmi.dashboard') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Hub
    </a>
</div>

@include('agent.pigmi._nav')

@php
    $allowCash = (bool) ($usage['allow_cash'] ?? true);
    $allowUpi = (bool) ($usage['allow_upi'] ?? true);
    $dailyEnabled = (bool) ($usage['pigmi_daily_enabled'] ?? true);
    $defaultMethod = old('payment_method', $allowUpi && ! empty($qrConfig['qr_enabled']) ? 'UPI_QR' : ($allowCash ? 'CASH' : 'UPI_QR'));
    $hasDailyLimit = $usage['daily_collection_limit'] !== null;
    $hasMonthlyLimit = $usage['monthly_collection_limit'] !== null;
    $hasPerTxnLimit = $usage['per_transaction_limit'] !== null;
    $hasDailyTxnLimit = $usage['daily_transaction_limit'] !== null;
    $preselectedId = old('pigmi_customer_account_id', $selectedAccountId);
    $preselectedAcc = $preselectedId ? $allAssignedCustomers->firstWhere('id', (int) $preselectedId) : null;
    $initialAmtVal = old('amount', ($preselectedAcc && (float) ($preselectedAcc->daily_expected_amount ?? 0) > 0) ? (int) $preselectedAcc->daily_expected_amount : '');
@endphp

<!-- Live Headroom Hero Banner -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0E6330, #0A4D24); color: #FFFFFF; border-radius: 20px;">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-1" style="background: rgba(255,255,255,0.14); color: #FFFFFF;" id="heroModePill">
                {{ $defaultMethod === 'CASH' ? 'Cash Handover' : 'UPI / Bank QR' }}
            </span>
            <span class="badge rounded-pill px-3 py-1" style="background: #C8F44D; color: #10201A;">
                @if($hasDailyLimit)
                    Left today: ₹{{ number_format((float) $usage['remaining_daily_amount'], 0) }}
                @elseif($hasPerTxnLimit)
                    Max ₹{{ number_format((float) $usage['per_transaction_limit'], 0) }} / txn
                @elseif($hasMonthlyLimit)
                    Left month: ₹{{ number_format((float) $usage['remaining_monthly_amount'], 0) }}
                @elseif($hasDailyTxnLimit)
                    {{ $usage['remaining_daily_transactions'] }} txns left
                @else
                    No Daily Limit
                @endif
            </span>
        </div>
        <div class="row g-3">
            <div class="col-6">
                <div class="small" style="color: rgba(255,255,255,0.72);">
                    {{ $hasDailyLimit ? 'Left Today' : ($hasMonthlyLimit ? 'Left This Month' : 'Daily Collection') }}
                </div>
                <div class="fs-3 fw-bold num-tabular">
                    @if($hasDailyLimit)
                        ₹{{ number_format((float) $usage['remaining_daily_amount'], 0) }}
                    @elseif($hasMonthlyLimit)
                        ₹{{ number_format((float) $usage['remaining_monthly_amount'], 0) }}
                    @else
                        Uncapped
                    @endif
                </div>
                @if($hasDailyLimit)
                    <div class="small" style="color: rgba(255,255,255,0.68);">of ₹{{ number_format((float) $usage['daily_collection_limit'], 0) }} limit</div>
                @elseif($hasMonthlyLimit)
                    <div class="small" style="color: rgba(255,255,255,0.68);">of ₹{{ number_format((float) $usage['monthly_collection_limit'], 0) }} limit</div>
                @endif
            </div>
            <div class="col-6 border-start border-light border-opacity-25 ps-4">
                <div class="small" style="color: rgba(255,255,255,0.72);">
                    {{ $hasPerTxnLimit ? 'Per Collection' : ($hasDailyTxnLimit ? 'Txns Left Today' : 'Deposit Mode') }}
                </div>
                <div class="fs-3 fw-bold num-tabular" style="color: #C8F44D;">
                    @if($hasPerTxnLimit)
                        ₹{{ number_format((float) $usage['per_transaction_limit'], 0) }}
                    @elseif($hasDailyTxnLimit)
                        {{ $usage['remaining_daily_transactions'] }} / {{ $usage['daily_transaction_limit'] }}
                    @else
                        Flexible
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if(! $dailyEnabled)
    <div class="alert alert-warning border-0 shadow-sm">
        <i class="bi bi-lock-fill me-2"></i>Daily Pigmi Collection is currently disabled for your account by Super Admin. You can still collect authorized Deposit Scheme installments under <a href="{{ route('agent.pigmi.deposits.collect') }}" class="alert-link">Collect Deposit</a>.
    </div>
@else
<form method="POST" action="{{ route('agent.pigmi.collections.store') }}" enctype="multipart/form-data" id="pigmiCollectForm">
    @csrf
    <input type="hidden" name="redirect_to" value="detail">
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

    <div class="row g-4">
        <div class="col-lg-7">
            <!-- Step 1: Who is paying? -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge bg-dark rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;">1</span>
                        <div>
                            <h6 class="fw-bold mb-0">Who is paying?</h6>
                            <div class="small text-muted">Pick their Pigmi savings account</div>
                        </div>
                    </div>

                    <select name="pigmi_customer_account_id" id="collectCustomerSelect" class="form-select form-select-lg mb-3" required>
                        <option value="">-- Choose a Pigmi Customer --</option>
                        @foreach($allAssignedCustomers as $acc)
                            @php
                                $pendingAmt = (float) ($pendingByAccount[$acc->id] ?? 0);
                                $todayAmt = (float) ($todayCollectedByAccount[$acc->id] ?? 0);
                                $availableBal = max(0, round((float) $acc->outstanding_balance - $pendingAmt, 2));
                                $paidToday = $todayAmt > 0 || ($acc->last_collection_date?->isToday() ?? false);
                            @endphp
                            <option value="{{ $acc->id }}"
                                data-name="{{ $acc->customer?->name }}"
                                data-mobile="{{ $acc->customer?->mobile }}"
                                data-account="{{ $acc->pigmi_account_number }}"
                                data-daily="{{ (float) ($acc->daily_expected_amount ?? 0) }}"
                                data-target="{{ (float) $acc->target_amount }}"
                                data-verified="{{ (float) $acc->total_verified_deposits }}"
                                data-outstanding="{{ (float) $acc->outstanding_balance }}"
                                data-pending="{{ $pendingAmt }}"
                                data-available="{{ $availableBal }}"
                                data-paid-today="{{ $paidToday ? '1' : '0' }}"
                                data-today-amt="{{ $todayAmt }}"
                                data-email="{{ $acc->customer?->email }}"
                                {{ (string) $preselectedId === (string) $acc->id ? 'selected' : '' }}>
                                {{ $acc->customer?->name }} ({{ $acc->pigmi_account_number }}) — {{ (float) $acc->target_amount > 0 ? 'Avail ₹'.number_format($availableBal, 2) : 'Open Daily' }}
                            </option>
                        @endforeach
                    </select>

                    <div id="collectCustomerSummary" class="p-3 rounded-3 bg-light border d-none">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div>
                                <div class="fw-bold" id="sumCustName">—</div>
                                <div class="small text-muted font-monospace" id="sumCustMeta">—</div>
                            </div>
                            <span class="badge d-none" id="sumPaidTodayBadge">Paid Today</span>
                        </div>
                        <div class="row g-2 small text-center">
                            <div class="col-4">
                                <div class="text-muted">Verified</div>
                                <div class="fw-bold text-success num-tabular" id="sumVerified">₹0.00</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Outstanding</div>
                                <div class="fw-bold num-tabular" id="sumOutstanding">Open</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Pending</div>
                                <div class="fw-bold text-warning-emphasis num-tabular" id="sumPending">₹0.00</div>
                            </div>
                        </div>
                    </div>

                    <div id="collectedTodayWarning" class="alert alert-warning small mt-3 mb-0 d-none">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        This customer already has a collection recorded today. Enable <strong>Advance Collection</strong> below if recording an additional payment.
                    </div>
                </div>
            </div>

            <!-- Step 2: How much? -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge bg-dark rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;">2</span>
                        <div>
                            <h6 class="fw-bold mb-0">How much are they saving?</h6>
                            <div class="small text-muted">Type an amount or tap a quick add</div>
                        </div>
                    </div>

                    <div class="input-group input-group-lg mb-2">
                        <span class="input-group-text fw-bold fs-4">₹</span>
                        <input type="number" step="0.01" min="1" name="amount" id="collectAmountInput" value="{{ $initialAmtVal }}" class="form-control fs-3 fw-bold num-tabular" required placeholder="0">
                    </div>

                    <div id="collectAmountInsight" class="small fw-semibold mb-3 d-none"></div>

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-dark btn-sm d-none" id="collectQuickDailyBtn">Daily</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm collect-quick-add" data-add="100">+₹100</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm collect-quick-add" data-add="500">+₹500</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm collect-quick-add" data-add="1000">+₹1,000</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm collect-quick-add" data-add="2000">+₹2,000</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" id="collectClearAmtBtn">Clear</button>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Collection Date (IST)</label>
                            <input type="date" name="collection_date" value="{{ old('collection_date', $nowIst->toDateString()) }}" max="{{ $nowIst->toDateString() }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Customer Email (for Receipt/Invoice)</label>
                            <input type="email" name="customer_email" id="collectEmailInput" value="{{ old('customer_email', $preselectedAcc?->customer?->email) }}" class="form-control form-control-sm" placeholder="customer@example.com">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-4 mt-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="collectAllowAdvance" name="allow_advance" {{ old('allow_advance') ? 'checked' : '' }}>
                            <label class="form-check-label small" for="collectAllowAdvance">Allow advance collection beyond target / today's visit</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="collectSendEmail" name="send_email" {{ old('send_email', '1') ? 'checked' : '' }}>
                            <label class="form-check-label small" for="collectSendEmail">Auto-email receipt when verified</label>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label fw-semibold small">Remarks (Optional)</label>
                        <input type="text" name="remarks" value="{{ old('remarks') }}" class="form-control form-control-sm" placeholder="Notes about this visit or collection">
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 3: How are they paying? -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge bg-dark rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;">3</span>
                        <div>
                            <h6 class="fw-bold mb-0">Payment Mode &amp; Proof</h6>
                            <div class="small text-muted">Choose how the customer is paying</div>
                        </div>
                    </div>

                    @if(! $allowCash && ! $allowUpi)
                        <div class="alert alert-danger small">Both Cash and UPI collections are disabled for your account.</div>
                    @else
                        <div class="btn-group w-100 mb-3" role="group">
                            @if($allowUpi)
                                <input type="radio" class="btn-check" name="payment_method" id="payModeUpi" value="UPI_QR" {{ $defaultMethod !== 'CASH' ? 'checked' : '' }}>
                                <label class="btn btn-outline-dark" for="payModeUpi"><i class="bi bi-qr-code-2 me-1"></i>UPI / Bank QR</label>
                            @endif
                            @if($allowCash)
                                <input type="radio" class="btn-check" name="payment_method" id="payModeCash" value="CASH" {{ $defaultMethod === 'CASH' ? 'checked' : '' }}>
                                <label class="btn btn-outline-dark" for="payModeCash"><i class="bi bi-cash-stack me-1"></i>Cash</label>
                            @endif
                        </div>

                        <div id="pigmiUpiSection" style="{{ $defaultMethod === 'CASH' ? 'display: none;' : '' }}">
                            @include('agent.pigmi._upi-proof', [
                                'prefix' => 'pigmi',
                                'qrConfig' => $qrConfig,
                                'initialAmount' => is_numeric($initialAmtVal) ? (float) $initialAmtVal : null,
                                'nowIst' => $nowIst,
                            ])
                        </div>

                        <div id="pigmiCashNote" class="alert alert-success-subtle border small mb-3" style="{{ $defaultMethod === 'CASH' ? '' : 'display: none;' }}">
                            <i class="bi bi-cash-coin text-success me-1"></i>
                            Record the cash handover carefully. Depending on Head Office settings, cash entries may be confirmed immediately or queued for Super Admin approval.
                        </div>

                        <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold mt-2" id="submitPigmiBtn">
                            <i class="bi bi-check2-circle me-1"></i> Record Pigmi Collection
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</form>
@endif

<script>
(function () {
    const select = document.getElementById('collectCustomerSelect');
    const amountInput = document.getElementById('collectAmountInput');
    const emailInput = document.getElementById('collectEmailInput');
    const summaryBox = document.getElementById('collectCustomerSummary');
    const paidTodayWarn = document.getElementById('collectedTodayWarning');
    const paidTodayBadge = document.getElementById('sumPaidTodayBadge');
    const insight = document.getElementById('collectAmountInsight');
    const quickDailyBtn = document.getElementById('collectQuickDailyBtn');
    const upiSection = document.getElementById('pigmiUpiSection');
    const cashNote = document.getElementById('pigmiCashNote');
    const heroModePill = document.getElementById('heroModePill');
    const qrPreviewUrl = @json(route('agent.pigmi.bank-qr.preview'));
    const staticQrUrl = @json($qrConfig['qr_image_url'] ?? '');
    let usePrefilledQr = true;
    let lastDynamicSvg = @json($qrConfig['qr_svg_data_uri'] ?? '');
    let qrTimer = null;

    function activeMethod() {
        const checked = document.querySelector('input[name="payment_method"]:checked');
        return checked ? checked.value : 'CASH';
    }

    function updateInsight() {
        if (!select || !amountInput || !insight) return;
        const opt = select.options[select.selectedIndex];
        const amt = parseFloat(amountInput.value || '0');
        if (!opt || !opt.value || !(amt > 0)) {
            insight.classList.add('d-none');
            return;
        }
        const daily = parseFloat(opt.dataset.daily || '0');
        const target = parseFloat(opt.dataset.target || '0');
        const avail = parseFloat(opt.dataset.available || '0');
        insight.classList.remove('d-none');

        if (target > 0 && amt > avail) {
            insight.className = 'small fw-semibold mb-3 text-danger';
            insight.textContent = `Exceeds available target balance (₹${avail.toFixed(2)}). Check "Allow advance" if intentional.`;
        } else if (daily > 0 && amt < daily) {
            insight.className = 'small fw-semibold mb-3 text-warning-emphasis';
            insight.textContent = `Partial collection (Daily expected: ₹${daily.toFixed(0)}).`;
        } else if (daily > 0 && amt > daily) {
            insight.className = 'small fw-semibold mb-3 text-primary';
            insight.textContent = `Advance collection (+₹${(amt - daily).toFixed(0)} above daily expected).`;
        } else if (daily > 0) {
            insight.className = 'small fw-semibold mb-3 text-success';
            insight.textContent = 'Exact daily expected amount.';
        } else {
            insight.classList.add('d-none');
        }
    }

    function renderQr() {
        const qrBox = document.getElementById('pigmiQrDisplayBox');
        const amtLabel = document.getElementById('pigmiQrAmountLabel');
        const hint = document.getElementById('pigmiQrHint');
        const staticBtn = document.getElementById('pigmiQrModeStatic');
        const dynamicBtn = document.getElementById('pigmiQrModeDynamic');
        const amt = parseFloat(amountInput?.value || '0');

        if (amtLabel) {
            amtLabel.textContent = amt > 0 ? `₹${amt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '';
        }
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
        } else if (staticQrUrl) {
            qrBox.innerHTML = `<img src="${staticQrUrl}" alt="Bank UPI QR" class="img-fluid rounded border bg-white p-2" style="max-height:200px;max-width:200px;">`;
        }
    }

    async function refreshQr() {
        if (activeMethod() !== 'UPI_QR') return;
        const amt = parseFloat(amountInput?.value || '0');
        const opt = select?.options[select.selectedIndex];
        const note = opt?.dataset.account ? `Pigmi ${opt.dataset.account}` : 'Pigmi Collection';
        const url = `${qrPreviewUrl}?${amt > 0 ? 'amount=' + encodeURIComponent(amt) + '&' : ''}note=${encodeURIComponent(note)}`;
        try {
            const res = await fetch(url);
            if (!res.ok) return;
            const data = await res.json();
            if (data.qr_svg_data_uri) {
                lastDynamicSvg = data.qr_svg_data_uri;
            }
            renderQr();
        } catch (_) {}
    }

    function scheduleQrRefresh() {
        clearTimeout(qrTimer);
        qrTimer = setTimeout(refreshQr, 300);
    }

    function syncCustomer(overwriteAmt) {
        if (!select) return;
        const opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) {
            summaryBox?.classList.add('d-none');
            paidTodayWarn?.classList.add('d-none');
            quickDailyBtn?.classList.add('d-none');
            updateInsight();
            return;
        }
        const daily = parseFloat(opt.dataset.daily || '0');
        const target = parseFloat(opt.dataset.target || '0');
        const verified = parseFloat(opt.dataset.verified || '0');
        const outstanding = parseFloat(opt.dataset.outstanding || '0');
        const pending = parseFloat(opt.dataset.pending || '0');
        const paidToday = opt.dataset.paidToday === '1';

        summaryBox?.classList.remove('d-none');
        document.getElementById('sumCustName').textContent = opt.dataset.name || '';
        document.getElementById('sumCustMeta').textContent = `${opt.dataset.account || ''} • ${opt.dataset.mobile || ''}`;
        document.getElementById('sumVerified').textContent = `₹${verified.toFixed(2)}`;
        document.getElementById('sumOutstanding').textContent = target > 0 ? `₹${outstanding.toFixed(2)}` : 'Open-ended';
        document.getElementById('sumPending').textContent = `₹${pending.toFixed(2)}`;

        if (paidToday) {
            paidTodayBadge?.classList.remove('d-none');
            paidTodayBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
            paidTodayBadge.textContent = `Paid Today ₹${parseFloat(opt.dataset.todayAmt || '0').toFixed(0)}`;
            paidTodayWarn?.classList.remove('d-none');
        } else {
            paidTodayBadge?.classList.add('d-none');
            paidTodayWarn?.classList.add('d-none');
        }

        if (quickDailyBtn) {
            if (daily > 0) {
                quickDailyBtn.textContent = `Daily ₹${daily.toFixed(0)}`;
                quickDailyBtn.dataset.daily = daily.toString();
                quickDailyBtn.classList.remove('d-none');
            } else {
                quickDailyBtn.classList.add('d-none');
            }
        }
        if (overwriteAmt && amountInput) {
            amountInput.value = daily > 0 ? daily.toFixed(0) : '';
        }
        if (emailInput && (overwriteAmt || !emailInput.value)) {
            emailInput.value = opt.dataset.email || '';
        }
        updateInsight();
        scheduleQrRefresh();
    }

    function syncMode() {
        const isUpi = activeMethod() === 'UPI_QR';
        if (upiSection) upiSection.style.display = isUpi ? 'block' : 'none';
        if (cashNote) cashNote.style.display = isUpi ? 'none' : 'block';
        if (heroModePill) heroModePill.textContent = isUpi ? 'UPI / Bank QR' : 'Cash Handover';
        if (isUpi) scheduleQrRefresh();
    }

    select?.addEventListener('change', () => syncCustomer(true));
    amountInput?.addEventListener('input', () => { updateInsight(); scheduleQrRefresh(); });
    quickDailyBtn?.addEventListener('click', function () {
        if (amountInput && this.dataset.daily) {
            amountInput.value = parseFloat(this.dataset.daily).toFixed(0);
            updateInsight();
            scheduleQrRefresh();
        }
    });
    document.querySelectorAll('.collect-quick-add').forEach(btn => {
        btn.addEventListener('click', () => {
            const cur = parseFloat(amountInput?.value || '0') || 0;
            if (amountInput) {
                amountInput.value = (cur + parseFloat(btn.dataset.add || '0')).toFixed(0);
                updateInsight();
                scheduleQrRefresh();
            }
        });
    });
    document.getElementById('collectClearAmtBtn')?.addEventListener('click', () => {
        if (amountInput) amountInput.value = '';
        updateInsight();
    });
    document.querySelectorAll('input[name="payment_method"]').forEach(r => r.addEventListener('change', syncMode));
    document.getElementById('pigmiQrModeStatic')?.addEventListener('click', () => { usePrefilledQr = false; renderQr(); });
    document.getElementById('pigmiQrModeDynamic')?.addEventListener('click', () => { usePrefilledQr = true; renderQr(); });

    const ssInput = document.getElementById('pigmiScreenshotInput');
    const ssWrap = document.getElementById('pigmiScreenshotPreviewWrap');
    const ssImg = document.getElementById('pigmiScreenshotPreviewImg');
    const ssName = document.getElementById('pigmiScreenshotName');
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
    document.getElementById('pigmiRemoveScreenshotBtn')?.addEventListener('click', () => {
        if (ssInput) ssInput.value = '';
        ssWrap?.classList.add('d-none');
    });

    const utrInput = document.getElementById('pigmiUtrInput');
    const utrHint = document.getElementById('pigmiUtrHint');
    utrInput?.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 12);
        if (!utrHint) return;
        if (this.value.length === 0) {
            utrHint.className = 'form-text small text-muted';
            utrHint.textContent = 'Optional. If entered, must be exactly 12 digits (0–9).';
        } else if (this.value.length === 12) {
            utrHint.className = 'form-text small text-success fw-semibold';
            utrHint.textContent = 'Valid 12-digit UTR format.';
        } else {
            utrHint.className = 'form-text small text-danger';
            utrHint.textContent = `${this.value.length}/12 digits entered.`;
        }
    });

    document.querySelectorAll('.copy-upi-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            navigator.clipboard?.writeText(btn.dataset.upi || '');
            btn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
            setTimeout(() => { btn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
        });
    });

    syncCustomer(false);
    syncMode();
})();
</script>
@endsection
