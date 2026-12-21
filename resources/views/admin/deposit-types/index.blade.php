@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Types')

@push('styles')
<style>
    .dt-card {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
    }
    .dt-code-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.6rem;
        border-radius: 8px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-weight: 700;
        font-size: 0.78rem;
        background: var(--surface-subtle, #f1f5f9);
        color: var(--text-heading, #0f172a);
        border: 1px solid var(--border-color, #cbd5e1);
    }
    .dt-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.3rem 0.7rem;
        border-radius: 999px;
        font-size: 0.76rem;
        font-weight: 600;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .dt-pill.commission {
        background: var(--status-info-bg, #f0f9ff);
        color: var(--status-info-text, #0369a1);
        border-color: var(--status-info-border, #bae6fd);
    }
    .dt-pill.payment {
        background: var(--status-active-bg, #ecfdf5);
        color: var(--status-active-text, #065f46);
        border-color: var(--status-active-border, #a7f3d0);
    }
    .dt-pill.payout {
        background: var(--status-purple-bg, #faf5ff);
        color: var(--status-purple-text, #6b21a8);
        border-color: var(--status-purple-border, #e9d5ff);
    }
    .dt-pill.neutral {
        background: var(--status-neutral-bg, #f1f5f9);
        color: var(--status-neutral-text, #475569);
        border-color: var(--status-neutral-border, #e2e8f0);
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="mb-1 fw-bold" style="color: var(--text-heading);">
                <i class="bi bi-tags-fill text-primary me-2"></i>Deposit Types Master
            </h3>
            <p class="mb-0 small" style="color: var(--text-muted);">
                Configure deposit categories (FD, DD, RD, Kisan, etc.), Commission Duration, Payment Pay &amp; Payment Out rules synced with Deposit Schemes.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.deposit-schemes.index') }}" class="btn btn-outline-secondary fw-semibold">
                <i class="bi bi-journal-bookmark me-1"></i> Deposit Schemes
            </a>
            <a href="{{ route('admin.deposit-types.create') }}" class="btn btn-primary fw-semibold">
                <i class="bi bi-plus-lg me-1"></i> New Deposit Type
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon brand"><i class="bi bi-tags-fill"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['total']) }}</div>
                    <div class="stat-label">Total Deposit Types</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon emerald"><i class="bi bi-check-circle-fill"></i></div>
                <div>
                    <div class="stat-value text-success">{{ number_format($stats['active']) }}</div>
                    <div class="stat-label">Active Types</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon amber"><i class="bi bi-pause-circle-fill"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['inactive']) }}</div>
                    <div class="stat-label">Inactive Types</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon sky"><i class="bi bi-link-45deg"></i></div>
                <div>
                    <div class="stat-value text-info">{{ number_format($stats['linked_schemes']) }}</div>
                    <div class="stat-label">Synced Deposit Schemes</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="dt-card p-3 mb-4">
        <form action="{{ route('admin.deposit-types.index') }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Search Name / Code</label>
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       class="form-control form-control-sm"
                       placeholder="FD, DD, RD, Kisan...">
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Commission Duration</label>
                <select name="commission_duration" class="form-select form-select-sm">
                    <option value="">All Durations</option>
                    @foreach($commissionDurations as $value => $label)
                        <option value="{{ $value }}" @selected(request('commission_duration') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Payment Pay</label>
                <select name="payment_frequency" class="form-select form-select-sm">
                    <option value="">All Pay Cycles</option>
                    @foreach($paymentFrequencies as $value => $label)
                        <option value="{{ $value }}" @selected(request('payment_frequency') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Payment Out</label>
                <select name="payout_frequency" class="form-select form-select-sm">
                    <option value="">All Payouts</option>
                    @foreach($payoutFrequencies as $value => $label)
                        <option value="{{ $value }}" @selected(request('payout_frequency') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-1">
                <label class="form-label small fw-semibold mb-1" style="color: var(--text-muted);">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>

            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                @if(request()->hasAny(['search', 'commission_duration', 'payment_frequency', 'payout_frequency', 'status']))
                    <a href="{{ route('admin.deposit-types.index') }}" class="btn btn-sm btn-outline-secondary" title="Reset filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="dt-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">Deposit Type &amp; Code</th>
                        <th>Commission Duration</th>
                        <th>Payment Pay</th>
                        <th>Payment Out</th>
                        <th>Calculation Mode</th>
                        <th>Linked Schemes</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($depositTypes as $type)
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="dt-code-badge">{{ $type->code }}</span>
                                    <div>
                                        <div class="fw-bold" style="color: var(--text-heading);">{{ $type->name }}</div>
                                        @if($type->description)
                                            <div class="small text-truncate" style="max-width: 240px; color: var(--text-muted);">
                                                {{ $type->description }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="dt-pill commission">
                                    <i class="bi bi-percent"></i>
                                    {{ $type->getCommissionDurationLabel() }}
                                </span>
                            </td>
                            <td>
                                <span class="dt-pill payment">
                                    <i class="bi bi-calendar2-check"></i>
                                    {{ $type->getPaymentFrequencyLabel() }}
                                </span>
                            </td>
                            <td>
                                <span class="dt-pill payout">
                                    <i class="bi bi-cash-coin"></i>
                                    {{ $type->getPayoutFrequencyLabel() }}
                                </span>
                            </td>
                            <td>
                                <span class="small fw-semibold" style="color: var(--text-body);">
                                    {{ $type->getCalculationTypeLabel() }}
                                </span>
                                <div class="small" style="color: var(--text-muted);">
                                    Unit: {{ ucfirst(strtolower((string) ($type->default_tenure_unit ?: 'YEARS'))) }}
                                </div>
                            </td>
                            <td>
                                <a href="{{ route('admin.deposit-schemes.index', ['scheme_type' => $type->code]) }}"
                                   class="dt-pill neutral text-decoration-none">
                                    <i class="bi bi-layers"></i>
                                    {{ $type->deposit_schemes_count }} {{ Str::plural('scheme', $type->deposit_schemes_count) }}
                                    <span class="text-success">({{ $type->active_schemes_count }} active)</span>
                                </a>
                            </td>
                            <td>
                                @if($type->is_active)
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
                                    <form action="{{ route('admin.deposit-types.sync-schemes', $type) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm btn-outline-info"
                                                title="Sync rules to linked Deposit Schemes">
                                            <i class="bi bi-arrow-repeat"></i>
                                        </button>
                                    </form>

                                    <a href="{{ route('admin.deposit-types.edit', $type) }}"
                                       class="btn btn-sm btn-outline-primary"
                                       title="Edit Deposit Type">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>

                                    <form action="{{ route('admin.deposit-types.toggle-status', $type) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm {{ $type->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}"
                                                title="{{ $type->is_active ? 'Deactivate' : 'Activate' }}">
                                            <i class="bi {{ $type->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                        </button>
                                    </form>

                                    <form action="{{ route('admin.deposit-types.destroy', $type) }}"
                                          method="POST"
                                          class="d-inline"
                                          onsubmit="return confirm('Delete Deposit Type {{ $type->name }} ({{ $type->code }})?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Delete Deposit Type"
                                                @disabled($type->deposit_schemes_count > 0)>
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5">
                                <div class="mb-2" style="font-size: 2rem; color: var(--text-muted);"><i class="bi bi-tags"></i></div>
                                <div class="fw-bold mb-1" style="color: var(--text-heading);">No Deposit Types Found</div>
                                <p class="small mb-3" style="color: var(--text-muted);">Create deposit types like FD, DD, RD, or Kisan to synchronize Deposit Schemes.</p>
                                <a href="{{ route('admin.deposit-types.create') }}" class="btn btn-sm btn-primary">
                                    <i class="bi bi-plus-lg me-1"></i> Create Deposit Type
                                </a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($depositTypes->hasPages())
            <div class="p-3 border-top" style="border-color: var(--border-color) !important;">
                {{ $depositTypes->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
