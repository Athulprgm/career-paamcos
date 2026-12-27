<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositInstallmentPenalty;
use App\Models\DepositPreclosurePolicy;
use App\Models\DepositScheme;
use App\Models\DepositSettlement;
use App\Models\FinancialLedgerEntry;
use App\Models\MailDeliveryLog;
use App\Models\PigmiCustomerAccount;
use App\Models\User;
use App\Support\DecimalMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DepositSettlementService
{
    public function __construct(
        protected NumberingService $numberingService,
        protected CommissionService $commissionService,
        protected RdInstallmentPenaltyService $penaltyService
    ) {}

    /**
     * Resolve canonical category (FD | RD | DD) for a deposit.
     */
    public function resolveCategory(Deposit $deposit): string
    {
        $deposit->loadMissing('scheme');
        $type = strtoupper(trim((string) ($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: 'FD')));
        $freq = strtoupper(trim((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: 'ONE_TIME')));

        if ($type === DepositScheme::TYPE_DD || $type === 'DAILY' || $type === 'PIGMY' || $freq === DepositScheme::FREQ_DAILY) {
            return DepositPreclosurePolicy::CATEGORY_DD;
        }

        if ($type === DepositScheme::TYPE_RD || $type === 'RECURRING' || in_array($freq, [DepositScheme::FREQ_MONTHLY, DepositScheme::FREQ_WEEKLY], true)) {
            return DepositPreclosurePolicy::CATEGORY_RD;
        }

        return DepositPreclosurePolicy::CATEGORY_FD;
    }

    /**
     * Resolve effective-date-based pre-closure policy for a deposit using its contractual start date
     * (preserves historical terms for existing deposits when new policy versions are introduced).
     */
    public function resolvePolicy(Deposit $deposit): ?DepositPreclosurePolicy
    {
        $category = $this->resolveCategory($deposit);
        $tenureYears = $deposit->getTenureInYears();
        if ($tenureYears < 1) {
            return null;
        }

        $effectiveDate = $deposit->start_date ?? $deposit->deposit_date ?? $deposit->created_at ?? Carbon::today();
        $policy = DepositPreclosurePolicy::resolveFor(
            schemeCategory: $category,
            tenureYears: $tenureYears,
            effectiveDate: $effectiveDate,
            depositSchemeId: $deposit->deposit_scheme_id ? (int) $deposit->deposit_scheme_id : null
        );

        if ($policy === null) {
            $policy = DepositPreclosurePolicy::query()
                ->active()
                ->whereNull('deposit_scheme_id')
                ->where('scheme_category', $category)
                ->where('tenure_years', $tenureYears)
                ->orderBy('effective_from')
                ->orderByDesc('policy_version')
                ->first();
        }

        return $policy;
    }

    /**
     * Compute a complete, non-mutating settlement preview using exact BCMath arithmetic.
     *
     * @return array{
     *     is_premature: bool,
     *     allowed: bool,
     *     settlement_type: string,
     *     category: string,
     *     tenure_years: int,
     *     start_date: string,
     *     closure_date: string,
     *     maturity_date: ?string,
     *     eligibility_date: ?string,
     *     holding_period_months: int,
     *     elapsed_days: int,
     *     elapsed_months: int,
     *     policy_id: ?int,
     *     policy_key: ?string,
     *     policy_version: ?int,
     *     policy_snapshot: ?array<string, mixed>,
     *     penalty_percent: float,
     *     penalty_amount: float,
     *     deduction_percent: string,
     *     deduction_amount: string,
     *     principal_amount: float,
     *     principal_decimal: string,
     *     accrued_interest: float,
     *     gross_interest_decimal: string,
     *     unpaid_penalty_deduction: string,
     *     already_paid_returns_deduction: string,
     *     payout_amount: float,
     *     net_payout_decimal: string,
     *     effective_rate: float,
     *     effective_rate_decimal: string,
     *     commission_impact: array{unpaid_count: int, unpaid_amount: string, paid_clawback_count: int, paid_clawback_amount: string},
     *     calculation_breakdown: array<string, mixed>,
     *     reason: ?string
     * }
     */
    public function previewSettlement(Deposit $deposit, ?CarbonInterface $closureDate = null): array
    {
        $deposit->loadMissing(['scheme.mrpConfiguration', 'collections', 'pigmiAccount']);

        $closure = ($closureDate ? Carbon::parse($closureDate) : Carbon::today())->startOfDay();
        $startDate = Carbon::parse($deposit->start_date ?? $deposit->deposit_date ?? $deposit->created_at ?? Carbon::today())->startOfDay();
        $maturityDate = $deposit->maturity_date ? Carbon::parse($deposit->maturity_date)->startOfDay() : null;
        $scheme = $deposit->scheme;
        $category = $this->resolveCategory($deposit);
        $tenureYears = $deposit->getTenureInYears();
        $policy = $this->resolvePolicy($deposit);

        $elapsedDays = max(0, (int) $startDate->diffInDays($closure, false));
        $elapsedMonths = max(0, (int) $startDate->diffInMonths($closure, false));
        $holdingMonths = $policy ? (int) $policy->holding_period_months : (int) ($scheme?->lock_in_months ?? 0);
        $eligibilityDate = $holdingMonths > 0
            ? $startDate->copy()->addMonthsNoOverflow($holdingMonths)->startOfDay()
            : null;

        $commissionImpact = $this->calculateCommissionImpact($deposit);
        $unpaidPenaltyTotal = $category === DepositPreclosurePolicy::CATEGORY_RD
            ? $this->penaltyService->getOutstandingPenaltyTotalForDeposit($deposit)
            : '0.00';

        $isPremature = ! $deposit->isMatured() && $maturityDate !== null && $closure->lt($maturityDate);

        // ── 1. Matured Settlement ─────────────────────────────────────────────
        if (! $isPremature) {
            [$principalDec, $fundedCount, $collectionSource] = $this->resolveCollectedPrincipal($deposit, $category, forMaturity: true);
            $maturityDec = DecimalMath::round((string) ($deposit->maturity_amount ?? $principalDec), 2);
            $interestDec = $this->calculateMaturityInterest($deposit, $category, $principalDec, $collectionSource, $maturityDec);
            $alreadyPaidReturns = $deposit->isMrp()
                ? DecimalMath::round(DecimalMath::mul((string) $deposit->getMonthlyReturnAmount(), (string) max(0, $deposit->getTenureInMonths())), 2)
                : '0.00';
            $netPayout = DecimalMath::maxZero(
                DecimalMath::sub(
                    DecimalMath::sub(DecimalMath::add($principalDec, $interestDec, 2), $alreadyPaidReturns, 2),
                    $unpaidPenaltyTotal,
                    2
                ),
                2
            );

            return [
                'is_premature' => false,
                'allowed' => true,
                'settlement_type' => DepositSettlement::TYPE_MATURITY,
                'category' => $category,
                'tenure_years' => $tenureYears,
                'start_date' => $startDate->toDateString(),
                'closure_date' => $closure->toDateString(),
                'maturity_date' => $maturityDate?->toDateString(),
                'eligibility_date' => $eligibilityDate?->toDateString(),
                'holding_period_months' => $holdingMonths,
                'elapsed_days' => $elapsedDays,
                'elapsed_months' => $elapsedMonths,
                'policy_id' => $policy?->id,
                'policy_key' => $policy?->policy_key,
                'policy_version' => $policy?->policy_version,
                'policy_snapshot' => $policy?->toSnapshot(),
                'penalty_percent' => 0.00,
                'penalty_amount' => 0.00,
                'deduction_percent' => '0.00',
                'deduction_amount' => '0.00',
                'principal_amount' => (float) $principalDec,
                'principal_decimal' => $principalDec,
                'accrued_interest' => (float) $interestDec,
                'gross_interest_decimal' => $interestDec,
                'unpaid_penalty_deduction' => $unpaidPenaltyTotal,
                'already_paid_returns_deduction' => $alreadyPaidReturns,
                'payout_amount' => (float) $netPayout,
                'net_payout_decimal' => $netPayout,
                'effective_rate' => (float) ($deposit->interest_rate ?? 0),
                'effective_rate_decimal' => DecimalMath::round((string) ($deposit->interest_rate ?? 0), 2),
                'commission_impact' => [
                    'unpaid_count' => 0,
                    'unpaid_amount' => '0.00',
                    'paid_clawback_count' => 0,
                    'paid_clawback_amount' => '0.00',
                ],
                'calculation_breakdown' => [
                    'method' => 'CONTRACTUAL_MATURITY',
                    'principal_source' => $collectionSource,
                    'funded_installments' => $fundedCount,
                    'contractual_rate' => DecimalMath::round((string) ($deposit->interest_rate ?? 0), 2),
                ],
                'reason' => null,
            ];
        }

        // ── 2. Scheme-level Premature Withdrawal Block (e.g. KSP / locked schemes) ──
        if (($scheme && $scheme->allow_premature_withdrawal === false)
            || ($deposit->isKsp() && strcasecmp((string) ($scheme?->getKspConfig()['premature_withdrawal'] ?? ''), 'Not Allowed') === 0)
        ) {
            return $this->blockedPreview(
                deposit: $deposit,
                category: $category,
                tenureYears: $tenureYears,
                startDate: $startDate,
                closure: $closure,
                maturityDate: $maturityDate,
                eligibilityDate: $eligibilityDate,
                holdingMonths: $holdingMonths,
                elapsedDays: $elapsedDays,
                elapsedMonths: $elapsedMonths,
                policy: $policy,
                commissionImpact: $commissionImpact,
                reason: 'Premature withdrawal is not allowed for this scheme.'
            );
        }

        // ── 3. Hard Regulatory Lock-in Check on Scheme (`lock_in_months > 0`) ──
        $hardLockInMonths = (int) ($scheme?->lock_in_months ?? 0);
        if ($hardLockInMonths > 0) {
            $lockInEndDate = $startDate->copy()->addMonthsNoOverflow($hardLockInMonths)->startOfDay();
            if ($closure->lt($lockInEndDate)) {
                return $this->blockedPreview(
                    deposit: $deposit,
                    category: $category,
                    tenureYears: $tenureYears,
                    startDate: $startDate,
                    closure: $closure,
                    maturityDate: $maturityDate,
                    eligibilityDate: $lockInEndDate,
                    holdingMonths: $hardLockInMonths,
                    elapsedDays: $elapsedDays,
                    elapsedMonths: $elapsedMonths,
                    policy: $policy,
                    commissionImpact: $commissionImpact,
                    reason: "Deposit cannot be closed before lock-in period of {$hardLockInMonths} month(s) expires on {$lockInEndDate->format('Y-m-d')}."
                );
            }
        }

        [$principalDec, $fundedCount, $collectionSource, $fundedInstallments] = $this->resolveCollectedPrincipal($deposit, $category, forMaturity: false);

        $alreadyPaidReturns = '0.00';
        if ($deposit->isMrp()) {
            $alreadyPaidReturns = DecimalMath::round(
                DecimalMath::mul((string) $deposit->getMonthlyReturnAmount(), (string) max(0, $elapsedMonths)),
                2
            );
        }

        // ── 4. Versioned Pre-Closure Policy Calculation ──────────────────────
        if ($policy !== null) {
            $beforeEligibility = $eligibilityDate !== null && $closure->lt($eligibilityDate);

            if ($beforeEligibility) {
                if (! $policy->allow_before_holding_period) {
                    return $this->blockedPreview(
                        deposit: $deposit,
                        category: $category,
                        tenureYears: $tenureYears,
                        startDate: $startDate,
                        closure: $closure,
                        maturityDate: $maturityDate,
                        eligibilityDate: $eligibilityDate,
                        holdingMonths: $holdingMonths,
                        elapsedDays: $elapsedDays,
                        elapsedMonths: $elapsedMonths,
                        policy: $policy,
                        commissionImpact: $commissionImpact,
                        reason: "Premature closure before holding period of {$holdingMonths} month(s) ({$eligibilityDate->format('Y-m-d')}) is not permitted under policy {$policy->policy_key} v{$policy->policy_version}."
                    );
                }

                $deductionPercent = DecimalMath::round((string) $policy->pre_eligibility_deduction_percent, 2);
                $deductionAmount = DecimalMath::percent($principalDec, $deductionPercent, 2);
                $grossInterest = '0.00';
                $effectiveRate = '0.00';

                $netPayout = DecimalMath::maxZero(
                    DecimalMath::sub(
                        DecimalMath::sub(
                            DecimalMath::sub($principalDec, $deductionAmount, 2),
                            $alreadyPaidReturns,
                            2
                        ),
                        $unpaidPenaltyTotal,
                        2
                    ),
                    2
                );

                return [
                    'is_premature' => true,
                    'allowed' => true,
                    'settlement_type' => DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY,
                    'category' => $category,
                    'tenure_years' => $tenureYears,
                    'start_date' => $startDate->toDateString(),
                    'closure_date' => $closure->toDateString(),
                    'maturity_date' => $maturityDate?->toDateString(),
                    'eligibility_date' => $eligibilityDate?->toDateString(),
                    'holding_period_months' => $holdingMonths,
                    'elapsed_days' => $elapsedDays,
                    'elapsed_months' => $elapsedMonths,
                    'policy_id' => $policy->id,
                    'policy_key' => $policy->policy_key,
                    'policy_version' => $policy->policy_version,
                    'policy_snapshot' => $policy->toSnapshot(),
                    'penalty_percent' => (float) $deductionPercent,
                    'penalty_amount' => (float) $deductionAmount,
                    'deduction_percent' => $deductionPercent,
                    'deduction_amount' => $deductionAmount,
                    'principal_amount' => (float) $principalDec,
                    'principal_decimal' => $principalDec,
                    'accrued_interest' => 0.00,
                    'gross_interest_decimal' => $grossInterest,
                    'unpaid_penalty_deduction' => $unpaidPenaltyTotal,
                    'already_paid_returns_deduction' => $alreadyPaidReturns,
                    'payout_amount' => (float) $netPayout,
                    'net_payout_decimal' => $netPayout,
                    'effective_rate' => 0.00,
                    'effective_rate_decimal' => $effectiveRate,
                    'commission_impact' => $commissionImpact,
                    'calculation_breakdown' => [
                        'method' => 'PRE_ELIGIBILITY_PRINCIPAL_DEDUCTION',
                        'principal_source' => $collectionSource,
                        'funded_installments' => $fundedCount,
                        'formula' => "Principal (₹{$principalDec}) - {$deductionPercent}% deduction (₹{$deductionAmount})",
                    ],
                    'reason' => null,
                ];
            }

            // Eligible Premature Closure (closure_date >= eligibility_date && < maturity_date)
            $effectiveRate = $policy->eligible_payout_mode === DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY
                ? '0.00'
                : DecimalMath::round((string) $policy->eligible_interest_rate, 2);

            [$grossInterest, $formulaDesc] = $this->calculateEligiblePrematureInterest(
                deposit: $deposit,
                policy: $policy,
                category: $category,
                principalDec: $principalDec,
                effectiveRate: $effectiveRate,
                elapsedDays: max(1, $elapsedDays),
                fundedInstallments: $fundedInstallments
            );

            $netPayout = DecimalMath::maxZero(
                DecimalMath::sub(
                    DecimalMath::sub(
                        DecimalMath::add($principalDec, $grossInterest, 2),
                        $alreadyPaidReturns,
                        2
                    ),
                    $unpaidPenaltyTotal,
                    2
                ),
                2
            );

            return [
                'is_premature' => true,
                'allowed' => true,
                'settlement_type' => DepositSettlement::TYPE_PREMATURE_ELIGIBLE,
                'category' => $category,
                'tenure_years' => $tenureYears,
                'start_date' => $startDate->toDateString(),
                'closure_date' => $closure->toDateString(),
                'maturity_date' => $maturityDate?->toDateString(),
                'eligibility_date' => $eligibilityDate?->toDateString(),
                'holding_period_months' => $holdingMonths,
                'elapsed_days' => $elapsedDays,
                'elapsed_months' => $elapsedMonths,
                'policy_id' => $policy->id,
                'policy_key' => $policy->policy_key,
                'policy_version' => $policy->policy_version,
                'policy_snapshot' => $policy->toSnapshot(),
                'penalty_percent' => 0.00,
                'penalty_amount' => 0.00,
                'deduction_percent' => '0.00',
                'deduction_amount' => '0.00',
                'principal_amount' => (float) $principalDec,
                'principal_decimal' => $principalDec,
                'accrued_interest' => (float) $grossInterest,
                'gross_interest_decimal' => $grossInterest,
                'unpaid_penalty_deduction' => $unpaidPenaltyTotal,
                'already_paid_returns_deduction' => $alreadyPaidReturns,
                'payout_amount' => (float) $netPayout,
                'net_payout_decimal' => $netPayout,
                'effective_rate' => (float) $effectiveRate,
                'effective_rate_decimal' => $effectiveRate,
                'commission_impact' => $commissionImpact,
                'calculation_breakdown' => [
                    'method' => (string) $policy->interest_calculation_method,
                    'payout_mode' => (string) $policy->eligible_payout_mode,
                    'principal_source' => $collectionSource,
                    'funded_installments' => $fundedCount,
                    'formula' => $formulaDesc,
                ],
                'reason' => null,
            ];
        }

        // ── 5. Fallback for Unconfigured Custom Tenures (exact BCMath) ───────
        $penaltyPercent = DecimalMath::round((string) ($scheme?->premature_penalty_percent ?? '0.00'), 2);
        $originalRate = DecimalMath::round((string) ($deposit->interest_rate ?? '0.00'), 2);
        $effectiveRate = DecimalMath::maxZero(DecimalMath::sub($originalRate, $penaltyPercent, 2), 2);
        $daysForCalc = max(1, $elapsedDays);

        if ($category === DepositPreclosurePolicy::CATEGORY_RD) {
            $isWeekly = strtoupper((string) ($deposit->collection_frequency ?? '')) === DepositScheme::FREQ_WEEKLY;
            $divisor = $isWeekly ? '5200' : '1200';
            $weightedProduct = $this->computeRdWeightedMonthProduct($fundedInstallments);
            $grossInterest = DecimalMath::round(DecimalMath::div(DecimalMath::mul($weightedProduct, $effectiveRate), $divisor), 2);
            $penaltyAmount = DecimalMath::round(DecimalMath::div(DecimalMath::mul($weightedProduct, $penaltyPercent), $divisor), 2);
        } elseif ($category === DepositPreclosurePolicy::CATEGORY_DD) {
            $avgDays = DecimalMath::div(DecimalMath::add((string) $daysForCalc, '1'), '2');
            $grossInterest = DecimalMath::round(DecimalMath::div(DecimalMath::mul(DecimalMath::mul($principalDec, $effectiveRate), $avgDays), '36500'), 2);
            $penaltyAmount = DecimalMath::round(DecimalMath::div(DecimalMath::mul(DecimalMath::mul($principalDec, $penaltyPercent), $avgDays), '36500'), 2);
        } else {
            $grossInterest = DecimalMath::round(DecimalMath::div(DecimalMath::mul(DecimalMath::mul($principalDec, $effectiveRate), (string) $daysForCalc), '36500'), 2);
            $penaltyAmount = DecimalMath::round(DecimalMath::div(DecimalMath::mul(DecimalMath::mul($principalDec, $penaltyPercent), (string) $daysForCalc), '36500'), 2);
        }

        $netPayout = DecimalMath::maxZero(
            DecimalMath::sub(
                DecimalMath::sub(DecimalMath::add($principalDec, $grossInterest, 2), $alreadyPaidReturns, 2),
                $unpaidPenaltyTotal,
                2
            ),
            2
        );

        return [
            'is_premature' => true,
            'allowed' => true,
            'settlement_type' => DepositSettlement::TYPE_PREMATURE_ELIGIBLE,
            'category' => $category,
            'tenure_years' => $tenureYears,
            'start_date' => $startDate->toDateString(),
            'closure_date' => $closure->toDateString(),
            'maturity_date' => $maturityDate?->toDateString(),
            'eligibility_date' => $eligibilityDate?->toDateString(),
            'holding_period_months' => $holdingMonths,
            'elapsed_days' => $elapsedDays,
            'elapsed_months' => $elapsedMonths,
            'policy_id' => null,
            'policy_key' => null,
            'policy_version' => null,
            'policy_snapshot' => null,
            'penalty_percent' => (float) $penaltyPercent,
            'penalty_amount' => (float) $penaltyAmount,
            'deduction_percent' => '0.00',
            'deduction_amount' => '0.00',
            'principal_amount' => (float) $principalDec,
            'principal_decimal' => $principalDec,
            'accrued_interest' => (float) $grossInterest,
            'gross_interest_decimal' => $grossInterest,
            'unpaid_penalty_deduction' => $unpaidPenaltyTotal,
            'already_paid_returns_deduction' => $alreadyPaidReturns,
            'payout_amount' => (float) $netPayout,
            'net_payout_decimal' => $netPayout,
            'effective_rate' => (float) $effectiveRate,
            'effective_rate_decimal' => $effectiveRate,
            'commission_impact' => $commissionImpact,
            'calculation_breakdown' => [
                'method' => 'SCHEME_FALLBACK',
                'principal_source' => $collectionSource,
                'funded_installments' => $fundedCount,
            ],
            'reason' => null,
        ];
    }

    /**
     * Maker submits a settlement request for Checker / Manager approval (Maker-Checker workflow).
     *
     * @param  array<string, mixed>  $data
     */
    public function requestSettlement(Deposit $deposit, array $data, User $maker): DepositSettlement
    {
        $closureDate = ! empty($data['closure_date']) ? Carbon::parse((string) $data['closure_date'])->startOfDay() : Carbon::today();
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;
        $paymentMode = strtoupper(trim((string) ($data['payment_mode'] ?? Deposit::PAYMENT_MODE_CASH)));
        $paymentReference = isset($data['payment_reference']) && trim((string) $data['payment_reference']) !== ''
            ? trim((string) $data['payment_reference'])
            : null;
        $remarks = isset($data['remarks']) && trim((string) $data['remarks']) !== ''
            ? trim((string) $data['remarks'])
            : null;

        return DB::transaction(function () use ($deposit, $closureDate, $idempotencyKey, $paymentMode, $paymentReference, $remarks, $maker): DepositSettlement {
            if ($idempotencyKey !== null) {
                $existingByKey = DepositSettlement::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existingByKey !== null) {
                    return $existingByKey;
                }
            }

            $lockedDeposit = Deposit::with(['scheme', 'collections', 'pigmiAccount'])
                ->whereKey($deposit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedDeposit->canBeClosed()) {
                throw ValidationException::withMessages([
                    'status' => "Deposit '{$lockedDeposit->deposit_number}' in status '{$lockedDeposit->status}' cannot be settled.",
                ]);
            }

            $lockKey = DepositSettlement::lockKeyForDeposit($lockedDeposit->id);
            $existingActive = DepositSettlement::where('active_deposit_lock_key', $lockKey)->lockForUpdate()->first();
            if ($existingActive !== null) {
                throw ValidationException::withMessages([
                    'settlement' => "A settlement request [{$existingActive->settlement_number}] ({$existingActive->status}) already exists for this deposit.",
                ]);
            }

            $dateError = $this->closureDateError($lockedDeposit, $closureDate);
            if ($dateError !== null) {
                throw ValidationException::withMessages(['closure_date' => $dateError]);
            }

            $pendingError = $this->pendingCollectionError($lockedDeposit);
            if ($pendingError !== null) {
                throw ValidationException::withMessages(['settlement' => $pendingError]);
            }

            $preview = $this->previewSettlement($lockedDeposit, $closureDate);
            if (! $preview['allowed']) {
                throw ValidationException::withMessages([
                    'settlement' => $preview['reason'] ?? 'Settlement is not permitted for this deposit.',
                ]);
            }

            $settlement = $this->createSettlementRecord(
                deposit: $lockedDeposit,
                preview: $preview,
                status: DepositSettlement::STATUS_PENDING_APPROVAL,
                lockKey: $lockKey,
                paymentMode: $paymentMode,
                paymentReference: $paymentReference,
                remarks: $remarks,
                idempotencyKey: $idempotencyKey,
                maker: $maker
            );

            AuditLog::record(
                event: 'deposit_settlement_requested',
                description: "Settlement request [{$settlement->settlement_number}] (Voucher: {$settlement->voucher_number}, Type: {$settlement->settlement_type}) submitted by {$maker->name} for Deposit [{$lockedDeposit->deposit_number}]. Preview Payout: ₹{$settlement->net_payout_amount}.",
                auditable: $settlement,
                newValues: $settlement->only([
                    'settlement_number', 'voucher_number', 'deposit_id', 'settlement_type', 'status',
                    'closure_date', 'principal_amount', 'gross_interest_amount', 'deduction_amount',
                    'unpaid_penalty_deduction', 'net_payout_amount', 'policy_id', 'policy_version',
                ]),
                amount: (float) $settlement->net_payout_amount,
                branchId: $lockedDeposit->branch_id,
                user: $maker
            );

            return $settlement;
        });
    }

    /**
     * Checker / Manager approves and atomically executes a pending settlement request.
     * Enforces branch isolation, Maker-Checker segregation of duties, idempotency, ledger posting, and commission recovery.
     *
     * @param  array<string, mixed>  $data
     */
    public function approveAndExecuteSettlement(DepositSettlement $settlement, User $checker, array $data = []): DepositSettlement
    {
        if (! ($checker->isSuperAdmin() || $checker->isBranchAdmin())) {
            throw ValidationException::withMessages([
                'authorization' => 'Only Branch Administrators or Super Administrators can approve deposit settlements.',
            ]);
        }

        $completed = DB::transaction(function () use ($settlement, $checker, $data): DepositSettlement {
            $lockedSettlement = DepositSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            if ($lockedSettlement->isCompleted()) {
                return $lockedSettlement;
            }

            if (! $lockedSettlement->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'status' => "Settlement [{$lockedSettlement->settlement_number}] is in status '{$lockedSettlement->status}' and cannot be approved.",
                ]);
            }

            if (! $checker->isSuperAdmin() && $lockedSettlement->branch_id !== null && (int) $lockedSettlement->branch_id !== (int) $checker->branch_id) {
                throw ValidationException::withMessages([
                    'authorization' => 'Cross-branch settlement approval is strictly forbidden.',
                ]);
            }

            // Enforce Maker-Checker segregation of duties (Super Admin may act as emergency dual-control override only if explicitly allowed; branch admins/staff strictly segregated)
            if (! $checker->isSuperAdmin() && $lockedSettlement->requested_by !== null && (int) $lockedSettlement->requested_by === (int) $checker->id) {
                throw ValidationException::withMessages([
                    'authorization' => 'Segregation of duties violation: The maker who requested this settlement cannot approve it.',
                ]);
            }

            $lockedDeposit = Deposit::with(['scheme', 'collections', 'pigmiAccount'])
                ->whereKey($lockedSettlement->deposit_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedDeposit->canBeClosed()) {
                throw ValidationException::withMessages([
                    'status' => "Deposit '{$lockedDeposit->deposit_number}' is already '{$lockedDeposit->status}' and cannot be settled.",
                ]);
            }

            $dateError = $this->closureDateError($lockedDeposit, $lockedSettlement->closure_date);
            if ($dateError !== null) {
                throw ValidationException::withMessages(['closure_date' => $dateError.' Reject this request and submit a new one.']);
            }

            $pendingError = $this->pendingCollectionError($lockedDeposit);
            if ($pendingError !== null) {
                throw ValidationException::withMessages(['settlement' => $pendingError]);
            }

            // Recompute preview as of the settlement closure date to ensure integrity against interim collections
            $preview = $this->previewSettlement($lockedDeposit, $lockedSettlement->closure_date);
            if (! $preview['allowed']) {
                throw ValidationException::withMessages([
                    'settlement' => $preview['reason'] ?? 'Premature closure is not allowed.',
                ]);
            }

            $paymentMode = ! empty($data['payment_mode'])
                ? strtoupper(trim((string) $data['payment_mode']))
                : $lockedSettlement->payment_mode;
            $paymentReference = array_key_exists('payment_reference', $data) && trim((string) $data['payment_reference']) !== ''
                ? trim((string) $data['payment_reference'])
                : $lockedSettlement->payment_reference;
            $approvalNotes = isset($data['approval_remarks']) && trim((string) $data['approval_remarks']) !== ''
                ? trim((string) $data['approval_remarks'])
                : null;

            $lockedSettlement->update([
                'policy_id' => $preview['policy_id'],
                'policy_version' => $preview['policy_version'],
                'policy_snapshot' => $preview['policy_snapshot'],
                'settlement_type' => $preview['settlement_type'],
                'eligibility_date' => $preview['eligibility_date'],
                'elapsed_days' => $preview['elapsed_days'],
                'elapsed_months' => $preview['elapsed_months'],
                'principal_amount' => $preview['principal_decimal'],
                'gross_interest_amount' => $preview['gross_interest_decimal'],
                'effective_interest_rate' => $preview['effective_rate_decimal'],
                'deduction_percent' => $preview['deduction_percent'],
                'deduction_amount' => $preview['deduction_amount'],
                'unpaid_penalty_deduction' => $preview['unpaid_penalty_deduction'],
                'already_paid_returns_deduction' => $preview['already_paid_returns_deduction'],
                'net_payout_amount' => $preview['net_payout_decimal'],
                'payment_mode' => $paymentMode,
                'payment_reference' => $paymentReference,
                'remarks' => $approvalNotes ? trim(($lockedSettlement->remarks ? $lockedSettlement->remarks.' | ' : '').$approvalNotes) : $lockedSettlement->remarks,
                'approved_by' => $checker->id,
                'approved_at' => now(),
                'completed_by' => $checker->id,
                'completed_at' => now(),
                'status' => DepositSettlement::STATUS_COMPLETED,
                'calculation_breakdown' => $preview['calculation_breakdown'],
            ]);

            $this->finalizeClosureAndAccounting($lockedDeposit, $lockedSettlement, $preview, $checker);

            return $lockedSettlement->fresh(['deposit', 'ledgerEntries', 'commissionClawbacks']);
        });

        $this->dispatchPostClosureSideEffects($completed);

        return $completed;
    }

    /**
     * Reject a pending settlement request and release the active deposit lock key.
     */
    public function rejectSettlement(DepositSettlement $settlement, User $checker, string $reason): DepositSettlement
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use ($settlement, $checker, $cleanReason): DepositSettlement {
            $locked = DepositSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'status' => "Settlement [{$locked->settlement_number}] in status '{$locked->status}' cannot be rejected.",
                ]);
            }

            if (! $checker->isSuperAdmin() && $locked->branch_id !== null && (int) $locked->branch_id !== (int) $checker->branch_id) {
                throw ValidationException::withMessages([
                    'authorization' => 'Cross-branch settlement rejection is forbidden.',
                ]);
            }

            $locked->update([
                'status' => DepositSettlement::STATUS_REJECTED,
                'active_deposit_lock_key' => null,
                'rejected_by' => $checker->id,
                'rejected_at' => now(),
                'rejection_reason' => $cleanReason,
            ]);

            AuditLog::record(
                event: 'deposit_settlement_rejected',
                description: "Settlement request [{$locked->settlement_number}] rejected by {$checker->name}. Reason: {$cleanReason}",
                auditable: $locked,
                oldValues: ['status' => DepositSettlement::STATUS_PENDING_APPROVAL],
                newValues: ['status' => DepositSettlement::STATUS_REJECTED, 'rejection_reason' => $cleanReason],
                amount: (float) $locked->net_payout_amount,
                branchId: $locked->branch_id,
                user: $checker
            );

            return $locked->fresh();
        });
    }

    /**
     * Direct authorized manager closure (`POST /admin/deposits/{deposit}/close`) — creates & completes
     * a locked, idempotent `DepositSettlement`, posts accounting sub-ledger entries, handles commission
     * reversal + clawback, and updates the deposit to `CLOSED`.
     *
     * @param  array<string, mixed>  $data
     * @return array{settlement: ?DepositSettlement, preview: ?array<string, mixed>, error: ?string}
     */
    public function executeDirectClose(Deposit $deposit, User $actor, array $data = []): array
    {
        $closureDate = ! empty($data['closure_date'])
            ? Carbon::parse((string) $data['closure_date'])->startOfDay()
            : Carbon::today();
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;
        $paymentMode = strtoupper(trim((string) ($data['payment_mode'] ?? Deposit::PAYMENT_MODE_CASH)));
        $paymentReference = isset($data['payment_reference']) && trim((string) $data['payment_reference']) !== ''
            ? trim((string) $data['payment_reference'])
            : null;
        $closureNotes = isset($data['closure_notes']) && trim((string) $data['closure_notes']) !== ''
            ? trim((string) $data['closure_notes'])
            : null;

        $result = DB::transaction(function () use ($deposit, $actor, $closureDate, $idempotencyKey, $paymentMode, $paymentReference, $closureNotes): array {
            if ($idempotencyKey !== null) {
                $existingByKey = DepositSettlement::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existingByKey !== null && $existingByKey->isCompleted()) {
                    return [
                        'settlement' => $existingByKey,
                        'preview' => $this->previewSettlement($existingByKey->deposit, $existingByKey->closure_date),
                        'error' => null,
                        'replayed' => true,
                    ];
                }
            }

            $lockedDeposit = Deposit::with(['scheme', 'collections', 'pigmiAccount'])
                ->whereKey($deposit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedDeposit->canBeClosed()) {
                return [
                    'settlement' => null,
                    'preview' => null,
                    'error' => "Invalid transition: Deposit cannot be closed from status '{$lockedDeposit->status}'.",
                    'replayed' => false,
                ];
            }

            $dateError = $this->closureDateError($lockedDeposit, $closureDate) ?? $this->pendingCollectionError($lockedDeposit);
            if ($dateError !== null) {
                return [
                    'settlement' => null,
                    'preview' => null,
                    'error' => $dateError,
                    'replayed' => false,
                ];
            }

            $preview = $this->previewSettlement($lockedDeposit, $closureDate);
            if ($lockedDeposit->isActive() && ! $preview['allowed']) {
                return [
                    'settlement' => null,
                    'preview' => $preview,
                    'error' => 'Premature closure rejected: '.($preview['reason'] ?? 'Not permitted.'),
                    'replayed' => false,
                ];
            }

            $lockKey = DepositSettlement::lockKeyForDeposit($lockedDeposit->id);
            $existingActive = DepositSettlement::where('active_deposit_lock_key', $lockKey)->lockForUpdate()->first();

            if ($existingActive !== null) {
                if ($existingActive->isCompleted()) {
                    return [
                        'settlement' => $existingActive,
                        'preview' => $preview,
                        'error' => null,
                        'replayed' => true,
                    ];
                }

                // Promote existing pending settlement to COMPLETED under manager authorization
                $existingActive->update([
                    'closure_date' => $closureDate->toDateString(),
                    'policy_id' => $preview['policy_id'],
                    'policy_version' => $preview['policy_version'],
                    'policy_snapshot' => $preview['policy_snapshot'],
                    'settlement_type' => $preview['settlement_type'],
                    'eligibility_date' => $preview['eligibility_date'],
                    'elapsed_days' => $preview['elapsed_days'],
                    'elapsed_months' => $preview['elapsed_months'],
                    'principal_amount' => $preview['principal_decimal'],
                    'gross_interest_amount' => $preview['gross_interest_decimal'],
                    'effective_interest_rate' => $preview['effective_rate_decimal'],
                    'deduction_percent' => $preview['deduction_percent'],
                    'deduction_amount' => $preview['deduction_amount'],
                    'unpaid_penalty_deduction' => $preview['unpaid_penalty_deduction'],
                    'already_paid_returns_deduction' => $preview['already_paid_returns_deduction'],
                    'net_payout_amount' => $preview['net_payout_decimal'],
                    'payment_mode' => $paymentMode,
                    'payment_reference' => $paymentReference ?: $existingActive->payment_reference,
                    'remarks' => $closureNotes ?: $existingActive->remarks,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'completed_by' => $actor->id,
                    'completed_at' => now(),
                    'status' => DepositSettlement::STATUS_COMPLETED,
                    'calculation_breakdown' => $preview['calculation_breakdown'],
                ]);
                $settlement = $existingActive;
            } else {
                $settlement = $this->createSettlementRecord(
                    deposit: $lockedDeposit,
                    preview: $preview,
                    status: DepositSettlement::STATUS_COMPLETED,
                    lockKey: $lockKey,
                    paymentMode: $paymentMode,
                    paymentReference: $paymentReference,
                    remarks: $closureNotes,
                    idempotencyKey: $idempotencyKey,
                    maker: $actor,
                    approver: $actor
                );
            }

            $this->finalizeClosureAndAccounting($lockedDeposit, $settlement, $preview, $actor, $closureNotes);

            return [
                'settlement' => $settlement->fresh(['ledgerEntries', 'commissionClawbacks']),
                'preview' => $preview,
                'error' => null,
                'replayed' => false,
            ];
        });

        if ($result['error'] === null && ! ($result['replayed'] ?? false) && $result['settlement'] !== null) {
            $this->dispatchPostClosureSideEffects($result['settlement']);
        }

        return [
            'settlement' => $result['settlement'],
            'preview' => $result['preview'],
            'error' => $result['error'],
        ];
    }

    /**
     * Core atomic execution inside an active DB transaction:
     * 1. Update Deposit to CLOSED (and sync linked Pigmi account if DD/Pigmy)
     * 2. Settle any unpaid RD installment penalties deducted from payout
     * 3. Post immutable FinancialLedgerEntry sub-ledger rows
     * 4. Reverse unpaid commissions & log CommissionClawback for already-PAID commissions
     * 5. Write AuditLog
     *
     * @param  array<string, mixed>  $preview
     */
    protected function finalizeClosureAndAccounting(
        Deposit $lockedDeposit,
        DepositSettlement $settlement,
        array $preview,
        User $actor,
        ?string $extraNotes = null
    ): void {
        $oldStatus = $lockedDeposit->status;
        $isPremature = (bool) ($preview['is_premature'] ?? false);

        $closureNoteParts = [];
        if ($extraNotes) {
            $closureNoteParts[] = $extraNotes;
        } elseif ($settlement->remarks) {
            $closureNoteParts[] = $settlement->remarks;
        }

        if ($isPremature) {
            $deductSummary = DecimalMath::compare($preview['deduction_amount'], '0.00', 2) === 1
                ? "Deduction: {$preview['deduction_percent']}% = ₹{$preview['deduction_amount']}"
                : "Interest ({$preview['effective_rate_decimal']}%): ₹{$preview['gross_interest_decimal']}";
            $closureNoteParts[] = "Premature closure [{$settlement->settlement_number} / Voucher {$settlement->voucher_number}]: Payout ₹".number_format((float) $preview['net_payout_decimal'], 2)." ({$deductSummary})";
        } else {
            $closureNoteParts[] = "Maturity settlement [{$settlement->settlement_number} / Voucher {$settlement->voucher_number}]: Payout ₹".number_format((float) $preview['net_payout_decimal'], 2);
        }

        $combinedNotes = implode(' | ', $closureNoteParts);

        $lockedDeposit->update([
            'status' => Deposit::STATUS_CLOSED,
            'closed_at' => now(),
            'closed_by' => $actor->id,
            'notes' => trim(($lockedDeposit->notes ? $lockedDeposit->notes."\n" : '').'Closure note: '.$combinedNotes),
        ]);

        // Synchronize linked unified DD / Pigmi account status
        PigmiCustomerAccount::where('deposit_id', $lockedDeposit->id)->update([
            'status' => PigmiCustomerAccount::STATUS_COMPLETED,
        ]);

        // Settle unpaid RD penalties that were deducted from closure payout
        if (DecimalMath::compare($preview['unpaid_penalty_deduction'], '0.00', 2) === 1) {
            $openPenalties = DepositInstallmentPenalty::where('deposit_id', $lockedDeposit->id)
                ->whereIn('status', [
                    DepositInstallmentPenalty::STATUS_ASSESSED,
                    DepositInstallmentPenalty::STATUS_PARTIALLY_PAID,
                ])
                ->lockForUpdate()
                ->get();

            foreach ($openPenalties as $openPenalty) {
                $outstanding = $openPenalty->outstanding_penalty;
                if (DecimalMath::compare($outstanding, '0.00', 2) === 1) {
                    $this->penaltyService->recordPenaltyPayment(
                        penalty: $openPenalty,
                        amount: $outstanding,
                        actor: $actor,
                        paymentReference: $settlement->voucher_number,
                        voucherNumber: $settlement->voucher_number,
                        paymentDate: $settlement->closure_date,
                        postLedger: false
                    );
                }
            }
        }

        // Post immutable accounting sub-ledger entries for this settlement
        $this->postSettlementLedgerEntries($lockedDeposit, $settlement, $actor);

        // Commission cancellation (unpaid) + recoverable clawback (already-PAID) on premature closure
        $cancelledCount = 0;
        $cancelledAmount = '0.00';
        $clawbackCount = 0;
        $clawbackAmount = '0.00';

        if ($isPremature) {
            $reason = "Premature deposit closure [{$settlement->settlement_number}] ({$settlement->settlement_type})";

            $reversedCommissions = $this->commissionService->cancelOrReverseForDeposit($lockedDeposit, $reason, $actor);
            foreach ($reversedCommissions as $revComm) {
                $cancelledCount++;
                $cancelledAmount = DecimalMath::add($cancelledAmount, (string) $revComm->commission_amount, 2);
            }

            if (DecimalMath::compare($cancelledAmount, '0.00', 2) === 1) {
                $this->createLedgerEntryIdempotent([
                    'voucher_number' => $settlement->voucher_number,
                    'branch_id' => $lockedDeposit->branch_id,
                    'deposit_id' => $lockedDeposit->id,
                    'deposit_settlement_id' => $settlement->id,
                    'customer_id' => $lockedDeposit->customer_id,
                    'agent_id' => $lockedDeposit->agent_id,
                    'entry_date' => $settlement->closure_date->toDateString(),
                    'account_head' => FinancialLedgerEntry::HEAD_COMMISSION_PAYABLE_LIABILITY,
                    'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                    'amount' => $cancelledAmount,
                    'narration' => "Extinguished unpaid commission liability ({$cancelledCount} voucher(s)) on premature closure of Deposit [{$lockedDeposit->deposit_number}].",
                    'idempotency_key' => "STL-{$settlement->id}-COMM-REV-DR",
                    'created_by' => $actor->id,
                ]);

                $this->createLedgerEntryIdempotent([
                    'voucher_number' => $settlement->voucher_number,
                    'branch_id' => $lockedDeposit->branch_id,
                    'deposit_id' => $lockedDeposit->id,
                    'deposit_settlement_id' => $settlement->id,
                    'customer_id' => $lockedDeposit->customer_id,
                    'agent_id' => $lockedDeposit->agent_id,
                    'entry_date' => $settlement->closure_date->toDateString(),
                    'account_head' => FinancialLedgerEntry::HEAD_COMMISSION_REVERSAL,
                    'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                    'amount' => $cancelledAmount,
                    'narration' => "Reversed {$cancelledCount} unpaid commission voucher(s) on premature closure of Deposit [{$lockedDeposit->deposit_number}].",
                    'idempotency_key' => "STL-{$settlement->id}-COMM-REV",
                    'created_by' => $actor->id,
                ]);
            }

            // Already-PAID commissions: preserve historical PAID ledger record untouched, log recoverable CommissionClawback
            $paidCommissions = Commission::where('deposit_id', $lockedDeposit->id)
                ->where('status', Commission::STATUS_PAID)
                ->where('commission_amount', '>', 0)
                ->lockForUpdate()
                ->get();

            foreach ($paidCommissions as $paidComm) {
                $uniqueKey = CommissionClawback::uniqueKeyForCommission($paidComm->id);
                $existingClawback = CommissionClawback::where('active_unique_key', $uniqueKey)->lockForUpdate()->first();
                if ($existingClawback !== null) {
                    continue;
                }

                $commAmt = DecimalMath::round((string) $paidComm->commission_amount, 2);
                $clawback = CommissionClawback::create([
                    'clawback_number' => $this->numberingService->generateNext('clawback'),
                    'commission_id' => $paidComm->id,
                    'deposit_id' => $lockedDeposit->id,
                    'deposit_settlement_id' => $settlement->id,
                    'agent_id' => $paidComm->agent_id,
                    'branch_id' => $paidComm->branch_id ?? $lockedDeposit->branch_id,
                    'original_paid_amount' => $commAmt,
                    'clawback_amount' => $commAmt,
                    'recovered_amount' => '0.00',
                    'status' => CommissionClawback::STATUS_PENDING_RECOVERY,
                    'reason' => "Premature closure [{$settlement->settlement_number}] of Deposit [{$lockedDeposit->deposit_number}]. Recoverable against future payouts or manual recovery.",
                    'active_unique_key' => $uniqueKey,
                    'created_by' => $actor->id,
                ]);

                $clawbackCount++;
                $clawbackAmount = DecimalMath::add($clawbackAmount, $commAmt, 2);

                $this->createLedgerEntryIdempotent([
                    'voucher_number' => $settlement->voucher_number,
                    'branch_id' => $clawback->branch_id,
                    'deposit_id' => $lockedDeposit->id,
                    'deposit_settlement_id' => $settlement->id,
                    'commission_id' => $paidComm->id,
                    'customer_id' => $lockedDeposit->customer_id,
                    'agent_id' => $paidComm->agent_id,
                    'entry_date' => $settlement->closure_date->toDateString(),
                    'account_head' => FinancialLedgerEntry::HEAD_COMMISSION_CLAWBACK_RECEIVABLE,
                    'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                    'amount' => $commAmt,
                    'narration' => "Commission clawback receivable [{$clawback->clawback_number}] logged for already-PAID Commission [{$paidComm->commission_number}] on premature closure of Deposit [{$lockedDeposit->deposit_number}].",
                    'idempotency_key' => "STL-{$settlement->id}-CLAW-{$paidComm->id}",
                    'created_by' => $actor->id,
                ]);

                $this->createLedgerEntryIdempotent([
                    'voucher_number' => $settlement->voucher_number,
                    'branch_id' => $clawback->branch_id,
                    'deposit_id' => $lockedDeposit->id,
                    'deposit_settlement_id' => $settlement->id,
                    'commission_id' => $paidComm->id,
                    'customer_id' => $lockedDeposit->customer_id,
                    'agent_id' => $paidComm->agent_id,
                    'entry_date' => $settlement->closure_date->toDateString(),
                    'account_head' => FinancialLedgerEntry::HEAD_COMMISSION_REVERSAL,
                    'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                    'amount' => $commAmt,
                    'narration' => "Commission expense recovery credit for clawback [{$clawback->clawback_number}] on already-PAID Commission [{$paidComm->commission_number}].",
                    'idempotency_key' => "STL-{$settlement->id}-CLAW-CR-{$paidComm->id}",
                    'created_by' => $actor->id,
                ]);

                AuditLog::record(
                    event: 'commission_clawback_logged',
                    description: "Logged recoverable commission clawback [{$clawback->clawback_number}] of ₹{$commAmt} for already-PAID Commission [{$paidComm->commission_number}] upon premature closure of Deposit [{$lockedDeposit->deposit_number}].",
                    auditable: $clawback,
                    newValues: $clawback->only([
                        'clawback_number', 'commission_id', 'deposit_id', 'agent_id',
                        'original_paid_amount', 'clawback_amount', 'status',
                    ]),
                    amount: (float) $commAmt,
                    branchId: $clawback->branch_id,
                    user: $actor
                );
            }

            $settlement->update([
                'commissions_cancelled_count' => $cancelledCount,
                'commissions_cancelled_amount' => $cancelledAmount,
                'commissions_clawback_count' => $clawbackCount,
                'commissions_clawback_amount' => $clawbackAmount,
            ]);
        }

        AuditLog::record(
            event: 'deposit_closed',
            description: "Deposit [{$lockedDeposit->deposit_number}] was CLOSED by {$actor->name} via Settlement [{$settlement->settlement_number}] / Voucher [{$settlement->voucher_number}]".($isPremature ? " (Premature closure, payout: ₹{$settlement->net_payout_amount})" : " (Maturity payout: ₹{$settlement->net_payout_amount})").'.',
            auditable: $lockedDeposit,
            oldValues: ['status' => $oldStatus],
            newValues: [
                'status' => Deposit::STATUS_CLOSED,
                'closed_at' => now()->toDateTimeString(),
                'closed_by' => $actor->id,
                'premature' => $isPremature,
                'settlement_type' => $settlement->settlement_type,
                'settlement_number' => $settlement->settlement_number,
                'voucher_number' => $settlement->voucher_number,
                'policy_version' => $settlement->policy_version,
                'principal_amount' => (float) $settlement->principal_amount,
                'gross_interest_amount' => (float) $settlement->gross_interest_amount,
                'deduction_amount' => (float) $settlement->deduction_amount,
                'payout_amount' => (float) $settlement->net_payout_amount,
                'commissions_cancelled_count' => $cancelledCount,
                'commissions_clawback_count' => $clawbackCount,
            ],
            amount: (float) $settlement->net_payout_amount,
            branchId: $lockedDeposit->branch_id,
            user: $actor
        );
    }

    /**
     * Post balanced accounting sub-ledger lines for a completed deposit settlement.
     */
    protected function postSettlementLedgerEntries(Deposit $deposit, DepositSettlement $settlement, User $actor): void
    {
        $entryDate = $settlement->closure_date->toDateString();

        // 1. Principal Payout (DR Deposit Liability)
        if (DecimalMath::compare((string) $settlement->principal_amount, '0.00', 2) === 1) {
            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_PRINCIPAL_PAYOUT,
                'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                'amount' => (string) $settlement->principal_amount,
                'narration' => "Principal settlement for Deposit [{$deposit->deposit_number}] ({$settlement->settlement_type}).",
                'idempotency_key' => "STL-{$settlement->id}-PRINCIPAL",
                'created_by' => $actor->id,
            ]);
        }

        // 2. Interest Expense (DR Interest Expense)
        if (DecimalMath::compare((string) $settlement->gross_interest_amount, '0.00', 2) === 1) {
            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_INTEREST_EXPENSE,
                'direction' => FinancialLedgerEntry::DIRECTION_DEBIT,
                'amount' => (string) $settlement->gross_interest_amount,
                'narration' => "Interest payable at {$settlement->effective_interest_rate}% on Deposit [{$deposit->deposit_number}] settlement.",
                'idempotency_key' => "STL-{$settlement->id}-INTEREST",
                'created_by' => $actor->id,
            ]);
        }

        // 3. Pre-Closure Deduction Income (CR Society Income)
        $totalDebits = DecimalMath::add((string) $settlement->principal_amount, (string) $settlement->gross_interest_amount, 2);
        $remainingCredits = $totalDebits;

        if (DecimalMath::compare((string) $settlement->deduction_amount, '0.00', 2) === 1 && DecimalMath::compare($remainingCredits, '0.00', 2) === 1) {
            $deductionCredit = DecimalMath::compare((string) $settlement->deduction_amount, $remainingCredits, 2) === 1
                ? $remainingCredits
                : (string) $settlement->deduction_amount;
            $remainingCredits = DecimalMath::maxZero(DecimalMath::sub($remainingCredits, $deductionCredit, 2), 2);

            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_PRECLOSURE_DEDUCTION_INCOME,
                'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                'amount' => $deductionCredit,
                'narration' => "Pre-closure deduction ({$settlement->deduction_percent}%) retained on Deposit [{$deposit->deposit_number}].",
                'idempotency_key' => "STL-{$settlement->id}-DEDUCTION",
                'created_by' => $actor->id,
            ]);
        }

        // 3b. Unpaid RD Penalty Recovery at Settlement (CR Late Penalty Income)
        if (DecimalMath::compare((string) $settlement->unpaid_penalty_deduction, '0.00', 2) === 1 && DecimalMath::compare($remainingCredits, '0.00', 2) === 1) {
            $penaltyCredit = DecimalMath::compare((string) $settlement->unpaid_penalty_deduction, $remainingCredits, 2) === 1
                ? $remainingCredits
                : (string) $settlement->unpaid_penalty_deduction;
            $remainingCredits = DecimalMath::maxZero(DecimalMath::sub($remainingCredits, $penaltyCredit, 2), 2);

            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_LATE_PENALTY_INCOME,
                'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                'amount' => $penaltyCredit,
                'narration' => "Unpaid RD installment late penalty recovered upon settlement of Deposit [{$deposit->deposit_number}].",
                'idempotency_key' => "STL-{$settlement->id}-PENALTY-REC",
                'created_by' => $actor->id,
            ]);
        }

        // 3c. Already-Paid Periodic Returns Adjustment (e.g. MIS/MRP)
        if (DecimalMath::compare((string) $settlement->already_paid_returns_deduction, '0.00', 2) === 1 && DecimalMath::compare($remainingCredits, '0.00', 2) === 1) {
            $prepaidCredit = DecimalMath::compare((string) $settlement->already_paid_returns_deduction, $remainingCredits, 2) === 1
                ? $remainingCredits
                : (string) $settlement->already_paid_returns_deduction;
            $remainingCredits = DecimalMath::maxZero(DecimalMath::sub($remainingCredits, $prepaidCredit, 2), 2);

            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_PREPAID_RETURNS_RECOVERY,
                'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                'amount' => $prepaidCredit,
                'narration' => "Adjustment for already-paid periodic returns on Deposit [{$deposit->deposit_number}].",
                'idempotency_key' => "STL-{$settlement->id}-PREPAID-RET",
                'created_by' => $actor->id,
            ]);
        }

        // 4. Net Cash/Bank Outflow (CR Cash/Bank)
        if (DecimalMath::compare((string) $settlement->net_payout_amount, '0.00', 2) === 1) {
            $this->createLedgerEntryIdempotent([
                'voucher_number' => $settlement->voucher_number,
                'branch_id' => $deposit->branch_id,
                'deposit_id' => $deposit->id,
                'deposit_settlement_id' => $settlement->id,
                'customer_id' => $deposit->customer_id,
                'agent_id' => $deposit->agent_id,
                'entry_date' => $entryDate,
                'account_head' => FinancialLedgerEntry::HEAD_CASH_BANK_PAYOUT,
                'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                'amount' => (string) $settlement->net_payout_amount,
                'narration' => "Net payout disbursed via {$settlement->payment_mode}".($settlement->payment_reference ? " (Ref: {$settlement->payment_reference})" : '')." for Deposit [{$deposit->deposit_number}].",
                'idempotency_key' => "STL-{$settlement->id}-PAYOUT",
                'created_by' => $actor->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createLedgerEntryIdempotent(array $attributes): FinancialLedgerEntry
    {
        $key = $attributes['idempotency_key'] ?? null;
        if ($key !== null) {
            $existing = FinancialLedgerEntry::where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $attributes['entry_number'] = $this->numberingService->generateNext('ledger_entry');

        try {
            return FinancialLedgerEntry::create($attributes);
        } catch (QueryException $e) {
            if ($key !== null) {
                $existing = FinancialLedgerEntry::where('idempotency_key', $key)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    protected function createSettlementRecord(
        Deposit $deposit,
        array $preview,
        string $status,
        string $lockKey,
        string $paymentMode,
        ?string $paymentReference,
        ?string $remarks,
        ?string $idempotencyKey,
        User $maker,
        ?User $approver = null
    ): DepositSettlement {
        return DepositSettlement::create([
            'settlement_number' => $this->numberingService->generateNext('settlement'),
            'voucher_number' => $this->numberingService->generateNext('voucher'),
            'deposit_id' => $deposit->id,
            'branch_id' => $deposit->branch_id,
            'customer_id' => $deposit->customer_id,
            'policy_id' => $preview['policy_id'],
            'policy_version' => $preview['policy_version'],
            'policy_snapshot' => $preview['policy_snapshot'],
            'settlement_type' => $preview['settlement_type'],
            'status' => $status,
            'closure_date' => $preview['closure_date'],
            'eligibility_date' => $preview['eligibility_date'],
            'elapsed_days' => $preview['elapsed_days'],
            'elapsed_months' => $preview['elapsed_months'],
            'principal_amount' => $preview['principal_decimal'],
            'gross_interest_amount' => $preview['gross_interest_decimal'],
            'effective_interest_rate' => $preview['effective_rate_decimal'],
            'deduction_percent' => $preview['deduction_percent'],
            'deduction_amount' => $preview['deduction_amount'],
            'unpaid_penalty_deduction' => $preview['unpaid_penalty_deduction'],
            'already_paid_returns_deduction' => $preview['already_paid_returns_deduction'],
            'net_payout_amount' => $preview['net_payout_decimal'],
            'payment_mode' => $paymentMode,
            'payment_reference' => $paymentReference,
            'idempotency_key' => $idempotencyKey,
            'active_deposit_lock_key' => $lockKey,
            'remarks' => $remarks,
            'requested_by' => $maker->id,
            'requested_at' => now(),
            'approved_by' => $approver?->id,
            'approved_at' => $approver ? now() : null,
            'completed_by' => $status === DepositSettlement::STATUS_COMPLETED ? ($approver?->id ?? $maker->id) : null,
            'completed_at' => $status === DepositSettlement::STATUS_COMPLETED ? now() : null,
            'calculation_breakdown' => $preview['calculation_breakdown'],
        ]);
    }

    /**
     * Resolve exact collected principal (decimal string) and funded installments for RD / DD / FD.
     *
     * @return array{0: string, 1: int, 2: string, 3: array<int, string>}
     */
    protected function resolveCollectedPrincipal(Deposit $deposit, string $category, bool $forMaturity): array
    {
        if ($category === DepositPreclosurePolicy::CATEGORY_FD) {
            $principal = DecimalMath::round((string) ($deposit->amount ?? '0.00'), 2);

            return [$principal, 1, 'DEPOSIT_PRINCIPAL', [$principal]];
        }

        // For RD & DD/Pigmy, sum actual collected rupees from deposit_collections (paid_amount > 0)
        $fundedRows = DepositCollection::where('deposit_id', $deposit->id)
            ->where('status', '!=', DepositCollection::STATUS_CANCELLED)
            ->where('paid_amount', '>', 0)
            ->orderBy('installment_number')
            ->get(['installment_number', 'paid_amount']);

        if ($fundedRows->isNotEmpty()) {
            $total = '0.00';
            $installments = [];
            foreach ($fundedRows as $row) {
                $amt = DecimalMath::round((string) $row->paid_amount, 2);
                $total = DecimalMath::add($total, $amt, 2);
                $installments[] = $amt;
            }

            return [DecimalMath::round($total, 2), count($installments), 'DEPOSIT_COLLECTIONS', $installments];
        }

        // Check CollectionPayments directly if collections were recorded without updating paid_amount
        $paymentRows = $deposit->collectionPayments()->orderBy('payment_date')->orderBy('id')->get(['amount']);
        if ($paymentRows->isNotEmpty()) {
            $total = '0.00';
            $installments = [];
            foreach ($paymentRows as $row) {
                $amt = DecimalMath::round((string) $row->amount, 2);
                $total = DecimalMath::add($total, $amt, 2);
                $installments[] = $amt;
            }

            return [DecimalMath::round($total, 2), count($installments), 'COLLECTION_PAYMENTS', $installments];
        }

        // For unified DD/Pigmy deposits linked to a PigmiCustomerAccount, check verified Pigmi deposits
        if ($category === DepositPreclosurePolicy::CATEGORY_DD && $deposit->pigmiAccount && (float) $deposit->pigmiAccount->total_verified_deposits > 0) {
            $verified = DecimalMath::round((string) $deposit->pigmiAccount->total_verified_deposits, 2);

            return [$verified, 1, 'PIGMI_VERIFIED_LEDGER', [$verified]];
        }

        // If maturity settlement with no collections table entries (e.g. legacy test deposit), use expected contractual principal.
        // A deposit with an installment schedule and nothing paid has no principal to return.
        if ($forMaturity && ! DepositCollection::where('deposit_id', $deposit->id)->where('status', '!=', DepositCollection::STATUS_CANCELLED)->exists()) {
            $fallback = DecimalMath::round((string) ($deposit->amount ?? '0.00'), 2);

            return [$fallback, 1, 'DEPOSIT_AMOUNT_FALLBACK', [$fallback]];
        }

        // If RD/DD has zero collected installments at premature closure, return 0.00
        return ['0.00', 0, 'NO_COLLECTIONS', []];
    }

    /**
     * Interest payable at maturity. When an RD / DD deposit has collected less than its contractual
     * principal, the contractual interest is reduced in the same proportion.
     */
    protected function calculateMaturityInterest(
        Deposit $deposit,
        string $category,
        string $principalDec,
        string $collectionSource,
        string $maturityDec
    ): string {
        if ($category !== DepositPreclosurePolicy::CATEGORY_FD && $collectionSource !== 'DEPOSIT_AMOUNT_FALLBACK') {
            $expected = $this->expectedContractualPrincipal($deposit, $category);

            if (DecimalMath::compare($principalDec, $expected, 2) === -1) {
                $contractualInterest = DecimalMath::maxZero(DecimalMath::sub($maturityDec, $expected, 2), 2);

                return DecimalMath::round(DecimalMath::div(DecimalMath::mul($contractualInterest, $principalDec), $expected), 2);
            }
        }

        return DecimalMath::maxZero(DecimalMath::sub($maturityDec, $principalDec, 2), 2);
    }

    protected function expectedContractualPrincipal(Deposit $deposit, string $category): string
    {
        $frequency = strtoupper(trim((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency)));

        if ($category === DepositPreclosurePolicy::CATEGORY_DD) {
            $frequency = DepositScheme::FREQ_DAILY;
        } elseif (in_array($frequency, ['', DepositScheme::FREQ_ONE_TIME], true)) {
            $frequency = DepositScheme::FREQ_MONTHLY;
        }

        $installments = app(DepositSchemeCollectionService::class)->estimateTotalInstallments($deposit, $frequency, false);

        return DecimalMath::round(DecimalMath::mul((string) $deposit->amount, (string) $installments), 2);
    }

    /**
     * Money an agent has collected but nobody has verified yet would be left out of the payout.
     */
    protected function pendingCollectionError(Deposit $deposit): ?string
    {
        $pending = DepositCollectionSubmission::where('deposit_id', $deposit->id)
            ->where('status', DepositCollectionSubmission::STATUS_PENDING)
            ->count();

        return $pending > 0
            ? "{$pending} collection(s) for this deposit are waiting for verification. Verify or reject them before closing."
            : null;
    }

    /**
     * A settlement can be backdated to the deposit start date, but never dated ahead of today.
     */
    protected function closureDateError(Deposit $deposit, CarbonInterface $closureDate): ?string
    {
        $today = Carbon::today();

        if ($closureDate->gt($today)) {
            return 'Closure date cannot be in the future.';
        }

        $startDate = $deposit->start_date ? Carbon::parse($deposit->start_date)->startOfDay() : null;

        if ($startDate !== null && $closureDate->lt($startDate) && $closureDate->lt($today)) {
            return "Closure date cannot be before the deposit start date ({$startDate->format('Y-m-d')}).";
        }

        return null;
    }

    /**
     * Calculate exact BCMath simple interest for eligible premature closure.
     *
     * @param  array<int, string>  $fundedInstallments
     * @return array{0: string, 1: string}
     */
    protected function calculateEligiblePrematureInterest(
        Deposit $deposit,
        DepositPreclosurePolicy $policy,
        string $category,
        string $principalDec,
        string $effectiveRate,
        int $elapsedDays,
        array $fundedInstallments
    ): array {
        if (
            $policy->eligible_payout_mode === DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY
            || DecimalMath::compare($effectiveRate, '0.00', 2) <= 0
            || DecimalMath::compare($principalDec, '0.00', 2) <= 0
        ) {
            return ['0.00', 'Principal only (0.00% premature interest after holding period)'];
        }

        if ($category === DepositPreclosurePolicy::CATEGORY_RD || $policy->interest_calculation_method === DepositPreclosurePolicy::METHOD_RD_SIMPLE_PRODUCT) {
            $isWeekly = strtoupper((string) ($deposit->collection_frequency ?? '')) === DepositScheme::FREQ_WEEKLY;
            $divisor = $isWeekly ? '5200' : '1200';
            $weightedProduct = $this->computeRdWeightedMonthProduct($fundedInstallments);
            $interest = DecimalMath::round(
                DecimalMath::div(DecimalMath::mul($weightedProduct, $effectiveRate), $divisor),
                2
            );
            $count = count($fundedInstallments);

            return [
                $interest,
                "RD Simple Product ({$count} funded installments, weighted product ₹{$weightedProduct} × {$effectiveRate}% / {$divisor})",
            ];
        }

        // Daily deposits build up over the period, so the money is held for (days + 1) / 2 on average.
        if ($category === DepositPreclosurePolicy::CATEGORY_DD) {
            $averageDays = DecimalMath::div(DecimalMath::add((string) $elapsedDays, '1'), '2');
            $interest = DecimalMath::round(
                DecimalMath::div(DecimalMath::mul(DecimalMath::mul($principalDec, $effectiveRate), $averageDays), '36500'),
                2
            );

            return [
                $interest,
                "DD Simple Interest: ₹{$principalDec} × {$effectiveRate}% × ({$elapsedDays} + 1)/2/365 average days",
            ];
        }

        // FD Simple Interest: Principal × Rate% × ElapsedDays / 365
        $numerator = DecimalMath::mul(DecimalMath::mul($principalDec, $effectiveRate), (string) $elapsedDays);
        $interest = DecimalMath::round(DecimalMath::div($numerator, '36500'), 2);

        return [
            $interest,
            "FD Simple Interest: ₹{$principalDec} × {$effectiveRate}% × {$elapsedDays}/365 days",
        ];
    }

    /**
     * Compute weighted installment-month product sum_{i=0..k-1} (paid_i * (k - i)).
     * For equal installments P of count k, equals P * k * (k + 1) / 2.
     *
     * @param  array<int, string>  $fundedInstallments
     */
    protected function computeRdWeightedMonthProduct(array $fundedInstallments): string
    {
        $count = count($fundedInstallments);
        if ($count === 0) {
            return '0.00';
        }

        $product = '0';
        foreach ($fundedInstallments as $index => $amount) {
            $weight = $count - $index;
            $product = DecimalMath::add($product, DecimalMath::mul($amount, (string) $weight));
        }

        return DecimalMath::round($product, 2);
    }

    /**
     * @return array{unpaid_count: int, unpaid_amount: string, paid_clawback_count: int, paid_clawback_amount: string}
     */
    protected function calculateCommissionImpact(Deposit $deposit): array
    {
        $unpaidRows = Commission::where('deposit_id', $deposit->id)
            ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE])
            ->get(['commission_amount']);

        $paidRows = Commission::where('deposit_id', $deposit->id)
            ->where('status', Commission::STATUS_PAID)
            ->where('commission_amount', '>', 0)
            ->get(['commission_amount']);

        $unpaidTotal = '0.00';
        foreach ($unpaidRows as $r) {
            $unpaidTotal = DecimalMath::add($unpaidTotal, (string) $r->commission_amount, 2);
        }

        $paidTotal = '0.00';
        foreach ($paidRows as $r) {
            $paidTotal = DecimalMath::add($paidTotal, (string) $r->commission_amount, 2);
        }

        return [
            'unpaid_count' => $unpaidRows->count(),
            'unpaid_amount' => DecimalMath::round($unpaidTotal, 2),
            'paid_clawback_count' => $paidRows->count(),
            'paid_clawback_amount' => DecimalMath::round($paidTotal, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $commissionImpact
     * @return array<string, mixed>
     */
    protected function blockedPreview(
        Deposit $deposit,
        string $category,
        int $tenureYears,
        Carbon $startDate,
        Carbon $closure,
        ?Carbon $maturityDate,
        ?Carbon $eligibilityDate,
        int $holdingMonths,
        int $elapsedDays,
        int $elapsedMonths,
        ?DepositPreclosurePolicy $policy,
        array $commissionImpact,
        string $reason
    ): array {
        $principalDec = DecimalMath::round((string) ($deposit->amount ?? '0.00'), 2);

        return [
            'is_premature' => true,
            'allowed' => false,
            'settlement_type' => DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY,
            'category' => $category,
            'tenure_years' => $tenureYears,
            'start_date' => $startDate->toDateString(),
            'closure_date' => $closure->toDateString(),
            'maturity_date' => $maturityDate?->toDateString(),
            'eligibility_date' => $eligibilityDate?->toDateString(),
            'holding_period_months' => $holdingMonths,
            'elapsed_days' => $elapsedDays,
            'elapsed_months' => $elapsedMonths,
            'policy_id' => $policy?->id,
            'policy_key' => $policy?->policy_key,
            'policy_version' => $policy?->policy_version,
            'policy_snapshot' => $policy?->toSnapshot(),
            'penalty_percent' => 0.00,
            'penalty_amount' => 0.00,
            'deduction_percent' => '0.00',
            'deduction_amount' => '0.00',
            'principal_amount' => (float) $principalDec,
            'principal_decimal' => $principalDec,
            'accrued_interest' => 0.00,
            'gross_interest_decimal' => '0.00',
            'unpaid_penalty_deduction' => '0.00',
            'already_paid_returns_deduction' => '0.00',
            'payout_amount' => 0.00,
            'net_payout_decimal' => '0.00',
            'effective_rate' => 0.00,
            'effective_rate_decimal' => '0.00',
            'commission_impact' => $commissionImpact,
            'calculation_breakdown' => ['method' => 'BLOCKED'],
            'reason' => $reason,
        ];
    }

    /**
     * Non-blocking post-commit notifications, emails, and promotion target reversals.
     */
    protected function dispatchPostClosureSideEffects(DepositSettlement $settlement): void
    {
        $deposit = $settlement->deposit?->fresh();
        if (! $deposit) {
            return;
        }

        try {
            app(AgentNotificationService::class)->notifyDepositEvent($deposit, 'closed');
        } catch (\Throwable $e) {
            Log::warning("Deposit close notification error: {$e->getMessage()}");
        }

        try {
            app(MailDeliveryService::class)->sendDepositDetails(
                deposit: $deposit,
                eventType: 'closed',
                triggerType: MailDeliveryLog::TRIGGER_AUTO,
                actor: auth()->user(),
                respectLifecycleToggle: true,
            );
        } catch (\Throwable $e) {
            Log::warning("Deposit close email error: {$e->getMessage()}");
        }

        if ($settlement->isPremature()) {
            try {
                app(PromotionTargetService::class)->reverseDepositContributions(
                    $deposit,
                    "Premature deposit closure [{$settlement->settlement_number}]",
                    auth()->user()
                );
            } catch (\Throwable $e) {
                Log::warning("Promotion contribution reversal error on premature close {$deposit->deposit_number}: {$e->getMessage()}");
            }
        }
    }
}
