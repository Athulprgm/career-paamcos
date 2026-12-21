@php
    /** @var string $mode create|clone|edit */
    $isEdit = ($mode ?? 'create') === 'edit';
    $isClone = ($mode ?? 'create') === 'clone';
    $scheme = $scheme ?? null;

    $selectedSchemeTypeCode = strtoupper((string) old(
        'scheme_type',
        $scheme?->scheme_type ?? 'FD'
    ));

    $selectedSchemeTypeId = old('scheme_type_id', $scheme?->scheme_type_id);
    if (empty($selectedSchemeTypeId) && isset($depositTypes)) {
        $matchedType = $depositTypes->firstWhere('code', $selectedSchemeTypeCode)
            ?? $depositTypes->first();
        $selectedSchemeTypeId = $matchedType?->id;
    }

    $currentPaymentFreq = old(
        'payment_frequency',
        $scheme ? $scheme->getPaymentFrequency()->value : ($matchedType->payment_frequency ?? 'one_time')
    );
    $currentCommissionDuration = old(
        'commission_payout_frequency',
        $scheme ? $scheme->getCommissionPayoutFrequency()->value : ($matchedType->commission_duration ?? 'one_time')
    );
    $currentCollectionFreq = old(
        'collection_frequency',
        $scheme?->collection_frequency ?? strtoupper((string) $currentPaymentFreq)
    );
    $currentPayoutFreq = old(
        'interest_payout_frequency',
        $scheme?->interest_payout_frequency ?? ($matchedType->payout_frequency ?? 'AT_MATURITY')
    );
    $currentTenureUnit = old(
        'tenure_unit',
        $scheme?->tenure_unit ?? ($matchedType->default_tenure_unit ?? 'YEARS')
    );
    $isStatusActive = old('status', $scheme?->status ?? 'ACTIVE') === 'ACTIVE';
    $isDoubleChecked = (bool) old('is_double', $scheme?->is_double ?? ($selectedSchemeTypeCode === 'DOUBLE'));
@endphp

