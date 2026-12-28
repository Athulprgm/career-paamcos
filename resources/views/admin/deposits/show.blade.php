@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Account: ' . $deposit->deposit_number)

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Deposit Account: {{ $deposit->deposit_number }}</h1>
        <div class="page-breadcrumb">Deposit Operations / All Deposits / {{ $deposit->deposit_number }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        {{-- Staff / Officer Verification Action --}}
        @if($deposit->status === 'PENDING_APPROVAL')
            @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits') || auth()->user()->hasPermission('verify-deposits'))
                @if(!$deposit->isVerified())
                    <button type="button" class="btn btn-primary btn-sm"
                            data-bs-toggle="modal" data-bs-target="#verifyDepositModal">
                        <i class="bi bi-shield-check me-1"></i> Verify Application
                    </button>
                @endif
                <button type="button" class="btn btn-outline-warning btn-sm text-dark"
                        data-bs-toggle="modal" data-bs-target="#returnCorrectionModal">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Return to Maker for Rectification
                </button>
            @endif
        @endif

        {{-- Final Approval Action (Admins only) --}}
        @if(auth()->user()->isAdmin())
            @if($deposit->canBeApproved())
                <form action="{{ route('admin.deposits.approve', $deposit) }}" method="POST" class="d-inline"
                      data-confirm="Confirm approval for deposit account {{ $deposit->deposit_number }}?"
                      data-confirm-title="Authorize Deposit Account"
                      data-confirm-type="success"
                      data-confirm-btn="Authorize Deposit">
                    @csrf
                    <button type="submit" class="btn btn-dark btn-sm">
                        <i class="bi bi-check-circle me-1"></i> Authorize & Approve Deposit
                    </button>
                </form>
            @endif
        @endif

        {{-- Rejection Action --}}
        @if($deposit->status === 'PENDING_APPROVAL')
            @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits'))
                <button type="button" class="btn btn-outline-danger btn-sm"
                        data-bs-toggle="modal" data-bs-target="#rejectModal">
                    <i class="bi bi-x-circle me-1"></i> Reject Application
                </button>
            @endif
        @endif

            @if(auth()->user()->isAdmin())
                @if($deposit->canBeActivated())
                    <form action="{{ route('admin.deposits.activate', $deposit) }}" method="POST" class="d-inline"
                          data-confirm="Activate deposit account {{ $deposit->deposit_number }}?"
                          data-confirm-title="Activate Deposit Account"
                          data-confirm-type="success"
                          data-confirm-btn="Activate Deposit">
                        @csrf
                        <button type="submit" class="btn btn-dark btn-sm">
                            <i class="bi bi-lightning-charge me-1"></i> Direct Account Activation
                        </button>
                    </form>
                @endif

                @if($deposit->canBeMatured() && (! $deposit->maturity_date || ! $deposit->maturity_date->isFuture()))
                    <form action="{{ route('admin.deposits.mature', $deposit) }}" method="POST" class="d-inline"
                          data-confirm="Mark deposit account {{ $deposit->deposit_number }} as MATURED?"
                          data-confirm-title="Mature Deposit Account"
                          data-confirm-type="info"
                          data-confirm-btn="Mark Matured">
                        @csrf
                        <button type="submit" class="btn btn-info text-dark btn-sm">
                            <i class="bi bi-calendar-check me-1"></i> Mark Matured
                        </button>
                    </form>
                @endif
            @endif

        {{-- Official Voucher Print --}}
        <a href="{{ route('admin.deposits.voucher', $deposit) }}" target="_blank" class="btn btn-outline-success btn-sm">
            <i class="bi bi-printer me-1"></i> Print Voucher
        </a>

        @if($deposit->canBeClosed() && ! auth()->user()->isAgent())
            <a href="#settlementPreviewSection" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-calculator me-1"></i> Close Deposit
            </a>
        @endif

        {{-- Edit Deposit Action --}}
        @if(!auth()->user()->isAgent() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('create-deposits') || auth()->user()->hasPermission('manage-deposits')))
            @if(!in_array($deposit->status, ['CLOSED', 'MATURED', 'REJECTED'], true) || auth()->user()->isSuperAdmin())
                <a href="{{ route('admin.deposits.edit', $deposit) }}" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-pencil-square me-1"></i> Modify Account Terms
                </a>
            @endif
        @endif

        {{-- Super Admin Manual Email Action --}}
        @if(auth()->check() && auth()->user()->isSuperAdmin())
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendDepositEmailModal">
                <i class="bi bi-envelope-paper me-1"></i> Send Email
            </button>
        @endif

        {{-- Delete Deposit Action --}}
        @if(!auth()->user()->isAgent() && (auth()->user()->isSuperAdmin() || auth()->user()->isAdmin() || auth()->user()->hasPermission('delete-deposits')))
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteDepositModal">
                <i class="bi bi-trash me-1"></i> Delete Account Record
            </button>
        @endif

        @if(auth()->user()->isAgent())
            <a href="{{ route('admin.commissions.index') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Commissions
            </a>
        @else
            <a href="{{ route('admin.deposits.index') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Deposit Accounts
            </a>
        @endif
    </div>
</div>

@php
    $isKspDeposit = $deposit->isKsp();
    $kspDetails = $isKspDeposit ? $deposit->getKspDetails() : null;
    $customerKyc = $deposit->customer?->kyc;
    $canRequestSettlement = ! auth()->user()->isAgent() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits') || auth()->user()->hasPermission('verify-deposits'));
    $canApproveSettlement = auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin();
@endphp

