<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Services\MailDeliveryService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class MailDeliveryController extends Controller
{
    public function __construct(
        protected MailDeliveryService $mailDelivery
    ) {}

    /**
     * Super Admin Mail Delivery & Automation Dashboard.
     */
    public function index(Request $request): View
    {
        $settings = $this->mailDelivery->getSettings();
        $tz = (string) $settings['timezone'];
        $today = Carbon::now($tz)->startOfDay();
        $activeTab = in_array($request->input('tab'), ['dispatch', 'settings', 'logs'], true)
            ? (string) $request->input('tab')
            : 'dispatch';

        // Dispatch / time-period preview filters
        $dispatchType = in_array($request->input('dispatch_type'), ['due_reminders', 'overdue_reminders', 'maturity_reminders', 'deposit_details'], true)
            ? (string) $request->input('dispatch_type')
            : 'due_reminders';
        $fromDate = $request->filled('from_date')
            ? Carbon::parse((string) $request->input('from_date'))->startOfDay()
            : $today->copy();
        $toDate = $request->filled('to_date')
            ? Carbon::parse((string) $request->input('to_date'))->startOfDay()
            : $today->copy()->addDays(7);

        if ($toDate->lt($fromDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $schemeId = $request->filled('scheme_id') ? (int) $request->input('scheme_id') : null;
        $agentId = $request->filled('agent_id') ? (int) $request->input('agent_id') : null;

        $eligibleItems = $this->mailDelivery->previewEligibleDepositsForPeriod(
            dispatchType: $dispatchType,
            fromDate: $fromDate,
            toDate: $toDate,
            branchId: $branchId,
            schemeId: $schemeId,
            agentId: $agentId,
        );

        // Delivery log filters
        $logsQuery = MailDeliveryLog::with('sentBy:id,name')->latest('id');
        if ($request->filled('log_status')) {
            $logsQuery->where('status', strtoupper((string) $request->input('log_status')));
        }
        if ($request->filled('log_trigger')) {
            $logsQuery->where('trigger_type', strtoupper((string) $request->input('log_trigger')));
        }
        if ($request->filled('log_type')) {
            $logsQuery->where('mail_type', (string) $request->input('log_type'));
        }
        if ($request->filled('log_search')) {
            $logsQuery->search((string) $request->input('log_search'));
        }
        $logs = $logsQuery->paginate(20)->withQueryString();

        // KPI metrics
        $todayStartUtc = $today->copy()->timezone(config('app.timezone', 'UTC'));
        $todayEndUtc = $today->copy()->endOfDay()->timezone(config('app.timezone', 'UTC'));

        $kpis = [
            'sent_today' => MailDeliveryLog::where('status', MailDeliveryLog::STATUS_SENT)
                ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
                ->count(),
            'failed_today' => MailDeliveryLog::where('status', MailDeliveryLog::STATUS_FAILED)
                ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
                ->count(),
            'due_next_7' => DepositCollection::whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereRaw('paid_amount < due_amount')
                ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
                ->whereHas('deposit', fn ($q) => $q->where('status', Deposit::STATUS_ACTIVE))
                ->count(),
            'overdue_count' => DepositCollection::whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereRaw('paid_amount < due_amount')
                ->whereDate('due_date', '<', $today->toDateString())
                ->whereHas('deposit', fn ($q) => $q->where('status', Deposit::STATUS_ACTIVE))
                ->count(),
            'maturing_30' => Deposit::where('status', Deposit::STATUS_ACTIVE)
                ->whereBetween('maturity_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
                ->count(),
        ];

        $branches = Branch::active()->orderBy('name')->get(['id', 'name', 'code']);
        $schemes = DepositScheme::orderBy('name')->get(['id', 'name', 'code']);
        $agents = Agent::active()->orderBy('name')->get(['id', 'name', 'agent_id']);

        return view('superadmin.mail-delivery.index', [
            'activeTab' => $activeTab,
            'settings' => $settings,
            'kpis' => $kpis,
            'dispatchType' => $dispatchType,
            'fromDate' => $fromDate->toDateString(),
            'toDate' => $toDate->toDateString(),
            'branchId' => $branchId,
            'schemeId' => $schemeId,
            'agentId' => $agentId,
            'eligibleItems' => $eligibleItems,
            'logs' => $logs,
            'mailTypes' => MailDeliveryLog::typeLabels(),
            'branches' => $branches,
            'schemes' => $schemes,
            'agents' => $agents,
            'timezones' => [
                'Asia/Kolkata' => 'Asia/Kolkata (IST, UTC+05:30)',
                'UTC' => 'UTC',
                'Asia/Dubai' => 'Asia/Dubai (UTC+04:00)',
                'Asia/Singapore' => 'Asia/Singapore (UTC+08:00)',
            ],
            'weekDays' => [
                0 => 'Sunday',
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
            ],
        ]);
    }

    /**
     * Save automatic mail scheduling and trigger settings.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'frequency' => ['required', 'string', 'in:daily,weekdays,weekly'],
            'weekly_day' => ['required', 'integer', 'min:0', 'max:6'],
            'send_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'timezone' => ['required', 'string', 'timezone'],
            'due_before_days' => ['required', 'string', 'max:100'],
            'overdue_repeat_days' => ['required', 'integer', 'min:0', 'max:365'],
            'maturity_before_days' => ['required', 'string', 'max:100'],
        ]);

        $dueDays = $this->mailDelivery->parseDayListInput($validated['due_before_days']);
        $maturityDays = $this->mailDelivery->parseDayListInput($validated['maturity_before_days']);

        if (empty($dueDays)) {
            throw ValidationException::withMessages([
                'due_before_days' => 'Enter at least one non-negative day offset (e.g., 7, 3, 1, 0).',
            ]);
        }

        if (empty($maturityDays)) {
            throw ValidationException::withMessages([
                'maturity_before_days' => 'Enter at least one non-negative day offset (e.g., 30, 15, 7, 1, 0).',
            ]);
        }

        $settings = $this->mailDelivery->updateSettings([
            'enabled' => $request->boolean('enabled'),
            'frequency' => $validated['frequency'],
            'weekly_day' => (int) $validated['weekly_day'],
            'send_time' => $validated['send_time'],
            'timezone' => $validated['timezone'],
            'due_reminders_enabled' => $request->boolean('due_reminders_enabled'),
            'due_before_days' => $dueDays,
            'overdue_repeat_days' => (int) $validated['overdue_repeat_days'],
            'maturity_reminders_enabled' => $request->boolean('maturity_reminders_enabled'),
            'maturity_before_days' => $maturityDays,
            'lifecycle_emails_enabled' => $request->boolean('lifecycle_emails_enabled'),
            'collection_receipt_emails_enabled' => $request->boolean('collection_receipt_emails_enabled'),
            'commission_emails_enabled' => $request->boolean('commission_emails_enabled'),
            'commission_notify_approved' => $request->boolean('commission_notify_approved'),
            'agent_due_digest_enabled' => $request->boolean('agent_due_digest_enabled'),
            'cc_customer_agent' => $request->boolean('cc_customer_agent'),
        ]);

        AuditLog::record(
            event: 'mail_automation_settings_updated',
            description: 'Updated mail automation settings (enabled: '.($settings['enabled'] ? 'yes' : 'no').", schedule: {$settings['frequency']} at {$settings['send_time']} {$settings['timezone']}).",
            newValues: $settings,
            user: $request->user()
        );

        return redirect()
            ->route('superadmin.mail-delivery.index', ['tab' => 'settings'])
            ->with('success', 'Mail automation & schedule settings saved successfully.');
    }

    /**
     * Trigger the scheduled reminder pass on demand.
     */
    public function runScheduled(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:all,due,overdue,maturity,digest'],
            'date' => ['nullable', 'date'],
            'force' => ['nullable', 'boolean'],
        ]);

        $settings = $this->mailDelivery->getSettings();
        $tz = (string) $settings['timezone'];
        $referenceDate = ! empty($validated['date'])
            ? Carbon::parse((string) $validated['date'], $tz)
            : Carbon::now($tz);

        $summary = $this->mailDelivery->processScheduledReminders(
            referenceDate: $referenceDate,
            type: (string) ($validated['type'] ?? 'all'),
            force: $request->boolean('force'),
            actor: $request->user(),
            isAutomaticSchedule: false,
        );

        $totalSent = $summary['due_sent'] + $summary['overdue_sent'] + $summary['maturity_sent'] + $summary['digest_sent'];

        AuditLog::record(
            event: 'mail_reminders_run_manual',
            description: "Manually triggered scheduled mail reminders for {$summary['reference_date']}: sent {$totalSent} (due: {$summary['due_sent']}, overdue: {$summary['overdue_sent']}, maturity: {$summary['maturity_sent']}, digest: {$summary['digest_sent']}), skipped: {$summary['skipped']}, failed: {$summary['failed']}.",
            newValues: $summary,
            user: $request->user()
        );

        return redirect()
            ->route('superadmin.mail-delivery.index', ['tab' => 'logs'])
            ->with('success', "Processed reminders for {$summary['reference_date']}: {$totalSent} sent ({$summary['due_sent']} due, {$summary['overdue_sent']} overdue, {$summary['maturity_sent']} maturity, {$summary['digest_sent']} digest), {$summary['skipped']} skipped, {$summary['failed']} failed.");
    }

    /**
     * Manually dispatch emails for a selected time period (selected rows or all matching).
     */
    public function sendBulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'dispatch_type' => ['required', 'string', 'in:due_reminders,overdue_reminders,maturity_reminders,deposit_details'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'deposit_ids' => ['nullable', 'array'],
            'deposit_ids.*' => ['integer', 'exists:deposits,id'],
            'confirm_send_all' => ['nullable', 'boolean'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
            'cc_agent' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ]);

        $selectedIds = ! empty($validated['deposit_ids'])
            ? array_map('intval', $validated['deposit_ids'])
            : [];

        if (empty($selectedIds) && ! $request->boolean('confirm_send_all')) {
            throw ValidationException::withMessages([
                'deposit_ids' => 'Please select at least one account, or explicitly confirm "Send to All Matching" before dispatching.',
            ]);
        }

        $items = $this->mailDelivery->previewEligibleDepositsForPeriod(
            dispatchType: $validated['dispatch_type'],
            fromDate: Carbon::parse($validated['from_date']),
            toDate: Carbon::parse($validated['to_date']),
            branchId: $validated['branch_id'] ?? null,
            schemeId: $validated['scheme_id'] ?? null,
            agentId: $validated['agent_id'] ?? null,
        );

        if (! empty($selectedIds)) {
            $items = $items->filter(fn (array $item): bool => in_array((int) $item['deposit']->id, $selectedIds, true))->values();
        }

        $ccAgent = $request->boolean('cc_agent');
        $force = $request->boolean('force');
        $customMessage = isset($validated['custom_message']) && trim((string) $validated['custom_message']) !== ''
            ? trim((string) $validated['custom_message'])
            : null;
        $dateKey = Carbon::now((string) $this->mailDelivery->getSettings()['timezone'])->toDateString();

        $sent = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($items as $item) {
            /** @var Deposit $deposit */
            $deposit = $item['deposit'];
            $email = $item['email'];
            if (! $email) {
                $skipped++;

                continue;
            }

            $log = match ($validated['dispatch_type']) {
                'due_reminders', 'overdue_reminders' => $this->mailDelivery->sendDepositPaymentDue(
                    deposit: $deposit,
                    installments: ! empty($item['installment_ids'])
                        ? DepositCollection::whereIn('id', $item['installment_ids'])->orderBy('due_date')->get()
                        : null,
                    reminderMode: (string) $item['reminder_mode'],
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    dedupeKey: $force ? null : "bulk_due:{$deposit->id}:{$item['reminder_mode']}:{$dateKey}",
                    force: $force,
                ),
                'maturity_reminders' => $this->mailDelivery->sendDepositMaturityReminder(
                    deposit: $deposit,
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    dedupeKey: $force ? null : "bulk_maturity:{$deposit->id}:{$dateKey}",
                    force: $force,
                ),
                default => $this->mailDelivery->sendDepositDetails(
                    deposit: $deposit,
                    eventType: 'details',
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    dedupeKey: $force ? null : "bulk_details:{$deposit->id}:{$dateKey}",
                    force: $force,
                ),
            };

            if ($log && $log->isSent()) {
                $sent++;
            } elseif ($log && $log->isFailed()) {
                $failed++;
            } else {
                $skipped++;
            }
        }

        AuditLog::record(
            event: 'mail_bulk_period_dispatched',
            description: "Dispatched {$validated['dispatch_type']} emails for period {$validated['from_date']} to {$validated['to_date']}: {$sent} sent, {$skipped} skipped, {$failed} failed.",
            newValues: [
                'dispatch_type' => $validated['dispatch_type'],
                'from_date' => $validated['from_date'],
                'to_date' => $validated['to_date'],
                'sent' => $sent,
                'skipped' => $skipped,
                'failed' => $failed,
            ],
            user: $request->user()
        );

        return redirect()
            ->route('superadmin.mail-delivery.index', [
                'tab' => 'dispatch',
                'dispatch_type' => $validated['dispatch_type'],
                'from_date' => $validated['from_date'],
                'to_date' => $validated['to_date'],
                'branch_id' => $validated['branch_id'] ?? null,
                'scheme_id' => $validated['scheme_id'] ?? null,
                'agent_id' => $validated['agent_id'] ?? null,
            ])
            ->with('success', "Period email dispatch complete ({$validated['from_date']} to {$validated['to_date']}): {$sent} sent, {$skipped} skipped, {$failed} failed.");
    }

    /**
     * Send an email directly for a specific deposit (details, due reminder, or maturity reminder).
     */
    public function sendDepositEmail(Request $request, Deposit $deposit): RedirectResponse
    {
        $validated = $request->validate([
            'mail_kind' => ['required', 'string', 'in:details,due_reminder,overdue_reminder,maturity_reminder'],
            'email' => ['required', 'email', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
            'cc_agent' => ['nullable', 'boolean'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $customMessage = isset($validated['custom_message']) && trim((string) $validated['custom_message']) !== ''
            ? trim((string) $validated['custom_message'])
            : null;
        $ccAgent = $request->boolean('cc_agent');

        try {
            $log = match ($validated['mail_kind']) {
                'due_reminder' => $this->mailDelivery->sendDepositPaymentDue(
                    deposit: $deposit,
                    reminderMode: 'upcoming',
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    throwOnFailure: true,
                    force: true,
                ),
                'overdue_reminder' => $this->mailDelivery->sendDepositPaymentDue(
                    deposit: $deposit,
                    reminderMode: 'overdue',
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    throwOnFailure: true,
                    force: true,
                ),
                'maturity_reminder' => $this->mailDelivery->sendDepositMaturityReminder(
                    deposit: $deposit,
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    throwOnFailure: true,
                    force: true,
                ),
                default => $this->mailDelivery->sendDepositDetails(
                    deposit: $deposit,
                    eventType: 'details',
                    recipientEmail: $email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $request->user(),
                    throwOnFailure: true,
                    force: true,
                ),
            };
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        } catch (Throwable $e) {
            return back()->with('error', 'Failed to send email: '.$e->getMessage());
        }

        $kindLabel = str_replace('_', ' ', $validated['mail_kind']);

        AuditLog::record(
            event: 'deposit_email_sent_manual',
            description: "Super Admin sent {$kindLabel} email for Deposit [{$deposit->deposit_number}] to {$email}.",
            auditable: $deposit,
            newValues: [
                'mail_kind' => $validated['mail_kind'],
                'email' => $email,
                'cc_emails' => $log?->cc_emails,
            ],
            user: $request->user()
        );

        return back()->with('success', ucfirst($kindLabel)." email for deposit '{$deposit->deposit_number}' sent to {$email}.");
    }

    /**
     * Send a commission status/payout email manually to the agent.
     */
    public function sendCommissionEmail(Request $request, Commission $commission): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $eventType = match (strtoupper((string) $commission->status)) {
            Commission::STATUS_PAID => 'paid',
            Commission::STATUS_APPROVED => 'approved',
            Commission::STATUS_PAYABLE => 'payable',
            Commission::STATUS_REJECTED => 'rejected',
            default => 'details',
        };

        try {
            $this->mailDelivery->sendCommissionStatus(
                commission: $commission,
                eventType: $eventType,
                recipientEmail: $email,
                customMessage: $validated['custom_message'] ?? null,
                triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                actor: $request->user(),
                throwOnFailure: true,
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Failed to send commission email: '.$e->getMessage());
        }

        AuditLog::record(
            event: 'commission_email_sent_manual',
            description: "Super Admin sent commission update email for [{$commission->commission_number}] to {$email}.",
            auditable: $commission,
            newValues: ['email' => $email, 'event_type' => $eventType],
            user: $request->user()
        );

        return back()->with('success', "Commission update email for [{$commission->commission_number}] sent to {$email}.");
    }

    /**
     * Send/resend a deposit collection receipt email manually.
     */
    public function sendDepositSubmissionEmail(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $email = strtolower(trim((string) $validated['email']));

        try {
            $this->mailDelivery->sendDepositCollectionReceipt(
                submission: $submission,
                recipientEmail: $email,
                customMessage: $validated['custom_message'] ?? null,
                triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                actor: $request->user(),
                throwOnFailure: true,
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Failed to send deposit collection receipt: '.$e->getMessage());
        }

        return back()->with('success', "Deposit collection receipt sent to {$email}.");
    }

    /**
     * Send a diagnostic test email.
     */
    public function sendTest(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $log = $this->mailDelivery->sendTestEmail(
                recipientEmail: (string) $validated['email'],
                note: $validated['note'] ?? null,
                actor: $request->user(),
            );
        } catch (Throwable $e) {
            return redirect()
                ->route('superadmin.mail-delivery.index', ['tab' => 'settings'])
                ->with('error', 'Test email failed: '.$e->getMessage());
        }

        return redirect()
            ->route('superadmin.mail-delivery.index', ['tab' => 'logs'])
            ->with('success', "Test email sent successfully to {$log->recipient_email}.");
    }

    /**
     * Retry a failed delivery log.
     */
    public function retryLog(Request $request, MailDeliveryLog $mailDeliveryLog): RedirectResponse
    {
        try {
            $retried = $this->mailDelivery->retryLog($mailDeliveryLog, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        } catch (Throwable $e) {
            return back()->with('error', 'Retry failed: '.$e->getMessage());
        }

        return back()->with('success', "Email retried successfully and sent to {$retried->recipient_email}.");
    }
}