@push('styles')
<style>
    .ds-form-card {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
    }
    .ds-card-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
        background: var(--surface-subtle, #f8fafc);
        border-radius: 16px 16px 0 0;
    }
    .ds-step-badge {
        width: 26px;
        height: 26px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.78rem;
        font-weight: 700;
        background: var(--accent, #059669);
        color: #ffffff;
        flex-shrink: 0;
    }
    .ds-sync-box {
        background: var(--surface-subtle, #f8fafc);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 12px;
        padding: 1rem 1.25rem;
    }
</style>
@endpush

<!-- 1. Scheme Identity & Deposit Type Link -->
<div class="ds-form-card mb-4">
    <div class="ds-card-header">
        <div class="d-flex align-items-center gap-2">
            <span class="ds-step-badge">1</span>
            <div>
                <h5 class="mb-0 fw-bold fs-6" style="color: var(--text-heading);">Scheme Identity &amp; Deposit Type Sync</h5>
                <small style="color: var(--text-muted);">Link to a master Deposit Type to inherit Commission Duration, Payment Pay &amp; Payment Out rules.</small>
            </div>
        </div>
        <div id="detected_type_badge">
            <span class="badge bg-primary">{{ $selectedSchemeTypeCode }}</span>
        </div>
    </div>

    <div class="p-4">
        <input type="hidden" name="scheme_type" id="scheme_type_hidden" value="{{ $selectedSchemeTypeCode }}">

        <div class="row g-3">
            <div class="col-md-5">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="scheme_type_id" class="form-label fw-semibold mb-0">
                        Deposit Type <span class="text-danger">*</span>
                    </label>
                    <a href="{{ route('admin.deposit-types.index') }}" class="small text-decoration-none fw-semibold" target="_blank">
                        <i class="bi bi-tags me-1"></i>Manage Deposit Types
                    </a>
                </div>
                <select name="scheme_type_id"
                        id="scheme_type_id"
                        class="form-select @error('scheme_type_id') is-invalid @enderror @error('scheme_type') is-invalid @enderror">
                    <option value="">-- Select Deposit Type --</option>
                    @foreach($depositTypes ?? [] as $dType)
                        <option value="{{ $dType->id }}"
                                data-code="{{ $dType->code }}"
                                @selected((string) $selectedSchemeTypeId === (string) $dType->id)>
                            {{ $dType->name }} ({{ $dType->code }}) — Pay: {{ $dType->getPaymentFrequencyLabel() }} / Comm: {{ $dType->getCommissionDurationLabel() }}
                        </option>
                    @endforeach
                </select>
                @error('scheme_type_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <small style="color: var(--text-muted);">Selecting a Deposit Type automatically syncs Payment Pay, Commission Duration, and Payment Out below.</small>
            </div>

            <div class="col-md-4">
                <label for="scheme_name" class="form-label fw-semibold">
                    Scheme Name <span class="text-danger">*</span>
                </label>
                <input type="text"
                       name="name"
                       id="scheme_name"
                       list="scheme_name_suggestions"
                       value="{{ $schemeNameValue }}"
                       class="form-control @error('name') is-invalid @enderror @error('scheme_type') is-invalid @enderror"
                       placeholder="e.g., Standard 12M Fixed Deposit"
                       required>
                <datalist id="scheme_name_suggestions">
                    <option value="Fixed Deposit 1 Year">
                    <option value="Recurring Deposit 12 Months">
                    <option value="Daily Deposit (DD)">
                    <option value="Monthly Income Scheme (MIS)">
                    <option value="Monthly Return Plan (MRP) 1 Year">
                    <option value="Monthly Return Plan (MRP) 3 Year">
                    <option value="Monthly Return Plan (MRP) 5 Year">
                    <option value="MRP (Monthly Return Plan)">
                    <option value="Kissan Samrudhi Plan (KSP) 1 Year">
                    <option value="Kissan Samrudhi Plan (KSP) 2 Year">
                    <option value="Kissan Samrudhi Plan (KSP) 3 Year">
                    <option value="Kissan Samrudhi Plan (KSP) 4 Year">
                    <option value="Kissan Samrudhi Plan (KSP) 5 Year">
                    <option value="Double Dhan Scheme">
                </datalist>
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="scheme_code" class="form-label fw-semibold mb-0">
                        Scheme Code <span class="text-danger">*</span>
                    </label>
                    <span class="badge bg-secondary-subtle text-secondary font-monospace" id="preview_code_display">
                        {{ $schemeCodeValue ?: 'AUTO' }}
                    </span>
                </div>
                <input type="text"
                       name="code"
                       id="scheme_code"
                       value="{{ $schemeCodeValue }}"
                       class="form-control font-monospace text-uppercase fw-semibold @error('code') is-invalid @enderror"
                       placeholder="e.g., FD12M"
                       required>
                @error('code')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <small style="color: var(--text-muted);">Unique uppercase identifier.</small>
            </div>

            <div class="col-md-9">
                <label for="description" class="form-label fw-semibold">Description</label>
                <textarea name="description"
                          id="description"
                          rows="2"
                          class="form-control @error('description') is-invalid @enderror"
                          placeholder="Optional scheme notes, eligibility, or special terms...">{{ old('description', $scheme?->description ?? '') }}</textarea>
                @error('description')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3 d-flex align-items-center">
                <div class="w-100 p-3 rounded-3 border" style="background: var(--surface-subtle); border-color: var(--border-color) !important;">
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="status" value="INACTIVE">
                        <input class="form-check-input"
                               type="checkbox"
                               name="status"
                               id="scheme_status_switch"
                               value="ACTIVE"
                               @checked($isStatusActive)>
                        <label class="form-check-label fw-semibold" for="scheme_status_switch">Active Scheme</label>
                    </div>
                    <small class="d-block mt-1" style="color: var(--text-muted); font-size: 0.72rem;">Available for new deposit accounts.</small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Financial Limits, Tenure & Payout Configuration -->
<div class="ds-form-card mb-4">
    <div class="ds-card-header">
        <div class="d-flex align-items-center gap-2">
            <span class="ds-step-badge">2</span>
            <div>
                <h5 class="mb-0 fw-bold fs-6" style="color: var(--text-heading);">
                    Financial Limits, Tenure &amp; Schedule
                    <span id="sec2_ksp_notice_badge" class="badge bg-info-subtle text-info border border-info-subtle ms-2 d-none" style="font-size: 0.7rem;">
                        Synced with KSP Configuration
                    </span>
                </h5>
                <small style="color: var(--text-muted);">Synced with Deposit Type defaults (Commission Duration, Payment Pay, Payment Out) and rate structure.</small>
            </div>
        </div>

        <button type="button"
                class="btn btn-sm btn-outline-primary fw-semibold"
                id="btnApplyDepositTypeDefaults"
                title="Re-apply Commission Duration, Payment Pay & Payment Out from the selected Deposit Type">
            <i class="bi bi-arrow-repeat me-1"></i> Sync from Deposit Type
        </button>
    </div>

    <div class="p-4">
        <!-- Synchronized Payment, Commission & Payout Bar -->
        <div class="ds-sync-box mb-4">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-diagram-3 text-primary"></i>
                <span class="small fw-bold text-uppercase" style="letter-spacing: 0.04em; color: var(--text-heading);">
                    Deposit Type Synchronized Schedule
                </span>
            </div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="commission_payout_frequency" class="form-label fw-semibold small mb-1">
                        Commission Duration <span class="text-danger">*</span>
                    </label>
                    <select name="commission_payout_frequency"
                            id="commission_payout_frequency"
                            class="form-select @error('commission_payout_frequency') is-invalid @enderror">
                        @foreach($commissionDurations ?? [] as $value => $label)
                            <option value="{{ $value }}" @selected($currentCommissionDuration === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('commission_payout_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-3">
                    <label for="payment_frequency" class="form-label fw-semibold small mb-1">
                        Payment Pay <span class="text-danger">*</span>
                    </label>
                    <select name="payment_frequency"
                            id="payment_frequency"
                            class="form-select @error('payment_frequency') is-invalid @enderror">
                        @foreach($paymentFrequencies ?? [] as $value => $label)
                            <option value="{{ $value }}" @selected($currentPaymentFreq === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('payment_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-3" id="sec2_payout_freq_col">
                    <label for="interest_payout_frequency" class="form-label fw-semibold small mb-1">
                        Payment Out (Interest Payout) <span class="text-danger">*</span>
                    </label>
                    <select name="interest_payout_frequency"
                            id="interest_payout_frequency"
                            class="form-select @error('interest_payout_frequency') is-invalid @enderror"
                            required>
                        @foreach($payoutFrequencies ?? [] as $value => $label)
                            <option value="{{ $value }}" @selected($currentPayoutFreq === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('interest_payout_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-3" id="sec2_collection_freq_col">
                    <label for="collection_frequency" class="form-label fw-semibold small mb-1">
                        Collection Frequency
                    </label>
                    <select name="collection_frequency"
                            id="collection_frequency"
                            class="form-select @error('collection_frequency') is-invalid @enderror"
                            required>
                        @foreach($frequencies ?? [] as $value => $label)
                            <option value="{{ $value }}" @selected($currentCollectionFreq === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted d-block" id="freq_hint" style="font-size: 0.72rem;">Installment cycle synced with Payment Pay.</small>
                    @error('collection_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Limits, Tenure & Interest -->
        <div class="row g-3">
            <div class="col-md-6" id="sec2_min_amount_col">
                <label class="form-label fw-semibold" id="min_amount_label" for="min_amount">
                    <span id="min_amount_label_text">{{ $isInitialMrp ? 'Contribution Amount (₹)' : 'Minimum Amount (₹)' }}</span>
                    <span class="text-danger">*</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">₹</span>
                    <input type="number"
                           step="0.01"
                           min="1"
                           name="min_amount"
                           id="min_amount"
                           value="{{ old('min_amount', $scheme?->min_amount ?? '1000.00') }}"
                           class="form-control @error('min_amount') is-invalid @enderror"
                           placeholder="e.g. 1000.00"
                           required>
                </div>
                <small class="text-muted" id="min_amount_hint">
                    {{ $isInitialMrp ? 'Contribution amount for Monthly Return Plan.' : 'Minimum opening or recurring installment amount.' }}
                </small>
                @error('min_amount')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6" id="sec2_max_amount_col">
                <label class="form-label fw-semibold" for="max_amount">Maximum Amount (₹)</label>
                <div class="input-group">
                    <span class="input-group-text">₹</span>
                    <input type="number"
                           step="0.01"
                           min="0"
                           name="max_amount"
                           id="max_amount"
                           value="{{ old('max_amount', $scheme?->max_amount ?? '') }}"
                           class="form-control @error('max_amount') is-invalid @enderror"
                           placeholder="Leave blank for no upper cap">
                </div>
                <small class="text-muted">Optional maximum deposit ceiling.</small>
                @error('max_amount')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3" id="sec2_tenure_col">
                <label class="form-label fw-semibold" for="tenure">
                    Tenure <span class="text-danger">*</span>
                </label>
                <input type="number"
                       min="1"
                       name="tenure"
                       id="tenure"
                       value="{{ old('tenure', $scheme?->tenure ?? '1') }}"
                       class="form-control @error('tenure') is-invalid @enderror"
                       required
                       onchange="suggestCode()">
                <small class="text-muted" id="tenure_hint">Duration of the deposit scheme.</small>
                @error('tenure')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3" id="sec2_tenure_unit_col">
                <label class="form-label fw-semibold" for="tenure_unit">
                    Tenure Unit <span class="text-danger">*</span>
                </label>
                <select name="tenure_unit"
                        id="tenure_unit"
                        class="form-select @error('tenure_unit') is-invalid @enderror"
                        required
                        onchange="suggestCode()">
                    @foreach($tenureUnits ?? [] as $value => $label)
                        <option value="{{ $value }}" @selected($currentTenureUnit === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Standard term unit.</small>
                @error('tenure_unit')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3" id="sec2_interest_rate_col">
                <label class="form-label fw-semibold" for="interest_rate">
                    Standard Interest Rate (% p.a.) <span class="text-danger">*</span>
                </label>
                <div class="input-group">
                    <input type="number"
                           step="0.01"
                           min="0"
                           max="100"
                           name="interest_rate"
                           id="interest_rate"
                           value="{{ old('interest_rate', $scheme?->interest_rate ?? '7.50') }}"
                           class="form-control @error('interest_rate') is-invalid @enderror">
                    <span class="input-group-text">%</span>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input"
                           type="checkbox"
                           name="is_double"
                           value="1"
                           id="is_double_scheme"
                           @checked($isDoubleChecked)>
                    <label class="form-check-label small fw-semibold" for="is_double_scheme">Double Maturity Plan</label>
                </div>
                @error('interest_rate')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3" id="sec2_senior_rate_col">
                <label class="form-label fw-semibold" for="senior_citizen_extra_rate">Senior Citizen Extra Rate (% p.a.)</label>
                <div class="input-group">
                    <input type="number"
                           step="0.01"
                           min="0"
                           max="10"
                           name="senior_citizen_extra_rate"
                           id="senior_citizen_extra_rate"
                           value="{{ old('senior_citizen_extra_rate', $scheme?->senior_citizen_extra_rate ?? '0.50') }}"
                           class="form-control @error('senior_citizen_extra_rate') is-invalid @enderror"
                           placeholder="e.g. 0.50">
                    <span class="input-group-text">%</span>
                </div>
                <small class="text-muted">Additional rate for senior citizens (optional).</small>
                @error('senior_citizen_extra_rate')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-4" id="sec2_promo_target_col">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="promotion_target_percentage" class="form-label fw-semibold mb-0">
                        <i class="bi bi-trophy text-warning me-1"></i>Promotion Target Credit %
                    </label>
                    <button type="button"
                            class="btn btn-link p-0 text-decoration-none fw-semibold"
                            id="btnAutoSuggestPromoTarget"
                            style="font-size: 0.75rem;"
                            title="Auto-suggest based on tenure and scheme type">
                        <i class="bi bi-magic me-1"></i>Auto Suggest
                    </button>
                </div>
                <div class="input-group">
                    <input type="number"
                           step="0.01"
                           min="0"
                           max="100"
                           id="promotion_target_percentage"
                           name="promotion_target_percentage"
                           class="form-control text-end fw-semibold @error('promotion_target_percentage') is-invalid @enderror"
                           value="{{ old('promotion_target_percentage', $scheme && $scheme->promotion_target_percentage !== null ? number_format((float) $scheme->promotion_target_percentage, 2, '.', '') : '') }}"
                           placeholder="e.g. 20.00">
                    <span class="input-group-text">% credited</span>
                </div>
                <small class="text-muted d-block" style="font-size: 0.75rem;">
                    Weighted % counted toward agent promotion targets.
                </small>
                @error('promotion_target_percentage')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            @if($isClone && isset($clonedScheme) && $clonedScheme->interestRates && $clonedScheme->interestRates->count() > 1)
                <div class="col-12 mt-2">
                    <div class="p-3 rounded-3 border" style="background: var(--surface-subtle);">
                        <div class="fw-semibold small mb-2" style="color: var(--text-heading);">
                            <i class="bi bi-clock-history me-1 text-primary"></i>
                            Cloned Rate Schedule ({{ $clonedScheme->interestRates->count() }} configured tenures)
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($clonedScheme->interestRates as $rate)
                                <span class="badge bg-white text-dark border px-2 py-1">
                                    {{ $rate->tenure }} {{ ucfirst(strtolower((string) $rate->tenure_unit)) }}:
                                    {{ number_format((float) $rate->interest_rate, 2) }}%
                                    @if($rate->senior_citizen_extra_rate > 0)
                                        (+{{ number_format((float) $rate->senior_citizen_extra_rate, 2) }}% Senior)
                                    @endif
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- 3. KSP Configuration (if applicable) -->
@include('admin.deposit-schemes.partials.ksp-section')

@push('scripts')
<script>
    (function () {
        const depositTypesMap = @json($depositTypesMap ?? ['by_id' => [], 'by_code' => []]);
        const isEditForm = {{ $isEdit ? 'true' : 'false' }};
        const currentSchemeId = {{ $isEdit && $scheme ? (int) $scheme->id : 'null' }};

        const typeIdSelect = document.getElementById('scheme_type_id');
        const typeHiddenInput = document.getElementById('scheme_type_hidden');
        const nameInput = document.getElementById('scheme_name');
        const codeInput = document.getElementById('scheme_code');
        const codePreview = document.getElementById('preview_code_display');
        const badgeDiv = document.getElementById('detected_type_badge');

        const commDurationSelect = document.getElementById('commission_payout_frequency');
        const paymentFreqSelect = document.getElementById('payment_frequency');
        const collFreqSelect = document.getElementById('collection_frequency');
        const payoutFreqSelect = document.getElementById('interest_payout_frequency');
        const tenureUnitSelect = document.getElementById('tenure_unit');
        const doubleCheck = document.getElementById('is_double_scheme');
        const rateInput = document.getElementById('interest_rate');
        const seniorInput = document.getElementById('senior_citizen_extra_rate');
        const minAmountInput = document.getElementById('min_amount');
        const minAmountLabelText = document.getElementById('min_amount_label_text');
        const minAmountHint = document.getElementById('min_amount_hint');
        const freqHint = document.getElementById('freq_hint');

        let codeManuallyEdited = {{ ($isEdit || $isClone || old('code')) ? 'true' : 'false' }};
        let typeManuallySelected = {{ ($isEdit || $isClone || old('scheme_type_id')) ? 'true' : 'false' }};

        function syncCollectionFromPayment() {
            if (!paymentFreqSelect || !collFreqSelect) return;
            const upperVal = paymentFreqSelect.value.toUpperCase();
            if ([...collFreqSelect.options].some(o => o.value === upperVal)) {
                collFreqSelect.value = upperVal;
            }
        }

        function syncPaymentFromCollection() {
            if (!paymentFreqSelect || !collFreqSelect) return;
            const lowerVal = collFreqSelect.value.toLowerCase();
            if ([...paymentFreqSelect.options].some(o => o.value === lowerVal)) {
                paymentFreqSelect.value = lowerVal;
            }
        }

        function updateTypeBadge(code, name) {
            if (!badgeDiv) return;
            const upper = (code || 'FD').toUpperCase();
            const upperName = (name || '').toUpperCase();
            const isMrp = upperName.includes('MRP') || upperName.includes('MONTHLY RETURN');

            if (isMrp) {
                badgeDiv.innerHTML = '<span class="badge bg-dark text-white"><i class="bi bi-calendar-check me-1"></i>Monthly Return Plan (MRP)</span>';
            } else {
                const badgeClass = upper === 'RD' ? 'bg-success' : (upper === 'DD' ? 'bg-warning text-dark' : (upper === 'MIS' ? 'bg-info text-dark' : 'bg-primary'));
                badgeDiv.innerHTML = `<span class="badge ${badgeClass}">${upper}</span>`;
            }
        }

        function applyDepositTypeDefaults(config, updateTenureUnit = true) {
            if (!config) return;
            if (typeHiddenInput) typeHiddenInput.value = config.code;
            if (commDurationSelect && config.commission_duration) {
                commDurationSelect.value = config.commission_duration;
            }
            if (paymentFreqSelect && config.payment_frequency) {
                paymentFreqSelect.value = config.payment_frequency;
                syncCollectionFromPayment();
            }
            if (payoutFreqSelect && config.payout_frequency) {
                payoutFreqSelect.value = config.payout_frequency;
            }
            if (updateTenureUnit && tenureUnitSelect && config.default_tenure_unit) {
                tenureUnitSelect.value = config.default_tenure_unit;
            }
            if (doubleCheck) {
                doubleCheck.checked = (config.calculation_type === 'DOUBLE');
                syncDoubleSchemeState();
            }
            updateTypeBadge(config.code, nameInput?.value || '');
        }

        window.syncDoubleSchemeState = function () {
            if (!doubleCheck) return;
            const checked = doubleCheck.checked;
            if (rateInput) {
                if (checked) {
                    rateInput.dataset.prevRate = rateInput.value || '7.50';
                    rateInput.value = '0.00';
                    rateInput.readOnly = true;
                } else {
                    rateInput.readOnly = false;
                    if (rateInput.dataset.prevRate) {
                        rateInput.value = rateInput.dataset.prevRate;
                    }
                }
            }
            if (seniorInput) {
                if (checked) {
                    seniorInput.value = '0.00';
                    seniorInput.readOnly = true;
                } else {
                    seniorInput.readOnly = false;
                }
            }
        };

        window.suggestCode = function () {
            if (!nameInput || codeManuallyEdited) {
                if (codeInput && codePreview) {
                    codePreview.textContent = (codeInput.value || 'AUTO').toUpperCase();
                }
                return;
            }
            const nameVal = nameInput.value.trim();
            if (!nameVal) return;

            const params = new URLSearchParams({
                name: nameVal,
                scheme_type: typeHiddenInput?.value || 'FD',
                tenure: document.getElementById('tenure')?.value || '1',
                tenure_unit: tenureUnitSelect?.value || 'YEARS',
            });
            if (currentSchemeId) {
                params.set('ignore_id', String(currentSchemeId));
            }

            fetch(`{{ route('admin.deposit-schemes.preview-code') }}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            })
                .then(res => res.json())
                .then(data => {
                    if (!codeManuallyEdited && codeInput && data.code) {
                        codeInput.value = data.code;
                        if (codePreview) codePreview.textContent = data.code;
                        codeInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                })
                .catch(() => {});
        };

        function handleSchemeNameHints() {
            const nameVal = nameInput?.value || '';
            const upper = nameVal.toUpperCase();
            const isMrp = upper.includes('MRP') || upper.includes('MONTHLY RETURN');

            if (minAmountLabelText) {
                minAmountLabelText.textContent = isMrp ? 'Contribution Amount (₹)' : 'Minimum Amount (₹)';
            }
            if (minAmountHint) {
                minAmountHint.textContent = isMrp
                    ? 'Contribution amount for Monthly Return Plan.'
                    : 'Minimum opening or recurring installment amount.';
            }
            if (isMrp && minAmountInput) {
                minAmountInput.placeholder = 'e.g. 100000.00';
                if (!minAmountInput.value || minAmountInput.value === '1000.00' || minAmountInput.value === '1000') {
                    minAmountInput.value = '100000.00';
                }
                if (freqHint) freqHint.textContent = 'One-time lump-sum contribution with dynamic monthly returns.';
            }

            if (!typeManuallySelected) {
                let detectedCode = 'FD';
                if (upper.includes('DOUBLE') || upper.includes('DOUBL') || /\bDDS\b/.test(upper)) {
                    detectedCode = 'DOUBLE';
                } else if (upper.includes('KSP') || upper.includes('KISAN') || upper.includes('KISSAN')) {
                    detectedCode = 'KISAN';
                } else if (upper.includes('RECURRING') || /\bRD\b/.test(upper)) {
                    detectedCode = 'RD';
                } else if (upper.includes('DAILY') || upper.includes('PIGMY') || /\bDD\b/.test(upper)) {
                    detectedCode = 'DD';
                } else if (upper.includes('MIS') || upper.includes('MRP') || upper.includes('MONTHLY INCOME') || upper.includes('MONTHLY RETURN')) {
                    detectedCode = 'MIS';
                }

                const cfg = depositTypesMap.by_code[detectedCode];
                if (cfg && typeIdSelect) {
                    typeIdSelect.value = String(cfg.id);
                    applyDepositTypeDefaults(cfg, !isEditForm);
                } else if (typeHiddenInput) {
                    typeHiddenInput.value = detectedCode;
                }
            }

            updateTypeBadge(typeHiddenInput?.value || 'FD', nameVal);
        }

        if (typeIdSelect) {
            typeIdSelect.addEventListener('change', function () {
                typeManuallySelected = true;
                const cfg = depositTypesMap.by_id[String(this.value)];
                if (cfg) {
                    applyDepositTypeDefaults(cfg, !isEditForm);
                    suggestCode();
                }
            });
        }

        document.getElementById('btnApplyDepositTypeDefaults')?.addEventListener('click', function () {
            const cfg = depositTypesMap.by_id[String(typeIdSelect?.value || '')]
                || depositTypesMap.by_code[(typeHiddenInput?.value || 'FD').toUpperCase()];
            if (cfg) {
                applyDepositTypeDefaults(cfg, true);
            }
        });

        if (paymentFreqSelect) {
            paymentFreqSelect.addEventListener('change', syncCollectionFromPayment);
        }
        if (collFreqSelect) {
            collFreqSelect.addEventListener('change', syncPaymentFromCollection);
        }
        if (doubleCheck) {
            doubleCheck.addEventListener('change', window.syncDoubleSchemeState);
        }
        if (codeInput) {
            codeInput.addEventListener('input', function (e) {
                if (e.isTrusted) {
                    codeManuallyEdited = this.value.trim().length > 0;
                }
                if (codePreview) codePreview.textContent = (this.value || 'AUTO').toUpperCase();
            });
        }
        if (nameInput) {
            nameInput.addEventListener('input', function () {
                handleSchemeNameHints();
                suggestCode();
            });
        }

        document.getElementById('btnAutoSuggestPromoTarget')?.addEventListener('click', function () {
            const promoInput = document.getElementById('promotion_target_percentage');
            const tenureVal = parseInt(document.getElementById('tenure')?.value || '1', 10) || 1;
            const unitVal = (tenureUnitSelect?.value || 'YEARS').toUpperCase();
            const years = unitVal === 'YEARS' ? tenureVal : (unitVal === 'MONTHS' ? tenureVal / 12 : tenureVal / 365);
            const suggested = years >= 5 ? '80.00' : (years >= 3 ? '40.00' : '20.00');
            if (promoInput) {
                promoInput.value = suggested;
                promoInput.classList.add('border-primary');
            }
        });

        window.syncDoubleSchemeState();
        updateTypeBadge(typeHiddenInput?.value || 'FD', nameInput?.value || '');
    })();
</script>
@endpush
