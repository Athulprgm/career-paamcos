<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AgentProfileChangeRequest;
use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\Lead;
use App\Models\PromotionRequest;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AgentNotificationService
{
    public function __construct(
        protected FcmService $fcmService,
        protected ?NotificationRecipientFilter $recipientFilter = null
    ) {}

    public function recipientFilter(): NotificationRecipientFilter
    {
        return $this->recipientFilter ??= app(NotificationRecipientFilter::class);
    }

    /**
     * Persist an agent notification and dispatch an FCM push after any active transaction commits.
     *
     * Enforces the global self-notification exclusion rule (recipient_user_id != performed_by_user_id)
     * unless explicitly allowed for intentional exceptions (reminders, security/system alerts, diagnostics).
     *
     * @param  array<string, mixed>  $data
     */
    public function notify(
        Agent $agent,
        string $category,
        string $type,
        string $title,
        string $body,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $linkRoute = null,
        ?string $webLink = null,
        ?string $meta = null,
        array $data = [],
        bool $sendPush = true,
        User|int|null $performedBy = null,
        bool $allowSelfNotification = false,
        ?string $idempotencyKey = null
    ): ?AgentNotification {
        if ($agent->isPigmiOnly() && $this->isCommissionNotification($category, $linkRoute)) {
            return null;
        }

        if ($idempotencyKey !== null && AgentNotification::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return null;
        }

        $filter = $this->recipientFilter();
        // Capture actor synchronously so deferred/queued callbacks retain the original performer ID.
        $actorUserId = $filter->resolveActorUserId($performedBy);
        $allowSelf = $allowSelfNotification || $filter->isExceptionType($type);

        if (! $filter->shouldNotifyAgent($agent, $actorUserId, $type, $allowSelf)) {
            return null;
        }

        // Prevent duplicate notifications for the same event & entity within a short window.
        if (! $allowSelf && $entityType !== null && $entityId !== null) {
            $duplicateExists = AgentNotification::query()
                ->where('agent_id', $agent->id)
                ->where('type', $type)
                ->where('entity_type', $entityType)
                ->where('entity_id', $entityId)
                ->where('created_at', '>=', now()->subSeconds(60))
                ->exists();

            if ($duplicateExists) {
                return null;
            }
        }

        $notification = AgentNotification::create([
            'agent_id' => $agent->id,
            'category' => $category,
            'type' => $type,
            'idempotency_key' => $idempotencyKey,
            'title' => $title,
            'body' => $body,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'link_route' => $linkRoute,
            'web_link' => $webLink,
            'meta' => $meta,
            'data' => $data ?: null,
        ]);

        Cache::forget("agent_{$agent->id}_unread_count_cache");

        if ($sendPush) {
            DB::connection()->afterCommit(function () use (
                $notification,
                $agent,
                $category,
                $type,
                $title,
                $body,
                $entityType,
                $entityId,
                $linkRoute,
                $meta,
                $actorUserId,
                $allowSelf
            ): void {
                try {
                    $sentCount = $this->fcmService->sendToAgent(
                        agent: $agent,
                        title: $title,
                        body: $body,
                        data: [
                            'notification_id' => (string) $notification->id,
                            'category' => $category,
                            'type' => $type,
                            'entity_type' => $entityType ?? '',
                            'entity_id' => $entityId !== null ? (string) $entityId : '',
                            'link_route' => $linkRoute ?? '/notifications',
                            'meta' => $meta ?? '',
                        ],
                        performedBy: $actorUserId,
                        allowSelfNotification: $allowSelf
                    );

                    if ($sentCount > 0) {
                        $notification->updateQuietly(['pushed_at' => now()]);
                    }
                } catch (Throwable $e) {
                    Log::warning('Failed to dispatch FCM notification', [
                        'agent_id' => $agent->id,
                        'notification_id' => $notification->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }

        return $notification;
    }

    /**
     * Dispatch a notification to multiple Agent recipients after applying centralized
     * self-exclusion and recipient deduplication.
     *
     * @param  iterable<int|string, Agent|null>  $agents
     * @param  array<string, mixed>  $data
     * @return Collection<int, AgentNotification>
     */
    public function notifyMany(
        iterable $agents,
        string $category,
        string $type,
        string $title,
        string $body,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $linkRoute = null,
        ?string $webLink = null,
        ?string $meta = null,
        array $data = [],
        bool $sendPush = true,
        User|int|null $performedBy = null,
        bool $allowSelfNotification = false
    ): Collection {
        $filter = $this->recipientFilter();
        $actorUserId = $filter->resolveActorUserId($performedBy);
        $eligibleAgents = $filter->filterAgents($agents, $actorUserId, $type, $allowSelfNotification);

        $created = collect();
        foreach ($eligibleAgents as $agent) {
            $notif = $this->notify(
                agent: $agent,
                category: $category,
                type: $type,
                title: $title,
                body: $body,
                entityType: $entityType,
                entityId: $entityId,
                linkRoute: $linkRoute,
                webLink: $webLink,
                meta: $meta,
                data: $data,
                sendPush: $sendPush,
                performedBy: $actorUserId,
                allowSelfNotification: $allowSelfNotification
            );

            if ($notif !== null) {
                $created->push($notif);
            }
        }

        return $created;
    }

    /**
     * Notify an agent about a single commission lifecycle event.
     */
    public function notifyCommissionEvent(
        Commission $commission,
        string $eventType,
        ?string $reason = null,
        User|int|null $performedBy = null
    ): void {
        $commission->loadMissing(['agent', 'customer', 'deposit.scheme']);
        $agent = $commission->agent;
        if (! $agent || $agent->isPigmiOnly()) {
            return;
        }

        $amt = number_format((float) ($commission->commission_amount ?? $commission->calculated_amount ?? 0), 2);
        $commNum = (string) ($commission->commission_number ?? 'COM'.$commission->id);
        $custName = $commission->customer?->name ?? $commission->deposit?->customer?->name;
        $depNum = $commission->deposit?->deposit_number ?? $commission->deposit?->account_number;
        $contextPart = collect([$custName, $depNum ? "Deposit #{$depNum}" : null])->filter()->implode(' • ');
        $contextSuffix = $contextPart !== '' ? " ({$contextPart})" : '';

        $isOverride = (bool) ($commission->is_override ?? false);
        $isGap = method_exists($commission, 'isGap') ? $commission->isGap() : (bool) ($commission->is_gap ?? false);
        $missingSummary = $isGap && method_exists($commission, 'getMissingRanksSummary')
            ? $commission->getMissingRanksSummary()
            : '';
        $gapSuffix = ($isGap && $missingSummary !== '—') ? " [{$missingSummary}]" : '';

        [$type, $title, $body, $meta] = match ($eventType) {
            'created' => [
                'commission_earned',
                $isGap
                    ? "Gap Commission Earned (₹{$amt})"
                    : ($isOverride ? "Override Commission Earned (₹{$amt})" : "Commission Earned (₹{$amt})"),
                "Commission #{$commNum}{$gapSuffix} for period {$commission->period}{$contextSuffix} is pending approval.",
                Commission::STATUS_PENDING,
            ],
            'approved' => [
                'commission_approved',
                "Commission Approved (₹{$amt})",
                "Commission #{$commNum}{$contextSuffix} has been approved.",
                Commission::STATUS_APPROVED,
            ],
            'payable' => [
                'commission_payable',
                "Commission Ready for Payout (₹{$amt})",
                "Commission #{$commNum}{$contextSuffix} is now payable.",
                Commission::STATUS_PAYABLE,
            ],
            'paid' => [
                'commission_paid',
                "Commission Paid! (₹{$amt})",
                $this->buildPaidCommissionBody($commission, $commNum, $contextSuffix),
                Commission::STATUS_PAID,
            ],
            'rejected' => [
                'commission_rejected',
                "Commission Rejected (#{$commNum})",
                'Commission of ₹'.$amt.' was rejected.'.($reason ? " Reason: {$reason}" : ''),
                Commission::STATUS_REJECTED,
            ],
            default => [
                "commission_{$eventType}",
                "Commission Update (₹{$amt})",
                "Commission #{$commNum}{$contextSuffix} status updated to {$commission->status}.",
                (string) $commission->status,
            ],
        };

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_COMMISSIONS,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'commission',
            entityId: (int) $commission->id,
            linkRoute: "/commissions/{$commission->id}",
            webLink: route('admin.commissions.show', $commission->id),
            meta: $meta,
            data: [
                'commission_id' => (int) $commission->id,
                'commission_number' => $commNum,
                'amount' => (float) ($commission->commission_amount ?? $commission->calculated_amount ?? 0),
                'status' => $meta,
            ],
            performedBy: $performedBy
        );
    }

    /**
     * Notify agents once per deposit when multiple commission rows are scheduled together.
     *
     * @param  Collection<int, Commission>  $commissions
     */
    public function notifyDepositCommissionBatch(
        Deposit $deposit,
        Collection $commissions,
        User|int|null $performedBy = null
    ): void {
        if ($commissions->isEmpty()) {
            return;
        }

        $deposit->loadMissing(['customer', 'scheme']);
        $filter = $this->recipientFilter();
        $actorUserId = $filter->resolveActorUserId($performedBy);
        $grouped = $commissions->groupBy('agent_id');
        $notifiedUserIds = [];

        foreach ($grouped as $agentId => $agentComms) {
            $first = $agentComms->first();
            $agent = $first->agent ?? Agent::find($agentId);
            if (! $agent || $agent->isPigmiOnly()) {
                continue;
            }

            if (! $filter->shouldNotifyAgent($agent, $actorUserId, 'commission_earned')) {
                continue;
            }

            $recipientUserId = $filter->resolveAgentUserId($agent);
            if ($recipientUserId !== null && isset($notifiedUserIds[$recipientUserId])) {
                continue;
            }
            if ($recipientUserId !== null) {
                $notifiedUserIds[$recipientUserId] = true;
            }

            if ($agentComms->count() === 1) {
                $this->notifyCommissionEvent($first, 'created', performedBy: $actorUserId);

                continue;
            }

            $totalAmt = number_format((float) $agentComms->sum('commission_amount'), 2);
            $count = $agentComms->count();
            $depNum = (string) ($deposit->deposit_number ?? $deposit->account_number ?? 'DEP'.$deposit->id);
            $custName = $deposit->customer?->name ?? 'Customer';
            $allOverrides = $agentComms->every(fn (Commission $c): bool => (bool) $c->is_override);

            $title = $allOverrides
                ? "Override Commission Scheduled (₹{$totalAmt})"
                : "Commission Scheduled (₹{$totalAmt})";

            $body = "{$count} commission payouts scheduled for {$custName} (Deposit #{$depNum}).";

            $this->notify(
                agent: $agent,
                category: AgentNotification::CATEGORY_COMMISSIONS,
                type: 'commission_earned',
                title: $title,
                body: $body,
                entityType: 'commission',
                entityId: (int) $first->id,
                linkRoute: "/commissions/{$first->id}",
                webLink: route('admin.commissions.show', $first->id),
                meta: Commission::STATUS_PENDING,
                data: [
                    'deposit_id' => (int) $deposit->id,
                    'commission_id' => (int) $first->id,
                    'count' => $count,
                    'total_amount' => (float) $agentComms->sum('commission_amount'),
                ],
                performedBy: $actorUserId
            );
        }
    }

    /**
     * Notify the agent when a lead is converted into active business.
     */
    public function notifyLeadConverted(
        Lead $lead,
        ?Deposit $deposit = null,
        User|int|null $performedBy = null
    ): void {
        $lead->loadMissing(['agent', 'interestedScheme']);
        $agent = $lead->agent;
        if (! $agent) {
            return;
        }

        // Prevent duplicate conversion notifications for the same lead within a short window
        $alreadyNotified = AgentNotification::query()
            ->where('agent_id', $agent->id)
            ->where('type', 'lead_converted')
            ->where('entity_type', 'lead')
            ->where('entity_id', $lead->id)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->exists();

        if ($alreadyNotified) {
            return;
        }

        if ($deposit) {
            $deposit->loadMissing('scheme');
            $depNum = (string) ($deposit->deposit_number ?? $deposit->account_number ?? 'DEP'.$deposit->id);
            $amt = number_format((float) ($deposit->amount ?? 0), 2);
            $schemeName = $deposit->scheme?->name ?? 'Deposit Scheme';
            $body = "{$lead->name} converted to business! Deposit #{$depNum} (₹{$amt} in {$schemeName}).";
        } else {
            $body = "{$lead->name} has been converted to an active business customer.";
        }

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_LEADS,
            type: 'lead_converted',
            title: "Lead Converted to Business: {$lead->name}",
            body: $body,
            entityType: 'lead',
            entityId: (int) $lead->id,
            linkRoute: "/leads/{$lead->id}",
            webLink: route('agent.leads.show', $lead->id),
            meta: Lead::STATUS_CONVERTED,
            data: [
                'lead_id' => (int) $lead->id,
                'deposit_id' => $deposit ? (int) $deposit->id : null,
            ],
            performedBy: $performedBy
        );
    }

    /**
     * Notify the agent when an admin updates their lead status.
     */
    public function notifyLeadStatusUpdated(
        Lead $lead,
        string $oldStatus,
        User|int|null $performedBy = null
    ): void {
        $lead->loadMissing('agent');
        $agent = $lead->agent;
        if (! $agent) {
            return;
        }

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_LEADS,
            type: 'lead_status_updated',
            title: "Lead Updated: {$lead->name}",
            body: "Lead status changed from {$oldStatus} to {$lead->status}.",
            entityType: 'lead',
            entityId: (int) $lead->id,
            linkRoute: "/leads/{$lead->id}",
            webLink: route('agent.leads.show', $lead->id),
            meta: (string) $lead->status,
            data: [
                'lead_id' => (int) $lead->id,
                'old_status' => $oldStatus,
                'new_status' => (string) $lead->status,
            ],
            performedBy: $performedBy
        );
    }

    /**
     * Notify the agent about a deposit lifecycle update.
     */
    public function notifyDepositEvent(
        Deposit $deposit,
        string $eventType,
        ?string $extraNote = null,
        User|int|null $performedBy = null
    ): void {
        $deposit->loadMissing(['agent', 'customer', 'scheme']);
        $agent = $deposit->agent;
        if (! $agent) {
            return;
        }

        $depNum = (string) ($deposit->deposit_number ?? $deposit->account_number ?? 'DEP'.$deposit->id);
        $custName = $deposit->customer?->name ?? 'Customer';
        $schemeName = $deposit->scheme?->name ?? 'Deposit Scheme';
        $amt = number_format((float) ($deposit->amount ?? 0), 2);
        $reasonPart = $extraNote ? " Note: {$extraNote}" : '';

        [$type, $title, $body, $meta] = match ($eventType) {
            'created' => [
                'deposit_created',
                "New Deposit Recorded (#{$depNum})",
                "{$custName}: ₹{$amt} in {$schemeName} ({$deposit->status}).",
                (string) $deposit->status,
            ],
            'verified' => [
                'deposit_verified',
                "Deposit Verified (#{$depNum})",
                "{$custName}'s ₹{$amt} deposit in {$schemeName} passed verification and is awaiting approval.",
                'VERIFIED',
            ],
            'approved' => [
                'deposit_approved',
                "Deposit Approved (#{$depNum})",
                "{$custName}'s ₹{$amt} deposit in {$schemeName} has been approved.",
                Deposit::STATUS_APPROVED,
            ],
            'activated' => [
                'deposit_activated',
                "Deposit Activated (#{$depNum})",
                "{$custName}'s ₹{$amt} deposit in {$schemeName} is now ACTIVE.",
                Deposit::STATUS_ACTIVE,
            ],
            'returned' => [
                'deposit_returned',
                "Deposit Needs Correction (#{$depNum})",
                "{$custName}'s deposit was returned for correction.{$reasonPart}",
                Deposit::STATUS_DRAFT,
            ],
            'rejected' => [
                'deposit_rejected',
                "Deposit Rejected (#{$depNum})",
                "{$custName}'s ₹{$amt} deposit was rejected.{$reasonPart}",
                Deposit::STATUS_REJECTED,
            ],
            'matured' => [
                'deposit_matured',
                "Deposit Matured (#{$depNum})",
                "{$custName}'s ₹{$amt} deposit in {$schemeName} has reached maturity.",
                Deposit::STATUS_MATURED,
            ],
            'closed' => [
                'deposit_closed',
                "Deposit Closed (#{$depNum})",
                "{$custName}'s deposit in {$schemeName} has been closed.",
                Deposit::STATUS_CLOSED,
            ],
            default => [
                "deposit_{$eventType}",
                "Deposit #{$depNum} Update",
                "{$custName}: ₹{$amt} in {$schemeName} is now {$deposit->status}.",
                (string) $deposit->status,
            ],
        };

        $linkRoute = $agent->isPigmiOnly()
            ? "/pigmi/deposits/{$deposit->id}"
            : ($deposit->lead_id ? "/leads/{$deposit->lead_id}" : '/commissions');

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_DEPOSITS,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'deposit',
            entityId: (int) $deposit->id,
            linkRoute: $linkRoute,
            webLink: route('admin.deposits.show', $deposit->id),
            meta: $meta,
            data: [
                'deposit_id' => (int) $deposit->id,
                'lead_id' => $deposit->lead_id ? (int) $deposit->lead_id : null,
                'status' => $meta,
            ],
            performedBy: $performedBy
        );
    }

    /**
     * Notify an agent about a career promotion approval or rejection.
     */
    public function notifyPromotionEvent(
        PromotionRequest $request,
        string $eventType,
        ?string $reason = null,
        User|int|null $performedBy = null
    ): void {
        $request->loadMissing(['agent', 'proposedLevel']);
        $agent = $request->agent;
        if (! $agent) {
            return;
        }

        $targetRank = $request->proposedLevel?->name ?? 'Next Rank';

        if ($eventType === 'approved') {
            $title = "Congratulations! Promoted to {$targetRank}";
            $body = "You have been promoted to {$targetRank} ({$request->request_number}).";
            $type = 'promotion_approved';
            $meta = PromotionRequest::STATUS_PROMOTED;
        } else {
            $title = 'Promotion Request Rejected';
            $body = "Your promotion request for {$targetRank} was rejected.".($reason ? " Reason: {$reason}" : '');
            $type = 'promotion_rejected';
            $meta = PromotionRequest::STATUS_REJECTED;
        }

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_CAREER,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'promotion_request',
            entityId: (int) $request->id,
            linkRoute: '/career',
            webLink: route('agent.performance'),
            meta: $meta,
            performedBy: $performedBy
        );
    }

    /**
     * Notify an upline recruiter when a downline agent joins, gets activated, or is rejected.
     */
    public function notifyDownlineEvent(
        Agent $downline,
        string $eventType,
        User|int|null $performedBy = null
    ): void {
        $downline->loadMissing(['parentAgent', 'rank']);
        $parent = $downline->parentAgent;
        if (! $parent) {
            return;
        }

        $code = (string) ($downline->agent_id ?? $downline->member_code ?? '');
        $rankName = $downline->rank?->name ?? 'Agent';

        [$type, $title, $body, $meta] = match ($eventType) {
            'recruited' => [
                'downline_recruited',
                'Downline Registration Submitted',
                "{$downline->name} ({$code}) has been submitted for Super Admin verification.",
                Agent::STATUS_PENDING,
            ],
            'activated' => [
                'downline_activated',
                "New Downline Active: {$downline->name}",
                "{$downline->name} ({$code}) has been verified and joined your active team as {$rankName}.",
                Agent::STATUS_ACTIVE,
            ],
            'rejected' => [
                'downline_rejected',
                "Downline Application Rejected: {$downline->name}",
                "Registration for {$downline->name} ({$code}) was rejected by administration.",
                Agent::STATUS_REJECTED,
            ],
            default => [
                "downline_{$eventType}",
                "Team Update: {$downline->name}",
                "Downline agent {$downline->name} ({$code}) status is now {$downline->status}.",
                strtoupper((string) $downline->status),
            ],
        };

        $this->notify(
            agent: $parent,
            category: AgentNotification::CATEGORY_CAREER,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'downline_agent',
            entityId: (int) $downline->id,
            linkRoute: "/downline/{$downline->id}",
            webLink: route('agent.agents.show', $downline->id),
            meta: strtoupper((string) $meta),
            performedBy: $performedBy
        );
    }

    /**
     * Notify an agent when their own account status changes (verified/activated/deactivated/rejected).
     */
    public function notifyAccountStatusEvent(
        Agent $agent,
        string $eventType,
        User|int|null $performedBy = null
    ): void {
        $code = (string) ($agent->agent_id ?? $agent->member_code ?? '');

        [$type, $title, $body, $meta] = match ($eventType) {
            'activated' => [
                'account_activated',
                'Account Verified & Active!',
                "Welcome! Your Agent ID {$code} is active and ready for business.",
                'ACTIVE',
            ],
            'deactivated' => [
                'account_deactivated',
                'Account Deactivated',
                "Your Agent ID {$code} has been marked inactive. Contact administration for assistance.",
                'INACTIVE',
            ],
            'rejected' => [
                'account_rejected',
                'Agent Application Rejected',
                "Your agent application ({$code}) was not approved.",
                'REJECTED',
            ],
            default => [
                "account_{$eventType}",
                'Account Status Updated',
                "Your agent account ({$code}) status updated.",
                strtoupper((string) $agent->status),
            ],
        };

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_BRANCH_NOTICES,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'agent',
            entityId: (int) $agent->id,
            linkRoute: '/dashboard',
            webLink: route('agent.dashboard'),
            meta: $meta,
            performedBy: $performedBy
        );
    }

    /**
     * Notify an agent when Super Admin reviews their profile change request.
     */
    public function notifyProfileRequestEvent(
        AgentProfileChangeRequest $changeRequest,
        string $eventType,
        User|int|null $performedBy = null
    ): void {
        $changeRequest->loadMissing('agent');
        $agent = $changeRequest->agent;
        if (! $agent) {
            return;
        }

        $reqNo = (string) $changeRequest->request_number;
        $remarks = $changeRequest->admin_remarks ? " Note: {$changeRequest->admin_remarks}" : '';

        if ($eventType === 'approved') {
            $title = "Profile Change Approved (#{$reqNo})";
            $body = "Your requested profile updates have been approved and applied.{$remarks}";
            $type = 'profile_request_approved';
            $meta = 'APPROVED';
        } else {
            $title = "Profile Change Rejected (#{$reqNo})";
            $body = "Your profile change request was rejected.{$remarks}";
            $type = 'profile_request_rejected';
            $meta = 'REJECTED';
        }

        $this->notify(
            agent: $agent,
            category: AgentNotification::CATEGORY_BRANCH_NOTICES,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'profile_change_request',
            entityId: (int) $changeRequest->id,
            linkRoute: '/profile',
            webLink: route('superadmin.profile'),
            meta: $meta,
            performedBy: $performedBy
        );
    }

    /**
     * Notify an agent (or customer's introducing agent) about a share purchase lifecycle event.
     */
    public function notifyShareEvent(
        ShareTransaction $transaction,
        string $eventType,
        ?string $reason = null,
        User|int|null $performedBy = null
    ): void {
        $transaction->loadMissing(['shareAccount.introducedByAgent', 'agent', 'customer.agent']);

        $targetAgent = $transaction->holder_type === ShareAccount::HOLDER_AGENT
            ? $transaction->agent
            : ($transaction->customer?->agent ?? $transaction->shareAccount?->introducedByAgent);

        if (! $targetAgent) {
            return;
        }

        $txNum = (string) $transaction->transaction_number;
        $sharesCount = (int) $transaction->shares_count;
        $amt = number_format((float) $transaction->amount, 2);
        $holderLabel = $transaction->holder_type === ShareAccount::HOLDER_AGENT
            ? 'your shareholding'
            : ($transaction->customer?->name ?? 'Customer')."'s shareholding";
        $reasonSuffix = $reason ? " Reason: {$reason}" : '';

        [$type, $title, $body, $meta] = match ($eventType) {
            'recorded' => [
                'share_purchase_recorded',
                "Share Purchase Recorded (#{$txNum})",
                "{$sharesCount} shares (₹{$amt}) recorded for {$holderLabel}. Receipt: {$transaction->receipt_number}.",
                ShareTransaction::STATUS_PENDING_VERIFICATION,
            ],
            'verified' => [
                'share_payment_verified',
                "Share Payment Verified (#{$txNum})",
                "Payment of ₹{$amt} for {$sharesCount} shares ({$holderLabel}) passed verification and awaits approval.",
                ShareTransaction::STATUS_VERIFIED,
            ],
            'approved' => [
                'share_purchase_approved',
                "Share Allotment Approved! (#{$txNum})",
                "{$sharesCount} shares (₹{$amt}) allotted for {$holderLabel}. Certificate: {$transaction->certificate_number}.",
                ShareTransaction::STATUS_APPROVED,
            ],
            'rejected' => [
                'share_purchase_rejected',
                "Share Purchase Rejected (#{$txNum})",
                "Share purchase of {$sharesCount} shares (₹{$amt}) for {$holderLabel} was rejected.{$reasonSuffix}",
                ShareTransaction::STATUS_REJECTED,
            ],
            default => [
                "share_{$eventType}",
                "Share Update (#{$txNum})",
                "Share transaction #{$txNum} ({$sharesCount} shares, ₹{$amt}) status: {$transaction->status}.",
                (string) $transaction->status,
            ],
        };

        $this->notify(
            agent: $targetAgent,
            category: AgentNotification::CATEGORY_SHARES,
            type: $type,
            title: $title,
            body: $body,
            entityType: 'share_transaction',
            entityId: (int) $transaction->id,
            linkRoute: "/shares/transactions/{$transaction->id}",
            webLink: route('agent.shares.index'),
            meta: $meta,
            data: [
                'share_transaction_id' => (int) $transaction->id,
                'share_account_id' => (int) $transaction->share_account_id,
                'transaction_number' => $txNum,
                'certificate_number' => $transaction->certificate_number,
                'receipt_number' => $transaction->receipt_number,
                'shares_count' => $sharesCount,
                'amount' => (float) $transaction->amount,
                'status' => $meta,
            ],
            performedBy: $performedBy
        );
    }

    /**
     * Get aggregated notifications for an agent (persisted DB events + dynamic follow-up/legacy fallback).
     *
     * @return array{
     *     notifications: array<int, array<string, mixed>>,
     *     unread_count: int,
     *     counts: array<string, int>
     * }
     */
    public function getNotifications(Agent $agent, string $category = 'all', int $limit = 20, bool $forMobileApi = false): array
    {
        $agentId = (int) $agent->id;
        $branchId = (int) ($agent->branch_id ?? 0);
        $today = Carbon::today()->toDateString();
        $thirtyDaysFromNow = Carbon::today()->addDays(30)->toDateString();

        $readIds = Cache::get("agent_{$agentId}_read_notifications", []);
        if (! is_array($readIds)) {
            $readIds = [];
        }
        $markAllReadAt = Cache::get("agent_{$agentId}_all_read_at");
        $markAllReadCarbon = $markAllReadAt ? Carbon::parse($markAllReadAt) : null;

        /** @var Collection<int, array<string, mixed>> $items */
        $items = collect();

        // 0. Persisted AgentNotification records (primary source of truth)
        $persisted = AgentNotification::where('agent_id', $agentId)
            ->latest('id')
            ->limit(60)
            ->get();

        $isPigmiOnly = $agent->isPigmiOnly();

        $coveredEntities = [];
        foreach ($persisted as $notif) {
            if ($isPigmiOnly && $this->isCommissionNotification((string) $notif->category, $notif->link_route)) {
                continue;
            }

            if ($notif->entity_type && $notif->entity_id) {
                $coveredEntities["{$notif->entity_type}:{$notif->entity_id}"] = true;
            }

            $createdCarbon = $notif->created_at ?? now();
            $mappedCategory = $this->mapCategory($notif->category, $forMobileApi);
            $status = strtoupper((string) ($notif->meta ?? 'INFO'));

            [$icon, $iconBg, $badgeClass] = $this->resolveVisuals($notif->category, $status);

            $items->push([
                'id' => (int) $notif->id,
                'entity_id' => $notif->entity_id !== null ? (int) $notif->entity_id : null,
                'entity_type' => $notif->entity_type,
                'category' => $mappedCategory,
                'type' => $notif->type,
                'title' => (string) $notif->title,
                'body' => (string) $notif->body,
                'status' => $status,
                'badge_class' => $badgeClass,
                'icon' => $icon,
                'icon_bg' => $iconBg,
                'is_read' => $notif->read_at !== null,
                'link' => $notif->web_link ?? route('agent.notifications'),
                'link_route' => $notif->link_route,
                'meta' => $notif->meta,
                'created_at' => $createdCarbon->toISOString(),
                'time_ago' => $createdCarbon->diffForHumans(),
            ]);
        }

        // 1. Synthetic fallback for Commissions without a persisted notification
        $commissions = $isPigmiOnly
            ? collect()
            : Commission::where('agent_id', $agentId)
                ->with(['deposit', 'customer'])
                ->latest('updated_at')
                ->limit(15)
                ->get();

        foreach ($commissions as $comm) {
            if (isset($coveredEntities["commission:{$comm->id}"])) {
                continue;
            }

            // Exclude synthetic commission notifications where this user performed the action themselves.
            if ($agent->user_id !== null) {
                $commActorId = match ($comm->status) {
                    Commission::STATUS_PAID => $comm->paid_by,
                    Commission::STATUS_REJECTED => $comm->rejected_by,
                    Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE => $comm->approved_by,
                    default => $comm->created_by,
                };
                if ($commActorId !== null && (int) $commActorId === (int) $agent->user_id) {
                    continue;
                }
            }

            $status = strtoupper((string) ($comm->status ?? 'PENDING'));
            $amt = number_format((float) ($comm->commission_amount ?? 0), 2);
            $notifId = 200000 + (int) $comm->id;
            $updatedCarbon = $comm->updated_at ?? now();
            $isRead = in_array($notifId, $readIds, true)
                || ($markAllReadCarbon && $updatedCarbon->lte($markAllReadCarbon));

            $badgeClass = match ($comm->status) {
                Commission::STATUS_PAID, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE => 'bg-success-subtle text-success border border-success-subtle',
                Commission::STATUS_PENDING => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                default => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            };

            $custName = $comm->customer?->name ? " • {$comm->customer->name}" : '';
            $items->push([
                'id' => $notifId,
                'entity_id' => (int) $comm->id,
                'entity_type' => 'commission',
                'category' => AgentNotification::CATEGORY_COMMISSIONS,
                'type' => 'commission_update',
                'title' => "Commission {$status} (₹{$amt})",
                'body' => "Commission #{$comm->commission_number}{$custName} • Period {$comm->period}",
                'status' => $status,
                'badge_class' => $badgeClass,
                'icon' => 'bi-percent',
                'icon_bg' => 'commissions',
                'is_read' => $isRead,
                'link' => route('admin.commissions.overview'),
                'link_route' => "/commissions/{$comm->id}",
                'meta' => $status,
                'created_at' => $updatedCarbon->toISOString(),
                'time_ago' => $updatedCarbon->diffForHumans(),
            ]);
        }

        // 2. Synthetic fallback for Deposits without a persisted notification
        $deposits = Deposit::where('agent_id', $agentId)
            ->where(function ($q) use ($today, $thirtyDaysFromNow) {
                $q->whereIn('status', [Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE, Deposit::STATUS_REJECTED, Deposit::STATUS_MATURED])
                    ->orWhere(function ($sub) use ($today, $thirtyDaysFromNow) {
                        $sub->where('status', Deposit::STATUS_ACTIVE)
                            ->whereBetween('maturity_date', [$today, $thirtyDaysFromNow]);
                    });
            })
            ->with(['customer', 'scheme'])
            ->latest('updated_at')
            ->limit(15)
            ->get();

        foreach ($deposits as $dep) {
            if (isset($coveredEntities["deposit:{$dep->id}"])) {
                continue;
            }

            $isNearMaturity = $dep->status === Deposit::STATUS_ACTIVE && $dep->maturity_date && Carbon::parse($dep->maturity_date)->between($today, $thirtyDaysFromNow);

            // Exclude synthetic deposit notifications where this user performed the action themselves
            // (keep near-maturity alerts as intentional scheduled reminders).
            if (! $isNearMaturity && $agent->user_id !== null) {
                $depActorId = match ($dep->status) {
                    Deposit::STATUS_REJECTED => $dep->rejected_by,
                    Deposit::STATUS_CLOSED => $dep->closed_by,
                    Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE => $dep->approved_by ?? $dep->created_by,
                    default => $dep->created_by,
                };
                if ($depActorId !== null && (int) $depActorId === (int) $agent->user_id) {
                    continue;
                }
            }

            $status = strtoupper((string) ($dep->status ?? 'ACTIVE'));
            $custName = $dep->customer?->name ?? 'Customer';
            $accNum = $dep->account_number ?? $dep->deposit_number ?? ('DEP'.$dep->id);
            $amt = number_format((float) ($dep->amount ?? 0), 2);
            $notifId = 100000 + (int) $dep->id;
            $updatedCarbon = $dep->updated_at ?? now();
            $isRead = in_array($notifId, $readIds, true)
                || ($markAllReadCarbon && $updatedCarbon->lte($markAllReadCarbon));

            $badgeClass = match ($dep->status) {
                Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                Deposit::STATUS_MATURED => 'bg-primary-subtle text-primary border border-primary-subtle',
                Deposit::STATUS_REJECTED => 'bg-danger-subtle text-danger border border-danger-subtle',
                default => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            };

            $matInfo = $isNearMaturity ? ' (Maturing soon: '.Carbon::parse($dep->maturity_date)->format('d M Y').')' : '';

            $items->push([
                'id' => $notifId,
                'entity_id' => (int) $dep->id,
                'entity_type' => 'deposit',
                'category' => AgentNotification::CATEGORY_DEPOSITS,
                'type' => 'deposit_update',
                'title' => "Deposit #{$accNum} - {$status}",
                'body' => "{$custName}: ₹{$amt} in ".($dep->scheme?->name ?? 'Deposit Scheme').$matInfo,
                'status' => $status,
                'badge_class' => $badgeClass,
                'icon' => 'bi-piggy-bank',
                'icon_bg' => 'deposits',
                'is_read' => $isRead,
                'link' => route('admin.deposits.show', $dep->id),
                'link_route' => $isPigmiOnly
                    ? "/pigmi/deposits/{$dep->id}"
                    : ($dep->lead_id ? "/leads/{$dep->lead_id}" : null),
                'meta' => $status,
                'created_at' => $updatedCarbon->toISOString(),
                'time_ago' => $updatedCarbon->diffForHumans(),
            ]);
        }

        // 3. Synthetic fallback for Promotion Requests without a persisted notification
        $careerRequests = PromotionRequest::where('agent_id', $agentId)
            ->with(['currentLevel', 'proposedLevel', 'reviewer'])
            ->latest('updated_at')
            ->limit(10)
            ->get();

        foreach ($careerRequests as $req) {
            if (isset($coveredEntities["promotion_request:{$req->id}"])) {
                continue;
            }

            // Exclude synthetic promotion notifications where this user performed the action themselves.
            if ($agent->user_id !== null) {
                $promoActorId = $req->status === PromotionRequest::STATUS_PENDING_REVIEW
                    ? $req->requested_by
                    : $req->reviewed_by;
                if ($promoActorId !== null && (int) $promoActorId === (int) $agent->user_id) {
                    continue;
                }
            }

            $targetRank = $req->proposedLevel?->name ?? 'Higher Rank';
            $status = strtoupper(str_replace('_', ' ', (string) ($req->status ?? 'pending')));
            $notifId = 300000 + (int) $req->id;
            $updatedCarbon = $req->updated_at ?? now();
            $isRead = in_array($notifId, $readIds, true)
                || ($markAllReadCarbon && $updatedCarbon->lte($markAllReadCarbon));

            $badgeClass = match ($req->status) {
                'approved', PromotionRequest::STATUS_PROMOTED => 'bg-success-subtle text-success border border-success-subtle',
                'rejected', PromotionRequest::STATUS_REJECTED => 'bg-danger-subtle text-danger border border-danger-subtle',
                default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            };

            $items->push([
                'id' => $notifId,
                'entity_id' => (int) $req->id,
                'entity_type' => 'promotion_request',
                'category' => AgentNotification::CATEGORY_CAREER,
                'type' => 'career_update',
                'title' => "Promotion: {$status}",
                'body' => "Application for {$targetRank} rank is {$status}.",
                'status' => $status,
                'badge_class' => $badgeClass,
                'icon' => 'bi-award',
                'icon_bg' => 'career',
                'is_read' => $isRead,
                'link' => route('agent.performance'),
                'link_route' => '/career',
                'meta' => (string) $req->status,
                'created_at' => $updatedCarbon->toISOString(),
                'time_ago' => $updatedCarbon->diffForHumans(),
            ]);
        }

        // 4. Dynamic Lead Follow-up Reminders (date-driven)
        $leadsDue = Lead::where('agent_id', $agentId)
            ->whereDate('follow_up_date', '<=', today())
            ->whereNotIn('status', [Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED])
            ->latest('follow_up_date')
            ->limit(10)
            ->get();

        foreach ($leadsDue as $leadDue) {
            $isOverdue = $leadDue->follow_up_date && Carbon::parse($leadDue->follow_up_date)->lt(today());
            $statusText = $isOverdue ? 'OVERDUE' : 'DUE TODAY';
            $dateFormatted = $leadDue->follow_up_date ? Carbon::parse($leadDue->follow_up_date)->format('d M Y') : 'Today';
            $notifId = 500000 + (int) $leadDue->id;
            $updatedCarbon = $leadDue->updated_at ?? now();
            $isRead = in_array($notifId, $readIds, true)
                || ($markAllReadCarbon && $updatedCarbon->lte($markAllReadCarbon));

            $items->push([
                'id' => $notifId,
                'entity_id' => (int) $leadDue->id,
                'entity_type' => 'lead',
                'category' => AgentNotification::CATEGORY_LEADS,
                'type' => 'lead_follow_up_reminder',
                'title' => "Follow-up {$statusText}: {$leadDue->name}",
                'body' => "Follow-up set for {$dateFormatted} • Mobile: {$leadDue->mobile}",
                'status' => $statusText,
                'badge_class' => $isOverdue ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle',
                'icon' => 'bi-telephone-outbound',
                'icon_bg' => 'leads',
                'is_read' => $isRead,
                'link' => route('agent.leads.show', $leadDue->id),
                'link_route' => "/leads/{$leadDue->id}",
                'meta' => (string) $leadDue->status,
                'created_at' => $updatedCarbon->toISOString(),
                'time_ago' => $updatedCarbon->diffForHumans(),
            ]);
        }

        // 5. Branch Notices (exclude actions performed by this user themselves)
        if ($branchId > 0) {
            $notices = AuditLog::where('branch_id', $branchId)
                ->whereIn('event', [
                    'deposit_approved',
                    'deposit_rejected',
                    'deposit_closed',
                    'promotion_approved',
                    'promotion_rejected',
                ])
                ->when($agent->user_id !== null, function ($q) use ($agent): void {
                    $q->where(function ($sub) use ($agent): void {
                        $sub->whereNull('user_id')
                            ->orWhere('user_id', '!=', (int) $agent->user_id);
                    });
                })
                ->latest('created_at')
                ->limit(10)
                ->get();

            $noticeCategory = $forMobileApi ? AgentNotification::CATEGORY_BRANCH_NOTICES : 'notices';

            foreach ($notices as $notice) {
                $notifId = 400000 + (int) $notice->id;
                $createdCarbon = $notice->created_at ?? now();
                $isRead = in_array($notifId, $readIds, true)
                    || ($markAllReadCarbon && $createdCarbon->lte($markAllReadCarbon));

                $items->push([
                    'id' => $notifId,
                    'entity_id' => (int) $notice->id,
                    'entity_type' => 'notice',
                    'category' => $noticeCategory,
                    'type' => 'branch_notice',
                    'title' => ucwords(str_replace('_', ' ', (string) $notice->event)),
                    'body' => (string) $notice->description,
                    'status' => 'NOTICE',
                    'badge_class' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
                    'icon' => 'bi-megaphone',
                    'icon_bg' => 'notices',
                    'is_read' => $isRead,
                    'link' => route('agent.notifications'),
                    'link_route' => null,
                    'meta' => null,
                    'created_at' => $createdCarbon->toISOString(),
                    'time_ago' => $createdCarbon->diffForHumans(),
                ]);
            }
        }

        $sorted = $items->sortByDesc('created_at')->values();
        $unreadCount = $sorted->where('is_read', false)->count();

        $noticeFilterKey = $forMobileApi ? AgentNotification::CATEGORY_BRANCH_NOTICES : 'notices';

        $counts = [
            'total' => $sorted->count(),
            'unread' => $unreadCount,
            'commissions' => $sorted->where('category', AgentNotification::CATEGORY_COMMISSIONS)->count(),
            'deposits' => $sorted->where('category', AgentNotification::CATEGORY_DEPOSITS)->count(),
            'shares' => $sorted->where('category', AgentNotification::CATEGORY_SHARES)->count(),
            'pigmi' => $sorted->where('category', AgentNotification::CATEGORY_PIGMI)->count(),
            'career' => $sorted->where('category', AgentNotification::CATEGORY_CAREER)->count(),
            'leads' => $sorted->where('category', AgentNotification::CATEGORY_LEADS)->count(),
            'notices' => $sorted->where('category', $noticeFilterKey)->count(),
            'branch_notices' => $sorted->where('category', $noticeFilterKey)->count(),
        ];

        $normalizedCategory = $this->normalizeFilterCategory($category, $forMobileApi);

        $filtered = $normalizedCategory !== 'all'
            ? $sorted->where('category', $normalizedCategory)->values()
            : $sorted;

        return [
            'notifications' => $limit > 0 ? $filtered->take($limit)->all() : $filtered->all(),
            'unread_count' => $unreadCount,
            'counts' => $counts,
        ];
    }

    /**
     * Get unread count quickly.
     */
    public function getUnreadCount(Agent $agent): int
    {
        $agentId = (int) $agent->id;

        return (int) Cache::remember("agent_{$agentId}_unread_count_cache", 30, function () use ($agent): int {
            $data = $this->getNotifications($agent, 'all', 50);

            return $data['unread_count'];
        });
    }

    /**
     * Mark a single notification (persisted or synthetic) as read.
     */
    public function markAsRead(Agent $agent, int $id): bool
    {
        $agentId = (int) $agent->id;

        $persisted = AgentNotification::where('agent_id', $agentId)->where('id', $id)->first();
        if ($persisted) {
            if ($persisted->read_at === null) {
                $persisted->update(['read_at' => now()]);
            }
            Cache::forget("agent_{$agentId}_unread_count_cache");

            return true;
        }

        $readIds = Cache::get("agent_{$agentId}_read_notifications", []);
        if (! is_array($readIds)) {
            $readIds = [];
        }

        if (! in_array($id, $readIds, true)) {
            $readIds[] = $id;
            Cache::forever("agent_{$agentId}_read_notifications", $readIds);
        }

        Cache::forget("agent_{$agentId}_unread_count_cache");

        return true;
    }

    /**
     * Mark all notifications (persisted and synthetic) as read.
     */
    public function markAllAsRead(Agent $agent): bool
    {
        $agentId = (int) $agent->id;

        AgentNotification::where('agent_id', $agentId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        Cache::forever("agent_{$agentId}_all_read_at", now()->toISOString());
        Cache::forget("agent_{$agentId}_unread_count_cache");

        return true;
    }

    protected function isCommissionNotification(string $category, ?string $linkRoute): bool
    {
        return $category === AgentNotification::CATEGORY_COMMISSIONS
            || ($linkRoute !== null && str_starts_with($linkRoute, '/commissions'));
    }

    protected function buildPaidCommissionBody(Commission $commission, string $commNum, string $contextSuffix): string
    {
        $method = $commission->payment_method ? str_replace('_', ' ', (string) $commission->payment_method) : null;
        $ref = $commission->payment_reference ?? $commission->reference_number;
        $parts = array_filter([
            "Commission #{$commNum}{$contextSuffix} has been paid",
            $method ? "via {$method}" : null,
            $ref ? "(Ref: {$ref})" : null,
        ]);

        $recovered = (float) $commission->clawback_deducted_amount;
        $recoveryNote = $recovered > 0
            ? ' ₹'.number_format($recovered, 2).' was withheld to recover an earlier clawback; net paid ₹'.number_format($commission->net_payable_amount, 2).'.'
            : '';

        return implode(' ', $parts).'.'.$recoveryNote;
    }

    protected function mapCategory(string $category, bool $forMobileApi): string
    {
        if (! $forMobileApi && $category === AgentNotification::CATEGORY_BRANCH_NOTICES) {
            return 'notices';
        }

        if ($forMobileApi && $category === 'notices') {
            return AgentNotification::CATEGORY_BRANCH_NOTICES;
        }

        return $category;
    }

    protected function normalizeFilterCategory(string $category, bool $forMobileApi): string
    {
        if ($category === '' || $category === 'all') {
            return 'all';
        }

        return $this->mapCategory($category, $forMobileApi);
    }

    /**
     * Resolve UI badge/icon styling for web portal notifications.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    protected function resolveVisuals(string $category, string $status): array
    {
        $icon = match ($category) {
            AgentNotification::CATEGORY_COMMISSIONS => 'bi-percent',
            AgentNotification::CATEGORY_LEADS => 'bi-person-check',
            AgentNotification::CATEGORY_DEPOSITS => 'bi-piggy-bank',
            AgentNotification::CATEGORY_SHARES => 'bi-pie-chart',
            AgentNotification::CATEGORY_PIGMI => 'bi-wallet2',
            AgentNotification::CATEGORY_CAREER => 'bi-award',
            default => 'bi-megaphone',
        };

        $iconBg = match ($category) {
            AgentNotification::CATEGORY_COMMISSIONS => 'commissions',
            AgentNotification::CATEGORY_LEADS => 'leads',
            AgentNotification::CATEGORY_DEPOSITS => 'deposits',
            AgentNotification::CATEGORY_SHARES => 'deposits',
            AgentNotification::CATEGORY_PIGMI => 'deposits',
            AgentNotification::CATEGORY_CAREER => 'career',
            default => 'notices',
        };

        $badgeClass = match ($status) {
            'PAID', 'APPROVED', 'PAYABLE', 'CONVERTED', 'ACTIVE', 'PROMOTED' => 'bg-success-subtle text-success border border-success-subtle',
            'REJECTED', 'OVERDUE' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'VERIFIED' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
            'PENDING', 'PENDING_REVIEW', 'PENDING_VERIFICATION', 'DRAFT' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'MATURED', 'DUE TODAY' => 'bg-primary-subtle text-primary border border-primary-subtle',
            default => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
        };

        return [$icon, $iconBg, $badgeClass];
    }
}
