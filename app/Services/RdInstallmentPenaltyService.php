<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositInstallmentPenalty;
use App\Models\DepositPenaltyPolicy;
use App\Models\DepositScheme;
use App\Models\FinancialLedgerEntry;
use App\Models\User;
use App\Support\DecimalMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RdInstallmentPenaltyService
{
    public function __construct(
        protected NumberingService $numberingService
    ) {}

    /**
     * Determine whether a deposit belongs to the RD category eligible for late installment penalties.
     */
    public function isRdDeposit(Deposit $deposit): bool
    {
        $type = strtoupper(trim((string) ($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: '')));
        $freq = strtoupper(trim((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: '')));

        return $type === DepositScheme::TYPE_RD
            || $type === 'RECURRING'
            || ($type === '' && in_array($freq, [DepositScheme::FREQ_MONTHLY, DepositScheme::FREQ_WEEKLY], true));
    }

    /**
     * Resolve the active effective-date penalty policy for a deposit.
     */
    public function resolvePolicyForDeposit(Deposit $deposit, ?CarbonInterface $referenceDate = null): ?DepositPenaltyPolicy
    {
        if (! $this->isRdDeposit($deposit)) {
            return null;
        }

        $effectiveDate = $referenceDate
            ?? ($deposit->start_date ? Carbon::parse($deposit->start_date) : null)
            ?? ($deposit->deposit_date ? Carbon::parse($deposit->deposit_date) : Carbon::today());

        $policy = DepositPenaltyPolicy::resolveFor($effectiveDate, $deposit->deposit_scheme_id, DepositPenaltyPolicy::CATEGORY_RD);

        if ($policy === null) {
            // Fallback to earliest active RD policy for legacy accounts created before baseline date
            $policy = DepositPenaltyPolicy::query()
                ->active()
                ->whereNull('deposit_scheme_id')
                ->where('scheme_category', DepositPenaltyPolicy::CATEGORY_RD)
                ->orderBy('effective_from')
                ->orderByDesc('policy_version')
                ->first();
        }

        return $policy;
    }

    /**
     * Preview late-penalty eligibility & exact decimal penalty for a single RD installment without writing to DB.
     *
     * Boundary rule:
     * - Days 1–15 after due_date inclusive (asOfDate <= due_date + grace_period_days): penalty-free.
     * - Day 16+ after due_date (asOfDate > due_date + grace_period_days): one-time flat penalty on unpaid shortfall.
     *
     * @return array{
     *     applicable: bool,
     *     is_overdue: bool,
     *     in_grace_period: bool,
     *     grace_period_days: int,
     *     due_date: ?string,
     *     grace_end_date: ?string,
     *     as_of_date: string,
     *     days_overdue: int,
     *     shortfall_amount: string,
     *     penalty_percent: string,
     *     penalty_amount: string,
     *     policy_id: ?int,
     *     policy_version: ?int,
     *     existing_penalty_id: ?int,
     *     existing_status: ?string,
     *     outstanding_penalty: string
     * }
     */
    public function previewForCollection(DepositCollection $collection, ?CarbonInterface $asOfDate = null): array
    {
        $collection->loadMissing(['deposit.scheme']);
        $asOf = ($asOfDate ? Carbon::parse($asOfDate) : Carbon::today())->startOfDay();
        $deposit = $collection->deposit;

        $existing = DepositInstallmentPenalty::where('deposit_collection_id', $collection->id)
            ->whereNotNull('active_collection_key')
            ->first();

        $dueDate = $collection->due_date ? Carbon::parse($collection->due_date)->startOfDay() : null;
        $policy = $deposit ? $this->resolvePolicyForDeposit($deposit) : null;
        $graceDays = $policy !== null
            ? (int) $policy->grace_period_days
            : (int) ($deposit?->scheme?->grace_period_days ?: 15);
        // No active late fee rule means no new late fee.
        $penaltyPercent = $policy !== null
            ? DecimalMath::round((string) $policy->penalty_percent, 2)
            : '0.00';

        $shortfall = DecimalMath::maxZero(
            DecimalMath::sub((string) $collection->due_amount, (string) $collection->paid_amount, 2),
            2
        );

        if (! $deposit || ! $this->isRdDeposit($deposit) || $dueDate === null || $collection->isCancelled()) {
            return [
                'applicable' => false,
                'is_overdue' => false,
                'in_grace_period' => false,
                'grace_period_days' => $graceDays,
                'due_date' => $dueDate?->toDateString(),
                'grace_end_date' => $dueDate?->copy()->addDays($graceDays)->toDateString(),
                'as_of_date' => $asOf->toDateString(),
                'days_overdue' => 0,
                'shortfall_amount' => $shortfall,
                'penalty_percent' => $penaltyPercent,
                'penalty_amount' => '0.00',
                'policy_id' => $policy?->id,
                'policy_version' => $policy?->policy_version,
                'existing_penalty_id' => $existing?->id,
                'existing_status' => $existing?->status,
                'outstanding_penalty' => $existing ? $existing->outstanding_penalty : '0.00',
            ];
        }

        $graceEndDate = $dueDate->copy()->addDays($graceDays)->startOfDay();
        $daysOverdue = max(0, (int) $dueDate->diffInDays($asOf, false));

        // If already paid on or before grace period, no penalty applies.
        if ($collection->isPaid() && $existing === null) {
            $paidDate = $collection->collection_date ? Carbon::parse($collection->collection_date)->startOfDay() : $asOf;
            if ($paidDate->lte($graceEndDate)) {
                return [
                    'applicable' => false,
                    'is_overdue' => false,
                    'in_grace_period' => $paidDate->gt($dueDate),
                    'grace_period_days' => $graceDays,
                    'due_date' => $dueDate->toDateString(),
                    'grace_end_date' => $graceEndDate->toDateString(),
                    'as_of_date' => $asOf->toDateString(),
                    'days_overdue' => max(0, (int) $dueDate->diffInDays($paidDate, false)),
                    'shortfall_amount' => '0.00',
                    'penalty_percent' => $penaltyPercent,
                    'penalty_amount' => '0.00',
                    'policy_id' => $policy?->id,
                    'policy_version' => $policy?->policy_version,
                    'existing_penalty_id' => null,
                    'existing_status' => null,
                    'outstanding_penalty' => '0.00',
                ];
            }
        }

        if ($existing !== null) {
            return [
                'applicable' => true,
                'is_overdue' => true,
                'in_grace_period' => false,
                'grace_period_days' => $graceDays,
                'due_date' => $dueDate->toDateString(),
                'grace_end_date' => $graceEndDate->toDateString(),
                'as_of_date' => $asOf->toDateString(),
                'days_overdue' => max($daysOverdue, (int) $existing->days_overdue),
                'shortfall_amount' => (string) $existing->base_shortfall_amount,
                'penalty_percent' => DecimalMath::round((string) $existing->penalty_percent, 2),
                'penalty_amount' => DecimalMath::round((string) $existing->penalty_amount, 2),
                'policy_id' => $existing->policy_id,
                'policy_version' => $existing->policy_version,
                'existing_penalty_id' => $existing->id,
                'existing_status' => $existing->status,
                'outstanding_penalty' => $existing->outstanding_penalty,
            ];
        }

        $hasUnpaidShortfall = DecimalMath::compare($shortfall, '0.00', 2) === 1;
        $isOverdue = $hasUnpaidShortfall && $asOf->gt($dueDate);
        $inGracePeriod = $hasUnpaidShortfall && $asOf->gt($dueDate) && $asOf->lte($graceEndDate);
        $pastGrace = $hasUnpaidShortfall && $asOf->gt($graceEndDate);

        $baseAmount = ($policy && $policy->calculation_base === DepositPenaltyPolicy::BASE_INSTALLMENT_DUE)
            ? DecimalMath::round((string) $collection->due_amount, 2)
            : $shortfall;

        $penaltyAmount = $pastGrace
            ? DecimalMath::percent($baseAmount, $penaltyPercent, 2)
            : '0.00';

        return [
            'applicable' => $pastGrace && DecimalMath::compare($penaltyAmount, '0.00', 2) === 1,
            'is_overdue' => $isOverdue,
            'in_grace_period' => $inGracePeriod,
            'grace_period_days' => $graceDays,
            'due_date' => $dueDate->toDateString(),
            'grace_end_date' => $graceEndDate->toDateString(),
            'as_of_date' => $asOf->toDateString(),
            'days_overdue' => $daysOverdue,
            'shortfall_amount' => $shortfall,
            'penalty_percent' => $penaltyPercent,
            'penalty_amount' => $penaltyAmount,
            'policy_id' => $policy?->id,
            'policy_version' => $policy?->policy_version,
            'existing_penalty_id' => null,
            'existing_status' => null,
            'outstanding_penalty' => $penaltyAmount,
        ];
    }

    /**
     * Idempotently assess and persist a one-time late penalty for a single overdue RD installment.
     * Protected by DB transaction, row lock, and unique `active_collection_key`.
     */
    public function assessForCollection(
        DepositCollection $collection,
        ?CarbonInterface $asOfDate = null,
        ?User $actor = null
    ): ?DepositInstallmentPenalty {
        $asOf = ($asOfDate ? Carbon::parse($asOfDate) : Carbon::today())->startOfDay();
        $actor = $actor ?? auth()->user();

        return DB::transaction(function () use ($collection, $asOf, $actor): ?DepositInstallmentPenalty {
            $lockedCollection = DepositCollection::with(['deposit.scheme'])
                ->whereKey($collection->id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeKey = DepositInstallmentPenalty::activeKeyForCollection($lockedCollection->id);
            $existing = DepositInstallmentPenalty::where('active_collection_key', $activeKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $preview = $this->previewForCollection($lockedCollection, $asOf);
            if (! $preview['applicable']) {
                return null;
            }

            $deposit = $lockedCollection->deposit;
            $penaltyNumber = $this->numberingService->generateNext('installment_penalty');

            try {
                $penalty = DepositInstallmentPenalty::create([
                    'penalty_number' => $penaltyNumber,
                    'deposit_id' => $deposit->id,
                    'deposit_collection_id' => $lockedCollection->id,
                    'customer_id' => $lockedCollection->customer_id ?? $deposit->customer_id,
                    'branch_id' => $lockedCollection->branch_id ?? $deposit->branch_id,
                    'policy_id' => $preview['policy_id'],
                    'policy_version' => $preview['policy_version'],
                    'installment_number' => $lockedCollection->installment_number,
                    'due_date' => $preview['due_date'],
                    'grace_end_date' => $preview['grace_end_date'],
                    'assessed_date' => $asOf->toDateString(),
                    'days_overdue' => $preview['days_overdue'],
                    'base_shortfall_amount' => $preview['shortfall_amount'],
                    'penalty_percent' => $preview['penalty_percent'],
                    'penalty_amount' => $preview['penalty_amount'],
                    'paid_penalty_amount' => '0.00',
                    'waived_amount' => '0.00',
                    'status' => DepositInstallmentPenalty::STATUS_ASSESSED,
                    'active_collection_key' => $activeKey,
                    'created_by' => $actor?->id,
                ]);
            } catch (QueryException $e) {
                $duplicate = DepositInstallmentPenalty::where('active_collection_key', $activeKey)->first();
                if ($duplicate !== null) {
                    return $duplicate;
                }
                throw $e;
            }

            // Mirror penalty metadata onto the installment row & mark OVERDUE if still DUE
            $collectionUpdates = [
                'penalty_amount' => $preview['penalty_amount'],
                'penalty_status' => DepositInstallmentPenalty::STATUS_ASSESSED,
            ];
            if ($lockedCollection->isDue()) {
                $collectionUpdates['status'] = DepositCollection::STATUS_OVERDUE;
            }
            $lockedCollection->update($collectionUpdates);

            AuditLog::record(
                event: 'rd_installment_penalty_assessed',
                description: "Assessed {$preview['penalty_percent']}% late penalty [{$penalty->penalty_number}] of ₹{$preview['penalty_amount']} on RD Deposit [{$deposit->deposit_number}] Installment #{$lockedCollection->installment_number} ({$preview['days_overdue']} days overdue; grace ended {$preview['grace_end_date']}).",
                auditable: $penalty,
                newValues: $penalty->only([
                    'penalty_number', 'deposit_id', 'deposit_collection_id', 'installment_number',
                    'days_overdue', 'base_shortfall_amount', 'penalty_percent', 'penalty_amount', 'status',
                ]),
                amount: (float) $preview['penalty_amount'],
                branchId: $penalty->branch_id,
                user: $actor
            );

            return $penalty;
        });
    }

    /**
     * Assess all overdue unpaid/partial installments for a specific RD deposit.
     *
     * @return Collection<int, DepositInstallmentPenalty>
     */
    public function assessOverdueForDeposit(
        Deposit $deposit,
        ?CarbonInterface $asOfDate = null,
        ?User $actor = null
    ): Collection {
        if (! $this->isRdDeposit($deposit) || ! $deposit->isActive()) {
            return collect();
        }

        $asOf = ($asOfDate ? Carbon::parse($asOfDate) : Carbon::today())->startOfDay();

        $collections = DepositCollection::where('deposit_id', $deposit->id)
            ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
            ->whereDate('due_date', '<', $asOf->toDateString())
            ->orderBy('installment_number')
            ->get();

        $assessed = collect();
        foreach ($collections as $collection) {
            $penalty = $this->assessForCollection($collection, $asOf, $actor);
            if ($penalty !== null) {
                $assessed->push($penalty);
            }
        }

        return $assessed;
    }

    /**
     * Assess all overdue RD installments across all active RD deposits (used by scheduled command).
     *
     * @return array{deposits_scanned: int, penalties_assessed: int, total_amount: string}
     */
    public function assessAllOverdueRdInstallments(?CarbonInterface $asOfDate = null, ?User $actor = null): array
    {
        $asOf = ($asOfDate ? Carbon::parse($asOfDate) : Carbon::today())->startOfDay();
        $depositsScanned = 0;
        $penaltiesAssessed = 0;
        $totalAmount = '0.00';

        Deposit::with('scheme')
            ->where('status', Deposit::STATUS_ACTIVE)
            ->where(function ($q): void {
                $q->where('deposit_type', DepositScheme::TYPE_RD)
                    ->orWhereHas('scheme', fn ($sq) => $sq->where('scheme_type', DepositScheme::TYPE_RD));
            })
            ->chunkById(100, function (Collection $deposits) use ($asOf, $actor, &$depositsScanned, &$penaltiesAssessed, &$totalAmount): void {
                foreach ($deposits as $deposit) {
                    $depositsScanned++;
                    $createdOrExisting = $this->assessOverdueForDeposit($deposit, $asOf, $actor);
                    foreach ($createdOrExisting as $penalty) {
                        if ($penalty->wasRecentlyCreated) {
                            $penaltiesAssessed++;
                            $totalAmount = DecimalMath::add($totalAmount, (string) $penalty->penalty_amount, 2);
                        }
                    }
                }
            });

        return [
            'deposits_scanned' => $depositsScanned,
            'penalties_assessed' => $penaltiesAssessed,
            'total_amount' => DecimalMath::round($totalAmount, 2),
        ];
    }

    /**
     * Record payment of an assessed RD installment penalty and post `LATE_PENALTY_INCOME` to the sub-ledger.
     */
    public function recordPenaltyPayment(
        DepositInstallmentPenalty $penalty,
        int|float|string $amount,
        User $actor,
        ?string $paymentReference = null,
        ?string $voucherNumber = null,
        ?CarbonInterface $paymentDate = null,
        bool $postLedger = true
    ): DepositInstallmentPenalty {
        $payAmount = DecimalMath::round($amount, 2);
        if (DecimalMath::compare($payAmount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'penalty_payment' => 'Penalty payment amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($penalty, $payAmount, $actor, $paymentReference, $voucherNumber, $paymentDate, $postLedger): DepositInstallmentPenalty {
            $locked = DepositInstallmentPenalty::whereKey($penalty->id)->lockForUpdate()->firstOrFail();
            $outstanding = $locked->outstanding_penalty;

            if (DecimalMath::compare($outstanding, '0.00', 2) <= 0) {
                return $locked;
            }

            $applied = DecimalMath::compare($payAmount, $outstanding, 2) === 1 ? $outstanding : $payAmount;
            $newPaid = DecimalMath::add((string) $locked->paid_penalty_amount, $applied, 2);
            $newSettled = DecimalMath::add($newPaid, (string) $locked->waived_amount, 2);
            $isFullySettled = DecimalMath::compare($newSettled, (string) $locked->penalty_amount, 2) >= 0;

            $newStatus = $isFullySettled
                ? DepositInstallmentPenalty::STATUS_PAID
                : DepositInstallmentPenalty::STATUS_PARTIALLY_PAID;

            $locked->update([
                'paid_penalty_amount' => $newPaid,
                'status' => $newStatus,
                'paid_at' => $isFullySettled ? now() : $locked->paid_at,
                'payment_reference' => $paymentReference ?: $locked->payment_reference,
            ]);

            DepositCollection::whereKey($locked->deposit_collection_id)->update([
                'penalty_paid_amount' => $newPaid,
                'penalty_status' => $newStatus,
            ]);

            if ($postLedger) {
                $resolvedVoucher = $voucherNumber ?: $locked->penalty_number;
                $entryDate = ($paymentDate ? Carbon::parse($paymentDate) : Carbon::today())->toDateString();

                FinancialLedgerEntry::create([
                    'entry_number' => $this->numberingService->generateNext('ledger_entry'),
                    'voucher_number' => $resolvedVoucher,
                    'branch_id' => $locked->branch_id,
                    'deposit_id' => $locked->deposit_id,
                    'deposit_collection_id' => $locked->deposit_collection_id,
                    'customer_id' => $locked->customer_id,
                    'entry_date' => $entryDate,
                    'account_head' => FinancialLedgerEntry::HEAD_LATE_PENALTY_INCOME,
                    'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                    'amount' => $applied,
                    'narration' => "RD late installment penalty collected [{$locked->penalty_number}] for installment #{$locked->installment_number}.",
                    'idempotency_key' => $this->paymentLedgerKey($locked->id, $newPaid),
                    'metadata' => [
                        'penalty_id' => $locked->id,
                        'penalty_number' => $locked->penalty_number,
                        'payment_reference' => $paymentReference,
                    ],
                    'created_by' => $actor->id,
                ]);
            }

            AuditLog::record(
                event: 'rd_installment_penalty_paid',
                description: "Collected ₹{$applied} towards RD penalty [{$locked->penalty_number}] (Status: {$newStatus}).",
                auditable: $locked,
                newValues: [
                    'paid_penalty_amount' => $newPaid,
                    'status' => $newStatus,
                    'payment_reference' => $paymentReference,
                ],
                amount: (float) $applied,
                branchId: $locked->branch_id,
                user: $actor
            );

            return $locked->fresh();
        });
    }

    /**
     * Undo a late fee payment when the collection that carried it is reversed.
     */
    public function reversePenaltyPayment(int $depositCollectionId, string $amount, User $actor, string $reason): void
    {
        DB::transaction(function () use ($depositCollectionId, $amount, $actor, $reason): void {
            $locked = DepositInstallmentPenalty::where('active_collection_key', DepositInstallmentPenalty::activeKeyForCollection($depositCollectionId))
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return;
            }

            $paid = (string) $locked->paid_penalty_amount;
            $reversed = DecimalMath::compare($amount, $paid, 2) === 1 ? $paid : DecimalMath::round($amount, 2);
            if (DecimalMath::compare($reversed, '0.00', 2) <= 0) {
                return;
            }

            $newPaid = DecimalMath::sub($paid, $reversed, 2);
            $settled = DecimalMath::add($newPaid, (string) $locked->waived_amount, 2);
            $newStatus = DecimalMath::compare($settled, '0.00', 2) === 1
                ? DepositInstallmentPenalty::STATUS_PARTIALLY_PAID
                : DepositInstallmentPenalty::STATUS_ASSESSED;

            $locked->update([
                'paid_penalty_amount' => $newPaid,
                'status' => $newStatus,
                'paid_at' => null,
            ]);

            DepositCollection::withTrashed()->whereKey($depositCollectionId)->update([
                'penalty_paid_amount' => $newPaid,
                'penalty_status' => $newStatus,
            ]);

            FinancialLedgerEntry::create([
                'entry_number' => $this->numberingService->generateNext('ledger_entry'),
                'voucher_number' => $locked->penalty_number,
                'branch_id' => $locked->branch_id,
                'deposit_id' => $locked->deposit_id,
                'deposit_collection_id' => $depositCollectionId,
                'customer_id' => $locked->customer_id,
                'entry_date' => Carbon::today()->toDateString(),
                'account_head' => FinancialLedgerEntry::HEAD_LATE_PENALTY_INCOME,
                'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                'amount' => $reversed,
                'narration' => "Reversed RD late fee collection [{$locked->penalty_number}]. {$reason}",
                'idempotency_key' => "PEN-REV-{$locked->id}-".($this->reversalCount($locked->id) + 1),
                'created_by' => $actor->id,
            ]);

            AuditLog::record(
                event: 'rd_installment_penalty_payment_reversed',
                description: "Reversed ₹{$reversed} of RD penalty [{$locked->penalty_number}]. {$reason}",
                auditable: $locked,
                newValues: ['paid_penalty_amount' => $newPaid, 'status' => $newStatus],
                amount: (float) $reversed,
                branchId: $locked->branch_id,
                user: $actor
            );
        });
    }

    private function reversalCount(int $penaltyId): int
    {
        return FinancialLedgerEntry::where('idempotency_key', 'like', "PEN-REV-{$penaltyId}-%")->count();
    }

    /**
     * The same amount can be collected again after a reversal, so the key carries the reversal count.
     */
    private function paymentLedgerKey(int $penaltyId, string $newPaid): string
    {
        $key = "PEN-PAY-{$penaltyId}-".str_replace('.', '', $newPaid);
        $reversals = $this->reversalCount($penaltyId);

        return $reversals > 0 ? "{$key}-R{$reversals}" : $key;
    }

    /**
     * Audited manager waiver of an RD installment penalty (full or partial).
     */
    public function waivePenalty(
        DepositInstallmentPenalty $penalty,
        User $manager,
        string $reason,
        int|float|string|null $waiveAmount = null
    ): DepositInstallmentPenalty {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'waiver_reason' => 'A waiver reason is mandatory for audit compliance.',
            ]);
        }

        if (! ($manager->isSuperAdmin() || $manager->isBranchAdmin())) {
            throw ValidationException::withMessages([
                'authorization' => 'Only Branch Administrators or Super Administrators can waive installment penalties.',
            ]);
        }

        return DB::transaction(function () use ($penalty, $manager, $cleanReason, $waiveAmount): DepositInstallmentPenalty {
            $locked = DepositInstallmentPenalty::whereKey($penalty->id)->lockForUpdate()->firstOrFail();

            if (! $manager->isSuperAdmin() && $locked->branch_id !== null && (int) $locked->branch_id !== (int) $manager->branch_id) {
                throw ValidationException::withMessages([
                    'authorization' => 'Cross-branch penalty waiver is forbidden.',
                ]);
            }

            if (! $locked->isWaivable()) {
                throw ValidationException::withMessages([
                    'status' => "Penalty [{$locked->penalty_number}] in status '{$locked->status}' cannot be waived.",
                ]);
            }

            $outstanding = $locked->outstanding_penalty;
            $toWaive = $waiveAmount !== null && $waiveAmount !== ''
                ? DecimalMath::round($waiveAmount, 2)
                : $outstanding;

            if (DecimalMath::compare($toWaive, '0.00', 2) <= 0 || DecimalMath::compare($toWaive, $outstanding, 2) === 1) {
                throw ValidationException::withMessages([
                    'waive_amount' => "Waiver amount must be between ₹0.01 and outstanding penalty ₹{$outstanding}.",
                ]);
            }

            $newWaived = DecimalMath::add((string) $locked->waived_amount, $toWaive, 2);
            $newSettled = DecimalMath::add((string) $locked->paid_penalty_amount, $newWaived, 2);
            $isFullyWaived = DecimalMath::compare($newSettled, (string) $locked->penalty_amount, 2) >= 0;

            $newStatus = $isFullyWaived
                ? (DecimalMath::compare((string) $locked->paid_penalty_amount, '0.00', 2) === 1
                    ? DepositInstallmentPenalty::STATUS_PAID
                    : DepositInstallmentPenalty::STATUS_WAIVED)
                : DepositInstallmentPenalty::STATUS_PARTIALLY_PAID;

            $oldValues = $locked->only(['waived_amount', 'status']);

            $locked->update([
                'waived_amount' => $newWaived,
                'status' => $newStatus,
                'waived_by' => $manager->id,
                'waived_at' => now(),
                'waiver_reason' => $cleanReason,
            ]);

            DepositCollection::whereKey($locked->deposit_collection_id)->update([
                'penalty_waived_amount' => $newWaived,
                'penalty_status' => $newStatus,
            ]);

            FinancialLedgerEntry::create([
                'entry_number' => $this->numberingService->generateNext('ledger_entry'),
                'voucher_number' => $locked->penalty_number,
                'branch_id' => $locked->branch_id,
                'deposit_id' => $locked->deposit_id,
                'deposit_collection_id' => $locked->deposit_collection_id,
                'customer_id' => $locked->customer_id,
                'entry_date' => Carbon::today()->toDateString(),
                'account_head' => FinancialLedgerEntry::HEAD_PENALTY_WAIVER,
                'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                'amount' => $toWaive,
                'narration' => "RD installment penalty waiver [{$locked->penalty_number}] by {$manager->name}: {$cleanReason}",
                'idempotency_key' => "PEN-WAIVE-{$locked->id}-".str_replace('.', '', $newWaived),
                'metadata' => [
                    'penalty_id' => $locked->id,
                    'waived_by' => $manager->id,
                    'waiver_reason' => $cleanReason,
                ],
                'created_by' => $manager->id,
            ]);

            AuditLog::record(
                event: 'rd_installment_penalty_waived',
                description: "Manager {$manager->name} waived ₹{$toWaive} on RD penalty [{$locked->penalty_number}]. Reason: {$cleanReason}",
                auditable: $locked,
                oldValues: $oldValues,
                newValues: [
                    'waived_amount' => $newWaived,
                    'status' => $newStatus,
                    'waived_by' => $manager->id,
                    'waiver_reason' => $cleanReason,
                ],
                amount: (float) $toWaive,
                branchId: $locked->branch_id,
                user: $manager
            );

            return $locked->fresh();
        });
    }

    /**
     * Sum total unpaid/unwaived penalty amount across all active penalties for a deposit.
     */
    public function getOutstandingPenaltyTotalForDeposit(Deposit $deposit): string
    {
        $penalties = DepositInstallmentPenalty::where('deposit_id', $deposit->id)
            ->whereIn('status', [
                DepositInstallmentPenalty::STATUS_ASSESSED,
                DepositInstallmentPenalty::STATUS_PARTIALLY_PAID,
            ])
            ->get();

        $total = '0.00';
        foreach ($penalties as $penalty) {
            $total = DecimalMath::add($total, $penalty->outstanding_penalty, 2);
        }

        return DecimalMath::round($total, 2);
    }
}
