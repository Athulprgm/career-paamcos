@extends('superadmin.layouts.app')

@section('page-title', 'Edit Deposit Commission: ' . $scheme->name)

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
    .promo-target-box {
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: 12px;
    }
</style>
<div class="page-header">
    <div>
        <h1 class="page-title">Edit Scheme: {{ $scheme->name }}</h1>
        <div class="page-breadcrumb">Commission / <a href="{{ route('superadmin.fd-commissions.index') }}" style="color:inherit;">Deposit Commissions</a> / {{ $scheme->code }} / Edit</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('superadmin.fd-commissions.show', $scheme) }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-eye me-1"></i> View Details
        </a>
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

<form method="POST" action="{{ route('superadmin.fd-commissions.update', $scheme) }}" id="fdSchemeEditForm">
    @csrf
    @method('PUT')

    <input type="hidden" name="payout_year" id="payoutYearInput" value="{{ old('payout_year', max(1, $scheme->getTenureInYears())) }}">
    <input type="hidden" name="years_data" id="yearsDataInput" value="{{ old('years_data') }}">

    <div class="row g-3">
        <!-- Scheme Details -->
        <div class="col-lg-5">
            <div class="card fd-form-card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Scheme Specifications</span>
                    <div class="d-flex align-items-center gap-1">
                        @if($scheme->isDouble())
                            <span class="badge bg-info-subtle text-info border border-info-subtle">Double (2x)</span>
                        @endif
                        <code style="font-size:0.75rem;">{{ $scheme->code }}</code>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="mb-3">
                        <label for="name" class="form-label small fw-semibold text-dark mb-1">
                            Scheme Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" id="name" name="name"
                               class="form-control form-control-sm @error('name') is-invalid @enderror"
                               value="{{ old('name', $scheme->name) }}"
                               placeholder="e.g. 1 Year Regular Fixed Deposit" required>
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
                                   value="{{ old('code', $scheme->code) }}"
                                   maxlength="30"
                                   placeholder="e.g. FDKDSP5Y" required>
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="scheme_type" class="form-label small fw-semibold text-dark mb-1">
                                Type <span class="text-danger">*</span>
                            </label>
                            <select id="scheme_type" name="scheme_type" class="form-select form-select-sm @error('scheme_type') is-invalid @enderror" required>
                                @foreach($schemeTypes as $typeKey => $typeLabel)
                                    <option value="{{ $typeKey }}" {{ strtoupper((string) old('scheme_type', $scheme->scheme_type)) === strtoupper((string) $typeKey) ? 'selected' : '' }}>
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
                                       value="{{ old('interest_rate', number_format((float) $scheme->interest_rate, 2, '.', '')) }}"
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
                                       value="{{ old('senior_citizen_extra_rate', number_format((float) ($scheme->senior_citizen_extra_rate ?? 0), 2, '.', '')) }}"
                                       placeholder="0.50">
                                <span class="input-group-text bg-light text-muted">+% p.a.</span>
                            </div>
                            @error('senior_citizen_extra_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-2 form-check form-switch">
                        <input type="hidden" name="is_double" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_double" name="is_double" value="1"
                               {{ (bool) old('is_double', $scheme->isDouble()) ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold text-dark" for="is_double">
                            Double Feature Scheme <span class="text-muted fw-normal">(2&times; principal at maturity, 0% interest)</span>
                        </label>
                    </div>

                    @php
                        $initIsDouble = (bool) old('is_double', $scheme->isDouble());
                        $initBaseRate = $initIsDouble ? 0.00 : (float) old('interest_rate', $scheme->interest_rate ?? 0);
                        $initSeniorExtra = (float) old('senior_citizen_extra_rate', $scheme->senior_citizen_extra_rate ?? 0);
                        $initSeniorTotal = $initBaseRate + $initSeniorExtra;
                    @endphp
                    <div class="senior-rate-preview-bar d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3" id="seniorRateSummaryBar">
                        <span class="text-muted">
                            <i class="bi bi-person-heart text-primary me-1"></i>Senior Citizen Effective Rate:
                        </span>
                        <span class="fw-bold font-monospace text-primary" id="seniorTotalRatePreview">
                            @if($initIsDouble && $initBaseRate <= 0)
                                Double (2x) at Maturity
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
                                       value="{{ old('tenure', $scheme->tenure) }}" required>
                                <select name="tenure_unit" id="tenure_unit" class="form-select form-select-sm" style="max-width: 95px;">
                                    @foreach($tenureUnits as $unitKey => $unitLabel)
                                        <option value="{{ $unitKey }}" {{ old('tenure_unit', $scheme->tenure_unit) === $unitKey ? 'selected' : '' }}>
                                            {{ $unitLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            @error('tenure')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="payment_frequency" class="form-label small fw-semibold text-dark mb-1">
                                Payment Freq <span class="text-danger">*</span>
                            </label>
                            <select id="payment_frequency" name="payment_frequency" class="form-select form-select-sm @error('payment_frequency') is-invalid @enderror" required>
                                @foreach($paymentFrequencies as $freqKey => $freqLabel)
                                    <option value="{{ $freqKey }}" {{ strtolower((string) old('payment_frequency', $scheme->getPaymentFrequency()->value)) === strtolower((string) $freqKey) ? 'selected' : '' }}>
                                        {{ $freqLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('payment_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="collection_frequency" class="form-label small fw-semibold text-dark mb-1">Collection</label>
                            <select id="collection_frequency" name="collection_frequency" class="form-select form-select-sm @error('collection_frequency') is-invalid @enderror">
                                @foreach($collectionFrequencies as $freqKey => $freqLabel)
                                    <option value="{{ $freqKey }}" {{ strtoupper((string) old('collection_frequency', $scheme->getEffectiveCollectionFrequency())) === strtoupper((string) $freqKey) ? 'selected' : '' }}>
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
                                    <option value="{{ $cpKey }}" {{ strtolower((string) old('commission_payout_frequency', $scheme->getCommissionPayoutFrequency()->value)) === strtolower((string) $cpKey) ? 'selected' : '' }}>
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
                                       value="{{ old('min_amount', $scheme->min_amount) }}">
                            </div>
                            @error('min_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="max_amount" class="form-label small fw-semibold text-dark mb-1">Max Deposit</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">₹</span>
                                <input type="number" step="0.01" min="0" id="max_amount" name="max_amount"
                                       class="form-control form-control-sm @error('max_amount') is-invalid @enderror"
                                       value="{{ old('max_amount', $scheme->max_amount) }}" placeholder="Optional">
                            </div>
                            @error('max_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="interest_payout_frequency" class="form-label small fw-semibold text-dark mb-1">Interest Payout</label>
                            <select name="interest_payout_frequency" id="interest_payout_frequency" class="form-select form-select-sm @error('interest_payout_frequency') is-invalid @enderror">
                                @foreach($payoutFrequencies as $payoutKey => $payoutLabel)
                                    <option value="{{ $payoutKey }}" {{ strtoupper((string) old('interest_payout_frequency', $scheme->interest_payout_frequency ?? 'AT_MATURITY')) === strtoupper((string) $payoutKey) ? 'selected' : '' }}>
                                        {{ $payoutLabel }}
                                    </option>
                                @endforeach
                            </select>
                            @error('interest_payout_frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-sm-6">
                            <label for="status" class="form-label small fw-semibold text-dark mb-1">Status <span class="text-danger">*</span></label>
                            <select name="status" id="status" class="form-select form-select-sm @error('status') is-invalid @enderror">
                                <option value="ACTIVE" {{ strtoupper((string) old('status', $scheme->status)) === 'ACTIVE' ? 'selected' : '' }}>Active</option>
                                <option value="INACTIVE" {{ strtoupper((string) old('status', $scheme->status)) === 'INACTIVE' ? 'selected' : '' }}>Inactive</option>
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-3 promo-target-box">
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
                                   value="{{ old('promotion_target_percentage', $scheme->promotion_target_percentage !== null ? number_format((float) $scheme->promotion_target_percentage, 2, '.', '') : '') }}"
                                   placeholder="e.g. 20.00">
                            <span class="input-group-text bg-light text-muted">% credited</span>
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
                                  placeholder="Optional scheme description or terms">{{ old('description', $scheme->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div>
                        <label for="notes" class="form-label small fw-semibold text-dark mb-1">Audit Note</label>
                        <input type="text" id="notes" name="notes"
                               class="form-control form-control-sm"
                               value="{{ old('notes', "Updated {$scheme->name} ({$scheme->code}) commission configuration.") }}"
                               placeholder="Reason for change">
                    </div>
                </div>
            </div>
        </div>

        <!-- Rank-wise Commission Configuration -->
        <div class="col-lg-7">
            @php
                $tabYears = $activeYears;
                if (old('years_data')) {
                    $decodedOldYears = json_decode((string) old('years_data'), true);
                    if (is_array($decodedOldYears) && ! empty($decodedOldYears)) {
                        $tabYears = array_values(array_unique(array_map('intval', array_keys($decodedOldYears))));
                        sort($tabYears, SORT_NUMERIC);
                    }
                }
                $selectedPayoutYear = (int) old('payout_year', count($tabYears) > 1 ? ($tabYears[0] ?? 1) : max(1, $scheme->getTenureInYears()));
                if (! in_array($selectedPayoutYear, $tabYears, true)) {
                    $selectedPayoutYear = (int) ($tabYears[0] ?? 1);
                }
            @endphp
            <div class="card fd-form-card mb-3" id="yearSelectionCard">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
                    <div>
                        <span class="fw-semibold small">Payout Year Multi-Tier Commission</span>
                        <span class="badge bg-dark-subtle text-dark ms-1" id="badgeYearCount">{{ count($tabYears) }} {{ count($tabYears) === 1 ? 'Year' : 'Years' }}</span>
                        <div style="font-size:0.75rem;color:var(--text-muted);font-weight:400;">
                            Configure commission percentages per payout year
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2" id="btnSyncYearsFromTenure" style="font-size:0.75rem;" title="Match Year 1..N tabs to Deposit Tenure">
                            <i class="bi bi-arrow-repeat me-1"></i>Sync Tenure
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2" id="btnCopyYear1ToAll" style="font-size:0.75rem;" title="Copy Year 1 regular rates into all configured years">
                            <i class="bi bi-files me-1"></i>Copy Yr 1
                        </button>
                        <button type="button" class="btn btn-outline-dark btn-sm py-1 px-2" id="btnAddYear" style="font-size:0.75rem;">
                            <i class="bi bi-plus-lg me-1"></i>Add Year
                        </button>
                    </div>
                </div>
                <div class="card-body py-2 px-3">
                    <ul class="nav nav-pills gap-1 flex-wrap" id="yearTabList">
                        @foreach($tabYears as $yr)
                            <li class="nav-item d-inline-flex align-items-center" data-year-item="{{ $yr }}">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="nav-link btn btn-sm py-1 px-3 {{ (int) $yr === $selectedPayoutYear ? 'active' : '' }}" data-year="{{ $yr }}">
                                        Year {{ $yr }}
                                    </button>
                                    @if((int) $yr > 1)
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-1 btn-remove-year" data-remove-year="{{ $yr }}" title="Remove Year {{ $yr }}">
                                            &times;
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="card fd-form-card mb-3" id="rankCommissionCard">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <span>Rank-wise Commission Configuration</span>
                            <span class="badge bg-light text-secondary border" id="badgeEditingYear">
                                Year {{ $selectedPayoutYear }}
                            </span>
                        </div>
                        <div style="font-size:0.75rem;color:var(--text-muted);font-weight:400;">
                            Configure percentages for {{ $scheme->name }}
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-outline-dark btn-sm btn-card-fullscreen" onclick="toggleCardFullscreen('rankCommissionCard')" title="Toggle Full Screen view">
                            <i class="bi bi-arrows-fullscreen me-1"></i> Full Screen
                        </button>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-dark btn-sm" id="btnSelectAll">All</button>
                            <button type="button" class="btn btn-outline-dark btn-sm" id="btnDeselectAll">None</button>
                        </div>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 44px;" class="text-center">Active</th>
                                    <th>Agent Rank</th>
                                    <th style="width: 65px;" class="text-center">Level</th>
                                    <th style="width: 120px;" class="text-end">
                                        <span class="d-inline-flex align-items-center gap-1 text-primary">
                                            <i class="bi bi-lightning-charge-fill"></i> Spot % <small class="text-muted">(Yr 1)</small>
                                        </span>
                                    </th>
                                    <th style="width: 120px;" class="text-end pe-3">Regular %</th>
                                </tr>
                            </thead>
                            <tbody id="rankCommissionTableBody">
                                @forelse($ranks as $index => $rank)
                                    @php
                                        $primaryEditYear = (int) ($activeYears[0] ?? max(1, $scheme->getTenureInYears()));
                                        $savedRule = $existingRankCommissions->get($rank->id);
                                        $defaultEligible = $savedRule ? (bool) $savedRule->is_eligible : false;
                                        $defaultPct = $savedRule && $savedRule->commission_percentage !== null
                                            ? number_format((float) $savedRule->commission_percentage, 2, '.', '')
                                            : '';

                                        $firstYearDynRules = isset($schemeRulesByYear[1]) ? collect($schemeRulesByYear[1]) : collect();
                                        $primaryYearDynRules = isset($schemeRulesByYear[$primaryEditYear]) ? collect($schemeRulesByYear[$primaryEditYear]) : collect();

                                        $savedSpotRule = $firstYearDynRules->firstWhere('rank_id', $rank->id)
                                            ?? $primaryYearDynRules->firstWhere('rank_id', $rank->id);
                                        $savedRegRule = $primaryYearDynRules->firstWhere('rank_id', $rank->id)
                                            ?? $firstYearDynRules->firstWhere('rank_id', $rank->id);

                                        if (! $savedRule && $savedRegRule) {
                                            $defaultEligible = (bool) ($savedRegRule['is_eligible'] ?? false);
                                        }

                                        $defaultSpotPct = $savedSpotRule && isset($savedSpotRule['spot_commission_rate']) && $savedSpotRule['spot_commission_rate'] !== null
                                            ? number_format((float) $savedSpotRule['spot_commission_rate'], 2, '.', '')
                                            : '';
                                        $defaultRegPct = $savedRegRule && isset($savedRegRule['regular_commission_rate']) && $savedRegRule['regular_commission_rate'] !== null
                                            ? number_format((float) $savedRegRule['regular_commission_rate'], 2, '.', '')
                                            : $defaultPct;

                                        $isEligible = old("ranks.{$index}.is_eligible", $defaultEligible);
                                        $commissionPct = old("ranks.{$index}.commission_percentage", $defaultRegPct);
                                        $spotPct = old("ranks.{$index}.spot_commission_rate", $defaultSpotPct);
                                    @endphp
                                    <tr class="rank-row {{ $isEligible ? '' : 'text-muted bg-light' }}" id="row-rank-{{ $rank->id }}">
                                        <td class="text-center">
                                            <input type="hidden" name="ranks[{{ $index }}][rank_id]" value="{{ $rank->id }}">
                                            <input type="checkbox"
                                                   name="ranks[{{ $index }}][is_eligible]"
                                                   value="1"
                                                   class="form-check-input rank-eligible-toggle"
                                                   id="toggle-{{ $rank->id }}"
                                                   data-rank-id="{{ $rank->id }}"
                                                   {{ $isEligible ? 'checked' : '' }}>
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
                                            <div class="input-group input-group-sm ms-auto" style="max-width: 110px;">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       name="ranks[{{ $index }}][spot_commission_rate]"
                                                       id="spot-{{ $rank->id }}"
                                                       class="form-control form-control-sm text-end rank-spot-input @error("ranks.{$index}.spot_commission_rate") is-invalid @enderror"
                                                       value="{{ $spotPct }}"
                                                       placeholder="0.00"
                                                       data-rank-id="{{ $rank->id }}"
                                                       {{ $isEligible ? '' : 'disabled' }}>
                                                <span class="input-group-text bg-light text-muted">%</span>
                                            </div>
                                            @error("ranks.{$index}.spot_commission_rate")
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </td>
                                        <td class="text-end pe-3">
                                            <div class="input-group input-group-sm ms-auto" style="max-width: 110px;">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       name="ranks[{{ $index }}][commission_percentage]"
                                                       id="pct-{{ $rank->id }}"
                                                       class="form-control form-control-sm text-end rank-commission-input @error("ranks.{$index}.commission_percentage") is-invalid @enderror"
                                                       value="{{ $commissionPct }}"
                                                       placeholder="0.00"
                                                       data-rank-id="{{ $rank->id }}"
                                                       {{ $isEligible ? '' : 'disabled' }}>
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
                        <span class="small fw-semibold text-muted text-uppercase">Total Commission:</span>
                        <span class="badge bg-dark text-white fs-6 font-monospace px-3 py-2" id="badgeTotalCommission">
                            {{ number_format((float) $scheme->total_commission_percentage, 2) }}%
                        </span>
                    </div>
                </div>
            </div>

            <!-- Form Action Buttons -->
            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('superadmin.fd-commissions.show', $scheme) }}" class="btn btn-outline-dark">
                    Cancel
                </a>
                <button type="submit" class="btn btn-dark" id="btnSubmitScheme">
                    <i class="bi bi-check-lg me-1"></i> Save Changes
                </button>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editForm = document.getElementById('fdSchemeEditForm');
    const eligibleToggles = document.querySelectorAll('.rank-eligible-toggle');
    const commissionInputs = document.querySelectorAll('.rank-commission-input');
    const spotInputs = document.querySelectorAll('.rank-spot-input');
    const badgeTotal = document.getElementById('badgeTotalCommission');
    const lblCount = document.getElementById('lblEligibleCount');
    const lblTotalSpotCommission = document.getElementById('lblTotalSpotCommission');
    const commissionPayoutSelect = document.getElementById('commission_payout_frequency');
    const commissionPayoutHint = document.getElementById('commissionPayoutHint');
    const btnSelectAll = document.getElementById('btnSelectAll');
    const btnDeselectAll = document.getElementById('btnDeselectAll');
    const payoutYearInput = document.getElementById('payoutYearInput');
    const yearsDataInput = document.getElementById('yearsDataInput');
    const yearTabList = document.getElementById('yearTabList');
    const btnAddYear = document.getElementById('btnAddYear');
    const btnSyncYearsFromTenure = document.getElementById('btnSyncYearsFromTenure');
    const btnCopyYear1ToAll = document.getElementById('btnCopyYear1ToAll');
    const badgeYearCount = document.getElementById('badgeYearCount');
    const badgeEditingYear = document.getElementById('badgeEditingYear');
    const tenureInput = document.getElementById('tenure');
    const tenureUnitSelect = document.getElementById('tenure_unit');
    const interestRateInput = document.getElementById('interest_rate');
    const seniorExtraInput = document.getElementById('senior_citizen_extra_rate');
    const seniorTotalPreview = document.getElementById('seniorTotalRatePreview');
    const isDoubleCheckbox = document.getElementById('is_double');
    const btnAutoGenCode = document.getElementById('btnAutoGenCode');
    const nameInput = document.getElementById('name');
    const codeInput = document.getElementById('code');
    const typeSelect = document.getElementById('scheme_type');
    const paymentFreqSelect = document.getElementById('payment_frequency');
    const collectionFreqSelect = document.getElementById('collection_frequency');
    const interestPayoutSelect = document.getElementById('interest_payout_frequency');
    const depositTypesConfig = @json($depositTypesConfig ?? []);

    let hasMultiYear = {{ count($tabYears) > 1 ? 'true' : 'false' }};
    const yearsState = @json($rankCommissionsByYear);
    const schemeRulesState = @json($schemeRulesByYear);
    Object.keys(schemeRulesState).forEach(function (yr) {
        const rules = schemeRulesState[yr] || [];
        if (!yearsState[yr] || !yearsState[yr].length) {
            yearsState[yr] = rules.map(function (r) {
                return {
                    rank_id: r.rank_id,
                    eligible: Boolean(r.is_eligible),
                    pct: r.regular_commission_rate !== null && r.regular_commission_rate !== undefined
                        ? Number(r.regular_commission_rate).toFixed(2)
                        : '',
                    spot_commission_rate: r.spot_commission_rate !== null && r.spot_commission_rate !== undefined
                        ? Number(r.spot_commission_rate).toFixed(2)
                        : '0.00'
                };
            });
            return;
        }
        const rMap = {};
        rules.forEach(function (r) { rMap[r.rank_id] = r; });
        const seenRankIds = new Set();
        yearsState[yr].forEach(function (entry) {
            seenRankIds.add(String(entry.rank_id));
            const dynRule = rMap[entry.rank_id];
            if (!dynRule) return;
            if (dynRule.spot_commission_rate !== undefined && dynRule.spot_commission_rate !== null) {
                entry.spot_commission_rate = Number(dynRule.spot_commission_rate).toFixed(2);
            }
            if (dynRule.regular_commission_rate !== undefined && dynRule.regular_commission_rate !== null) {
                const regFormatted = Number(dynRule.regular_commission_rate).toFixed(2);
                entry.pct = regFormatted;
                entry.commission_percentage = regFormatted;
            }
        });
        rules.forEach(function (r) {
            if (seenRankIds.has(String(r.rank_id))) return;
            yearsState[yr].push({
                rank_id: r.rank_id,
                eligible: Boolean(r.is_eligible),
                pct: r.regular_commission_rate !== null && r.regular_commission_rate !== undefined
                    ? Number(r.regular_commission_rate).toFixed(2)
                    : '',
                spot_commission_rate: r.spot_commission_rate !== null && r.spot_commission_rate !== undefined
                    ? Number(r.spot_commission_rate).toFixed(2)
                    : '0.00'
            });
        });
    });
    if (yearsDataInput && yearsDataInput.value) {
        try {
            const oldParsed = JSON.parse(yearsDataInput.value);
            if (oldParsed && typeof oldParsed === 'object' && !Array.isArray(oldParsed) && Object.keys(oldParsed).length > 0) {
                Object.keys(yearsState).forEach(function (yr) {
                    if (!Object.prototype.hasOwnProperty.call(oldParsed, yr)) {
                        delete yearsState[yr];
                    }
                });
                Object.keys(oldParsed).forEach(function (yr) {
                    yearsState[String(yr)] = oldParsed[yr];
                });
            }
        } catch (e) {
            // Keep server-hydrated yearsState on parse fallback
        }
    }
    let currentYear = {{ (int) $selectedPayoutYear }};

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
        updateSeniorRatePreview();
    }

    function updateSeniorRatePreview() {
        if (!seniorTotalPreview) return;
        const isDbl = Boolean(isDoubleCheckbox && isDoubleCheckbox.checked);
        const base = parseFloat(interestRateInput ? interestRateInput.value : 0) || 0;
        const extra = parseFloat(seniorExtraInput ? seniorExtraInput.value : 0) || 0;
        if (isDbl && base <= 0) {
            seniorTotalPreview.textContent = 'Double (2x) at Maturity';
            return;
        }
        const total = base + extra;
        seniorTotalPreview.innerHTML = total.toFixed(2) + '% p.a. <span class="text-muted fw-normal small">('
            + base.toFixed(2) + '% + ' + extra.toFixed(2) + '%)</span>';
    }

    function updateCommissionPayoutHint() {
        if (!commissionPayoutSelect || !commissionPayoutHint) return;
        const hints = {
            'one_time': 'One lump-sum payout generated when the deposit is registered/activated.',
            'yearly': 'Annual payout scheduled for each configured tenure year.',
            'half_yearly': 'Each configured payout year is split into 2 half-yearly installments.',
            'quarterly': 'Each configured payout year is split into 4 quarterly installments.',
            'monthly': 'Each configured payout year is split into 12 monthly installments.',
            'weekly': 'Paid weekly across the deposit collection cycle.',
            'daily': 'Paid daily / per collection across the deposit cycle.'
        };
        commissionPayoutHint.textContent = hints[commissionPayoutSelect.value] || 'Controls how agent commissions are paid.';
    }

    function getTenureInYears() {
        const ten = Math.max(1, parseInt(tenureInput ? tenureInput.value : 1, 10) || 1);
        const unit = ((tenureUnitSelect ? tenureUnitSelect.value : 'MONTHS') || 'MONTHS').toUpperCase();
        if (unit === 'YEARS') return Math.min(50, ten);
        if (unit === 'MONTHS') return Math.min(50, Math.max(1, Math.floor(ten / 12)));
        if (unit === 'DAYS') return Math.min(50, Math.max(1, Math.floor(ten / 365)));
        return 1;
    }

    function getYearTotal(yr) {
        const yrNum = parseInt(yr, 10) || 1;
        const rows = yearsState[String(yr)] || [];
        let sum = 0;
        rows.forEach(function (r) {
            const isEligible = (r.eligible !== undefined) ? Boolean(r.eligible) : Boolean(r.is_eligible);
            if (isEligible) {
                const reg = parseFloat(r.pct !== undefined ? r.pct : r.commission_percentage) || 0;
                const spot = (yrNum === 1) ? (parseFloat(r.spot_commission_rate) || 0) : 0;
                sum += (reg > 0 ? reg : (yrNum === 1 ? spot : 0));
            }
        });
        return sum;
    }

    function updateYearTabLabels() {
        if (!yearTabList) return;
        yearTabList.querySelectorAll('[data-year]').forEach(function (btn) {
            const y = btn.getAttribute('data-year');
            const total = getYearTotal(y);
            btn.textContent = 'Year ' + y + ' (' + total.toFixed(2) + '%)';
        });
    }

    function updateYearCountBadge() {
        const count = Object.keys(yearsState).length || 1;
        if (badgeYearCount) {
            badgeYearCount.textContent = count + (count === 1 ? ' Year' : ' Years');
        }
    }

    function makeBlankYearRows(templateRows) {
        const tMap = {};
        if (Array.isArray(templateRows)) {
            templateRows.forEach(function (r) {
                tMap[String(r.rank_id)] = r;
            });
        }
        const rows = [];
        eligibleToggles.forEach(function (toggle) {
            const rankId = parseInt(toggle.getAttribute('data-rank-id'), 10);
            const tmpl = tMap[String(rankId)];
            const rawPct = tmpl ? (tmpl.pct !== undefined ? tmpl.pct : tmpl.commission_percentage) : '';
            const rawSpot = tmpl ? (tmpl.spot_commission_rate !== undefined ? tmpl.spot_commission_rate : tmpl.spot_pct) : '';
            const numReg = parseFloat(rawPct) || 0;
            const numSpot = parseFloat(rawSpot) || 0;
            const effectivePct = numReg > 0 ? numReg : numSpot;
            const rawEligible = tmpl ? (tmpl.eligible !== undefined ? tmpl.eligible : tmpl.is_eligible) : true;
            rows.push({
                rank_id: rankId,
                eligible: Boolean(rawEligible),
                pct: effectivePct > 0
                    ? effectivePct.toFixed(2)
                    : ((numReg === 0 && (rawPct === '0' || rawPct === '0.00')) ? '0.00' : ''),
                spot_commission_rate: '0.00'
            });
        });
        return rows;
    }

    function createYearTabElement(yrNum) {
        const li = document.createElement('li');
        li.className = 'nav-item d-inline-flex align-items-center';
        li.setAttribute('data-year-item', String(yrNum));
        const grp = document.createElement('div');
        grp.className = 'btn-group btn-group-sm';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'nav-link btn btn-sm py-1 px-3' + (yrNum === currentYear ? ' active' : '');
        btn.setAttribute('data-year', String(yrNum));
        btn.textContent = 'Year ' + yrNum + ' (' + getYearTotal(yrNum).toFixed(2) + '%)';
        grp.appendChild(btn);
        if (yrNum > 1) {
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-outline-secondary py-1 px-1 btn-remove-year';
            delBtn.setAttribute('data-remove-year', String(yrNum));
            delBtn.title = 'Remove Year ' + yrNum;
            delBtn.innerHTML = '&times;';
            grp.appendChild(delBtn);
        }
        li.appendChild(grp);
        return li;
    }

    function updatePayoutYear() {
        if (hasMultiYear || Object.keys(yearsState).length > 1) {
            if (payoutYearInput) payoutYearInput.value = currentYear;
            if (badgeEditingYear) badgeEditingYear.textContent = 'Year ' + currentYear;
            updateYearCountBadge();
            return;
        }
        const tenureInYears = getTenureInYears();
        if (payoutYearInput) payoutYearInput.value = tenureInYears;
        if (badgeEditingYear) badgeEditingYear.textContent = 'Year ' + currentYear;
        updateYearCountBadge();
    }

    function saveCurrentYearToState() {
        const prevMap = {};
        (yearsState[String(currentYear)] || []).forEach(function (entry) {
            prevMap[String(entry.rank_id)] = entry;
        });
        const rows = [];
        eligibleToggles.forEach(function (toggle) {
            const rankId = parseInt(toggle.getAttribute('data-rank-id'), 10);
            const input = document.getElementById('pct-' + rankId);
            const spotInput = document.getElementById('spot-' + rankId);
            const isEligible = toggle.checked;
            const pct = isEligible ? (parseFloat(input ? input.value : 0) || 0) : 0;
            const prevEntry = prevMap[String(rankId)] || {};
            const spotPct = currentYear === 1
                ? ((isEligible && spotInput) ? (parseFloat(spotInput.value || 0) || 0) : 0)
                : (parseFloat(prevEntry.spot_commission_rate || 0) || 0);
            rows.push({
                rank_id: rankId,
                eligible: isEligible,
                pct: pct.toFixed(2),
                spot_commission_rate: spotPct.toFixed(2)
            });
        });
        yearsState[String(currentYear)] = rows;
        if (yearsDataInput) {
            if (hasMultiYear || Object.keys(yearsState).length > 1) {
                yearsDataInput.value = JSON.stringify(yearsState);
            } else {
                yearsDataInput.value = '';
            }
        }
        updateYearCountBadge();
    }

    function loadYearFromState(yr) {
        currentYear = parseInt(yr, 10) || 1;
        const rows = yearsState[String(currentYear)] || [];
        const map = {};
        rows.forEach(function (r) {
            map[String(r.rank_id)] = r;
        });

        eligibleToggles.forEach(function (toggle) {
            const rid = toggle.getAttribute('data-rank-id');
            const input = document.getElementById('pct-' + rid);
            const spotInput = document.getElementById('spot-' + rid);
            const entry = map[String(rid)];
            if (entry) {
                toggle.checked = Boolean(entry.eligible ?? entry.is_eligible);
                const val = entry.pct ?? entry.commission_percentage;
                if (input) {
                    input.value = (val !== null && val !== undefined && val !== '') ? parseFloat(val).toFixed(2) : '';
                }
                const sval = entry.spot_commission_rate;
                if (spotInput) {
                    if (currentYear === 1) {
                        spotInput.value = (sval !== null && sval !== undefined && sval !== '') ? parseFloat(sval).toFixed(2) : '';
                    } else {
                        spotInput.value = '';
                    }
                }
            } else {
                toggle.checked = false;
                if (input) input.value = '';
                if (spotInput) spotInput.value = '';
            }
        });

        if (yearTabList) {
            yearTabList.querySelectorAll('.nav-link').forEach(function (btn) {
                btn.classList.toggle('active', parseInt(btn.getAttribute('data-year'), 10) === currentYear);
            });
        }
        updatePayoutYear();
        calculateTotal();
    }

    /* ═══════════ Commission total ════════════════════════════════════ */
    function calculateTotal() {
        let regTotal = 0.00;
        let effectiveTotal = 0.00;
        let spotTotal = 0.00;
        let count = 0;
        const isYr1 = !hasMultiYear || currentYear === 1;

        eligibleToggles.forEach(function (toggle) {
            const rankId = toggle.getAttribute('data-rank-id');
            const input = document.getElementById('pct-' + rankId);
            const spotInput = document.getElementById('spot-' + rankId);
            const row = document.getElementById('row-rank-' + rankId);

            if (toggle.checked) {
                count++;
                let regVal = 0.00;
                let spotVal = 0.00;
                if (input) {
                    input.removeAttribute('disabled');
                    regVal = parseFloat(input.value) || 0;
                    regTotal += regVal;
                }
                if (spotInput) {
                    if (hasMultiYear && currentYear > 1) {
                        spotInput.setAttribute('disabled', 'disabled');
                        spotInput.placeholder = 'Yr 1 only';
                    } else {
                        spotInput.removeAttribute('disabled');
                        spotInput.placeholder = '0.00';
                        spotVal = parseFloat(spotInput.value) || 0;
                        spotTotal += spotVal;
                    }
                }
                effectiveTotal += (regVal > 0 ? regVal : (isYr1 ? spotVal : 0));
                if (row) {
                    row.classList.remove('text-muted', 'bg-light');
                }
            } else {
                if (input) {
                    input.setAttribute('disabled', 'disabled');
                }
                if (spotInput) {
                    spotInput.setAttribute('disabled', 'disabled');
                }
                if (row) {
                    row.classList.add('text-muted', 'bg-light');
                }
            }
        });

        badgeTotal.textContent = effectiveTotal.toFixed(2) + '%';
        lblCount.textContent = count;

        if (yearTabList) {
            const keys = Object.keys(yearsState);
            if (keys.length > 1) {
                hasMultiYear = true;
            }
            saveCurrentYearToState();
            let yr1Spot = 0.00;
            (yearsState['1'] || []).forEach(function (entry) {
                if (entry.eligible || entry.is_eligible) {
                    yr1Spot += (parseFloat(entry.spot_commission_rate) || 0);
                }
            });
            if (keys.includes('1')) {
                spotTotal = yr1Spot;
            }
        }

        if (badgeTotal) {
            if (effectiveTotal > 100.00 || regTotal > 100.00 || spotTotal > 100.00) {
                badgeTotal.className = 'badge bg-danger text-white fs-6 font-monospace px-3 py-2';
            } else {
                badgeTotal.className = 'badge bg-dark text-white fs-6 font-monospace px-3 py-2';
            }
        }

        if (lblTotalSpotCommission) {
            lblTotalSpotCommission.textContent = spotTotal.toFixed(2) + '%';
        }

        updateYearTabLabels();
    }

    eligibleToggles.forEach(function (toggle) {
        toggle.addEventListener('change', calculateTotal);
    });

    commissionInputs.forEach(function (input) {
        input.addEventListener('input', calculateTotal);
    });

    spotInputs.forEach(function (input) {
        input.addEventListener('input', calculateTotal);
    });

    if (btnSelectAll) {
        btnSelectAll.addEventListener('click', function () {
            eligibleToggles.forEach(function (t) { t.checked = true; });
            calculateTotal();
        });
    }

    if (btnDeselectAll) {
        btnDeselectAll.addEventListener('click', function () {
            eligibleToggles.forEach(function (t) { t.checked = false; });
            calculateTotal();
        });
    }

    if (yearTabList) {
        yearTabList.addEventListener('click', function (e) {
            const rmBtn = e.target.closest('[data-remove-year]');
            if (rmBtn) {
                const rmYr = parseInt(rmBtn.getAttribute('data-remove-year'), 10);
                const keys = Object.keys(yearsState);
                if (rmYr > 1 && keys.length > 1) {
                    saveCurrentYearToState();
                    delete yearsState[String(rmYr)];
                    const item = rmBtn.closest('[data-year-item]');
                    if (item) item.remove();
                    const rem = Object.keys(yearsState).sort(function (a, b) { return Number(a) - Number(b); });
                    hasMultiYear = rem.length > 1;
                    if (currentYear === rmYr) {
                        currentYear = parseInt(rem[rem.length - 1] || '1', 10);
                    }
                    loadYearFromState(currentYear);
                }
                return;
            }
            const btn = e.target.closest('[data-year]');
            if (!btn) return;
            saveCurrentYearToState();
            loadYearFromState(btn.getAttribute('data-year'));
        });
    }

    if (btnAddYear && yearTabList) {
        btnAddYear.addEventListener('click', function () {
            saveCurrentYearToState();
            hasMultiYear = true;
            const existing = Object.keys(yearsState).map(function (k) { return parseInt(k, 10) || 1; });
            const nextYr = existing.length ? (Math.max.apply(null, existing) + 1) : 2;
            if (!yearsState[String(nextYr)] || !yearsState[String(nextYr)].length) {
                yearsState[String(nextYr)] = makeBlankYearRows();
            }
            if (!yearTabList.querySelector('[data-year-item="' + nextYr + '"]')) {
                yearTabList.appendChild(createYearTabElement(nextYr));
            }
            loadYearFromState(nextYr);
        });
    }

    if (btnSyncYearsFromTenure && yearTabList) {
        btnSyncYearsFromTenure.addEventListener('click', function () {
            saveCurrentYearToState();
            const targetYears = getTenureInYears();

            for (let y = 1; y <= targetYears; y++) {
                if (!yearsState[String(y)] || !yearsState[String(y)].length) {
                    yearsState[String(y)] = makeBlankYearRows();
                }
                if (!yearTabList.querySelector('[data-year-item="' + y + '"]')) {
                    yearTabList.appendChild(createYearTabElement(y));
                }
            }
            hasMultiYear = Object.keys(yearsState).length > 1;
            loadYearFromState(currentYear);
        });
    }

    if (btnCopyYear1ToAll) {
        btnCopyYear1ToAll.addEventListener('click', function () {
            saveCurrentYearToState();
            const yr1Rows = yearsState['1'] || makeBlankYearRows();
            const keys = Object.keys(yearsState);

            if (keys.length <= 1) {
                hasMultiYear = true;
                const targetYears = Math.max(2, getTenureInYears());
                for (let y = 2; y <= targetYears; y++) {
                    yearsState[String(y)] = makeBlankYearRows(yr1Rows);
                    if (yearTabList && !yearTabList.querySelector('[data-year-item="' + y + '"]')) {
                        yearTabList.appendChild(createYearTabElement(y));
                    }
                }
            } else {
                keys.forEach(function (k) {
                    if (k !== '1') {
                        yearsState[k] = makeBlankYearRows(yr1Rows);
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

    if (editForm) {
        editForm.addEventListener('submit', function () {
            saveCurrentYearToState();
            if (!hasMultiYear && Object.keys(yearsState).length <= 1 && yearsDataInput) {
                yearsDataInput.value = '';
            }
        });
    }

    if (isDoubleCheckbox) {
        isDoubleCheckbox.addEventListener('change', syncDoubleInterestState);
        syncDoubleInterestState();
    }
    if (commissionPayoutSelect) {
        commissionPayoutSelect.addEventListener('change', updateCommissionPayoutHint);
        updateCommissionPayoutHint();
    }
    if (interestRateInput) {
        interestRateInput.addEventListener('input', updateSeniorRatePreview);
    }
    if (seniorExtraInput) {
        seniorExtraInput.addEventListener('input', updateSeniorRatePreview);
    }

    if (tenureInput) {
        tenureInput.addEventListener('input', updatePayoutYear);
    }
    if (tenureUnitSelect) {
        tenureUnitSelect.addEventListener('change', updatePayoutYear);
    }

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

    if (paymentFreqSelect) {
        paymentFreqSelect.addEventListener('change', syncCollectionFromPayment);
    }
    if (collectionFreqSelect) {
        collectionFreqSelect.addEventListener('change', syncPaymentFromCollection);
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            const typeCode = (typeSelect.value || '').toUpperCase().trim();
            const cfg = depositTypesConfig[typeCode];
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
        });
    }

    /* ═══════════ Code auto-generation ════════════════════════════════ */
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

    function autoGenEditCode() {
        const type = ((typeSelect ? typeSelect.value : 'FD') || 'FD').toUpperCase().trim();
        const ten  = Math.max(1, parseInt(tenureInput ? tenureInput.value : 1) || 1);
        const unit = ((tenureUnitSelect ? tenureUnitSelect.value : 'YEARS') || 'YEARS').toUpperCase();
        let suf = 'M';
        if (unit === 'YEARS' || unit === 'YEAR' || unit === 'Y') suf = 'Y';
        else if (unit === 'DAYS' || unit === 'DAY' || unit === 'D') suf = 'D';

        const abbr = extractAbbr(nameInput ? nameInput.value : '', type);
        const final = (type + abbr + ten + suf).toUpperCase().substring(0, 30);

        if (codeInput) {
            codeInput.value = final;
            codeInput.classList.add('border-primary');
            setTimeout(function () { codeInput.classList.remove('border-primary'); }, 600);
        }
    }

    if (btnAutoGenCode) {
        btnAutoGenCode.addEventListener('click', autoGenEditCode);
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
            const st = typeSelect ? typeSelect.value : '{{ $scheme->scheme_type }}';
            const t = tenureInput ? tenureInput.value : {{ $scheme->tenure }};
            const u = tenureUnitSelect ? tenureUnitSelect.value : '{{ $scheme->tenure_unit }}';
            const suggested = getSuggestedPromoTarget(st, t, u);
            if (suggested) {
                promoTargetInput.value = suggested;
                promoTargetInput.classList.add('border-primary');
                setTimeout(function () { promoTargetInput.classList.remove('border-primary'); }, 600);
            }
        });
    }

    /* ═══════════ Bootstrap ══════════════════════════════════════════ */
    updateSeniorRatePreview();
    if (hasMultiYear) {
        loadYearFromState(currentYear);
    } else {
        updatePayoutYear();
        calculateTotal();
    }
});
</script>
@endsection
