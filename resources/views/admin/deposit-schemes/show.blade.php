@extends('superadmin.layouts.app')

@section('page-title', $depositScheme->name)

@push('styles')
<style>
    .ds-show-card {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
    }
    .ds-show-header {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
        background: var(--surface-subtle, #f8fafc);
        border-radius: 16px 16px 0 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
    }
    .ds-metric-tile {
        background: var(--surface-subtle, #f8fafc);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 12px;
        padding: 0.9rem 1.1rem;
        height: 100%;
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2">
    @php
        $isMrpView = $depositScheme->isMrpEnabled()
            || stripos($depositScheme->name, 'MRP') !== false
            || stripos($depositScheme->name, 'MONTHLY RETURN') !== false;
        $applicableRate = (float) $depositScheme->getApplicableInterestRate($depositScheme->tenure, $depositScheme->tenure_unit);
        $seniorExtra = (float) $depositScheme->getSeniorCitizenExtraRateForTenure($depositScheme->tenure, $depositScheme->tenure_unit);
    @endphp

    <!-- Top Action Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb" class="mb-1">
                <ol class="breadcrumb mb-0 small">
                    <li class="breadcrumb-item"><a href="{{ route('admin.deposit-schemes.index') }}">Deposit Schemes</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $depositScheme->code }}</li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h3 class="mb-0 fw-bold" style="color: var(--text-heading);">{{ $depositScheme->name }}</h3>
                <span class="badge bg-secondary-subtle text-secondary font-monospace">{{ $depositScheme->code }}</span>
                @if($depositScheme->isActive())
                    <span class="badge rounded-pill" style="background: var(--status-active-bg); color: var(--status-active-text); border: 1px solid var(--status-active-border);">
                        Active
                    </span>
                @else
                    <span class="badge rounded-pill" style="background: var(--status-neutral-bg); color: var(--status-neutral-text); border: 1px solid var(--status-neutral-border);">
                        Inactive
                    </span>
                @endif
            </div>
            @if($depositScheme->description)
                <p class="mb-0 mt-1 small" style="color: var(--text-muted);">{{ $depositScheme->description }}</p>
            @endif
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.deposit-schemes.clone', $depositScheme) }}" class="btn btn-outline-info btn-sm fw-semibold">
                <i class="bi bi-copy me-1"></i> Clone Scheme
            </a>

            <form action="{{ route('admin.deposit-schemes.toggle-status', $depositScheme) }}"
                  method="POST"
                  class="d-inline"
                  data-confirm="Are you sure you want to {{ $depositScheme->isActive() ? 'deactivate' : 'activate' }} this scheme?">
                @csrf
                <button type="submit" class="btn btn-sm {{ $depositScheme->isActive() ? 'btn-outline-warning' : 'btn-outline-success' }} fw-semibold">
                    <i class="bi {{ $depositScheme->isActive() ? 'bi-pause-fill' : 'bi-play-fill' }} me-1"></i>
                    {{ $depositScheme->isActive() ? 'Deactivate' : 'Activate' }}
                </button>
            </form>

            <a href="{{ route('admin.deposit-schemes.edit', $depositScheme) }}" class="btn btn-primary btn-sm fw-semibold">
                <i class="bi bi-pencil-square me-1"></i> Edit Scheme
            </a>

            <a href="{{ route('admin.deposit-schemes.index') }}" class="btn btn-outline-secondary btn-sm fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> All Schemes
            </a>
        </div>
    </div>

    <!-- KPI Strip -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon brand"><i class="bi bi-tags-fill"></i></div>
                <div>
                    <div class="stat-value" style="font-size: 1.05rem;">{{ $depositScheme->schemeType?->code ?? $depositScheme->scheme_type }}</div>
                    <div class="stat-label">{{ $depositScheme->schemeType?->name ?? 'Deposit Type' }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon emerald"><i class="bi bi-percent"></i></div>
                <div>
                    <div class="stat-value text-success">{{ $depositScheme->isDouble() ? '2x Double' : number_format($applicableRate, 2).'%' }}</div>
                    <div class="stat-label">Standard Interest Rate</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon sky"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="stat-value">{{ $depositScheme->tenure }} {{ \Illuminate\Support\Str::plural(ucfirst(rtrim(strtolower((string) $depositScheme->tenure_unit), 's')), (int) $depositScheme->tenure) }}</div>
                    <div class="stat-label">Default Tenure</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon amber"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($depositScheme->deposits_count) }}</div>
                    <div class="stat-label">Active / Total Accounts</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Linked Deposit Type Schedule & Financial Terms -->
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="ds-show-card h-100">
                <div class="ds-show-header">
                    <div class="fw-bold" style="color: var(--text-heading);">
                        <i class="bi bi-diagram-3 text-primary me-2"></i>Deposit Type &amp; Schedule Rules
                    </div>
                    @if($depositScheme->schemeType)
                        <a href="{{ route('admin.deposit-types.edit', $depositScheme->schemeType) }}" class="btn btn-sm btn-outline-primary">
                            Edit Type
                        </a>
                    @endif
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="ds-metric-tile">
                                <div class="small fw-semibold mb-1" style="color: var(--text-muted);">Master Deposit Type</div>
                                <div class="fw-bold fs-6" style="color: var(--text-heading);">
                                    {{ $depositScheme->schemeType?->name ?? $depositScheme->scheme_type }}
                                    <span class="badge bg-secondary-subtle text-secondary font-monospace ms-1">{{ $depositScheme->scheme_type }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="small fw-semibold mb-1" style="color: var(--text-muted);">Commission Duration</div>
                                <div class="fw-bold text-primary">{{ $depositScheme->getCommissionPayoutFrequency()->label() }}</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="small fw-semibold mb-1" style="color: var(--text-muted);">Payment Pay</div>
                                <div class="fw-bold text-success">{{ $depositScheme->getPaymentFrequency()->label() }}</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="small fw-semibold mb-1" style="color: var(--text-muted);">Payment Out</div>
                                <div class="fw-bold text-info">{{ $depositScheme->getInterestPayoutFrequencyLabel() }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="ds-show-card h-100">
                <div class="ds-show-header">
                    <div class="fw-bold" style="color: var(--text-heading);">
                        <i class="bi bi-currency-rupee text-success me-2"></i>Financial Limits &amp; Interest Configuration
                    </div>
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">{{ $isMrpView ? 'Contribution Amount' : 'Minimum Amount' }}</div>
                                <div class="fw-bold fs-6 num-tabular">₹{{ number_format((float) $depositScheme->min_amount, 2) }}</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">Maximum Amount</div>
                                <div class="fw-bold fs-6 num-tabular">
                                    {{ $depositScheme->max_amount ? '₹'.number_format((float) $depositScheme->max_amount, 2) : 'Unlimited' }}
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">Collection Frequency</div>
                                <div class="fw-semibold">{{ $depositScheme->getCollectionFrequencyLabel() }}</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">Standard Interest Rate</div>
                                <div class="fw-bold fs-6 num-tabular">{{ number_format((float) $depositScheme->interest_rate, 2) }}% p.a.</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">Senior Citizen Bonus</div>
                                <div class="fw-bold fs-6 text-success num-tabular">+{{ number_format($seniorExtra, 2) }}% p.a.</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="ds-metric-tile">
                                <div class="text-muted small">Promotion Target Credit</div>
                                <div class="fw-bold fs-6 num-tabular">
                                    {{ $depositScheme->promotion_target_percentage !== null ? number_format((float) $depositScheme->promotion_target_percentage, 2).'%' : 'Auto / Rule Default' }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- KSP Configuration (if KSP Scheme) -->
    @if($depositScheme->isKsp())
        @php
            $kspConfig = $depositScheme->getKspConfig();
        @endphp
        <div class="ds-show-card mb-4" id="ksp_details_card">
            <div class="ds-show-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-check text-success fs-5"></i>
                    <h5 class="card-title mb-0 fs-6 fw-bold" style="color: var(--text-heading);">KSP Configuration &amp; Insurance Benefits</h5>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">KSP Active</span>
            </div>
            <div class="p-4">
                <div class="row g-3">
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Annual Deposit Amount</div>
                        <div class="fw-bold fs-6 num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspConfig['annual_deposit_amount'], 0) }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Deposit Period</div>
                        <div class="fw-semibold num-tabular">{{ $kspConfig['deposit_period'] }} {{ $kspConfig['deposit_period'] === 1 ? 'Year' : 'Years' }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Insurance Coverage</div>
                        <div class="fw-bold fs-6 text-primary num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspConfig['insurance_coverage'], 0) }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Annual Return Amount</div>
                        <div class="fw-bold fs-6 text-success num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspConfig['annual_return_amount'], 0) }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Return Start Year</div>
                        <div class="fw-semibold num-tabular">Year {{ $kspConfig['return_start_year'] }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Return End Year</div>
                        <div class="fw-semibold num-tabular">Year {{ $kspConfig['return_end_year'] }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Return Frequency</div>
                        <div class="fw-semibold">{{ $kspConfig['return_frequency'] }}</div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="text-muted small">Premature Withdrawal</div>
                        <div class="fw-semibold">{{ $kspConfig['premature_withdrawal'] }}</div>
                    </div>
                </div>

                @php
                    $kspStartYr = (int) $kspConfig['return_start_year'];
                    $kspEndYr = (int) $kspConfig['return_end_year'];
                    $kspPayoutCount = max(1, $kspEndYr - $kspStartYr + 1);
                    $kspTotalReturn = (float) $kspConfig['annual_return_amount'] * $kspPayoutCount;
                @endphp
                <div class="mt-3 p-3 rounded-3 border" style="background: var(--surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div class="fw-semibold small" style="color: var(--text-heading);">
                            <i class="bi bi-calendar-range text-success me-1"></i>KSP {{ $kspConfig['deposit_period'] }} Year Return Payout Schedule
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle num-tabular">
                            Total Return: ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspTotalReturn, 0) }} ({{ $kspPayoutCount }} {{ $kspPayoutCount === 1 ? 'Year' : 'Years' }})
                        </span>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @for($y = $kspStartYr; $y <= $kspEndYr; $y++)
                            <span class="badge bg-white text-dark border font-monospace num-tabular px-2 py-1" style="font-size: 0.74rem;">
                                <i class="bi bi-arrow-right-circle-fill text-success me-1"></i>{{ $y }}th Year: <strong>₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspConfig['annual_return_amount'], 0) }}</strong>
                            </span>
                        @endfor
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- MRP Configuration -->
    @if($depositScheme->mrpConfiguration && $depositScheme->mrpConfiguration->is_enabled)
        <div class="ds-show-card mb-4">
            <div class="ds-show-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-calendar2-week text-primary fs-5"></i>
                    <h5 class="card-title mb-0 fs-6 fw-bold" style="color: var(--text-heading);">Monthly Return Plan (MRP) Configuration</h5>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
            </div>
            <div class="p-4">
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <div class="text-muted small">Monthly Contribution Amount</div>
                        <div class="fw-bold fs-6 num-tabular">₹{{ number_format((float) $depositScheme->mrpConfiguration->contribution_amount, 2) }}</div>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted small">Tenure Limits</div>
                        <div class="fw-semibold">{{ $depositScheme->mrpConfiguration->min_tenure }} - {{ $depositScheme->mrpConfiguration->max_tenure }} {{ strtolower((string) $depositScheme->mrpConfiguration->tenure_unit) }}</div>
                    </div>
                </div>

                @if($depositScheme->mrpRates && $depositScheme->mrpRates->count() > 0)
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th>Tenure (Years)</th>
                                    <th>General Rate</th>
                                    <th>General Monthly Return</th>
                                    <th>Senior Rate</th>
                                    <th>Senior Monthly Return</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($depositScheme->mrpRates as $rate)
                                    <tr>
                                        <td>{{ $rate->tenure_years }} {{ Str::plural('Year', $rate->tenure_years) }}</td>
                                        <td>{{ number_format((float) $rate->general_rate, 2) }}% p.a.</td>
                                        <td class="fw-bold text-success">₹{{ number_format((float) $rate->general_monthly_return, 2) }}</td>
                                        <td>{{ number_format((float) $rate->senior_rate, 2) }}% p.a.</td>
                                        <td class="fw-bold text-primary">₹{{ number_format((float) $rate->senior_monthly_return, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- Recent Deposits -->
    <div class="ds-show-card overflow-hidden">
        <div class="ds-show-header">
            <h5 class="card-title mb-0 fs-6 fw-bold" style="color: var(--text-heading);">Recent Deposits under this Scheme</h5>
            <span class="badge bg-dark">{{ $recentDeposits->count() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">Deposit No</th>
                        <th>Customer</th>
                        <th>Branch</th>
                        <th>Amount</th>
                        <th>Start Date</th>
                        <th>Status</th>
                        <th class="text-end pe-4">View</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentDeposits as $dep)
                        <tr>
                            <td class="ps-4 fw-semibold">
                                <a href="{{ route('admin.deposits.show', $dep) }}" class="text-decoration-none" style="color: var(--text-heading);">
                                    {{ $dep->deposit_number }}
                                </a>
                            </td>
                            <td>{{ $dep->customer?->name ?? 'N/A' }}</td>
                            <td>{{ $dep->branch?->name ?? 'N/A' }}</td>
                            <td class="fw-bold num-tabular">₹{{ number_format((float) $dep->amount, 2) }}</td>
                            <td>{{ $dep->start_date?->format('d M Y') }}</td>
                            <td>
                                <span class="{{ $dep->getStatusBadgeClass() }}">
                                    {{ $dep->status }}
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <a href="{{ route('admin.deposits.show', $dep) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                No deposits have been created under this scheme yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