<div class="row g-3">
    <!-- Main Left Column -->
    <div class="col-lg-8">
        <!-- Account Overview Card -->
        <div class="card mb-3">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <h5 class="card-title mb-0 fs-6 fw-bold">Account Master Record & Contract Summary</h5>
                    <span class="badge bg-secondary text-white">{{ $deposit->deposit_type ?? $deposit->scheme?->scheme_type ?? 'FD' }}</span>
                    @if($isKspDeposit)
                        <span class="badge bg-success-subtle text-success border border-success-subtle">KSP</span>
                    @endif
                </div>
                <span class="{{ $deposit->getStatusBadgeClass() }} fs-7">
                    {{ str_replace('_', ' ', $deposit->status) }}
                </span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-4">
                        <div class="text-muted small">Deposit Account Number</div>
                        <div class="fw-bold fs-6 text-dark">{{ $deposit->deposit_number }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted small">{{ $isKspDeposit ? 'Annual Deposit Amount' : 'Principal Deposit Amount' }}</div>
                        <div class="fw-bold fs-5 text-dark">
                            ₹{{ number_format($deposit->amount, 2) }}{{ $isKspDeposit ? ' / yr' : '' }}
                        </div>
                        @if($isKspDeposit && $kspDetails)
                            <small class="text-muted" style="font-size:0.75rem;">Total Deposit ({{ $kspDetails['deposit_period'] }} {{ $kspDetails['deposit_period'] === 1 ? 'Yr' : 'Yrs' }}): ₹{{ number_format($kspDetails['total_deposited'], 2) }}</small>
                        @endif
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted small">Deposit Product / Scheme</div>
                        <div class="fw-semibold">{{ $deposit->scheme?->name ?? 'N/A' }} ({{ $deposit->scheme?->code }})</div>
                    </div>

                    <div class="col-12"><hr class="my-2"></div>

                    <div class="col-sm-4">
                        <div class="text-muted small">Account Value Date</div>
                        <div class="fw-semibold">{{ $deposit->start_date?->format('d M Y') ?? 'N/A' }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted small">{{ $isKspDeposit ? 'Deposit Period & Return Window' : 'Deposit Tenor & Collection Frequency' }}</div>
                        @if($isKspDeposit && $kspDetails)
                            <div class="fw-semibold">{{ $kspDetails['deposit_period'] }} {{ $kspDetails['deposit_period'] === 1 ? 'Year' : 'Years' }} ({{ $kspDetails['window_label'] }})</div>
                        @else
                            <div class="fw-semibold">{{ $deposit->tenure }} {{ ucfirst(strtolower($deposit->tenure_unit)) }} ({{ str_replace('_', ' ', $deposit->collection_frequency) }})</div>
                        @endif
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted small">{{ $isKspDeposit ? 'Deposit Period End Date' : 'Scheduled Maturity Date' }}</div>
                        <div class="fw-bold text-dark fs-6">{{ $deposit->maturity_date?->format('d M Y') ?? 'N/A' }}</div>
                    </div>

                    <div class="col-sm-4">
                        @if($isKspDeposit && $kspDetails)
                            <div class="text-muted small">Insurance Coverage</div>
                            <div class="fw-bold text-primary fs-6">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['insurance_coverage'], 2) }}</div>
                            <small class="text-muted" style="font-size:0.75rem;">KSP Plan ({{ $kspDetails['return_frequency'] }} Return)</small>
                        @else
                            <div class="text-muted small">Contracted Interest Rate (% p.a.)</div>
                            @if($deposit->isDouble())
                                <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1">
                                    <i class="bi bi-stars text-warning me-1"></i>Maturity Doubling Plan (2x Principal)
                                </span>
                            @else
                                <div class="fw-semibold text-success">
                                    {{ number_format($deposit->interest_rate ?? $deposit->scheme?->interest_rate ?? 0, 2) }}% p.a.
                                    @if($deposit->isSeniorCitizen())
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size: 0.75rem;">
                                            <i class="bi bi-person-heart me-1"></i>Senior Citizen
                                        </span>
                                    @endif
                                </div>
                            @endif
                        @endif
                    </div>
                    <div class="col-sm-4">
                        @if($isKspDeposit && $kspDetails)
                            <div class="text-muted small">Projected Net Gain / Benefit</div>
                            <div class="fw-bold text-success fs-6">₹{{ number_format($kspDetails['net_gain'], 2) }}</div>
                            <small class="text-muted" style="font-size:0.75rem;">Annual Return: ₹{{ number_format($kspDetails['annual_return_amount'], 2) }} / yr</small>
                        @else
                            <div class="text-muted small">{{ $deposit->isDouble() ? 'Contracted Doubling Yield (+100%)' : 'Projected Accrued Interest' }}</div>
                            <div class="fw-bold text-success fs-6">₹{{ number_format($deposit->estimated_interest, 2) }}</div>
                            <small class="text-muted" style="font-size:0.75rem;">(Rounded: ₹{{ number_format(round($deposit->estimated_interest)) }})</small>
                        @endif
                    </div>
                    <div class="col-sm-4">
                        @if($isKspDeposit && $kspDetails)
                            <div class="text-muted small">Estimated Total KSP Return</div>
                            <div class="fw-bold text-primary fs-5">₹{{ number_format($deposit->maturity_amount ?? $kspDetails['total_return'], 2) }}</div>
                            <small class="text-muted" style="font-size:0.75rem;">{{ $kspDetails['return_years_count'] }} {{ $kspDetails['return_years_count'] === 1 ? 'Payout' : 'Payouts' }} ({{ $kspDetails['window_label'] }})</small>
                        @else
                            <div class="text-muted small">Estimated Gross Maturity Payout</div>
                            <div class="fw-bold text-primary fs-5">₹{{ number_format($deposit->maturity_amount ?? ($deposit->amount + $deposit->estimated_interest), 2) }}</div>
                            <small class="text-muted" style="font-size:0.75rem;">{{ $deposit->isDouble() ? '(Doubled Payout: 2x Principal)' : '(Rounded: ₹'.number_format(round($deposit->maturity_amount ?? ($deposit->amount + $deposit->estimated_interest))).')' }}</small>
                        @endif
                    </div>

                    <div class="col-12"><hr class="my-2"></div>

                    <div class="col-sm-4">
                        <div class="text-muted small">Remittance / Payment Method</div>
                        <div class="fw-semibold"><span class="badge bg-light text-dark border">{{ str_replace('_', ' ', $deposit->payment_mode ?? 'CASH') }}</span></div>
                    </div>
                    @if($deposit->payment_reference)
                    <div class="col-sm-4">
                        <div class="text-muted small">Transaction Reference / UTR Number</div>
                        <div class="fw-semibold font-monospace small">{{ $deposit->payment_reference }}</div>
                    </div>
                    @endif
                    <div class="col-sm-4">
                        <div class="text-muted small">Funds Realization Date</div>
                        <div class="fw-semibold">{{ $deposit->deposit_date ? \Carbon\Carbon::parse($deposit->deposit_date)->format('d M Y') : '—' }}</div>
                    </div>

                    @if($deposit->auto_renewal && $deposit->auto_renewal !== 'NONE')
                    <div class="col-sm-4">
                        <div class="text-muted small">Standing Instruction (Auto-Rollover)</div>
                        <div class="fw-semibold text-secondary small">{{ str_replace('_', ' ', $deposit->auto_renewal) }}</div>
                    </div>
                    @endif
                    @if($deposit->payout_frequency && $deposit->payout_frequency !== 'AT_MATURITY')
                    <div class="col-sm-4">
                        <div class="text-muted small">Periodic Interest Payout Mandate</div>
                        <div class="fw-semibold text-secondary small">{{ str_replace('_', ' ', $deposit->payout_frequency) }}</div>
                    </div>
                    @endif
                    <div class="col-sm-4">
                        <div class="text-muted small">Account Lifecycle Status</div>
                        <div><span class="{{ $deposit->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $deposit->status) }}</span></div>
                    </div>

                    @if($deposit->rejection_reason)
                    <div class="col-12">
                        <div class="p-3 bg-light border border-danger-subtle text-danger">
                            <strong class="d-block mb-1"><i class="bi bi-x-octagon me-1"></i> Application Rejection Remarks:</strong>
                            {{ $deposit->rejection_reason }}
                            @if($deposit->rejecter)
                                <div class="mt-1 small text-muted">Rejected by {{ $deposit->rejecter->name }} on {{ $deposit->rejected_at?->format('d M Y, h:i A') }}</div>
                            @endif
                        </div>
                    </div>
                    @endif

                    @if($deposit->notes)
                    <div class="col-12">
                        <div class="text-muted small">Operational Notes / Remarks</div>
                        <div class="text-secondary small bg-light p-2">{{ $deposit->notes }}</div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if($isKspDeposit && $kspDetails)
        <!-- KSP Plan, Insurance Coverage & Return Schedule Card -->
        <div class="card mb-3 border border-success-subtle" id="ksp_deposit_details_card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-check text-success fs-5"></i>
                    <h6 class="card-title mb-0 fw-bold">KSP Plan, Insurance Coverage &amp; Return Schedule</h6>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Kissan Samrudhi Plan (KSP)</span>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Annual Deposit</div>
                        <div class="fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['annual_deposit_amount'], 2) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Deposit Period</div>
                        <div class="fw-semibold num-tabular">{{ $kspDetails['deposit_period'] }} {{ $kspDetails['deposit_period'] === 1 ? 'Year' : 'Years' }}</div>
                        <small class="text-muted">Total: ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['total_deposited'], 2) }}</small>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Insurance Coverage</div>
                        <div class="fw-bold text-primary num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['insurance_coverage'], 2) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Annual Return</div>
                        <div class="fw-bold text-success num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['annual_return_amount'], 2) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Return Start Year</div>
                        <div class="fw-semibold">{{ \App\Models\DepositScheme::formatOrdinalYear($kspDetails['return_start_year']) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Return End Year</div>
                        <div class="fw-semibold">{{ \App\Models\DepositScheme::formatOrdinalYear($kspDetails['return_end_year']) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Return Frequency</div>
                        <div class="fw-semibold">{{ $kspDetails['return_frequency'] }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Premature Withdrawal</div>
                        <div class="fw-semibold">{{ $kspDetails['premature_withdrawal'] }}</div>
                    </div>
                </div>

                <div class="p-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div class="fw-semibold small text-dark">
                            <i class="bi bi-calendar-range text-success me-1"></i>Projected Payout Schedule ({{ $kspDetails['window_label'] }})
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle num-tabular">
                            Total Return: ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['total_return'], 2) }} ({{ $kspDetails['return_years_count'] }} {{ $kspDetails['return_years_count'] === 1 ? 'Payout' : 'Payouts' }})
                        </span>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        @for($yr = $kspDetails['return_start_year']; $yr <= min($kspDetails['return_end_year'], $kspDetails['return_start_year'] + 29); $yr++)
                            <span class="badge bg-white text-dark border font-monospace num-tabular px-2 py-1" style="font-size:0.74rem;">
                                {{ \App\Models\DepositScheme::formatOrdinalYear($yr) }}: <strong class="text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($kspDetails['annual_return_amount'], 2) }}</strong>
                            </span>
                        @endfor
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Sourced from Lead Card --}}
        @if($deposit->lead)
        <div class="card mb-3 border border-primary-subtle">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-person-lines-fill text-primary fs-5"></i>
                    <h6 class="card-title mb-0 fw-bold">Lead Attribution & Customer Acquisition</h6>
                </div>
                <a href="{{ route('admin.leads.show', $deposit->lead) }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-eye me-1"></i> View Lead Profile
                </a>
            </div>
            <div class="card-body p-3">
                <div class="row g-2">
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">PROSPECTIVE CUSTOMER</small>
                        <div class="fw-bold text-dark fs-6">{{ $deposit->lead->name }}</div>
                        <div class="text-muted small"><i class="bi bi-telephone me-1"></i>{{ $deposit->lead->mobile }}</div>
                    </div>
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">SOURCING ADVISOR / AGENT</small>
                        <div class="fw-bold text-dark fs-6">{{ $deposit->lead->agent?->name ?? '—' }}</div>
                        <div class="text-muted small">{{ $deposit->lead->agent?->rank?->name ?? 'Advisor' }} &bull; Branch: {{ $deposit->lead->branch?->name }}</div>
                    </div>
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">ACQUISITION STATUS</small>
                        <div>
                            <span class="{{ $deposit->lead->getStatusBadgeClass() }}">{{ $deposit->lead->status }}</span>
                        </div>
                        <small class="text-muted">Acquired On {{ $deposit->lead->created_at?->format('d M Y') }}</small>
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Early Closure & Payout Calculator Card --}}
        @if($deposit->canBeClosed() || $deposit->settlements->isNotEmpty())
        @php
            $spTypeLabels = [
                'PREMATURE_BEFORE_ELIGIBILITY' => 'Early Closure (Before Minimum Period)',
                'PREMATURE_ELIGIBLE' => 'Early Closure (Eligible)',
                'MATURITY' => 'Maturity Payout',
            ];
            $initialTypeLabel = $settlementPreview
                ? ($spTypeLabels[$settlementPreview['settlement_type']] ?? str_replace('_', ' ', $settlementPreview['settlement_type']))
                : '';
            $initialRuleNote = '';
            if ($settlementPreview && $settlementPreview['allowed']) {
                if (! $settlementPreview['is_premature']) {
                    $initialRuleNote = 'Deposit has reached maturity — maturity payout on the amount collected applies.';
                } elseif ($settlementPreview['settlement_type'] === 'PREMATURE_BEFORE_ELIGIBILITY') {
                    $initialRuleNote = "Closed before the {$settlementPreview['holding_period_months']}-month minimum period — {$settlementPreview['deduction_percent']}% deducted from principal, no interest.";
                } elseif ((float) $settlementPreview['effective_rate_decimal'] <= 0) {
                    $initialRuleNote = "Minimum period ({$settlementPreview['holding_period_months']} months) completed — full principal returned with no deduction.";
                } else {
                    $initialRuleNote = "Minimum period ({$settlementPreview['holding_period_months']} months) completed — {$settlementPreview['effective_rate_decimal']}% early closure interest applied.";
                }
            }
            $hasCommImpact = $settlementPreview && (
                ($settlementPreview['commission_impact']['unpaid_count'] ?? 0) > 0
                || ($settlementPreview['commission_impact']['paid_clawback_count'] ?? 0) > 0
            );
        @endphp
        <div class="card mb-3 border" id="settlementPreviewSection">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-calculator text-primary fs-5"></i>
                    <h6 class="card-title mb-0 fw-bold">{{ $deposit->canBeClosed() ? 'Close Deposit & Payout Calculator' : 'Closure & Payout Summary' }}</h6>
                </div>
                @if($completedSettlement)
                    <a href="{{ route('admin.deposits.settlements.voucher', [$deposit, $completedSettlement]) }}" target="_blank" class="btn btn-sm btn-success">
                        <i class="bi bi-printer me-1"></i> Print Closure Voucher
                    </a>
                @elseif($settlementPreview && $settlementPreview['allowed'])
                    <span id="sp_type_badge" class="badge {{ $settlementPreview['is_premature'] ? 'bg-warning text-dark' : 'bg-success text-white' }}">
                        {{ $initialTypeLabel }}
                    </span>
                @elseif($settlementPreview)
                    <span id="sp_type_badge" class="badge bg-danger text-white">Not Allowed</span>
                @endif
            </div>
            <div class="card-body">
                @if($deposit->canBeClosed() && $settlementPreview)
                    <!-- Step 1: Pick Date & See Rule -->
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-sm-5 col-md-4">
                            <label for="settlement_closure_date" class="form-label small fw-semibold mb-1">Closure Date</label>
                            <input type="date" id="settlement_closure_date" class="form-control form-control-sm font-monospace"
                                   value="{{ $settlementPreview['closure_date'] }}"
                                   min="{{ $deposit->start_date?->format('Y-m-d') }}"
                                   max="{{ now()->format('Y-m-d') }}">
                        </div>
                        <div class="col-sm-7 col-md-8">
                            <div class="small text-muted">
                                Minimum Period: <strong class="text-dark" id="sp_holding_months">{{ $settlementPreview['holding_period_months'] }} months</strong>
                                @if(! empty($settlementPreview['eligibility_date']))
                                    (until <strong class="text-dark font-monospace" id="sp_eligibility_date">{{ \Carbon\Carbon::parse($settlementPreview['eligibility_date'])->format('d M Y') }}</strong>)
                                @else
                                    <span id="sp_eligibility_date" class="d-none"></span>
                                @endif
                            </div>
                            <div class="small text-dark mt-1" id="sp_rule_note">{{ $initialRuleNote }}</div>
                        </div>
                    </div>

                    <div id="sp_blocked_alert" class="alert alert-danger py-2 small mb-3 {{ $settlementPreview['allowed'] ? 'd-none' : '' }}">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        <span id="sp_blocked_reason">{{ $settlementPreview['reason'] ?? '' }}</span>
                    </div>

                    <!-- Step 2: Simple 4-Number Payout Summary -->
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="p-3 bg-light rounded border h-100">
                                <div class="text-muted small">Principal</div>
                                <div class="fw-bold fs-6 num-tabular" id="sp_principal">₹{{ number_format((float) $settlementPreview['principal_decimal'], 2) }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;" id="sp_elapsed">{{ $settlementPreview['elapsed_days'] }} days held</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 bg-light rounded border h-100">
                                <div class="text-muted small">Interest (<span id="sp_rate">{{ $settlementPreview['effective_rate_decimal'] }}</span>%)</div>
                                <div class="fw-bold fs-6 text-success num-tabular" id="sp_interest">+₹{{ number_format((float) $settlementPreview['gross_interest_decimal'], 2) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 bg-light rounded border h-100">
                                <div class="text-muted small">Deduction (<span id="sp_deduction_pct">{{ $settlementPreview['deduction_percent'] }}</span>%)</div>
                                <div class="fw-bold fs-6 text-danger num-tabular" id="sp_deduction">-₹{{ number_format((float) bcadd($settlementPreview['deduction_amount'], $settlementPreview['unpaid_penalty_deduction'], 2), 2) }}</div>
                                <div class="text-muted {{ (float) $settlementPreview['unpaid_penalty_deduction'] > 0 ? '' : 'd-none' }}" style="font-size: 0.72rem;" id="sp_unpaid_penalty">Includes ₹{{ number_format((float) $settlementPreview['unpaid_penalty_deduction'], 2) }} late fee</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 bg-success-subtle rounded border border-success-subtle h-100">
                                <div class="text-success fw-semibold small">Final Payout</div>
                                <div class="fw-bold fs-5 text-success num-tabular" id="sp_net_payout">₹{{ number_format((float) $settlementPreview['net_payout_decimal'], 2) }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="small text-muted bg-light rounded border px-3 py-2 mb-3 {{ $hasCommImpact ? '' : 'd-none' }}" id="sp_commission_impact_box">
                        <i class="bi bi-info-circle text-warning me-1"></i>
                        <strong>Agent Commission Note:</strong>
                        <span id="sp_comm_unpaid">{{ $settlementPreview['commission_impact']['unpaid_count'] }} unpaid (₹{{ number_format((float) $settlementPreview['commission_impact']['unpaid_amount'], 2) }}) will be cancelled</span>;
                        <span id="sp_comm_clawback">{{ $settlementPreview['commission_impact']['paid_clawback_count'] }} already paid (₹{{ number_format((float) $settlementPreview['commission_impact']['paid_clawback_amount'], 2) }}) will be marked for recovery</span>.
                    </div>

                    <!-- Step 3: Action -->
                    @if($pendingSettlement)
                        <div class="p-3 rounded border border-warning bg-warning-subtle mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="fw-bold text-dark">
                                    <i class="bi bi-hourglass-split me-1"></i> Closure Request Waiting for Manager Approval
                                </div>
                                <span class="small text-muted">Requested by <strong>{{ $pendingSettlement->requester?->name ?? 'Staff' }}</strong> on {{ $pendingSettlement->requested_at?->format('d M Y') }}</span>
                            </div>
                            <div class="small mb-3">
                                Date: <strong>{{ $pendingSettlement->closure_date?->format('d M Y') }}</strong> &bull;
                                Mode: <strong>{{ str_replace('_', ' ', $pendingSettlement->payment_mode ?? 'CASH') }}</strong> &bull;
                                Final Payout: <strong class="text-success">₹{{ number_format((float) $pendingSettlement->net_payout_amount, 2) }}</strong>
                                @if($pendingSettlement->remarks)
                                    <div class="text-muted mt-1">Note: {{ $pendingSettlement->remarks }}</div>
                                @endif
                            </div>

                            @if($canApproveSettlement)
                                @if(! auth()->user()->isSuperAdmin() && (int) $pendingSettlement->requested_by === (int) auth()->id())
                                    <div class="small text-muted">
                                        <i class="bi bi-shield-lock me-1"></i> Another manager must approve the request you submitted.
                                    </div>
                                @else
                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                        <form action="{{ route('admin.deposits.settlements.approve', [$deposit, $pendingSettlement]) }}" method="POST" class="d-flex flex-wrap gap-2 align-items-center">
                                            @csrf
                                            <input type="text" name="payment_reference" class="form-control form-control-sm" style="width: 170px;" placeholder="UTR / Cheque # (optional)" value="{{ $pendingSettlement->payment_reference }}">
                                            <input type="text" name="approval_remarks" class="form-control form-control-sm" style="width: 200px;" placeholder="Approval note (optional)">
                                            <button type="submit" class="btn btn-dark btn-sm">
                                                <i class="bi bi-check2-circle me-1"></i> Approve &amp; Close
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectSettlementModal">
                                            Reject
                                        </button>
                                    </div>
                                @endif
                            @endif
                        </div>
                    @elseif($canRequestSettlement)
                        <form action="{{ route('admin.deposits.settlements.request', $deposit) }}" method="POST" class="p-3 bg-light rounded border" id="makerSettlementForm">
                            @csrf
                            <input type="hidden" name="closure_date" id="maker_closure_date" value="{{ $settlementPreview['closure_date'] }}">
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Payout Mode</label>
                                    <select name="payment_mode" class="form-select form-select-sm" required>
                                        <option value="CASH">Cash</option>
                                        <option value="BANK_TRANSFER">Bank Transfer</option>
                                        <option value="CHEQUE">Cheque</option>
                                        <option value="ONLINE_UPI">Online / UPI</option>
                                        <option value="DEMAND_DRAFT">Demand Draft</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Ref / Cheque #</label>
                                    <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Optional">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Reason / Note</label>
                                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Optional">
                                </div>
                                <div class="col-md-3 d-grid">
                                    <button type="submit" class="btn btn-primary btn-sm" id="makerSubmitSettlementBtn" {{ $settlementPreview['allowed'] ? '' : 'disabled' }}>
                                        Request Approval
                                    </button>
                                </div>
                            </div>
                        </form>

                        @if($canApproveSettlement)
                            <div class="d-flex justify-content-end mt-2">
                                <button type="button" class="btn btn-outline-danger btn-sm" id="directCloseBtn" data-bs-toggle="modal" data-bs-target="#directCloseModal" {{ $settlementPreview['allowed'] ? '' : 'disabled' }}>
                                    <i class="bi bi-check-circle me-1"></i> Close Immediately (Manager)
                                </button>
                            </div>
                        @endif
                    @endif
                @endif

                {{-- Completed & Past Closure Records --}}
                @if($deposit->settlements->isNotEmpty())
                    <div class="{{ $deposit->canBeClosed() ? 'mt-3 pt-3 border-top' : '' }}">
                        <div class="fw-semibold small text-muted mb-2">Closure History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Voucher #</th>
                                        <th>Closure Date</th>
                                        <th>Type</th>
                                        <th class="text-end">Principal</th>
                                        <th class="text-end">Interest</th>
                                        <th class="text-end">Deduction</th>
                                        <th class="text-end">Final Payout</th>
                                        <th>Status</th>
                                        <th class="text-end">Print</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($deposit->settlements as $stl)
                                        <tr>
                                            <td class="font-monospace fw-semibold">{{ $stl->voucher_number ?? $stl->settlement_number }}</td>
                                            <td class="font-monospace">{{ $stl->closure_date?->format('d M Y') }}</td>
                                            <td>{{ $spTypeLabels[$stl->settlement_type] ?? str_replace('_', ' ', $stl->settlement_type) }}</td>
                                            <td class="text-end num-tabular">₹{{ number_format((float) $stl->principal_amount, 2) }}</td>
                                            <td class="text-end num-tabular text-success">₹{{ number_format((float) $stl->gross_interest_amount, 2) }}</td>
                                            <td class="text-end num-tabular text-danger">₹{{ number_format((float) bcadd((string) $stl->deduction_amount, (string) $stl->unpaid_penalty_deduction, 2), 2) }}</td>
                                            <td class="text-end num-tabular fw-bold">₹{{ number_format((float) $stl->net_payout_amount, 2) }}</td>
                                            <td><span class="{{ $stl->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $stl->status) }}</span></td>
                                            <td class="text-end">
                                                @if($stl->isCompleted())
                                                    <a href="{{ route('admin.deposits.settlements.voucher', [$deposit, $stl]) }}" target="_blank" class="btn btn-outline-success btn-sm py-0 px-2">
                                                        <i class="bi bi-printer"></i>
                                                    </a>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Collapsible Accounting & Commission Recovery Details (keeps main screen clean) --}}
                @if(($completedSettlement && $completedSettlement->ledgerEntries->isNotEmpty()) || $deposit->commissionClawbacks->isNotEmpty())
                    <details class="mt-3 pt-2 border-top small">
                        <summary class="fw-semibold text-muted" style="cursor: pointer;">
                            View Accounting Entries &amp; Commission Recovery Details
                        </summary>
                        @if($completedSettlement && $completedSettlement->ledgerEntries->isNotEmpty())
                            <div class="table-responsive mt-2">
                                <table class="table table-sm table-bordered align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Entry #</th>
                                            <th>Account</th>
                                            <th>Details</th>
                                            <th class="text-center">Dr / Cr</th>
                                            <th class="text-end">Amount (₹)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($completedSettlement->ledgerEntries as $led)
                                            <tr>
                                                <td class="font-monospace">{{ $led->entry_number }}</td>
                                                <td class="fw-medium">{{ $led->getHeadLabel() }}</td>
                                                <td class="text-muted">{{ $led->narration ?: '—' }}</td>
                                                <td class="text-center">
                                                    <span class="badge {{ $led->direction === 'DEBIT' ? 'bg-primary-subtle text-primary' : 'bg-success-subtle text-success' }}">{{ $led->direction === 'DEBIT' ? 'DR' : 'CR' }}</span>
                                                </td>
                                                <td class="text-end font-monospace fw-semibold">₹{{ number_format((float) $led->amount, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if($deposit->commissionClawbacks->isNotEmpty())
                            <div class="mt-3">
                                <div class="fw-semibold text-danger mb-1">Already-Paid Commissions Marked for Recovery</div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0 small">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Ref #</th>
                                                <th>Commission #</th>
                                                <th>Agent</th>
                                                <th class="text-end">Recovery Amount</th>
                                                <th class="text-end">Recovered</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($deposit->commissionClawbacks as $cb)
                                                <tr>
                                                    <td class="font-monospace fw-semibold">{{ $cb->clawback_number }}</td>
                                                    <td class="font-monospace">{{ $cb->commission?->commission_number ?? '#'.$cb->commission_id }}</td>
                                                    <td>{{ $cb->agent?->name ?? '—' }}</td>
                                                    <td class="text-end num-tabular text-danger fw-bold">₹{{ number_format((float) $cb->clawback_amount, 2) }}</td>
                                                    <td class="text-end num-tabular">₹{{ number_format((float) $cb->recovered_amount, 2) }}</td>
                                                    <td><span class="badge bg-warning text-dark">{{ str_replace('_', ' ', $cb->status) }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    </details>
                @endif
            </div>
        </div>
        @endif

        {{-- RD Late Penalty Card --}}
        @if($isRdDeposit)
        <div class="card mb-3 border" id="rdPenaltyManagementCard">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="card-title mb-0 fw-bold"><i class="bi bi-clock-history text-danger me-1"></i> Late Installment Penalties</h6>
                    @if($rdPenaltyPolicy)
                        <div class="text-muted" style="font-size: 0.76rem;">
                            {{ $rdPenaltyPolicy->grace_period_days }} days free grace period &bull; {{ number_format((float) $rdPenaltyPolicy->penalty_percent, 2) }}% late fee after Day {{ $rdPenaltyPolicy->grace_period_days }}
                        </div>
                    @endif
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if(bccomp((string) $rdOutstandingPenaltyTotal, '0.00', 2) === 1)
                        <span class="badge bg-danger text-white">Pending Fee: ₹{{ number_format((float) $rdOutstandingPenaltyTotal, 2) }}</span>
                    @else
                        <span class="badge bg-success-subtle text-success border border-success-subtle">No Pending Fee</span>
                    @endif
                    @if(! auth()->user()->isAgent() && $deposit->status === \App\Models\Deposit::STATUS_ACTIVE)
                        <form action="{{ route('admin.deposits.penalties.assess', $deposit) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-outline-dark btn-sm">
                                <i class="bi bi-arrow-repeat me-1"></i> Check Overdue
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="card-body p-0">
                @if($deposit->installmentPenalties->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Inst #</th>
                                    <th>Due Date</th>
                                    <th>Grace Ends</th>
                                    <th class="text-end">Unpaid Amt</th>
                                    <th class="text-end">Late Fee</th>
                                    <th class="text-end">Balance Due</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($deposit->installmentPenalties as $pen)
                                    <tr>
                                        <td class="fw-semibold">#{{ $pen->installment_number }}</td>
                                        <td class="font-monospace">{{ $pen->due_date?->format('d M Y') }}</td>
                                        <td class="font-monospace">{{ $pen->grace_end_date?->format('d M Y') }}</td>
                                        <td class="text-end num-tabular">₹{{ number_format((float) $pen->base_shortfall_amount, 2) }}</td>
                                        <td class="text-end num-tabular">₹{{ number_format((float) $pen->penalty_amount, 2) }}</td>
                                        <td class="text-end num-tabular fw-bold {{ bccomp($pen->outstanding_penalty, '0.00', 2) === 1 ? 'text-danger' : 'text-success' }}">₹{{ number_format((float) $pen->outstanding_penalty, 2) }}</td>
                                        <td>
                                            <span class="badge {{ $pen->status === 'PAID' ? 'bg-success' : ($pen->status === 'WAIVED' ? 'bg-info text-dark' : 'bg-warning text-dark') }}">{{ $pen->status }}</span>
                                            @if($pen->waiver_reason)
                                                <div class="text-muted" style="font-size: 0.7rem;" title="{{ $pen->waiver_reason }}">{{ \Illuminate\Support\Str::limit($pen->waiver_reason, 28) }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            @if($pen->isWaivable() && ! auth()->user()->isAgent())
                                                <button type="button" class="btn btn-outline-success btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#payPenaltyModal{{ $pen->id }}">Pay</button>
                                                @if($canApproveSettlement)
                                                    <button type="button" class="btn btn-outline-warning text-dark btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#waivePenaltyModal{{ $pen->id }}">Waive</button>
                                                @endif
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-3 text-center text-muted small">
                        All installments are on time — no late penalties.
                    </div>
                @endif
            </div>
        </div>
        @endif
    </div>

    <!-- Right Side Information Column -->
    <div class="col-lg-4">
        <!-- Customer Information -->
        <div class="card mb-3">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold">Primary Account Holder Particulars</h6>
            </div>
            <div class="card-body">
                @if($deposit->lead)
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold fs-6 text-dark">{{ $deposit->lead->name }}</span>
                        <span class="badge bg-primary-subtle text-primary border">Acquired Lead</span>
                    </div>
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Registered Mobile</span>
                        <span class="fw-medium font-monospace">{{ $deposit->lead->mobile }}</span>
                    </div>
                    @if($deposit->lead->email)
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Email Address</span>
                        <span class="fw-medium">{{ $deposit->lead->email }}</span>
                    </div>
                    @endif
                @elseif($deposit->customer)
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold fs-6 text-dark">{{ $deposit->customer->name }}</span>
                        <span class="{{ $deposit->customer->getStatusBadgeClass() }}">{{ $deposit->customer->status }}</span>
                    </div>
                    @if($deposit->customer->mobile)
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Registered Mobile</span>
                        <span class="fw-medium font-monospace">{{ $deposit->customer->mobile }}</span>
                    </div>
                    @endif
                @else
                    <span class="text-muted small">No associated customer profile.</span>
                @endif
                <div class="py-1 small border-top d-flex justify-content-between">
                    <span class="text-muted">Home Branch</span>
                    <span class="fw-medium">{{ $deposit->branch?->name }}</span>
                </div>
            </div>
        </div>

        @if($deposit->nominee_name || $deposit->status === \App\Models\Deposit::STATUS_PENDING_APPROVAL)
        <!-- Nominee Details Card -->
        <div class="card mb-3" id="nomineeAuthorizationCard">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0 fw-bold">Nominee Details</h6>
                <span class="badge bg-light text-dark border">{{ $deposit->nominee_name ? 'Registered' : 'None' }}</span>
            </div>
            <div class="card-body">
                @if($deposit->nominee_name)
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold fs-6 text-dark">{{ $deposit->nominee_name }}</span>
                        @if($deposit->nominee_relation)
                            <span class="badge bg-info-subtle text-info-emphasis border">{{ $deposit->nominee_relation }}</span>
                        @endif
                    </div>
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Gender</span>
                        <span class="fw-medium">{{ $deposit->display_nominee_gender }}</span>
                    </div>
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Date of Birth</span>
                        <span class="fw-medium font-monospace">{{ $deposit->display_nominee_dob }}</span>
                    </div>
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Age</span>
                        <span class="fw-medium">{{ $deposit->effective_nominee_age !== null ? $deposit->effective_nominee_age.' years' : 'Not Provided' }}</span>
                    </div>
                    @if($deposit->nominee_phone)
                    <div class="py-1 small border-top d-flex justify-content-between">
                        <span class="text-muted">Phone</span>
                        <span class="fw-medium font-monospace">{{ $deposit->nominee_phone }}</span>
                    </div>
                    @endif
                @else
                    <div class="small text-muted">No nominee added.</div>
                @endif
            </div>
        </div>
        @endif

        <!-- Customer KYC Card -->
        <div class="card mb-3" id="customerKycAuthorizationCard">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0 fw-bold">Customer KYC</h6>
                @if($customerKyc)
                    <span class="{{ $customerKyc->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $customerKyc->status) }}</span>
                @else
                    <span class="badge bg-light text-secondary border">Not Added</span>
                @endif
            </div>
            <div class="card-body small">
                @if($customerKyc)
                    <div class="py-1 d-flex justify-content-between">
                        <span class="text-muted">ID Type</span>
                        <span class="fw-semibold text-dark">{{ $customerKyc->id_type ?: 'Not Specified' }}</span>
                    </div>
                    <div class="py-1 border-top d-flex justify-content-between">
                        <span class="text-muted">ID Number</span>
                        <span class="fw-semibold font-monospace">{{ $customerKyc->id_number ?: 'Not Provided' }}</span>
                    </div>
                    <div class="py-1 border-top d-flex justify-content-between align-items-center gap-2">
                        <span class="text-muted text-nowrap">Expiry Date</span>
                        <span class="fw-medium text-end {{ $customerKyc->isAadhaar() ? 'text-success' : '' }}">{{ $customerKyc->display_id_expiry_date }}</span>
                    </div>
                @else
                    <div class="text-muted">No KYC details added yet.</div>
                @endif
            </div>
        </div>

        <!-- Servicing Agent & Branch -->
        <div class="card mb-3">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold">Operating Branch & Sourcing Advisor</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="text-muted small">Operating Branch</div>
                    <div class="fw-semibold">{{ $deposit->branch?->name ?? 'N/A' }} ({{ $deposit->branch?->code }})</div>
                </div>
                <div class="border-top pt-2">
                    <div class="text-muted small">Sourcing Business Facilitator / Agent</div>
                    <div class="fw-semibold">{{ $deposit->agent?->name ?? 'N/A' }}</div>
                    @if($deposit->self_agent_id)
                        <span class="badge bg-light text-primary border">Agent's own deposit</span>
                    @endif
                    <small class="text-muted">{{ $deposit->agent?->agent_id }} | {{ $deposit->agent?->rank?->name ?? 'Advisor' }}</small>
                    @if($deposit->agent)
                        <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">
                            <a href="{{ route('admin.agents.show', $deposit->agent) }}" class="btn btn-sm btn-outline-dark py-1 px-2" style="font-size: 0.75rem;" title="View Advisor Profile">
                                <i class="bi bi-person me-1"></i>Profile
                            </a>
                            <a href="{{ route('admin.targets.agents.show', $deposit->agent) }}" class="btn btn-sm btn-outline-success py-1 px-2" style="font-size: 0.75rem;" title="View FY Target Progress">
                                <i class="bi bi-crosshair me-1"></i>FY Target
                            </a>
                            <a href="{{ route('admin.career.agent-performance', $deposit->agent) }}" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.75rem;" title="View Career Scorecard">
                                <i class="bi bi-award me-1"></i>Career
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Lifecycle Timeline -->
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold">Maker-Checker Processing Trail</h6>
            </div>
            <div class="card-body small">
                <div class="py-2 border-bottom">
                    <div class="text-muted">Originated By (Maker):</div>
                    <div class="fw-semibold">{{ $deposit->creator?->name ?? 'System' }}</div>
                    <small class="text-muted">{{ $deposit->created_at->format('d M Y, h:i A') }}</small>
                </div>

                @if($deposit->verified_at)
                <div class="py-2 border-bottom">
                    <div class="text-muted">Audited & Verified (Checker):</div>
                    <div class="fw-semibold text-primary"><i class="bi bi-patch-check-fill me-1"></i>{{ $deposit->verifier?->name ?? 'Staff' }}</div>
                    <small class="text-muted">{{ $deposit->verified_at->format('d M Y, h:i A') }}</small>
                    @if($deposit->remarks)
                        <div class="small text-dark mt-1 bg-light p-1 border font-monospace">"{{ $deposit->remarks }}"</div>
                    @endif
                </div>
                @endif

                @if($deposit->approved_at)
                <div class="py-2 border-bottom">
                    <div class="text-muted">Authorized & Approved (Manager):</div>
                    <div class="fw-semibold text-success">{{ $deposit->approver?->name ?? 'Manager' }}</div>
                    <small class="text-muted">{{ $deposit->approved_at->format('d M Y, h:i A') }}</small>
                </div>
                @endif

                @if($deposit->rejected_at)
                <div class="py-2 border-bottom">
                    <div class="text-muted">Rejected By:</div>
                    <div class="fw-semibold text-danger">{{ $deposit->rejecter?->name ?? 'Manager' }}</div>
                    <small class="text-muted">{{ $deposit->rejected_at->format('d M Y, h:i A') }}</small>
                </div>
                @endif

                @if($deposit->activated_at)
                <div class="py-2 border-bottom">
                    <div class="text-muted">Activated On:</div>
                    <div class="fw-semibold text-primary">{{ $deposit->activated_at->format('d M Y, h:i A') }}</div>
                </div>
                @endif

                @if($deposit->matured_at)
                <div class="py-2 border-bottom">
                    <div class="text-muted">Matured On:</div>
                    <div class="fw-semibold text-info">{{ $deposit->matured_at->format('d M Y, h:i A') }}</div>
                </div>
                @endif

                @if($deposit->closed_at)
                <div class="py-2">
                    <div class="text-muted">Closed / Settled By:</div>
                    <div class="fw-semibold">{{ $deposit->closer?->name ?? 'Manager' }}</div>
                    <small class="text-muted">{{ $deposit->closed_at->format('d M Y, h:i A') }}</small>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Full-Width Operational Sections: Commission Schedule & Audit History (Full Width 12 cols) -->
<div class="row g-4 mt-1">
    <div class="col-12">
        {{-- Agent Commission Schedule Card --}}
        <div class="card mb-3 border" id="depositCommissionScheduleCard">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-coin text-warning fs-5"></i>
                    <h6 class="card-title mb-0 fw-bold">Deposit Mobilization Commission Schedule</h6>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-dark btn-card-fullscreen" onclick="toggleCardFullscreen('depositCommissionScheduleCard')" title="Toggle Full Screen view">
                        <i class="bi bi-arrows-fullscreen me-1"></i> Full Screen
                    </button>
                    <a href="{{ route('admin.commissions.index') }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-list-check me-1"></i> Commission Ledger
                    </a>
                </div>
            </div>
            <div class="card-body p-3">
                @if($deposit->commissions->isNotEmpty())
                    @include('partials.commission-month-breakdown', [
                        'commissions' => $deposit->commissions,
                        'deposit' => $deposit,
                        'showAgentColumn' => true,
                        'showActionLink' => true,
                        'compact' => false,
                    ])
                @else
                    <div class="p-3 text-center text-muted small bg-light border">
                        <i class="bi bi-info-circle me-1"></i> No mobilization commission generated yet. Commissions are automatically calculated based on product scheme and advisor rank rules.
                    </div>
                @endif
            </div>
        </div>

        <!-- Audit History Card -->
        <div class="card mb-3 border">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0 fw-bold">Account Activity &amp; Audit History</h6>
                <span class="badge bg-light text-dark border">{{ $deposit->auditLogs->count() }} Records</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-nowrap">Date &amp; Time</th>
                                <th class="text-nowrap">Processing Officer</th>
                                <th class="text-nowrap">Action Event</th>
                                <th>Activity Description &amp; Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($deposit->auditLogs as $log)
                                <tr>
                                    <td class="small text-muted text-nowrap">{{ $log->created_at->format('d M Y, h:i A') }}</td>
                                    <td class="fw-medium small text-nowrap">{{ $log->user_name }}</td>
                                    <td class="text-nowrap"><span class="badge bg-light text-dark border">{{ $log->event }}</span></td>
                                    <td class="small">{{ $log->description }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted small">
                                        No audit entries recorded for this deposit account.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if(isset($mailLogs) && auth()->check() && auth()->user()->isSuperAdmin())
        <!-- Email Delivery History Card -->
        <div class="card mb-3 border">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-envelope-check me-1"></i> Email Delivery History</h6>
                <span class="badge bg-light text-dark border">{{ $mailLogs->count() }} Records</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-nowrap">Date &amp; Time</th>
                                <th class="text-nowrap">Type</th>
                                <th class="text-nowrap">Trigger</th>
                                <th>Recipient</th>
                                <th>Subject</th>
                                <th class="text-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($mailLogs as $mLog)
                                <tr>
                                    <td class="small text-muted text-nowrap">{{ $mLog->created_at?->format('d M Y, h:i A') }}</td>
                                    <td class="small text-nowrap"><span class="badge bg-light text-dark border">{{ $mLog->type_label }}</span></td>
                                    <td class="small text-nowrap"><span class="badge {{ $mLog->trigger_type === 'AUTO' ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-secondary-subtle text-secondary border' }}">{{ $mLog->trigger_type }}</span></td>
                                    <td class="small font-monospace">{{ $mLog->recipient_email }}</td>
                                    <td class="small">{{ $mLog->subject }}</td>
                                    <td class="small text-nowrap">
                                        @if($mLog->isSent())
                                            <span class="badge bg-success">SENT</span>
                                        @else
                                            <span class="badge bg-danger" title="{{ $mLog->error_message }}">FAILED</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-3 text-muted small">
                                        No emails have been sent for this deposit account yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif
    </div>
</div>

@if(auth()->check() && auth()->user()->isSuperAdmin())
<!-- Send Deposit Email Modal -->
<div class="modal fade" id="sendDepositEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('superadmin.mail-delivery.deposits.send', $deposit) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-envelope-paper text-primary me-1"></i> Send Deposit Email — {{ $deposit->deposit_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email Template</label>
                        <select name="mail_kind" class="form-select form-select-sm" required>
                            <option value="details">Deposit Account Details &amp; Summary</option>
                            <option value="due_reminder">Upcoming Payment Due Reminder</option>
                            <option value="overdue_reminder">Overdue Payment Reminder</option>
                            <option value="maturity_reminder">Maturity Reminder / Summary</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Recipient Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ $defaultRecipientEmail ?? '' }}" class="form-control form-control-sm" required placeholder="customer@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Custom Message (Optional)</label>
                        <textarea name="custom_message" rows="3" class="form-control form-control-sm" maxlength="1000" placeholder="Add an optional personalized note for the customer..."></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="cc_agent" value="1" id="showDepositCcAgent" {{ $deposit->agent?->email ? 'checked' : '' }}>
                        <label class="form-check-label small" for="showDepositCcAgent">
                            CC sourcing advisor @if($deposit->agent?->email) ({{ $deposit->agent->email }}) @endif
                        </label>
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

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('admin.deposits.reject', $deposit) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Reject Deposit Account Application</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">You are rejecting deposit application <strong>{{ $deposit->deposit_number }}</strong> with principal <strong>₹{{ number_format($deposit->amount, 2) }}</strong>.</p>
                    <div class="mb-3">
                        <label class="form-label required">Application Rejection Reason <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="State specific reason for rejection (e.g. document mismatch, remittance discrepancy)..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Verify Deposit Modal -->
<div class="modal fade" id="verifyDepositModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('admin.deposits.verify', $deposit) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-shield-check text-primary me-1"></i> Checker Audit & Verification</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">You are verifying deposit account application <strong>{{ $deposit->deposit_number }}</strong> for principal <strong>₹{{ number_format($deposit->amount, 2) }}</strong> belonging to account holder <strong>{{ $deposit->customer?->name }}</strong>.</p>
                    <div class="border rounded bg-light p-2 mb-3 small">
                        <div class="fw-semibold text-dark mb-1">Nominee &amp; KYC Authorization Verification</div>
                        <div class="d-flex justify-content-between py-1 border-top">
                            <span class="text-muted">Nominee Name</span>
                            <span class="fw-medium">{{ $deposit->nominee_name ?: 'Not Registered' }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-top">
                            <span class="text-muted">Nominee Gender</span>
                            <span class="fw-medium">{{ $deposit->display_nominee_gender }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-top">
                            <span class="text-muted">Nominee DOB</span>
                            <span class="fw-medium font-monospace">{{ $deposit->display_nominee_dob }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-top">
                            <span class="text-muted">KYC ID Type / Number</span>
                            <span class="fw-medium font-monospace">{{ $customerKyc?->id_type ?: 'Not Submitted' }} {{ $customerKyc?->id_number ? '('.$customerKyc->id_number.')' : '' }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-top">
                            <span class="text-muted">KYC ID Expiry Date</span>
                            <span class="fw-medium">{{ $customerKyc ? $customerKyc->display_id_expiry_date : 'Not Applicable' }}</span>
                        </div>
                    </div>
                    <div class="alert alert-info py-2 small">
                        Confirm that you have reviewed customer details, scheme terms, and bank receipt / remittance voucher. Once verified, this application moves to the Authorization Queue for final approval.
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Checker Audit Remarks (Optional)</label>
                        <textarea name="remarks" class="form-control" rows="2" placeholder="e.g. Application documents and bank realization receipt verified..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Confirm Verification & Forward for Approval</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Return for Correction Modal -->
<div class="modal fade" id="returnCorrectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('admin.deposits.return-correction', $deposit) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-arrow-counterclockwise text-warning me-1"></i> Return Application for Rectification</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Specify required rectifications or missing documentation for deposit account <strong>{{ $deposit->deposit_number }}</strong>.</p>
                    <div class="mb-3">
                        <label class="form-label required">Discrepancy Details & Required Rectifications <span class="text-danger">*</span></label>
                        <textarea name="remarks" class="form-control" rows="3" required placeholder="Specify what documents or details need maker rectification..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning text-dark btn-sm">Return Application to Maker</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Deposit Modal -->
<div class="modal fade" id="deleteDepositModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border">
            <form action="{{ route('admin.deposits.destroy', $deposit) }}" method="POST">
                @csrf
                @method('DELETE')
                <div class="modal-header border-bottom py-3">
                    <h6 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Purge Deposit Account Record</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="small text-muted mb-2">Are you sure you want to permanently delete deposit account <strong>{{ $deposit->deposit_number }}</strong> (₹{{ number_format($deposit->amount, 2) }})?</p>
                    <div class="alert alert-danger py-2 px-3 small border-0 mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        This will permanently delete the deposit contract, transaction schedules, and associated mobilization commission entries. This operation cannot be reversed.
                    </div>
                </div>
                <div class="modal-footer border-top py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">Confirm Record Deletion</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($deposit->canBeClosed() && $canApproveSettlement)
<!-- Direct Manager Close Modal -->
<div class="modal fade" id="directCloseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('admin.deposits.close', $deposit) }}" method="POST">
                @csrf
                <input type="hidden" name="closure_date" id="direct_close_date" value="{{ $settlementPreview['closure_date'] ?? date('Y-m-d') }}">
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold text-danger">Close Deposit Immediately — {{ $deposit->deposit_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small">
                    <div class="alert alert-warning py-2">
                        This will close the deposit right now, update commissions if closed early, and generate a printable closure voucher.
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Payment Mode</label>
                        <select name="payment_mode" class="form-select form-select-sm">
                            <option value="CASH">CASH</option>
                            <option value="BANK_TRANSFER">BANK TRANSFER</option>
                            <option value="CHEQUE">CHEQUE</option>
                            <option value="ONLINE_UPI">ONLINE UPI</option>
                            <option value="DEMAND_DRAFT">DEMAND DRAFT</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Payment Reference / UTR</label>
                        <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Optional bank/cheque reference">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Closure Remarks</label>
                        <textarea name="closure_notes" rows="2" class="form-control form-control-sm" placeholder="Manager closure notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">Confirm Close &amp; Issue Voucher</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($pendingSettlement && $canApproveSettlement)
<!-- Reject Settlement Modal -->
<div class="modal fade" id="rejectSettlementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('admin.deposits.settlements.reject', [$deposit, $pendingSettlement]) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title fw-bold text-danger">Reject Settlement Request — {{ $pendingSettlement->settlement_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small">
                    <label class="form-label fw-semibold">Rejection Reason <span class="text-danger">*</span></label>
                    <textarea name="rejection_reason" rows="3" class="form-control form-control-sm" required placeholder="State reason for rejecting this settlement request..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($isRdDeposit)
    @foreach($deposit->installmentPenalties as $pen)
        @if($pen->isWaivable() && ! auth()->user()->isAgent())
            <div class="modal fade" id="payPenaltyModal{{ $pen->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content">
                        <form action="{{ route('admin.deposits.penalties.pay', [$deposit, $pen]) }}" method="POST">
                            @csrf
                            <div class="modal-header py-2">
                                <h6 class="modal-title fw-bold small">Collect Penalty — {{ $pen->penalty_number }}</h6>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body small">
                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Amount (₹)</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $pen->outstanding_penalty }}" name="amount" value="{{ $pen->outstanding_penalty }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-0">
                                    <label class="form-label fw-semibold">Payment Ref</label>
                                    <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Receipt / UTR">
                                </div>
                            </div>
                            <div class="modal-footer py-2">
                                <button type="submit" class="btn btn-success btn-sm w-100">Record Penalty Payment</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @if($canApproveSettlement)
            <div class="modal fade" id="waivePenaltyModal{{ $pen->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form action="{{ route('admin.deposits.penalties.waive', [$deposit, $pen]) }}" method="POST">
                            @csrf
                            <div class="modal-header py-2">
                                <h6 class="modal-title fw-bold">Waive RD Penalty — {{ $pen->penalty_number }}</h6>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body small">
                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Waive Amount (₹) <span class="text-muted">(leave full outstanding ₹{{ $pen->outstanding_penalty }} for full waiver)</span></label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $pen->outstanding_penalty }}" name="waive_amount" value="{{ $pen->outstanding_penalty }}" class="form-control form-control-sm">
                                </div>
                                <div class="mb-0">
                                    <label class="form-label fw-semibold">Audited Manager Waiver Reason <span class="text-danger">*</span></label>
                                    <textarea name="waiver_reason" rows="2" class="form-control form-control-sm" required placeholder="Document reason for audited penalty waiver..."></textarea>
                                </div>
                            </div>
                            <div class="modal-footer py-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-warning text-dark btn-sm">Approve Penalty Waiver</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endif
        @endif
    @endforeach
@endif
@endsection

@push('scripts')
<script>
(function () {
    const closureDateInput = document.getElementById('settlement_closure_date');
    if (!closureDateInput) return;

    const previewUrl = @json(route('admin.deposits.settlement-preview', $deposit));
    const fmtInr = (n) => '₹' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    closureDateInput.addEventListener('change', function () {
        const chosenDate = this.value;
        if (!chosenDate) return;

        const makerDate = document.getElementById('maker_closure_date');
        const directDate = document.getElementById('direct_close_date');
        if (makerDate) makerDate.value = chosenDate;
        if (directDate) directDate.value = chosenDate;

        fetch(`${previewUrl}?closure_date=${encodeURIComponent(chosenDate)}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.ok ? r.json() : null)
        .then(data => {
            if (!data || !data.preview) return;
            const p = data.preview;
            const setText = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
            const typeLabels = {
                PREMATURE_BEFORE_ELIGIBILITY: 'Early Closure (Before Minimum Period)',
                PREMATURE_ELIGIBLE: 'Early Closure (Eligible)',
                MATURITY: 'Maturity Payout',
            };

            setText('sp_holding_months', `${p.holding_period_months} months`);
            if (p.eligibility_date) {
                const eligDt = new Date(p.eligibility_date + 'T00:00:00');
                setText('sp_eligibility_date', isNaN(eligDt) ? p.eligibility_date : eligDt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }));
            }
            setText('sp_principal', fmtInr(p.principal_decimal));
            setText('sp_elapsed', `${p.elapsed_days} days held`);
            setText('sp_rate', p.effective_rate_decimal);
            setText('sp_interest', `+${fmtInr(p.gross_interest_decimal)}`);
            setText('sp_deduction_pct', p.deduction_percent);
            const unpaidPen = Number(p.unpaid_penalty_deduction) || 0;
            const totalDed = (Number(p.deduction_amount) || 0) + unpaidPen;
            setText('sp_deduction', `-${fmtInr(totalDed)}`);
            const penEl = document.getElementById('sp_unpaid_penalty');
            if (penEl) {
                penEl.textContent = `Includes ${fmtInr(unpaidPen)} late fee`;
                penEl.classList.toggle('d-none', unpaidPen <= 0);
            }
            setText('sp_net_payout', fmtInr(p.net_payout_decimal));

            let note = '';
            if (p.allowed) {
                if (!p.is_premature) {
                    note = 'Deposit has reached maturity — maturity payout on the amount collected applies.';
                } else if (p.settlement_type === 'PREMATURE_BEFORE_ELIGIBILITY') {
                    note = `Closed before the ${p.holding_period_months}-month minimum period — ${p.deduction_percent}% deducted from principal, no interest.`;
                } else if ((Number(p.effective_rate_decimal) || 0) <= 0) {
                    note = `Minimum period (${p.holding_period_months} months) completed — full principal returned with no deduction.`;
                } else {
                    note = `Minimum period (${p.holding_period_months} months) completed — ${p.effective_rate_decimal}% early closure interest applied.`;
                }
            }
            setText('sp_rule_note', note);

            const commBox = document.getElementById('sp_commission_impact_box');
            if (p.commission_impact) {
                const hasImpact = (p.commission_impact.unpaid_count > 0) || (p.commission_impact.paid_clawback_count > 0);
                if (commBox) commBox.classList.toggle('d-none', !hasImpact);
                setText('sp_comm_unpaid', `${p.commission_impact.unpaid_count} unpaid (${fmtInr(p.commission_impact.unpaid_amount)}) will be cancelled`);
                setText('sp_comm_clawback', `${p.commission_impact.paid_clawback_count} already paid (${fmtInr(p.commission_impact.paid_clawback_amount)}) will be marked for recovery`);
            }

            const badge = document.getElementById('sp_type_badge');
            if (badge) {
                badge.textContent = p.allowed ? (typeLabels[p.settlement_type] || String(p.settlement_type || '').replace(/_/g, ' ')) : 'Not Allowed';
                badge.className = 'badge ' + (p.allowed ? (p.is_premature ? 'bg-warning text-dark' : 'bg-success text-white') : 'bg-danger text-white');
            }

            const blockedAlert = document.getElementById('sp_blocked_alert');
            const blockedReason = document.getElementById('sp_blocked_reason');
            if (blockedAlert) blockedAlert.classList.toggle('d-none', Boolean(p.allowed));
            if (blockedReason) blockedReason.textContent = p.reason || '';

            const submitBtn = document.getElementById('makerSubmitSettlementBtn');
            const directBtn = document.getElementById('directCloseBtn');
            if (submitBtn) submitBtn.disabled = !p.allowed;
            if (directBtn) directBtn.disabled = !p.allowed;
        })
        .catch(() => {});
    });
})();
</script>
@endpush
