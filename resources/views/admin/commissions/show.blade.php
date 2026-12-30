@extends('superadmin.layouts.app')

@section('page-title', 'Commission ' . $commission->commission_number)

@section('content')
<div class="page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="page-title mb-0">{{ $commission->commission_number }}</h1>
            @if($commission->isGap())
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.75rem; border-radius:6px; padding:4px 10px;">
                    <i class="bi bi-layers-half me-1"></i>Gap Commission
                </span>
            @elseif($commission->is_override)
                <span class="badge pill-override" style="font-size:0.75rem; border-radius:6px; padding:4px 10px;">
                    <i class="bi bi-diagram-3-fill me-1"></i>{{ $commission->isSelfOverride() ? 'Regular Override' : 'Hierarchy Override' }}
                </span>
            @else
                <span class="badge pill-direct" style="font-size:0.75rem; border-radius:6px; padding:4px 10px;">
                    <i class="bi bi-person-check-fill me-1"></i>Direct Commission
                </span>
            @endif
            @if($commission->isSpot())
                <span class="badge pill-spot" style="font-size:0.75rem; border-radius:6px; padding:4px 10px;">
                    <i class="bi bi-lightning-charge-fill me-1"></i>Spot Commission
                </span>
            @else
                <span class="badge pill-regular" style="font-size:0.75rem; border-radius:6px; padding:4px 10px;">
                    <i class="bi bi-cash-stack me-1"></i>Regular Commission
                </span>
            @endif
            @php $st = strtoupper((string) $commission->status); @endphp
            @if($st === 'PENDING')
                <span class="badge-pending fs-6">PENDING</span>
            @elseif($st === 'APPROVED')
                <span class="badge-approved fs-6">APPROVED</span>
            @elseif($st === 'PAYABLE')
                <span class="badge-payable fs-6">PAYABLE</span>
            @elseif($st === 'PAID')
                <span class="badge-paid fs-6">PAID</span>
            @elseif($st === 'REJECTED')
                <span class="badge-rejected fs-6">REJECTED</span>
            @else
                <span class="badge bg-light text-dark border fs-6">{{ $st }}</span>
            @endif
        </div>
        <div class="page-breadcrumb">Commission / Details & Audit Trail / {{ $commission->commission_number }}</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('admin.commissions.voucher', $commission) }}" target="_blank" class="btn btn-outline-success btn-sm">
            <i class="bi bi-printer me-1"></i> Print Pride Voucher
        </a>
        <a href="{{ route('admin.commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to List
        </a>

        @if(auth()->check() && auth()->user()->isSuperAdmin())
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendCommissionEmailModal">
                <i class="bi bi-envelope me-1"></i> Email Agent
            </button>
        @endif

        @if(auth()->check() && (auth()->user()->isAdmin() || (!auth()->user()->isAgent() && auth()->user()->hasPermission('approve-commissions'))))
            @php
                $dueFrom = ($commission->canBeApproved() || $commission->canBeMarkedPayable() || $commission->canBePaid()) ? $commission->dueFrom() : null;
            @endphp
            @if($dueFrom)
                <span class="badge bg-secondary align-self-center">Due from {{ $dueFrom->format('d M Y') }}</span>
            @endif

            @if($commission->canBeApproved())
                @if(! $dueFrom)
                <form action="{{ route('admin.commissions.approve', $commission) }}" method="POST" class="d-inline"
                      data-confirm="Approve this commission for ₹{{ number_format($commission->calculated_amount, 2) }}?"
                      data-confirm-title="Approve Commission"
                      data-confirm-type="success"
                      data-confirm-btn="Approve">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i> Approve
                    </button>
                </form>
                @endif
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal">
                    <i class="bi bi-x-lg me-1"></i> Reject
                </button>
            @endif

            @if($commission->canBeMarkedPayable() && ! $dueFrom)
                <form action="{{ route('admin.commissions.mark-payable', $commission) }}" method="POST" class="d-inline"
                      data-confirm="Mark this commission as PAYABLE?"
                      data-confirm-title="Mark Commission as Payable"
                      data-confirm-type="success"
                      data-confirm-btn="Mark Payable">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="bi bi-wallet2 me-1"></i> Mark Payable
                    </button>
                </form>
            @endif

            @if($commission->canBePaid() && ! $dueFrom)
                <a href="{{ route('admin.commissions.pay', $commission) }}" class="btn btn-success btn-sm">
                    <i class="bi bi-credit-card me-1"></i> Process Payout
                </a>
            @endif
        @endif
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<!-- Workflow Progress Stepper -->
<div class="card mb-4">
    <div class="card-body py-3">
        @if($commission->isRejected())
            <div class="alert alert-danger mb-0 d-flex align-items-center justify-content-between">
                <div>
                    <strong><i class="bi bi-x-circle-fill me-2"></i>Commission Rejected</strong>
                    <div class="small mt-1">
                        <strong>Reason:</strong> {{ $commission->rejection_reason ?? 'Not specified' }}
                    </div>
                </div>
                <div class="text-end small">
                    <div>Rejected By: {{ $commission->rejecter?->name ?? 'Admin' }}</div>
                    <div>Date: {{ $commission->rejected_at ? $commission->rejected_at->format('d M Y, h:i A') : '—' }}</div>
                </div>
            </div>
        @else
            <div class="overflow-auto pb-1">
                <div class="d-flex justify-content-between align-items-center position-relative px-4" style="min-width: 480px;">
                <!-- Step 1: PENDING -->
                <div class="text-center position-relative" style="z-index:2;">
                    <div class="d-flex align-items-center justify-content-center mx-auto mb-1 bg-warning-subtle text-warning"
                         style="width:38px; height:38px; border:2px solid var(--status-pending, #D97706); font-weight:bold;">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <div class="small fw-bold">PENDING</div>
                    <div class="text-muted num-tabular" style="font-size:0.75rem;">{{ $commission->created_at->format('d M Y') }}</div>
                </div>

                <div class="flex-grow-1 border-top" style="border-width: 2px !important; border-color: {{ in_array($st, ['APPROVED', 'PAYABLE', 'PAID']) ? 'var(--bs-info, #0284C7)' : 'var(--border-color)' }} !important; margin: 0 -10px 20px;"></div>

                <!-- Step 2: APPROVED -->
                <div class="text-center position-relative" style="z-index:2;">
                    <div class="d-flex align-items-center justify-content-center mx-auto mb-1 {{ in_array($st, ['APPROVED', 'PAYABLE', 'PAID']) ? 'bg-info-subtle text-info' : '' }}"
                         style="width:38px; height:38px; {{ in_array($st, ['APPROVED', 'PAYABLE', 'PAID']) ? 'border:2px solid var(--bs-info, #0284C7);' : 'background:var(--surface-subtle); color:var(--text-muted); border:2px solid var(--border-strong);' }} font-weight:bold;">
                        <i class="bi {{ in_array($st, ['APPROVED', 'PAYABLE', 'PAID']) ? 'bi-check-lg' : 'bi-dash' }}"></i>
                    </div>
                    <div class="small fw-bold {{ in_array($st, ['APPROVED', 'PAYABLE', 'PAID']) ? 'text-primary' : 'text-muted' }}">APPROVED</div>
                    <div class="text-muted num-tabular" style="font-size:0.75rem;">
                        {{ $commission->approved_at ? $commission->approved_at->format('d M Y') : 'Waiting' }}
                    </div>
                </div>

                <div class="flex-grow-1 border-top" style="border-width: 2px !important; border-color: {{ in_array($st, ['PAYABLE', 'PAID']) ? '#10B981' : 'var(--border-color)' }} !important; margin: 0 -10px 20px;"></div>

                <!-- Step 3: PAYABLE -->
                <div class="text-center position-relative" style="z-index:2;">
                    <div class="d-flex align-items-center justify-content-center mx-auto mb-1 {{ in_array($st, ['PAYABLE', 'PAID']) ? 'bg-success-subtle text-success' : '' }}"
                         style="width:38px; height:38px; {{ in_array($st, ['PAYABLE', 'PAID']) ? 'border:2px solid #10B981;' : 'background:var(--surface-subtle); color:var(--text-muted); border:2px solid var(--border-strong);' }} font-weight:bold;">
                        <i class="bi {{ in_array($st, ['PAYABLE', 'PAID']) ? 'bi-wallet2' : 'bi-dash' }}"></i>
                    </div>
                    <div class="small fw-bold {{ in_array($st, ['PAYABLE', 'PAID']) ? 'text-success' : 'text-muted' }}">PAYABLE</div>
                    <div class="text-muted" style="font-size:0.75rem;">
                        {{ in_array($st, ['PAYABLE', 'PAID']) ? 'Ready' : 'Waiting' }}
                    </div>
                </div>

                <div class="flex-grow-1 border-top" style="border-width: 2px !important; border-color: {{ $st === 'PAID' ? 'var(--color-success, #10B981)' : 'var(--border-color)' }} !important; margin: 0 -10px 20px;"></div>

                <!-- Step 4: PAID -->
                <div class="text-center position-relative" style="z-index:2;">
                    <div class="d-flex align-items-center justify-content-center mx-auto mb-1 {{ $st === 'PAID' ? 'bg-success-subtle text-success' : '' }}"
                         style="width:38px; height:38px; {{ $st === 'PAID' ? 'border:2px solid var(--color-success, #10B981);' : 'background:var(--surface-subtle); color:var(--text-muted); border:2px solid var(--border-strong);' }} font-weight:bold;">
                        <i class="bi {{ $st === 'PAID' ? 'bi-check-all' : 'bi-dash' }}"></i>
                    </div>
                    <div class="small fw-bold {{ $st === 'PAID' ? 'text-success' : 'text-muted' }}">PAID</div>
                    <div class="text-muted num-tabular" style="font-size:0.75rem;">
                        {{ $commission->payment_date ? $commission->payment_date->format('d M Y') : 'Waiting' }}
                    </div>
                </div>
            </div>
            </div>
        @endif
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Commission Calculation & Traceability -->
    <div class="col-lg-8">
        <!-- Financial Calculation Breakdown Card -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3">
                <h5 class="card-title mb-0">
                    <i class="bi bi-calculator me-2" style="color:var(--color-primary);"></i>Commission Calculation Breakdown
                </h5>
            </div>
            <div class="card-body">
                <div class="row g-3 p-3 mb-0" style="background:var(--surface-subtle); border:1px solid var(--border-color);">
                    <div class="col-md-3">
                        <div class="text-muted small">Calculation Basis</div>
                        <div class="fw-bold">{{ str_replace('_', ' ', $commission->rule?->calculation_basis ?? ($commission->deposit_collection_id ? 'COLLECTION AMOUNT' : 'DEPOSIT PRINCIPAL')) }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Base Amount</div>
                        <div class="fw-bold fs-5">₹{{ number_format($commission->base_amount, 2) }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Rule Rate / Flat</div>
                        <div class="fw-bold fs-5">
                            @if($commission->rule?->commission_type === 'FIXED')
                                Flat ₹{{ number_format($commission->rate, 2) }}
                            @else
                                {{ $commission->rate }}%
                            @endif
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Calculated Commission</div>
                        <div class="fw-bold fs-4 text-success">₹{{ number_format($commission->calculated_amount, 2) }}</div>
                    </div>
                </div>

                {{-- Gap & Hierarchy Allocation Details --}}
                <div class="row g-3 mt-1 pt-3 border-top small">
                    <div class="col-md-3">
                        <div class="text-muted">Allocation Type</div>
                        <div class="mt-1">
                            <span class="{{ $commission->getAllocationTypeBadgeClass() }} text-wrap text-start lh-sm">{{ $commission->getAllocationTypeLabel() }}</span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Originating Member</div>
                        <div class="fw-semibold text-dark mt-1">
                            {{ $commission->sourceAgent?->name ?? $commission->agent?->name ?? 'N/A' }}
                            @if($commission->sourceAgent?->member_code)
                                <span class="text-muted font-monospace d-block" style="font-size:0.72rem;">{{ $commission->sourceAgent->member_code }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Original Commission Rank</div>
                        <div class="fw-semibold text-dark mt-1">{{ $commission->getOriginalRankDisplay() }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Recipient Rank</div>
                        <div class="fw-semibold text-dark mt-1">
                            @if($commission->recipient_rank_level)
                                Rank {{ $commission->recipient_rank_level }}
                                @if($commission->recipient_rank_name) ({{ $commission->recipient_rank_name }}) @endif
                            @else
                                {{ $commission->agent?->rank?->name ?? '—' }}
                            @endif
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Transaction Date</div>
                        <div class="fw-semibold text-dark mt-1">
                            {{ $commission->transaction_date ? $commission->transaction_date->format('d M Y') : $commission->created_at->format('d M Y') }}
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Missing Ranks</div>
                        <div class="fw-semibold {{ $commission->isGap() ? 'text-warning-emphasis' : 'text-muted' }} mt-1">
                            {{ $commission->getMissingRanksSummary() }}
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Allocation Reason</div>
                        <div class="text-dark mt-1">{{ $commission->allocation_reason ?? 'Standard commission calculation based on configured rank rules.' }}</div>
                    </div>
                </div>

                @php
                    $isSelfOverrideRow = $commission->isSelfOverride();
                    $directSummary = ($commission->isDirect() || $isSelfOverrideRow)
                        ? $commission->getRankComponentSummary()
                        : ['has_dual_components' => false, 'ranks_summary' => '', 'components' => []];
                @endphp
                @if($directSummary['has_dual_components'])
                <div class="mt-3 pt-3 border-top">
                    <h6 class="fw-bold small text-uppercase text-muted mb-2">
                        <i class="bi bi-layers me-1 text-success"></i>{{ $isSelfOverrideRow ? "Regular Override Breakdown ({$directSummary['ranks_summary']})" : "Direct Commission Breakdown (Cumulative {$directSummary['ranks_summary']})" }}
                    </h6>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm mb-0 align-middle">
                            <thead class="table-light small">
                                <tr>
                                    <th>Entitlement Component</th>
                                    <th class="text-end">Configured Rate</th>
                                    <th class="text-end">Allocated Amount (₹)</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @foreach($directSummary['components'] as $dc)
                                <tr>
                                    <td class="fw-semibold">
                                        Rank {{ $dc['rank_level'] }} — {{ $dc['rank_name'] }}
                                        <span class="badge {{ $dc['is_facilitator'] ? 'pill-spot' : ($dc['component_type'] === 'own_rank' ? 'pill-direct' : 'bg-info-subtle text-info-emphasis border border-info-subtle') }} ms-1" style="font-size: 0.65rem;">
                                            {{ $dc['is_facilitator'] ? 'Facilitator' : ($dc['component_type'] === 'own_rank' ? 'Own Rank' : 'Intermediate') }}
                                        </span>
                                    </td>
                                    <td class="text-end font-monospace">{{ number_format((float) $dc['rate'], 3) }}%</td>
                                    <td class="text-end font-monospace fw-semibold text-success">₹{{ number_format((float) $dc['allocated_amount'], 2) }}</td>
                                    <td class="text-muted">{{ $dc['reason'] ?: 'Rank component allocation.' }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light small fw-bold">
                                <tr>
                                    <td>{{ $isSelfOverrideRow ? 'Combined Regular Override Total' : 'Combined Direct Total' }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) $commission->rate, 3) }}%</td>
                                    <td class="text-end font-monospace text-success">₹{{ number_format((float) $commission->calculated_amount, 2) }}</td>
                                    <td class="text-muted fw-normal">{{ $isSelfOverrideRow ? 'Single regular override entry with per-rank snapshots' : 'Single direct ledger entry with per-rank snapshots' }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                @endif

                @if($commission->isGap() && is_array($commission->missing_ranks) && count($commission->missing_ranks) > 0)
                @php
                    $showGapSummary = $commission->getGapComponentSummary();
                @endphp
                <div class="mt-3 pt-3 border-top">
                    <h6 class="fw-bold small text-uppercase text-muted mb-2">
                        <i class="bi bi-layers-half me-1 text-warning"></i>
                        {{ $showGapSummary['has_own'] ? 'Combined Super Admin Own Rank + Missing Rank Breakdown' : 'Missing Rank Breakdown Covered by This Gap Commission' }}
                    </h6>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm mb-0 align-middle">
                            <thead class="table-light small">
                                <tr>
                                    <th>Rank Component</th>
                                    <th class="text-end">Configured Rate</th>
                                    <th class="text-end">Allocated Amount (₹)</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @foreach($commission->missing_ranks as $mr)
                                <tr>
                                    <td class="fw-semibold">Rank {{ $mr['rank_level'] ?? '?' }} — {{ $mr['rank_name'] ?? 'Rank' }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) ($mr['rate'] ?? 0), 3) }}%</td>
                                    <td class="text-end font-monospace fw-semibold text-success">₹{{ number_format((float) ($mr['amount'] ?? 0), 2) }}</td>
                                    <td class="text-muted">{{ $mr['reason'] ?? 'Vacant rank collected by next eligible higher-ranking member.' }}</td>
                                </tr>
                                @endforeach
                                @if($showGapSummary['has_own'])
                                <tr class="table-light">
                                    <td class="fw-semibold">
                                        Rank {{ $showGapSummary['own_rank_level'] }} — {{ $showGapSummary['own_rank_name'] }}
                                        <span class="badge pill-dd ms-1" style="font-size: 0.65rem;">Super Admin Own</span>
                                    </td>
                                    <td class="text-end font-monospace">{{ number_format($showGapSummary['own_rate'], 3) }}%</td>
                                    <td class="text-end font-monospace fw-semibold text-success">₹{{ number_format($showGapSummary['own_amount'], 2) }}</td>
                                    <td class="text-muted">Super Admin apex rank commission combined into this ledger record.</td>
                                </tr>
                                @endif
                            </tbody>
                            @if($showGapSummary['has_own'])
                            <tfoot class="table-light small fw-bold">
                                <tr>
                                    <td>Combined Total ({{ $commission->getOriginalRankDisplay() }})</td>
                                    <td class="text-end font-monospace">{{ number_format((float) $commission->rate, 3) }}%</td>
                                    <td class="text-end font-monospace text-success">₹{{ number_format((float) $commission->calculated_amount, 2) }}</td>
                                    <td class="text-muted fw-normal">Single combined payout for Super Admin</td>
                                </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
                @endif
            </div>
        </div>

        @if(isset($transactionBreakdown) && ($transactionBreakdown['rank_allocations']->isNotEmpty() || $transactionBreakdown['commissions']->count() > 1))
        <!-- Full Transaction Commission Distribution Breakdown -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="card-title mb-0">
                    <i class="bi bi-diagram-3 me-2" style="color:var(--color-primary);"></i>Transaction Distribution Breakdown
                </h5>
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Direct: ₹{{ number_format($transactionBreakdown['direct_total'], 2) }}</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Override: ₹{{ number_format($transactionBreakdown['override_total'], 2) }}</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Gap: ₹{{ number_format($transactionBreakdown['gap_total'], 2) }}</span>
                    <span class="badge bg-dark text-white">Total: ₹{{ number_format($transactionBreakdown['grand_total'], 2) }}</span>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light small">
                            <tr>
                                <th class="ps-3">Original Rank</th>
                                <th>Recipient</th>
                                <th>Recipient Rank</th>
                                <th>Type</th>
                                <th class="text-end">Rate</th>
                                <th class="text-end">Allocated (₹)</th>
                                <th class="text-center">Status</th>
                                <th class="pe-3">Allocation Reason</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            @forelse($transactionBreakdown['rank_allocations'] as $alloc)
                            <tr class="{{ $alloc->status === 'REVERSED' ? 'opacity-50' : '' }} {{ (int) $alloc->commission_ledger_id === (int) $commission->id ? 'table-active' : '' }}">
                                <td class="ps-3 fw-semibold">
                                    Rank {{ $alloc->original_rank_level }} — {{ $alloc->original_rank_name }}
                                </td>
                                <td>
                                    @if($alloc->commission)
                                        <a href="{{ route('admin.commissions.show', $alloc->commission) }}" class="text-decoration-none fw-medium">
                                            {{ $alloc->recipientAgent?->name ?? 'N/A' }}
                                        </a>
                                    @else
                                        {{ $alloc->recipientAgent?->name ?? 'N/A' }}
                                    @endif
                                </td>
                                <td>Rank {{ $alloc->recipient_rank_level }} — {{ $alloc->recipient_rank_name }}</td>
                                <td>
                                    @if($alloc->is_gap)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">GAP</span>
                                    @elseif((int) $alloc->recipient_agent_id === (int) $alloc->originating_agent_id)
                                        <span class="badge pill-direct">DIRECT</span>
                                    @else
                                        <span class="badge pill-override">OVERRIDE</span>
                                    @endif
                                </td>
                                <td class="text-end font-monospace">{{ number_format((float) $alloc->rate, 3) }}%</td>
                                <td class="text-end font-monospace fw-bold {{ $alloc->status === 'REVERSED' ? 'text-decoration-line-through text-muted' : 'text-success' }}">
                                    ₹{{ number_format((float) $alloc->allocated_amount, 2) }}
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $alloc->status === 'REVERSED' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }}">{{ $alloc->status }}</span>
                                </td>
                                <td class="pe-3 text-muted">{{ $alloc->allocation_reason ?: '—' }}</td>
                            </tr>
                            @empty
                                @foreach($transactionBreakdown['commissions'] as $sib)
                                <tr class="{{ (int) $sib->id === (int) $commission->id ? 'table-active' : '' }}">
                                    <td class="ps-3">{{ $sib->getOriginalRankDisplay() }}</td>
                                    <td><a href="{{ route('admin.commissions.show', $sib) }}" class="text-decoration-none">{{ $sib->agent?->name ?? 'N/A' }}</a></td>
                                    <td>{{ $sib->recipient_rank_name ?? $sib->agent?->rank?->name ?? '—' }}</td>
                                    <td><span class="{{ $sib->getAllocationTypeBadgeClass() }}">{{ $sib->getAllocationTypeLabel() }}</span></td>
                                    <td class="text-end font-monospace">{{ number_format((float) $sib->rate, 2) }}%</td>
                                    <td class="text-end font-monospace fw-bold text-success">₹{{ number_format((float) $sib->calculated_amount, 2) }}</td>
                                    <td class="text-center"><span class="{{ $sib->getStatusBadgeClass() }}">{{ $sib->status }}</span></td>
                                    <td class="pe-3 text-muted">{{ $sib->allocation_reason ?: '—' }}</td>
                                </tr>
                                @endforeach
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        <!-- Traceability: Source Collection & Deposit Card -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3">
                <h5 class="card-title mb-0">
                    <i class="bi bi-link-45deg me-2" style="color:var(--color-accent);"></i>Traceable Origin (Collection & Deposit)
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <tbody>
                            @if($commission->collection)
                            <tr>
                                <th style="width:220px;" class="text-muted">Source Collection:</th>
                                <td>
                                    <span class="fw-bold text-dark">{{ $commission->collection->collection_number }}</span>
                                    <span class="badge bg-secondary ms-2">{{ $commission->collection->status }}</span>
                                </td>
                            </tr>
                            <tr>
                                <th class="text-muted">Collection Due Date:</th>
                                <td>{{ $commission->collection->due_date ? $commission->collection->due_date->format('d M Y') : '—' }}</td>
                            </tr>
                            <tr>
                                <th class="text-muted">Collection Payment Amount:</th>
                                <td class="fw-semibold text-success">₹{{ number_format($commission->collection->paid_amount, 2) }}</td>
                            </tr>
                            <tr>
                                <th class="text-muted">Collection Payment Date:</th>
                                <td>{{ $commission->collection->collection_date ? $commission->collection->collection_date->format('d M Y') : '—' }}</td>
                            </tr>
                            @else
                            <tr>
                                <th style="width:220px;" class="text-muted">Source Collection:</th>
                                <td class="text-muted fst-italic">Legacy / Direct Deposit Record</td>
                            </tr>
                            @endif

                            <tr>
                                <th class="text-muted">Source Lead:</th>
                                <td>
                                    @php $resolvedLead = $commission->lead ?? $commission->deposit?->lead; @endphp
                                    @if($resolvedLead)
                                        <a href="{{ route('admin.leads.show', $resolvedLead) }}" class="fw-bold text-decoration-none" style="color:var(--color-primary);">
                                            Lead #{{ $resolvedLead->id }} — {{ $resolvedLead->name }}
                                        </a>
                                        <span class="ms-2 badge bg-light text-dark border">{{ $resolvedLead->status }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th class="text-muted">Deposit Account:</th>
                                <td>
                                    @if($commission->deposit)
                                        <a href="{{ route('admin.deposits.show', $commission->deposit) }}" class="fw-bold text-decoration-none" style="color:var(--color-primary);">
                                            {{ $commission->deposit->deposit_number }}
                                        </a>
                                        <span class="ms-2 text-muted">({{ $commission->deposit->scheme->name ?? 'Scheme' }})</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                            @if($commission->deposit && $commission->payout_year)
                            @php
                                $showSched = \App\Services\CommissionService::describeScheduleEntry($commission, $commission->deposit);
                            @endphp
                            <tr>
                                <th class="text-muted">Tenure Payout Schedule:</th>
                                <td>
                                    <span class="badge bg-primary text-white">Year {{ $commission->payout_year }}</span>
                                    @if($showSched['month_number'] !== null)
                                        <span class="badge bg-dark text-white ms-1">Month {{ $showSched['month_number'] }} &bull; {{ $showSched['period_label'] }}</span>
                                    @else
                                        <span class="badge bg-light text-dark border ms-1">{{ $showSched['short_label'] }}</span>
                                    @endif
                                    <span class="text-muted ms-2">(of {{ $commission->deposit->getFormattedTenure() }} Tenure)</span>
                                </td>
                            </tr>
                            @endif
                            <tr>
                                <th class="text-muted">Customer:</th>
                                <td>
                                    <strong>{{ $commission->customer?->name ?? 'N/A' }}</strong>
                                    @if($commission->customer?->mobile)
                                        <span class="text-muted ms-2 font-monospace">({{ $commission->customer->mobile }})</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th class="text-muted">Branch:</th>
                                <td>{{ $commission->branch?->name ?? 'N/A' }} ({{ $commission->branch?->code ?? '' }})</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Audit Trail / Timeline Card -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3">
                <h5 class="card-title mb-0">
                    <i class="bi bi-clock-history me-2" style="color:var(--color-secondary);"></i>Audit Trail & Event History
                </h5>
            </div>
            <div class="card-body">
                @if($commission->auditLogs->isNotEmpty())
                    <ul class="list-unstyled mb-0">
                        @foreach($commission->auditLogs as $log)
                            <li class="pb-3 mb-3 border-bottom d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-bold small">{{ $log->description ?? $log->event }}</div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        By <strong>{{ $log->user->name ?? 'System' }}</strong>
                                        @if($log->ip_address) &bull; IP: {{ $log->ip_address }} @endif
                                    </div>
                                </div>
                                <div class="text-end text-muted small" style="white-space:nowrap;">
                                    {{ $log->created_at->format('d M Y, h:i A') }}
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="text-muted small py-2">
                        <i class="bi bi-info-circle me-1"></i> Commission created on {{ $commission->created_at->format('d M Y, h:i A') }}.
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Right Column: Agent & Rule Details & Payment Info -->
    <div class="col-lg-4">
        <!-- Agent Details Card -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3">
                <h5 class="card-title mb-0">
                    <i class="bi bi-person-badge me-2" style="color:var(--color-primary);"></i>Agent Profile
                </h5>
            </div>
            <div class="card-body">
                <h6 class="fw-bold mb-1">{{ $commission->agent?->name ?? 'N/A' }}</h6>
                <div class="small text-muted mb-3">{{ $commission->agent?->member_code ?? $commission->agent?->agent_id ?? $commission->member_code ?? '—' }}</div>

                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Rank:</span>
                    <span class="fw-semibold">{{ $commission->agent?->rank?->name ?? 'Standard' }}</span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Agent Status:</span>
                    @if($commission->agent?->trashed())
                        <span class="text-danger fw-bold">DELETED</span>
                    @elseif($commission->agent)
                        <span class="{{ $commission->agent->isActive() ? 'text-success fw-bold' : 'text-danger' }}">
                            {{ $commission->agent->status ?? 'ACTIVE' }}
                        </span>
                    @else
                        <span class="text-muted">N/A</span>
                    @endif
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Phone:</span>
                    <span>{{ $commission->agent?->phone ?? '—' }}</span>
                </div>
                <div class="d-flex justify-content-between py-1 small">
                    <span class="text-muted">Branch:</span>
                    <span>{{ $commission->agent?->branch?->name ?? $commission->branch?->name ?? '—' }}</span>
                </div>
            </div>
        </div>

        <!-- Commission Rule Details Card -->
        <div class="card mb-4">
            <div class="card-header bg-transparent py-3">
                <h5 class="card-title mb-0">
                    <i class="bi bi-sliders me-2" style="color:var(--color-accent);"></i>Applied Rule
                </h5>
            </div>
            <div class="card-body">
                @if($commission->rule)
                    <h6 class="fw-bold mb-1 text-dark">
                        {{ $commission->rule->name }}
                    </h6>
                    <div class="small text-muted mb-3">Code: <code>{{ $commission->rule->code }}</code></div>

                    <div class="d-flex justify-content-between py-1 border-bottom small">
                        <span class="text-muted">Type:</span>
                        <span class="fw-semibold">{{ $commission->rule->commission_type }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 border-bottom small">
                        <span class="text-muted">Configured Rate:</span>
                        <span class="fw-semibold">{{ $commission->rule->rate }}{{ $commission->rule->commission_type === 'PERCENTAGE' ? '%' : ' (Flat)' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small">
                        <span class="text-muted">Rule Status:</span>
                        <span class="{{ strtoupper((string) $commission->rule->status) === 'ACTIVE' ? 'badge-active' : 'badge-inactive' }}">{{ $commission->rule->status }}</span>
                    </div>
                @else
                    <div class="text-muted small">Standard Default Commission Calculation</div>
                @endif
            </div>
        </div>

        <!-- Payout Record Card (if PAID) -->
        @if($commission->isPaid())
        <div class="card mb-4 border-success">
            <div class="card-header bg-success text-white py-2">
                <h6 class="card-title mb-0 text-white">
                    <i class="bi bi-check-circle me-1"></i> Payment Settlement Record
                </h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Payment Date:</span>
                    <span class="fw-bold">{{ $commission->payment_date ? $commission->payment_date->format('d M Y') : '—' }}</span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Amount Paid:</span>
                    <span class="fw-bold text-success fs-6">₹{{ number_format($commission->net_payable_amount, 2) }}</span>
                </div>
                @if((float) $commission->clawback_deducted_amount > 0)
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Clawback Recovered:</span>
                    <span class="fw-semibold text-danger">₹{{ number_format((float) $commission->clawback_deducted_amount, 2) }}</span>
                </div>
                @endif
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Payment Method:</span>
                    <span class="fw-semibold">{{ $commission->payment_method ?? 'BANK_TRANSFER' }}</span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Reference #:</span>
                    <span><code>{{ $commission->reference_number ?? '—' }}</code></span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-muted">Disbursed By:</span>
                    <span>{{ $commission->payer?->name ?? 'Admin' }}</span>
                </div>
                @if($commission->notes)
                <div class="py-2 small">
                    <span class="text-muted d-block">Notes:</span>
                    <em>{{ $commission->notes }}</em>
                </div>
                @endif
            </div>
        </div>
        @endif
    </div>
</div>

<!-- Modal for Rejection -->
@if($commission->canBeRejected() && auth()->check() && (auth()->user()->isAdmin() || (!auth()->user()->isAgent() && auth()->user()->hasPermission('approve-commissions'))))
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('admin.commissions.reject', $commission) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Reject Commission [{{ $commission->commission_number }}]</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">
                        Rejecting this commission will mark it as permanently rejected and record your identity and reason in the audit trail.
                    </p>
                    <div class="mb-3">
                        <label class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" class="form-control" rows="4" required placeholder="Explain why this commission is being rejected..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if(auth()->check() && auth()->user()->isSuperAdmin())
<div class="modal fade" id="sendCommissionEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('superadmin.mail-delivery.commissions.send', $commission) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-envelope text-primary me-1"></i> Email Commission Update — {{ $commission->commission_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Recipient Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ $commission->agent?->email }}" class="form-control form-control-sm" required placeholder="agent@example.com">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Custom Note (Optional)</label>
                        <textarea name="custom_message" class="form-control form-control-sm" rows="2" maxlength="1000" placeholder="Optional message for the agent..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i> Send Email</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection
