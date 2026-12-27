<?php

namespace App\Services;

use App\Mail\AgentDueDigestMail;
use App\Mail\CommissionStatusMail;
use App\Mail\DepositCollectionReceiptMail;
use App\Mail\DepositDetailsMail;
use App\Mail\DepositMaturityReminderMail;
use App\Mail\DepositPaymentDueMail;
use App\Mail\TestEmail;
use App\Models\Agent;
use App\Models\CollectionCustomerAssignment;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\MailDeliveryLog;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class MailDeliveryService
{
    public const SETTINGS_GROUP = 'mail_automation';

    /**
     * @var array<string, mixed>
     */
    public const DEFAULT_SETTINGS = [
        'enabled' => true,
        'frequency' => 'daily',
        'weekly_day' => 1,
        'send_time' => '09:00',
        'timezone' => 'Asia/Kolkata',
        'due_reminders_enabled' => true,
        'due_before_days' => [7, 3, 1, 0],
        'overdue_repeat_days' => 7,
        'maturity_reminders_enabled' => true,
        'maturity_before_days' => [30, 15, 7, 1, 0],
        'lifecycle_emails_enabled' => true,
        'collection_receipt_emails_enabled' => true,
        'commission_emails_enabled' => true,
        'commission_notify_approved' => false,
        'agent_due_digest_enabled' => true,
        'cc_customer_agent' => true,
        'last_auto_run_at' => null,
    ];

    /**
     * Determine whether an email address is valid and deliverable.
     */
    public function isDeliverableEmail(?string $email): bool
    {
        if (! is_string($email)) {
            return false;
        }

        $trimmed = trim($email);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $lower = strtolower($trimmed);

        return ! str_ends_with($lower, '@pigmi.local')
            && ! str_ends_with($lower, '.invalid');
    }

    /**
     * Get resolved mail automation settings with safe defaults.
     *
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $resolved = self::DEFAULT_SETTINGS;

        try {
            if (! Schema::hasTable('settings')) {
                return $resolved;
            }

            $stored = Setting::getGroup(self::SETTINGS_GROUP);
            foreach (self::DEFAULT_SETTINGS as $key => $default) {
                $fullKey = self::SETTINGS_GROUP.'.'.$key;
                if (array_key_exists($fullKey, $stored) && $stored[$fullKey] !== null) {
                    $resolved[$key] = $stored[$fullKey];
                }
            }
        } catch (Throwable $e) {
            Log::warning('Failed to read mail automation settings: '.$e->getMessage());
        }

        $resolved['due_before_days'] = $this->normalizeDayList($resolved['due_before_days'], [7, 3, 1, 0]);
        $resolved['maturity_before_days'] = $this->normalizeDayList($resolved['maturity_before_days'], [30, 15, 7, 1, 0]);
        $resolved['overdue_repeat_days'] = max(0, min(365, (int) $resolved['overdue_repeat_days']));
        $resolved['weekly_day'] = max(0, min(6, (int) $resolved['weekly_day']));
        $resolved['frequency'] = in_array($resolved['frequency'], ['daily', 'weekdays', 'weekly'], true)
            ? $resolved['frequency']
            : 'daily';
        $resolved['send_time'] = preg_match('/^\d{2}:\d{2}$/', (string) $resolved['send_time'])
            ? (string) $resolved['send_time']
            : '09:00';
        $resolved['timezone'] = in_array((string) $resolved['timezone'], timezone_identifiers_list(), true)
            ? (string) $resolved['timezone']
            : 'Asia/Kolkata';

        return $resolved;
    }

    /**
     * Persist updated mail automation settings.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSettings(array $input): array
    {
        $boolKeys = [
            'enabled',
            'due_reminders_enabled',
            'maturity_reminders_enabled',
            'lifecycle_emails_enabled',
            'collection_receipt_emails_enabled',
            'commission_emails_enabled',
            'commission_notify_approved',
            'agent_due_digest_enabled',
            'cc_customer_agent',
        ];

        foreach ($boolKeys as $key) {
            if (array_key_exists($key, $input)) {
                Setting::set(
                    self::SETTINGS_GROUP.'.'.$key,
                    (bool) $input[$key],
                    'boolean',
                    self::SETTINGS_GROUP
                );
            }
        }

        if (array_key_exists('frequency', $input)) {
            $freq = in_array($input['frequency'], ['daily', 'weekdays', 'weekly'], true) ? $input['frequency'] : 'daily';
            Setting::set(self::SETTINGS_GROUP.'.frequency', $freq, 'string', self::SETTINGS_GROUP);
        }

        if (array_key_exists('weekly_day', $input)) {
            Setting::set(self::SETTINGS_GROUP.'.weekly_day', max(0, min(6, (int) $input['weekly_day'])), 'integer', self::SETTINGS_GROUP);
        }

        if (array_key_exists('send_time', $input)) {
            $time = trim((string) $input['send_time']);
            if (preg_match('/^\d{2}:\d{2}$/', $time)) {
                Setting::set(self::SETTINGS_GROUP.'.send_time', $time, 'string', self::SETTINGS_GROUP);
            }
        }

        if (array_key_exists('timezone', $input)) {
            $tz = trim((string) $input['timezone']);
            if (in_array($tz, timezone_identifiers_list(), true)) {
                Setting::set(self::SETTINGS_GROUP.'.timezone', $tz, 'string', self::SETTINGS_GROUP);
            }
        }

        if (array_key_exists('due_before_days', $input)) {
            $days = $this->parseDayListInput($input['due_before_days']);
            Setting::set(self::SETTINGS_GROUP.'.due_before_days', $days, 'json', self::SETTINGS_GROUP);
        }

        if (array_key_exists('maturity_before_days', $input)) {
            $days = $this->parseDayListInput($input['maturity_before_days']);
            Setting::set(self::SETTINGS_GROUP.'.maturity_before_days', $days, 'json', self::SETTINGS_GROUP);
        }

        if (array_key_exists('overdue_repeat_days', $input)) {
            Setting::set(
                self::SETTINGS_GROUP.'.overdue_repeat_days',
                max(0, min(365, (int) $input['overdue_repeat_days'])),
                'integer',
                self::SETTINGS_GROUP
            );
        }

        Setting::clearRuntimeCache();

        return $this->getSettings();
    }

    /**
     * Check whether the automated scheduler should run right now.
     */
    public function shouldRunScheduledNow(?CarbonInterface $now = null): bool
    {
        $settings = $this->getSettings();
        if (! $settings['enabled']) {
            return false;
        }

        $tz = (string) $settings['timezone'];
        $localNow = ($now ? Carbon::instance($now) : Carbon::now($tz))->setTimezone($tz);

        $frequency = (string) $settings['frequency'];
        if ($frequency === 'weekdays' && $localNow->isWeekend()) {
            return false;
        }
        if ($frequency === 'weekly' && $localNow->dayOfWeek !== (int) $settings['weekly_day']) {
            return false;
        }

        if ($localNow->format('H:i') < (string) $settings['send_time']) {
            return false;
        }

        $lastRunRaw = $settings['last_auto_run_at'] ?? null;
        if (! empty($lastRunRaw)) {
            try {
                $lastRunLocal = Carbon::parse((string) $lastRunRaw)->setTimezone($tz);
                if ($lastRunLocal->toDateString() === $localNow->toDateString()) {
                    return false;
                }
            } catch (Throwable $e) {
                // Continue if stored timestamp is malformed
            }
        }

        return true;
    }

    /**
     * Record that the automatic scheduler completed a run.
     */
    public function markAutoRunCompleted(?CarbonInterface $now = null): void
    {
        $tz = (string) $this->getSettings()['timezone'];
        $stamp = ($now ? Carbon::instance($now) : Carbon::now($tz))->setTimezone($tz)->toIso8601String();
        Setting::set(self::SETTINGS_GROUP.'.last_auto_run_at', $stamp, 'string', self::SETTINGS_GROUP);
        Setting::clearRuntimeCache();
    }

    /**
     * Resolve customer email for a deposit account.
     */
    public function resolveDepositRecipientEmail(Deposit $deposit): ?string
    {
        $deposit->loadMissing(['customer', 'lead']);

        $candidates = [
            $deposit->customer?->email,
            $deposit->lead?->email,
        ];

        foreach ($candidates as $candidate) {
            if ($this->isDeliverableEmail($candidate)) {
                return strtolower(trim((string) $candidate));
            }
        }

        return null;
    }

    /**
     * Resolve optional CC list containing the deposit's sourcing agent when appropriate.
     *
     * @return list<string>
     */
    protected function resolveAgentCc(Deposit $deposit, string $primaryEmail, ?bool $ccAgentOverride = null): array
    {
        $shouldCc = $ccAgentOverride ?? (bool) $this->getSettings()['cc_customer_agent'];
        if (! $shouldCc) {
            return [];
        }

        $deposit->loadMissing('agent');
        $agentEmail = $deposit->agent?->email;
        if (! $this->isDeliverableEmail($agentEmail)) {
            return [];
        }

        $normalized = strtolower(trim((string) $agentEmail));

        return $normalized !== strtolower(trim($primaryEmail)) ? [$normalized] : [];
    }

    /**
     * Send a deposit details or lifecycle summary email.
     */
    public function sendDepositDetails(
        Deposit $deposit,
        string $eventType = 'details',
        ?string $recipientEmail = null,
        ?string $customMessage = null,
        ?bool $ccAgent = null,
        string $triggerType = MailDeliveryLog::TRIGGER_MANUAL,
        ?User $actor = null,
        bool $throwOnFailure = false,
        ?string $dedupeKey = null,
        bool $force = false,
        bool $respectLifecycleToggle = false,
    ): ?MailDeliveryLog {
        if ($respectLifecycleToggle && ! $this->getSettings()['lifecycle_emails_enabled']) {
            return null;
        }

        $deposit->loadMissing(['customer', 'lead', 'branch', 'agent.rank', 'scheme.schemeType', 'collections']);

        $toEmail = $recipientEmail !== null && trim($recipientEmail) !== ''
            ? strtolower(trim($recipientEmail))
            : $this->resolveDepositRecipientEmail($deposit);

        if (! $this->isDeliverableEmail($toEmail)) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'email' => 'A valid customer email address is required to send this email.',
                ]);
            }

            return null;
        }

        $cc = $this->resolveAgentCc($deposit, $toEmail, $ccAgent);
        $mailable = new DepositDetailsMail($deposit, $eventType, $customMessage);
        $mailType = $eventType === 'details'
            ? MailDeliveryLog::TYPE_DEPOSIT_DETAILS
            : MailDeliveryLog::TYPE_DEPOSIT_LIFECYCLE;

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $deposit->customer?->name ?? $deposit->lead?->name ?? 'Customer',
            recipientType: 'customer',
            ccEmails: $cc,
            mailType: $mailType,
            triggerType: $triggerType,
            related: $deposit,
            actor: $actor,
            dedupeKey: $dedupeKey,
            force: $force,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'event_type' => $eventType,
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send a payment due / overdue reminder email for a deposit's open installment(s).
     *
     * @param  Collection<int, DepositCollection>|null  $installments
     */
    public function sendDepositPaymentDue(
        Deposit $deposit,
        ?Collection $installments = null,
        string $reminderMode = 'upcoming',
        ?string $recipientEmail = null,
        ?string $customMessage = null,
        ?bool $ccAgent = null,
        string $triggerType = MailDeliveryLog::TRIGGER_MANUAL,
        ?User $actor = null,
        bool $throwOnFailure = false,
        ?string $dedupeKey = null,
        bool $force = false,
        ?CarbonInterface $referenceDate = null,
    ): ?MailDeliveryLog {
        $deposit->loadMissing(['customer', 'lead', 'branch', 'agent.rank', 'scheme', 'collections']);

        $openInstallments = $installments ?? $deposit->collections
            ->filter(fn (DepositCollection $c): bool => ! $c->isPaid() && ! $c->isCancelled() && $c->outstanding_amount > 0)
            ->values();

        if ($openInstallments->isEmpty()) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'installments' => "Deposit {$deposit->deposit_number} has no pending or overdue installments.",
                ]);
            }

            return null;
        }

        $toEmail = $recipientEmail !== null && trim($recipientEmail) !== ''
            ? strtolower(trim($recipientEmail))
            : $this->resolveDepositRecipientEmail($deposit);

        if (! $this->isDeliverableEmail($toEmail)) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'email' => 'A valid customer email address is required to send the payment reminder.',
                ]);
            }

            return null;
        }

        $cc = $this->resolveAgentCc($deposit, $toEmail, $ccAgent);
        $mailable = new DepositPaymentDueMail($deposit, $openInstallments, $reminderMode, $customMessage, $referenceDate);

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $deposit->customer?->name ?? $deposit->lead?->name ?? 'Customer',
            recipientType: 'customer',
            ccEmails: $cc,
            mailType: MailDeliveryLog::TYPE_DEPOSIT_PAYMENT_DUE,
            triggerType: $triggerType,
            related: $deposit,
            actor: $actor,
            dedupeKey: $dedupeKey,
            force: $force,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'reminder_mode' => $reminderMode,
                'installment_ids' => $openInstallments->pluck('id')->values()->all(),
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send a deposit maturity reminder email.
     */
    public function sendDepositMaturityReminder(
        Deposit $deposit,
        ?string $recipientEmail = null,
        ?string $customMessage = null,
        ?bool $ccAgent = null,
        string $triggerType = MailDeliveryLog::TRIGGER_MANUAL,
        ?User $actor = null,
        bool $throwOnFailure = false,
        ?string $dedupeKey = null,
        bool $force = false,
        ?CarbonInterface $referenceDate = null,
    ): ?MailDeliveryLog {
        $deposit->loadMissing(['customer', 'lead', 'branch', 'agent.rank', 'scheme']);

        $toEmail = $recipientEmail !== null && trim($recipientEmail) !== ''
            ? strtolower(trim($recipientEmail))
            : $this->resolveDepositRecipientEmail($deposit);

        if (! $this->isDeliverableEmail($toEmail)) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'email' => 'A valid customer email address is required to send the maturity reminder.',
                ]);
            }

            return null;
        }

        $cc = $this->resolveAgentCc($deposit, $toEmail, $ccAgent);
        $mailable = new DepositMaturityReminderMail($deposit, $customMessage, $referenceDate);

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $deposit->customer?->name ?? $deposit->lead?->name ?? 'Customer',
            recipientType: 'customer',
            ccEmails: $cc,
            mailType: MailDeliveryLog::TYPE_DEPOSIT_MATURITY_REMINDER,
            triggerType: $triggerType,
            related: $deposit,
            actor: $actor,
            dedupeKey: $dedupeKey,
            force: $force,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'maturity_date' => $deposit->maturity_date?->toDateString(),
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send a verified deposit collection submission receipt email.
     */
    public function sendDepositCollectionReceipt(
        DepositCollectionSubmission $submission,
        ?string $recipientEmail = null,
        ?string $customMessage = null,
        string $triggerType = MailDeliveryLog::TRIGGER_AUTO,
        ?User $actor = null,
        bool $throwOnFailure = false,
        bool $respectToggle = false,
    ): ?MailDeliveryLog {
        if ($respectToggle && ! $this->getSettings()['collection_receipt_emails_enabled']) {
            return null;
        }

        $submission->loadMissing(['deposit', 'scheme', 'customer', 'agent', 'branch', 'verifiedBy']);

        $toEmail = $recipientEmail !== null && trim($recipientEmail) !== ''
            ? strtolower(trim($recipientEmail))
            : (is_string($submission->customer?->email) ? strtolower(trim($submission->customer->email)) : null);

        if (! $this->isDeliverableEmail($toEmail)) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'email' => 'A valid customer email address is required to send the payment receipt.',
                ]);
            }

            return null;
        }

        $mailable = new DepositCollectionReceiptMail($submission, $customMessage);

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $submission->customer?->name ?? 'Customer',
            recipientType: 'customer',
            ccEmails: [],
            mailType: MailDeliveryLog::TYPE_DEPOSIT_COLLECTION_RECEIPT,
            triggerType: $triggerType,
            related: $submission,
            actor: $actor,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'receipt_number' => $submission->receipt_number,
                'collection_number' => $submission->collection_number,
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send a commission status/payout notification email to the agent.
     */
    public function sendCommissionStatus(
        Commission $commission,
        string $eventType = 'paid',
        ?string $recipientEmail = null,
        ?string $customMessage = null,
        string $triggerType = MailDeliveryLog::TRIGGER_AUTO,
        ?User $actor = null,
        bool $throwOnFailure = false,
        bool $respectToggle = false,
    ): ?MailDeliveryLog {
        if ($respectToggle) {
            $settings = $this->getSettings();
            if ($eventType === 'paid' && ! $settings['commission_emails_enabled']) {
                return null;
            }
            if (in_array($eventType, ['approved', 'payable'], true) && ! $settings['commission_notify_approved']) {
                return null;
            }
        }

        $commission->loadMissing(['agent.rank', 'customer', 'deposit.scheme', 'branch', 'payer', 'approver']);

        $toEmail = $recipientEmail !== null && trim($recipientEmail) !== ''
            ? strtolower(trim($recipientEmail))
            : (is_string($commission->agent?->email) ? strtolower(trim($commission->agent->email)) : null);

        if (! $this->isDeliverableEmail($toEmail)) {
            if ($throwOnFailure) {
                throw ValidationException::withMessages([
                    'email' => 'A valid agent email address is required to send this commission update.',
                ]);
            }

            return null;
        }

        $mailable = new CommissionStatusMail($commission, $eventType, $customMessage);

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $commission->agent?->name ?? 'Agent',
            recipientType: 'agent',
            ccEmails: [],
            mailType: MailDeliveryLog::TYPE_COMMISSION_STATUS,
            triggerType: $triggerType,
            related: $commission,
            actor: $actor,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'event_type' => $eventType,
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send an agent daily digest of upcoming and overdue assigned installments.
     *
     * @param  Collection<int, DepositCollection>  $upcomingInstallments
     * @param  Collection<int, DepositCollection>  $overdueInstallments
     */
    public function sendAgentDueDigest(
        Agent $agent,
        Collection $upcomingInstallments,
        Collection $overdueInstallments,
        ?CarbonInterface $referenceDate = null,
        ?string $customMessage = null,
        string $triggerType = MailDeliveryLog::TRIGGER_AUTO,
        ?User $actor = null,
        ?string $dedupeKey = null,
        bool $force = false,
        bool $throwOnFailure = false,
    ): ?MailDeliveryLog {
        if ($upcomingInstallments->isEmpty() && $overdueInstallments->isEmpty()) {
            return null;
        }

        $toEmail = is_string($agent->email) ? strtolower(trim($agent->email)) : null;
        if (! $this->isDeliverableEmail($toEmail)) {
            return null;
        }

        $mailable = new AgentDueDigestMail($agent, $upcomingInstallments, $overdueInstallments, $referenceDate, $customMessage);

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: $agent->name,
            recipientType: 'agent',
            ccEmails: [],
            mailType: MailDeliveryLog::TYPE_AGENT_DUE_DIGEST,
            triggerType: $triggerType,
            related: $agent,
            actor: $actor,
            dedupeKey: $dedupeKey,
            force: $force,
            throwOnFailure: $throwOnFailure,
            meta: array_filter([
                'upcoming_count' => $upcomingInstallments->count(),
                'overdue_count' => $overdueInstallments->count(),
                'custom_message' => $customMessage,
            ]),
        );
    }

    /**
     * Send a diagnostic test email and log the delivery result.
     */
    public function sendTestEmail(string $recipientEmail, ?string $note = null, ?User $actor = null): MailDeliveryLog
    {
        $toEmail = strtolower(trim($recipientEmail));
        if (! $this->isDeliverableEmail($toEmail)) {
            throw ValidationException::withMessages([
                'email' => 'Please enter a valid recipient email address.',
            ]);
        }

        $mailable = new TestEmail($note ?: 'Manual diagnostic email initiated by Super Admin.');

        return $this->sendAndLog(
            mailable: $mailable,
            toEmail: $toEmail,
            recipientName: null,
            recipientType: 'custom',
            ccEmails: [],
            mailType: MailDeliveryLog::TYPE_TEST_EMAIL,
            triggerType: MailDeliveryLog::TRIGGER_MANUAL,
            related: null,
            actor: $actor,
            throwOnFailure: true,
        );
    }

    /**
     * Retry a previously failed mail delivery log entry.
     */
    public function retryLog(MailDeliveryLog $log, User $actor): MailDeliveryLog
    {
        $meta = is_array($log->meta) ? $log->meta : [];
        $customMessage = isset($meta['custom_message']) ? (string) $meta['custom_message'] : null;
        $ccAgent = ! empty($log->cc_emails);

        $related = $log->related;
        $result = match ($log->mail_type) {
            MailDeliveryLog::TYPE_DEPOSIT_DETAILS,
            MailDeliveryLog::TYPE_DEPOSIT_LIFECYCLE => $related instanceof Deposit
                ? $this->sendDepositDetails(
                    deposit: $related,
                    eventType: (string) ($meta['event_type'] ?? 'details'),
                    recipientEmail: $log->recipient_email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $actor,
                    throwOnFailure: true,
                    force: true,
                )
                : null,
            MailDeliveryLog::TYPE_DEPOSIT_PAYMENT_DUE => $related instanceof Deposit
                ? $this->sendDepositPaymentDue(
                    deposit: $related,
                    installments: ! empty($meta['installment_ids'])
                        ? DepositCollection::whereIn('id', $meta['installment_ids'])
                            ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                            ->get()
                        : null,
                    reminderMode: (string) ($meta['reminder_mode'] ?? 'upcoming'),
                    recipientEmail: $log->recipient_email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $actor,
                    throwOnFailure: true,
                    force: true,
                )
                : null,
            MailDeliveryLog::TYPE_DEPOSIT_MATURITY_REMINDER => $related instanceof Deposit
                ? $this->sendDepositMaturityReminder(
                    deposit: $related,
                    recipientEmail: $log->recipient_email,
                    customMessage: $customMessage,
                    ccAgent: $ccAgent,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $actor,
                    throwOnFailure: true,
                    force: true,
                )
                : null,
            MailDeliveryLog::TYPE_DEPOSIT_COLLECTION_RECEIPT => $related instanceof DepositCollectionSubmission
                ? $this->sendDepositCollectionReceipt(
                    submission: $related,
                    recipientEmail: $log->recipient_email,
                    customMessage: $customMessage,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $actor,
                    throwOnFailure: true,
                )
                : null,
            MailDeliveryLog::TYPE_COMMISSION_STATUS => $related instanceof Commission
                ? $this->sendCommissionStatus(
                    commission: $related,
                    eventType: (string) ($meta['event_type'] ?? 'paid'),
                    recipientEmail: $log->recipient_email,
                    customMessage: $customMessage,
                    triggerType: MailDeliveryLog::TRIGGER_MANUAL,
                    actor: $actor,
                    throwOnFailure: true,
                )
                : null,
            MailDeliveryLog::TYPE_TEST_EMAIL => $this->sendTestEmail(
                recipientEmail: $log->recipient_email,
                note: 'Retry of previous diagnostic email.',
                actor: $actor,
            ),
            default => null,
        };

        if (! $result) {
            throw ValidationException::withMessages([
                'retry' => 'This email log cannot be retried because its linked record is no longer available or supported.',
            ]);
        }

        return $result;
    }

    /**
     * Process scheduled deposit due/overdue reminders, maturity reminders, and agent due digests.
     *
     * Supports both automatic relative-day windows and explicit [fromDate, toDate] time periods.
     *
     * @return array{
     *     reference_date: string,
     *     dry_run: bool,
     *     due_sent: int,
     *     overdue_sent: int,
     *     maturity_sent: int,
     *     digest_sent: int,
     *     skipped: int,
     *     failed: int,
     * }
     */
    public function processScheduledReminders(
        ?CarbonInterface $referenceDate = null,
        string $type = 'all',
        ?string $fromDate = null,
        ?string $toDate = null,
        bool $force = false,
        bool $dryRun = false,
        ?User $actor = null,
        bool $isAutomaticSchedule = false,
    ): array {
        $settings = $this->getSettings();
        $tz = (string) $settings['timezone'];
        $localDateString = $referenceDate
            ? Carbon::instance($referenceDate)->toDateString()
            : Carbon::now($tz)->toDateString();
        $today = Carbon::createFromFormat('Y-m-d', $localDateString, 'UTC')->startOfDay();
        $dateKey = $today->toDateString();

        $normalizedType = strtolower(trim($type ?: 'all'));
        $triggerType = $isAutomaticSchedule ? MailDeliveryLog::TRIGGER_AUTO : MailDeliveryLog::TRIGGER_MANUAL;

        $summary = [
            'reference_date' => $dateKey,
            'dry_run' => $dryRun,
            'due_sent' => 0,
            'overdue_sent' => 0,
            'maturity_sent' => 0,
            'digest_sent' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        $existingDedupeKeys = (! $force && Schema::hasTable('mail_delivery_logs'))
            ? MailDeliveryLog::query()
                ->where('status', MailDeliveryLog::STATUS_SENT)
                ->where('dedupe_key', 'like', "%:{$dateKey}")
                ->pluck('dedupe_key')
                ->filter()
                ->flip()
                ->all()
            : [];

        $hasExplicitRange = ! empty($fromDate) && ! empty($toDate);
        $rangeStart = $hasExplicitRange ? Carbon::parse($fromDate)->startOfDay() : null;
        $rangeEnd = $hasExplicitRange ? Carbon::parse($toDate)->startOfDay() : null;

        // 1. Deposit Payment Due & Overdue Reminders
        $shouldProcessDue = in_array($normalizedType, ['all', 'due', 'overdue'], true)
            && (! $isAutomaticSchedule || (bool) $settings['due_reminders_enabled']);

        if ($shouldProcessDue) {
            $dueBeforeDays = $settings['due_before_days'];
            $overdueRepeatDays = (int) $settings['overdue_repeat_days'];

            $openInstallments = DepositCollection::with([
                'deposit.customer',
                'deposit.lead',
                'deposit.branch',
                'deposit.agent.rank',
                'deposit.scheme',
            ])
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereRaw('paid_amount < due_amount')
                ->whereHas('deposit', fn ($q) => $q->where('status', Deposit::STATUS_ACTIVE))
                ->when($hasExplicitRange, function ($q) use ($rangeStart, $rangeEnd): void {
                    $q->whereBetween('due_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()]);
                })
                ->orderBy('due_date')
                ->get();

            foreach ($openInstallments->groupBy('deposit_id') as $depositId => $depositInstallments) {
                /** @var Deposit|null $deposit */
                $deposit = $depositInstallments->first()?->deposit;
                if (! $deposit) {
                    continue;
                }

                $toEmail = $this->resolveDepositRecipientEmail($deposit);
                if (! $toEmail) {
                    $summary['skipped']++;

                    continue;
                }

                $overdueList = collect();
                $upcomingList = collect();
                $triggeredUpcomingOffsets = [];
                $triggeredOverdue = false;

                foreach ($depositInstallments as $inst) {
                    if (! $inst->due_date) {
                        continue;
                    }

                    $dueCarbon = Carbon::createFromFormat('Y-m-d', $inst->due_date->toDateString(), 'UTC')->startOfDay();
                    $daysDiff = (int) $today->diffInDays($dueCarbon, false);

                    if ($daysDiff < 0) {
                        $daysOverdue = abs($daysDiff);
                        $overdueList->push($inst);

                        if ($hasExplicitRange || $normalizedType === 'overdue') {
                            $triggeredOverdue = true;
                        } elseif ($overdueRepeatDays > 0 && ($daysOverdue === 1 || $daysOverdue % $overdueRepeatDays === 0)) {
                            $triggeredOverdue = true;
                        }
                    } else {
                        $upcomingList->push($inst);

                        if ($normalizedType === 'overdue') {
                            continue;
                        }

                        if ($hasExplicitRange) {
                            $triggeredUpcomingOffsets[] = $daysDiff;
                        } elseif (in_array($daysDiff, $dueBeforeDays, true)) {
                            $triggeredUpcomingOffsets[] = $daysDiff;
                        }
                    }
                }

                $selectedMode = null;
                $selectedInstallments = collect();
                $dedupeKey = null;

                if ($triggeredOverdue && $overdueList->isNotEmpty() && in_array($normalizedType, ['all', 'due', 'overdue'], true)) {
                    $selectedMode = 'overdue';
                    $selectedInstallments = $overdueList;
                    $dedupeKey = "deposit_due:{$deposit->id}:overdue:{$dateKey}";
                } elseif (! empty($triggeredUpcomingOffsets) && $upcomingList->isNotEmpty() && in_array($normalizedType, ['all', 'due'], true)) {
                    $minOffset = min($triggeredUpcomingOffsets);
                    $selectedMode = $minOffset === 0 ? 'due_today' : 'upcoming';
                    $selectedInstallments = $upcomingList->filter(function (DepositCollection $inst) use ($today, $hasExplicitRange, $dueBeforeDays): bool {
                        if (! $inst->due_date) {
                            return false;
                        }
                        if ($hasExplicitRange) {
                            return true;
                        }
                        $diff = (int) $today->diffInDays(Carbon::createFromFormat('Y-m-d', $inst->due_date->toDateString(), 'UTC')->startOfDay(), false);

                        return $diff >= 0 && $diff <= max($dueBeforeDays ?: [0]);
                    })->values();
                    $dedupeKey = "deposit_due:{$deposit->id}:upcoming_{$minOffset}:{$dateKey}";
                }

                if ($selectedMode === null || $selectedInstallments->isEmpty()) {
                    continue;
                }

                if (! $force && isset($existingDedupeKeys[$dedupeKey])) {
                    $summary['skipped']++;

                    continue;
                }

                if ($dryRun) {
                    if ($selectedMode === 'overdue') {
                        $summary['overdue_sent']++;
                    } else {
                        $summary['due_sent']++;
                    }

                    continue;
                }

                $log = $this->sendDepositPaymentDue(
                    deposit: $deposit,
                    installments: $selectedInstallments,
                    reminderMode: $selectedMode,
                    recipientEmail: $toEmail,
                    triggerType: $triggerType,
                    actor: $actor,
                    dedupeKey: $dedupeKey,
                    force: $force,
                    referenceDate: $today,
                );

                if ($log && $log->isSent()) {
                    $existingDedupeKeys[$dedupeKey] = true;
                    if ($selectedMode === 'overdue') {
                        $summary['overdue_sent']++;
                    } else {
                        $summary['due_sent']++;
                    }
                } elseif ($log && $log->isFailed()) {
                    $summary['failed']++;
                } else {
                    $summary['skipped']++;
                }
            }
        }

        // 2. Deposit Maturity Reminders
        $shouldProcessMaturity = in_array($normalizedType, ['all', 'maturity'], true)
            && (! $isAutomaticSchedule || (bool) $settings['maturity_reminders_enabled']);

        if ($shouldProcessMaturity) {
            $maturityBeforeDays = $settings['maturity_before_days'];

            $deposits = Deposit::with(['customer', 'lead', 'branch', 'agent.rank', 'scheme'])
                ->where('status', Deposit::STATUS_ACTIVE)
                ->whereNotNull('maturity_date')
                ->when($hasExplicitRange, function ($q) use ($rangeStart, $rangeEnd): void {
                    $q->whereBetween('maturity_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()]);
                })
                ->get();

            foreach ($deposits as $deposit) {
                $daysToMaturity = (int) $today->diffInDays(Carbon::createFromFormat('Y-m-d', $deposit->maturity_date->toDateString(), 'UTC')->startOfDay(), false);

                if (! $hasExplicitRange && ! in_array($daysToMaturity, $maturityBeforeDays, true)) {
                    continue;
                }

                $toEmail = $this->resolveDepositRecipientEmail($deposit);
                if (! $toEmail) {
                    $summary['skipped']++;

                    continue;
                }

                $dedupeKey = "deposit_maturity:{$deposit->id}:{$daysToMaturity}d:{$dateKey}";
                if (! $force && isset($existingDedupeKeys[$dedupeKey])) {
                    $summary['skipped']++;

                    continue;
                }

                if ($dryRun) {
                    $summary['maturity_sent']++;

                    continue;
                }

                $log = $this->sendDepositMaturityReminder(
                    deposit: $deposit,
                    recipientEmail: $toEmail,
                    triggerType: $triggerType,
                    actor: $actor,
                    dedupeKey: $dedupeKey,
                    force: $force,
                    referenceDate: $today,
                );

                if ($log && $log->isSent()) {
                    $existingDedupeKeys[$dedupeKey] = true;
                    $summary['maturity_sent']++;
                } elseif ($log && $log->isFailed()) {
                    $summary['failed']++;
                } else {
                    $summary['skipped']++;
                }
            }
        }

        // 3. Agent Due Collection Digest
        $shouldProcessDigest = in_array($normalizedType, ['all', 'digest'], true)
            && (! $isAutomaticSchedule || (bool) $settings['agent_due_digest_enabled']);

        if ($shouldProcessDigest) {
            $maxUpcomingDays = ! empty($settings['due_before_days']) ? max($settings['due_before_days']) : 7;
            $upcomingCutoff = $hasExplicitRange ? $rangeEnd : $today->copy()->addDays($maxUpcomingDays);

            $digestInstallments = DepositCollection::with(['customer', 'deposit.scheme'])
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereRaw('paid_amount < due_amount')
                ->whereDate('due_date', '<=', $upcomingCutoff->toDateString())
                ->whereHas('deposit', fn ($q) => $q->where('status', Deposit::STATUS_ACTIVE))
                ->orderBy('due_date')
                ->get();

            $activeAssignmentsByCustomer = Schema::hasTable('collection_customer_assignments')
                ? CollectionCustomerAssignment::query()
                    ->where('is_active', true)
                    ->whereIn('customer_id', $digestInstallments->pluck('customer_id')->unique()->filter()->all())
                    ->get()
                    ->groupBy('customer_id')
                : collect();

            /** @var array<int, array{upcoming: Collection<int, DepositCollection>, overdue: Collection<int, DepositCollection>}> $buckets */
            $buckets = [];

            foreach ($digestInstallments as $inst) {
                $assignedAgentIds = collect($activeAssignmentsByCustomer->get($inst->customer_id, []))
                    ->pluck('agent_id')
                    ->filter()
                    ->unique()
                    ->values();

                if ($assignedAgentIds->isEmpty()) {
                    $fallbackAgentId = $inst->agent_id ?: $inst->deposit?->agent_id;
                    if ($fallbackAgentId) {
                        $assignedAgentIds = collect([(int) $fallbackAgentId]);
                    }
                }

                $dueCarbon = $inst->due_date ? Carbon::createFromFormat('Y-m-d', $inst->due_date->toDateString(), 'UTC')->startOfDay() : null;
                $isOverdue = $dueCarbon && $dueCarbon->lt($today);

                foreach ($assignedAgentIds as $agentId) {
                    $id = (int) $agentId;
                    if (! isset($buckets[$id])) {
                        $buckets[$id] = [
                            'upcoming' => collect(),
                            'overdue' => collect(),
                        ];
                    }

                    if ($isOverdue) {
                        $buckets[$id]['overdue']->push($inst);
                    } else {
                        $buckets[$id]['upcoming']->push($inst);
                    }
                }
            }

            if (! empty($buckets)) {
                $agentsById = Agent::whereIn('id', array_keys($buckets))
                    ->active()
                    ->get()
                    ->keyBy('id');

                foreach ($buckets as $agentId => $group) {
                    /** @var Agent|null $agent */
                    $agent = $agentsById->get($agentId);
                    if (! $agent || ! $this->isDeliverableEmail($agent->email)) {
                        $summary['skipped']++;

                        continue;
                    }

                    $dedupeKey = "agent_digest:{$agent->id}:{$dateKey}";
                    if (! $force && isset($existingDedupeKeys[$dedupeKey])) {
                        $summary['skipped']++;

                        continue;
                    }

                    if ($dryRun) {
                        $summary['digest_sent']++;

                        continue;
                    }

                    $log = $this->sendAgentDueDigest(
                        agent: $agent,
                        upcomingInstallments: $group['upcoming'],
                        overdueInstallments: $group['overdue'],
                        referenceDate: $today,
                        triggerType: $triggerType,
                        actor: $actor,
                        dedupeKey: $dedupeKey,
                        force: $force,
                    );

                    if ($log && $log->isSent()) {
                        $existingDedupeKeys[$dedupeKey] = true;
                        $summary['digest_sent']++;
                    } elseif ($log && $log->isFailed()) {
                        $summary['failed']++;
                    } else {
                        $summary['skipped']++;
                    }
                }
            }
        }

        if ($isAutomaticSchedule && ! $dryRun) {
            $this->markAutoRunCompleted($referenceDate ? Carbon::instance($referenceDate) : Carbon::now($tz));
        }

        return $summary;
    }

    /**
     * Query eligible deposits for a particular time period in Super Admin Bulk Dispatch UI.
     *
     * @return Collection<int, array{deposit: Deposit, email: ?string, reason_label: string, amount: float, target_date: ?Carbon, installment_ids: list<int>, reminder_mode: string}>
     */
    public function previewEligibleDepositsForPeriod(
        string $dispatchType,
        CarbonInterface $fromDate,
        CarbonInterface $toDate,
        ?int $branchId = null,
        ?int $schemeId = null,
        ?int $agentId = null,
    ): Collection {
        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->endOfDay();
        $today = Carbon::now((string) $this->getSettings()['timezone'])->startOfDay();
        $todayDateString = $today->toDateString();

        if (in_array($dispatchType, ['due_reminders', 'overdue_reminders'], true)) {
            $query = DepositCollection::with([
                'deposit.customer',
                'deposit.lead',
                'deposit.branch',
                'deposit.agent',
                'deposit.scheme',
            ])
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereRaw('paid_amount < due_amount')
                ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
                ->whereHas('deposit', function ($q) use ($branchId, $schemeId, $agentId): void {
                    $q->where('status', Deposit::STATUS_ACTIVE);
                    if ($branchId) {
                        $q->where('branch_id', $branchId);
                    }
                    if ($schemeId) {
                        $q->where('deposit_scheme_id', $schemeId);
                    }
                    if ($agentId) {
                        $q->where('agent_id', $agentId);
                    }
                });

            if ($dispatchType === 'overdue_reminders') {
                $query->whereDate('due_date', '<', $todayDateString);
            }

            return $query->orderBy('due_date')->get()
                ->groupBy('deposit_id')
                ->map(function (Collection $insts) use ($todayDateString): ?array {
                    $deposit = $insts->first()?->deposit;
                    if (! $deposit) {
                        return null;
                    }
                    $nearest = $insts->sortBy('due_date')->first()?->due_date;
                    $nearestDate = $nearest ? Carbon::parse($nearest)->toDateString() : null;
                    $isOverdue = $nearestDate !== null && $nearestDate < $todayDateString;
                    $isToday = $nearestDate !== null && $nearestDate === $todayDateString;
                    $mode = $isOverdue ? 'overdue' : ($isToday ? 'due_today' : 'upcoming');

                    return [
                        'deposit' => $deposit,
                        'email' => $this->resolveDepositRecipientEmail($deposit),
                        'reason_label' => $insts->count().' installment(s) '.($isOverdue ? 'overdue' : ($isToday ? 'due today' : 'due')),
                        'amount' => round((float) $insts->sum(fn (DepositCollection $c): float => $c->outstanding_amount), 2),
                        'target_date' => $nearest ? Carbon::parse($nearest) : null,
                        'installment_ids' => $insts->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                        'reminder_mode' => $mode,
                    ];
                })
                ->filter()
                ->values();
        }

        if ($dispatchType === 'maturity_reminders') {
            $query = Deposit::with(['customer', 'lead', 'branch', 'agent', 'scheme'])
                ->where('status', Deposit::STATUS_ACTIVE)
                ->whereBetween('maturity_date', [$from->toDateString(), $to->toDateString()])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($schemeId, fn ($q) => $q->where('deposit_scheme_id', $schemeId))
                ->when($agentId, fn ($q) => $q->where('agent_id', $agentId))
                ->orderBy('maturity_date');

            return $query->get()->map(fn (Deposit $deposit): array => [
                'deposit' => $deposit,
                'email' => $this->resolveDepositRecipientEmail($deposit),
                'reason_label' => 'Maturity on '.$deposit->maturity_date?->format('d M Y'),
                'amount' => (float) ($deposit->maturity_amount ?? $deposit->amount),
                'target_date' => $deposit->maturity_date ? Carbon::parse($deposit->maturity_date) : null,
                'installment_ids' => [],
                'reminder_mode' => 'maturity',
            ]);
        }

        // Default: deposit_details
        $query = Deposit::with(['customer', 'lead', 'branch', 'agent', 'scheme'])
            ->whereBetween('start_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($schemeId, fn ($q) => $q->where('deposit_scheme_id', $schemeId))
            ->when($agentId, fn ($q) => $q->where('agent_id', $agentId))
            ->latest('start_date');

        return $query->get()->map(fn (Deposit $deposit): array => [
            'deposit' => $deposit,
            'email' => $this->resolveDepositRecipientEmail($deposit),
            'reason_label' => 'Account opened '.$deposit->start_date?->format('d M Y').' ('.str_replace('_', ' ', (string) $deposit->status).')',
            'amount' => (float) $deposit->amount,
            'target_date' => $deposit->start_date ? Carbon::parse($deposit->start_date) : null,
            'installment_ids' => [],
            'reminder_mode' => 'details',
        ]);
    }

    /**
     * Core send + MailDeliveryLog persistence helper.
     *
     * @param  list<string>  $ccEmails
     * @param  array<string, mixed>  $meta
     */
    protected function sendAndLog(
        Mailable $mailable,
        string $toEmail,
        ?string $recipientName,
        ?string $recipientType,
        array $ccEmails,
        string $mailType,
        string $triggerType,
        ?Model $related = null,
        ?User $actor = null,
        ?string $dedupeKey = null,
        bool $force = false,
        bool $throwOnFailure = false,
        array $meta = [],
    ): ?MailDeliveryLog {
        if ($dedupeKey !== null && ! $force && Schema::hasTable('mail_delivery_logs')) {
            $alreadySent = MailDeliveryLog::query()
                ->where('dedupe_key', $dedupeKey)
                ->where('status', MailDeliveryLog::STATUS_SENT)
                ->exists();

            if ($alreadySent) {
                return null;
            }
        }

        $subject = (string) ($mailable->envelope()->subject ?? 'Notification');
        $cleanCc = array_values(array_unique(array_filter(array_map('trim', $ccEmails))));

        try {
            $pending = Mail::to($toEmail);
            if (! empty($cleanCc)) {
                $pending->cc($cleanCc);
            }
            $pending->send($mailable);

            return $this->recordLog([
                'mail_type' => $mailType,
                'trigger_type' => $triggerType,
                'recipient_email' => $toEmail,
                'recipient_name' => $recipientName,
                'recipient_type' => $recipientType,
                'cc_emails' => ! empty($cleanCc) ? $cleanCc : null,
                'subject' => $subject,
                'mailable_class' => $mailable::class,
                'related_type' => $related ? $related->getMorphClass() : null,
                'related_id' => $related?->getKey(),
                'dedupe_key' => $dedupeKey,
                'status' => MailDeliveryLog::STATUS_SENT,
                'error_message' => null,
                'sent_by' => $actor?->id,
                'sent_at' => now(),
                'meta' => ! empty($meta) ? $meta : null,
            ]);
        } catch (Throwable $e) {
            Log::warning("Mail delivery failed [{$mailType}] to {$toEmail}: {$e->getMessage()}");

            $log = $this->recordLog([
                'mail_type' => $mailType,
                'trigger_type' => $triggerType,
                'recipient_email' => $toEmail,
                'recipient_name' => $recipientName,
                'recipient_type' => $recipientType,
                'cc_emails' => ! empty($cleanCc) ? $cleanCc : null,
                'subject' => $subject,
                'mailable_class' => $mailable::class,
                'related_type' => $related ? $related->getMorphClass() : null,
                'related_id' => $related?->getKey(),
                'dedupe_key' => $dedupeKey,
                'status' => MailDeliveryLog::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
                'sent_by' => $actor?->id,
                'sent_at' => null,
                'meta' => ! empty($meta) ? $meta : null,
            ]);

            if ($throwOnFailure) {
                throw $e;
            }

            return $log;
        }
    }

    /**
     * Record a delivery log entry safely without breaking mail callers if table is absent.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordLog(array $attributes): ?MailDeliveryLog
    {
        try {
            if (! Schema::hasTable('mail_delivery_logs')) {
                return null;
            }

            return MailDeliveryLog::create($attributes);
        } catch (Throwable $e) {
            Log::warning('Failed to persist MailDeliveryLog: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  list<int>  $fallback
     * @return list<int>
     */
    protected function normalizeDayList(mixed $value, array $fallback): array
    {
        if (is_string($value)) {
            $parsed = $this->parseDayListInput($value);

            return ! empty($parsed) ? $parsed : $fallback;
        }

        if (! is_array($value)) {
            return $fallback;
        }

        $result = [];
        foreach ($value as $item) {
            if (is_numeric($item)) {
                $int = (int) $item;
                if ($int >= 0 && $int <= 365) {
                    $result[] = $int;
                }
            }
        }

        $result = array_values(array_unique($result));
        rsort($result);

        return $result;
    }

    /**
     * Parse comma-separated or array day offsets (e.g. "7, 3, 1, 0") into unique sorted integers.
     *
     * @return list<int>
     */
    public function parseDayListInput(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($items)) {
            return [];
        }

        $days = [];
        foreach ($items as $item) {
            if (is_numeric($item)) {
                $n = (int) $item;
                if ($n >= 0 && $n <= 365) {
                    $days[] = $n;
                }
            }
        }

        $days = array_values(array_unique($days));
        rsort($days);

        return $days;
    }
}
