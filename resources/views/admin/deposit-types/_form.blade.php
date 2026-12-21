@php
    $isEdit = isset($depositType);
    $selectedName = old('name', $depositType->name ?? '');
    $selectedCode = old('code', $depositType->code ?? '');
    $selectedCommissionDuration = old('commission_duration', $depositType->commission_duration ?? 'one_time');
    $selectedPaymentFrequency = old('payment_frequency', $depositType->payment_frequency ?? 'one_time');
    $selectedPayoutFrequency = old('payout_frequency', $depositType->payout_frequency ?? 'AT_MATURITY');
    $selectedCalcType = old('calculation_type', $depositType->calculation_type ?? 'LUMP_SUM');
    $selectedTenureUnit = old('default_tenure_unit', $depositType->default_tenure_unit ?? 'YEARS');
    $selectedDescription = old('description', $depositType->description ?? '');
    $isActive = old('is_active', $depositType->is_active ?? true);
@endphp

@push('styles')
<style>
    .type-form-card {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
    }
    .type-section-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
    }
    .type-section-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        flex-shrink: 0;
    }
    .quick-preset-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.3rem 0.7rem;
        font-size: 0.76rem;
        font-weight: 600;
        border-radius: 999px;
        border: 1px solid var(--border-color, #e2e8f0);
        background: var(--surface-subtle, #f8fafc);
        color: var(--text-secondary, #475569);
        cursor: pointer;
        transition: all 0.16s ease;
    }
    .quick-preset-chip:hover {
        border-color: var(--accent, #059669);
        color: var(--accent, #059669);
        background: var(--status-active-bg, #ecfdf5);
    }
    .sync-preview-banner {
        background: var(--surface-subtle, #f8fafc);
        border: 1px dashed var(--border-color, #cbd5e1);
        border-radius: 12px;
        padding: 1rem 1.25rem;
    }
    .sync-preview-item {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
    }
    .sync-preview-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--text-muted, #64748b);
        font-weight: 600;
    }
    .sync-preview-value {
        font-size: 0.92rem;
        font-weight: 700;
        color: var(--text-heading, #0f172a);
    }
</style>
@endpush

<div class="row g-4">
    <div class="col-lg-8">
        <!-- Section 1: Deposit Type Identity -->
        <div class="type-form-card p-4 mb-4">
            <div class="type-section-header">
                <div class="type-section-icon" style="background: var(--status-active-bg); color: var(--status-active-text);">
                    <i class="bi bi-tags-fill"></i>
                </div>
                <div>
                    <h5 class="mb-0 fw-bold" style="color: var(--text-heading);">Deposit Type Identity</h5>
                    <small style="color: var(--text-muted);">Enter the deposit type name (e.g., FD, DD, RD, Kisan) and unique code.</small>
                </div>
            </div>

            @if(!$isEdit)
                <div class="mb-3">
                    <span class="d-block small fw-semibold mb-2" style="color: var(--text-muted);">Quick Fill Presets:</span>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="quick-preset-chip"
                                onclick="applyTypePreset('Fixed Deposit (FD)', 'FD', 'one_time', 'one_time', 'AT_MATURITY', 'LUMP_SUM', 'YEARS')">
                            <i class="bi bi-lightning-charge"></i> FD (Fixed Deposit)
                        </button>
                        <button type="button" class="quick-preset-chip"
                                onclick="applyTypePreset('Recurring Deposit (RD)', 'RD', 'monthly', 'monthly', 'AT_MATURITY', 'RECURRING', 'MONTHS')">
                            <i class="bi bi-lightning-charge"></i> RD (Recurring Deposit)
                        </button>
                        <button type="button" class="quick-preset-chip"
                                onclick="applyTypePreset('Daily Deposit (DD)', 'DD', 'daily', 'daily', 'AT_MATURITY', 'DAILY', 'DAYS')">
                            <i class="bi bi-lightning-charge"></i> DD (Daily Deposit)
                        </button>
                        <button type="button" class="quick-preset-chip"
                                onclick="applyTypePreset('Kisan Suraksha Plan (KISAN)', 'KISAN', 'yearly', 'yearly', 'ANNUALLY', 'LUMP_SUM', 'YEARS')">
                            <i class="bi bi-lightning-charge"></i> Kisan (Yearly Plan)
                        </button>
                        <button type="button" class="quick-preset-chip"
                                onclick="applyTypePreset('Monthly Income Scheme (MIS)', 'MIS', 'one_time', 'one_time', 'MONTHLY', 'LUMP_SUM', 'YEARS')">
                            <i class="bi bi-lightning-charge"></i> MIS (Monthly Payout)
                        </button>
                    </div>
                </div>
            @endif

            <div class="row g-3">
                <div class="col-md-7">
                    <label for="deposit_type_name" class="form-label fw-semibold">
                        Deposit Type Name <span class="text-danger">*</span>
                    </label>
                    <input type="text"
                           id="deposit_type_name"
                           name="name"
                           value="{{ $selectedName }}"
                           list="depositTypeSuggestions"
                           class="form-control @error('name') is-invalid @enderror"
                           placeholder="e.g., FD, DD, RD, Kisan, Golden Deposit"
                           required>
                    <datalist id="depositTypeSuggestions">
                        <option value="Fixed Deposit (FD)">
                        <option value="Daily Deposit (DD)">
                        <option value="Recurring Deposit (RD)">
                        <option value="Kisan">
                        <option value="Monthly Income Scheme (MIS)">
                        <option value="Double Scheme">
                    </datalist>
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Text box supporting FD, DD, RD, Kisan, or any custom deposit category.</div>
                </div>

                <div class="col-md-5">
                    <label for="deposit_type_code" class="form-label fw-semibold">
                        Type Code
                        <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size: 0.7rem;">Auto / Editable</span>
                    </label>
                    <input type="text"
                           id="deposit_type_code"
                           name="code"
                           value="{{ $selectedCode }}"
                           class="form-control text-uppercase font-monospace @error('code') is-invalid @enderror"
                           placeholder="Auto-generated (e.g., KISAN)">
                    @error('code')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Leave blank to auto-generate uppercase code from name.</div>
                </div>

                <div class="col-12">
                    <label for="deposit_type_description" class="form-label fw-semibold">Description / Notes</label>
                    <textarea id="deposit_type_description"
                              name="description"
                              rows="2"
                              class="form-control @error('description') is-invalid @enderror"
                              placeholder="Optional notes describing eligibility, deposit cycle, or payout rules...">{{ $selectedDescription }}</textarea>
                    @error('description')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Section 2: Payment Pay, Commission Duration & Payment Out -->
        <div class="type-form-card p-4">
            <div class="type-section-header">
                <div class="type-section-icon" style="background: var(--status-info-bg); color: var(--status-info-text);">
                    <i class="bi bi-sliders2"></i>
                </div>
                <div>
                    <h5 class="mb-0 fw-bold" style="color: var(--text-heading);">Payment, Commission &amp; Maturity Rules</h5>
                    <small style="color: var(--text-muted);">Synchronized automatically whenever a Deposit Scheme selects this Deposit Type.</small>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="commission_duration" class="form-label fw-semibold">
                        Commission Duration <span class="text-danger">*</span>
                    </label>
                    <select id="commission_duration"
                            name="commission_duration"
                            class="form-select @error('commission_duration') is-invalid @enderror"
                            required>
                        @foreach($commissionDurations as $value => $label)
                            <option value="{{ $value }}" @selected($selectedCommissionDuration === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('commission_duration')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Agent commission payout interval (Year, Month, One Time, etc.).</div>
                </div>

                <div class="col-md-4">
                    <label for="payment_frequency" class="form-label fw-semibold">
                        Payment Pay <span class="text-danger">*</span>
                    </label>
                    <select id="payment_frequency"
                            name="payment_frequency"
                            class="form-select @error('payment_frequency') is-invalid @enderror"
                            required>
                        @foreach($paymentFrequencies as $value => $label)
                            <option value="{{ $value }}" @selected($selectedPaymentFrequency === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('payment_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Customer installment schedule (Month, Year, One Time, Daily).</div>
                </div>

                <div class="col-md-4">
                    <label for="payout_frequency" class="form-label fw-semibold">
                        Payment Out <span class="text-danger">*</span>
                    </label>
                    <select id="payout_frequency"
                            name="payout_frequency"
                            class="form-select @error('payout_frequency') is-invalid @enderror"
                            required>
                        @foreach($payoutFrequencies as $value => $label)
                            <option value="{{ $value }}" @selected($selectedPayoutFrequency === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('payout_frequency')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Interest / return payout schedule (At Maturity, Monthly, Annually).</div>
                </div>

                <div class="col-md-6">
                    <label for="calculation_type" class="form-label fw-semibold">Maturity Calculation Mode</label>
                    <select id="calculation_type"
                            name="calculation_type"
                            class="form-select @error('calculation_type') is-invalid @enderror">
                        @foreach($calculationTypes as $value => $label)
                            <option value="{{ $value }}" @selected($selectedCalcType === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('calculation_type')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="default_tenure_unit" class="form-label fw-semibold">Default Tenure Unit</label>
                    <select id="default_tenure_unit"
                            name="default_tenure_unit"
                            class="form-select @error('default_tenure_unit') is-invalid @enderror">
                        @foreach($tenureUnits as $value => $label)
                            <option value="{{ $value }}" @selected($selectedTenureUnit === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('default_tenure_unit')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Live Sync Preview Card -->
        <div class="type-form-card p-4 mb-4">
            <div class="type-section-header">
                <div class="type-section-icon" style="background: var(--status-purple-bg); color: var(--status-purple-text);">
                    <i class="bi bi-arrow-repeat"></i>
                </div>
                <div>
                    <h5 class="mb-0 fw-bold" style="color: var(--text-heading);">Live Sync Summary</h5>
                    <small style="color: var(--text-muted);">Defaults applied to Deposit Schemes</small>
                </div>
            </div>

            <div class="sync-preview-banner mb-3">
                <div class="sync-preview-item mb-3">
                    <span class="sync-preview-label">Deposit Type Name &amp; Code</span>
                    <span class="sync-preview-value" id="preview_type_title">{{ $selectedName ?: '—' }} <code class="ms-1" id="preview_type_code">{{ $selectedCode ?: 'AUTO' }}</code></span>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <div class="sync-preview-item">
                            <span class="sync-preview-label">Commission Duration</span>
                            <span class="sync-preview-value text-primary" id="preview_commission_duration">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="sync-preview-item">
                            <span class="sync-preview-label">Payment Pay</span>
                            <span class="sync-preview-value text-success" id="preview_payment_frequency">—</span>
                        </div>
                    </div>
                    <div class="col-6 mt-2">
                        <div class="sync-preview-item">
                            <span class="sync-preview-label">Payment Out</span>
                            <span class="sync-preview-value text-info" id="preview_payout_frequency">—</span>
                        </div>
                    </div>
                    <div class="col-6 mt-2">
                        <div class="sync-preview-item">
                            <span class="sync-preview-label">Calculation</span>
                            <span class="sync-preview-value" id="preview_calc_type">—</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-check form-switch mb-3">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input"
                       type="checkbox"
                       role="switch"
                       id="is_active"
                       name="is_active"
                       value="1"
                       @checked($isActive)>
                <label class="form-check-label fw-semibold" for="is_active">Active Deposit Type</label>
                <div class="form-text">Only active deposit types can be picked for new Deposit Schemes.</div>
            </div>

            @if($isEdit)
                <div class="form-check form-switch mb-3 pt-2 border-top" style="border-color: var(--border-color) !important;">
                    <input type="hidden" name="sync_schemes" value="0">
                    <input class="form-check-input"
                           type="checkbox"
                           role="switch"
                           id="sync_schemes"
                           name="sync_schemes"
                           value="1"
                           checked>
                    <label class="form-check-label fw-semibold" for="sync_schemes">
                        Sync Changes to Linked Deposit Schemes ({{ $depositType->deposit_schemes_count ?? $depositType->depositSchemes()->count() }})
                    </label>
                    <div class="form-text">Automatically updates Commission Duration, Payment Pay &amp; Payment Out on all linked schemes.</div>
                </div>
            @endif

            <div class="d-grid gap-2 mt-4">
                <button type="submit" class="btn btn-primary fw-semibold py-2">
                    <i class="bi bi-check2-circle me-1"></i>
                    {{ $isEdit ? 'Update Deposit Type & Sync' : 'Create Deposit Type' }}
                </button>
                <a href="{{ route('admin.deposit-types.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back to Deposit Types
                </a>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const nameInput = document.getElementById('deposit_type_name');
        const codeInput = document.getElementById('deposit_type_code');
        const commissionSelect = document.getElementById('commission_duration');
        const paymentSelect = document.getElementById('payment_frequency');
        const payoutSelect = document.getElementById('payout_frequency');
        const calcSelect = document.getElementById('calculation_type');
        const unitSelect = document.getElementById('default_tenure_unit');

        const previewTitle = document.getElementById('preview_type_title');
        const previewCommission = document.getElementById('preview_commission_duration');
        const previewPayment = document.getElementById('preview_payment_frequency');
        const previewPayout = document.getElementById('preview_payout_frequency');
        const previewCalc = document.getElementById('preview_calc_type');

        let codeManuallyEdited = {{ $isEdit || old('code') ? 'true' : 'false' }};
        let previewTimer = null;

        function updateLiveSummary() {
            const nameVal = (nameInput?.value || '').trim() || 'New Deposit Type';
            const codeVal = (codeInput?.value || '').trim().toUpperCase() || 'AUTO';
            if (previewTitle) {
                previewTitle.innerHTML = `${escapeHtml(nameVal)} <code class="ms-1">${escapeHtml(codeVal)}</code>`;
            }
            if (previewCommission && commissionSelect) {
                previewCommission.textContent = commissionSelect.options[commissionSelect.selectedIndex]?.text || '—';
            }
            if (previewPayment && paymentSelect) {
                previewPayment.textContent = paymentSelect.options[paymentSelect.selectedIndex]?.text || '—';
            }
            if (previewPayout && payoutSelect) {
                previewPayout.textContent = payoutSelect.options[payoutSelect.selectedIndex]?.text || '—';
            }
            if (previewCalc && calcSelect) {
                previewCalc.textContent = calcSelect.options[calcSelect.selectedIndex]?.text || '—';
            }
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function fetchCodePreview() {
            if (codeManuallyEdited || !nameInput) {
                return;
            }
            const nameVal = nameInput.value.trim();
            if (!nameVal) {
                if (codeInput) {
                    codeInput.value = '';
                }
                updateLiveSummary();
                return;
            }
            const url = new URL('{{ route('admin.deposit-types.preview-code') }}', window.location.origin);
            url.searchParams.set('name', nameVal);
            @if($isEdit)
                url.searchParams.set('ignore_id', '{{ $depositType->id }}');
            @endif

            fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    if (!codeManuallyEdited && codeInput && data.code) {
                        codeInput.value = data.code;
                        updateLiveSummary();
                    }
                })
                .catch(() => {});
        }

        if (codeInput) {
            codeInput.addEventListener('input', function () {
                codeManuallyEdited = this.value.trim().length > 0;
                updateLiveSummary();
            });
        }

        if (nameInput) {
            nameInput.addEventListener('input', function () {
                updateLiveSummary();
                clearTimeout(previewTimer);
                previewTimer = setTimeout(fetchCodePreview, 250);
            });
        }

        [commissionSelect, paymentSelect, payoutSelect, calcSelect, unitSelect].forEach(el => {
            if (el) {
                el.addEventListener('change', updateLiveSummary);
            }
        });

        window.applyTypePreset = function (name, code, commissionDuration, paymentFreq, payoutFreq, calcType, tenureUnit) {
            if (nameInput) nameInput.value = name;
            if (codeInput) {
                codeInput.value = code;
                codeManuallyEdited = true;
            }
            if (commissionSelect) commissionSelect.value = commissionDuration;
            if (paymentSelect) paymentSelect.value = paymentFreq;
            if (payoutSelect) payoutSelect.value = payoutFreq;
            if (calcSelect) calcSelect.value = calcType;
            if (unitSelect) unitSelect.value = tenureUnit;
            updateLiveSummary();
        };

        updateLiveSummary();
    })();
</script>
@endpush
