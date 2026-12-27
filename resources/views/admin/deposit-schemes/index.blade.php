@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Schemes')

@push('styles')
<style>
    .ds-panel {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
    }
    .ds-scheme-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 0.78rem;
        letter-spacing: 0.03em;
        flex-shrink: 0;
        border: 1px solid transparent;
    }
    .ds-scheme-icon.fd { background: var(--status-info-bg); color: var(--status-info-text); border-color: var(--status-info-border); }
    .ds-scheme-icon.rd { background: var(--status-active-bg); color: var(--status-active-text); border-color: var(--status-active-border); }
    .ds-scheme-icon.dd { background: var(--status-pending-bg); color: var(--status-pending-text); border-color: var(--status-pending-border); }
    .ds-scheme-icon.mis { background: var(--status-purple-bg); color: var(--status-purple-text); border-color: var(--status-purple-border); }
    .ds-scheme-icon.other { background: var(--status-neutral-bg); color: var(--status-neutral-text); border-color: var(--status-neutral-border); }

    .ds-meta-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.2rem 0.55rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 600;
        border: 1px solid var(--border-color, #e2e8f0);
        background: var(--surface-subtle, #f8fafc);
        color: var(--text-body, #334155);
        white-space: nowrap;
    }
    .ds-rate-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.15rem 0;
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2">
    <!-- Enterprise Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 small mb-1" style="color: var(--text-muted);">
                <span>Deposits</span>
                <i class="bi bi-chevron-right" style="font-size: 0.7rem;"></i>
                <span class="fw-semibold" style="color: var(--text-secondary);">Manage Schemes</span>
            </div>
            <h3 class="mb-1 fw-bold" style="color: var(--text-heading);">Deposit Schemes</h3>
            <p class="mb-0 small" style="color: var(--text-muted);">
                Synchronized deposit product catalog linked with master Deposit Types, Commission Duration, Payment Pay &amp; Payment Out schedules.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.deposit-types.index') }}" class="btn btn-outline-secondary fw-semibold">
                <i class="bi bi-tags me-1"></i> Deposit Types
            </a>

            <form action="{{ route('admin.deposit-schemes.sync-types') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit"
                        class="btn btn-outline-primary fw-semibold"
                        title="Sync all Deposit Schemes with their Deposit Type Commission Duration, Payment Pay & Payment Out">
                    <i class="bi bi-arrow-repeat me-1"></i> Sync with Deposit Types
                </button>
            </form>

            <a href="{{ route('admin.deposit-schemes.create') }}" class="btn btn-primary fw-semibold">
                <i class="bi bi-plus-lg me-1"></i> New Scheme
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon brand"><i class="bi bi-journal-bookmark-fill"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($totalCount) }}</div>
                    <div class="stat-label">Total Schemes</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon emerald"><i class="bi bi-check-circle-fill"></i></div>
                <div>
                    <div class="stat-value text-success">{{ number_format($activeCount) }}</div>
                    <div class="stat-label">Active Schemes</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon amber"><i class="bi bi-pause-circle-fill"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($inactiveCount) }}</div>
                    <div class="stat-label">Inactive Schemes</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon sky"><i class="bi bi-arrow-repeat"></i></div>
                <div>
                    <div class="stat-value text-info">{{ number_format($syncedCount) }} / {{ number_format($totalCount) }}</div>
                    <div class="stat-label">Synced to Deposit Types</div>
                </div>
            </div>
        </div>
    </div>

    @if(($unlinkedCount ?? 0) > 0)
        <div class="alert alert-warning border-0 shadow-sm rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div class="small fw-medium">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>{{ $unlinkedCount }}</strong> deposit scheme(s) are not yet linked to a master Deposit Type. Click <strong>Sync with Deposit Types</strong> to align rules automatically.
            </div>
            <form action="{{ route('admin.deposit-schemes.sync-types') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm btn-warning fw-semibold">
                    <i class="bi bi-arrow-repeat me-1"></i> Sync Now
                </button>
            </form>
        </div>
    @endif

    <!-- Filter Bar -->
    <div class="ds-panel p-3 mb-4">
        <form action="{{ route('admin.deposit-schemes.index') }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Search Scheme / Code</label>
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       class="form-control form-control-sm"
                       placeholder="FD, RD, KSP, MRP...">
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Deposit Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Deposit Types</option>
                    @foreach($types as $code => $label)
                        <option value="{{ $code }}" @selected(strtoupper((string) (request('type') ?? request('scheme_type'))) === strtoupper((string) $code))>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Commission Duration</label>
                <select name="commission_duration" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach($commissionDurations as $value => $label)
                        <option value="{{ $value }}" @selected(request('commission_duration') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Payment Pay</label>
                <select name="payment_frequency" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach($paymentFrequencies as $value => $label)
                        <option value="{{ $value }}" @selected(request('payment_frequency') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="ACTIVE" @selected(strtoupper((string) request('status')) === 'ACTIVE')>Active</option>
                    <option value="INACTIVE" @selected(strtoupper((string) request('status')) === 'INACTIVE')>Inactive</option>
                </select>
            </div>

            <div class="col-12 col-md-4 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                @if(request()->hasAny(['search', 'type', 'scheme_type', 'commission_duration', 'payment_frequency', 'payout_frequency', 'status']))
                    <a href="{{ route('admin.deposit-schemes.index') }}" class="btn btn-sm btn-outline-secondary" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Schemes Table -->
    <div class="ds-panel overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4" style="min-width: 240px;">Scheme Details</th>
                        <th style="min-width: 145px;">Deposit Type</th>
                        <th style="min-width: 220px;">Commission / Pay / Out</th>
                        <th style="min-width: 175px;">Interest Rates</th>
                        <th style="min-width: 155px;">Tenure &amp; Limits</th>
                        <th>Status</th>
                        <th class="text-end pe-4" style="min-width: 185px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($schemes as $scheme)
                        @php
                            $typeCodeUpper = strtoupper((string) ($scheme->schemeType?->code ?? $scheme->scheme_type ?? 'FD'));
                            $iconClass = match ($typeCodeUpper) {
                                'RD' => 'rd',
                                'DD' => 'dd',
                                'MIS' => 'mis',
                                'FD', 'KISAN', 'DOUBLE' => 'fd',
                                default => 'other',
                            };
                            $applicableRate = (float) $scheme->getApplicableInterestRate($scheme->tenure, $scheme->tenure_unit);
                            $seniorExtra = (float) $scheme->getSeniorCitizenExtraRateForTenure($scheme->tenure, $scheme->tenure_unit);
                            $seniorTotal = $applicableRate + $seniorExtra;
                        @endphp
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="ds-scheme-icon {{ $iconClass }}">
                                        {{ \Illuminate\Support\Str::limit($typeCodeUpper, 4, '') }}
                                    </div>
                                    <div>
                                        <a href="{{ route('admin.deposit-schemes.show', $scheme) }}"
                                           class="fw-bold text-decoration-none d-block"
                                           style="color: var(--text-heading);">
                                            {{ $scheme->name }}
                                        </a>
                                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                            <span class="badge bg-secondary-subtle text-secondary font-monospace" style="font-size: 0.7rem;">
                                                {{ $scheme->code }}
                                            </span>
                                            @if($scheme->isDouble())
                                                <span class="badge" style="background: var(--status-pending-bg); color: var(--status-pending-text); font-size: 0.68rem;">
                                                    2x Double
                                                </span>
                                            @endif
                                            @if($scheme->isKsp())
                                                <span class="badge" style="background: var(--status-active-bg); color: var(--status-active-text); font-size: 0.68rem;">
                                                    KSP Plan
                                                </span>
                                            @endif
                                            @if($scheme->isMrp())
                                                <span class="badge" style="background: var(--status-purple-bg); color: var(--status-purple-text); font-size: 0.68rem;">
                                                    MRP
                                                </span>
                                            @endif
                                            <span class="small ms-1" style="color: var(--text-muted); font-size: 0.72rem;">
                                                {{ number_format($scheme->deposits_count) }} {{ Str::plural('a/c', $scheme->deposits_count) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td>
                                @if($scheme->schemeType)
                                    <a href="{{ route('admin.deposit-types.edit', $scheme->schemeType) }}"
                                       class="text-decoration-none d-inline-flex flex-column gap-1">
                                        <span class="ds-meta-pill" style="background: var(--status-info-bg); color: var(--status-info-text); border-color: var(--status-info-border);">
                                            <i class="bi bi-link-45deg"></i> {{ $scheme->schemeType->code }}
                                        </span>
                                        <span class="small" style="color: var(--text-muted); font-size: 0.72rem;">
                                            {{ $scheme->schemeType->name }}
                                        </span>
                                    </a>
                                @else
                                    <span class="ds-meta-pill">
                                        {{ $scheme->scheme_type ?: 'UNLINKED' }}
                                    </span>
                                    <div class="small text-warning" style="font-size: 0.7rem;">Needs type sync</div>
                                @endif
                            </td>

                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <div class="d-flex flex-wrap gap-1">
                                        <span class="ds-meta-pill" style="background: var(--status-info-bg); color: var(--status-info-text); border-color: var(--status-info-border);">
                                            Comm: {{ $scheme->getCommissionPayoutFrequency()->label() }}
                                        </span>
                                        <span class="ds-meta-pill" style="background: var(--status-active-bg); color: var(--status-active-text); border-color: var(--status-active-border);">
                                            Pay: {{ $scheme->getPaymentFrequency()->label() }}
                                        </span>
                                    </div>
                                    <div>
                                        <span class="ds-meta-pill" style="background: var(--status-purple-bg); color: var(--status-purple-text); border-color: var(--status-purple-border);">
                                            Out: {{ $scheme->getInterestPayoutFrequencyLabel() }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <td>
                                @if($scheme->isDouble())
                                    <span class="badge" style="background: var(--status-pending-bg); color: var(--status-pending-text); border: 1px solid var(--status-pending-border);">
                                        Double Maturity (0% Rate)
                                    </span>
                                @else
                                    <div class="d-flex flex-column gap-1">
                                        <div class="ds-rate-row">
                                            <span class="badge bg-light text-dark border fw-semibold" style="font-size: 0.675rem;">Standard</span>
                                            <span class="fw-bold num-tabular" style="color: var(--text-heading);">
                                                {{ number_format($applicableRate, 2) }}%
                                            </span>
                                        </div>
                                        @if($seniorExtra > 0)
                                            <div class="ds-rate-row">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold" style="font-size: 0.675rem;">
                                                    <i class="bi bi-person-heart me-1"></i>Senior
                                                </span>
                                                <span class="fw-bold text-success num-tabular">
                                                    {{ number_format($seniorTotal, 2) }}%
                                                    <small class="text-muted fw-normal" style="font-size: 0.65rem;">(+{{ number_format($seniorExtra, 2) }}%)</small>
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td>
                                <div class="fw-semibold" style="color: var(--text-heading);">
                                    {{ $scheme->tenure }} {{ ucfirst(strtolower((string) $scheme->tenure_unit)) }}
                                </div>
                                <div class="small num-tabular" style="color: var(--text-muted); font-size: 0.74rem;">
                                    Min ₹{{ number_format((float) $scheme->min_amount, 0) }}
                                    @if($scheme->max_amount)
                                        – ₹{{ number_format((float) $scheme->max_amount, 0) }}
                                    @endif
                                </div>
                            </td>

                            <td>
                                @if(strtoupper((string) $scheme->status) === 'ACTIVE')
                                    <span class="badge rounded-pill" style="background: var(--status-active-bg); color: var(--status-active-text); border: 1px solid var(--status-active-border);">
                                        Active
                                    </span>
                                @else
                                    <span class="badge rounded-pill" style="background: var(--status-neutral-bg); color: var(--status-neutral-text); border: 1px solid var(--status-neutral-border);">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            <td class="text-end pe-4">
                                <div class="d-inline-flex align-items-center gap-1">
                                    <a href="{{ route('admin.deposit-schemes.show', $scheme) }}"
                                       class="btn btn-sm btn-outline-secondary"
                                       title="View Details">
                                        <i class="bi bi-eye"></i>
                                    </a>

                                    <a href="{{ route('admin.deposit-schemes.edit', $scheme) }}"
                                       class="btn btn-sm btn-outline-primary"
                                       title="Edit Scheme">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>

                                    <a href="{{ route('admin.deposit-schemes.clone', $scheme) }}"
                                       class="btn btn-sm btn-outline-info"
                                       title="Clone Scheme: {{ $scheme->name }}">
                                        <i class="bi bi-copy"></i>
                                    </a>

                                    <form action="{{ route('admin.deposit-schemes.toggle-status', $scheme) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm {{ strtoupper((string) $scheme->status) === 'ACTIVE' ? 'btn-outline-warning' : 'btn-outline-success' }}"
                                                title="{{ strtoupper((string) $scheme->status) === 'ACTIVE' ? 'Deactivate' : 'Activate' }}">
                                            <i class="bi {{ strtoupper((string) $scheme->status) === 'ACTIVE' ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                        </button>
                                    </form>

                                    <form action="{{ route('admin.deposit-schemes.destroy', $scheme) }}"
                                          method="POST"
                                          class="d-inline"
                                          onsubmit="return confirm('Delete deposit scheme {{ $scheme->name }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Scheme">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <div class="mb-2" style="font-size: 2rem; color: var(--text-muted);"><i class="bi bi-journal-bookmark"></i></div>
                                <div class="fw-bold mb-1" style="color: var(--text-heading);">No Deposit Schemes Found</div>
                                <p class="small mb-3" style="color: var(--text-muted);">Create a new deposit scheme or adjust your search criteria.</p>
                                <a href="{{ route('admin.deposit-schemes.create') }}" class="btn btn-sm btn-primary">
                                    <i class="bi bi-plus-lg me-1"></i> Create Deposit Scheme
                                </a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($schemes->hasPages())
            <div class="p-3 border-top" style="border-color: var(--border-color) !important;">
                {{ $schemes->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
