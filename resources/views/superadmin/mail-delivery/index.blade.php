@extends('superadmin.layouts.app')

@section('page-title', 'Mail Delivery & Automation')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Mail Delivery &amp; Automation</h1>
        <div class="page-breadcrumb">System / Mail Delivery &amp; Scheduled Reminders</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('superadmin.mail.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-inbox me-1"></i> Mail Inbox
        </a>
        <form action="{{ route('superadmin.mail-delivery.run-scheduled') }}" method="POST" class="d-inline m-0"
              data-confirm="Run automated due, overdue, maturity reminders and agent digest now for today?"
              data-confirm-title="Run Scheduled Reminders"
              data-confirm-type="info"
              data-confirm-btn="Run Now">
            @csrf
            <button type="submit" class="btn btn-dark btn-sm">
                <i class="bi bi-send-check me-1"></i> Run Reminders Now
            </button>
        </form>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Automation</div>
                <div class="fw-bold fs-6 mt-1">
                    @if($settings['enabled'])
                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Active</span>
                    @else
                        <span class="badge bg-secondary"><i class="bi bi-pause-circle me-1"></i>Paused</span>
                    @endif
                </div>
                <div class="text-muted mt-1" style="font-size: 0.72rem;">
                    {{ ucfirst($settings['frequency']) }} @ {{ $settings['send_time'] }} ({{ $settings['timezone'] === 'Asia/Kolkata' ? 'IST' : $settings['timezone'] }})
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Sent Today</div>
                <div class="fw-bold fs-4 text-success num-tabular">{{ $kpis['sent_today'] }}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Delivered logs</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Failed Today</div>
                <div class="fw-bold fs-4 {{ $kpis['failed_today'] > 0 ? 'text-danger' : 'text-dark' }} num-tabular">{{ $kpis['failed_today'] }}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Retryable errors</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Due (Next 7d)</div>
                <div class="fw-bold fs-4 text-primary num-tabular">{{ $kpis['due_next_7'] }}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Open installments</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Overdue</div>
                <div class="fw-bold fs-4 {{ $kpis['overdue_count'] > 0 ? 'text-danger' : 'text-dark' }} num-tabular">{{ $kpis['overdue_count'] }}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Past due date</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Maturing (30d)</div>
                <div class="fw-bold fs-4 text-dark num-tabular">{{ $kpis['maturing_30'] }}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Active deposits</div>
            </div>
        </div>
    </div>
</div>

<!-- Navigation Tabs -->
<div class="card mb-3">
    <div class="card-body p-2">
        <div class="d-flex gap-1 overflow-x-auto align-items-center">
            <a href="{{ route('superadmin.mail-delivery.index', ['tab' => 'dispatch']) }}"
               class="btn btn-sm text-nowrap {{ $activeTab === 'dispatch' ? 'btn-dark fw-semibold' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-send me-1"></i> Send by Time Period
            </a>
            <a href="{{ route('superadmin.mail-delivery.index', ['tab' => 'settings']) }}"
               class="btn btn-sm text-nowrap {{ $activeTab === 'settings' ? 'btn-dark fw-semibold' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-sliders me-1"></i> Schedule &amp; Automation Settings
            </a>
            <a href="{{ route('superadmin.mail-delivery.index', ['tab' => 'logs']) }}"
               class="btn btn-sm text-nowrap {{ $activeTab === 'logs' ? 'btn-dark fw-semibold' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-journal-check me-1"></i> Delivery Logs
            </a>
        </div>
    </div>
</div>

@if($activeTab === 'dispatch')
<!-- Tab 1: Manual Period Dispatch -->
<div class="card mb-3">
    <div class="card-header bg-white py-3">
        <h6 class="card-title mb-0 fw-bold"><i class="bi bi-funnel me-1"></i> Filter Deposits &amp; Installments for a Particular Time Period</h6>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('superadmin.mail-delivery.index') }}" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="dispatch">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Email Type</label>
                <select name="dispatch_type" class="form-select form-select-sm">
                    <option value="due_reminders" {{ $dispatchType === 'due_reminders' ? 'selected' : '' }}>Due Payment Reminders</option>
                    <option value="overdue_reminders" {{ $dispatchType === 'overdue_reminders' ? 'selected' : '' }}>Overdue Reminders Only</option>
                    <option value="maturity_reminders" {{ $dispatchType === 'maturity_reminders' ? 'selected' : '' }}>Maturity Reminders</option>
                    <option value="deposit_details" {{ $dispatchType === 'deposit_details' ? 'selected' : '' }}>Deposit Account Details</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) $branchId === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Scheme</label>
                <select name="scheme_id" class="form-select form-select-sm">
                    <option value="">All Schemes</option>
                    @foreach($schemes as $s)
                        <option value="{{ $s->id }}" {{ (string) $schemeId === (string) $s->id ? 'selected' : '' }}>{{ $s->code }} - {{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-1">
                <button type="submit" class="btn btn-dark btn-sm w-100"><i class="bi bi-search"></i></button>
            </div>
        </form>
    </div>
</div>

@php
    $deliverableCount = $eligibleItems->filter(fn ($i) => ! empty($i['email']))->count();
@endphp

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
    <div class="small fw-semibold">{{ $errors->first() }}</div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="card">
    <form method="POST" action="{{ route('superadmin.mail-delivery.send-bulk') }}" id="bulkMailDispatchForm" data-deliverable-count="{{ $deliverableCount }}">
        @csrf
        <input type="hidden" name="dispatch_type" value="{{ $dispatchType }}">
        <input type="hidden" name="from_date" value="{{ $fromDate }}">
        <input type="hidden" name="to_date" value="{{ $toDate }}">
        <input type="hidden" name="branch_id" value="{{ $branchId }}">
        <input type="hidden" name="scheme_id" value="{{ $schemeId }}">
        <input type="hidden" name="agent_id" value="{{ $agentId }}">
        <input type="hidden" name="confirm_send_all" id="confirmSendAllInput" value="0">

        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="card-title mb-0 fw-bold">
                    Matching Accounts ({{ $eligibleItems->count() }})
                </h6>
                <div class="small text-muted">
                    Period: {{ $fromDate }} to {{ $toDate }} &bull;
                    With valid email: {{ $deliverableCount }}
                </div>
            </div>
            @if($eligibleItems->isNotEmpty())
            <button type="button" class="btn btn-primary btn-sm" id="openBulkMailConfirmBtn">
                <i class="bi bi-send me-1"></i>
                <span id="openBulkMailConfirmLabel">Send to All Matching ({{ $deliverableCount }})</span>
            </button>
            @endif
        </div>

        @if($eligibleItems->isNotEmpty())
        <div class="card-body border-bottom bg-light py-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-7">
                    <input type="text" name="custom_message" class="form-control form-control-sm" maxlength="1000"
                           placeholder="Optional custom note included in every email sent in this batch...">
                </div>
                <div class="col-6 col-md-3">
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="checkbox" name="cc_agent" value="1" id="bulkCcAgent" {{ $settings['cc_customer_agent'] ? 'checked' : '' }}>
                        <label class="form-check-label small" for="bulkCcAgent">CC sourcing agent</label>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="checkbox" name="force" value="1" id="bulkForceSend">
                        <label class="form-check-label small" for="bulkForceSend">Allow resend</label>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 36px;">
                                <input type="checkbox" class="form-check-input" id="selectAllDispatch">
                            </th>
                            <th>Account / Scheme</th>
                            <th>Customer &amp; Email</th>
                            <th>Advisor / Branch</th>
                            <th>Period Reason</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($eligibleItems as $item)
                            @php
                                $dep = $item['deposit'];
                            @endphp
                            <tr>
                                <td>
                                    @if(!empty($item['email']))
                                        <input type="checkbox" class="form-check-input dispatch-row-cb" name="deposit_ids[]" value="{{ $dep->id }}">
                                    @else
                                        <span class="text-muted" title="No valid email"><i class="bi bi-slash-circle"></i></span>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('admin.deposits.show', $dep) }}" class="fw-bold text-dark text-decoration-none font-monospace">
                                        {{ $dep->deposit_number }}
                                    </a>
                                    <div class="small text-muted">{{ $dep->scheme?->name ?? 'Deposit' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $dep->customer?->name ?? $dep->lead?->name ?? 'N/A' }}</div>
                                    @if(!empty($item['email']))
                                        <div class="small text-success"><i class="bi bi-envelope-check me-1"></i>{{ $item['email'] }}</div>
                                    @else
                                        <div class="small text-danger"><i class="bi bi-exclamation-circle me-1"></i>No deliverable email</div>
                                    @endif
                                </td>
                                <td class="small">
                                    <div>{{ $dep->agent?->name ?? '—' }}</div>
                                    <div class="text-muted">{{ $dep->branch?->name ?? '—' }}</div>
                                </td>
                                <td class="small">
                                    <span class="badge {{ $item['reminder_mode'] === 'overdue' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-light text-dark border' }}">
                                        {{ $item['reason_label'] }}
                                    </span>
                                </td>
                                <td class="text-end fw-bold num-tabular">₹{{ number_format((float) $item['amount'], 2) }}</td>
                                <td class="small text-nowrap num-tabular">{{ $item['target_date']?->format('d M Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="bi bi-calendar-x fs-3 d-block mb-1"></i>
                                    No matching deposit accounts or installments found between {{ $fromDate }} and {{ $toDate }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </form>
</div>

<div class="modal fade" id="confirmBulkMailModal" tabindex="-1" aria-labelledby="confirmBulkMailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fs-6 fw-bold" id="confirmBulkMailModalLabel">
                    <i class="bi bi-envelope-exclamation me-1"></i> Confirm Email Dispatch
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-2 fw-semibold text-dark" id="confirmBulkMailSummary"></p>
                <p class="small text-muted mb-0" id="confirmBulkMailNote"></p>
            </div>
            <div class="modal-footer bg-light py-2 px-4">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm px-3" id="confirmBulkMailSubmitBtn">Confirm &amp; Send</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('bulkMailDispatchForm');
    const master = document.getElementById('selectAllDispatch');
    const openBtn = document.getElementById('openBulkMailConfirmBtn');
    const openLabel = document.getElementById('openBulkMailConfirmLabel');
    const confirmAllInput = document.getElementById('confirmSendAllInput');
    const modalEl = document.getElementById('confirmBulkMailModal');
    const summaryEl = document.getElementById('confirmBulkMailSummary');
    const noteEl = document.getElementById('confirmBulkMailNote');
    const confirmSubmitBtn = document.getElementById('confirmBulkMailSubmitBtn');

    if (!form) return;

    const totalDeliverable = parseInt(form.getAttribute('data-deliverable-count') || '0', 10);

    function getSelectedCount() {
        return form.querySelectorAll('.dispatch-row-cb:checked').length;
    }

    function updateButtonLabel() {
        if (!openLabel) return;
        const selected = getSelectedCount();
        openLabel.textContent = selected > 0
            ? `Send to Selected (${selected})`
            : `Send to All Matching (${totalDeliverable})`;
    }

    if (master) {
        master.addEventListener('change', function() {
            form.querySelectorAll('.dispatch-row-cb').forEach(function(cb) {
                cb.checked = master.checked;
            });
            updateButtonLabel();
        });
    }

    form.querySelectorAll('.dispatch-row-cb').forEach(function(cb) {
        cb.addEventListener('change', function() {
            if (master && !cb.checked) {
                master.checked = false;
            }
            updateButtonLabel();
        });
    });

    if (openBtn) {
        openBtn.addEventListener('click', function() {
            const selected = getSelectedCount();
            const isSendAll = selected === 0;
            const targetCount = isSendAll ? totalDeliverable : selected;

            if (targetCount <= 0) {
                if (typeof window.showToast === 'function') {
                    window.showToast('No deliverable email recipients match this filter.', 'warning');
                } else {
                    alert('No deliverable email recipients match this filter.');
                }
                return;
            }

            if (confirmAllInput) {
                confirmAllInput.value = isSendAll ? '1' : '0';
            }

            if (modalEl && summaryEl && noteEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                summaryEl.textContent = isSendAll
                    ? `Send emails to ALL ${totalDeliverable} matching account(s) with valid email addresses?`
                    : `Send emails to ${selected} selected account(s)?`;
                noteEl.textContent = isSendAll
                    ? 'No individual rows were checked. Confirming will dispatch this batch to every eligible account matching your active filter.'
                    : 'Only the checked rows will receive this email batch.';
                if (confirmSubmitBtn) {
                    confirmSubmitBtn.textContent = isSendAll
                        ? `Confirm & Send to All ${totalDeliverable}`
                        : `Confirm & Send (${selected})`;
                }
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                return;
            }

            const msg = isSendAll
                ? `No rows selected. Send emails to ALL ${totalDeliverable} matching account(s)?`
                : `Send emails to ${selected} selected account(s)?`;
            if (confirm(msg)) {
                form.submit();
            }
        });
    }

    if (confirmSubmitBtn) {
        confirmSubmitBtn.addEventListener('click', function() {
            confirmSubmitBtn.disabled = true;
            form.submit();
        });
    }

    updateButtonLabel();
});
</script>
@elseif($activeTab === 'settings')
<!-- Tab 2: Automation & Schedule Settings -->
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-clock-history me-1"></i> Automatic Email Schedule &amp; Triggers</h6>
                @if(!empty($settings['last_auto_run_at']))
                    <span class="small text-muted">
                        Last Auto Run: <strong>{{ \Carbon\Carbon::parse($settings['last_auto_run_at'])->timezone($settings['timezone'])->format('d M Y, h:i A') }}</strong>
                    </span>
                @else
                    <span class="small text-muted">Not run automatically yet</span>
                @endif
            </div>
            <form method="POST" action="{{ route('superadmin.mail-delivery.settings.update') }}">
                @csrf
                @method('PUT')
                <div class="card-body">
                    <div class="form-check form-switch mb-4 pb-3 border-bottom">
                        <input class="form-check-input" type="checkbox" role="switch" id="mailAutoEnabled" name="enabled" value="1" {{ $settings['enabled'] ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold" for="mailAutoEnabled">Enable Automatic Scheduled Email Reminders</label>
                        <div class="form-text">Master switch controlling scheduled payment due, overdue, maturity reminders and daily agent digests.</div>
                    </div>

                    <div class="row g-3 mb-4 pb-3 border-bottom">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Schedule Frequency</label>
                            <select name="frequency" class="form-select form-select-sm">
                                <option value="daily" {{ $settings['frequency'] === 'daily' ? 'selected' : '' }}>Every Day</option>
                                <option value="weekdays" {{ $settings['frequency'] === 'weekdays' ? 'selected' : '' }}>Weekdays (Mon–Fri)</option>
                                <option value="weekly" {{ $settings['frequency'] === 'weekly' ? 'selected' : '' }}>Weekly</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Weekly Day</label>
                            <select name="weekly_day" class="form-select form-select-sm">
                                @foreach($weekDays as $val => $label)
                                    <option value="{{ $val }}" {{ (int) $settings['weekly_day'] === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Send Time</label>
                            <input type="time" name="send_time" value="{{ $settings['send_time'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Timezone</label>
                            <select name="timezone" class="form-select form-select-sm">
                                @foreach($timezones as $tzKey => $tzLabel)
                                    <option value="{{ $tzKey }}" {{ $settings['timezone'] === $tzKey ? 'selected' : '' }}>{{ $tzLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted mb-3">Reminder Time Periods (Days Before / Repeat)</h6>
                    <div class="row g-3 mb-4 pb-3 border-bottom">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Due Reminder Days Before</label>
                            <input type="text" name="due_before_days" value="{{ implode(', ', $settings['due_before_days']) }}" class="form-control form-control-sm" required placeholder="7, 3, 1, 0">
                            <div class="form-text">Comma-separated (0 = due today).</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Overdue Repeat Every (Days)</label>
                            <input type="number" name="overdue_repeat_days" value="{{ $settings['overdue_repeat_days'] }}" min="0" max="365" class="form-control form-control-sm" required>
                            <div class="form-text">Sends on day 1 overdue and every N days. Set 0 to disable.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Maturity Days Before</label>
                            <input type="text" name="maturity_before_days" value="{{ implode(', ', $settings['maturity_before_days']) }}" class="form-control form-control-sm" required placeholder="30, 15, 7, 1, 0">
                            <div class="form-text">Comma-separated (0 = maturity date).</div>
                        </div>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted mb-3">Event-Driven Email Toggles</h6>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="dueRemEnabled" name="due_reminders_enabled" value="1" {{ $settings['due_reminders_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="dueRemEnabled">Automatic Deposit Due &amp; Overdue Emails</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="matRemEnabled" name="maturity_reminders_enabled" value="1" {{ $settings['maturity_reminders_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="matRemEnabled">Automatic Maturity Reminder Emails</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="agentDigestEnabled" name="agent_due_digest_enabled" value="1" {{ $settings['agent_due_digest_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="agentDigestEnabled">Daily Agent Due Collections Digest</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="ccAgentEnabled" name="cc_customer_agent" value="1" {{ $settings['cc_customer_agent'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="ccAgentEnabled">CC Sourcing Agent on Customer Emails</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="lifecycleEnabled" name="lifecycle_emails_enabled" value="1" {{ $settings['lifecycle_emails_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="lifecycleEnabled">Deposit Lifecycle Emails (Create / Approve / Activate / Mature / Close / Reject)</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="colReceiptEnabled" name="collection_receipt_emails_enabled" value="1" {{ $settings['collection_receipt_emails_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="colReceiptEnabled">Deposit Collection Verification Receipt Emails</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="commPaidEnabled" name="commission_emails_enabled" value="1" {{ $settings['commission_emails_enabled'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="commPaidEnabled">Commission Payout Emails (when Paid)</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="commApprovedEnabled" name="commission_notify_approved" value="1" {{ $settings['commission_notify_approved'] ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold" for="commApprovedEnabled">Commission Approved / Payable Emails</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end">
                    <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-save me-1"></i> Save Automation Settings</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-envelope-check me-1"></i> Send Test Email</h6>
            </div>
            <form method="POST" action="{{ route('superadmin.mail-delivery.send-test') }}">
                @csrf
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Recipient Email</label>
                        <input type="email" name="email" class="form-control form-control-sm" value="{{ auth()->user()?->email }}" required placeholder="name@example.com">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Optional Note</label>
                        <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="SMTP & automation check"></textarea>
                    </div>
                </div>
                <div class="card-footer bg-white">
                    <button type="submit" class="btn btn-outline-primary btn-sm w-100"><i class="bi bi-send me-1"></i> Send Diagnostic Email</button>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-terminal me-1"></i> Server Cron Setup</h6>
            </div>
            <div class="card-body small text-muted">
                <p class="mb-2">To run automatic reminders at your configured time period, ensure Laravel's scheduler cron runs every minute:</p>
                <code class="d-block bg-light border p-2 rounded text-dark">* * * * * php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
                <p class="mt-2 mb-0">Manual CLI command:<br><code>php artisan mail:send-scheduled-reminders --type=all</code></p>
            </div>
        </div>
    </div>
</div>
@else
<!-- Tab 3: Delivery Logs -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('superadmin.mail-delivery.index') }}" class="d-flex flex-wrap gap-2 align-items-end">
            <input type="hidden" name="tab" value="logs">
            <div style="min-width: 220px;">
                <label class="form-label small text-muted mb-1">Search</label>
                <input type="text" name="log_search" value="{{ request('log_search') }}" class="form-control form-control-sm" placeholder="Email, name, subject...">
            </div>
            <div style="min-width: 170px;">
                <label class="form-label small text-muted mb-1">Mail Type</label>
                <select name="log_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    @foreach($mailTypes as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}" {{ request('log_type') === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label small text-muted mb-1">Trigger</label>
                <select name="log_trigger" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="AUTO" {{ strtoupper((string) request('log_trigger')) === 'AUTO' ? 'selected' : '' }}>AUTO</option>
                    <option value="MANUAL" {{ strtoupper((string) request('log_trigger')) === 'MANUAL' ? 'selected' : '' }}>MANUAL</option>
                </select>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="log_status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="SENT" {{ strtoupper((string) request('log_status')) === 'SENT' ? 'selected' : '' }}>SENT</option>
                    <option value="FAILED" {{ strtoupper((string) request('log_status')) === 'FAILED' ? 'selected' : '' }}>FAILED</option>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('superadmin.mail-delivery.index', ['tab' => 'logs']) }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Type</th>
                        <th>Trigger</th>
                        <th>Recipient</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Sent By</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="small text-muted text-nowrap">{{ $log->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="small text-nowrap"><span class="badge bg-light text-dark border">{{ $log->type_label }}</span></td>
                            <td class="small text-nowrap">
                                <span class="badge {{ $log->trigger_type === 'AUTO' ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-secondary-subtle text-secondary border' }}">
                                    {{ $log->trigger_type }}
                                </span>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $log->recipient_name ?: '—' }}</div>
                                <div class="text-muted font-monospace">{{ $log->recipient_email }}</div>
                                @if(!empty($log->cc_emails))
                                    <div class="text-muted" style="font-size: 0.72rem;">CC: {{ implode(', ', $log->cc_emails) }}</div>
                                @endif
                            </td>
                            <td class="small" style="max-width: 280px;">
                                <div class="text-truncate" title="{{ $log->subject }}">{{ $log->subject }}</div>
                                @if($log->related_type === \App\Models\Deposit::class && $log->related_id)
                                    <a href="{{ route('admin.deposits.show', $log->related_id) }}" class="text-primary text-decoration-none" style="font-size: 0.72rem;">View Deposit #{{ $log->related_id }}</a>
                                @elseif($log->related_type === \App\Models\Commission::class && $log->related_id)
                                    <a href="{{ route('admin.commissions.show', $log->related_id) }}" class="text-primary text-decoration-none" style="font-size: 0.72rem;">View Commission #{{ $log->related_id }}</a>
                                @endif
                            </td>
                            <td class="small text-nowrap">
                                @if($log->isSent())
                                    <span class="badge bg-success">SENT</span>
                                @else
                                    <span class="badge bg-danger" title="{{ $log->error_message }}">FAILED</span>
                                    @if($log->error_message)
                                        <div class="text-danger text-truncate" style="max-width: 180px; font-size: 0.72rem;">{{ $log->error_message }}</div>
                                    @endif
                                @endif
                            </td>
                            <td class="small text-muted text-nowrap">{{ $log->sentBy?->name ?? 'System' }}</td>
                            <td class="text-end text-nowrap">
                                @if($log->isFailed())
                                    <form method="POST" action="{{ route('superadmin.mail-delivery.logs.retry', $log) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-primary btn-sm" title="Retry Email">
                                            <i class="bi bi-arrow-repeat"></i> Retry
                                        </button>
                                    </form>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-envelope-open fs-3 d-block mb-1"></i>
                                No mail delivery logs recorded yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($logs->hasPages())
    <div class="card-footer bg-white border-top py-2 px-3">
        {{ $logs->links() }}
    </div>
    @endif
</div>
@endif
@endsection
