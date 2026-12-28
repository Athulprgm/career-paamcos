@once
@pushOnce('styles')
<style>
    .btn-action-icon {
        width: 28px;
        height: 28px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
        line-height: 1;
        cursor: pointer;
        color: var(--text-muted, #64748b);
        background: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        text-decoration: none !important;
        box-shadow: var(--shadow-subtle, 0 1px 2px rgba(0, 0, 0, 0.02));
        transition: all 0.15s ease;
    }
    .btn-action-icon:hover {
        background: var(--surface-subtle, #f8fafc);
        color: var(--text-heading, #0f172a);
        border-color: var(--border-strong, #cbd5e1);
    }
    .btn-action-compact {
        width: 24px;
        height: 24px;
        border-radius: 6px;
        font-size: 0.72rem;
    }
    .btn-action-approve {
        color: #15803d !important;
        background: #f0fdf4 !important;
        border-color: #bbf7d0 !important;
    }
    .btn-action-approve:hover {
        color: #ffffff !important;
        background: #15803d !important;
        border-color: #15803d !important;
    }
    html.dark .btn-action-approve {
        color: #4ade80 !important;
        background: rgba(34, 197, 94, 0.14) !important;
        border-color: rgba(74, 222, 128, 0.32) !important;
    }
    html.dark .btn-action-approve:hover {
        color: #ffffff !important;
        background: #16a34a !important;
        border-color: #16a34a !important;
    }
    .btn-action-reject {
        color: #b91c1c !important;
        background: #fef2f2 !important;
        border-color: #fecaca !important;
    }
    .btn-action-reject:hover {
        color: #ffffff !important;
        background: #dc2626 !important;
        border-color: #dc2626 !important;
    }
    html.dark .btn-action-reject {
        color: #f87171 !important;
        background: rgba(239, 68, 68, 0.14) !important;
        border-color: rgba(248, 113, 113, 0.32) !important;
    }
    html.dark .btn-action-reject:hover {
        color: #ffffff !important;
        background: #dc2626 !important;
        border-color: #dc2626 !important;
    }
    .btn-action-payable {
        color: #1d4ed8 !important;
        background: #eff6ff !important;
        border-color: #bfdbfe !important;
    }
    .btn-action-payable:hover {
        color: #ffffff !important;
        background: #2563eb !important;
        border-color: #2563eb !important;
    }
    html.dark .btn-action-payable {
        color: #60a5fa !important;
        background: rgba(59, 130, 246, 0.16) !important;
        border-color: rgba(96, 165, 250, 0.32) !important;
    }
    html.dark .btn-action-payable:hover {
        color: #ffffff !important;
        background: #2563eb !important;
        border-color: #2563eb !important;
    }
    .btn-action-pay {
        color: #ffffff !important;
        background: var(--color-primary, #14532D) !important;
        border-color: var(--color-primary, #14532D) !important;
    }
    .btn-action-pay:hover {
        background: var(--color-primary-hover, #0F3F22) !important;
        border-color: var(--color-primary-hover, #0F3F22) !important;
        color: #ffffff !important;
    }
</style>
@endPushOnce
@endonce

@php
    $showView = !($hideView ?? false);
    $isCompact = (bool) ($compact ?? false);
    $sizeClass = $isCompact ? 'btn-action-compact' : '';
    $canManageCommission = auth()->check()
        && (auth()->user()->isAdmin() || (!auth()->user()->isAgent() && auth()->user()->hasPermission('approve-commissions')));
    $agentLabel = $commission->agent?->name ?? 'Agent';
    $amountFormatted = number_format((float) $commission->calculated_amount, 2);
@endphp

<div class="d-inline-flex gap-1 align-items-center justify-content-end">
    @if($showView)
        <a href="{{ route('admin.commissions.show', $commission) }}"
           class="btn-action-icon {{ $sizeClass }}"
           title="View Commission Details"
           aria-label="View Commission {{ $commission->commission_number }}">
            <i class="bi bi-eye"></i>
        </a>
    @endif

    @if($canManageCommission)
        @php
            $dueFrom = ($commission->canBeApproved() || $commission->canBeMarkedPayable() || $commission->canBePaid()) ? $commission->dueFrom() : null;
        @endphp
        @if($dueFrom)
            <span class="badge bg-light text-muted border" title="Cannot be approved or paid before this date">Due {{ $dueFrom->format('d M Y') }}</span>
        @endif

        @if($commission->canBeApproved() && ! $dueFrom)
            <form action="{{ route('admin.commissions.approve', $commission) }}"
                  method="POST"
                  class="d-inline m-0"
                  data-confirm="Approve commission {{ $commission->commission_number }} of ₹{{ $amountFormatted }} for {{ $agentLabel }}?"
                  data-confirm-title="Approve Commission"
                  data-confirm-type="success"
                  data-confirm-btn="Approve">
                @csrf
                <button type="submit"
                        class="btn-action-icon btn-action-approve {{ $sizeClass }}"
                        title="Approve Commission"
                        aria-label="Approve Commission {{ $commission->commission_number }}">
                    <i class="bi bi-check-lg"></i>
                </button>
            </form>
        @endif

        @if($commission->canBeRejected())
            <button type="button"
                    class="btn-action-icon btn-action-reject {{ $sizeClass }}"
                    data-bs-toggle="modal"
                    data-bs-target="#commissionRejectModal"
                    data-commission-reject-trigger="1"
                    data-reject-url="{{ route('admin.commissions.reject', $commission) }}"
                    data-commission-number="{{ $commission->commission_number }}"
                    data-commission-amount="{{ $amountFormatted }}"
                    data-commission-agent="{{ $agentLabel }}"
                    title="Reject Commission"
                    aria-label="Reject Commission {{ $commission->commission_number }}">
                <i class="bi bi-x-lg"></i>
            </button>
        @endif

        @if($commission->canBeMarkedPayable() && ! $dueFrom)
            <form action="{{ route('admin.commissions.mark-payable', $commission) }}"
                  method="POST"
                  class="d-inline m-0"
                  data-confirm="Mark commission {{ $commission->commission_number }} of ₹{{ $amountFormatted }} for {{ $agentLabel }} as Payable?"
                  data-confirm-title="Mark as Payable"
                  data-confirm-type="info"
                  data-confirm-btn="Mark Payable">
                @csrf
                <button type="submit"
                        class="btn-action-icon btn-action-payable {{ $sizeClass }}"
                        title="Mark Commission Payable"
                        aria-label="Mark Commission {{ $commission->commission_number }} Payable">
                    <i class="bi bi-wallet2"></i>
                </button>
            </form>
        @endif

        @if($commission->canBePaid() && ! $dueFrom)
            <a href="{{ route('admin.commissions.pay', $commission) }}"
               class="btn-action-icon btn-action-pay {{ $sizeClass }}"
               title="Disburse Commission"
               aria-label="Disburse Commission {{ $commission->commission_number }}">
                <i class="bi bi-credit-card"></i>
            </a>
        @endif
    @endif
</div>
