<?php

namespace App\Services;

use App\Mail\SharePurchaseInvoiceMail;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ShareManagementService
{
    public function __construct(
        protected NumberingService $numberingService,
        protected AgentNotificationService $notificationService
    ) {}

    /**
     * Calculate exact share purchase amount in INR from share count.
     */
    public function calculateAmount(int $sharesCount): string
    {
        return bcmul((string) $sharesCount, number_format(ShareAccount::SHARE_VALUE, 2, '.', ''), 2);
    }

    /**
     * Get minimum initial share count for a holder type.
     */
    public function getMinimumInitialShares(string $holderType): int
    {
        return ShareAccount::minimumInitialSharesFor($holderType);
    }

    /**
     * Record a new share purchase and payment inside an atomic database transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordSharePurchase(array $data, ?User $actor = null): ShareTransaction
    {
        $actor = $actor ?? auth()->user();
        $holderType = strtoupper(trim((string) ($data['holder_type'] ?? '')));
        $holderId = (int) ($data['holder_id'] ?? 0);
        $sharesCount = (int) ($data['shares_count'] ?? 0);
        $paymentMode = strtoupper(trim((string) ($data['payment_mode'] ?? ShareTransaction::PAYMENT_MODE_CASH)));
        $paymentReference = isset($data['payment_reference']) ? trim((string) $data['payment_reference']) : null;
        if ($paymentReference === '') {
            $paymentReference = null;
        }
        $paymentDate = ! empty($data['payment_date'])
            ? Carbon::parse((string) $data['payment_date'])->toDateString()
            : now()->toDateString();
        $remarks = isset($data['remarks']) ? trim((string) $data['remarks']) : null;
        $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        if (! in_array($holderType, [ShareAccount::HOLDER_AGENT, ShareAccount::HOLDER_CUSTOMER], true)) {
            throw ValidationException::withMessages([
                'holder_type' => 'Shareholder type must be either AGENT or CUSTOMER.',
            ]);
        }

        if (! in_array($paymentMode, ShareTransaction::PAYMENT_MODES, true)) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Invalid payment mode selected.',
            ]);
        }

        if ($paymentMode !== ShareTransaction::PAYMENT_MODE_CASH && empty($paymentReference)) {
            throw ValidationException::withMessages([
                'payment_reference' => 'A payment reference / UTR / cheque number is required for non-cash payments.',
            ]);
        }

        if ($sharesCount < 1) {
            throw ValidationException::withMessages([
                'shares_count' => 'Number of shares must be at least 1.',
            ]);
        }

        // Validate shareholder existence and active status
        [$agent, $customer, $branchId, $introducedByAgentId] = $this->resolveHolderContext(
            $holderType,
            $holderId,
            isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            $actor
        );

        [$transaction, $isReplay] = DB::transaction(function () use (
            $holderType,
            $agent,
            $customer,
            $branchId,
            $introducedByAgentId,
            $sharesCount,
            $paymentMode,
            $paymentReference,
            $paymentDate,
            $remarks,
            $idempotencyKey,
            $actor
        ): array {
            // Serialize idempotency, payment reference uniqueness, and initial purchase checks inside the transaction
            $now = now();
            DB::table('settings')->insertOrIgnore([
                'key' => 'numbering.share_purchase_next',
                'value' => '1',
                'type' => 'integer',
                'group' => 'numbering',
                'description' => 'Next share purchase transaction number sequence',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Setting::where('key', 'numbering.share_purchase_next')->lockForUpdate()->first();

            // Idempotency replay guard (scoped to matching shareholder) inside lock
            if ($idempotencyKey !== null) {
                $existing = ShareTransaction::where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $matchesHolder = $existing->holder_type === $holderType
                        && ($holderType === ShareAccount::HOLDER_AGENT
                            ? (int) $existing->agent_id === (int) $agent?->id
                            : (int) $existing->customer_id === (int) $customer?->id);

                    if (! $matchesHolder) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This idempotency key is already associated with a different shareholder transaction.',
                        ]);
                    }

                    return [$existing, true];
                }
            }

            // Duplicate payment reference guard for non-cash modes (case-insensitive) inside lock
            if ($paymentReference !== null && $paymentMode !== ShareTransaction::PAYMENT_MODE_CASH) {
                $duplicateRefExists = ShareTransaction::where('payment_mode', $paymentMode)
                    ->whereRaw('LOWER(payment_reference) = ?', [strtolower($paymentReference)])
                    ->where('status', '!=', ShareTransaction::STATUS_REJECTED)
                    ->lockForUpdate()
                    ->exists();

                if ($duplicateRefExists) {
                    throw ValidationException::withMessages([
                        'payment_reference' => "Payment reference '{$paymentReference}' under {$paymentMode} has already been recorded.",
                    ]);
                }
            }

            $account = $this->resolveOrCreateShareAccount(
                holderType: $holderType,
                agent: $agent,
                customer: $customer,
                branchId: $branchId,
                introducedByAgentId: $introducedByAgentId,
                actor: $actor
            );

            // Re-lock account row inside transaction
            $lockedAccount = ShareAccount::where('id', $account->id)->lockForUpdate()->firstOrFail();

            if ($lockedAccount->status === ShareAccount::STATUS_SUSPENDED) {
                throw ValidationException::withMessages([
                    'holder_id' => 'This shareholding account is currently suspended and cannot accept new share purchases.',
                ]);
            }

            $hasApprovedShares = (int) $lockedAccount->total_shares > 0;
            $purchaseType = $hasApprovedShares
                ? ShareTransaction::PURCHASE_ADDITIONAL
                : ShareTransaction::PURCHASE_INITIAL;

            $minRequired = $hasApprovedShares
                ? 1
                : $this->getMinimumInitialShares($holderType);

            if ($sharesCount < $minRequired) {
                $minAmount = number_format($minRequired * ShareAccount::SHARE_VALUE, 2);
                $label = $holderType === ShareAccount::HOLDER_AGENT ? 'Agents' : 'Customers';
                throw ValidationException::withMessages([
                    'shares_count' => "Minimum initial share purchase for {$label} is {$minRequired} ".($minRequired === 1 ? 'share' : 'shares')." (₹{$minAmount}).",
                ]);
            }

            // Prevent duplicate simultaneous pending initial allocation for the same shareholder
            if ($purchaseType === ShareTransaction::PURCHASE_INITIAL) {
                $pendingInitialExists = ShareTransaction::where('share_account_id', $lockedAccount->id)
                    ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
                    ->whereIn('status', [
                        ShareTransaction::STATUS_PENDING_VERIFICATION,
                        ShareTransaction::STATUS_VERIFIED,
                    ])
                    ->lockForUpdate()
                    ->exists();

                if ($pendingInitialExists) {
                    throw ValidationException::withMessages([
                        'shares_count' => 'An initial share purchase request is already pending verification or approval for this shareholder. Please verify/approve or reject the pending request first.',
                    ]);
                }
            }

            $amount = $this->calculateAmount($sharesCount);

            $tx = ShareTransaction::create([
                'transaction_number' => $this->numberingService->generateNext('share_purchase'),
                'share_account_id' => $lockedAccount->id,
                'holder_type' => $holderType,
                'agent_id' => $agent?->id,
                'customer_id' => $customer?->id,
                'branch_id' => $branchId ?? $lockedAccount->branch_id,
                'purchase_type' => $purchaseType,
                'shares_count' => $sharesCount,
                'share_price' => ShareAccount::SHARE_VALUE,
                'amount' => $amount,
                'balance_before_shares' => (int) $lockedAccount->total_shares,
                'balance_after_shares' => (int) $lockedAccount->total_shares,
                'payment_mode' => $paymentMode,
                'payment_reference' => $paymentReference,
                'payment_date' => $paymentDate,
                'receipt_number' => $this->numberingService->generateNext('share_receipt'),
                'idempotency_key' => $idempotencyKey,
                'status' => ShareTransaction::STATUS_PENDING_VERIFICATION,
                'remarks' => $remarks,
                'created_by' => $actor?->id,
            ]);

            $holderName = $agent?->name ?? $customer?->name ?? 'Shareholder';
            AuditLog::record(
                event: 'share_purchase_recorded',
                description: "Recorded {$purchaseType} share purchase [{$tx->transaction_number}] for {$holderType} [{$holderName}] ({$lockedAccount->share_account_number}): {$sharesCount} shares (₹".number_format((float) $amount, 2)."). Receipt: {$tx->receipt_number}.",
                auditable: $tx,
                newValues: $tx->only([
                    'transaction_number', 'share_account_id', 'holder_type', 'purchase_type',
                    'shares_count', 'share_price', 'amount', 'payment_mode', 'payment_reference',
                    'receipt_number', 'status',
                ]),
                amount: (float) $amount,
                branchId: $lockedAccount->branch_id,
                user: $actor
            );

            return [$tx, false];
        });

        if (! $isReplay) {
            $this->dispatchNotification($transaction, 'recorded', performedBy: $actor);
        }

        return $transaction;
    }

    /**
     * Level-1 payment verification: PENDING_VERIFICATION -> VERIFIED.
     */
    public function verifyTransaction(ShareTransaction $transaction, User $actor, ?string $remarks = null): ShareTransaction
    {
        $verifiedTx = DB::transaction(function () use ($transaction, $actor, $remarks): ShareTransaction {
            $lockedTx = ShareTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if (! $lockedTx->canBeVerified()) {
                throw ValidationException::withMessages([
                    'status' => "Share transaction '{$lockedTx->transaction_number}' in status '{$lockedTx->status}' cannot be verified.",
                ]);
            }

            $oldStatus = $lockedTx->status;
            $lockedTx->update([
                'status' => ShareTransaction::STATUS_VERIFIED,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_remarks' => $remarks ? trim($remarks) : null,
            ]);

            AuditLog::record(
                event: 'share_payment_verified',
                description: "Verified share payment [{$lockedTx->transaction_number}] (Receipt: {$lockedTx->receipt_number}, ₹".number_format((float) $lockedTx->amount, 2).').',
                auditable: $lockedTx,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => ShareTransaction::STATUS_VERIFIED,
                    'verified_by' => $actor->id,
                    'verified_at' => now()->toDateTimeString(),
                    'verification_remarks' => $lockedTx->verification_remarks,
                ],
                amount: (float) $lockedTx->amount,
                branchId: $lockedTx->branch_id,
                user: $actor
            );

            return $lockedTx->fresh();
        });

        $this->dispatchNotification($verifiedTx, 'verified', performedBy: $actor);

        return $verifiedTx;
    }

    /**
     * Final approval & share allotment: VERIFIED -> APPROVED.
     * Atomically updates shareholder balance, allocates distinctive share numbers, and issues certificate.
     */
    public function approveTransaction(ShareTransaction $transaction, User $actor, ?string $remarks = null): ShareTransaction
    {
        $approvedTx = DB::transaction(function () use ($transaction, $actor, $remarks): ShareTransaction {
            $lockedTx = ShareTransaction::with('agent')->where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if (! $lockedTx->canBeApproved()) {
                throw ValidationException::withMessages([
                    'status' => "Share transaction '{$lockedTx->transaction_number}' in status '{$lockedTx->status}' cannot be approved. Verification is required prior to approval.",
                ]);
            }

            if ($lockedTx->created_by !== null && (int) $lockedTx->created_by === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'status' => 'Segregation of duties violation: The creator of a share purchase cannot approve it.',
                ]);
            }

            if ($lockedTx->verified_by !== null && (int) $lockedTx->verified_by === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'status' => 'Segregation of duties violation: The verifier of a share payment cannot approve the same allotment.',
                ]);
            }

            if ($lockedTx->holder_type === ShareAccount::HOLDER_AGENT
                && $lockedTx->agent?->user_id !== null
                && (int) $lockedTx->agent->user_id === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'status' => 'Segregation of duties violation: You cannot approve a share allotment for your own agent account.',
                ]);
            }

            $lockedAccount = ShareAccount::where('id', $lockedTx->share_account_id)->lockForUpdate()->firstOrFail();

            if ($lockedAccount->status === ShareAccount::STATUS_SUSPENDED) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot approve share allotment: Shareholder account is currently suspended.',
                ]);
            }

            $balanceBefore = (int) $lockedAccount->total_shares;
            if ($balanceBefore === 0) {
                $minRequired = $this->getMinimumInitialShares((string) $lockedAccount->holder_type);
                if ((int) $lockedTx->shares_count < $minRequired) {
                    throw ValidationException::withMessages([
                        'shares_count' => "Cannot approve: Minimum initial shares for {$lockedAccount->holder_type} is {$minRequired}.",
                    ]);
                }
            }

            [$rangeFrom, $rangeTo] = $this->allocateDistinctiveShareRange((int) $lockedTx->shares_count);
            $certificateNumber = $this->allocateUniqueCertificateNumber($lockedTx);

            $balanceAfter = $balanceBefore + (int) $lockedTx->shares_count;
            $newTotalAmount = $this->calculateAmount($balanceAfter);
            $oldStatus = $lockedTx->status;

            $updatePayload = [
                'status' => ShareTransaction::STATUS_APPROVED,
                'balance_before_shares' => $balanceBefore,
                'balance_after_shares' => $balanceAfter,
                'certificate_number' => $certificateNumber,
                'share_range_from' => $rangeFrom,
                'share_range_to' => $rangeTo,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ];

            if ($remarks !== null && trim($remarks) !== '') {
                $updatePayload['verification_remarks'] = trim($remarks);
            }

            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $lockedTx->update($updatePayload);
                    break;
                } catch (QueryException $e) {
                    $msg = strtolower($e->getMessage());
                    if ((str_contains($msg, 'certificate_number') || str_contains($msg, 'unique') || str_contains($msg, 'duplicate')) && $attempt < 4) {
                        $certificateNumber = $this->numberingService->generateNext('share_certificate');
                        $updatePayload['certificate_number'] = $certificateNumber;

                        continue;
                    }
                    throw $e;
                }
            }

            $lockedAccount->update([
                'total_shares' => $balanceAfter,
                'total_amount' => $newTotalAmount,
                'status' => ShareAccount::STATUS_ACTIVE,
                'first_allotted_at' => $lockedAccount->first_allotted_at ?? now(),
                'last_purchase_at' => now(),
            ]);

            AuditLog::record(
                event: 'share_purchase_approved',
                description: "Approved share allotment [{$lockedTx->transaction_number}] ({$lockedTx->shares_count} shares, ₹".number_format((float) $lockedTx->amount, 2)."). Certificate: {$certificateNumber} (Distinctive # {$rangeFrom}–{$rangeTo}). New Balance: {$balanceAfter} shares.",
                auditable: $lockedTx,
                oldValues: [
                    'status' => $oldStatus,
                    'account_total_shares' => $balanceBefore,
                ],
                newValues: [
                    'status' => ShareTransaction::STATUS_APPROVED,
                    'certificate_number' => $certificateNumber,
                    'share_range_from' => $rangeFrom,
                    'share_range_to' => $rangeTo,
                    'account_total_shares' => $balanceAfter,
                    'account_total_amount' => $newTotalAmount,
                ],
                amount: (float) $lockedTx->amount,
                branchId: $lockedTx->branch_id,
                user: $actor
            );

            return $lockedTx->fresh();
        });

        $this->dispatchNotification($approvedTx, 'approved', performedBy: $actor);
        $this->dispatchInvoiceEmail($approvedTx);

        return $approvedTx;
    }

    /**
     * Reject a pending or verified share transaction.
     */
    public function rejectTransaction(ShareTransaction $transaction, User $actor, string $reason): ShareTransaction
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Please provide a clear reason for rejecting this share purchase.',
            ]);
        }

        $rejectedTx = DB::transaction(function () use ($transaction, $actor, $cleanReason): ShareTransaction {
            $lockedTx = ShareTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if (! $lockedTx->canBeRejected()) {
                throw ValidationException::withMessages([
                    'status' => "Share transaction '{$lockedTx->transaction_number}' in status '{$lockedTx->status}' cannot be rejected.",
                ]);
            }

            $oldStatus = $lockedTx->status;
            $lockedTx->update([
                'status' => ShareTransaction::STATUS_REJECTED,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => $cleanReason,
            ]);

            AuditLog::record(
                event: 'share_purchase_rejected',
                description: "Rejected share purchase [{$lockedTx->transaction_number}] (₹".number_format((float) $lockedTx->amount, 2)."). Reason: {$cleanReason}",
                auditable: $lockedTx,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => ShareTransaction::STATUS_REJECTED,
                    'rejection_reason' => $cleanReason,
                    'rejected_by' => $actor->id,
                ],
                amount: (float) $lockedTx->amount,
                branchId: $lockedTx->branch_id,
                user: $actor
            );

            return $lockedTx->fresh();
        });

        $this->dispatchNotification($rejectedTx, 'rejected', $cleanReason, performedBy: $actor);

        return $rejectedTx;
    }

    /**
     * Validate and resolve Agent or Customer holder models and branch attribution.
     *
     * @return array{0: ?Agent, 1: ?Customer, 2: ?int, 3: ?int}
     */
    protected function resolveHolderContext(string $holderType, int $holderId, ?int $requestedBranchId, ?User $actor): array
    {
        if ($holderType === ShareAccount::HOLDER_AGENT) {
            $agent = Agent::find($holderId);
            if (! $agent || ! $agent->isActive()) {
                throw ValidationException::withMessages([
                    'holder_id' => 'Selected agent was not found or is not active.',
                ]);
            }

            $branchId = $agent->branch_id ?? $requestedBranchId ?? $actor?->branch_id;

            return [$agent, null, $branchId ? (int) $branchId : null, null];
        }

        $customer = Customer::find($holderId);
        if (! $customer || ! $customer->isActive()) {
            throw ValidationException::withMessages([
                'holder_id' => 'Selected customer was not found or is not active.',
            ]);
        }

        $branchId = $customer->branch_id ?? $requestedBranchId ?? $actor?->branch_id;
        $introducedByAgentId = $customer->agent_id ? (int) $customer->agent_id : null;

        return [null, $customer, $branchId ? (int) $branchId : null, $introducedByAgentId];
    }

    /**
     * Find existing or create a single unique ShareAccount for the shareholder.
     */
    protected function resolveOrCreateShareAccount(
        string $holderType,
        ?Agent $agent,
        ?Customer $customer,
        ?int $branchId,
        ?int $introducedByAgentId,
        ?User $actor
    ): ShareAccount {
        $query = ShareAccount::withTrashed();

        if ($holderType === ShareAccount::HOLDER_AGENT && $agent) {
            $query->where('agent_id', $agent->id);
        } elseif ($holderType === ShareAccount::HOLDER_CUSTOMER && $customer) {
            $query->where('customer_id', $customer->id);
        }

        /** @var ShareAccount|null $existing */
        $existing = $query->lockForUpdate()->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $dirty = [];
            if ($holderType === ShareAccount::HOLDER_CUSTOMER && $existing->introduced_by_agent_id === null && $introducedByAgentId !== null) {
                $dirty['introduced_by_agent_id'] = $introducedByAgentId;
            }
            if ($existing->branch_id === null && $holderType === ShareAccount::HOLDER_CUSTOMER && $branchId !== null) {
                $dirty['branch_id'] = $branchId;
            }
            if (! empty($dirty)) {
                $existing->update($dirty);
            }

            return $existing;
        }

        // Preserve free-field agent status (null branch_id) on ShareAccount if agent has no assigned branch
        $accountBranchId = $holderType === ShareAccount::HOLDER_AGENT
            ? ($agent?->branch_id ? (int) $agent->branch_id : null)
            : $branchId;

        return ShareAccount::create([
            'share_account_number' => $this->numberingService->generateNext('share_account'),
            'holder_type' => $holderType,
            'agent_id' => $agent?->id,
            'customer_id' => $customer?->id,
            'branch_id' => $accountBranchId,
            'introduced_by_agent_id' => $introducedByAgentId,
            'share_price' => ShareAccount::SHARE_VALUE,
            'total_shares' => 0,
            'total_amount' => '0.00',
            'status' => ShareAccount::STATUS_PENDING,
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * Allocate or validate a guaranteed-unique, normalized share certificate number for a transaction.
     */
    protected function allocateUniqueCertificateNumber(ShareTransaction $lockedTx): string
    {
        $existing = strtoupper(trim((string) ($lockedTx->certificate_number ?? '')));

        if ($existing !== '') {
            $collision = ShareTransaction::withTrashed()
                ->where('id', '!=', $lockedTx->id)
                ->where('certificate_number', $existing)
                ->lockForUpdate()
                ->exists();

            if (! $collision) {
                $this->numberingService->recordUsage('share_certificate', $existing);

                return $existing;
            }
        }

        return $this->numberingService->generateNext('share_certificate');
    }

    /**
     * Audit and repair approved share transactions that have missing, blank, or non-normalized certificate numbers.
     *
     * @return array{checked: int, repaired: int, normalized: int}
     */
    public function repairMissingOrMalformedCertificates(bool $dryRun = false): array
    {
        $checked = 0;
        $repaired = 0;
        $normalized = 0;

        $approved = ShareTransaction::where('status', ShareTransaction::STATUS_APPROVED)
            ->orderBy('id')
            ->get();

        foreach ($approved as $tx) {
            $checked++;
            $raw = (string) ($tx->getRawOriginal('certificate_number') ?? '');
            $trimmed = strtoupper(trim($raw));

            if ($trimmed === '') {
                $repaired++;
                if (! $dryRun) {
                    DB::transaction(function () use ($tx): void {
                        $locked = ShareTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();
                        $certNo = $this->allocateUniqueCertificateNumber($locked);
                        $locked->update(['certificate_number' => $certNo]);

                        AuditLog::record(
                            event: 'share_certificate_repaired',
                            description: "Repaired missing certificate number on approved share transaction [{$locked->transaction_number}] -> {$certNo}.",
                            auditable: $locked,
                            newValues: ['certificate_number' => $certNo],
                            branchId: $locked->branch_id
                        );
                    });
                }

                continue;
            }

            if ($raw !== $trimmed) {
                $normalized++;
                if (! $dryRun) {
                    DB::transaction(function () use ($tx, $trimmed): void {
                        $locked = ShareTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();
                        $collision = ShareTransaction::withTrashed()
                            ->where('id', '!=', $locked->id)
                            ->where('certificate_number', $trimmed)
                            ->exists();

                        $finalCert = $collision
                            ? $this->numberingService->generateNext('share_certificate')
                            : $trimmed;

                        $locked->update(['certificate_number' => $finalCert]);
                        $this->numberingService->recordUsage('share_certificate', $finalCert);
                    });
                }
            }
        }

        return [
            'checked' => $checked,
            'repaired' => $repaired,
            'normalized' => $normalized,
        ];
    }

    /**
     * Atomically allocate sequential distinctive share serial numbers.
     *
     * @return array{0: int, 1: int}
     */
    protected function allocateDistinctiveShareRange(int $sharesCount): array
    {
        $now = now();
        DB::table('settings')->insertOrIgnore([
            'key' => 'numbering.share_distinctive_next',
            'value' => '1',
            'type' => 'integer',
            'group' => 'numbering',
            'description' => 'Next distinctive share serial number',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $nextSetting = Setting::where('key', 'numbering.share_distinctive_next')->lockForUpdate()->firstOrFail();
        $maxExistingTo = (int) (ShareTransaction::withTrashed()->lockForUpdate()->max('share_range_to') ?? 0);

        $startFrom = max($maxExistingTo + 1, (int) ($nextSetting->value ?? 1));
        $endTo = $startFrom + $sharesCount - 1;
        $nextCounter = $endTo + 1;

        $nextSetting->update(['value' => (string) $nextCounter]);

        Setting::clearRuntimeCache();

        return [$startFrom, $endTo];
    }

    protected function dispatchNotification(
        ShareTransaction $transaction,
        string $eventType,
        ?string $reason = null,
        ?User $performedBy = null
    ): void {
        try {
            $this->notificationService->notifyShareEvent($transaction, $eventType, $reason, $performedBy);
        } catch (\Throwable $e) {
            Log::warning("Share notification dispatch error for {$transaction->transaction_number}: {$e->getMessage()}");
        }
    }

    /**
     * Send official share purchase invoice email after allotment approval.
     */
    protected function dispatchInvoiceEmail(ShareTransaction $transaction): void
    {
        try {
            $transaction->loadMissing(['shareAccount', 'agent', 'customer.agent', 'branch', 'approver']);

            $recipients = [];
            if ($transaction->holder_type === ShareAccount::HOLDER_AGENT) {
                if (! empty($transaction->agent?->email)) {
                    $recipients[] = trim((string) $transaction->agent->email);
                }
            } else {
                if (! empty($transaction->customer?->email)) {
                    $recipients[] = trim((string) $transaction->customer->email);
                }
                $introAgentEmail = $transaction->customer?->agent?->email ?? $transaction->shareAccount?->introducedByAgent?->email;
                if (! empty($introAgentEmail)) {
                    $recipients[] = trim((string) $introAgentEmail);
                }
            }

            $recipients = array_values(array_unique(array_filter($recipients)));
            if (empty($recipients)) {
                return;
            }

            $primary = array_shift($recipients);
            $mail = Mail::to($primary);
            if (! empty($recipients)) {
                $mail->cc($recipients);
            }

            $mail->send(new SharePurchaseInvoiceMail($transaction));
        } catch (\Throwable $e) {
            Log::warning("Share invoice email dispatch error for {$transaction->transaction_number}: {$e->getMessage()}");
        }
    }
}
