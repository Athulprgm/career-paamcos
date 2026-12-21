@extends('superadmin.layouts.app')

@section('page-title', 'Add Deposit Commission')

@section('content')
<style>
    .fd-form-card .table-responsive {
        border: none;
        border-radius: 0;
        box-shadow: none;
        background: transparent;
    }
    .senior-rate-preview-bar {
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.78rem;
    }
</style>
<div class="page-header">
    <div>
        <h1 class="page-title">Add Deposit Commission <span class="visually-hidden">Create Fixed Deposit (FD) Scheme</span></h1>
        <div class="page-breadcrumb">Commission / <a href="{{ route('superadmin.fd-commissions.index') }}" style="color:inherit;">Deposit Commissions</a> / New</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('superadmin.fd-commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>Please fix the errors below:</strong>
    <ul class="mb-0 mt-1 ps-3" style="font-size:0.8rem;">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<form method="POST" action="{{ route('superadmin.fd-commissions.store') }}" id="fdSchemeForm">
    @csrf

    <!-- Scheme Fetcher / Preloader -->
    <div class="card mb-3">
        <div class="card-body py-2 px-3">
            <div class="row align-items-center g-2">
                <div class="col-md-7">
                    <label for="deposit_scheme_id" class="form-label mb-1" style="font-size:0.8rem;">
                        <i class="bi bi-box-arrow-in-down me-1"></i>Fetch from Existing Deposit Scheme / Template (Optional)
                    </label>
                    <div class="d-flex gap-2">
                        <select id="deposit_scheme_id" name="deposit_scheme_id" class="form-select form-select-sm">
                            <option value="">-- Start from Scratch (Blank) --</option>
                            @foreach($depositSchemes as $ds)
                                @php
                                    $isSelected = (string) old('deposit_scheme_id', $selectedScheme?->id) === (string) $ds->id;
                                    $dsSeniorExtra = (float) ($ds->senior_citizen_extra_rate ?? 0);
                                    $dsSeniorTotal = (float) $ds->interest_rate + $dsSeniorExtra;
                                @endphp
                                <option value="{{ $ds->id }}" {{ $isSelected ? 'selected' : '' }}>
                                    {{ $ds->name }} ({{ $ds->code }}) — {{ $ds->scheme_type }} &bull; {{ number_format((float) $ds->interest_rate, 2) }}%@if($dsSeniorExtra > 0) (Sr: {{ number_format($dsSeniorTotal, 2) }}%)@endif &bull; {{ $ds->tenure }} {{ $ds->tenure_unit }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-5">
                    <div id="schemeStatusAlert" class="p-2 border" style="background:var(--surface-subtle);font-size:0.775rem;">
                        <div class="d-flex align-items-center justify-content-between">
                            <span id="schemeAlertTitle" class="fw-semibold text-dark">Dynamic Scheme Creator</span>
                            <span id="lblFormMode" class="badge-active">New Scheme</span>
                        </div>
                        <div id="schemeAlertDesc" class="text-muted mt-1" style="font-size:0.75rem;">
                            Configure single-year or multi-year commission tiers (Year 1, Year 2, ...) and agent payout frequency for this scheme.
                        </div>
                        <div id="schemeAlertBadges" class="d-none gap-1 mt-1 flex-wrap">
                            <span class="badge bg-light text-dark border font-monospace" id="badgeSchemeCode"></span>
                            <span class="badge bg-light text-dark border" id="badgeSchemeType"></span>
                            <span class="badge bg-light text-dark border" id="badgeSchemeInterest"></span>
                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle d-none" id="badgeSchemeSeniorInterest"></span>
                            <span class="badge bg-light text-dark border" id="badgeSchemeTenure"></span>
                            <span class="badge bg-light text-dark border" id="badgeSchemeStatus"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Intent Mode -->
            <input type="hidden" name="action_mode" id="action_mode" value="{{ old('action_mode', ($selectedScheme && ! ($isClone ?? false)) ? 'update_existing' : 'create_new') }}">
            <input type="hidden" name="clone_from" id="clone_from_input" value="{{ ($isClone ?? false) && $selectedScheme ? $selectedScheme->id : old('clone_from', '') }}" {{ (($isClone ?? false) && $selectedScheme) || old('clone_from') ? '' : 'disabled' }}>
            <div class="mt-2 pt-2 border-top" id="actionModeContainer" style="{{ $selectedScheme ? 'display:block;' : 'display:none;' }}">
                <div class="d-flex align-items-center justify-content-between {{ ($isClone ?? false) ? 'text-primary' : 'text-success' }}" id="actionModeRow" style="font-size:0.8rem;">
                    <span>
                        <i class="bi {{ ($isClone ?? false) ? 'bi-copy' : 'bi-shield-check' }} me-1" id="actionModeIcon"></i>
                        <span id="actionModeBannerText">{{ ($isClone ?? false) ? 'Cloning specifications & commissions from:' : 'Configuring rank commissions for:' }}</span>
                        <strong id="selectedSchemeNameBadge">{{ $selectedScheme?->name }} ({{ $selectedScheme?->code }})</strong>.
                    </span>
                    <span class="text-muted" id="actionModeSubText" style="font-size:0.75rem;">
                        {{ ($isClone ?? false) ? 'A brand-new scheme will be created with its own unique code.' : 'Commissions will be saved against this scheme ID. No duplicate scheme will be created.' }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <input type="hidden" name="payout_year" id="payoutYearInput" value="{{ old('payout_year', max(1, $selectedScheme?->getTenureInYears() ?? 1)) }}">
    <input type="hidden" name="years_data" id="yearsDataInput" value="{{ old('years_data') }}">

    @php
        $schemeRankMap = $selectedScheme
            ? $selectedScheme->rankCommissions->sortBy(fn ($rc) => (int) ($rc->payout_year ?? 1))->unique('rank_id')->keyBy('rank_id')
            : collect();
        $schemeRuleMap = $selectedScheme ? $selectedScheme->schemeCommissionRules->where('year_number', 1)->keyBy('rank_id') : collect();
    @endphp

    <div class="row g-3">
        <!-- Scheme Details -->
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Scheme Specifications</span>
                    <span class="badge bg-light text-muted border font-monospace" style="font-size:0.7rem;" id="badgeSchemeModeHeader">Multi-Year &amp; Payout</span>
                </div>
                <div class="card-body p-3">
                    <div class="mb-3">
                        <label for="name" class="form-label small fw-semibold text-dark mb-1">
                            Scheme Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" id="name" name="name"
                               class="form-control form-control-sm @error('name') is-invalid @enderror"
                               value="{{ old('name', $selectedScheme?->name) }}"
                               placeholder="e.g. FD 1 Year Regular, FD 2 Year Growth"
                               list="scheme_name_presets" required autocomplete="off">
                        <datalist id="scheme_name_presets">
                            <option value="FD 1 Year (12 Months)">
                            <option value="FD 2 Year (24 Months)">
                            <option value="FD 3 Year (36 Months)">
                            <option value="FD 5 Year (60 Months)">
                            <option value="RD 1 Year (12 Months)">
                            <option value="RD 2 Year (24 Months)">
                            <option value="RD 3 Year (36 Months)">
                            <option value="Daily Deposit 100 Days">
                            <option value="Daily Deposit 365 Days">
                            <option value="Monthly Income Scheme 1 Year">
                            <option value="Monthly Income Scheme 3 Year">
                        </datalist>
                        <small class="text-muted d-block mt-1" style="font-size:0.75rem;">Type a descriptive name or select a tenure preset above.</small>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="code" class="form-label small fw-semibold text-dark mb-0">
                                    Scheme Code <span class="text-danger">*</span>
                                </label>
                                <button type="button" class="btn btn-link p-0 text-decoration-none fw-semibold" id="btnAutoGenCode" style="font-size:0.75rem;" title="Auto-generate clean unique code">
                                    <i class="bi bi-magic me-1"></i>Auto Gen
                                </button>
                            </div>
                            <input type="text" id="code" name="code"
                                   class="form-control form-control-sm font-monospace text-uppercase fw-semibold @error('code') is-invalid @enderror"
                                   value="{{ old('code', $selectedScheme?->code) }}"
                                   maxlength="30"
                                   placeholder="e.g. FDKDSP5Y" required>
                            <small class="text-muted d-block mt-1" style="font-size:0.75rem;">Format: DepositType + SchemeAbbr + Tenure (e.g. FDKDSP5Y).</small>
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="scheme_type" class="form-label small fw-semibold text-dark mb-1">
                                Type <span class="text-danger">*</span>
                            </label>
                            <select id="scheme_type" name="scheme_type" class="form-select form-select-sm @error('scheme_type') is-invalid @enderror" required>
                                @foreach($schemeTypes as $typeKey => $typeLabel)
                                    <option value="{{ $typeKey }}" {{ strtoupper((string) old('scheme_type', $selectedScheme?->scheme_type ?? 'FD')) === strtoupper((string) $typeKey) ? 'selected' : '' }}>
                                        {{ $typeLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('scheme_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-sm-6">
                            <label for="interest_rate" class="form-label small fw-semibold text-dark mb-1">
                                Interest Rate (%) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="100" id="interest_rate" name="interest_rate"
                                       class="form-control form-control-sm text-end @error('interest_rate') is-invalid @enderror"
                                       value="{{ old('interest_rate', $selectedScheme ? number_format((float) $selectedScheme->interest_rate, 2, '.', '') : '') }}"
                                       placeholder="7.50" required>
                                <span class="input-group-text bg-light text-muted">% p.a.</span>
                            </div>
                            @error('interest_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="senior_citizen_extra_rate" class="form-label small fw-semibold text-dark mb-1">
                                <i class="bi bi-person-plus text-primary me-1"></i>Senior Citizen Extra (%)
                            </label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="10" id="senior_citizen_extra_rate" name="senior_citizen_extra_rate"
                                       class="form-control form-control-sm text-end @error('senior_citizen_extra_rate') is-invalid @enderror"
                                       value="{{ old('senior_citizen_extra_rate', $selectedScheme ? number_format((float) ($selectedScheme->senior_citizen_extra_rate ?? 0), 2, '.', '') : '0.00') }}"
                                       placeholder="0.50">
                                <span class="input-group-text bg-light text-muted">+% p.a.</span>
                            </div>
                            @error('senior_citizen_extra_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-2 form-check form-switch">
                        <input type="hidden" name="is_double" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_double" name="is_double" value="1"
                               {{ (bool) old('is_double', $selectedScheme?->isDouble() ?? false) ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold text-dark" for="is_double">
                            Double Feature Scheme <span class="text-muted fw-normal">(2&times; principal at maturity, 0% interest)</span>
                        </label>
                    </div>

                    @php
                        $initIsDouble = (bool) old('is_double', $selectedScheme?->isDouble() ?? false);
                        $initBaseRate = $initIsDouble ? 0.00 : (float) old('interest_rate', $selectedScheme?->interest_rate ?? 0);
                        $initSeniorExtra = (float) old('senior_citizen_extra_rate', $selectedScheme?->senior_citizen_extra_rate ?? 0);
                        $initSeniorTotal = $initBaseRate + $initSeniorExtra;
                    @endphp
                    <div class="senior-rate-preview-bar d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3" id="seniorRateSummaryBar">
                        <span class="text-muted">
                            <i class="bi bi-person-heart text-primary me-1"></i>Senior Citizen Effective Rate:
                        </span>
                        <span class="fw-bold font-monospace text-primary" id="seniorTotalRatePreview">
                            @if($initIsDouble)
                                Double Feature <span class="text-muted fw-normal small">(2&times; at maturity)</span>
                            @else
                                {{ number_format($initSeniorTotal, 2) }}% p.a.
                                <span class="text-muted fw-normal small" id="seniorRateBreakdownText">
                                    ({{ number_format($initBaseRate, 2) }}% + {{ number_format($initSeniorExtra, 2) }}%)
                                </span>
                            @endif
                        </span>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="tenure" class="form-label small fw-semibold text-dark mb-1">
                                Tenure <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <input type="number" min="1" max="1200" id="tenure" name="tenure"
                                       class="form-control form-control-sm text-center @error('tenure') is-invalid @enderror"
                                       value="{{ old('tenure', $selectedScheme?->tenure ?? 12) }}" required>
                                <select name="tenure_unit" id="tenure_unit" class="form-select form-select-sm" style="max-width: 105px;">
                                    @foreach($tenureUnits as $unitKey => $unitLabel)
                                        <option value="{{ $unitKey }}" {{ old('tenure_unit', $selectedScheme?->tenure_unit ?? 'MONTHS') === $unitKey ? 'selected' : '' }}>
                                            {{ $unitLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            @error('tenure')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="payment_frequency" class="form-label small fw-semibold text-dark mb-1">
                                Payment Frequency <span class="badge bg-light text-primary border ms-1">Dynamic Engine</span>
                            </label>
                            <select id="payment_frequency" name="payment_frequency" class="form-select form-select-sm @error('payment_frequency') is-invalid @enderror">
                                @foreach($paymentFrequencies as $pfKey => $pfLabel)
                                    <option value="{{ $pfKey }}" {{ strtolower((string) old('payment_frequency', $selectedScheme?->getPaymentFrequency()->value ?? 'one_time')) === strtolower((string) $pfKey) ? 'selected' : '' }}>
                                        {{ $pfLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('payment_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="collection_frequency" class="form-label small fw-semibold text-dark mb-1">Collection</label>
                            <select id="collection_frequency" name="collection_frequency" class="form-select form-select-sm @error('collection_frequency') is-invalid @enderror">
                                @foreach($collectionFrequencies as $freqKey => $freqLabel)
                                    <option value="{{ $freqKey }}" {{ strtoupper((string) old('collection_frequency', $selectedScheme?->getEffectiveCollectionFrequency() ?? 'ONE_TIME')) === strtoupper((string) $freqKey) ? 'selected' : '' }}>
                                        {{ $freqLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('collection_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="commission_payout_frequency" class="form-label small fw-semibold text-dark mb-1">
                                Commission Payout <span class="badge bg-light text-success border ms-1">Agent</span>
                            </label>
                            <select id="commission_payout_frequency" name="commission_payout_frequency" class="form-select form-select-sm @error('commission_payout_frequency') is-invalid @enderror">
                                @foreach($commissionPayoutFrequencies as $cpKey => $cpLabel)
                                    <option value="{{ $cpKey }}" {{ strtolower((string) old('commission_payout_frequency', $selectedScheme?->getCommissionPayoutFrequency()->value ?? 'one_time')) === strtolower((string) $cpKey) ? 'selected' : '' }}>
                                        {{ $cpLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('commission_payout_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="text-muted mt-1" id="commissionPayoutHint" style="font-size: 0.7rem;">
                                Controls how agent commissions are paid (One Time, Yearly, Monthly, etc.).
                            </div>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="min_amount" class="form-label small fw-semibold text-dark mb-1">Min Deposit</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">₹</span>
                                <input type="number" step="0.01" min="0" id="min_amount" name="min_amount"
                                       class="form-control form-control-sm @error('min_amount') is-invalid @enderror"
                                       value="{{ old('min_amount', $selectedScheme ? $selectedScheme->min_amount : 1000) }}">
                            </div>
                            @error('min_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="max_amount" class="form-label small fw-semibold text-dark mb-1">Max Deposit</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">₹</span>
                                <input type="number" step="0.01" min="0" id="max_amount" name="max_amount"
                                       class="form-control form-control-sm @error('max_amount') is-invalid @enderror"
                                       value="{{ old('max_amount', $selectedScheme?->max_amount) }}" placeholder="Optional">
                            </div>
                            @error('max_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="interest_payout_frequency" class="form-label small fw-semibold text-dark mb-1">Interest Payout</label>
                            <select id="interest_payout_frequency" name="interest_payout_frequency" class="form-select form-select-sm @error('interest_payout_frequency') is-invalid @enderror">
                                @foreach($payoutFrequencies as $payoutKey => $payoutLabel)
                                    <option value="{{ $payoutKey }}" {{ strtoupper((string) old('interest_payout_frequency', $selectedScheme?->interest_payout_frequency ?? 'AT_MATURITY')) === strtoupper((string) $payoutKey) ? 'selected' : '' }}>
                                        {{ $payoutLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('interest_payout_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="status" class="form-label small fw-semibold text-dark mb-1">Status <span class="text-danger">*</span></label>
                            <select name="status" id="status" class="form-select form-select-sm @error('status') is-invalid @enderror">
                                <option value="ACTIVE" {{ strtoupper((string) old('status', $selectedScheme?->status ?? 'ACTIVE')) === 'ACTIVE' ? 'selected' : '' }}>Active</option>
                                <option value="INACTIVE" {{ strtoupper((string) old('status', $selectedScheme?->status)) === 'INACTIVE' ? 'selected' : '' }}>Inactive</option>
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-3 p-3 rounded border" style="background: var(--surface-subtle);">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="promotion_target_percentage" class="form-label small fw-semibold text-dark mb-0">
                                <i class="bi bi-trophy text-warning me-1"></i>Promotion Target Credit %
                            </label>
                            <button type="button" class="btn btn-link p-0 text-decoration-none fw-semibold" id="btnAutoSuggestPromoTarget" style="font-size:0.75rem;" title="Auto-suggest standard rate based on tenure">
                                <i class="bi bi-magic me-1"></i>Auto Suggest
                            </button>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.01" min="0" max="100" id="promotion_target_percentage" name="promotion_target_percentage"
                                   class="form-control form-control-sm text-end fw-semibold @error('promotion_target_percentage') is-invalid @enderror"
                                   value="{{ old('promotion_target_percentage', isset($selectedScheme) && $selectedScheme->promotion_target_percentage !== null ? number_format((float) $selectedScheme->promotion_target_percentage, 2, '.', '') : '') }}"
                                   placeholder="e.g. 20.00">
                            <span class="input-group-text bg-white text-muted">% credited</span>
                        </div>
                        <small class="text-muted d-block mt-1" style="font-size:0.75rem;">
                            Weighted % of deposit volume counted toward agent rank promotion targets (e.g. 1Y: 20%, 2Y: 30%, 3Y: 40%, 5Y: 80%, 7Y RD: 90%, DD 1Y: 20%, 2Y: 40%, 3Y: 50%).
                        </small>
                        @error('promotion_target_percentage')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label small fw-semibold text-dark mb-1">Description</label>
                        <textarea id="description" name="description" rows="2"
                                  class="form-control form-control-sm @error('description') is-invalid @enderror"
                                  placeholder="Optional scheme description or terms">{{ old('description', $selectedScheme?->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div>
                        <label for="notes" class="form-label small fw-semibold text-dark mb-1">Audit Note</label>
                        <input type="text" id="notes" name="notes"
                               class="form-control form-control-sm"
                               value="{{ old('notes', $selectedScheme ? "Configured rank commissions for {$selectedScheme->name} ({$selectedScheme->code})." : 'Initial scheme creation with rank commission configuration.') }}"
                               placeholder="Reason for change">
                    </div>
                </div>
            </div>
        </div>

        <!-- Rank-wise Commission Configuration -->
        <div class="col-lg-7">
            <!-- Multi-Year Payout Tier Switcher -->
            <div class="card mb-3" id="yearSelectionCard">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-semibold">Payout Year Tiers</span>
                        <span class="badge bg-dark-subtle text-dark ms-1" id="badgeYearCount">1 Year</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSyncYearsFromTenure" title="Match Year 1..N tabs to Deposit Tenure">
                            <i class="bi bi-arrow-repeat me-1"></i>Sync Tenure
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCopyYear1ToAll" title="Copy Year 1 regular rates into all configured years">
                            <i class="bi bi-files me-1"></i>Copy Yr 1
                        </button>
                        <button type="button" class="btn btn-outline-dark btn-sm" id="btnAddYear">
                            <i class="bi bi-plus-lg me-1"></i>Add Year
                        </button>
                    </div>
                </div>
                <div class="card-body py-2 px-3">
                    <ul class="nav nav-pills gap-1 flex-wrap mb-2" id="yearTabList" role="tablist"></ul>
                    <div class="d-flex flex-wrap justify-content-between align-items-center text-muted gap-2" style="font-size: 0.75rem;">
                        <span>Configure Year 1..N regular rates independently (max 100% per year). Spot % applies to Year 1 only.</span>
                        <span id="lblAllYearsTotal" class="fw-semibold text-dark"></span>
                    </div>
                </div>
            </div>

            <div class="card mb-3 fd-form-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <span>Rank-wise Commission Configuration</span>
                        <span class="badge bg-light text-secondary border ms-1" id="badgeEditingYear">Year 1</span>
                        <div style="font-size:0.75rem;color:var(--text-muted);font-weight:400;">
                            Set commission percentages for each agent rank under this deposit scheme
                        </div>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-dark btn-sm" id="btnSelectAll">All</button>
                        <button type="button" class="btn btn-outline-dark btn-sm" id="btnDeselectAll">None</button>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="p-3 bg-light bg-opacity-50 border-bottom">
                        <div class="d-flex align-items-center gap-2 text-dark" style="font-size: 0.8rem;">
                            <i class="bi bi-diagram-3 text-primary flex-shrink-0"></i>
                            <div>
                                <strong>Hierarchy &amp; Override Flow:</strong> Direct sourcing agents receive their direct commission, upline ranks receive tiered overrides, and the <strong>Deputy Director (Super Admin)</strong> at the apex also receives their allotted percentage.
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 48px;" class="text-center">Active</th>
                                    <th>Agent Rank</th>
                                    <th style="width: 65px;" class="text-center">Level</th>
                                    <th style="width: 135px;" class="text-end">Spot % (Yr 1)</th>
                                    <th style="width: 145px;" class="text-end pe-3">Regular %</th>
                                </tr>
                            </thead>
                            <tbody id="rankCommissionTableBody">
                                @forelse($ranks as $index => $rank)
                                    @php
                                        $savedRank = $selectedScheme ? $schemeRankMap->get($rank->id) : null;
                                        $savedRule = $selectedScheme ? $schemeRuleMap->get($rank->id) : null;
                                        $defaultEligible = $savedRank
                                            ? (bool) $savedRank->is_eligible
                                            : ($savedRule ? (bool) $savedRule->is_active : true);
                                        $fallbackPct = $savedRank && $savedRank->commission_percentage !== null
                                            ? number_format((float) $savedRank->commission_percentage, 2, '.', '')
                                            : '';
                                        $defaultPct = $savedRule && $savedRule->regular_commission_rate !== null
                                            ? number_format((float) $savedRule->regular_commission_rate, 2, '.', '')
                                            : $fallbackPct;
                                        $defaultSpotPct = $savedRule && $savedRule->spot_commission_rate !== null
                                            ? number_format((float) $savedRule->spot_commission_rate, 2, '.', '')
                                            : '0.00';
                                        $oldEligible = old("ranks.{$index}.is_eligible", $defaultEligible);
                                        $oldPct = old("ranks.{$index}.commission_percentage", $defaultPct);
                                        $oldSpotPct = old("ranks.{$index}.spot_commission_rate", $defaultSpotPct);
                                    @endphp
                                    <tr class="rank-row {{ $oldEligible ? '' : 'text-muted bg-light' }}" id="row-rank-{{ $rank->id }}">
                                        <td class="text-center">
                                            <input type="hidden" name="ranks[{{ $index }}][rank_id]" value="{{ $rank->id }}">
                                            <input type="checkbox"
                                                   name="ranks[{{ $index }}][is_eligible]"
                                                   value="1"
                                                   class="form-check-input rank-eligible-toggle"
                                                   id="toggle-{{ $rank->id }}"
                                                   data-rank-id="{{ $rank->id }}"
                                                   {{ $oldEligible ? 'checked' : '' }}>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                                <label for="toggle-{{ $rank->id }}" class="mb-0 fw-medium text-dark user-select-none" style="cursor: pointer;">
                                                    {{ $rank->name }}
                                                </label>
                                                @if((int)($rank->level ?? 0) === 12 || strtoupper((string)$rank->code) === 'DEPUTY_DIRECTOR')
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size:0.65rem;">
                                                        <i class="bi bi-crown me-1"></i>Apex / Super Admin
                                                    </span>
                                                @elseif((int)($rank->level ?? 0) === 1 || strtoupper((string)$rank->code) === 'FACILITATOR')
                                                    <span class="badge bg-light text-secondary border font-monospace" style="font-size:0.65rem;">
                                                        Direct Agent
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="text-muted small font-monospace">{{ $rank->code ?? '' }}</span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-secondary border">
                                                L{{ $rank->level ?? ($rank->sort_order ?? $index + 1) }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <div class="input-group input-group-sm ms-auto" style="max-width: 125px;">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       name="ranks[{{ $index }}][spot_commission_rate]"
                                                       id="spot-{{ $rank->id }}"
                                                       class="form-control form-control-sm text-end rank-spot-commission-input @error("ranks.{$index}.spot_commission_rate") is-invalid @enderror"
                                                       value="{{ $oldSpotPct }}"
                                                       placeholder="0.00"
                                                       data-rank-id="{{ $rank->id }}"
                                                       {{ $oldEligible ? '' : 'disabled' }}>
                                                <span class="input-group-text bg-light text-muted">%</span>
                                            </div>
                                            @error("ranks.{$index}.spot_commission_rate")
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </td>
                                        <td class="text-end pe-3">
                                            <div class="input-group input-group-sm ms-auto" style="max-width: 125px;">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       name="ranks[{{ $index }}][commission_percentage]"
                                                       id="pct-{{ $rank->id }}"
                                                       class="form-control form-control-sm text-end rank-commission-input @error("ranks.{$index}.commission_percentage") is-invalid @enderror"
                                                       value="{{ $oldPct }}"
                                                       placeholder="0.00"
                                                       data-rank-id="{{ $rank->id }}"
                                                       {{ $oldEligible ? '' : 'disabled' }}>
                                                <span class="input-group-text bg-light text-muted">%</span>
                                            </div>
                                            @error("ranks.{$index}.commission_percentage")
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted small">
                                            No agent ranks found in system.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Total Commission Summary Bar -->
                @error('ranks')
                    <div class="alert alert-danger rounded-0 border-0 border-top mb-0 py-2 px-3 small">
                        <i class="bi bi-exclamation-triangle me-1"></i> {{ $message }}
                    </div>
                @enderror
                <div class="card-footer bg-transparent border-top py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-muted">
                        <span id="lblEligibleCount" class="fw-semibold text-dark">0</span> of {{ count($ranks) }} ranks eligible
                        &middot; Spot Yr 1 Total: <span id="lblTotalSpotCommission" class="fw-semibold text-dark font-monospace">0.00%</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small fw-semibold text-muted text-uppercase" id="lblCurrentYearTotalCaption">Total Commission:</span>
                        <span class="badge bg-dark text-white fs-6 font-monospace px-3 py-2" id="badgeTotalCommission">
                            0.00%
                        </span>
                    </div>
                </div>
            </div>

            <!-- Form Action Buttons -->
            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('superadmin.fd-commissions.index') }}" class="btn btn-outline-dark">
                    Cancel
                </a>
                <button type="submit" class="btn btn-dark" id="btnSubmitScheme">
                    <i class="bi bi-check-lg me-1"></i> <span id="btnSubmitText">Save Scheme</span>
                </button>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const depositSchemesData     = @json($schemesJson ?? []);
    const depositTypesConfig     = @json($depositTypesConfig ?? []);
    const schemeSelect           = document.getElementById('deposit_scheme_id');
    const eligibleToggles        = document.querySelectorAll('.rank-eligible-toggle');
    const commissionInputs       = document.querySelectorAll('.rank-commission-input');
    const spotInputs             = document.querySelectorAll('input[id^="spot-"]');
    const badgeTotal             = document.getElementById('badgeTotalCommission');
    const lblCount               = document.getElementById('lblEligibleCount');
    const btnSelectAll           = document.getElementById('btnSelectAll');
    const btnDeselectAll         = document.getElementById('btnDeselectAll');
    const btnSubmitText          = document.getElementById('btnSubmitText');
    const lblFormMode            = document.getElementById('lblFormMode');
    const payoutYearInput        = document.getElementById('payoutYearInput');
    const yearsDataInput         = document.getElementById('yearsDataInput');
    const yearTabList            = document.getElementById('yearTabList');
    const badgeYearCount         = document.getElementById('badgeYearCount');
    const badgeEditingYear       = document.getElementById('badgeEditingYear');
    const lblAllYearsTotal       = document.getElementById('lblAllYearsTotal');
    const lblTotalSpotCommission = document.getElementById('lblTotalSpotCommission');
    const lblCurrentYearCaption  = document.getElementById('lblCurrentYearTotalCaption');
    const btnAddYear             = document.getElementById('btnAddYear');
    const btnSyncYearsFromTenure = document.getElementById('btnSyncYearsFromTenure');
    const btnCopyYear1ToAll      = document.getElementById('btnCopyYear1ToAll');
    const paymentFreqSelect      = document.getElementById('payment_frequency');
    const collectionFreqSelect   = document.getElementById('collection_frequency');
    const commissionPayoutSelect = document.getElementById('commission_payout_frequency');
    const commissionPayoutHint   = document.getElementById('commissionPayoutHint');
    const interestPayoutSelect   = document.getElementById('interest_payout_frequency');
    const cloneFromInput         = document.getElementById('clone_from_input');
    const schemeForm             = payoutYearInput ? payoutYearInput.closest('form') : null;
    const rankIds                = Array.from(eligibleToggles).map(function (t) {
        return parseInt(t.getAttribute('data-rank-id'), 10);
    });

    let yearsState = {};
    let currentYear = 1;

    function getTenureInYears() {
        const ten  = Math.max(1, parseInt(tenureInput ? tenureInput.value : 1, 10) || 1);
        const unit = ((tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS') || 'MONTHS').toUpperCase();
        if (unit === 'YEARS') return Math.min(50, ten);
        if (unit === 'MONTHS') return Math.min(50, Math.max(1, Math.floor(ten / 12)));
        if (unit === 'DAYS') return Math.min(50, Math.max(1, Math.floor(ten / 365)));
        return 1;
    }

    function makeBlankRows(templateRows) {
        const tMap = {};
        if (Array.isArray(templateRows)) {
            templateRows.forEach(function (r) {
                tMap[String(r.rank_id)] = r;
            });
        }
        return rankIds.map(function (rid) {
            const tmpl = tMap[String(rid)];
            const rawPct = tmpl ? (tmpl.commission_percentage !== undefined ? tmpl.commission_percentage : tmpl.pct) : '';
            const rawSpot = tmpl ? (tmpl.spot_commission_rate !== undefined ? tmpl.spot_commission_rate : tmpl.spot_pct) : '';
            const numReg = parseFloat(rawPct) || 0;
            const numSpot = parseFloat(rawSpot) || 0;
            const effectivePct = numReg > 0 ? numReg : numSpot;
            const rawEligible = tmpl ? (tmpl.is_eligible !== undefined ? tmpl.is_eligible : tmpl.eligible) : true;
            return {
                rank_id: rid,
                is_eligible: Boolean(rawEligible),
                commission_percentage: effectivePct > 0
                    ? effectivePct.toFixed(2)
                    : ((numReg === 0 && (rawPct === '0' || rawPct === '0.00')) ? '0.00' : ''),
                spot_commission_rate: '0.00',
            };
        });
    }

    function yearHasEnteredRates(rows) {
        if (!Array.isArray(rows)) return false;
        return rows.some(function (r) {
            return (parseFloat(r.commission_percentage) || 0) > 0
                || (parseFloat(r.spot_commission_rate) || 0) > 0
                || !r.is_eligible;
        });
    }

    function readDomRowsIntoYear(yr) {
        const existingMap = {};
        (yearsState[String(yr)] || []).forEach(function (entry) {
            existingMap[String(entry.rank_id)] = entry;
        });

        yearsState[String(yr)] = rankIds.map(function (rid) {
            const toggle    = document.querySelector('.rank-eligible-toggle[data-rank-id="' + rid + '"]');
            const input     = document.getElementById('pct-' + rid);
            const spotInput = document.getElementById('spot-' + rid);
            const prev      = existingMap[String(rid)] || {};

            let spotVal = (prev.spot_commission_rate !== undefined && prev.spot_commission_rate !== null)
                ? String(prev.spot_commission_rate)
                : '0.00';

            if (parseInt(yr, 10) === 1 && spotInput) {
                spotVal = spotInput.value.trim() !== '' ? spotInput.value.trim() : '0.00';
            }

            return {
                rank_id: rid,
                is_eligible: toggle ? toggle.checked : true,
                commission_percentage: input ? input.value.trim() : '',
                spot_commission_rate: spotVal,
            };
        });
    }

    function saveCurrentYearToState() {
        readDomRowsIntoYear(currentYear);
    }

    function getYearTotal(yr) {
        const yrNum = parseInt(yr, 10) || 1;
        const rows = yearsState[String(yr)] || [];
        let sum = 0;
        rows.forEach(function (r) {
            if (r.is_eligible) {
                const reg = parseFloat(r.commission_percentage) || 0;
                const spot = (yrNum === 1) ? (parseFloat(r.spot_commission_rate) || 0) : 0;
                sum += (reg > 0 ? reg : (yrNum === 1 ? spot : 0));
            }
        });
        return sum;
    }

    function updateSpotAndYearsSummary() {
        let spotTotal = 0;
        const yr1Rows = yearsState['1'] || [];
        yr1Rows.forEach(function (r) {
            if (r.is_eligible) {
                spotTotal += parseFloat(r.spot_commission_rate) || 0;
            }
        });
        if (lblTotalSpotCommission) {
            lblTotalSpotCommission.textContent = spotTotal.toFixed(2) + '%';
        }

        const keys = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
        let allSum = 0;
        keys.forEach(function (k) { allSum += getYearTotal(k); });

        if (badgeYearCount) {
            badgeYearCount.textContent = keys.length + (keys.length === 1 ? ' Year' : ' Years');
        }
        if (lblAllYearsTotal) {
            lblAllYearsTotal.textContent = keys.length > 1
                ? ('Cumulative Pool (' + keys.length + ' yrs): ' + allSum.toFixed(2) + '%')
                : ('Single Year Pool: ' + allSum.toFixed(2) + '%');
        }
    }

    function renderYearTabs() {
        if (!yearTabList) return;
        const keys = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
        yearTabList.innerHTML = '';

        keys.forEach(function (yrKey) {
            const yrNum = parseInt(yrKey, 10);
            const li = document.createElement('li');
            li.className = 'nav-item d-inline-flex align-items-center';

            const group = document.createElement('div');
            group.className = 'btn-group btn-group-sm';

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm ' + (yrNum === currentYear ? 'btn-dark' : 'btn-outline-dark');
            btn.setAttribute('data-year-tab', String(yrNum));
            btn.textContent = 'Year ' + yrNum + ' (' + getYearTotal(yrKey).toFixed(2) + '%)';
            btn.addEventListener('click', function () {
                if (yrNum === currentYear) return;
                saveCurrentYearToState();
                loadYearFromState(yrNum);
            });
            group.appendChild(btn);

            if (yrNum > 1 && keys.length > 1) {
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-sm ' + (yrNum === currentYear ? 'btn-dark' : 'btn-outline-dark') + ' px-1';
                delBtn.title = 'Remove Year ' + yrNum;
                delBtn.setAttribute('aria-label', 'Remove Year ' + yrNum);
                delBtn.innerHTML = '&times;';
                delBtn.addEventListener('click', function () {
                    saveCurrentYearToState();
                    delete yearsState[String(yrNum)];
                    const remaining = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
                    if (currentYear === yrNum) {
                        currentYear = parseInt(remaining[remaining.length - 1] || '1', 10);
                    }
                    loadYearFromState(currentYear);
                });
                group.appendChild(delBtn);
            }

            li.appendChild(group);
            yearTabList.appendChild(li);
        });

        updateSpotAndYearsSummary();
    }

    /* ═══════════ Commission total ════════════════════════════════════ */
    function calculateTotal() {
        let regTotal = 0, spotTotal = 0, effectiveTotal = 0, count = 0;
        const isYr1 = currentYear === 1;
        eligibleToggles.forEach(function (toggle) {
            const rid   = toggle.getAttribute('data-rank-id');
            const input = document.getElementById('pct-' + rid);
            const spotInput = document.getElementById('spot-' + rid);
            const row   = document.getElementById('row-rank-' + rid);
            if (toggle.checked) {
                count++;
                let regVal = 0;
                let spotVal = 0;
                if (input) {
                    input.removeAttribute('disabled');
                    regVal = parseFloat(input.value) || 0;
                    regTotal += regVal;
                }
                if (spotInput) {
                    if (isYr1) {
                        spotInput.removeAttribute('disabled');
                        spotInput.placeholder = '0.00';
                        spotVal = parseFloat(spotInput.value) || 0;
                        spotTotal += spotVal;
                    } else {
                        spotInput.setAttribute('disabled', 'disabled');
                        spotInput.placeholder = 'Yr 1 only';
                    }
                }
                effectiveTotal += (regVal > 0 ? regVal : (isYr1 ? spotVal : 0));
                if (row) row.classList.remove('text-muted', 'bg-light');
            } else {
                if (input) input.setAttribute('disabled', 'disabled');
                if (spotInput) spotInput.setAttribute('disabled', 'disabled');
                if (row)   row.classList.add('text-muted', 'bg-light');
            }
        });

        badgeTotal.textContent = effectiveTotal.toFixed(2) + '%';
        lblCount.textContent   = count;
        badgeTotal.className   = (effectiveTotal > 100 || regTotal > 100 || (isYr1 && spotTotal > 100))
            ? 'badge bg-danger text-white fs-6 font-monospace px-3 py-2'
            : 'badge bg-dark text-white fs-6 font-monospace px-3 py-2';

        saveCurrentYearToState();
        renderYearTabs();
    }

    function loadYearFromState(yr) {
        currentYear = parseInt(yr, 10) || 1;
        if (!yearsState[String(currentYear)]) {
            yearsState[String(currentYear)] = makeBlankRows();
        }
        const entries = yearsState[String(currentYear)];
        const entryMap = {};
        entries.forEach(function (e) { entryMap[String(e.rank_id)] = e; });

        eligibleToggles.forEach(function (toggle) {
            const rid = toggle.getAttribute('data-rank-id');
            const input = document.getElementById('pct-' + rid);
            const spotInput = document.getElementById('spot-' + rid);
            const e = entryMap[String(rid)];
            if (e) {
                toggle.checked = Boolean(e.is_eligible);
                if (input) {
                    input.value = (e.commission_percentage !== null && e.commission_percentage !== undefined && e.commission_percentage !== '')
                        ? e.commission_percentage
                        : '';
                }
                if (spotInput) {
                    if (currentYear === 1) {
                        const spVal = (e.spot_commission_rate !== null && e.spot_commission_rate !== undefined && e.spot_commission_rate !== '')
                            ? parseFloat(e.spot_commission_rate).toFixed(2)
                            : '0.00';
                        spotInput.value = spVal;
                    } else {
                        spotInput.value = '';
                    }
                }
            }
        });

        if (badgeEditingYear) {
            badgeEditingYear.textContent = 'Year ' + currentYear;
        }
        if (lblCurrentYearCaption) {
            lblCurrentYearCaption.textContent = 'Year ' + currentYear + ' Effective Pool:';
        }
        calculateTotal();
    }

    function syncYearsWithTenure(preserveNonEmpty) {
        saveCurrentYearToState();
        const targetYears = getTenureInYears();
        for (let y = 1; y <= targetYears; y++) {
            if (!yearsState[String(y)]) {
                yearsState[String(y)] = makeBlankRows();
            }
        }
        Object.keys(yearsState).forEach(function (k) {
            const yrNum = parseInt(k, 10);
            if (yrNum > targetYears && (!preserveNonEmpty || !yearHasEnteredRates(yearsState[k]))) {
                delete yearsState[k];
            }
        });
        if (!yearsState[String(currentYear)]) {
            const remaining = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
            currentYear = parseInt(remaining[remaining.length - 1] || '1', 10);
            loadYearFromState(currentYear);
            return;
        }
        renderYearTabs();
    }

    function updateCommissionPayoutHint() {
        if (!commissionPayoutSelect || !commissionPayoutHint) return;
        const val = commissionPayoutSelect.value;
        const hints = {
            'one_time': 'Paid once for the exact deposit tenure year (plus Year 1 Spot if configured).',
            'yearly': 'Paid yearly across each configured payout year (Year 1..N).',
            'half_yearly': 'Each configured payout year is split into 2 half-yearly installments.',
            'quarterly': 'Each configured payout year is split into 4 quarterly installments.',
            'monthly': 'Each configured payout year is split into 12 monthly installments.',
            'weekly': 'Paid weekly across the deposit collection cycle.',
            'daily': 'Paid daily / per collection across the deposit cycle.'
        };
        commissionPayoutHint.textContent = hints[val] || 'Controls how agent commissions are paid.';
    }

    /* ═══════════ Code auto-generation ════════════════════════════════ */
    const actionModeContainer = document.getElementById('actionModeContainer');
    const actionModeInputEl   = document.getElementById('action_mode');
    const isDoubleCheckbox    = document.getElementById('is_double');
    const btnAutoGenCode      = document.getElementById('btnAutoGenCode');
    const nameInput           = document.getElementById('name');
    const codeInput           = document.getElementById('code');
    const typeSelect          = document.getElementById('scheme_type');
    const tenureInput         = document.getElementById('tenure');
    const tenureUnitSelect    = document.getElementById('tenure_unit');
    let isClone               = @json($isClone ?? false);

    function getExistingCodes() {
        return Object.values(depositSchemesData).map(function (s) { return (s.code || '').toUpperCase().trim(); });
    }

    function extractAbbr(name, depositType) {
        if (!name) return '';
        let clean = name.trim();
        clean = clean.replace(/\(\s*\d+\s*(?:years?|yrs?|months?|mos?|days?|y|m|d)\s*\)/gi, '');
        clean = clean.replace(/\b\d+\s*(?:years?|yrs?|months?|mos?|days?|y|m|d)\b/gi, '');
        const dt = (depositType || 'FD').toUpperCase().trim();
        if (dt === 'FD') clean = clean.replace(/^(fixed\s*deposit|fd)\b\s*/i, '');
        else if (dt === 'RD') clean = clean.replace(/^(recurring\s*deposit|rd)\b\s*/i, '');
        else if (dt === 'DD') clean = clean.replace(/^(daily\s*deposit|dd|pigmy)\b\s*/i, '');
        else if (dt === 'MIS') clean = clean.replace(/^(monthly\s*income\s*scheme|mis)\b\s*/i, '');
        else if (dt === 'KISAN') clean = clean.replace(/^(kisan\s*suraksha\s*plan|kisan|ksp)\b\s*/i, '');
        clean = clean.replace(/[^a-zA-Z0-9\s]/g, ' ').trim();
        if (!clean) return '';
        let words = clean.split(/\s+/).filter(Boolean);
        if (!words.length) return '';
        if (words.length > 2) {
            const stopWords = ['AND', 'OF', 'FOR', 'THE', 'IN', 'ON', 'AT', 'TO', 'A', 'AN', 'WITH'];
            const filtered = words.filter(w => !stopWords.includes(w.toUpperCase()));
            if (filtered.length > 0) words = filtered;
        }
        if (words.length >= 2) return words.map(w => w.charAt(0).toUpperCase()).join('');
        const single = words[0];
        if (single.length <= 2) return single.toUpperCase();
        if (single === single.toUpperCase() && single.length <= 4) return single;
        const first = single.charAt(0).toUpperCase();
        const m = single.substring(1).match(/[bcdfghjklmnpqrstvwxyz]/i);
        return m ? (first + m[0].toUpperCase()) : single.substring(0, 2).toUpperCase();
    }

    function updatePayoutYear() {
        const tenureInYears = getTenureInYears();
        if (payoutYearInput) payoutYearInput.value = tenureInYears;
    }

    const interestRateInput = document.getElementById('interest_rate');
    const seniorExtraInput  = document.getElementById('senior_citizen_extra_rate');
    const seniorTotalEl     = document.getElementById('seniorTotalRatePreview');

    function syncDoubleInterestState() {
        const isDbl = Boolean(isDoubleCheckbox && isDoubleCheckbox.checked);
        if (interestRateInput) {
            if (isDbl) {
                if ((parseFloat(interestRateInput.value || 0) || 0) > 0) {
                    interestRateInput.dataset.prevRate = interestRateInput.value;
                }
                interestRateInput.value = '0.00';
                interestRateInput.readOnly = true;
            } else {
                interestRateInput.readOnly = false;
                if ((parseFloat(interestRateInput.value || 0) || 0) === 0 && interestRateInput.dataset.prevRate) {
                    interestRateInput.value = interestRateInput.dataset.prevRate;
                }
            }
        }
        updateSeniorRatePreview(isDbl);
    }

    function updateSeniorRatePreview(isDoubleScheme = null) {
        if (!seniorTotalEl) return;
        const isDbl = isDoubleScheme !== null ? Boolean(isDoubleScheme) : Boolean(isDoubleCheckbox && isDoubleCheckbox.checked);
        const baseRate = parseFloat(interestRateInput ? interestRateInput.value : 0) || 0;
        const seniorExtra = parseFloat(seniorExtraInput ? seniorExtraInput.value : 0) || 0;
        if (isDbl) {
            seniorTotalEl.innerHTML = 'Double Feature <span class="text-muted fw-normal small">(2&times; at maturity)</span>';
            return;
        }
        const total = baseRate + seniorExtra;
        seniorTotalEl.innerHTML = `${total.toFixed(2)}% p.a. <span class="text-muted fw-normal small">(${baseRate.toFixed(2)}% + ${seniorExtra.toFixed(2)}%)</span>`;
    }

    if (isDoubleCheckbox) {
        isDoubleCheckbox.addEventListener('change', syncDoubleInterestState);
        syncDoubleInterestState();
    }
    if (interestRateInput) {
        interestRateInput.addEventListener('input', function () { updateSeniorRatePreview(); });
    }
    if (seniorExtraInput) {
        seniorExtraInput.addEventListener('input', function () { updateSeniorRatePreview(); });
    }

    function generateUniqueCode() {
        const type = ((typeSelect ? typeSelect.value : 'FD') || 'FD').toUpperCase().trim();
        const ten  = Math.max(1, parseInt(tenureInput ? tenureInput.value : 1) || 1);
        const unit = ((tenureUnitSelect ? tenureUnitSelect.value : 'YEARS') || 'YEARS').toUpperCase();
        let suf = 'M';
        if (unit === 'YEARS' || unit === 'YEAR' || unit === 'Y') suf = 'Y';
        else if (unit === 'DAYS' || unit === 'DAY' || unit === 'D') suf = 'D';

        const abbr = extractAbbr(nameInput ? nameInput.value : '', type);
        const base = (type + abbr + ten + suf).toUpperCase().substring(0, 30);
        const existing = getExistingCodes();
        let final = base, c = 1;
        const val = schemeSelect ? schemeSelect.value : null;
        if (val && depositSchemesData[val] && !isClone) {
            const originalCode = depositSchemesData[val].code || '';
            if (codeInput) {
                codeInput.value = originalCode;
                codeInput.dataset.autoGenerated = 'false';
            }
            return originalCode;
        }

        while (existing.includes(final)) { 
            const suffix = '-' + (c++);
            const pLen = Math.max(1, 30 - suffix.length);
            final = base.substring(0, pLen) + suffix;
        }
        if (codeInput) { 
            codeInput.value = final; 
            codeInput.dataset.autoGenerated = 'true'; 
        }
        return final;
    }

    if (btnAutoGenCode) {
        btnAutoGenCode.addEventListener('click', function () {
            generateUniqueCode();
            if (codeInput) {
                codeInput.classList.add('border-primary');
                setTimeout(function () { codeInput.classList.remove('border-primary'); }, 600);
            }
        });
    }
    if (codeInput) { codeInput.addEventListener('input', function () { this.dataset.autoGenerated = 'false'; }); }

    function syncCollectionFromPayment() {
        if (!paymentFreqSelect || !collectionFreqSelect) return;
        const upperVal = (paymentFreqSelect.value || '').toUpperCase();
        if (upperVal && collectionFreqSelect.querySelector('option[value="' + upperVal + '"]')) {
            collectionFreqSelect.value = upperVal;
        }
    }

    function syncPaymentFromCollection() {
        if (!paymentFreqSelect || !collectionFreqSelect) return;
        const lowerVal = (collectionFreqSelect.value || '').toLowerCase();
        if (lowerVal && paymentFreqSelect.querySelector('option[value="' + lowerVal + '"]')) {
            paymentFreqSelect.value = lowerVal;
        }
    }

    function applyDepositTypeDefaults(typeCode) {
        const code = (typeCode || '').toUpperCase().trim();
        const cfg = depositTypesConfig[code];
        if (!cfg) return;

        if (paymentFreqSelect && cfg.payment_frequency && paymentFreqSelect.querySelector('option[value="' + cfg.payment_frequency + '"]')) {
            paymentFreqSelect.value = cfg.payment_frequency;
            syncCollectionFromPayment();
        }
        if (commissionPayoutSelect) {
            const targetCp = cfg.commission_duration || cfg.payment_frequency;
            if (targetCp && commissionPayoutSelect.querySelector('option[value="' + targetCp + '"]')) {
                commissionPayoutSelect.value = targetCp;
                updateCommissionPayoutHint();
            }
        }
        if (interestPayoutSelect && cfg.payout_frequency && interestPayoutSelect.querySelector('option[value="' + cfg.payout_frequency + '"]')) {
            interestPayoutSelect.value = cfg.payout_frequency;
        }
        if (isDoubleCheckbox) {
            const shouldDouble = cfg.code === 'DOUBLE' || cfg.calculation_type === 'DOUBLE_MATURITY';
            isDoubleCheckbox.checked = shouldDouble;
            syncDoubleInterestState();
        }
    }

    if (paymentFreqSelect) {
        paymentFreqSelect.addEventListener('change', syncCollectionFromPayment);
    }
    if (collectionFreqSelect) {
        collectionFreqSelect.addEventListener('change', syncPaymentFromCollection);
    }

    if (nameInput) {
        nameInput.addEventListener('input', function () {
            const val = this.value.trim(); if (!val) return;
            const upper = val.toUpperCase();
            const selScheme = schemeSelect ? schemeSelect.value : null;
            let detectedType = null;
            if (typeSelect) {
                if ((upper.includes('KISAN') || /\bKSP\d*[YMD]?\b/.test(upper)) && typeSelect.querySelector('option[value="KISAN"]')) detectedType = 'KISAN';
                else if (upper.includes('DOUBLE') && typeSelect.querySelector('option[value="DOUBLE"]')) detectedType = 'DOUBLE';
                else if (upper.includes('RECUR') || /\bRD\b/.test(upper)) detectedType = 'RD';
                else if (upper.includes('DAIL') || upper.includes('PIGMY') || /\bDD\b/.test(upper)) detectedType = 'DD';
                else if (upper.includes('MONTHLY INCOME') || upper.includes('MONTHLY RETURN') || /\b(MIS|MRP)\b/.test(upper)) detectedType = 'MIS';
                else if (upper.includes('FIXED') || /\bFD\b/.test(upper)) detectedType = 'FD';

                if (detectedType && typeSelect.value !== detectedType) {
                    typeSelect.value = detectedType;
                    if (!selScheme || isClone) {
                        applyDepositTypeDefaults(detectedType);
                    }
                }
            }
            const ym = val.match(/(\d+)\s*(?:year|yr|y)\b/i);
            const mm = val.match(/(\d+)\s*(?:month|mo|m)\b/i);
            const dm = val.match(/(\d+)\s*(?:day|d)\b/i);
            if (ym && tenureInput && tenureUnitSelect) { tenureInput.value = ym[1]; tenureUnitSelect.value = 'YEARS'; }
            else if (mm && tenureInput && tenureUnitSelect) { tenureInput.value = mm[1]; tenureUnitSelect.value = 'MONTHS'; }
            else if (dm && tenureInput && tenureUnitSelect) { tenureInput.value = dm[1]; tenureUnitSelect.value = 'DAYS'; }
            updatePayoutYear();
            syncYearsWithTenure(true);
            if ((!selScheme || isClone) && codeInput && (!codeInput.value || codeInput.dataset.autoGenerated === 'true')) generateUniqueCode();
            if ((!selScheme || isClone) && promoTargetInput && (!promoTargetInput.value || promoTargetInput.dataset.autoFilled === 'true')) {
                const sug = getSuggestedPromoTarget(typeSelect ? typeSelect.value : 'FD', tenureInput ? tenureInput.value : 12, tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS');
                if (sug) { promoTargetInput.value = sug; promoTargetInput.dataset.autoFilled = 'true'; }
            }
        });
    }

    if (tenureInput) {
        tenureInput.addEventListener('input', function () {
            updatePayoutYear();
            syncYearsWithTenure(true);
            const selScheme = schemeSelect ? schemeSelect.value : null;
            if ((!selScheme || isClone) && codeInput && (!codeInput.value || codeInput.dataset.autoGenerated === 'true')) generateUniqueCode();
            if ((!selScheme || isClone) && promoTargetInput && (!promoTargetInput.value || promoTargetInput.dataset.autoFilled === 'true')) {
                const sug = getSuggestedPromoTarget(typeSelect ? typeSelect.value : 'FD', tenureInput.value, tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS');
                if (sug) { promoTargetInput.value = sug; promoTargetInput.dataset.autoFilled = 'true'; }
            }
        });
    }
    if (tenureUnitSelect) {
        tenureUnitSelect.addEventListener('change', function () {
            updatePayoutYear();
            syncYearsWithTenure(true);
            const selScheme = schemeSelect ? schemeSelect.value : null;
            if ((!selScheme || isClone) && codeInput && (!codeInput.value || codeInput.dataset.autoGenerated === 'true')) generateUniqueCode();
            if ((!selScheme || isClone) && promoTargetInput && (!promoTargetInput.value || promoTargetInput.dataset.autoFilled === 'true')) {
                const sug = getSuggestedPromoTarget(typeSelect ? typeSelect.value : 'FD', tenureInput ? tenureInput.value : 12, tenureUnitSelect.value);
                if (sug) { promoTargetInput.value = sug; promoTargetInput.dataset.autoFilled = 'true'; }
            }
        });
    }
    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            const selScheme = schemeSelect ? schemeSelect.value : null;
            if (!selScheme || isClone) {
                applyDepositTypeDefaults(typeSelect.value);
            }
            if ((!selScheme || isClone) && codeInput && (!codeInput.value || codeInput.dataset.autoGenerated === 'true')) generateUniqueCode();
            if ((!selScheme || isClone) && promoTargetInput && (!promoTargetInput.value || promoTargetInput.dataset.autoFilled === 'true')) {
                const sug = getSuggestedPromoTarget(typeSelect.value, tenureInput ? tenureInput.value : 12, tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS');
                if (sug) { promoTargetInput.value = sug; promoTargetInput.dataset.autoFilled = 'true'; }
            }
        });
    }

    /* ═══════════ Promotion Target Auto-Suggest ══════════════════════ */
    function getSuggestedPromoTarget(schemeType, tenure, tenureUnit) {
        const t = parseInt(tenure, 10) || 0;
        const u = (tenureUnit || 'MONTHS').toUpperCase();
        let years = 0;
        if (u === 'YEARS' || u === 'YEAR' || u === 'Y') {
            years = t;
        } else if (u === 'MONTHS' || u === 'MONTH' || u === 'M') {
            years = Math.floor(t / 12);
        } else if (u === 'DAYS' || u === 'DAY' || u === 'D') {
            years = Math.floor(t / 365);
        }
        const st = (schemeType || 'FD').toUpperCase();
        if (st.includes('DD') || st.includes('DAILY') || st.includes('PIGMY')) {
            if (years === 1) return '20.00';
            if (years === 2) return '40.00';
            if (years === 3) return '50.00';
        } else if (st.includes('RD') || st.includes('RECUR')) {
            if (years === 1) return '20.00';
            if (years === 2) return '30.00';
            if (years === 3) return '40.00';
            if (years === 5 || years === 6) return '80.00';
            if (years === 7) return '90.00';
        } else {
            if (years === 1) return '20.00';
            if (years === 2) return '30.00';
            if (years === 3) return '40.00';
            if (years === 5 || years === 6) return '80.00';
        }
        return '';
    }

    const btnAutoSuggestPromo = document.getElementById('btnAutoSuggestPromoTarget');
    const promoTargetInput = document.getElementById('promotion_target_percentage');

    if (btnAutoSuggestPromo && promoTargetInput) {
        btnAutoSuggestPromo.addEventListener('click', function () {
            const st = typeSelect ? typeSelect.value : 'FD';
            const t = tenureInput ? tenureInput.value : 12;
            const u = tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS';
            const suggested = getSuggestedPromoTarget(st, t, u);
            if (suggested) {
                promoTargetInput.value = suggested;
                promoTargetInput.dataset.autoFilled = 'true';
                promoTargetInput.classList.add('border-primary');
                setTimeout(function () { promoTargetInput.classList.remove('border-primary'); }, 600);
            }
        });
    }

    if (promoTargetInput) {
        promoTargetInput.addEventListener('input', function () {
            this.dataset.autoFilled = 'false';
        });
    }

    /* ═══════════ Action mode UI ══════════════════════════════════════ */
    function syncActionModeUI() {
        const val = schemeSelect ? schemeSelect.value : null;
        const hasScheme = Boolean(val && depositSchemesData[val]);
        const isUpdate = (hasScheme && !isClone);
        const icon = document.getElementById('btnSubmitScheme')?.querySelector('i');
        const actionModeInput = document.getElementById('action_mode');
        const actionModeRow = document.getElementById('actionModeRow');
        const actionModeIcon = document.getElementById('actionModeIcon');
        const actionModeBannerText = document.getElementById('actionModeBannerText');
        const actionModeSubText = document.getElementById('actionModeSubText');
        const selBadge = document.getElementById('selectedSchemeNameBadge');

        if (isUpdate) {
            if (actionModeInput) actionModeInput.value = 'update_existing';
            if (cloneFromInput) {
                cloneFromInput.value = '';
                cloneFromInput.disabled = true;
            }
            lblFormMode.textContent = 'Configure Scheme Commissions';
            lblFormMode.className   = 'badge bg-success-subtle text-success small';
            if (btnSubmitText) btnSubmitText.textContent = 'Save Commission Configuration';
            if (icon) icon.className = 'bi bi-check-lg me-1';
            if (actionModeContainer) actionModeContainer.style.display = 'block';
            if (actionModeRow) actionModeRow.className = 'd-flex align-items-center justify-content-between text-success';
            if (actionModeIcon) actionModeIcon.className = 'bi bi-shield-check me-1';
            if (actionModeBannerText) actionModeBannerText.textContent = 'Configuring rank commissions for:';
            if (actionModeSubText) actionModeSubText.textContent = 'Commissions will be saved against this scheme ID. No duplicate scheme will be created.';
            if (selBadge) selBadge.textContent = depositSchemesData[val].name + ' (' + depositSchemesData[val].code + ')';
        } else if (hasScheme && isClone) {
            if (actionModeInput) actionModeInput.value = 'create_new';
            if (cloneFromInput) {
                cloneFromInput.value = val;
                cloneFromInput.disabled = false;
            }
            lblFormMode.textContent = 'Clone Scheme';
            lblFormMode.className   = 'badge bg-info-subtle text-info-emphasis small';
            if (btnSubmitText) btnSubmitText.textContent = 'Create Cloned Scheme';
            if (icon) icon.className = 'bi bi-copy me-1';
            if (actionModeContainer) actionModeContainer.style.display = 'block';
            if (actionModeRow) actionModeRow.className = 'd-flex align-items-center justify-content-between text-primary';
            if (actionModeIcon) actionModeIcon.className = 'bi bi-copy me-1';
            if (actionModeBannerText) actionModeBannerText.textContent = 'Cloning specifications & commissions from:';
            if (actionModeSubText) actionModeSubText.textContent = 'A brand-new scheme will be created with its own unique code.';
            if (selBadge) selBadge.textContent = depositSchemesData[val].name + ' (' + depositSchemesData[val].code + ')';
        } else {
            if (actionModeInput) actionModeInput.value = 'create_new';
            if (cloneFromInput) {
                cloneFromInput.value = '';
                cloneFromInput.disabled = true;
            }
            lblFormMode.textContent = 'New Scheme';
            lblFormMode.className   = 'badge bg-primary-subtle text-primary small';
            if (btnSubmitText) btnSubmitText.textContent = 'Create Scheme';
            if (icon) icon.className = 'bi bi-plus-lg me-1';
            if (actionModeContainer) actionModeContainer.style.display = 'none';
        }
    }

    function updateSchemeSelectorSummaryUI(scheme) {
        const alertTitle  = document.getElementById('schemeAlertTitle');
        const alertDesc   = document.getElementById('schemeAlertDesc');
        const alertBadges = document.getElementById('schemeAlertBadges');
        const badgeCode   = document.getElementById('badgeSchemeCode');
        const badgeType   = document.getElementById('badgeSchemeType');
        const badgeInterest = document.getElementById('badgeSchemeInterest');
        const badgeSeniorInterest = document.getElementById('badgeSchemeSeniorInterest');
        const badgeTenure = document.getElementById('badgeSchemeTenure');
        const badgeStatus = document.getElementById('badgeSchemeStatus');

        if (!scheme) {
            if (alertTitle) alertTitle.textContent = 'Dynamic Scheme Creator';
            if (alertDesc) alertDesc.textContent = 'Configure single-year or multi-year commission tiers (Year 1, Year 2, ...) and agent payout frequency for this scheme.';
            if (alertBadges) {
                alertBadges.classList.add('d-none');
                alertBadges.classList.remove('d-flex');
            }
            if (badgeSeniorInterest) badgeSeniorInterest.classList.add('d-none');
            if (codeInput) codeInput.readOnly = false;
            syncActionModeUI();
            return;
        }

        const baseRateVal = parseFloat(scheme.interest_rate || 0);
        const seniorExtraVal = parseFloat(scheme.senior_citizen_extra_rate || 0);
        const seniorTotalVal = baseRateVal + seniorExtraVal;

        if (alertTitle) alertTitle.textContent = scheme.name;
        if (alertDesc) {
            alertDesc.textContent = isClone
                ? 'Cloned specs & rates from template. Customize and create as a new scheme.'
                : 'Prefilled specs from template. Configure and save commissions for this scheme.';
        }
        if (alertBadges) {
            alertBadges.classList.remove('d-none');
            alertBadges.classList.add('d-flex');
        }
        if (badgeCode) badgeCode.textContent = scheme.code;
        if (badgeType) badgeType.textContent = scheme.scheme_type;
        if (badgeInterest) badgeInterest.textContent = scheme.is_double ? 'Double (2x)' : (baseRateVal.toFixed(2) + '% Base');
        if (badgeSeniorInterest) {
            if (!scheme.is_double && seniorExtraVal > 0) {
                badgeSeniorInterest.textContent = 'Senior: ' + seniorTotalVal.toFixed(2) + '% (+' + seniorExtraVal.toFixed(2) + '%)';
                badgeSeniorInterest.classList.remove('d-none');
            } else {
                badgeSeniorInterest.classList.add('d-none');
            }
        }
        if (badgeTenure) badgeTenure.textContent = scheme.tenure + ' ' + scheme.tenure_unit;
        if (badgeStatus) badgeStatus.textContent = scheme.status;
        if (codeInput) codeInput.readOnly = !isClone;
        syncActionModeUI();
    }

    function buildYearEntriesFromScheme(commRows, ruleRows) {
        const rcMap = {};
        (commRows || []).forEach(function (rc) { rcMap[String(rc.rank_id)] = rc; });
        const srMap = {};
        (ruleRows || []).forEach(function (sr) { srMap[String(sr.rank_id)] = sr; });

        return rankIds.map(function (rid) {
            const rc = rcMap[String(rid)];
            const sr = srMap[String(rid)];
            let eligible = true;
            let pct = '';
            let spot = '0.00';

            if (sr) {
                eligible = rc ? Boolean(rc.is_eligible) : Boolean(sr.is_eligible);
                if (sr.regular_commission_rate !== null && sr.regular_commission_rate !== undefined) {
                    pct = parseFloat(sr.regular_commission_rate).toFixed(2);
                } else if (rc && rc.commission_percentage !== null && rc.commission_percentage !== undefined) {
                    pct = parseFloat(rc.commission_percentage).toFixed(2);
                }
                if (sr.spot_commission_rate !== null && sr.spot_commission_rate !== undefined) {
                    spot = parseFloat(sr.spot_commission_rate).toFixed(2);
                }
            } else if (rc) {
                eligible = Boolean(rc.is_eligible);
                pct = rc.commission_percentage !== null && rc.commission_percentage !== undefined
                    ? parseFloat(rc.commission_percentage).toFixed(2)
                    : '';
            }

            return {
                rank_id: rid,
                is_eligible: eligible,
                commission_percentage: pct,
                spot_commission_rate: spot,
            };
        });
    }

    /* ═══════════ Scheme selector ════════════════════════════════════ */
    function onSchemeSelectionChange() {
        const val = schemeSelect.value;

        if (val && val !== 'NEW' && depositSchemesData[val]) {
            const scheme = depositSchemesData[val];
            const nameEl = document.getElementById('name');
            if (nameEl) nameEl.value = isClone ? scheme.name + ' (New Variant)' : (scheme.name || '');
            if (typeSelect) typeSelect.value = (scheme.scheme_type || 'FD').toUpperCase();
            if (paymentFreqSelect) paymentFreqSelect.value = (scheme.payment_frequency || 'one_time').toLowerCase();
            if (collectionFreqSelect) collectionFreqSelect.value = (scheme.collection_frequency || 'ONE_TIME').toUpperCase();
            if (commissionPayoutSelect) commissionPayoutSelect.value = (scheme.commission_payout_frequency || scheme.payment_frequency || 'one_time').toLowerCase();
            if (interestPayoutSelect) interestPayoutSelect.value = (scheme.interest_payout_frequency || 'AT_MATURITY').toUpperCase();
            if (isDoubleCheckbox) isDoubleCheckbox.checked = Boolean(scheme.is_double);
            if (interestRateInput) {
                interestRateInput.dataset.prevRate = (!scheme.is_double && scheme.interest_rate !== null)
                    ? parseFloat(scheme.interest_rate).toFixed(2)
                    : '';
                interestRateInput.value = scheme.is_double
                    ? '0.00'
                    : (scheme.interest_rate !== null ? parseFloat(scheme.interest_rate).toFixed(2) : '');
            }
            if (isDoubleCheckbox) syncDoubleInterestState();
            if (seniorExtraInput) {
                seniorExtraInput.value = (scheme.senior_citizen_extra_rate !== null && scheme.senior_citizen_extra_rate !== undefined)
                    ? parseFloat(scheme.senior_citizen_extra_rate).toFixed(2)
                    : '0.00';
            }
            if (tenureInput) tenureInput.value = scheme.tenure || 12;
            if (tenureUnitSelect) tenureUnitSelect.value = scheme.tenure_unit || 'MONTHS';
            if (document.getElementById('min_amount')) {
                document.getElementById('min_amount').value = (scheme.min_amount !== null && scheme.min_amount !== undefined) ? scheme.min_amount : '';
            }
            if (document.getElementById('max_amount')) {
                document.getElementById('max_amount').value = (scheme.max_amount !== null && scheme.max_amount !== undefined) ? scheme.max_amount : '';
            }
            if (document.getElementById('status')) document.getElementById('status').value = (scheme.status || 'ACTIVE').toUpperCase();
            if (document.getElementById('description')) document.getElementById('description').value = scheme.description || '';
            if (promoTargetInput) {
                promoTargetInput.value = (scheme.promotion_target_percentage !== null && scheme.promotion_target_percentage !== undefined)
                    ? parseFloat(scheme.promotion_target_percentage).toFixed(2)
                    : '';
                promoTargetInput.dataset.autoFilled = 'false';
            }
            if (document.getElementById('notes')) {
                document.getElementById('notes').value = isClone
                    ? ('Cloned from ' + scheme.name + ' (' + scheme.code + ').')
                    : 'Configured rank commissions for scheme.';
            }

            if (!isClone) {
                if (codeInput) {
                    codeInput.value = scheme.code || '';
                    codeInput.dataset.autoGenerated = 'false';
                }
            } else {
                generateUniqueCode();
            }

            updateSeniorRatePreview(Boolean(scheme.is_double));
            updateSchemeSelectorSummaryUI(scheme);

            const byYearComm  = scheme.rank_commissions_by_year || {};
            const byYearRules = scheme.scheme_rules_by_year || {};
            const yrKeySet = new Set(
                Object.keys(byYearComm).concat(Object.keys(byYearRules)).map(String)
            );
            const sortedSchemeYears = Array.from(yrKeySet).sort(function (a, b) { return Number(a) - Number(b); });

            yearsState = {};
            if (sortedSchemeYears.length > 0) {
                sortedSchemeYears.forEach(function (yrKey) {
                    yearsState[yrKey] = buildYearEntriesFromScheme(byYearComm[yrKey] || [], byYearRules[yrKey] || []);
                });
                currentYear = parseInt(sortedSchemeYears[0], 10) || 1;
            } else {
                yearsState['1'] = buildYearEntriesFromScheme(
                    scheme.rank_commissions || [],
                    byYearRules['1'] || byYearRules[1] || []
                );
                currentYear = 1;
            }

            updatePayoutYear();
            updateCommissionPayoutHint();
            loadYearFromState(currentYear);
            return;
        } else if (val === 'NEW') {
            window.location.href = "{{ route('admin.deposit-schemes.create') }}";
            return;
        } else {
            if (isDoubleCheckbox) {
                isDoubleCheckbox.checked = false;
                syncDoubleInterestState();
            }
            updateSchemeSelectorSummaryUI(null);
            if (codeInput && !codeInput.value) {
                generateUniqueCode();
            }
            if (seniorExtraInput && !seniorExtraInput.value) seniorExtraInput.value = '0.00';
            if (paymentFreqSelect) paymentFreqSelect.value = 'one_time';
            if (collectionFreqSelect) collectionFreqSelect.value = 'ONE_TIME';
            if (commissionPayoutSelect) commissionPayoutSelect.value = 'one_time';
            if (interestPayoutSelect) interestPayoutSelect.value = 'AT_MATURITY';
            document.querySelectorAll('input[id^="spot-"]').forEach(function(el) { el.value = ''; });
            yearsState = { '1': makeBlankRows() };
            updateSeniorRatePreview(false);
            updatePayoutYear();
            updateCommissionPayoutHint();
            syncYearsWithTenure(false);
            loadYearFromState(1);
            return;
        }
    }

    if (schemeSelect) {
        schemeSelect.addEventListener('change', function () {
            isClone = false;
            if (cloneFromInput) {
                cloneFromInput.value = '';
                cloneFromInput.disabled = true;
            }
            onSchemeSelectionChange();
        });
    }
    if (commissionPayoutSelect) { commissionPayoutSelect.addEventListener('change', updateCommissionPayoutHint); }

    eligibleToggles.forEach(function (t) { t.addEventListener('change', calculateTotal); });
    commissionInputs.forEach(function (i) { i.addEventListener('input',  calculateTotal); });
    spotInputs.forEach(function (s) { s.addEventListener('input', calculateTotal); });

    if (btnSelectAll)   { btnSelectAll.addEventListener('click',   function () { eligibleToggles.forEach(function (t) { t.checked = true;  }); calculateTotal(); }); }
    if (btnDeselectAll) { btnDeselectAll.addEventListener('click', function () { eligibleToggles.forEach(function (t) { t.checked = false; }); calculateTotal(); }); }

    if (btnAddYear) {
        btnAddYear.addEventListener('click', function () {
            saveCurrentYearToState();
            const keys = Object.keys(yearsState).map(Number).filter(Boolean);
            const nextYr = (keys.length ? Math.max.apply(null, keys) : 0) + 1;
            yearsState[String(nextYr)] = makeBlankRows();
            loadYearFromState(nextYr);
        });
    }

    if (btnSyncYearsFromTenure) {
        btnSyncYearsFromTenure.addEventListener('click', function () {
            updatePayoutYear();
            syncYearsWithTenure(false);
        });
    }

    if (btnCopyYear1ToAll) {
        btnCopyYear1ToAll.addEventListener('click', function () {
            saveCurrentYearToState();
            const yr1Rows = yearsState['1'] || makeBlankRows();
            const keys = Object.keys(yearsState);

            if (keys.length <= 1) {
                const targetYears = Math.max(2, getTenureInYears());
                for (let y = 2; y <= targetYears; y++) {
                    yearsState[String(y)] = makeBlankRows(yr1Rows);
                }
            } else {
                keys.forEach(function (k) {
                    if (k !== '1') {
                        yearsState[k] = makeBlankRows(yr1Rows);
                    }
                });
            }

            const origHtml = btnCopyYear1ToAll.innerHTML;
            btnCopyYear1ToAll.classList.remove('btn-outline-secondary');
            btnCopyYear1ToAll.classList.add('btn-success', 'text-white');
            btnCopyYear1ToAll.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copied to All Years!';
            setTimeout(function () {
                btnCopyYear1ToAll.classList.remove('btn-success', 'text-white');
                btnCopyYear1ToAll.classList.add('btn-outline-secondary');
                btnCopyYear1ToAll.innerHTML = origHtml;
            }, 1800);

            if (currentYear === 1 && (yearsState['2'] || Object.keys(yearsState).length > 1)) {
                loadYearFromState(2);
            } else {
                loadYearFromState(currentYear);
            }
        });
    }

    if (schemeForm) {
        schemeForm.addEventListener('submit', function () {
            saveCurrentYearToState();
            if (yearsDataInput) {
                yearsDataInput.value = JSON.stringify(yearsState);
            }
        });
    }

    function restoreOldYearsDataIfPresent() {
        if (!yearsDataInput || !yearsDataInput.value) return false;
        try {
            const parsed = JSON.parse(yearsDataInput.value);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return false;
            const keys = Object.keys(parsed).sort(function (a, b) { return Number(a) - Number(b); });
            if (keys.length === 0) return false;
            yearsState = {};
            keys.forEach(function (yrKey) {
                const rawRows = Array.isArray(parsed[yrKey]) ? parsed[yrKey] : [];
                const rMap = {};
                rawRows.forEach(function (r) { rMap[String(r.rank_id)] = r; });
                yearsState[String(yrKey)] = rankIds.map(function (rid) {
                    const r = rMap[String(rid)];
                    return {
                        rank_id: rid,
                        is_eligible: r ? Boolean(r.is_eligible) : true,
                        commission_percentage: r && r.commission_percentage !== undefined && r.commission_percentage !== null
                            ? String(r.commission_percentage)
                            : '',
                        spot_commission_rate: r && r.spot_commission_rate !== undefined && r.spot_commission_rate !== null
                            ? String(r.spot_commission_rate)
                            : '0.00',
                    };
                });
            });
            return true;
        } catch (e) {
            return false;
        }
    }

    /* ═══════════ Bootstrap ══════════════════════════════════════════ */
    updateCommissionPayoutHint();
    if (restoreOldYearsDataIfPresent()) {
        const oldSchemeId = schemeSelect ? schemeSelect.value : null;
        if (oldSchemeId && depositSchemesData[oldSchemeId]) {
            updateSchemeSelectorSummaryUI(depositSchemesData[oldSchemeId]);
        } else {
            updateSchemeSelectorSummaryUI(null);
        }
        updatePayoutYear();
        const oldYrKeys = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
        loadYearFromState(oldYrKeys[0] || 1);
    } else if (schemeSelect && schemeSelect.value) {
        onSchemeSelectionChange();
    } else {
        updateSchemeSelectorSummaryUI(null);
        updatePayoutYear();
        readDomRowsIntoYear(1);
        syncYearsWithTenure(true);
        loadYearFromState(1);
        if (codeInput && !codeInput.value) generateUniqueCode();
    }
});
</script>
@endsection
