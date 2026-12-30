<?php

namespace App\Services;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\CareerHistory;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\CommissionRankAllocation;
use App\Models\CommissionRule;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\FinancialLedgerEntry;
use App\Models\Lead;
use App\Models\MailDeliveryLog;
use App\Models\PigmiCollection;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Support\DecimalMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CommissionService
{
    /**
     * Get the numeric rank order level for comparison across all 12 standardized career ranks.
     * Uses actual rank ordering (level / sort_order); never relies on database primary keys.
     */
    public function getRankOrder(?AgentRank $rank): int
    {
        return (int) ($rank?->level ?? $rank?->sort_order ?? 0);
    }

    /**
     * Get the effective rank of an agent as of a specific transaction date based on promotion records.
     * Enforces the rule that promotions apply existing effective-date rules and never retroactively
     * alter commissions simply because of a later promotion.
     */
    public function getEffectiveRankForAgent(Agent $agent, CarbonInterface|string|null $date = null): ?AgentRank
    {
        if (! $date) {
            return $agent->rank;
        }

        $targetDate = Carbon::parse($date)->toDateString();

        // If there is any promotion recorded strictly AFTER the transaction date,
        // the earliest such record specifies what rank the agent held (previous_level_id) prior to that promotion.
        $promotionAfter = CareerHistory::where('agent_id', $agent->id)
            ->whereDate('promotion_date', '>', $targetDate)
            ->orderBy('promotion_date', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($promotionAfter && $promotionAfter->previous_level_id) {
            $prevRank = AgentRank::find($promotionAfter->previous_level_id);
            if ($prevRank) {
                return $prevRank;
            }
        }

        // Otherwise check the latest promotion on or before the transaction date
        $promotionBeforeOrOn = CareerHistory::where('agent_id', $agent->id)
            ->whereDate('promotion_date', '<=', $targetDate)
            ->orderBy('promotion_date', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($promotionBeforeOrOn && $promotionBeforeOrOn->new_level_id) {
            $newRank = AgentRank::find($promotionBeforeOrOn->new_level_id);
            if ($newRank) {
                return $newRank;
            }
        }

        return $agent->rank;
    }

    /**
     * Find the best matching active commission rule for a collection or deposit.
     */
    public function findApplicableRule(DepositCollection|Deposit $subject, ?int $payoutYear = null): ?CommissionRule
    {
        if ($subject instanceof Deposit) {
            return $this->findApplicableRuleForDeposit($subject, $payoutYear);
        }

        $deposit = $subject->deposit;
        $agent = $subject->agent;

        if (! $deposit || ! $agent) {
            return null;
        }

        $schemeId = $deposit->deposit_scheme_id;
        $rankId = $agent->rank_id;
        $today = Carbon::today()->toDateString();
        $policyYear = $payoutYear ?? $this->determinePolicyYear($deposit, $subject->installment_number ?? 1, $subject->collection_date?->toDateString());
        $tenureMonths = $deposit->getTenureInMonths();
        $rateRank = $this->directRateRank($deposit, $agent, $policyYear, $agent->rank);

        if ($policyYear === 1 && $rateRank === null && $this->schemeHasRankRules($deposit->scheme)) {
            return null;
        }

        $rankId = $rateRank?->id ?? $rankId;

        // 0. Check dynamic scheme commission rules first (dynamic frequency & policy year)
        if ($deposit->scheme) {
            if ($policyYear > 1) {
                $cumulativeRate = '0.000';
                $facLevel = $this->getRankOrder(AgentRank::facilitator());
                $startLevel = $facLevel >= 1 ? $facLevel : 1;
                $ownLevel = $this->getRankOrder($rateRank);
                $txDate = $subject->collection_date?->toDateString();

                $eligibleRanks = AgentRank::all()
                    ->filter(function (AgentRank $r) use ($startLevel, $ownLevel): bool {
                        $lvl = $this->getRankOrder($r);

                        return $lvl >= $startLevel && $lvl <= $ownLevel;
                    })
                    ->sortBy(fn (AgentRank $r): array => [$this->getRankOrder($r), (int) $r->id]);

                foreach ($eligibleRanks as $eligibleRank) {
                    $info = $this->resolveRankRateForSlot(
                        scheme: $deposit->scheme,
                        deposit: $deposit,
                        year: $policyYear,
                        tenureMonths: $tenureMonths,
                        rank: $eligibleRank,
                        transactionDate: $txDate,
                        commissionType: Commission::TYPE_REGULAR,
                        isDirectSlot: $this->getRankOrder($eligibleRank) === $ownLevel,
                        allowSpotFallbackToRegular: false
                    );

                    if ($info['eligible'] && ! $info['is_fixed']) {
                        $cumulativeRate = bcadd($cumulativeRate, $info['rate'], 3);
                    }
                }

                if (bccomp($cumulativeRate, '0.000', 3) > 0) {
                    return new CommissionRule([
                        'name' => ($deposit->scheme->name ?? 'Deposit Scheme').' - Cumulative Ranks '.$startLevel.'–'.$ownLevel." (Year {$policyYear})",
                        'code' => CommissionRule::generateRuleCode(),
                        'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                        'calculation_basis' => CommissionRule::BASIS_COLLECTION_AMOUNT,
                        'rate' => (float) $cumulativeRate,
                        'deposit_scheme_id' => $schemeId,
                        'rank_id' => $rankId,
                        'effective_from' => $today,
                        'status' => CommissionRule::STATUS_ACTIVE,
                    ]);
                }

                return null;
            }

            if ($this->isRankExplicitlyIneligibleForYear($deposit->scheme, $policyYear, $rateRank)) {
                return null;
            }

            $dynRule = $this->resolveDynamicRule($deposit->scheme, $policyYear, $tenureMonths, $rateRank, $subject->collection_date?->toDateString());
            if ($dynRule) {
                $effectiveRate = ($policyYear === 1 && (float) $dynRule->spot_commission_rate > 0)
                    ? (float) $dynRule->spot_commission_rate
                    : (float) ((float) $dynRule->regular_commission_rate > 0 ? $dynRule->regular_commission_rate : $dynRule->spot_commission_rate);

                if ($effectiveRate > 0) {
                    return new CommissionRule([
                        'name' => ($deposit->scheme->name ?? 'Deposit Scheme').' - '.($agent->rank?->name ?? 'Rank')." (Year {$policyYear})",
                        'code' => CommissionRule::generateRuleCode(),
                        'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                        'calculation_basis' => CommissionRule::BASIS_COLLECTION_AMOUNT,
                        'rate' => $effectiveRate,
                        'deposit_scheme_id' => $schemeId,
                        'rank_id' => $rankId,
                        'effective_from' => $today,
                        'status' => CommissionRule::STATUS_ACTIVE,
                    ]);
                }
            }
        }

        $rulesQuery = CommissionRule::active()
            ->where('effective_from', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $today);
            });

        // 0b. If the deposit scheme has explicit rank commission rules configured, respect rank eligibility
        if ($schemeId) {
            $hasSchemeRankRules = DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)->exists();
            if ($hasSchemeRankRules) {
                if (! $rankId) {
                    return null;
                }
                $exactYearRankRule = DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                    ->where('rank_id', $rankId)
                    ->where('payout_year', $policyYear)
                    ->first();

                if ($exactYearRankRule && ! $exactYearRankRule->is_eligible) {
                    return null;
                }

                $rankRule = ($exactYearRankRule && $exactYearRankRule->is_eligible)
                    ? $exactYearRankRule
                    : DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                        ->where('rank_id', $rankId)
                        ->where('is_eligible', true)
                        ->where('payout_year', 1)
                        ->first();
                if (! $rankRule) {
                    // Agent rank is explicitly ineligible under this scheme; prevent fallback to generic rules
                    return null;
                }

                $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                    ->where('rank_id', $rankId)
                    ->first();
                if ($rule) {
                    return $rule;
                }

                if ((float) $rankRule->commission_percentage > 0) {
                    return new CommissionRule([
                        'name' => ($deposit->scheme?->name ?? 'Deposit Scheme').' - '.($agent->rank?->name ?? 'Rank'),
                        'code' => CommissionRule::generateRuleCode(),
                        'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                        'calculation_basis' => CommissionRule::BASIS_COLLECTION_AMOUNT,
                        'rate' => (float) $rankRule->commission_percentage,
                        'deposit_scheme_id' => $schemeId,
                        'rank_id' => $rankId,
                        'effective_from' => $today,
                        'status' => CommissionRule::STATUS_ACTIVE,
                    ]);
                }
            }
        }

        // 1. Match both Scheme and Rank
        if ($schemeId && $rankId) {
            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->where('rank_id', $rankId)
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // 2. Match Scheme only
        if ($schemeId) {
            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->whereNull('rank_id')
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // 3. Match Rank only
        if ($rankId) {
            $rule = (clone $rulesQuery)->where('rank_id', $rankId)
                ->whereNull('deposit_scheme_id')
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // 4. Scheme total_commission_percentage fallback
        if ($schemeId && $deposit->scheme && (float) $deposit->scheme->total_commission_percentage > 0) {
            $rate = (float) $deposit->scheme->total_commission_percentage;

            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->whereNull('rank_id')
                ->first();

            if ($rule) {
                return $rule;
            }

            return new CommissionRule([
                'name' => $deposit->scheme->name.' Standard Commission',
                'code' => CommissionRule::generateRuleCode(),
                'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                'calculation_basis' => CommissionRule::BASIS_COLLECTION_AMOUNT,
                'rate' => $rate,
                'deposit_scheme_id' => $schemeId,
                'rank_id' => null,
                'effective_from' => $today,
                'status' => CommissionRule::STATUS_ACTIVE,
            ]);
        }

        // 5. Global fallback rule (both null)
        return (clone $rulesQuery)->whereNull('deposit_scheme_id')
            ->whereNull('rank_id')
            ->first();
    }

    /**
     * Find matching commission rule for a deposit for a specific payout tenure year.
     * Supports targeting a specific agent (e.g. direct agent or upline recruiter) and their effective rank.
     */
    public function findApplicableRuleForDeposit(
        Deposit $deposit,
        ?int $payoutYear = null,
        ?Agent $agent = null,
        ?AgentRank $effectiveRank = null,
        bool $allowGenericFallback = true
    ): ?CommissionRule {
        $targetAgent = $agent ?? $deposit->agent;
        if (! $targetAgent) {
            return null;
        }

        $schemeId = $deposit->deposit_scheme_id;
        $year = $payoutYear ?? 1;
        // A rank passed by the caller is looked up as is: upline and gap rank lookups must not be substituted.
        $targetRank = $effectiveRank ?? $this->directRateRank(
            $deposit,
            $targetAgent,
            $year,
            $this->getEffectiveRankForAgent($targetAgent, $deposit->deposit_date ?? $deposit->start_date)
        );
        if ($effectiveRank === null && $year === 1 && $targetRank === null && $this->schemeHasRankRules($deposit->scheme)) {
            return null;
        }
        $rankId = $targetRank?->id ?? $targetAgent->rank_id;
        $today = Carbon::today()->toDateString();

        $rulesQuery = CommissionRule::active()
            ->where('effective_from', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $today);
            });

        // 0. If the deposit scheme has explicit rank commission rules configured
        if ($schemeId) {
            $hasSchemeRankRules = DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)->exists();
            if ($hasSchemeRankRules) {
                if (! $rankId) {
                    return null;
                }

                // Look for rank commission rule configured specifically for this exact payout year
                $rankRule = DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                    ->where('rank_id', $rankId)
                    ->where('payout_year', $year)
                    ->first();

                // If exact year rule doesn't exist, try Year 1 fallback or first available rule for this rank
                if (! $rankRule) {
                    $rankRule = DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                        ->where('rank_id', $rankId)
                        ->where('payout_year', 1)
                        ->first()
                        ?? DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                            ->where('rank_id', $rankId)
                            ->where('is_eligible', true)
                            ->first()
                        ?? DepositSchemeRankCommission::where('deposit_scheme_id', $schemeId)
                            ->where('rank_id', $rankId)
                            ->first();
                }

                if (! $rankRule || ! $rankRule->is_eligible) {
                    // Agent rank is not configured or explicitly ineligible under this scheme for this year
                    return null;
                }

                $rate = (float) $rankRule->commission_percentage;
                if ($rate <= 0) {
                    return null;
                }

                $ruleName = ($deposit->scheme?->name ?? 'Deposit Scheme').' - '.($targetRank?->name ?? $targetAgent->rank?->name ?? 'Rank')." (Year {$year})";
                $ruleQuery = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                    ->where('rank_id', $rankId);

                $rule = (clone $ruleQuery)->where(function ($q) use ($ruleName, $year) {
                    $q->where('name', $ruleName)
                        ->orWhere('name', 'like', "%(Year {$year})%");
                    if ($year === 1) {
                        $q->orWhere('name', 'not like', '%(Year %');
                    }
                })->first();

                if ($rule) {
                    if ((float) $rule->rate !== $rate) {
                        $rule = clone $rule;
                        $rule->rate = $rate;
                    }

                    return $rule;
                }

                // For Year 1, also check legacy base rule name
                if ($year === 1) {
                    $baseRuleName = ($deposit->scheme?->name ?? 'Deposit Scheme').' - '.($targetRank?->name ?? $targetAgent->rank?->name ?? 'Rank');
                    $baseRule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                        ->where('rank_id', $rankId)
                        ->where('name', $baseRuleName)
                        ->first();

                    if ($baseRule) {
                        if ((float) $baseRule->rate !== $rate) {
                            $baseRule = clone $baseRule;
                            $baseRule->rate = $rate;
                        }

                        return $baseRule;
                    }
                }

                return new CommissionRule([
                    'deposit_scheme_id' => $schemeId,
                    'rank_id' => $rankId,
                    'name' => $ruleName,
                    'code' => CommissionRule::generateRuleCode(),
                    'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                    'calculation_basis' => CommissionRule::BASIS_DEPOSIT_AMOUNT,
                    'rate' => $rate,
                    'effective_from' => $today,
                    'status' => CommissionRule::STATUS_ACTIVE,
                ]);
            }
        }

        // 1. Match both Scheme and Rank
        if ($schemeId && $rankId) {
            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->where('rank_id', $rankId)
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // 2. Match Rank only
        if ($rankId) {
            $rule = (clone $rulesQuery)->where('rank_id', $rankId)
                ->whereNull('deposit_scheme_id')
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // If generic fallback is disallowed (e.g. override recruiters require rank eligibility), stop here.
        if (! $allowGenericFallback) {
            return null;
        }

        // 3. Match Scheme only (generic rule without rank)
        if ($schemeId) {
            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->whereNull('rank_id')
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        // 4. Scheme total_commission_percentage fallback
        if ($schemeId && $deposit->scheme && (float) $deposit->scheme->total_commission_percentage > 0) {
            $rate = (float) $deposit->scheme->total_commission_percentage;

            $rule = (clone $rulesQuery)->where('deposit_scheme_id', $schemeId)
                ->whereNull('rank_id')
                ->first();

            if ($rule) {
                return $rule;
            }

            return new CommissionRule([
                'name' => $deposit->scheme->name.' Standard Commission',
                'code' => CommissionRule::generateRuleCode(),
                'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                'calculation_basis' => CommissionRule::BASIS_DEPOSIT_AMOUNT,
                'rate' => $rate,
                'deposit_scheme_id' => $schemeId,
                'rank_id' => null,
                'effective_from' => $today,
                'status' => CommissionRule::STATUS_ACTIVE,
            ]);
        }

        // 5. Global fallback rule (both null)
        return (clone $rulesQuery)->whereNull('deposit_scheme_id')
            ->whereNull('rank_id')
            ->first();
    }

    /**
     * The rank whose rate pays the direct commission of a deposit.
     * Globally for every deposit, Year 1 pays strictly at the Facilitator rate
     * (never falling back to the agent's own rank if Facilitator is 0% or ineligible
     * on a rank-configured scheme); later years pay the cumulative sum of every eligible
     * rank from Facilitator Rank 1 through the agent's own rank inclusive via planGapDistribution().
     */
    public function directRateRank(Deposit $deposit, Agent $agent, int $year, ?AgentRank $ownRank): ?AgentRank
    {
        if ($year !== 1 || ! $deposit->scheme) {
            return $ownRank;
        }

        $facilitator = AgentRank::facilitator();
        if (! $facilitator) {
            return null;
        }

        $txDate = ($deposit->deposit_date ?? $deposit->start_date)?->toDateString();
        $tenureMonths = $deposit->getTenureInMonths();
        $allowFallback = ! $this->hasExplicitYear1Spot($deposit->scheme, $tenureMonths, $txDate);

        $facilitatorRate = $this->resolveRankRateForSlot(
            scheme: $deposit->scheme,
            deposit: $deposit,
            year: 1,
            tenureMonths: $tenureMonths,
            rank: $facilitator,
            transactionDate: $txDate,
            commissionType: Commission::TYPE_SPOT,
            isDirectSlot: false,
            allowSpotFallbackToRegular: $allowFallback
        );

        return $facilitatorRate['eligible'] ? $facilitator : null;
    }

    /**
     * Determine whether a scheme configures any rank-specific commission rules
     * (as opposed to purely flat/generic scheme-wide rules).
     */
    public function schemeHasRankRules(?DepositScheme $scheme): bool
    {
        if (! $scheme) {
            return false;
        }

        return SchemeCommissionRule::query()
            ->where('deposit_scheme_id', $scheme->id)
            ->whereNotNull('rank_id')
            ->exists()
            || DepositSchemeRankCommission::query()
                ->where('deposit_scheme_id', $scheme->id)
                ->exists()
            || CommissionRule::query()
                ->active()
                ->where('deposit_scheme_id', $scheme->id)
                ->whereNotNull('rank_id')
                ->exists();
    }

    /**
     * Determine whether a scheme defines any active explicit Year 1 Spot rate (> 0)
     * effective on the given date, so zero-rate ranks never accidentally inherit Regular rates.
     */
    public function hasExplicitYear1Spot(?DepositScheme $scheme, int $tenureMonths = 0, CarbonInterface|string|null $date = null): bool
    {
        if (! $scheme) {
            return false;
        }

        $targetDate = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();

        $year1Query = SchemeCommissionRule::query()
            ->where('deposit_scheme_id', $scheme->id)
            ->effectiveOn($targetDate)
            ->active()
            ->where('year_number', 1)
            ->where('spot_commission_rate', '>', 0);

        if ($tenureMonths > 0 && (clone $year1Query)->where('tenure_months', $tenureMonths)->exists()) {
            return true;
        }

        return $year1Query->exists();
    }

    /**
     * Identify the correct lead-generating agent for a deposit.
     * Priority:
     * 0. The agent holding the deposit in their own name
     * 1. Direct lead agent associated with deposit ($deposit->lead->agent)
     * 2. Converted lead agent associated with customer
     * 3. Customer's directly assigned agent ($deposit->customer->agent)
     * 4. Deposit's assigned agent ($deposit->agent)
     */
    public function resolveLeadGeneratingAgent(Deposit $deposit): ?Agent
    {
        // 0. An agent's own deposit always belongs to that agent
        if ($deposit->self_agent_id && $deposit->selfAgent?->isActive()) {
            return $deposit->selfAgent;
        }

        // 1. Explicit lead associated with the deposit
        if ($deposit->lead && $deposit->lead->agent && $deposit->lead->agent->isActive()) {
            return $deposit->lead->agent;
        }

        // 2. Converted lead associated with the customer
        if ($deposit->customer_id) {
            $convertedLead = Lead::where('converted_customer_id', $deposit->customer_id)
                ->whereNotNull('agent_id')
                ->latest()
                ->first();
            if ($convertedLead && $convertedLead->agent && $convertedLead->agent->isActive()) {
                return $convertedLead->agent;
            }
        }

        // 3. Customer's directly assigned agent
        if ($deposit->customer && $deposit->customer->agent && $deposit->customer->agent->isActive()) {
            return $deposit->customer->agent;
        }

        // 4. Deposit's directly assigned agent
        if ($deposit->agent && $deposit->agent->isActive()) {
            return $deposit->agent;
        }

        return null;
    }

    /**
     * Check whether a rank is explicitly marked ineligible for a specific scheme year.
     */
    protected function isRankExplicitlyIneligibleForYear(DepositScheme $scheme, int $yearNumber, ?AgentRank $rank): bool
    {
        if (! $rank) {
            return false;
        }

        $explicitRule = SchemeCommissionRule::query()
            ->where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $rank->id)
            ->where('year_number', $yearNumber)
            ->first();

        if ($explicitRule !== null) {
            return ! $explicitRule->is_active;
        }

        $explicitRankComm = DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $rank->id)
            ->where('payout_year', $yearNumber)
            ->first();

        if ($explicitRankComm !== null) {
            return ! $explicitRankComm->is_eligible;
        }

        return false;
    }

    /**
     * Resolve the active dynamic commission rule for a deposit scheme.
     * Evaluates SchemeCommissionRule table first, with fallback to legacy rules.
     */
    /**
     * Generate a detailed month-by-month commission schedule for Monthly recurring deposits (e.g., RD).
     *
     * Year 1 (Months 1-12) awards Spot Commission each month; Year 2+ (Months 13+) awards Regular Commission
     * each month, including direct agent and upline/Deputy Director override commissions.
     *
     * @param  Collection<int, Commission>  $commissions
     * @return Collection<int, Commission>
     */
    protected function generateMonthlyRecurringScheduleForDeposit(
        Deposit $deposit,
        ?DepositScheme $scheme,
        Agent $directAgent,
        ?AgentRank $effectiveRank,
        int $exactTenureYear,
        int $tenureMonths,
        CarbonInterface|string|null $depositDate,
        ?User $creator,
        Collection $commissions
    ): Collection {
        $totalMonths = max(1, $tenureMonths > 0 ? $tenureMonths : ($exactTenureYear * 12));
        $baseDate = Carbon::parse($deposit->start_date ?? $deposit->deposit_date ?? now())->startOfDay();
        $totalTenureYears = max(1, (int) ceil($totalMonths / 12));
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $txDate = $depositDate ? Carbon::parse($depositDate)->toDateString() : $baseDate->toDateString();
        $hasExplicitYear1Spot = $this->hasExplicitYear1Spot($scheme, $tenureMonths, $txDate);

        for ($monthIndex = 1; $monthIndex <= $totalMonths; $monthIndex++) {
            $yearNumber = (int) ceil($monthIndex / 12);
            $periodDate = $baseDate->copy()->addMonthsNoOverflow($monthIndex - 1);
            $period = $periodDate->format('Y-m');
            $monthLabel = $periodDate->format('M Y');
            $isYear1 = ($yearNumber === 1);
            $commissionType = $isYear1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;

            $plan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: $deposit,
                year: $yearNumber,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: $commissionType,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: $isYear1 && ! $hasExplicitYear1Spot
            );

            $directNotes = $isYear1
                ? "Year 1 - Month {$monthIndex}/{$totalMonths} ({$monthLabel}) Spot Commission for Deposit {$deposit->deposit_number}"
                : "Year {$yearNumber} - Month {$monthIndex}/{$totalMonths} ({$monthLabel}) Regular Monthly Commission for Deposit {$deposit->deposit_number}";
            $directRemarks = $isYear1
                ? "Month {$monthIndex} of {$totalMonths} ({$monthLabel}) - Spot Commission"
                : "Month {$monthIndex} of {$totalMonths} ({$monthLabel}) - Regular Monthly Commission";
            $selfOverrideNotesPrefix = $isYear1
                ? "Year 1 - Month {$monthIndex}/{$totalMonths} ({$monthLabel}) Regular Override"
                : null;
            $selfOverrideRemarksPrefix = $isYear1
                ? "Month {$monthIndex} of {$totalMonths} ({$monthLabel}) - Regular Override"
                : null;

            $this->persistPlanBundlesForDeposit(
                plan: $plan,
                deposit: $deposit,
                directAgent: $directAgent,
                year: $yearNumber,
                totalTenureYears: $totalTenureYears,
                commissionType: $commissionType,
                period: $period,
                creator: $creator,
                commissions: $commissions,
                allowMultiplePerYear: true,
                directNotes: $directNotes,
                directRemarks: $directRemarks,
                selfOverrideNotesPrefix: $selfOverrideNotesPrefix,
                selfOverrideRemarksPrefix: $selfOverrideRemarksPrefix
            );
        }

        return $commissions;
    }

    /**
     * Generate a yearly commission schedule for Yearly recurring deposits (e.g., Kisan / KSP).
     *
     * Year 1 awards 1 Spot Commission (yearly); Year 2+ awards 1 Regular Commission per year (no monthly splitting).
     *
     * @param  Collection<int, Commission>  $commissions
     * @return Collection<int, Commission>
     */
    protected function generateYearlyRecurringScheduleForDeposit(
        Deposit $deposit,
        ?DepositScheme $scheme,
        Agent $directAgent,
        ?AgentRank $effectiveRank,
        int $exactTenureYear,
        int $tenureMonths,
        CarbonInterface|string|null $depositDate,
        ?User $creator,
        Collection $commissions
    ): Collection {
        $totalYears = max(1, (int) ceil(max(1, $tenureMonths) / 12), $exactTenureYear);
        $baseDate = Carbon::parse($deposit->start_date ?? $deposit->deposit_date ?? now())->startOfDay();
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $txDate = $depositDate ? Carbon::parse($depositDate)->toDateString() : $baseDate->toDateString();
        $hasExplicitYear1Spot = $this->hasExplicitYear1Spot($scheme, $tenureMonths, $txDate);

        for ($year = 1; $year <= $totalYears; $year++) {
            $periodDate = $baseDate->copy()->addYearsNoOverflow($year - 1);
            $period = $periodDate->format('Y-m');
            $yearLabel = $periodDate->format('Y');
            $isYear1 = ($year === 1);
            $commissionType = $isYear1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;

            $plan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: $deposit,
                year: $year,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: $commissionType,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: $isYear1 && ! $hasExplicitYear1Spot
            );

            $directNotes = $isYear1
                ? "Year 1 ({$yearLabel}) Yearly Spot Commission for Deposit {$deposit->deposit_number}"
                : "Year {$year} ({$yearLabel}) Yearly Regular Commission for Deposit {$deposit->deposit_number}";
            $directRemarks = $isYear1
                ? "Year 1 of {$totalYears} ({$yearLabel}) - Spot Commission (Yearly)"
                : "Year {$year} of {$totalYears} ({$yearLabel}) - Yearly Commission (No Monthly)";
            $selfOverrideNotesPrefix = $isYear1
                ? "Year 1 ({$yearLabel}) Yearly Regular Override"
                : null;
            $selfOverrideRemarksPrefix = $isYear1
                ? "Year 1 of {$totalYears} ({$yearLabel}) - Regular Override (Yearly)"
                : null;

            $this->persistPlanBundlesForDeposit(
                plan: $plan,
                deposit: $deposit,
                directAgent: $directAgent,
                year: $year,
                totalTenureYears: $totalYears,
                commissionType: $commissionType,
                period: $period,
                creator: $creator,
                commissions: $commissions,
                allowMultiplePerYear: false,
                directNotes: $directNotes,
                directRemarks: $directRemarks,
                selfOverrideNotesPrefix: $selfOverrideNotesPrefix,
                selfOverrideRemarksPrefix: $selfOverrideRemarksPrefix
            );
        }

        return $commissions;
    }

    /**
     * Persist every bundle (direct, override, and gap) returned by planGapDistribution() for a deposit slot.
     *
     * @param  array{pool_cap: string, total_allocated: string, eligible_ranks_count: int, bundles: array<int, array<string, mixed>>}  $plan
     * @param  Collection<int, Commission>  $commissions
     */
    protected function persistPlanBundlesForDeposit(
        array $plan,
        Deposit $deposit,
        Agent $directAgent,
        int $year,
        int $totalTenureYears,
        string $commissionType,
        string $period,
        ?User $creator,
        Collection $commissions,
        bool $allowMultiplePerYear = false,
        ?string $directNotes = null,
        ?string $directRemarks = null,
        ?string $selfOverrideNotesPrefix = null,
        ?string $selfOverrideRemarksPrefix = null
    ): int {
        $persisted = 0;

        foreach ($plan['bundles'] as $bundle) {
            if (bccomp((string) $bundle['amount'], '0.00', 2) <= 0) {
                continue;
            }

            $isOverride = (bool) ($bundle['is_override'] ?? false);
            $isGap = (bool) ($bundle['is_gap'] ?? false);
            $bundleType = (string) ($bundle['commission_type'] ?? $commissionType);
            $rankComponents = ! $isGap ? ($bundle['direct_components'] ?? null) : null;
            $isSelfOverride = $isOverride && ! $isGap && (int) $bundle['recipient_agent']->id === (int) $directAgent->id;

            $bundleNotes = ! $isOverride ? $directNotes : null;
            $bundleRemarks = ! $isOverride ? $directRemarks : null;
            if ($isSelfOverride && ($selfOverrideNotesPrefix !== null || $selfOverrideRemarksPrefix !== null)) {
                $rangeLabel = is_array($rankComponents) && $rankComponents !== []
                    ? static::formatRankRangesLabel(array_column($rankComponents, 'rank_level'))
                    : 'Override';
                if ($selfOverrideNotesPrefix !== null) {
                    $bundleNotes = "{$selfOverrideNotesPrefix} ({$rangeLabel}) for Deposit {$deposit->deposit_number}";
                }
                if ($selfOverrideRemarksPrefix !== null) {
                    $bundleRemarks = "{$selfOverrideRemarksPrefix} ({$rangeLabel}) at ".(float) $bundle['rate'].'%';
                }
            }

            $comm = $this->calculateAndCreateForDepositYear(
                deposit: $deposit,
                year: $year,
                creator: $creator,
                totalTenureYears: $totalTenureYears,
                targetAgent: $bundle['recipient_agent'],
                isOverride: $isOverride,
                sourceAgent: $isOverride ? $directAgent : null,
                commissionType: $bundleType,
                customRate: (float) $bundle['rate'],
                period: $period,
                customAmount: (float) $bundle['amount'],
                allowMultiplePerYear: $allowMultiplePerYear,
                customNotes: $bundleNotes,
                customRemarks: $bundleRemarks,
                isGap: $isGap,
                missingRanks: $bundle['missing_ranks'] ?? null,
                originalRank: $bundle['original_rank'] ?? null,
                allocationReason: $bundle['allocation_reason'] ?? null,
                ownAllocation: $bundle['own_allocation'] ?? null,
                directComponents: $rankComponents
            );

            if ($comm) {
                $commissions->push($comm);
                $persisted++;
            }
        }

        return $persisted;
    }

    /**
     * Describe a commission ledger entry's schedule slot cleanly for month-based, yearly, and one-time views.
     *
     * @return array{
     *     payout_year: int,
     *     period: string,
     *     period_label: string,
     *     is_monthly: bool,
     *     is_yearly: bool,
     *     month_number: ?int,
     *     month_in_year: ?int,
     *     frequency_label: string,
     *     short_label: string
     * }
     */
    public static function describeScheduleEntry(Commission $commission, ?Deposit $deposit = null): array
    {
        $resolvedDeposit = $deposit ?? ($commission->relationLoaded('deposit') ? $commission->deposit : null);
        $scheme = $resolvedDeposit?->relationLoaded('scheme') ? $resolvedDeposit->scheme : $resolvedDeposit?->scheme;

        $paymentFreq = $scheme?->getPaymentFrequency() ?? PaymentFrequency::OneTime;
        $payoutFreq = $scheme?->getCommissionPayoutFrequency() ?? PaymentFrequency::OneTime;
        $isKsp = (bool) ($scheme?->isKsp() ?? false);

        $rawText = trim((string) ($commission->payout_remarks.' '.$commission->notes));
        $parsedMonthNumber = null;
        if (preg_match('/\bMonth\s+(\d+)\b/i', $rawText, $matches) === 1) {
            $parsedMonthNumber = (int) $matches[1];
        }

        $isYearly = $isKsp || $paymentFreq === PaymentFrequency::Yearly || ($paymentFreq === PaymentFrequency::OneTime && $payoutFreq === PaymentFrequency::Yearly);
        $isMonthly = ! $isYearly && (
            $paymentFreq === PaymentFrequency::Monthly
            || $payoutFreq === PaymentFrequency::Monthly
            || $parsedMonthNumber !== null
        );

        $period = (string) ($commission->period ?? '');
        $periodLabel = $period !== '' ? $period : 'N/A';
        $periodCarbon = null;
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1) {
            $parsedPeriod = Carbon::createFromFormat('!Y-m', $period);
            if ($parsedPeriod !== false) {
                $periodCarbon = $parsedPeriod->startOfMonth();
                $periodLabel = $periodCarbon->format('M Y');
            }
        }

        $monthNumber = $parsedMonthNumber;
        if ($monthNumber === null && $isMonthly && $periodCarbon !== null && $resolvedDeposit) {
            $startRaw = $resolvedDeposit->start_date ?? $resolvedDeposit->deposit_date;
            if ($startRaw) {
                $startMonth = Carbon::parse($startRaw)->startOfMonth();
                if ($periodCarbon->gte($startMonth)) {
                    $monthNumber = (int) $startMonth->diffInMonths($periodCarbon) + 1;
                }
            }
        }

        $payoutYear = max(1, (int) ($commission->payout_year ?? ($monthNumber ? ceil($monthNumber / 12) : 1)));
        $monthInYear = $monthNumber !== null ? ((($monthNumber - 1) % 12) + 1) : null;
        $isMultiYearOneTime = ! $isMonthly && ! $isYearly && ($resolvedDeposit?->getTenureInYears() > 1 || $payoutYear > 1);

        if ($isMonthly) {
            $frequencyLabel = 'Monthly';
            $shortLabel = $monthNumber !== null
                ? "Month {$monthNumber} ({$periodLabel})"
                : ($periodLabel !== 'N/A' ? $periodLabel : "Year {$payoutYear}");
        } elseif ($isYearly || $isMultiYearOneTime) {
            $frequencyLabel = $isYearly ? 'Yearly (No Monthly)' : 'Yearly Schedule';
            $shortLabel = $periodLabel !== 'N/A'
                ? "Year {$payoutYear} ({$periodLabel})"
                : "Year {$payoutYear}";
        } else {
            $frequencyLabel = 'One-Time';
            $shortLabel = $periodLabel !== 'N/A'
                ? "One-Time ({$periodLabel})"
                : "Year {$payoutYear}";
        }

        return [
            'payout_year' => $payoutYear,
            'period' => $period,
            'period_label' => $periodLabel,
            'is_monthly' => $isMonthly,
            'is_yearly' => $isYearly,
            'month_number' => $monthNumber,
            'month_in_year' => $monthInYear,
            'frequency_label' => $frequencyLabel,
            'short_label' => $shortLabel,
        ];
    }

    public function resolveDynamicRule(
        DepositScheme $scheme,
        int $yearNumber = 1,
        ?int $tenureMonths = null,
        ?AgentRank $rank = null,
        ?string $date = null
    ): ?SchemeCommissionRule {
        $targetDate = $date ?? now()->toDateString();
        $rankId = $rank?->id;

        $baseQuery = SchemeCommissionRule::query()
            ->where('deposit_scheme_id', $scheme->id)
            ->effectiveOn($targetDate);

        $query = (clone $baseQuery)->active();

        // If rank is provided:
        if ($rankId) {
            // Priority a: Exact rank, exact year, matching tenure (including explicit inactive check)
            if ($tenureMonths) {
                $exactRule = (clone $baseQuery)->where('rank_id', $rankId)
                    ->where('year_number', $yearNumber)
                    ->where('tenure_months', $tenureMonths)
                    ->first();
                if ($exactRule) {
                    return $exactRule->is_active ? $exactRule : null;
                }
            }

            // Priority b: Exact rank, exact year (any/null tenure, including explicit inactive check)
            $yearRule = (clone $baseQuery)->where('rank_id', $rankId)
                ->where('year_number', $yearNumber)
                ->first();
            if ($yearRule) {
                return $yearRule->is_active ? $yearRule : null;
            }

            // Respect explicit Year N ineligibility in legacy DepositSchemeRankCommission before falling back to Year 1
            $rankYearRule = DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                ->where('rank_id', $rankId)
                ->where('payout_year', $yearNumber)
                ->first();
            if ($rankYearRule) {
                if (! $rankYearRule->is_eligible) {
                    return null;
                }

                return new SchemeCommissionRule([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $rankId,
                    'year_number' => $yearNumber,
                    'tenure_months' => $tenureMonths,
                    'spot_commission_rate' => 0.000,
                    'regular_commission_rate' => (float) $rankYearRule->commission_percentage,
                    'is_active' => true,
                ]);
            }

            // Priority c: For Year N (> 1), fall back cleanly: nearest lower regular year (2..N-1),
            // then Year 1 if it carries a regular rate or no higher year exists, otherwise nearest higher regular year.
            if ($yearNumber > 1) {
                $lowerRegularRule = (clone $query)->where('rank_id', $rankId)
                    ->where('year_number', '>', 1)
                    ->where('year_number', '<', $yearNumber)
                    ->orderByDesc('year_number')
                    ->first();
                if ($lowerRegularRule) {
                    return $lowerRegularRule;
                }

                $year1Rule = (clone $query)->where('rank_id', $rankId)
                    ->where('year_number', 1)
                    ->first();
                if ($year1Rule && (float) $year1Rule->regular_commission_rate > 0) {
                    return $year1Rule;
                }

                $higherRegularRule = (clone $query)->where('rank_id', $rankId)
                    ->where('year_number', '>', $yearNumber)
                    ->orderBy('year_number')
                    ->first();
                if ($higherRegularRule) {
                    return $higherRegularRule;
                }

                if ($year1Rule) {
                    return $year1Rule;
                }
            }
        }

        // Generic scheme rule (no rank_id specified)
        if ($tenureMonths) {
            $rule = (clone $query)->whereNull('rank_id')
                ->where('year_number', $yearNumber)
                ->where('tenure_months', $tenureMonths)
                ->first();
            if ($rule) {
                return $rule;
            }
        }

        $rule = (clone $query)->whereNull('rank_id')
            ->where('year_number', $yearNumber)
            ->first();
        if ($rule) {
            return $rule;
        }

        // Backward compatibility fallback to DepositSchemeRankCommission
        if ($rankId) {
            $rankRule = DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                ->where('rank_id', $rankId)
                ->where('payout_year', 1)
                ->first()
                ?? DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                    ->where('rank_id', $rankId)
                    ->first();

            if ($rankRule && $rankRule->is_eligible) {
                return new SchemeCommissionRule([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $rankId,
                    'year_number' => $yearNumber,
                    'tenure_months' => $tenureMonths,
                    'spot_commission_rate' => 0.000,
                    'regular_commission_rate' => (float) $rankRule->commission_percentage,
                    'is_active' => true,
                ]);
            }
        }

        return null;
    }

    /**
     * Determine the policy year dynamically from installment number and scheme frequency.
     * Completely dynamic with zero hardcoded scheme names or types.
     */
    public function determinePolicyYear(Deposit $deposit, ?int $installmentNumber = null, ?string $paymentDate = null, ?string $dueDate = null): int
    {
        $frequency = $deposit->scheme?->getPaymentFrequency()->value
            ?? strtolower(trim((string) ($deposit->collection_frequency ?? 'one_time')));

        if ($frequency === 'daily' && $deposit->start_date && $dueDate) {
            $startDate = Carbon::parse($deposit->start_date)->startOfDay();
            $contractualDueDate = Carbon::parse($dueDate)->startOfDay();
            if ($contractualDueDate->lt($startDate)) {
                return 1;
            }

            return (int) max(1, (int) floor($startDate->diffInYears($contractualDueDate)) + 1);
        }

        if ($installmentNumber && $installmentNumber > 0) {
            if ($frequency === 'daily' && $deposit->start_date) {
                $startDate = Carbon::parse($deposit->start_date)->startOfDay();
                $contractualDueDate = $startDate->copy()->addDays($installmentNumber - 1);

                return (int) max(1, (int) floor($startDate->diffInYears($contractualDueDate)) + 1);
            }

            $installmentsPerYear = match ($frequency) {
                'daily' => 365,
                'weekly' => 52,
                'monthly' => 12,
                'quarterly' => 4,
                'half_yearly' => 2,
                default => 1, // 'yearly', 'one_time'
            };

            return (int) max(1, (int) ceil($installmentNumber / $installmentsPerYear));
        }

        if ($deposit->start_date && $paymentDate) {
            $years = (int) floor(Carbon::parse($deposit->start_date)->startOfDay()->diffInYears(Carbon::parse($paymentDate)->startOfDay()));

            return (int) max(1, $years + 1);
        }

        return 1;
    }

    /**
     * Automatically calculate and generate pending commission for a deposit for its exact tenure,
     * strictly separating First-Year Spot Commission from Regular Commission into distinct ledger rows,
     * respecting the scheme's Commission Payout Frequency (one_time, yearly, monthly, quarterly, half_yearly),
     * and calculating hierarchical overrides for higher-rank recruiters and Deputy Director.
     *
     * @return Collection<int, Commission>
     */
    public function calculateAndCreateForDeposit(Deposit $deposit, ?User $creator = null): Collection
    {
        $commissions = $this->buildDepositCommissions($deposit, $creator)
            ->unique('id')
            ->values();
        $newlyCreated = $commissions->filter(fn (Commission $c): bool => $c->wasRecentlyCreated)->values();

        if ($newlyCreated->isNotEmpty()) {
            try {
                app(AgentNotificationService::class)->notifyDepositCommissionBatch($deposit, $newlyCreated, $creator);
            } catch (\Throwable $e) {
                Log::warning("Commission batch notification error for deposit {$deposit->deposit_number}: {$e->getMessage()}");
            }
        }

        return $commissions;
    }

    /**
     * Build and persist commissions for a deposit across its configured schedule.
     *
     * @return Collection<int, Commission>
     */
    protected function buildDepositCommissions(Deposit $deposit, ?User $creator = null): Collection
    {
        // Direct commission: Award the eligible lead-generating agent according to priority attribution rules
        $directAgent = $this->resolveLeadGeneratingAgent($deposit);

        if (! $directAgent || ! $directAgent->isActive()) {
            return collect();
        }

        if ((float) $deposit->amount <= 0) {
            return collect();
        }

        $scheme = $deposit->scheme;
        $depositDate = $deposit->deposit_date ?? $deposit->start_date;
        $effectiveRank = $this->getEffectiveRankForAgent($directAgent, $depositDate);
        $exactTenureYear = max(1, $deposit->getTenureInYears());
        $tenureMonths = $deposit->getTenureInMonths();
        $commissions = collect();

        $paymentFreq = $scheme?->getPaymentFrequency() ?? PaymentFrequency::OneTime;
        $isKisanYearly = $paymentFreq === PaymentFrequency::Yearly || ($scheme?->isKsp() ?? false);
        $isMonthlyRecurring = $paymentFreq === PaymentFrequency::Monthly;

        // RD / Monthly recurring deposits generate detailed month-by-month commissions upfront:
        // Year 1 (Months 1-12) = Spot Commission (monthly), Year 2+ (Months 13+) = Regular Commission (monthly).
        if ($isMonthlyRecurring) {
            return $this->generateMonthlyRecurringScheduleForDeposit(
                deposit: $deposit,
                scheme: $scheme,
                directAgent: $directAgent,
                effectiveRank: $effectiveRank,
                exactTenureYear: $exactTenureYear,
                tenureMonths: $tenureMonths,
                depositDate: $depositDate,
                creator: $creator,
                commissions: $commissions
            );
        }

        // Kisan / Yearly recurring deposits generate yearly commissions (no monthly splitting):
        // Year 1 = Spot Commission (yearly), Year 2+ = Regular Commission (yearly).
        if ($isKisanYearly) {
            return $this->generateYearlyRecurringScheduleForDeposit(
                deposit: $deposit,
                scheme: $scheme,
                directAgent: $directAgent,
                effectiveRank: $effectiveRank,
                exactTenureYear: $exactTenureYear,
                tenureMonths: $tenureMonths,
                depositDate: $depositDate,
                creator: $creator,
                commissions: $commissions
            );
        }

        $baseDate = Carbon::parse($depositDate ?? now());
        $year1Period = $baseDate->format('Y-m');
        $txDate = $baseDate->toDateString();
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $scheduleYears = max(1, (int) ceil(max(1, $tenureMonths) / 12), $exactTenureYear);
        $hasExplicitYear1Spot = $this->hasExplicitYear1Spot($scheme, $tenureMonths, $txDate);

        // Resolve dynamic rule for Year 1 (kept for downstream scheduled payout signature compatibility)
        $ruleYear1 = $scheme ? $this->resolveDynamicRule($scheme, 1, $tenureMonths, $this->directRateRank($deposit, $directAgent, 1, $effectiveRank), $depositDate) : null;

        // 1. First-Year commission bundle: Rank 1 Spot Direct + Ranks 2..ownRank Regular Override + Upline/Gap Regular
        $hasYear1Spot = false;
        if ($hasExplicitYear1Spot) {
            $spotPlan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: $deposit,
                year: 1,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: Commission::TYPE_SPOT,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: false
            );

            $hasYear1Spot = $this->persistPlanBundlesForDeposit(
                plan: $spotPlan,
                deposit: $deposit,
                directAgent: $directAgent,
                year: 1,
                totalTenureYears: $scheduleYears,
                commissionType: Commission::TYPE_SPOT,
                period: $year1Period,
                creator: $creator,
                commissions: $commissions
            ) > 0;
        }

        // 2. Regular Commission & Hierarchical Overrides.
        //    - Recurring deposit collection schemes (e.g. RD monthly, Kisan yearly, Pigmy daily):
        //      * Year 1: Rank 1 = Spot Direct; Ranks 2..ownRank = Regular Override (same agent); higher ranks = Regular Override/Gap.
        //      * Year 2+ = Cumulative eligible Ranks 1..ownRank as Regular Direct; higher ranks = Regular Override/Gap.
        //    - One-Time lump-sum schemes (e.g. FD):
        //      * Multi-year schemes or recurring payout frequencies generate all scheduled payouts across Year 1..N.
        //      * Single-year schemes without regular add-on keep single Year 1 distribution (or add Rank 1 Regular on dual-rate schemes).
        $isCollectionRecurring = (bool) $scheme?->isRecurringFrequency();
        $commissionPayoutFreq = $scheme?->getCommissionPayoutFrequency() ?? PaymentFrequency::OneTime;

        $hasMultiYearRules = false;
        if (! $isCollectionRecurring && $scheduleYears > 1 && $scheme) {
            $distinctDynamicYears = $scheme->schemeCommissionRules()
                ->active()
                ->whereBetween('year_number', [1, $scheduleYears])
                ->distinct('year_number')
                ->count('year_number');

            $distinctLegacyYears = $scheme->rankCommissions()
                ->whereBetween('payout_year', [1, $scheduleYears])
                ->where('is_eligible', true)
                ->distinct('payout_year')
                ->count('payout_year');

            $hasMultiYearRules = $distinctDynamicYears > 1 || $distinctLegacyYears > 1;
        }

        if (! $isCollectionRecurring && ($commissionPayoutFreq->isRecurring() || $hasMultiYearRules)) {
            $effectivePayoutFreq = $commissionPayoutFreq->isRecurring()
                ? $commissionPayoutFreq
                : PaymentFrequency::Yearly;

            return $this->generateScheduledPayoutsForDeposit(
                deposit: $deposit,
                directAgent: $directAgent,
                payoutFreq: $effectivePayoutFreq,
                commissions: $commissions,
                creator: $creator,
                exactTenureYear: $scheduleYears,
                tenureMonths: $tenureMonths,
                depositDate: $depositDate,
                ruleYear1: $ruleYear1,
                skipYear1Spot: $hasYear1Spot || $hasExplicitYear1Spot
            );
        }

        // For non-monthly/non-yearly recurring schemes (e.g. daily/weekly/quarterly) where Year 1 Spot
        // was already generated above, opening is Installment #1; later installments pay on collection.
        if ($isCollectionRecurring && $hasYear1Spot) {
            return $commissions;
        }

        $regularYear = $scheduleYears;
        $effectiveCommissionType = ($isCollectionRecurring && $regularYear === 1 && ! $hasYear1Spot)
            ? Commission::TYPE_SPOT
            : Commission::TYPE_REGULAR;

        $finalPlan = $this->planGapDistribution(
            originatingAgent: $directAgent,
            originatingRank: $effectiveRank,
            scheme: $scheme,
            deposit: $deposit,
            year: $regularYear,
            tenureMonths: $tenureMonths,
            baseAmount: $baseAmount,
            commissionType: $effectiveCommissionType,
            transactionDate: $txDate,
            includeDirectBundle: true,
            allowSpotFallbackToRegular: ($effectiveCommissionType === Commission::TYPE_SPOT && ! $hasExplicitYear1Spot),
            year1FacilitatorRegularOnly: ($regularYear === 1 && $hasExplicitYear1Spot)
        );

        $this->persistPlanBundlesForDeposit(
            plan: $finalPlan,
            deposit: $deposit,
            directAgent: $directAgent,
            year: $regularYear,
            totalTenureYears: $scheduleYears,
            commissionType: $effectiveCommissionType,
            period: $year1Period,
            creator: $creator,
            commissions: $commissions
        );

        return $commissions;
    }

    /**
     * Generate multi-year or sub-annual scheduled commission payouts for a one-time lump-sum deposit
     * when Commission Payout Frequency is Yearly, Half-Yearly, Quarterly, or Monthly.
     *
     * @param  Collection<int, Commission>  $commissions
     * @return Collection<int, Commission>
     */
    protected function generateScheduledPayoutsForDeposit(
        Deposit $deposit,
        Agent $directAgent,
        PaymentFrequency $payoutFreq,
        Collection $commissions,
        ?User $creator,
        int $exactTenureYear,
        int $tenureMonths,
        CarbonInterface|string|null $depositDate,
        ?SchemeCommissionRule $ruleYear1,
        bool $skipYear1Spot = false
    ): Collection {
        $scheme = $deposit->scheme;
        $baseDate = Carbon::parse($depositDate ?? now());
        $txDate = $baseDate->toDateString();
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $effectiveRank = $this->getEffectiveRankForAgent($directAgent, $depositDate);
        $scheduleYears = max(1, (int) ceil(max(1, $tenureMonths) / 12), $exactTenureYear);
        $hasExplicitYear1Spot = $this->hasExplicitYear1Spot($scheme, $tenureMonths, $txDate);

        // Yearly (or daily/weekly fallback on lump-sum deposits): generate 1 regular payout per tenure year (Year 1..N)
        if (! in_array($payoutFreq, [PaymentFrequency::Monthly, PaymentFrequency::Quarterly, PaymentFrequency::HalfYearly], true)) {
            for ($yr = 1; $yr <= $scheduleYears; $yr++) {
                $yrPeriod = $baseDate->copy()->addYearsNoOverflow($yr - 1)->format('Y-m');

                $ranSpotPlanForYear1 = false;
                if ($yr === 1 && ! $skipYear1Spot && $hasExplicitYear1Spot) {
                    $spotPlan = $this->planGapDistribution(
                        originatingAgent: $directAgent,
                        originatingRank: $effectiveRank,
                        scheme: $scheme,
                        deposit: $deposit,
                        year: 1,
                        tenureMonths: $tenureMonths,
                        baseAmount: $baseAmount,
                        commissionType: Commission::TYPE_SPOT,
                        transactionDate: $txDate,
                        includeDirectBundle: true,
                        allowSpotFallbackToRegular: false
                    );

                    $this->persistPlanBundlesForDeposit(
                        plan: $spotPlan,
                        deposit: $deposit,
                        directAgent: $directAgent,
                        year: 1,
                        totalTenureYears: $scheduleYears,
                        commissionType: Commission::TYPE_SPOT,
                        period: $yrPeriod,
                        creator: $creator,
                        commissions: $commissions
                    );
                    $ranSpotPlanForYear1 = true;
                }

                $regPlan = $this->planGapDistribution(
                    originatingAgent: $directAgent,
                    originatingRank: $effectiveRank,
                    scheme: $scheme,
                    deposit: $deposit,
                    year: $yr,
                    tenureMonths: $tenureMonths,
                    baseAmount: $baseAmount,
                    commissionType: Commission::TYPE_REGULAR,
                    transactionDate: $txDate,
                    includeDirectBundle: true,
                    allowSpotFallbackToRegular: false,
                    year1FacilitatorRegularOnly: ($yr === 1 && ($skipYear1Spot || $ranSpotPlanForYear1))
                );

                $this->persistPlanBundlesForDeposit(
                    plan: $regPlan,
                    deposit: $deposit,
                    directAgent: $directAgent,
                    year: $yr,
                    totalTenureYears: $scheduleYears,
                    commissionType: Commission::TYPE_REGULAR,
                    period: $yrPeriod,
                    creator: $creator,
                    commissions: $commissions
                );
            }

            return $commissions;
        }

        // Sub-annual (Monthly / Quarterly / Half-Yearly): split each year's regular rate evenly across its periods
        $totalMonths = max(1, $tenureMonths);
        $stepMonths = match ($payoutFreq) {
            PaymentFrequency::Monthly => 1,
            PaymentFrequency::Quarterly => 3,
            PaymentFrequency::HalfYearly => 6,
            default => 12,
        };

        // Ensure Year 1 explicit Spot bundle is generated once before periodic regular slices
        $ranSpotPlanForYear1 = false;
        if (! $skipYear1Spot && $hasExplicitYear1Spot) {
            $spotPlan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: $deposit,
                year: 1,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: Commission::TYPE_SPOT,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: false
            );

            $this->persistPlanBundlesForDeposit(
                plan: $spotPlan,
                deposit: $deposit,
                directAgent: $directAgent,
                year: 1,
                totalTenureYears: $scheduleYears,
                commissionType: Commission::TYPE_SPOT,
                period: $baseDate->format('Y-m'),
                creator: $creator,
                commissions: $commissions
            );
            $ranSpotPlanForYear1 = true;
        }

        for ($yr = 1; $yr <= $scheduleYears; $yr++) {
            $monthsCoveredBefore = ($yr - 1) * 12;
            $monthsInThisYear = min(12, max(1, $totalMonths - $monthsCoveredBefore));
            $slicesInYear = max(1, (int) ceil($monthsInThisYear / $stepMonths));

            $plan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: $deposit,
                year: $yr,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: Commission::TYPE_REGULAR,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: false,
                year1FacilitatorRegularOnly: ($yr === 1 && ($skipYear1Spot || $ranSpotPlanForYear1))
            );

            foreach ($plan['bundles'] as $bundle) {
                if (bccomp((string) $bundle['amount'], '0.00', 2) <= 0) {
                    continue;
                }

                $isOverride = (bool) ($bundle['is_override'] ?? false);
                $isGap = (bool) ($bundle['is_gap'] ?? false);
                $bundleType = (string) ($bundle['commission_type'] ?? Commission::TYPE_REGULAR);
                $slices = $this->splitAndCreateScheduledSlices(
                    deposit: $deposit,
                    targetAgent: $bundle['recipient_agent'],
                    year: $yr,
                    annualRate: (float) $bundle['rate'],
                    slicesInYear: $slicesInYear,
                    monthsCoveredBefore: $monthsCoveredBefore,
                    stepMonths: $stepMonths,
                    baseDate: $baseDate,
                    payoutFreq: $payoutFreq,
                    creator: $creator,
                    totalTenureYears: $scheduleYears,
                    isOverride: $isOverride,
                    sourceAgent: $isOverride ? $directAgent : null,
                    isGap: $isGap,
                    missingRanks: $bundle['missing_ranks'] ?? null,
                    originalRank: $bundle['original_rank'] ?? null,
                    allocationReason: $bundle['allocation_reason'] ?? null,
                    ownAllocation: $bundle['own_allocation'] ?? null,
                    directComponents: ! $isGap ? ($bundle['direct_components'] ?? null) : null,
                    commissionType: $bundleType
                );

                foreach ($slices as $sliceComm) {
                    $commissions->push($sliceComm);
                }
            }
        }

        return $commissions;
    }

    /**
     * Split an annual commission rate into equal periodic slices (Monthly / Quarterly / Half-Yearly) with penny reconciliation.
     *
     * @param  array<int, array<string, mixed>>|null  $missingRanks
     * @param  array<string, mixed>|null  $ownAllocation
     * @param  array<int, array<string, mixed>>|null  $directComponents
     * @return Collection<int, Commission>
     */
    protected function splitAndCreateScheduledSlices(
        Deposit $deposit,
        Agent $targetAgent,
        int $year,
        float $annualRate,
        int $slicesInYear,
        int $monthsCoveredBefore,
        int $stepMonths,
        CarbonInterface $baseDate,
        PaymentFrequency $payoutFreq,
        ?User $creator,
        int $totalTenureYears,
        bool $isOverride,
        ?Agent $sourceAgent,
        bool $isGap = false,
        ?array $missingRanks = null,
        ?AgentRank $originalRank = null,
        ?string $allocationReason = null,
        ?array $ownAllocation = null,
        ?array $directComponents = null,
        string $commissionType = Commission::TYPE_REGULAR
    ): Collection {
        $created = collect();
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $annualRateDecimal = number_format($annualRate, 3, '.', '');
        $annualAmountStr = $this->decimalMulPercent($baseAmount, $annualRateDecimal);
        $annualAmount = (float) $annualAmountStr;
        if ($annualAmount <= 0 || $slicesInYear < 1) {
            return $created;
        }

        $hasBundledGapItems = $isGap && is_array($missingRanks) && $missingRanks !== [];
        $hasBundledDirectItems = ! $isGap && is_array($directComponents) && $directComponents !== [];
        $isSelfOverride = $isOverride && ! $isGap && $sourceAgent !== null && (int) $sourceAgent->id === (int) $targetAgent->id;

        if ($hasBundledGapItems) {
            $componentAnnualSum = '0.00';
            foreach ($missingRanks as $item) {
                $componentAnnualSum = $this->decimalAdd($componentAnnualSum, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
            }
            if (is_array($ownAllocation) && $ownAllocation !== []) {
                $componentAnnualSum = $this->decimalAdd($componentAnnualSum, number_format((float) ($ownAllocation['amount'] ?? 0), 2, '.', ''), 2);
            }
            if (bccomp($componentAnnualSum, '0.00', 2) > 0) {
                $annualAmountStr = $componentAnnualSum;
                $annualAmount = (float) $annualAmountStr;
            }
        } elseif ($hasBundledDirectItems) {
            $componentAnnualSum = '0.00';
            foreach ($directComponents as $item) {
                $componentAnnualSum = $this->decimalAdd($componentAnnualSum, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
            }
            if (bccomp($componentAnnualSum, '0.00', 2) > 0) {
                $annualAmountStr = $componentAnnualSum;
                $annualAmount = (float) $annualAmountStr;
            }
        }

        $sliceRate = (float) $this->roundHalfUpDecimal(bcdiv($annualRateDecimal, (string) $slicesInYear, 6), 3);
        $baseSliceAmountStr = bcdiv($annualAmountStr, (string) $slicesInYear, 2);
        $freqLabel = $payoutFreq->label();
        $allocatedSum = '0.00';

        for ($sliceIdx = 0; $sliceIdx < $slicesInYear; $sliceIdx++) {
            $sliceNum = $sliceIdx + 1;
            $isLastSlice = ($sliceIdx === $slicesInYear - 1);

            $sliceMissingRanks = null;
            if ($hasBundledGapItems) {
                $sliceMissingRanks = $this->scaleMissingRanksForSlice($missingRanks, $slicesInYear, $isLastSlice);
            }

            $sliceOwnAllocation = null;
            if ($isGap && is_array($ownAllocation) && $ownAllocation !== []) {
                $scaledOwn = $this->scaleMissingRanksForSlice([$ownAllocation], $slicesInYear, $isLastSlice);
                $sliceOwnAllocation = $scaledOwn[0] ?? null;
            }

            $sliceDirectComponents = null;
            if ($hasBundledDirectItems) {
                $sliceDirectComponents = $this->scaleMissingRanksForSlice($directComponents, $slicesInYear, $isLastSlice);
            }

            if ($hasBundledGapItems) {
                $sliceRateStr = '0.000';
                $sliceAmountStr = '0.00';
                foreach ($sliceMissingRanks as $item) {
                    $sliceRateStr = bcadd($sliceRateStr, number_format((float) ($item['rate'] ?? 0), 3, '.', ''), 3);
                    $sliceAmountStr = $this->decimalAdd($sliceAmountStr, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
                }
                if (is_array($sliceOwnAllocation) && $sliceOwnAllocation !== []) {
                    $sliceRateStr = bcadd($sliceRateStr, number_format((float) ($sliceOwnAllocation['rate'] ?? 0), 3, '.', ''), 3);
                    $sliceAmountStr = $this->decimalAdd($sliceAmountStr, number_format((float) ($sliceOwnAllocation['amount'] ?? 0), 2, '.', ''), 2);
                }
                $effectiveSliceRate = (float) $sliceRateStr;
            } elseif ($hasBundledDirectItems) {
                $sliceRateStr = '0.000';
                $sliceAmountStr = '0.00';
                foreach ($sliceDirectComponents as $item) {
                    $sliceRateStr = bcadd($sliceRateStr, number_format((float) ($item['rate'] ?? 0), 3, '.', ''), 3);
                    $sliceAmountStr = $this->decimalAdd($sliceAmountStr, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
                }
                $effectiveSliceRate = (float) $sliceRateStr;
            } else {
                $sliceAmountStr = $isLastSlice
                    ? $this->decimalSub($annualAmountStr, $allocatedSum, 2)
                    : $baseSliceAmountStr;
                $effectiveSliceRate = $sliceRate;
            }

            $allocatedSum = $this->decimalAdd($allocatedSum, $sliceAmountStr, 2);
            $sliceAmount = (float) $sliceAmountStr;

            if ($sliceAmount <= 0) {
                continue;
            }

            $slicePeriod = $baseDate->copy()->addMonthsNoOverflow($monthsCoveredBefore + ($sliceIdx * $stepMonths))->format('Y-m');
            $kindLabel = $isGap
                ? 'gap commission'
                : ($isSelfOverride
                    ? 'regular override'
                    : ($isOverride ? 'override commission' : ($commissionType === Commission::TYPE_SPOT ? 'spot commission' : 'commission')));
            $customNotes = $isSelfOverride
                ? "Year {$year} ({$freqLabel} {$sliceNum}/{$slicesInYear}, {$slicePeriod}) {$kindLabel} for Deposit {$deposit->deposit_number}"
                : ($isOverride
                    ? "Year {$year} ({$freqLabel} {$sliceNum}/{$slicesInYear}, {$slicePeriod}) {$kindLabel} from downline Agent {$sourceAgent?->name} for Deposit {$deposit->deposit_number}"
                    : "Year {$year} ({$freqLabel} {$sliceNum}/{$slicesInYear}, {$slicePeriod}) {$kindLabel} for Deposit {$deposit->deposit_number}");
            $customRemarks = $isOverride
                ? "Year {$year} {$freqLabel} {$sliceNum}/{$slicesInYear} ".($isGap ? 'gap' : 'override')." at {$effectiveSliceRate}% ({$annualRate}% p.a.)"
                : "Year {$year} {$freqLabel} {$sliceNum}/{$slicesInYear} at {$effectiveSliceRate}% ({$annualRate}% p.a.)";

            $comm = $this->calculateAndCreateForDepositYear(
                deposit: $deposit,
                year: $year,
                creator: $creator,
                totalTenureYears: $totalTenureYears,
                targetAgent: $targetAgent,
                isOverride: $isOverride,
                sourceAgent: $sourceAgent,
                commissionType: $commissionType,
                customRate: $effectiveSliceRate,
                period: $slicePeriod,
                customAmount: $sliceAmount,
                allowMultiplePerYear: true,
                customNotes: $customNotes,
                customRemarks: $customRemarks,
                isGap: $isGap,
                missingRanks: $sliceMissingRanks,
                originalRank: $originalRank,
                allocationReason: $allocationReason,
                ownAllocation: $sliceOwnAllocation,
                directComponents: $sliceDirectComponents
            );
            if ($comm) {
                $created->push($comm);
            }
        }

        return $created;
    }

    /**
     * Collect eligible upline recruiters, missing-rank gap bundles, and apex Deputy Director
     * with their regular rates for a given year using the unified gap allocation planner.
     *
     * @return array<int, array{
     *     agent: Agent,
     *     regular_rate: float,
     *     is_gap: bool,
     *     missing_ranks: array<int, array<string, mixed>>|null,
     *     original_rank: ?AgentRank,
     *     allocation_reason: ?string
     * }>
     */
    protected function resolveEligibleOverrideAgentsForYear(
        Deposit $deposit,
        int $year,
        Agent $directAgent,
        CarbonInterface|string|null $depositDate
    ): array {
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $effectiveRank = $this->getEffectiveRankForAgent($directAgent, $depositDate);
        $txDate = $depositDate ? Carbon::parse($depositDate)->toDateString() : now()->toDateString();

        $plan = $this->planGapDistribution(
            originatingAgent: $directAgent,
            originatingRank: $effectiveRank,
            scheme: $deposit->scheme,
            deposit: $deposit,
            year: $year,
            tenureMonths: $deposit->getTenureInMonths(),
            baseAmount: $baseAmount,
            commissionType: Commission::TYPE_REGULAR,
            transactionDate: $txDate,
            includeDirectBundle: false,
            allowSpotFallbackToRegular: false
        );

        $result = [];
        foreach ($plan['bundles'] as $bundle) {
            if ((float) $bundle['rate'] <= 0) {
                continue;
            }

            $result[] = [
                'agent' => $bundle['recipient_agent'],
                'regular_rate' => (float) $bundle['rate'],
                'is_gap' => (bool) $bundle['is_gap'],
                'missing_ranks' => $bundle['missing_ranks'],
                'original_rank' => $bundle['original_rank'],
                'allocation_reason' => $bundle['allocation_reason'],
                'own_allocation' => $bundle['own_allocation'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Calculate and generate pending commission for a single year of a deposit's tenure.
     * Supports strict separation between Spot, Regular, Occupied Override, and Gap commissions.
     *
     * @param  array<int, array<string, mixed>>|null  $missingRanks
     * @param  array<string, mixed>|null  $ownAllocation
     * @param  array<int, array<string, mixed>>|null  $directComponents
     */
    public function calculateAndCreateForDepositYear(
        Deposit $deposit,
        int $year,
        ?User $creator = null,
        ?int $totalTenureYears = null,
        ?Agent $targetAgent = null,
        bool $isOverride = false,
        ?Agent $sourceAgent = null,
        string $commissionType = Commission::TYPE_REGULAR,
        ?float $customRate = null,
        ?string $period = null,
        ?float $customAmount = null,
        bool $allowMultiplePerYear = false,
        ?string $customNotes = null,
        ?string $customRemarks = null,
        bool $isGap = false,
        ?array $missingRanks = null,
        ?AgentRank $originalRank = null,
        ?string $allocationReason = null,
        ?array $ownAllocation = null,
        ?array $directComponents = null
    ): ?Commission {
        $agent = $targetAgent ?? $this->resolveLeadGeneratingAgent($deposit);

        if (! $agent || ! $agent->isActive()) {
            return null;
        }

        if ((float) $deposit->amount <= 0) {
            return null;
        }

        $totalYears = $totalTenureYears ?? max(1, $deposit->getTenureInYears());
        $effectivePeriod = $period ?? now()->format('Y-m');
        $transactionDate = ($deposit->deposit_date ?? $deposit->start_date)
            ? Carbon::parse($deposit->deposit_date ?? $deposit->start_date)->toDateString()
            : now()->toDateString();

        // 1. Check if commission already generated for this deposit, agent, commission_type, is_gap, and payout_year (and period if multi-period)
        $isMonthlyDepositSchedule = $period !== null
            && ($deposit->scheme?->getPaymentFrequency() === PaymentFrequency::Monthly);
        $allowMultiplePerYear = $allowMultiplePerYear || $isMonthlyDepositSchedule;

        // The Super Admin has one combined own + gap row per slot, so an already generated own-only row counts too.
        // Keep is_override separated when not combined gap+own so a Year 1 self Regular Override never collides with a direct Regular row.
        $sameKind = fn ($q) => $isGap && $ownAllocation
            ? $q->where('is_override', true)
            : $q->where('is_gap', $isGap)->where('is_override', $isOverride);

        $existingQuery = Commission::where('deposit_id', $deposit->id)
            ->where('agent_id', $agent->id)
            ->where('commission_type', $commissionType)
            ->where($sameKind)
            ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
            ->where(function ($q) use ($year) {
                $q->where('payout_year', $year);
                if ($year === 1) {
                    $q->orWhereNull('payout_year');
                }
            });

        if ($allowMultiplePerYear) {
            $existingQuery->where('period', $effectivePeriod);
        }

        $existing = $existingQuery->first();

        if ($existing) {
            if ($existing->isRejected()) {
                return null;
            }
            if ($existing->payout_year === null && $year === 1) {
                $existing->update(['payout_year' => 1]);
            }

            return $existing;
        }

        $effectiveRank = $this->getEffectiveRankForAgent($agent, $transactionDate);
        $hasDirectComponents = ! $isGap && is_array($directComponents) && $directComponents !== [];
        $allowGenericFallback = ! $isOverride && ! $isGap;
        $rateRank = ($allowGenericFallback && ! $hasDirectComponents)
            ? $this->directRateRank($deposit, $agent, $year, $effectiveRank)
            : $effectiveRank;
        $rule = null;

        if ($customRate === null) {
            if (! $rateRank) {
                return null;
            }
            $rule = $this->findApplicableRuleForDeposit($deposit, $year, $agent, $rateRank, $allowGenericFallback);
            if (! $rule) {
                return null;
            }
            $rate = (float) $rule->rate;
        } else {
            $rate = (float) $customRate;
            if ($rate <= 0 && ($customAmount === null || $customAmount <= 0)) {
                return null;
            }
            if (! $isGap && (! $hasDirectComponents || count($directComponents) === 1)) {
                $lookupRank = $hasDirectComponents ? ($originalRank ?? $rateRank) : $rateRank;
                if ($lookupRank) {
                    $rule = $this->findApplicableRuleForDeposit($deposit, $year, $agent, $lookupRank, $allowGenericFallback);
                }
            }
        }

        if (! $hasDirectComponents && $rateRank && $rateRank->id !== $effectiveRank?->id) {
            $originalRank ??= $rateRank;
            $allocationReason ??= "Year 1 paid at the {$rateRank->name} rate for {$agent->name}.";
        }

        $allocationSlot = $this->buildAllocationSlot(
            CommissionRankAllocation::SOURCE_DEPOSIT,
            (int) $deposit->id,
            $year,
            $commissionType,
            $effectivePeriod,
            $allowMultiplePerYear
        );

        $callback = function () use (
            $deposit, $agent, $effectiveRank, $rule, $year, $totalYears,
            $creator, $isOverride, $sourceAgent, $commissionType, $rate,
            $effectivePeriod, $customAmount, $allowMultiplePerYear, $customNotes,
            $customRemarks, $isGap, $missingRanks, $originalRank, $allocationReason,
            $ownAllocation, $directComponents, $transactionDate, $allocationSlot, $sameKind
        ) {
            $lockedQuery = Commission::where('deposit_id', $deposit->id)
                ->where('agent_id', $agent->id)
                ->where('commission_type', $commissionType)
                ->where($sameKind)
                ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
                ->where(function ($q) use ($year) {
                    $q->where('payout_year', $year);
                    if ($year === 1) {
                        $q->orWhereNull('payout_year');
                    }
                });

            if ($allowMultiplePerYear) {
                $lockedQuery->where('period', $effectivePeriod);
            }

            $existing = $lockedQuery->lockForUpdate()->first();

            if ($existing) {
                if ($existing->isRejected()) {
                    return null;
                }
                if ($existing->payout_year === null && $year === 1) {
                    $existing->update(['payout_year' => 1]);
                }

                return $existing;
            }

            $baseAmountStr = number_format((float) $deposit->amount, 2, '.', '');
            $rateStr = number_format($rate, 3, '.', '');
            $calculatedAmountStr = $customAmount !== null
                ? number_format($customAmount, 2, '.', '')
                : $this->decimalMulPercent($baseAmountStr, $rateStr);

            if (bccomp($calculatedAmountStr, '0.00', 2) < 0) {
                return null;
            }

            $baseAmount = (float) $baseAmountStr;
            $calculatedAmount = (float) $calculatedAmountStr;
            $recipientLevel = $this->getRankOrder($effectiveRank);
            $effectiveSourceAgent = $sourceAgent ?? $agent;
            $allocationType = $isGap
                ? Commission::ALLOCATION_GAP
                : ($isOverride ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT);

            $hasBundledOwn = $isGap && is_array($ownAllocation) && $ownAllocation !== [];
            $singleGapItem = ($isGap && is_array($missingRanks) && count($missingRanks) === 1) ? $missingRanks[0] : null;
            $ownRankObj = $hasBundledOwn ? ($ownAllocation['rank'] ?? $originalRank ?? $effectiveRank) : null;
            $resolvedOriginalRankId = $hasBundledOwn
                ? ($ownRankObj?->id ?? $originalRank?->id ?? $effectiveRank?->id)
                : ($isGap
                    ? ($singleGapItem['rank_id'] ?? null)
                    : ($originalRank?->id ?? $effectiveRank?->id ?? $agent->rank_id));
            $resolvedOriginalLevel = $hasBundledOwn
                ? ($this->getRankOrder($ownRankObj) ?: null)
                : ($isGap
                    ? (isset($singleGapItem['rank_level']) ? (int) $singleGapItem['rank_level'] : null)
                    : ($this->getRankOrder($originalRank ?? $effectiveRank) ?: null));
            $resolvedOriginalName = $hasBundledOwn
                ? ($ownRankObj?->name ?? $originalRank?->name ?? $effectiveRank?->name)
                : ($isGap
                    ? ($singleGapItem['rank_name'] ?? null)
                    : ($originalRank?->name ?? $effectiveRank?->name));

            $missingLabel = ($isGap && is_array($missingRanks) && $missingRanks !== [])
                ? $this->formatRankRangesLabel(array_column($missingRanks, 'rank_level'))
                : '';

            $resolvedReason = $allocationReason ?? (
                $hasBundledOwn
                    ? "Super Admin (Rank {$resolvedOriginalLevel} {$resolvedOriginalName}) + Gap commission for vacant {$missingLabel} allocated to {$agent->name} from originating member {$effectiveSourceAgent->name}."
                    : ($isGap
                        ? "Gap commission for vacant {$missingLabel} allocated to next available eligible higher-ranking member {$agent->name} (Rank {$recipientLevel}".($effectiveRank ? " {$effectiveRank->name}" : '').').'
                        : ($isOverride
                            ? "Occupied rank commission (Rank {$resolvedOriginalLevel}".($resolvedOriginalName ? " {$resolvedOriginalName}" : '').") allocated to {$agent->name} from originating member {$effectiveSourceAgent->name}."
                            : "Direct commission for originating member {$agent->name} (Rank {$recipientLevel}".($effectiveRank ? " {$effectiveRank->name}" : '').').'))
            );

            $commissionNumber = Commission::generateCommissionNumber();
            $typeLabel = $commissionType === Commission::TYPE_SPOT ? 'Spot' : "Year {$year}";
            $isSelfOverride = $isOverride && ! $isGap && (int) $effectiveSourceAgent->id === (int) $agent->id;
            $rankRangeLabel = ($isSelfOverride && is_array($directComponents) && $directComponents !== [])
                ? $this->formatRankRangesLabel(array_column($directComponents, 'rank_level'))
                : '';
            $notes = $customNotes ?? (
                $hasBundledOwn
                    ? "{$typeLabel} Super Admin + Gap commission ({$missingLabel}) from originating member {$effectiveSourceAgent->name} ({$effectiveSourceAgent->member_code}) for Deposit {$deposit->deposit_number}"
                    : ($isGap
                        ? "{$typeLabel} gap commission ({$missingLabel}) from originating member {$effectiveSourceAgent->name} ({$effectiveSourceAgent->member_code}) for Deposit {$deposit->deposit_number}"
                        : ($isSelfOverride
                            ? "{$typeLabel} Regular Override ({$rankRangeLabel}) for Deposit {$deposit->deposit_number}"
                            : ($isOverride
                                ? "{$typeLabel} ({$totalYears}-year deposit) override commission from downline Agent {$effectiveSourceAgent->name} ({$effectiveSourceAgent->member_code}) for Deposit {$deposit->deposit_number}"
                                : ($commissionType === Commission::TYPE_SPOT
                                    ? "Spot commission (Year 1 opening) for Deposit {$deposit->deposit_number}"
                                    : "Tenure Year {$year} ({$totalYears}-year deposit) commission for Deposit {$deposit->deposit_number}"))))
            );

            $payoutRemarks = $customRemarks ?? (
                $hasBundledOwn
                    ? "{$typeLabel} Super Admin + Gap ({$missingLabel}) at {$rate}%"
                    : ($isGap
                        ? "{$typeLabel} gap commission ({$missingLabel}) at {$rate}%"
                        : ($isSelfOverride
                            ? "{$typeLabel} Regular Override ({$rankRangeLabel}) at {$rate}%"
                            : ($isOverride
                                ? "{$typeLabel} override commission at {$rate}%"
                                : ($commissionType === Commission::TYPE_SPOT
                                    ? "Spot commission at {$rate}%"
                                    : "Year {$year} commission at {$rate}%"))))
            );

            try {
                $commission = Commission::create([
                    'commission_number' => $commissionNumber,
                    'commission_id' => $commissionNumber,
                    'agent_id' => $agent->id,
                    'source_agent_id' => $effectiveSourceAgent->id,
                    'branch_id' => $agent->branch_id ?? $deposit->branch_id,
                    'customer_id' => $deposit->customer_id,
                    'lead_id' => $deposit->lead_id,
                    'deposit_id' => $deposit->id,
                    'deposit_scheme_id' => $deposit->deposit_scheme_id,
                    'rule_id' => ($rule instanceof CommissionRule && $rule->exists) ? $rule->id : null,
                    'commission_type' => $commissionType,
                    'is_override' => $isOverride || $isGap,
                    'allocation_type' => $allocationType,
                    'is_gap' => $isGap,
                    'base_amount' => $baseAmount,
                    'rate' => $rate,
                    'commission_rate' => $rate,
                    'calculated_amount' => $calculatedAmount,
                    'commission_amount' => $calculatedAmount,
                    'status' => Commission::STATUS_PENDING,
                    'period' => $effectivePeriod,
                    'transaction_date' => $transactionDate,
                    'created_by' => $creator?->id ?? auth()->id(),
                    'member_code' => $agent->member_code ?? $agent->agent_id,
                    'rank_id' => $effectiveRank?->id ?? $agent->rank_id,
                    'original_rank_id' => $resolvedOriginalRankId,
                    'original_rank_level' => $resolvedOriginalLevel,
                    'original_rank_name' => $resolvedOriginalName,
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                    'recipient_rank_name' => $effectiveRank?->name,
                    'missing_ranks' => ($isGap && is_array($missingRanks) && $missingRanks !== []) ? array_values($missingRanks) : null,
                    'allocation_reason' => $resolvedReason,
                    'payout_year' => $year,
                    'notes' => $notes,
                    'payout_remarks' => $payoutRemarks,
                ]);

                // Persist per-rank allocation snapshot rows enforcing single active allocation per rank & slot
                $this->recordRankAllocationsForCommission(
                    commission: $commission,
                    sourceType: CommissionRankAllocation::SOURCE_DEPOSIT,
                    sourceId: (int) $deposit->id,
                    allocationSlot: $allocationSlot,
                    originatingAgent: $effectiveSourceAgent,
                    recipientAgent: $agent,
                    recipientRank: $effectiveRank,
                    baseAmount: $baseAmountStr,
                    rate: $rateStr,
                    allocatedAmount: $calculatedAmountStr,
                    isGap: $isGap,
                    missingRanks: $missingRanks,
                    originalRank: $originalRank ?? $effectiveRank,
                    allocationReason: $resolvedReason,
                    ownAllocation: $ownAllocation,
                    directComponents: $directComponents
                );
            } catch (UniqueConstraintViolationException $e) {
                throw $e;
            }

            $eventName = $isGap
                ? 'gap_commission_calculated'
                : ($isOverride ? 'deposit_override_commission_calculated' : ($commissionType === Commission::TYPE_SPOT ? 'spot_commission_calculated' : 'deposit_commission_calculated'));

            $eventDesc = $isGap
                ? "Automatically calculated {$typeLabel} gap commission [{$commission->commission_number}] ({$missingLabel}) of ₹".number_format($calculatedAmount, 2)." ({$rate}%) for [{$agent->name}] (Rank {$recipientLevel}) from originating member [{$effectiveSourceAgent->name}] on Deposit [{$deposit->deposit_number}]. Status: PENDING Admin Approval."
                : ($isOverride
                    ? "Automatically calculated {$typeLabel} recruiter override commission [{$commission->commission_number}] of ₹".number_format($calculatedAmount, 2)." ({$rate}%) for Recruiter [{$agent->name}] from downline Agent [{$effectiveSourceAgent->name}] on Deposit [{$deposit->deposit_number}]. Status: PENDING Admin Approval."
                    : "Automatically calculated {$typeLabel} agent commission [{$commission->commission_number}] of ₹".number_format($calculatedAmount, 2)." ({$rate}%) for Agent [{$agent->name}] on Deposit [{$deposit->deposit_number}]. Status: PENDING Admin Approval.");

            AuditLog::record(
                event: $eventName,
                description: $eventDesc,
                auditable: $commission,
                newValues: [
                    'commission_number' => $commission->commission_number,
                    'deposit_id' => $deposit->id,
                    'lead_id' => $deposit->lead_id,
                    'agent_id' => $agent->id,
                    'source_agent_id' => $effectiveSourceAgent->id,
                    'is_override' => $isOverride || $isGap,
                    'is_gap' => $isGap,
                    'allocation_type' => $allocationType,
                    'commission_type' => $commissionType,
                    'original_rank_id' => $resolvedOriginalRankId,
                    'original_rank_level' => $resolvedOriginalLevel,
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                    'missing_ranks' => $isGap ? $missingRanks : null,
                    'allocation_reason' => $resolvedReason,
                    'payout_year' => $year,
                    'period' => $effectivePeriod,
                    'transaction_date' => $transactionDate,
                    'base_amount' => $baseAmount,
                    'rate' => $rate,
                    'calculated_amount' => $calculatedAmount,
                    'status' => Commission::STATUS_PENDING,
                ],
                amount: $calculatedAmount
            );

            return $commission;
        };

        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException $e) {
            $retryQuery = Commission::where('deposit_id', $deposit->id)
                ->where('agent_id', $agent->id)
                ->where('commission_type', $commissionType)
                ->where($sameKind)
                ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
                ->where(function ($q) use ($year) {
                    $q->where('payout_year', $year);
                    if ($year === 1) {
                        $q->orWhereNull('payout_year');
                    }
                });

            if ($allowMultiplePerYear) {
                $retryQuery->where('period', $effectivePeriod);
            }

            $existingAfterRace = $retryQuery->first();
            if ($existingAfterRace) {
                return $existingAfterRace->isRejected() ? null : $existingAfterRace;
            }

            throw $e;
        }
    }

    /**
     * Calculate and generate occupied-rank override commissions AND vacant-rank gap commissions
     * for higher-rank members in the recruitment hierarchy, with Super Admin (Rank 12) fallback.
     *
     * Rules enforced:
     * - Originating member receives their eligible rank commission directly.
     * - Same-rank or lower-rank upline members receive no override.
     * - Missing/inactive/ineligible intermediate ranks pass upward to the next available eligible higher-ranking member.
     * - Remaining unallocated upper-rank commissions fall back to the Super Admin (Rank 12).
     * - Shares of ranks below the originating member go to the Super Admin.
     * - Every eligible rank commission is allocated exactly once within the transaction slot.
     * - Total distributed commission never exceeds the configured commission pool.
     *
     * @return Collection<int, Commission>
     */
    public function calculateAndCreateOverridesForDepositYear(
        Deposit $deposit,
        int $year,
        Agent $directAgent,
        ?User $creator = null,
        ?int $totalTenureYears = null,
        ?string $period = null,
        bool $spotOnly = false,
        string $regularCommissionType = Commission::TYPE_REGULAR,
        bool $allowSpotFallbackToRegular = false,
        bool $allowMultiplePerYear = false,
        bool $skipSpotSlot = false
    ): Collection {
        $overrides = collect();
        $depositDate = $deposit->deposit_date ?? $deposit->start_date;
        $txDate = $depositDate ? Carbon::parse($depositDate)->toDateString() : now()->toDateString();
        $directRank = $this->getEffectiveRankForAgent($directAgent, $txDate);
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $tenureMonths = $deposit->getTenureInMonths();
        $scheme = $deposit->scheme;
        $effectivePeriod = $period ?? now()->format('Y-m');

        $isMonthlyDepositSchedule = $period !== null
            && ($scheme?->getPaymentFrequency() === PaymentFrequency::Monthly);
        $effectiveAllowMultiple = $allowMultiplePerYear || $isMonthlyDepositSchedule;

        $lockKey = 'commission_alloc_dep_'.$deposit->id.'_y'.$year.'_'.($effectiveAllowMultiple ? $effectivePeriod : 'single');

        $execute = function () use (
            $deposit, $year, $directAgent, $directRank, $scheme, $tenureMonths,
            $baseAmount, $txDate, $creator, $totalTenureYears, $effectivePeriod,
            $spotOnly, $regularCommissionType, $allowSpotFallbackToRegular,
            $effectiveAllowMultiple, $skipSpotSlot, &$overrides
        ): void {
            $deferFallbackToRegularStep = ! $spotOnly
                && $regularCommissionType === Commission::TYPE_SPOT
                && $allowSpotFallbackToRegular;

            // 1. Year 1 split slot: Rank 1 Spot Direct + Ranks 2..12 Regular Override/Gap
            $ranSpotSlot = false;
            if ($year === 1 && ! $deferFallbackToRegularStep && ! $skipSpotSlot) {
                $spotPlan = $this->planGapDistribution(
                    originatingAgent: $directAgent,
                    originatingRank: $directRank,
                    scheme: $scheme,
                    deposit: $deposit,
                    year: 1,
                    tenureMonths: $tenureMonths,
                    baseAmount: $baseAmount,
                    commissionType: Commission::TYPE_SPOT,
                    transactionDate: $txDate,
                    includeDirectBundle: false,
                    allowSpotFallbackToRegular: $spotOnly && $allowSpotFallbackToRegular
                );

                foreach ($spotPlan['bundles'] as $bundle) {
                    $bundleType = (string) ($bundle['commission_type'] ?? Commission::TYPE_SPOT);
                    $comm = $this->calculateAndCreateForDepositYear(
                        deposit: $deposit,
                        year: 1,
                        creator: $creator,
                        totalTenureYears: $totalTenureYears,
                        targetAgent: $bundle['recipient_agent'],
                        isOverride: true,
                        sourceAgent: $directAgent,
                        commissionType: $bundleType,
                        customRate: (float) $bundle['rate'],
                        period: $effectivePeriod,
                        customAmount: (float) $bundle['amount'],
                        allowMultiplePerYear: $effectiveAllowMultiple,
                        isGap: (bool) $bundle['is_gap'],
                        missingRanks: $bundle['missing_ranks'],
                        originalRank: $bundle['original_rank'],
                        allocationReason: $bundle['allocation_reason'],
                        ownAllocation: $bundle['own_allocation'] ?? null
                    );
                    if ($comm) {
                        $overrides->push($comm);
                    }
                }
                $ranSpotSlot = true;
            }

            if ($spotOnly) {
                return;
            }

            // 2. Regular slot (or Year 1 fallback slot matching direct agent's commission type)
            $regularPlan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $directRank,
                scheme: $scheme,
                deposit: $deposit,
                year: $year,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmount,
                commissionType: $regularCommissionType === Commission::TYPE_SPOT ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR,
                transactionDate: $txDate,
                includeDirectBundle: false,
                allowSpotFallbackToRegular: $deferFallbackToRegularStep,
                year1FacilitatorRegularOnly: ($year === 1 && $ranSpotSlot)
            );

            foreach ($regularPlan['bundles'] as $bundle) {
                $bundleType = (string) ($bundle['commission_type'] ?? $regularCommissionType);
                $comm = $this->calculateAndCreateForDepositYear(
                    deposit: $deposit,
                    year: $year,
                    creator: $creator,
                    totalTenureYears: $totalTenureYears,
                    targetAgent: $bundle['recipient_agent'],
                    isOverride: true,
                    sourceAgent: $directAgent,
                    commissionType: $bundleType,
                    customRate: (float) $bundle['rate'],
                    period: $effectivePeriod,
                    customAmount: (float) $bundle['amount'],
                    allowMultiplePerYear: $effectiveAllowMultiple,
                    isGap: (bool) $bundle['is_gap'],
                    missingRanks: $bundle['missing_ranks'],
                    originalRank: $bundle['original_rank'],
                    allocationReason: $bundle['allocation_reason'],
                    ownAllocation: $bundle['own_allocation'] ?? null
                );
                if ($comm) {
                    $overrides->push($comm);
                }
            }
        };

        $lock = Cache::lock($lockKey, 10);
        try {
            $lock->block(5, function () use ($execute): void {
                DB::transaction(function () use ($execute): void {
                    $execute();
                });
            });
        } catch (\BadMethodCallException) {
            DB::transaction(function () use ($execute): void {
                $execute();
            });
        }

        return $overrides;
    }

    /**
     * Process dynamic installment/collection payment commission.
     * - Year 1 (all installments in Year 1, e.g. Months 1-12 for RD, Year 1 for Kisan) = Spot Commission.
     * - Year 2+ (installments from 2nd year onwards, e.g. Month 13+ for RD, Year 2+ for Kisan) = Regular Commission.
     * Guarantees idempotency via unique constraints on collection_payment_id + agent_id + commission_type.
     *
     * @return Collection<int, Commission>
     */
    public function processCollectionPaymentCommission(CollectionPayment $payment, ?User $creator = null): Collection
    {
        $deposit = $payment->deposit;
        if (! $deposit) {
            return collect();
        }

        $agent = $payment->agent ?? $this->resolveLeadGeneratingAgent($deposit);
        if (! $agent || ! $agent->isActive()) {
            return collect();
        }

        $paymentAmount = (float) $payment->amount;
        if ($paymentAmount <= 0) {
            return collect();
        }

        $scheme = $deposit->scheme;
        if (! $scheme) {
            return collect();
        }

        $installmentNumber = $payment->collection?->installment_number ?? 1;
        $paymentDate = $payment->payment_date?->toDateString() ?? now()->toDateString();
        $dueDate = $payment->collection?->due_date?->toDateString();
        $policyYear = $this->determinePolicyYear($deposit, $installmentNumber, $paymentDate, $dueDate);
        $tenureMonths = $deposit->getTenureInMonths();
        $effectiveRank = $this->getEffectiveRankForAgent($agent, $paymentDate);
        $hasExplicitYear1Spot = $this->hasExplicitYear1Spot($scheme, $tenureMonths, $paymentDate);
        $effectivePeriod = Carbon::parse($payment->collection?->due_date ?? $paymentDate)->format('Y-m');

        return DB::transaction(function () use (
            $payment, $deposit, $scheme, $agent, $effectiveRank, $creator,
            $policyYear, $installmentNumber, $paymentAmount, $paymentDate,
            $tenureMonths, $hasExplicitYear1Spot, $effectivePeriod
        ) {
            $created = collect();

            // Year 1 installments (e.g. Months 1-12 for RD, Year 1 for Kisan) earn Spot Commission.
            // Year 2+ installments (e.g. Month 13+ for RD, Year 2+ for Kisan) earn Regular Commission.
            $isYear1Spot = ($policyYear === 1) && ($hasExplicitYear1Spot || $scheme->isRecurringFrequency());
            $targetType = $isYear1Spot ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;
            $allowSpotFallback = $isYear1Spot && ! $hasExplicitYear1Spot;

            $commissionPayoutFreq = $scheme->getCommissionPayoutFrequency();
            $depositPayFreq = $scheme->getPaymentFrequency();
            $skipForSchedule = false;

            if ($commissionPayoutFreq === PaymentFrequency::OneTime) {
                $skipForSchedule = Commission::where('deposit_id', $deposit->id)
                    ->where('agent_id', $agent->id)
                    ->where('is_override', false)
                    ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
                    ->lockForUpdate()
                    ->exists();
            } elseif ($commissionPayoutFreq === PaymentFrequency::Yearly && $depositPayFreq !== PaymentFrequency::Yearly) {
                $skipForSchedule = Commission::where('deposit_id', $deposit->id)
                    ->where('agent_id', $agent->id)
                    ->where('is_override', false)
                    ->where('payout_year', $policyYear)
                    ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
                    ->lockForUpdate()
                    ->exists();
            }

            if (! $skipForSchedule) {
                $paymentSlot = $this->buildAllocationSlot(
                    CommissionRankAllocation::SOURCE_COLLECTION_PAYMENT,
                    (int) $payment->id,
                    $policyYear,
                    $targetType
                );
                $paymentAmountStr = number_format($paymentAmount, 2, '.', '');
                $typeLabel = $targetType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';

                // Unified plan allocates direct (including Year 2+ Facilitator + Own Rank) + overrides + gaps
                $gapPlan = $this->planGapDistribution(
                    originatingAgent: $agent,
                    originatingRank: $effectiveRank,
                    scheme: $scheme,
                    deposit: $deposit,
                    year: $policyYear,
                    tenureMonths: $tenureMonths,
                    baseAmount: $paymentAmountStr,
                    commissionType: $targetType,
                    transactionDate: $paymentDate,
                    includeDirectBundle: true,
                    allowSpotFallbackToRegular: $allowSpotFallback
                );

                foreach ($gapPlan['bundles'] as $bundle) {
                    if (bccomp((string) $bundle['amount'], '0.00', 2) <= 0) {
                        continue;
                    }

                    $recipient = $bundle['recipient_agent'];
                    $bundleIsOverride = (bool) ($bundle['is_override'] ?? false);
                    $bundleIsGap = (bool) $bundle['is_gap'];
                    $bundleType = (string) ($bundle['commission_type'] ?? $targetType);
                    $bundleTypeLabel = $bundleType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';
                    $bundleIsSelfOverride = $bundleIsOverride && ! $bundleIsGap && (int) $recipient->id === (int) $agent->id;
                    $bundleSlot = $this->buildAllocationSlot(
                        CommissionRankAllocation::SOURCE_COLLECTION_PAYMENT,
                        (int) $payment->id,
                        $policyYear,
                        $bundleType
                    );

                    $existingBundle = Commission::where('collection_payment_id', $payment->id)
                        ->where('agent_id', $recipient->id)
                        ->where('commission_type', $bundleType)
                        ->where('is_gap', $bundleIsGap)
                        ->where('is_override', $bundleIsOverride)
                        ->lockForUpdate()
                        ->first();

                    if ($existingBundle) {
                        $created->push($existingBundle);

                        continue;
                    }

                    $bundleAmount = (float) $bundle['amount'];
                    $bundleRate = (float) $bundle['rate'];
                    $bundleCommNum = Commission::generateCommissionNumber();
                    $recipientRank = $bundle['recipient_rank'];
                    $recipientLevel = $this->getRankOrder($recipientRank);
                    $bundleOwnAlloc = ($bundleIsGap && is_array($bundle['own_allocation'] ?? null)) ? $bundle['own_allocation'] : null;
                    $ownRankObj = $bundleOwnAlloc['rank'] ?? $bundle['original_rank'] ?? null;
                    $missingLabel = ($bundleIsGap && ! empty($bundle['missing_ranks']))
                        ? $this->formatRankRangesLabel(array_column($bundle['missing_ranks'], 'rank_level'))
                        : '';
                    $singleGapItem = ($bundleIsGap && is_array($bundle['missing_ranks']) && count($bundle['missing_ranks']) === 1)
                        ? $bundle['missing_ranks'][0]
                        : null;
                    $allocationType = $bundleIsGap
                        ? Commission::ALLOCATION_GAP
                        : ($bundleIsOverride ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT);
                    $rankComps = ! $bundleIsGap ? ($bundle['direct_components'] ?? null) : null;
                    $selfOverrideRange = ($bundleIsSelfOverride && is_array($rankComps) && $rankComps !== [])
                        ? $this->formatRankRangesLabel(array_column($rankComps, 'rank_level'))
                        : '';

                    try {
                        $bundleComm = Commission::create([
                            'commission_number' => $bundleCommNum,
                            'commission_id' => $bundleCommNum,
                            'agent_id' => $recipient->id,
                            'source_agent_id' => $agent->id,
                            'branch_id' => $recipient->branch_id ?? $payment->branch_id ?? $deposit->branch_id,
                            'customer_id' => $payment->customer_id ?? $deposit->customer_id,
                            'lead_id' => $deposit->lead_id,
                            'deposit_id' => $deposit->id,
                            'deposit_scheme_id' => $deposit->deposit_scheme_id,
                            'deposit_collection_id' => $payment->deposit_collection_id,
                            'collection_payment_id' => $payment->id,
                            'rule_id' => $bundle['rule_id'] ?? null,
                            'commission_type' => $bundleType,
                            'is_override' => $bundleIsOverride,
                            'allocation_type' => $allocationType,
                            'is_gap' => $bundleIsGap,
                            'base_amount' => $paymentAmount,
                            'rate' => $bundleRate,
                            'commission_rate' => $bundleRate,
                            'calculated_amount' => $bundleAmount,
                            'commission_amount' => $bundleAmount,
                            'status' => Commission::STATUS_PENDING,
                            'period' => $effectivePeriod,
                            'transaction_date' => $paymentDate,
                            'created_by' => $creator?->id ?? auth()->id(),
                            'member_code' => $recipient->member_code ?? $recipient->agent_id,
                            'rank_id' => $recipientRank?->id ?? $recipient->rank_id,
                            'original_rank_id' => $bundleOwnAlloc
                                ? $ownRankObj?->id
                                : ($bundleIsGap ? ($singleGapItem['rank_id'] ?? null) : $bundle['original_rank']?->id),
                            'original_rank_level' => $bundleOwnAlloc
                                ? ($this->getRankOrder($ownRankObj) ?: null)
                                : ($bundleIsGap ? ($singleGapItem['rank_level'] ?? null) : ($this->getRankOrder($bundle['original_rank']) ?: null)),
                            'original_rank_name' => $bundleOwnAlloc
                                ? $ownRankObj?->name
                                : ($bundleIsGap ? ($singleGapItem['rank_name'] ?? null) : $bundle['original_rank']?->name),
                            'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                            'recipient_rank_name' => $recipientRank?->name,
                            'missing_ranks' => $bundleIsGap ? array_values($bundle['missing_ranks']) : null,
                            'allocation_reason' => $bundle['allocation_reason'],
                            'payout_year' => $policyYear,
                            'notes' => ! $bundleIsOverride
                                ? "{$bundleTypeLabel} commission (Year {$policyYear}, installment #{$installmentNumber}) for Deposit {$deposit->deposit_number}"
                                : ($bundleOwnAlloc
                                    ? "Installment #{$installmentNumber} Super Admin + Gap commission ({$missingLabel}) from {$agent->name} for Deposit {$deposit->deposit_number}"
                                    : ($bundleIsGap
                                        ? "Installment #{$installmentNumber} gap commission ({$missingLabel}) from {$agent->name} for Deposit {$deposit->deposit_number}"
                                        : ($bundleIsSelfOverride
                                            ? "Installment #{$installmentNumber} Regular Override ({$selfOverrideRange}) for Deposit {$deposit->deposit_number}"
                                            : "Installment #{$installmentNumber} override commission from {$agent->name} for Deposit {$deposit->deposit_number}"))),
                            'payout_remarks' => ! $bundleIsOverride
                                ? "Year {$policyYear} ".strtolower($bundleTypeLabel)." commission at {$bundleRate}%"
                                : ($bundleOwnAlloc
                                    ? "Year {$policyYear} Super Admin + Gap ({$missingLabel}) at {$bundleRate}%"
                                    : ($bundleIsGap
                                        ? "Year {$policyYear} gap commission ({$missingLabel}) at {$bundleRate}%"
                                        : ($bundleIsSelfOverride
                                            ? "Year {$policyYear} Regular Override ({$selfOverrideRange}) at {$bundleRate}%"
                                            : "Year {$policyYear} override commission at {$bundleRate}%"))),
                        ]);

                        $this->recordRankAllocationsForCommission(
                            commission: $bundleComm,
                            sourceType: CommissionRankAllocation::SOURCE_COLLECTION_PAYMENT,
                            sourceId: (int) $payment->id,
                            allocationSlot: $bundleSlot,
                            originatingAgent: $agent,
                            recipientAgent: $recipient,
                            recipientRank: $recipientRank,
                            baseAmount: $paymentAmountStr,
                            rate: (string) $bundle['rate'],
                            allocatedAmount: (string) $bundle['amount'],
                            isGap: $bundleIsGap,
                            missingRanks: $bundle['missing_ranks'],
                            originalRank: $bundle['original_rank'],
                            allocationReason: $bundle['allocation_reason'],
                            ownAllocation: $bundleOwnAlloc,
                            directComponents: $rankComps
                        );

                        AuditLog::record(
                            event: $bundleIsGap
                                ? 'gap_commission_calculated'
                                : ($bundleIsOverride ? 'deposit_override_commission_calculated' : 'deposit_commission_calculated'),
                            description: "Calculated installment #{$installmentNumber} ".($bundleIsGap ? "gap commission ({$missingLabel})" : ($bundleIsOverride ? 'override commission' : 'direct commission'))." [{$bundleComm->commission_number}] of ₹".number_format($bundleAmount, 2)." ({$bundleRate}%) for [{$recipient->name}] on Deposit [{$deposit->deposit_number}].",
                            auditable: $bundleComm,
                            newValues: [
                                'commission_number' => $bundleComm->commission_number,
                                'collection_payment_id' => $payment->id,
                                'deposit_id' => $deposit->id,
                                'lead_id' => $deposit->lead_id,
                                'agent_id' => $recipient->id,
                                'source_agent_id' => $agent->id,
                                'is_gap' => $bundleIsGap,
                                'allocation_type' => $bundleComm->allocation_type,
                                'missing_ranks' => $bundleIsGap ? $bundle['missing_ranks'] : null,
                                'allocation_reason' => $bundle['allocation_reason'],
                                'rate' => $bundleRate,
                                'calculated_amount' => $bundleAmount,
                            ],
                            amount: $bundleAmount
                        );

                        $created->push($bundleComm);
                    } catch (UniqueConstraintViolationException) {
                        $existingRace = Commission::where('collection_payment_id', $payment->id)
                            ->where('agent_id', $recipient->id)
                            ->where('commission_type', $bundleType)
                            ->where('is_gap', $bundleIsGap)
                            ->where('is_override', $bundleIsOverride)
                            ->first();
                        if ($existingRace) {
                            $created->push($existingRace);
                        }
                    }
                }
            }

            $newlyCreated = $created->filter(fn (Commission $c): bool => $c->wasRecentlyCreated)->values();
            foreach ($newlyCreated as $newComm) {
                try {
                    app(AgentNotificationService::class)->notifyCommissionEvent($newComm, 'created', performedBy: $creator);
                } catch (\Throwable $e) {
                    Log::warning("Collection payment commission notification error: {$e->getMessage()}");
                }
            }

            return $created;
        });
    }

    /**
     * Installment commission goes to the same agent the deposit's commission was generated for,
     * otherwise the lead generator and the deposit agent are both paid.
     */
    protected function installmentCommissionAgent(DepositCollection $collection): ?Agent
    {
        $deposit = $collection->deposit;

        return ($deposit ? $this->resolveLeadGeneratingAgent($deposit) : null) ?? $collection->agent;
    }

    /**
     * Validate commission eligibility for a collection.
     */
    public function isEligibleForCommission(DepositCollection $collection): array
    {
        // 1. Agent must exist and be active
        $agent = $this->installmentCommissionAgent($collection);
        if (! $agent || $agent->status !== 'active') {
            return ['eligible' => false, 'reason' => 'Agent is inactive or not assigned.', 'rule' => null];
        }

        // 2. Customer relationship must be active
        $customer = $collection->customer;
        if (! $customer || $customer->status !== 'ACTIVE') {
            return ['eligible' => false, 'reason' => 'Customer is not active.', 'rule' => null];
        }

        // 3. Deposit must be active
        $deposit = $collection->deposit;
        if (! $deposit || ! $deposit->isActive()) {
            return ['eligible' => false, 'reason' => 'Deposit is not active.', 'rule' => null];
        }

        // 4. Collection must not be cancelled
        if ($collection->isCancelled()) {
            return ['eligible' => false, 'reason' => 'Collection is cancelled.', 'rule' => null];
        }

        // 5. Collection must have paid amount > 0
        if ((float) $collection->paid_amount <= 0) {
            return ['eligible' => false, 'reason' => 'No payment recorded for this collection.', 'rule' => null];
        }

        // 6. Duplicate check: commission must not have already been generated (or manually rejected) for this collection
        $alreadyGenerated = Commission::where('deposit_collection_id', $collection->id)
            ->where('agent_id', $agent->id)
            ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
            ->exists();
        if ($alreadyGenerated) {
            return ['eligible' => false, 'reason' => 'Commission has already been generated for this collection.', 'rule' => null];
        }

        // 6b. Respect scheme commission payout frequency limits for recurring collection schemes
        $scheme = $deposit->scheme;
        if ($scheme) {
            $commissionPayoutFreq = $scheme->getCommissionPayoutFrequency();
            $depositPayFreq = $scheme->getPaymentFrequency();
            $policyYear = $this->determinePolicyYear($deposit, $collection->installment_number ?? 1, $collection->collection_date?->toDateString());
            $isUnlinkedFirstInstallment = (int) ($collection->installment_number ?? 1) <= 1
                && Commission::where('deposit_id', $deposit->id)
                    ->where('agent_id', $agent->id)
                    ->where('is_override', false)
                    ->whereNull('deposit_collection_id')
                    ->where('status', '!=', Commission::STATUS_REJECTED)
                    ->exists();

            if (! $isUnlinkedFirstInstallment) {
                if ($commissionPayoutFreq === PaymentFrequency::OneTime) {
                    $hasOneTimeComm = Commission::where('deposit_id', $deposit->id)
                        ->where('agent_id', $agent->id)
                        ->where('is_override', false)
                        ->where('status', '!=', Commission::STATUS_REJECTED)
                        ->exists();

                    if ($hasOneTimeComm) {
                        return ['eligible' => false, 'reason' => 'Commission payout is set to One Time and has already been generated for this deposit.', 'rule' => null];
                    }
                } elseif ($commissionPayoutFreq === PaymentFrequency::Yearly && $depositPayFreq !== PaymentFrequency::Yearly) {
                    $hasYearComm = Commission::where('deposit_id', $deposit->id)
                        ->where('agent_id', $agent->id)
                        ->where('is_override', false)
                        ->where('payout_year', $policyYear)
                        ->where('status', '!=', Commission::STATUS_REJECTED)
                        ->exists();

                    if ($hasYearComm) {
                        return ['eligible' => false, 'reason' => "Yearly commission for Year {$policyYear} has already been generated for this deposit.", 'rule' => null];
                    }
                }
            }
        }

        // 7. Applicable rule must exist and be active
        $rule = $this->findApplicableRule($collection);
        if (! $rule || ! $rule->isActive()) {
            return ['eligible' => false, 'reason' => 'No active applicable commission rule found.', 'rule' => null];
        }

        return ['eligible' => true, 'reason' => null, 'rule' => $rule];
    }

    /**
     * Generate commission for an eligible collection.
     * - Year 1 installments (e.g. Months 1-12 for RD, Year 1 for Kisan) = Spot Commission.
     * - Year 2+ installments (e.g. Month 13+ for RD, Year 2+ for Kisan) = Regular Commission.
     *
     * @throws ValidationException
     */
    public function generateForCollection(
        DepositCollection $collection,
        ?CommissionRule $rule = null,
        ?User $creator = null
    ): Commission {
        $eligibility = $this->isEligibleForCommission($collection);

        if (! $eligibility['eligible']) {
            throw ValidationException::withMessages([
                'collection' => $eligibility['reason'] ?? 'Collection is not eligible for commission generation.',
            ]);
        }

        $activeRule = $rule ?? $eligibility['rule'];
        if (! $activeRule || ! $activeRule->isActive()) {
            throw ValidationException::withMessages([
                'rule' => 'Applicable commission rule is invalid or inactive.',
            ]);
        }

        $deposit = $collection->deposit;
        $policyYear = $this->determinePolicyYear(
            $deposit,
            $collection->installment_number ?? 1,
            $collection->collection_date?->toDateString(),
            $collection->due_date?->toDateString()
        );

        return DB::transaction(function () use ($collection, $deposit, $activeRule, $rule, $creator, $policyYear) {
            // Lock collection to prevent concurrent duplicate generation
            $lockedColl = DepositCollection::where('id', $collection->id)->lockForUpdate()->firstOrFail();
            $directAgent = $this->installmentCommissionAgent($lockedColl);

            // Re-check duplicate inside transaction lock
            $existing = Commission::where('deposit_collection_id', $lockedColl->id)
                ->where('agent_id', $directAgent?->id)
                ->where(fn ($q) => $this->applyActiveOrManuallyRejectedConstraint($q))
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            // Upfront scheduled commissions (e.g., RD Monthly Months 1..24, Kisan Yearly Years 1..N, or Installment #1 Spot)
            // may already exist for this installment/period. Link that unlinked commission to this collection instead of creating duplicates.
            $installmentNo = max(1, (int) ($lockedColl->installment_number ?? 1));
            $collPeriod = Carbon::parse($lockedColl->due_date ?? $lockedColl->collection_date ?? now())->format('Y-m');

            $scheduledComm = Commission::where('deposit_id', $lockedColl->deposit_id)
                ->where('agent_id', $directAgent?->id)
                ->where('is_override', false)
                ->whereNull('deposit_collection_id')
                ->where('status', '!=', Commission::STATUS_REJECTED)
                ->where(function ($q) use ($collPeriod, $installmentNo, $policyYear) {
                    $q->where(function ($pq) use ($collPeriod, $policyYear) {
                        $pq->where('payout_year', $policyYear)
                            ->where('period', $collPeriod);
                    })->orWhere('notes', 'like', "%Month {$installmentNo}/%");
                })
                ->orderBy('payout_year')
                ->orderBy('period')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($scheduledComm) {
                $scheduledComm->update(['deposit_collection_id' => $lockedColl->id]);

                return $scheduledComm;
            }

            if ($installmentNo <= 1) {
                $openingComm = Commission::where('deposit_id', $lockedColl->deposit_id)
                    ->where('agent_id', $directAgent?->id)
                    ->where('is_override', false)
                    ->whereNull('deposit_collection_id')
                    ->where('status', '!=', Commission::STATUS_REJECTED)
                    ->orderBy('payout_year')
                    ->orderBy('period')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($openingComm) {
                    $openingComm->update(['deposit_collection_id' => $lockedColl->id]);

                    return $openingComm;
                }
            }

            // Determine calculation base
            $baseAmount = ($activeRule->calculation_basis === CommissionRule::BASIS_DEPOSIT_AMOUNT)
                ? (float) $lockedColl->deposit->amount
                : (float) $lockedColl->paid_amount;

            $baseAmountStr = number_format($baseAmount, 2, '.', '');
            $collDate = $lockedColl->collection_date?->toDateString() ?? now()->toDateString();
            $directRank = $directAgent ? $this->getEffectiveRankForAgent($directAgent, $collDate) : null;
            $hasExplicitYear1Spot = $deposit->scheme ? $this->hasExplicitYear1Spot($deposit->scheme, $deposit->getTenureInMonths(), $collDate) : false;
            $isYear1Spot = ($policyYear === 1) && ($rule === null) && ($hasExplicitYear1Spot || (bool) $deposit->scheme?->isRecurringFrequency());
            $commissionType = $isYear1Spot ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;
            $typeLabel = $commissionType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';
            $effectivePeriod = $collPeriod;
            $collSlot = $this->buildAllocationSlot(
                CommissionRankAllocation::SOURCE_COLLECTION,
                (int) $lockedColl->id,
                $policyYear,
                $commissionType
            );

            // When using scheme-configured rules (no explicit manual rule override), route BOTH direct
            // (including Year 2+ Facilitator + Own Rank) AND upline/gap bundles through planGapDistribution()
            if ($rule === null && $directAgent && $deposit->scheme) {
                $gapPlan = $this->planGapDistribution(
                    originatingAgent: $directAgent,
                    originatingRank: $directRank,
                    scheme: $deposit->scheme,
                    deposit: $deposit,
                    year: $policyYear,
                    tenureMonths: $deposit->getTenureInMonths(),
                    baseAmount: $baseAmountStr,
                    commissionType: $commissionType,
                    transactionDate: $collDate,
                    includeDirectBundle: true,
                    allowSpotFallbackToRegular: $isYear1Spot && ! $hasExplicitYear1Spot
                );

                $createdList = collect();
                $primaryComm = null;

                foreach ($gapPlan['bundles'] as $bundle) {
                    if (bccomp((string) $bundle['amount'], '0.00', 2) <= 0) {
                        continue;
                    }

                    $recipient = $bundle['recipient_agent'];
                    $bundleIsOverride = (bool) ($bundle['is_override'] ?? false);
                    $bundleIsGap = (bool) $bundle['is_gap'];
                    $bundleType = (string) ($bundle['commission_type'] ?? $commissionType);
                    $bundleTypeLabel = $bundleType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';
                    $bundleIsSelfOverride = $bundleIsOverride && ! $bundleIsGap && (int) $recipient->id === (int) $directAgent->id;
                    $bundleSlot = $this->buildAllocationSlot(
                        CommissionRankAllocation::SOURCE_COLLECTION,
                        (int) $lockedColl->id,
                        $policyYear,
                        $bundleType
                    );
                    $bundleAmount = (float) $bundle['amount'];
                    $bundleRate = (float) $bundle['rate'];
                    $bundleCommNum = Commission::generateCommissionNumber();
                    $recipientRank = $bundle['recipient_rank'];
                    $recipientLevel = $this->getRankOrder($recipientRank);
                    $bundleOwnAlloc = ($bundleIsGap && is_array($bundle['own_allocation'] ?? null)) ? $bundle['own_allocation'] : null;
                    $ownRankObj = $bundleOwnAlloc['rank'] ?? $bundle['original_rank'] ?? null;
                    $missingLabel = ($bundleIsGap && ! empty($bundle['missing_ranks']))
                        ? $this->formatRankRangesLabel(array_column($bundle['missing_ranks'], 'rank_level'))
                        : '';
                    $singleGapItem = ($bundleIsGap && is_array($bundle['missing_ranks']) && count($bundle['missing_ranks']) === 1)
                        ? $bundle['missing_ranks'][0]
                        : null;
                    $allocationType = $bundleIsGap
                        ? Commission::ALLOCATION_GAP
                        : ($bundleIsOverride ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT);
                    $rankComps = ! $bundleIsGap ? ($bundle['direct_components'] ?? null) : null;
                    $selfOverrideRange = ($bundleIsSelfOverride && is_array($rankComps) && $rankComps !== [])
                        ? $this->formatRankRangesLabel(array_column($rankComps, 'rank_level'))
                        : '';

                    $resolvedOriginalRankId = $bundleOwnAlloc
                        ? $ownRankObj?->id
                        : ($bundleIsGap ? ($singleGapItem['rank_id'] ?? null) : $bundle['original_rank']?->id);
                    $resolvedOriginalRankLevel = $bundleOwnAlloc
                        ? ($this->getRankOrder($ownRankObj) ?: null)
                        : ($bundleIsGap ? ($singleGapItem['rank_level'] ?? null) : ($this->getRankOrder($bundle['original_rank']) ?: null));
                    $resolvedOriginalRankName = $bundleOwnAlloc
                        ? $ownRankObj?->name
                        : ($bundleIsGap ? ($singleGapItem['rank_name'] ?? null) : $bundle['original_rank']?->name);

                    $bundleComm = Commission::create([
                        'commission_number' => $bundleCommNum,
                        'commission_id' => $bundleCommNum,
                        'agent_id' => $recipient->id,
                        'source_agent_id' => $directAgent->id,
                        'branch_id' => $recipient->branch_id ?? $lockedColl->branch_id,
                        'customer_id' => $lockedColl->customer_id,
                        'lead_id' => $deposit->lead_id,
                        'deposit_id' => $lockedColl->deposit_id,
                        'deposit_scheme_id' => $deposit->deposit_scheme_id,
                        'deposit_collection_id' => $lockedColl->id,
                        'rule_id' => $bundle['rule_id'] ?? null,
                        'commission_type' => $bundleType,
                        'is_override' => $bundleIsOverride,
                        'allocation_type' => $allocationType,
                        'is_gap' => $bundleIsGap,
                        'payout_year' => $policyYear,
                        'base_amount' => $baseAmount,
                        'rate' => $bundleRate,
                        'commission_rate' => $bundleRate,
                        'calculated_amount' => $bundleAmount,
                        'commission_amount' => $bundleAmount,
                        'status' => Commission::STATUS_PENDING,
                        'period' => $effectivePeriod,
                        'transaction_date' => $collDate,
                        'created_by' => $creator?->id ?? auth()->id(),
                        'member_code' => $recipient->member_code ?? $recipient->agent_id,
                        'rank_id' => $recipientRank?->id ?? $recipient->rank_id,
                        'original_rank_id' => $resolvedOriginalRankId,
                        'original_rank_level' => $resolvedOriginalRankLevel,
                        'original_rank_name' => $resolvedOriginalRankName,
                        'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                        'recipient_rank_name' => $recipientRank?->name,
                        'missing_ranks' => $bundleIsGap ? array_values($bundle['missing_ranks']) : null,
                        'allocation_reason' => $bundle['allocation_reason'],
                        'notes' => ! $bundleIsOverride
                            ? "{$bundleTypeLabel} commission (Year {$policyYear}, installment #{$lockedColl->installment_number}) for Deposit {$deposit->deposit_number}"
                            : ($bundleOwnAlloc
                                ? "{$bundleTypeLabel} Super Admin + Gap commission ({$missingLabel}, Collection [{$lockedColl->collection_number}]) from {$directAgent->name}"
                                : ($bundleIsGap
                                    ? "{$bundleTypeLabel} gap commission ({$missingLabel}, Collection [{$lockedColl->collection_number}]) from {$directAgent->name}"
                                    : ($bundleIsSelfOverride
                                        ? "Year {$policyYear} Regular Override ({$selfOverrideRange}, Collection [{$lockedColl->collection_number}]) for Deposit {$deposit->deposit_number}"
                                        : "{$bundleTypeLabel} override commission (Collection [{$lockedColl->collection_number}]) from {$directAgent->name}"))),
                        'payout_remarks' => ! $bundleIsOverride
                            ? "{$bundleTypeLabel} commission at {$bundleRate}%"
                            : ($bundleOwnAlloc
                                ? "{$bundleTypeLabel} Super Admin + Gap ({$missingLabel}) at {$bundleRate}%"
                                : ($bundleIsGap
                                    ? "{$bundleTypeLabel} gap commission ({$missingLabel}) at {$bundleRate}%"
                                    : ($bundleIsSelfOverride
                                        ? "Year {$policyYear} Regular Override ({$selfOverrideRange}) at {$bundleRate}%"
                                        : "{$bundleTypeLabel} override commission at {$bundleRate}%"))),
                    ]);

                    $this->recordRankAllocationsForCommission(
                        commission: $bundleComm,
                        sourceType: CommissionRankAllocation::SOURCE_COLLECTION,
                        sourceId: (int) $lockedColl->id,
                        allocationSlot: $bundleSlot,
                        originatingAgent: $directAgent,
                        recipientAgent: $recipient,
                        recipientRank: $recipientRank,
                        baseAmount: $baseAmountStr,
                        rate: (string) $bundle['rate'],
                        allocatedAmount: (string) $bundle['amount'],
                        isGap: $bundleIsGap,
                        missingRanks: $bundle['missing_ranks'],
                        originalRank: $bundle['original_rank'],
                        allocationReason: $bundle['allocation_reason'],
                        ownAllocation: $bundleOwnAlloc,
                        directComponents: $rankComps
                    );

                    AuditLog::record(
                        event: $bundleIsGap
                            ? 'gap_commission_calculated'
                            : ($bundleIsOverride ? 'deposit_override_commission_calculated' : 'commission_generated'),
                        description: 'Generated collection '.($bundleIsGap ? "gap commission ({$missingLabel})" : ($bundleIsOverride ? 'override commission' : 'direct commission'))." [{$bundleComm->commission_number}] of ₹".number_format($bundleAmount, 2)." for [{$recipient->name}] from Collection [{$lockedColl->collection_number}].",
                        auditable: $bundleComm,
                        newValues: [
                            'commission_number' => $bundleComm->commission_number,
                            'deposit_collection_id' => $lockedColl->id,
                            'agent_id' => $recipient->id,
                            'source_agent_id' => $directAgent->id,
                            'is_gap' => $bundleIsGap,
                            'allocation_type' => $bundleComm->allocation_type,
                            'original_rank_id' => $resolvedOriginalRankId,
                            'original_rank_level' => $resolvedOriginalRankLevel,
                            'missing_ranks' => $bundleIsGap ? $bundle['missing_ranks'] : null,
                            'allocation_reason' => $bundle['allocation_reason'],
                            'rate' => $bundleRate,
                            'calculated_amount' => $bundleAmount,
                        ],
                        amount: $bundleAmount
                    );

                    if (! $bundleIsOverride) {
                        $primaryComm = $bundleComm;
                    }
                    $createdList->push($bundleComm);
                }

                $returnComm = $primaryComm ?? $createdList->first();
                if (! $returnComm) {
                    throw ValidationException::withMessages([
                        'collection' => 'No eligible commission allocation was configured for this collection.',
                    ]);
                }

                try {
                    app(AgentNotificationService::class)->notifyCommissionEvent($returnComm, 'created', performedBy: $creator);
                } catch (\Throwable $e) {
                    Log::warning("Collection commission notification error: {$e->getMessage()}");
                }

                return $returnComm;
            }

            // Explicit manual rule override path (direct single-rule calculation)
            $effectiveRate = (float) $activeRule->rate;
            $rateStr = number_format($effectiveRate, 3, '.', '');
            $calculatedAmountStr = number_format($activeRule->calculateCommission($baseAmount), 2, '.', '');
            $calculatedAmount = (float) $calculatedAmountStr;

            if (bccomp($calculatedAmountStr, '0.00', 2) < 0) {
                throw ValidationException::withMessages([
                    'calculated_amount' => 'Calculated commission amount cannot be negative.',
                ]);
            }

            $commissionNumber = Commission::generateCommissionNumber();
            $directLevel = $this->getRankOrder($directRank);
            $collReason = "Direct {$typeLabel} collection commission for {$directAgent?->name} (Rank {$directLevel}".($directRank ? " {$directRank->name}" : '').") from Collection [{$lockedColl->collection_number}].";

            $commission = Commission::create([
                'commission_number' => $commissionNumber,
                'commission_id' => $commissionNumber,
                'agent_id' => $directAgent?->id,
                'source_agent_id' => $directAgent?->id,
                'branch_id' => $lockedColl->branch_id,
                'customer_id' => $lockedColl->customer_id,
                'lead_id' => $deposit->lead_id,
                'deposit_id' => $lockedColl->deposit_id,
                'deposit_scheme_id' => $lockedColl->deposit->deposit_scheme_id,
                'deposit_collection_id' => $lockedColl->id,
                'rule_id' => ($activeRule instanceof CommissionRule && $activeRule->exists) ? $activeRule->id : null,
                'commission_type' => $commissionType,
                'is_override' => false,
                'allocation_type' => Commission::ALLOCATION_DIRECT,
                'is_gap' => false,
                'payout_year' => $policyYear,
                'base_amount' => $baseAmount,
                'rate' => $effectiveRate,
                'commission_rate' => $effectiveRate,
                'calculated_amount' => $calculatedAmount,
                'commission_amount' => $calculatedAmount,
                'status' => Commission::STATUS_PENDING,
                'period' => $effectivePeriod,
                'transaction_date' => $collDate,
                'created_by' => $creator?->id ?? auth()->id(),
                'member_code' => $directAgent?->member_code ?? $directAgent?->agent_id,
                'rank_id' => $directRank?->id ?? $directAgent?->rank_id,
                'original_rank_id' => $directRank?->id,
                'original_rank_level' => $directLevel > 0 ? $directLevel : null,
                'original_rank_name' => $directRank?->name,
                'recipient_rank_level' => $directLevel > 0 ? $directLevel : null,
                'recipient_rank_name' => $directRank?->name,
                'allocation_reason' => $collReason,
                'notes' => "{$typeLabel} commission (Year {$policyYear}, installment #{$lockedColl->installment_number}) for Deposit {$deposit->deposit_number}",
                'payout_remarks' => "{$typeLabel} commission at {$effectiveRate}%",
            ]);

            if ($directAgent) {
                $this->recordRankAllocationsForCommission(
                    commission: $commission,
                    sourceType: CommissionRankAllocation::SOURCE_COLLECTION,
                    sourceId: (int) $lockedColl->id,
                    allocationSlot: $collSlot,
                    originatingAgent: $directAgent,
                    recipientAgent: $directAgent,
                    recipientRank: $directRank,
                    baseAmount: $baseAmountStr,
                    rate: $rateStr,
                    allocatedAmount: $calculatedAmountStr,
                    isGap: false,
                    missingRanks: null,
                    originalRank: $directRank,
                    allocationReason: $collReason
                );
            }

            AuditLog::record(
                event: 'commission_generated',
                description: "Generated commission [{$commission->commission_number}] of ₹".number_format($calculatedAmount, 2)." for Agent [{$directAgent?->name}] from Collection [{$lockedColl->collection_number}]. Rule: {$activeRule->name}.",
                auditable: $commission,
                newValues: [
                    'commission_number' => $commission->commission_number,
                    'agent_id' => $commission->agent_id,
                    'source_agent_id' => $commission->source_agent_id,
                    'allocation_type' => Commission::ALLOCATION_DIRECT,
                    'is_gap' => false,
                    'base_amount' => $baseAmount,
                    'rate' => $effectiveRate,
                    'calculated_amount' => $calculatedAmount,
                    'rule_id' => $activeRule->id,
                    'status' => Commission::STATUS_PENDING,
                ],
                amount: $calculatedAmount
            );

            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($commission, 'created', performedBy: $creator);
            } catch (\Throwable $e) {
                Log::warning("Collection commission notification error: {$e->getMessage()}");
            }

            return $commission;
        });
    }

    /**
     * Generate commissions (direct + upline overrides/gaps) for a verified standalone
     * Pigmi / Daily Deposit collection whose Pigmi account is linked to a DD scheme
     * (without a linked Deposit record — linked DD deposits earn via DepositCollection).
     *
     * @return Collection<int, Commission>
     */
    public function generateForPigmiCollection(PigmiCollection $collection, ?User $creator = null): Collection
    {
        if (! $collection->isVerified() || (float) $collection->amount <= 0) {
            return collect();
        }

        $account = $collection->pigmiCustomerAccount()->with(['deposit', 'depositScheme'])->first();
        if (! $account || $account->deposit_id !== null) {
            return collect();
        }

        $scheme = $account->depositScheme;
        if (! $scheme || ! $scheme->isActive()) {
            return collect();
        }

        $schemeType = strtoupper((string) ($scheme->scheme_type ?: ''));
        $isDdScheme = DepositScheme::isDailyDepositType($schemeType)
            || strtoupper((string) ($scheme->collection_frequency ?? '')) === DepositScheme::FREQ_DAILY;
        if (! $isDdScheme) {
            return collect();
        }

        $directAgent = $collection->agent ?? $account->assignedAgent;
        if (! $directAgent || ! $directAgent->isActive()) {
            return collect();
        }

        $collDate = $collection->collection_date?->toDateString() ?? now()->toDateString();
        $startDate = $account->start_date ?? $collection->collection_date ?? now();
        $tenureYears = max(1, (int) ($account->tenure_years ?: $scheme->tenure ?: 1));
        $policyYear = (int) max(1, min($tenureYears, (int) floor(Carbon::parse($startDate)->startOfDay()->diffInYears(Carbon::parse($collDate)->startOfDay())) + 1));
        $tenureMonths = max(12, $tenureYears * 12);
        $commissionType = $policyYear === 1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;
        $baseAmountStr = number_format((float) $collection->amount, 2, '.', '');
        $effectiveRank = $this->getEffectiveRankForAgent($directAgent, $collDate);
        $effectivePeriod = Carbon::parse($collDate)->format('Y-m');
        $slot = $this->buildAllocationSlot(
            CommissionRankAllocation::SOURCE_PIGMI_COLLECTION,
            (int) $collection->id,
            $policyYear,
            $commissionType
        );

        return DB::transaction(function () use (
            $collection,
            $account,
            $scheme,
            $directAgent,
            $effectiveRank,
            $policyYear,
            $tenureMonths,
            $commissionType,
            $baseAmountStr,
            $collDate,
            $effectivePeriod,
            $creator
        ): Collection {
            $existingIds = CommissionRankAllocation::where('source_type', CommissionRankAllocation::SOURCE_PIGMI_COLLECTION)
                ->where('source_id', $collection->id)
                ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                ->lockForUpdate()
                ->pluck('commission_ledger_id')
                ->unique()
                ->all();

            if ($existingIds !== []) {
                return Commission::whereIn('id', $existingIds)->get();
            }

            $gapPlan = $this->planGapDistribution(
                originatingAgent: $directAgent,
                originatingRank: $effectiveRank,
                scheme: $scheme,
                deposit: null,
                year: $policyYear,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmountStr,
                commissionType: $commissionType,
                transactionDate: $collDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: ($policyYear === 1)
            );

            $created = collect();
            $typeLabel = $commissionType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';
            $baseAmount = (float) $baseAmountStr;

            foreach ($gapPlan['bundles'] as $bundle) {
                $recipient = $bundle['recipient_agent'];
                $bundleIsGap = (bool) $bundle['is_gap'];
                $isOverride = (bool) ($bundle['is_override'] ?? ((int) $recipient->id !== (int) $directAgent->id || $bundleIsGap));
                $bundleType = (string) ($bundle['commission_type'] ?? $commissionType);
                $bundleTypeLabel = $bundleType === Commission::TYPE_SPOT ? 'Spot' : 'Regular';
                $bundleIsSelfOverride = $isOverride && ! $bundleIsGap && (int) $recipient->id === (int) $directAgent->id;
                $bundleSlot = $this->buildAllocationSlot(
                    CommissionRankAllocation::SOURCE_PIGMI_COLLECTION,
                    (int) $collection->id,
                    $policyYear,
                    $bundleType
                );
                $bundleAmount = (float) $bundle['amount'];
                $bundleRate = (float) $bundle['rate'];
                $recipientRank = $bundle['recipient_rank'];
                $recipientLevel = $this->getRankOrder($recipientRank);
                $bundleOwnAlloc = ($bundleIsGap && is_array($bundle['own_allocation'] ?? null)) ? $bundle['own_allocation'] : null;
                $ownRankObj = $bundleOwnAlloc['rank'] ?? $bundle['original_rank'] ?? null;
                $missingLabel = ($bundleIsGap && ! empty($bundle['missing_ranks']))
                    ? $this->formatRankRangesLabel(array_column($bundle['missing_ranks'], 'rank_level'))
                    : '';
                $singleGapItem = ($bundleIsGap && is_array($bundle['missing_ranks']) && count($bundle['missing_ranks']) === 1)
                    ? $bundle['missing_ranks'][0]
                    : null;
                $rankComps = ! $bundleIsGap ? ($bundle['direct_components'] ?? null) : null;
                $selfOverrideRange = ($bundleIsSelfOverride && is_array($rankComps) && $rankComps !== [])
                    ? $this->formatRankRangesLabel(array_column($rankComps, 'rank_level'))
                    : '';

                $resolvedOriginalRankId = $bundleOwnAlloc
                    ? $ownRankObj?->id
                    : ($bundleIsGap ? ($singleGapItem['rank_id'] ?? null) : $bundle['original_rank']?->id);
                $resolvedOriginalRankLevel = $bundleOwnAlloc
                    ? ($this->getRankOrder($ownRankObj) ?: null)
                    : ($bundleIsGap ? ($singleGapItem['rank_level'] ?? null) : ($this->getRankOrder($bundle['original_rank']) ?: null));
                $resolvedOriginalRankName = $bundleOwnAlloc
                    ? $ownRankObj?->name
                    : ($bundleIsGap ? ($singleGapItem['rank_name'] ?? null) : $bundle['original_rank']?->name);

                $commNum = Commission::generateCommissionNumber();
                $allocationType = $bundleIsGap
                    ? Commission::ALLOCATION_GAP
                    : ($isOverride ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT);

                $commission = Commission::create([
                    'commission_number' => $commNum,
                    'commission_id' => $commNum,
                    'agent_id' => $recipient->id,
                    'source_agent_id' => $directAgent->id,
                    'branch_id' => $recipient->branch_id ?? $collection->branch_id,
                    'customer_id' => $collection->customer_id,
                    'lead_id' => null,
                    'deposit_id' => null,
                    'deposit_scheme_id' => $scheme->id,
                    'deposit_collection_id' => null,
                    'collection_payment_id' => null,
                    'rule_id' => $bundle['rule_id'] ?? null,
                    'commission_type' => $bundleType,
                    'is_override' => $isOverride,
                    'allocation_type' => $allocationType,
                    'is_gap' => $bundleIsGap,
                    'payout_year' => $policyYear,
                    'base_amount' => $baseAmount,
                    'rate' => $bundleRate,
                    'commission_rate' => $bundleRate,
                    'calculated_amount' => $bundleAmount,
                    'commission_amount' => $bundleAmount,
                    'status' => Commission::STATUS_PENDING,
                    'period' => $effectivePeriod,
                    'transaction_date' => $collDate,
                    'created_by' => $creator?->id ?? auth()->id(),
                    'member_code' => $recipient->member_code ?? $recipient->agent_id,
                    'rank_id' => $recipientRank?->id ?? $recipient->rank_id,
                    'original_rank_id' => $resolvedOriginalRankId,
                    'original_rank_level' => $resolvedOriginalRankLevel,
                    'original_rank_name' => $resolvedOriginalRankName,
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                    'recipient_rank_name' => $recipientRank?->name,
                    'missing_ranks' => $bundleIsGap ? array_values($bundle['missing_ranks']) : null,
                    'allocation_reason' => $bundle['allocation_reason'],
                    'notes' => $bundleOwnAlloc
                        ? "{$bundleTypeLabel} Super Admin + Gap commission ({$missingLabel}, Pigmi/DD [{$collection->collection_number}] / A/C {$account->pigmi_account_number}) from {$directAgent->name}"
                        : ($bundleIsGap
                            ? "{$bundleTypeLabel} gap commission ({$missingLabel}, Pigmi/DD [{$collection->collection_number}] / A/C {$account->pigmi_account_number}) from {$directAgent->name}"
                            : ($bundleIsSelfOverride
                                ? "Year {$policyYear} Regular Override ({$selfOverrideRange}, Pigmi/DD [{$collection->collection_number}] / A/C {$account->pigmi_account_number})"
                                : ($isOverride
                                    ? "{$bundleTypeLabel} override commission (Pigmi/DD [{$collection->collection_number}] / A/C {$account->pigmi_account_number}) from {$directAgent->name}"
                                    : "{$bundleTypeLabel} Pigmi/DD commission (Year {$policyYear}, Collection [{$collection->collection_number}] / A/C {$account->pigmi_account_number})"))),
                    'payout_remarks' => $bundleIsSelfOverride
                        ? "Year {$policyYear} Regular Override ({$selfOverrideRange}) at {$bundleRate}%"
                        : "{$bundleTypeLabel} Pigmi/DD commission at {$bundleRate}%",
                ]);

                $this->recordRankAllocationsForCommission(
                    commission: $commission,
                    sourceType: CommissionRankAllocation::SOURCE_PIGMI_COLLECTION,
                    sourceId: (int) $collection->id,
                    allocationSlot: $bundleSlot,
                    originatingAgent: $directAgent,
                    recipientAgent: $recipient,
                    recipientRank: $recipientRank,
                    baseAmount: $baseAmountStr,
                    rate: (string) $bundle['rate'],
                    allocatedAmount: (string) $bundle['amount'],
                    isGap: $bundleIsGap,
                    missingRanks: $bundle['missing_ranks'],
                    originalRank: $bundle['original_rank'],
                    allocationReason: $bundle['allocation_reason'],
                    ownAllocation: $bundleOwnAlloc,
                    directComponents: $rankComps
                );

                AuditLog::record(
                    event: $bundleIsGap ? 'gap_commission_calculated' : 'pigmi_commission_generated',
                    description: "Generated Pigmi/DD {$bundleTypeLabel} commission [{$commission->commission_number}] of ₹".number_format($bundleAmount, 2)." for [{$recipient->name}] from Pigmi collection [{$collection->collection_number}].",
                    auditable: $commission,
                    newValues: [
                        'commission_number' => $commission->commission_number,
                        'pigmi_collection_id' => $collection->id,
                        'pigmi_account_number' => $account->pigmi_account_number,
                        'deposit_scheme_id' => $scheme->id,
                        'agent_id' => $recipient->id,
                        'allocation_type' => $allocationType,
                        'is_gap' => $bundleIsGap,
                        'rate' => $bundleRate,
                        'calculated_amount' => $bundleAmount,
                        'status' => Commission::STATUS_PENDING,
                    ],
                    amount: $bundleAmount,
                    branchId: $collection->branch_id,
                    user: $creator
                );

                $created->push($commission);
            }

            if ($created->isNotEmpty()) {
                try {
                    app(AgentNotificationService::class)->notifyCommissionEvent($created->first(), 'created', performedBy: $creator);
                } catch (\Throwable $e) {
                    Log::warning("Pigmi commission notification error for [{$collection->collection_number}]: {$e->getMessage()}");
                }
            }

            return $created;
        });
    }

    /**
     * Reverse all unpaid commissions generated for a standalone Pigmi/DD collection.
     * Blocks reversal if any generated commission has already been PAID.
     *
     * @throws ValidationException
     */
    public function reverseForPigmiCollection(PigmiCollection $collection, User $actor, string $reason): void
    {
        DB::transaction(function () use ($collection, $actor, $reason): void {
            $allocations = CommissionRankAllocation::where('source_type', CommissionRankAllocation::SOURCE_PIGMI_COLLECTION)
                ->where('source_id', $collection->id)
                ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                ->lockForUpdate()
                ->get();

            if ($allocations->isEmpty()) {
                return;
            }

            $commissions = Commission::whereIn('id', $allocations->pluck('commission_ledger_id')->unique()->all())
                ->lockForUpdate()
                ->get();

            if ($commissions->contains(fn (Commission $c): bool => $c->isPaid())) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot reverse this Pigmi collection because one or more generated commissions have already been PAID.',
                ]);
            }

            $reversedAt = now();
            $rejectionReason = "Pigmi/DD collection [{$collection->collection_number}] reversed: {$reason}";

            foreach ($commissions as $comm) {
                if (! in_array($comm->status, [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE], true)) {
                    continue;
                }

                $oldStatus = $comm->status;
                $comm->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_by' => $actor->id,
                    'rejected_at' => $reversedAt,
                    'rejection_reason' => $rejectionReason,
                ]);

                AuditLog::record(
                    event: 'pigmi_commission_reversed',
                    description: "Commission [{$comm->commission_number}] reversed due to reversal of Pigmi/DD collection [{$collection->collection_number}]. Reason: {$reason}.",
                    auditable: $comm,
                    oldValues: ['status' => $oldStatus],
                    newValues: [
                        'status' => Commission::STATUS_REJECTED,
                        'rejection_reason' => $rejectionReason,
                        'rejected_by' => $actor->id,
                        'rejected_at' => $reversedAt->toDateTimeString(),
                    ],
                    amount: (float) $comm->commission_amount,
                    branchId: $collection->branch_id,
                    user: $actor
                );
            }

            CommissionRankAllocation::whereIn('id', $allocations->pluck('id')->all())
                ->update([
                    'status' => CommissionRankAllocation::STATUS_REVERSED,
                    'active_unique_key' => null,
                ]);
        });
    }

    /**
     * Cancel or reverse all active pending/approved/payable commissions for a deposit upon cancellation or rejection.
     * Preserves financial audit trails and historical records.
     *
     * @return Collection<int, Commission>
     */
    public function cancelOrReverseForDeposit(Deposit $deposit, string $reason, ?User $user = null): Collection
    {
        return DB::transaction(function () use ($deposit, $reason, $user) {
            $commissions = Commission::where('deposit_id', $deposit->id)
                ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE])
                ->lockForUpdate()
                ->get();

            $reversed = collect();
            $actorId = $user?->id ?? auth()->id();
            $actorName = $user?->name ?? (auth()->user()?->name ?? 'System');

            foreach ($commissions as $comm) {
                $oldStatus = $comm->status;
                $rejectionReason = "Deposit [{$deposit->deposit_number}] cancelled/rejected: {$reason}";

                $comm->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_by' => $actorId,
                    'rejected_at' => now(),
                    'rejection_reason' => $rejectionReason,
                ]);

                $this->reverseAllocationsForCommission($comm);

                AuditLog::record(
                    event: 'commission_reversed',
                    description: ($comm->isGap() ? 'Gap commission' : 'Commission')." [{$comm->commission_number}] reversed by {$actorName} due to cancellation/rejection of Deposit [{$deposit->deposit_number}]. Reason: {$reason}",
                    auditable: $comm,
                    oldValues: ['status' => $oldStatus],
                    newValues: [
                        'status' => Commission::STATUS_REJECTED,
                        'is_gap' => (bool) $comm->is_gap,
                        'allocation_type' => $comm->allocation_type,
                        'missing_ranks' => $comm->missing_ranks,
                        'rejection_reason' => $rejectionReason,
                        'rejected_by' => $actorId,
                        'rejected_at' => now()->toDateTimeString(),
                    ],
                    amount: (float) $comm->commission_amount
                );

                $reversed->push($comm);
            }

            return $reversed;
        });
    }

    /**
     * Handle deposit modifications with controlled reversal of active commissions and recalculation.
     * Preserves financial audit trails and historical records.
     *
     * @return Collection<int, Commission>
     */
    public function recalculateForDeposit(Deposit $deposit, string $reason = 'Deposit terms modified', ?User $user = null): Collection
    {
        return DB::transaction(function () use ($deposit, $reason, $user) {
            $lockedDeposit = Deposit::where('id', $deposit->id)->lockForUpdate()->firstOrFail();

            // 1. Reverse existing active (pending/approved/payable) commissions
            $activeCommissions = Commission::where('deposit_id', $lockedDeposit->id)
                ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE])
                ->lockForUpdate()
                ->get();

            $actorId = $user?->id ?? auth()->id();
            $actorName = $user?->name ?? (auth()->user()?->name ?? 'System');

            foreach ($activeCommissions as $comm) {
                $oldStatus = $comm->status;
                $rejectionReason = "Deposit [{$lockedDeposit->deposit_number}] modified: {$reason}";

                $comm->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_by' => $actorId,
                    'rejected_at' => now(),
                    'rejection_reason' => $rejectionReason,
                ]);

                $this->reverseAllocationsForCommission($comm);

                AuditLog::record(
                    event: 'commission_reversed_for_recalculation',
                    description: ($comm->isGap() ? 'Gap commission' : 'Commission')." [{$comm->commission_number}] reversed by {$actorName} due to modification of Deposit [{$lockedDeposit->deposit_number}]. Reason: {$reason}",
                    auditable: $comm,
                    oldValues: ['status' => $oldStatus],
                    newValues: [
                        'status' => Commission::STATUS_REJECTED,
                        'is_gap' => (bool) $comm->is_gap,
                        'allocation_type' => $comm->allocation_type,
                        'rejection_reason' => $rejectionReason,
                        'rejected_by' => $actorId,
                        'rejected_at' => now()->toDateTimeString(),
                    ],
                    amount: (float) $comm->commission_amount
                );
            }

            // 2. Recalculate single exact-tenure commission for the updated deposit terms
            return $this->calculateAndCreateForDeposit($lockedDeposit, $user);
        });
    }

    /**
     * Reverse all active (PENDING, APPROVED, PAYABLE) commissions linked to a DepositCollection.
     * Already-PAID commissions are left untouched and logged as requiring manual clawback.
     *
     * @return int Number of commission ledger records reversed.
     */
    public function reverseForCollection(DepositCollection $collection, ?User $actor = null, ?string $reason = null): int
    {
        $cleanReason = trim((string) ($reason ?? 'Collection reversed'));
        if ($cleanReason === '') {
            $cleanReason = 'Collection reversed';
        }

        return DB::transaction(function () use ($collection, $actor, $cleanReason): int {
            $commissions = Commission::where('deposit_collection_id', $collection->id)
                ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE])
                ->lockForUpdate()
                ->get();

            $paidCount = Commission::where('deposit_collection_id', $collection->id)
                ->where('status', Commission::STATUS_PAID)
                ->lockForUpdate()
                ->count();

            if ($paidCount > 0) {
                Log::warning("Collection [{$collection->collection_number}] reversed with {$paidCount} already-PAID commission(s) requiring manual clawback review.");
            }

            $actorId = $actor?->id ?? auth()->id();
            $actorName = $actor?->name ?? (auth()->user()?->name ?? 'System');
            $reversedCount = 0;

            foreach ($commissions as $comm) {
                $oldStatus = $comm->status;
                $rejectionReason = "Collection [{$collection->collection_number}] reversed: {$cleanReason}";

                $comm->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_by' => $actorId,
                    'rejected_at' => now(),
                    'rejection_reason' => $rejectionReason,
                ]);

                $this->reverseAllocationsForCommission($comm);

                AuditLog::record(
                    event: 'collection_commission_reversed',
                    description: ($comm->isGap() ? 'Gap commission' : 'Commission')." [{$comm->commission_number}] reversed by {$actorName} due to reversal of Collection [{$collection->collection_number}]. Reason: {$cleanReason}",
                    auditable: $comm,
                    oldValues: ['status' => $oldStatus],
                    newValues: [
                        'status' => Commission::STATUS_REJECTED,
                        'is_gap' => (bool) $comm->is_gap,
                        'allocation_type' => $comm->allocation_type,
                        'deposit_collection_id' => $collection->id,
                        'rejection_reason' => $rejectionReason,
                        'rejected_by' => $actorId,
                        'rejected_at' => now()->toDateTimeString(),
                    ],
                    amount: (float) $comm->commission_amount
                );

                $reversedCount++;
            }

            return $reversedCount;
        });
    }

    /**
     * Approve commission: PENDING -> APPROVED
     *
     * @throws ValidationException
     */
    public function approve(Commission $commission, User $user): Commission
    {
        $approved = DB::transaction(function () use ($commission, $user): Commission {
            /** @var Commission $locked */
            $locked = Commission::whereKey($commission->id)->lockForUpdate()->firstOrFail();

            $this->authorizeAdminAction($locked, $user);

            if (! $locked->canBeApproved()) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition: Commission with status '{$locked->status}' cannot be approved.",
                ]);
            }

            $this->ensureCommissionIsDue($locked);

            $deposit = $locked->deposit_id ? Deposit::whereKey($locked->deposit_id)->first() : null;
            // CLOSED is allowed: premature closure already rejects unpaid rows, so what is left was earned.
            if ($deposit && ! in_array(strtoupper((string) $deposit->status), [Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE, Deposit::STATUS_MATURED, Deposit::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition: Cannot approve commission for a {$deposit->status} deposit.",
                ]);
            }

            $collection = $locked->deposit_collection_id ? DepositCollection::whereKey($locked->deposit_collection_id)->first() : null;
            if ($collection && ($collection->isCancelled() || in_array(strtoupper((string) $collection->status), ['REVERSED', 'REJECTED'], true))) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition: Cannot approve commission for a {$collection->status} collection.",
                ]);
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => Commission::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            AuditLog::record(
                event: 'commission_approved',
                description: "Commission [{$locked->commission_number}] was approved by {$user->name}.",
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => Commission::STATUS_APPROVED, 'approved_by' => $user->id, 'approved_at' => now()->toDateTimeString()],
                amount: (float) $locked->calculated_amount
            );

            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($locked, 'approved', performedBy: $user);
            } catch (\Throwable $e) {
                Log::warning("Commission approved notification error: {$e->getMessage()}");
            }

            return $locked;
        });

        try {
            app(MailDeliveryService::class)->sendCommissionStatus(
                commission: $approved->fresh(),
                eventType: 'approved',
                triggerType: MailDeliveryLog::TRIGGER_AUTO,
                actor: $user,
                respectToggle: true,
            );
        } catch (\Throwable $e) {
            Log::warning("Commission approved email error: {$e->getMessage()}");
        }

        return $approved;
    }

    /**
     * Reject commission: PENDING -> REJECTED
     *
     * @throws ValidationException
     */
    public function reject(Commission $commission, string $reason, User $user): Commission
    {
        return DB::transaction(function () use ($commission, $reason, $user): Commission {
            /** @var Commission $locked */
            $locked = Commission::whereKey($commission->id)->lockForUpdate()->firstOrFail();

            $this->authorizeAdminAction($locked, $user);

            if (! $locked->canBeRejected()) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition: Commission with status '{$locked->status}' cannot be rejected.",
                ]);
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => Commission::STATUS_REJECTED,
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->reverseAllocationsForCommission($locked);

            AuditLog::record(
                event: 'commission_rejected',
                description: ($locked->isGap() ? 'Gap commission' : 'Commission')." [{$locked->commission_number}] was rejected by {$user->name}. Reason: {$reason}",
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => Commission::STATUS_REJECTED,
                    'is_gap' => (bool) $locked->is_gap,
                    'allocation_type' => $locked->allocation_type,
                    'rejected_by' => $user->id,
                    'rejected_at' => now()->toDateTimeString(),
                    'rejection_reason' => $reason,
                ],
                amount: (float) $locked->calculated_amount
            );

            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($locked, 'rejected', $reason, performedBy: $user);
            } catch (\Throwable $e) {
                Log::warning("Commission rejected notification error: {$e->getMessage()}");
            }

            return $locked;
        });
    }

    /**
     * Mark commission payable: APPROVED -> PAYABLE
     *
     * @throws ValidationException
     */
    public function markPayable(Commission $commission, User $user): Commission
    {
        $payable = DB::transaction(function () use ($commission, $user): Commission {
            /** @var Commission $locked */
            $locked = Commission::whereKey($commission->id)->lockForUpdate()->firstOrFail();

            $this->authorizeAdminAction($locked, $user);

            if (! $locked->canBeMarkedPayable()) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition: Only APPROVED commissions can be marked as PAYABLE. Current status: '{$locked->status}'.",
                ]);
            }

            $this->ensureCommissionIsDue($locked);

            $oldStatus = $locked->status;

            $locked->update([
                'status' => Commission::STATUS_PAYABLE,
            ]);

            AuditLog::record(
                event: 'commission_marked_payable',
                description: "Commission [{$locked->commission_number}] marked as PAYABLE by {$user->name}.",
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => Commission::STATUS_PAYABLE],
                amount: (float) $locked->calculated_amount
            );

            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($locked, 'payable', performedBy: $user);
            } catch (\Throwable $e) {
                Log::warning("Commission payable notification error: {$e->getMessage()}");
            }

            return $locked;
        });

        try {
            app(MailDeliveryService::class)->sendCommissionStatus(
                commission: $payable->fresh(),
                eventType: 'payable',
                triggerType: MailDeliveryLog::TRIGGER_AUTO,
                actor: $user,
                respectToggle: true,
            );
        } catch (\Throwable $e) {
            Log::warning("Commission payable email error: {$e->getMessage()}");
        }

        return $payable;
    }

    /**
     * Process commission payment: PAYABLE -> PAID
     *
     * @throws ValidationException
     */
    public function pay(Commission $commission, array $paymentData, User $user): Commission
    {
        $this->authorizeAdminAction($commission, $user);

        if (! $commission->canBePaid()) {
            throw ValidationException::withMessages([
                'status' => "Invalid status transition: Only PAYABLE commissions can be paid. Current status: '{$commission->status}'.",
            ]);
        }

        $paid = DB::transaction(function () use ($commission, $paymentData, $user) {
            /** @var Commission $locked */
            $locked = Commission::where('id', $commission->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBePaid()) {
                throw ValidationException::withMessages([
                    'status' => 'Commission is no longer in PAYABLE status.',
                ]);
            }

            $this->ensureCommissionIsDue($locked);

            $paymentDate = ! empty($paymentData['payment_date'])
                ? Carbon::parse($paymentData['payment_date'])->toDateString()
                : Carbon::today()->toDateString();

            $oldStatus = $locked->status;
            $paymentNote = trim((string) ($paymentData['notes'] ?? ''));
            $updatedNotes = $locked->notes;
            $updatedRemarks = $locked->payout_remarks;

            if ($paymentNote !== '') {
                $updatedNotes = ! empty($locked->notes)
                    ? trim((string) $locked->notes)."\nPayment Note: {$paymentNote}"
                    : "Payment Note: {$paymentNote}";
                if (empty($updatedRemarks)) {
                    $updatedRemarks = $paymentNote;
                }
            }

            $deducted = $this->recoverClawbacksFromPayout($locked, $user, $paymentDate);

            // The payer transfers the amount shown on the form, so refuse if the deduction changed since.
            if (isset($paymentData['expected_clawback_deduction'])
                && bccomp((string) $paymentData['expected_clawback_deduction'], $deducted, 2) !== 0) {
                throw ValidationException::withMessages([
                    'status' => 'The clawback deduction for this agent has changed. Reload the payment form and check the net amount.',
                ]);
            }

            $locked->update([
                'status' => Commission::STATUS_PAID,
                'clawback_deducted_amount' => $deducted,
                'paid_by' => $user->id,
                'paid_at' => now(),
                'payment_date' => $paymentDate,
                'payment_method' => $paymentData['payment_method'] ?? 'BANK_TRANSFER',
                'payment_reference' => $paymentData['reference_number'] ?? null,
                'notes' => $updatedNotes,
                'payout_remarks' => $updatedRemarks,
            ]);

            $recipientName = Agent::withTrashed()->find($locked->agent_id)?->name ?? 'Deleted Agent';

            AuditLog::record(
                event: 'commission_paid',
                description: "Paid commission [{$locked->commission_number}] of ₹".number_format($locked->calculated_amount, 2)." to Agent [{$recipientName}] via {$locked->payment_method} by {$user->name}.",
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => Commission::STATUS_PAID,
                    'paid_by' => $user->id,
                    'paid_at' => now()->toDateTimeString(),
                    'payment_date' => $paymentDate,
                    'payment_method' => $locked->payment_method,
                    'payment_reference' => $locked->payment_reference,
                    'payment_notes' => $paymentNote !== '' ? $paymentNote : null,
                    'clawback_deducted_amount' => $deducted,
                    'net_amount_paid' => $locked->net_payable_amount,
                ],
                amount: (float) $locked->calculated_amount
            );

            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($locked, 'paid', performedBy: $user);
            } catch (\Throwable $e) {
                Log::warning("Commission paid notification error: {$e->getMessage()}");
            }

            return $locked;
        });

        try {
            app(MailDeliveryService::class)->sendCommissionStatus(
                commission: $paid->fresh(),
                eventType: 'paid',
                triggerType: MailDeliveryLog::TRIGGER_AUTO,
                actor: $user,
                respectToggle: true,
            );
        } catch (\Throwable $e) {
            Log::warning("Commission paid email error: {$e->getMessage()}");
        }

        return $paid;
    }

    /**
     * Block approval and payout of commission whose month or policy year has not arrived.
     */
    protected function ensureCommissionIsDue(Commission $commission): void
    {
        $dueFrom = $commission->dueFrom();

        if ($dueFrom !== null) {
            throw ValidationException::withMessages([
                'status' => "Commission [{$commission->commission_number}] is not due until {$dueFrom->format('d M Y')}.",
            ]);
        }
    }

    /**
     * Withhold the agent's outstanding clawbacks, oldest first, from a commission being paid.
     * Must run inside the payment transaction.
     *
     * @return string Amount withheld from this payout.
     */
    protected function recoverClawbacksFromPayout(Commission $commission, User $user, string $paymentDate): string
    {
        $available = DecimalMath::round((string) ($commission->getAttributes()['commission_amount'] ?? '0'), 2);
        $deducted = '0.00';

        foreach (CommissionClawback::outstandingForAgent((int) $commission->agent_id)->lockForUpdate()->get() as $clawback) {
            if (bccomp($available, '0.00', 2) <= 0) {
                break;
            }

            $remaining = $clawback->remaining_amount;
            $amount = bccomp($remaining, $available, 2) > 0 ? $available : $remaining;
            if (bccomp($amount, '0.00', 2) <= 0) {
                continue;
            }

            $recovered = bcadd((string) $clawback->recovered_amount, $amount, 2);
            $isSettled = bccomp($recovered, (string) $clawback->clawback_amount, 2) >= 0;

            $clawback->update([
                'recovered_amount' => $recovered,
                'status' => $isSettled ? CommissionClawback::STATUS_RECOVERED : CommissionClawback::STATUS_PARTIALLY_RECOVERED,
                'resolved_by' => $isSettled ? $user->id : null,
                'resolved_at' => $isSettled ? now() : null,
            ]);

            FinancialLedgerEntry::create([
                'entry_number' => app(NumberingService::class)->generateNext('ledger_entry'),
                'voucher_number' => $commission->commission_number,
                'branch_id' => $clawback->branch_id,
                'deposit_id' => $clawback->deposit_id,
                'commission_id' => $commission->id,
                'agent_id' => $commission->agent_id,
                'entry_date' => $paymentDate,
                'account_head' => FinancialLedgerEntry::HEAD_COMMISSION_CLAWBACK_RECEIVABLE,
                'direction' => FinancialLedgerEntry::DIRECTION_CREDIT,
                'amount' => $amount,
                'narration' => "Recovered clawback [{$clawback->clawback_number}] from payout of Commission [{$commission->commission_number}].",
                'idempotency_key' => "CLW-REC-{$clawback->id}-{$commission->id}",
                'created_by' => $user->id,
            ]);

            AuditLog::record(
                event: 'commission_clawback_recovered',
                description: "Recovered ₹{$amount} of clawback [{$clawback->clawback_number}] from Commission [{$commission->commission_number}].",
                auditable: $clawback,
                newValues: $clawback->only(['recovered_amount', 'status']),
                amount: (float) $amount
            );

            $available = bcsub($available, $amount, 2);
            $deducted = bcadd($deducted, $amount, 2);
        }

        return $deducted;
    }

    /**
     * Authorize administrative action on a commission.
     */
    protected function authorizeAdminAction(Commission $commission, User $user): void
    {
        // 1. Self-approval or self-payment is strictly prohibited for non-Super-Admin users (maker-checker violation).
        // Super Admins hold an auto-provisioned Deputy Director (Rank 12) agent profile for override commissions
        // and must be able to manage the full approval/payout lifecycle.
        if (! $user->isSuperAdmin() && $commission->agent && $commission->agent->user_id && (int) $commission->agent->user_id === (int) $user->id) {
            abort(403, 'Unauthorized action: Self-approval or self-payment of commissions is strictly prohibited.');
        }

        // 2. Agents must NEVER approve or pay commissions
        if ($user->isAgent() && ! $user->isAdmin()) {
            abort(403, 'Unauthorized action: Agents are not permitted to approve, reject, or pay commissions.');
        }

        // 3. Staff check: must be admin or have assigned operational permissions
        if ($user->isStaff() && ! $user->isAdmin()) {
            if (! $user->hasPermission('approve-commissions') && ! $user->hasPermission('create-settlements')) {
                abort(403, 'Unauthorized action: You lack assigned permission to approve or settle commissions.');
            }
        }

        // 4. Branch Isolation check
        if (! $user->isSuperAdmin()) {
            $userBranchId = $user->branch_id ?? $user->staffProfile?->branch_id;
            if ($userBranchId !== null && $commission->branch_id !== null && (int) $commission->branch_id !== (int) $userBranchId) {
                abort(403, 'Unauthorized action: You cannot approve or pay commissions for another branch.');
            }
        }
    }

    // ─── Gap Commission Allocation Engine ─────────────────────────────────────

    /**
     * Calculate and allocate direct, occupied-rank override, and vacant-rank gap commissions for a converted Lead.
     * Prevents double allocation when a deposit for the same lead already has active commission records.
     *
     * @return Collection<int, Commission>
     */
    public function calculateAndCreateForLead(
        Lead $lead,
        ?User $creator = null,
        ?float $baseAmountOverride = null,
        ?DepositScheme $schemeOverride = null,
        ?int $payoutYear = null
    ): Collection {
        if (! $lead->isConverted()) {
            return collect();
        }

        $originatingAgent = $lead->agent;
        if (! $originatingAgent || ! $originatingAgent->isActive()) {
            return collect();
        }

        $scheme = $schemeOverride ?? $lead->interestedScheme;
        if (! $scheme || ! $scheme->isActive()) {
            return collect();
        }

        $amount = $baseAmountOverride ?? (float) ($lead->expected_amount ?? 0);
        if ($amount <= 0) {
            return collect();
        }

        // Do not double-allocate if a deposit linked to this lead already holds active commissions
        $hasDepositCommission = Commission::where('lead_id', $lead->id)
            ->whereNotNull('deposit_id')
            ->where('status', '!=', Commission::STATUS_REJECTED)
            ->exists();
        if ($hasDepositCommission) {
            return Commission::where('lead_id', $lead->id)
                ->whereNotNull('deposit_id')
                ->where('status', '!=', Commission::STATUS_REJECTED)
                ->get();
        }

        $txDate = ($lead->converted_at ?? $lead->created_at ?? now())->toDateString();
        $year = $payoutYear ?? max(1, $scheme->getTenureInYears());
        $tenureMonths = $scheme->getTenureInMonths();
        $baseAmountStr = number_format($amount, 2, '.', '');
        $effectivePeriod = Carbon::parse($txDate)->format('Y-m');
        $commissionType = $year === 1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;
        $originatingRank = $this->getEffectiveRankForAgent($originatingAgent, $txDate);

        $lockKey = "commission_alloc_lead_{$lead->id}_y{$year}_{$commissionType}";

        $execute = function () use (
            $lead, $originatingAgent, $originatingRank, $scheme, $year,
            $tenureMonths, $baseAmountStr, $effectivePeriod, $commissionType,
            $txDate, $creator
        ): Collection {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $existing = Commission::where('lead_id', $lockedLead->id)
                ->whereNull('deposit_id')
                ->where('payout_year', $year)
                ->where('status', '!=', Commission::STATUS_REJECTED)
                ->lockForUpdate()
                ->get();

            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $plan = $this->planGapDistribution(
                originatingAgent: $originatingAgent,
                originatingRank: $originatingRank,
                scheme: $scheme,
                deposit: null,
                year: $year,
                tenureMonths: $tenureMonths,
                baseAmount: $baseAmountStr,
                commissionType: $commissionType,
                transactionDate: $txDate,
                includeDirectBundle: true,
                allowSpotFallbackToRegular: ($commissionType === Commission::TYPE_SPOT)
            );

            $slot = $this->buildAllocationSlot(
                CommissionRankAllocation::SOURCE_LEAD,
                (int) $lockedLead->id,
                $year,
                $commissionType
            );

            $created = collect();
            foreach ($plan['bundles'] as $bundle) {
                $recipient = $bundle['recipient_agent'];
                $bundleIsGap = (bool) $bundle['is_gap'];
                $bundleIsOverride = (bool) $bundle['is_override'];
                $bundleType = (string) ($bundle['commission_type'] ?? $commissionType);
                $bundleIsSelfOverride = $bundleIsOverride && ! $bundleIsGap && (int) $recipient->id === (int) $originatingAgent->id;
                $bundleSlot = $this->buildAllocationSlot(
                    CommissionRankAllocation::SOURCE_LEAD,
                    (int) $lockedLead->id,
                    $year,
                    $bundleType
                );
                $recipientRank = $bundle['recipient_rank'];
                $recipientLevel = $this->getRankOrder($recipientRank);
                $bundleRate = (float) $bundle['rate'];
                $bundleAmount = (float) $bundle['amount'];
                $missingRanks = $bundle['missing_ranks'];
                $bundleOwnAlloc = ($bundleIsGap && is_array($bundle['own_allocation'] ?? null)) ? $bundle['own_allocation'] : null;
                $ownRankObj = $bundleOwnAlloc['rank'] ?? $bundle['original_rank'] ?? null;
                $singleGapItem = ($bundleIsGap && is_array($missingRanks) && count($missingRanks) === 1)
                    ? $missingRanks[0]
                    : null;
                $missingLabel = ($bundleIsGap && is_array($missingRanks) && $missingRanks !== [])
                    ? $this->formatRankRangesLabel(array_column($missingRanks, 'rank_level'))
                    : '';
                $rankComps = ! $bundleIsGap ? ($bundle['direct_components'] ?? null) : null;
                $selfOverrideRange = ($bundleIsSelfOverride && is_array($rankComps) && $rankComps !== [])
                    ? $this->formatRankRangesLabel(array_column($rankComps, 'rank_level'))
                    : '';

                $commissionNumber = Commission::generateCommissionNumber();

                $commission = Commission::create([
                    'commission_number' => $commissionNumber,
                    'commission_id' => $commissionNumber,
                    'agent_id' => $recipient->id,
                    'source_agent_id' => $originatingAgent->id,
                    'branch_id' => $recipient->branch_id ?? $lockedLead->branch_id,
                    'customer_id' => $lockedLead->converted_customer_id,
                    'lead_id' => $lockedLead->id,
                    'deposit_id' => null,
                    'deposit_scheme_id' => $scheme->id,
                    'rule_id' => $bundle['rule_id'] ?? null,
                    'commission_type' => $bundleType,
                    'is_override' => $bundleIsOverride || $bundleIsGap,
                    'allocation_type' => $bundleIsGap
                        ? Commission::ALLOCATION_GAP
                        : ($bundleIsOverride ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT),
                    'is_gap' => $bundleIsGap,
                    'base_amount' => (float) $baseAmountStr,
                    'rate' => $bundleRate,
                    'commission_rate' => $bundleRate,
                    'calculated_amount' => $bundleAmount,
                    'commission_amount' => $bundleAmount,
                    'status' => Commission::STATUS_PENDING,
                    'period' => $effectivePeriod,
                    'transaction_date' => $txDate,
                    'created_by' => $creator?->id ?? auth()->id(),
                    'member_code' => $recipient->member_code ?? $recipient->agent_id,
                    'rank_id' => $recipientRank?->id ?? $recipient->rank_id,
                    'original_rank_id' => $bundleOwnAlloc
                        ? $ownRankObj?->id
                        : ($bundleIsGap ? ($singleGapItem['rank_id'] ?? null) : $bundle['original_rank']?->id),
                    'original_rank_level' => $bundleOwnAlloc
                        ? ($this->getRankOrder($ownRankObj) ?: null)
                        : ($bundleIsGap ? ($singleGapItem['rank_level'] ?? null) : ($this->getRankOrder($bundle['original_rank']) ?: null)),
                    'original_rank_name' => $bundleOwnAlloc
                        ? $ownRankObj?->name
                        : ($bundleIsGap ? ($singleGapItem['rank_name'] ?? null) : $bundle['original_rank']?->name),
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : null,
                    'recipient_rank_name' => $recipientRank?->name,
                    'missing_ranks' => $bundleIsGap ? array_values($missingRanks) : null,
                    'allocation_reason' => $bundle['allocation_reason'],
                    'payout_year' => $year,
                    'notes' => $bundleOwnAlloc
                        ? "Lead Super Admin + Gap commission ({$missingLabel}) from {$originatingAgent->name} for Lead [{$lockedLead->name}]"
                        : ($bundleIsGap
                            ? "Lead gap commission ({$missingLabel}) from {$originatingAgent->name} for Lead [{$lockedLead->name}]"
                            : ($bundleIsSelfOverride
                                ? "Lead Regular Override ({$selfOverrideRange}) for Lead [{$lockedLead->name}]"
                                : ($bundleIsOverride
                                    ? "Lead override commission from {$originatingAgent->name} for Lead [{$lockedLead->name}]"
                                    : "Lead direct commission for Lead [{$lockedLead->name}]"))),
                    'payout_remarks' => $bundleOwnAlloc
                        ? "Lead Super Admin + Gap ({$missingLabel}) at {$bundleRate}%"
                        : ($bundleIsGap
                            ? "Lead gap commission ({$missingLabel}) at {$bundleRate}%"
                            : ($bundleIsSelfOverride
                                ? "Lead Regular Override ({$selfOverrideRange}) at {$bundleRate}%"
                                : "Lead commission at {$bundleRate}%")),
                ]);

                $this->recordRankAllocationsForCommission(
                    commission: $commission,
                    sourceType: CommissionRankAllocation::SOURCE_LEAD,
                    sourceId: (int) $lockedLead->id,
                    allocationSlot: $bundleSlot,
                    originatingAgent: $originatingAgent,
                    recipientAgent: $recipient,
                    recipientRank: $recipientRank,
                    baseAmount: $baseAmountStr,
                    rate: (string) $bundle['rate'],
                    allocatedAmount: (string) $bundle['amount'],
                    isGap: $bundleIsGap,
                    missingRanks: $missingRanks,
                    originalRank: $bundle['original_rank'],
                    allocationReason: $bundle['allocation_reason'],
                    ownAllocation: $bundleOwnAlloc,
                    directComponents: $rankComps
                );

                AuditLog::record(
                    event: $bundleIsGap ? 'lead_gap_commission_calculated' : 'lead_commission_calculated',
                    description: ($bundleIsGap ? "Calculated Lead gap commission ({$missingLabel})" : 'Calculated Lead commission')." [{$commission->commission_number}] of ₹".number_format($bundleAmount, 2)." ({$bundleRate}%) for [{$recipient->name}] on Lead [{$lockedLead->name}].",
                    auditable: $commission,
                    newValues: [
                        'commission_number' => $commission->commission_number,
                        'lead_id' => $lockedLead->id,
                        'agent_id' => $recipient->id,
                        'source_agent_id' => $originatingAgent->id,
                        'is_gap' => $bundleIsGap,
                        'allocation_type' => $commission->allocation_type,
                        'missing_ranks' => $bundleIsGap ? $missingRanks : null,
                        'allocation_reason' => $bundle['allocation_reason'],
                        'rate' => $bundleRate,
                        'calculated_amount' => $bundleAmount,
                        'status' => Commission::STATUS_PENDING,
                    ],
                    amount: $bundleAmount
                );

                $created->push($commission);
            }

            return $created;
        };

        $lock = Cache::lock($lockKey, 10);
        try {
            $results = $lock->block(5, fn () => DB::transaction($execute));
        } catch (\BadMethodCallException) {
            $results = DB::transaction($execute);
        }

        foreach ($results->filter(fn (Commission $c): bool => $c->wasRecentlyCreated) as $newComm) {
            try {
                app(AgentNotificationService::class)->notifyCommissionEvent($newComm, 'created', performedBy: $creator);
            } catch (\Throwable $e) {
                Log::warning("Lead commission notification error for lead {$lead->id}: {$e->getMessage()}");
            }
        }

        return $results;
    }

    /**
     * Reverse all active direct, override, and gap commissions belonging to a Lead.
     *
     * @return Collection<int, Commission>
     */
    public function cancelOrReverseForLead(Lead $lead, string $reason, ?User $user = null): Collection
    {
        return DB::transaction(function () use ($lead, $reason, $user) {
            $commissions = Commission::where('lead_id', $lead->id)
                ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE])
                ->lockForUpdate()
                ->get();

            $reversed = collect();
            $actorId = $user?->id ?? auth()->id();
            $actorName = $user?->name ?? (auth()->user()?->name ?? 'System');

            foreach ($commissions as $comm) {
                $oldStatus = $comm->status;
                $rejectionReason = "Lead [{$lead->name}] cancelled/reversed: {$reason}";

                $comm->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_by' => $actorId,
                    'rejected_at' => now(),
                    'rejection_reason' => $rejectionReason,
                ]);

                $this->reverseAllocationsForCommission($comm);

                AuditLog::record(
                    event: 'lead_commission_reversed',
                    description: ($comm->isGap() ? 'Gap commission' : 'Commission')." [{$comm->commission_number}] reversed by {$actorName} due to reversal of Lead [{$lead->name}]. Reason: {$reason}",
                    auditable: $comm,
                    oldValues: ['status' => $oldStatus],
                    newValues: [
                        'status' => Commission::STATUS_REJECTED,
                        'is_gap' => (bool) $comm->is_gap,
                        'allocation_type' => $comm->allocation_type,
                        'rejection_reason' => $rejectionReason,
                        'rejected_by' => $actorId,
                        'rejected_at' => now()->toDateTimeString(),
                    ],
                    amount: (float) $comm->commission_amount
                );

                $reversed->push($comm);
            }

            return $reversed;
        });
    }

    /**
     * Plan exact direct, occupied-rank override, and vacant-rank gap commission distribution
     * across ranks 1..12 using decimal-safe bcmath arithmetic and strict pool cap enforcement.
     *
     * @return array{
     *     pool_cap: string,
     *     total_allocated: string,
     *     eligible_ranks_count: int,
     *     bundles: array<int, array{
     *         recipient_agent: Agent,
     *         recipient_rank: ?AgentRank,
     *         commission_type: string,
     *         is_override: bool,
     *         is_gap: bool,
     *         original_rank: ?AgentRank,
     *         missing_ranks: ?array<int, array<string, mixed>>,
     *         own_allocation?: ?array<string, mixed>,
     *         direct_components?: ?array<int, array<string, mixed>>,
     *         rule_id: ?int,
     *         rate: string,
     *         amount: string,
     *         allocation_reason: string
     *     }>
     * }
     */
    public function planGapDistribution(
        Agent $originatingAgent,
        ?AgentRank $originatingRank,
        ?DepositScheme $scheme,
        ?Deposit $deposit,
        int $year,
        int $tenureMonths,
        string $baseAmount,
        string $commissionType,
        string $transactionDate,
        bool $includeDirectBundle = true,
        bool $allowSpotFallbackToRegular = false,
        bool $year1FacilitatorRegularOnly = false
    ): array {
        $baseAmountNorm = number_format((float) $baseAmount, 2, '.', '');
        if (bccomp($baseAmountNorm, '0.00', 2) <= 0) {
            return ['pool_cap' => '0.00', 'total_allocated' => '0.00', 'eligible_ranks_count' => 0, 'bundles' => []];
        }

        $originatingLevel = $this->getRankOrder($originatingRank);

        // Load all ranks keyed by effective numeric hierarchy level (never rely on primary key IDs)
        $allRanks = AgentRank::all()
            ->sortBy(fn (AgentRank $r): array => [$this->getRankOrder($r), (int) $r->id])
            ->values();

        /** @var array<int, AgentRank> $ranksByLevel */
        $ranksByLevel = [];
        foreach ($allRanks as $rank) {
            $lvl = $this->getRankOrder($rank);
            if ($lvl >= 1 && ! isset($ranksByLevel[$lvl])) {
                $ranksByLevel[$lvl] = $rank;
            }
        }

        if ($originatingRank && $originatingLevel >= 1 && ! isset($ranksByLevel[$originatingLevel])) {
            $ranksByLevel[$originatingLevel] = $originatingRank;
        }
        ksort($ranksByLevel, SORT_NUMERIC);

        if ($ranksByLevel === []) {
            return ['pool_cap' => '0.00', 'total_allocated' => '0.00', 'eligible_ranks_count' => 0, 'bundles' => []];
        }

        $maxRankLevel = (int) max(array_keys($ranksByLevel));
        $facilitator = AgentRank::facilitator();
        $facLevel = $this->getRankOrder($facilitator);
        $hasRankRules = $scheme !== null && $this->schemeHasRankRules($scheme);

        // Resolve configured rate per rank (strictly zero hardcoded percentages).
        // Under the global Year 1 split rule, Rank 1 (Facilitator) resolves as Spot while
        // Ranks 2..12 resolve as Regular (falling back to the configured Year 1 spot rate
        // when regular_commission_rate is 0 so no configured Year 1 rank share is lost).
        $rankRates = [];
        $poolRateSum = '0.000';
        $eligibleRanksCount = 0;

        foreach ($ranksByLevel as $lvl => $rank) {
            $isDirectRank = ($lvl === $originatingLevel);
            if ($year === 1 && $year1FacilitatorRegularOnly) {
                if ($facLevel >= 1 && $lvl === $facLevel) {
                    $rateInfo = $this->resolveRankRateForSlot(
                        scheme: $scheme,
                        deposit: $deposit,
                        year: 1,
                        tenureMonths: $tenureMonths,
                        rank: $rank,
                        transactionDate: $transactionDate,
                        commissionType: Commission::TYPE_REGULAR,
                        isDirectSlot: $isDirectRank,
                        allowSpotFallbackToRegular: false,
                        allowRegularFallbackToSpot: false
                    );
                } else {
                    $rateInfo = [
                        'eligible' => false,
                        'rate' => '0.000',
                        'rule_id' => null,
                        'source' => 'none',
                        'calculation_basis' => CommissionRule::BASIS_DEPOSIT_AMOUNT,
                        'is_fixed' => false,
                        'fixed_amount' => '0.00',
                    ];
                }
            } elseif ($year === 1 && $hasRankRules) {
                if ($facLevel >= 1 && $lvl === $facLevel) {
                    $rateInfo = $this->resolveRankRateForSlot(
                        scheme: $scheme,
                        deposit: $deposit,
                        year: 1,
                        tenureMonths: $tenureMonths,
                        rank: $rank,
                        transactionDate: $transactionDate,
                        commissionType: Commission::TYPE_SPOT,
                        isDirectSlot: $isDirectRank,
                        allowSpotFallbackToRegular: $allowSpotFallbackToRegular || ($commissionType === Commission::TYPE_REGULAR),
                        allowRegularFallbackToSpot: false
                    );
                } else {
                    $rateInfo = $this->resolveRankRateForSlot(
                        scheme: $scheme,
                        deposit: $deposit,
                        year: 1,
                        tenureMonths: $tenureMonths,
                        rank: $rank,
                        transactionDate: $transactionDate,
                        commissionType: Commission::TYPE_REGULAR,
                        isDirectSlot: $isDirectRank,
                        allowSpotFallbackToRegular: false,
                        allowRegularFallbackToSpot: true
                    );
                }
            } else {
                $rateInfo = $this->resolveRankRateForSlot(
                    scheme: $scheme,
                    deposit: $deposit,
                    year: $year,
                    tenureMonths: $tenureMonths,
                    rank: $rank,
                    transactionDate: $transactionDate,
                    commissionType: $commissionType,
                    isDirectSlot: $isDirectRank,
                    allowSpotFallbackToRegular: $allowSpotFallbackToRegular,
                    allowRegularFallbackToSpot: false
                );
            }
            $rankRates[$lvl] = $rateInfo;

            if ($rateInfo['eligible']) {
                $eligibleRanksCount++;
                if (! $rateInfo['is_fixed']) {
                    $poolRateSum = bcadd($poolRateSum, $rateInfo['rate'], 3);
                }
            }
        }

        // Compute strict commission pool cap across every eligible rank
        $poolCap = $this->decimalMulPercent($baseAmountNorm, $poolRateSum);
        foreach ($rankRates as $lvl => $info) {
            if ($info['eligible'] && $info['is_fixed']) {
                $poolCap = $this->decimalAdd($poolCap, $info['fixed_amount'], 2);
            }
        }

        // No eligible rank rates configured at all
        if ($eligibleRanksCount === 0) {
            return ['pool_cap' => '0.00', 'total_allocated' => '0.00', 'eligible_ranks_count' => 0, 'bundles' => []];
        }

        $runningTotal = '0.00';
        $allocatedLevels = [];
        $bundles = [];

        // Helper closure respecting exact pool cap so distribution can never exceed configured pool
        $capAmount = function (string $amount) use (&$runningTotal, $poolCap): string {
            $remaining = $this->decimalSub($poolCap, $runningTotal, 2);
            if (bccomp($remaining, '0.00', 2) <= 0) {
                return '0.00';
            }
            $capped = bccomp($amount, $remaining, 2) > 0 ? $remaining : $amount;
            $runningTotal = $this->decimalAdd($runningTotal, $capped, 2);

            return $capped;
        };

        // Step 1: Originating member's entitlement (global rule across all deposits).
        // - Year 1:
        //   * Rank 1 (Facilitator) ONLY is Spot Direct (never fall back to own rank if 0% / ineligible).
        //   * Ranks 2 through own rank inclusive are combined into ONE Regular Override entry for the same agent.
        //   * Ranks above own rank (ownRank+1 .. 12) are Regular Override / Gap entries.
        // - Year 2 onwards until maturity:
        //   * All eligible ranks from Facilitator (Rank 1) through the agent's own rank inclusive
        //     are combined into ONE Regular Direct entry for the agent.
        // - Schemes without any rank-specific rules fall back to their flat/generic own-rank rate.
        $useGlobalRankRule = $scheme !== null && (
            $hasRankRules
            || ($facLevel >= 1 && isset($rankRates[$facLevel]) && $rankRates[$facLevel]['eligible'])
        );
        $directBundleType = ($useGlobalRankRule && $year === 1 && ! $year1FacilitatorRegularOnly)
            ? Commission::TYPE_SPOT
            : $commissionType;
        $nonFacBundleType = ($useGlobalRankRule && $year === 1)
            ? Commission::TYPE_REGULAR
            : $commissionType;
        $directComponents = [];
        $selfOverrideComponents = [];

        if ($useGlobalRankRule && $year === 1 && $year1FacilitatorRegularOnly) {
            if ($facLevel >= 1 && isset($rankRates[$facLevel]) && $rankRates[$facLevel]['eligible']) {
                $facInfo = $rankRates[$facLevel];
                $facRank = $ranksByLevel[$facLevel];
                $facAmount = $capAmount($facInfo['is_fixed']
                    ? $facInfo['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $facInfo['rate']));
                $allocatedLevels[$facLevel] = true;

                if ($includeDirectBundle && bccomp($facAmount, '0.00', 2) > 0) {
                    $bundles[] = [
                        'recipient_agent' => $originatingAgent,
                        'recipient_rank' => $originatingRank,
                        'commission_type' => Commission::TYPE_REGULAR,
                        'is_override' => false,
                        'is_gap' => false,
                        'original_rank' => $facRank,
                        'missing_ranks' => null,
                        'own_allocation' => null,
                        'direct_components' => [[
                            'rank' => $facRank,
                            'rank_id' => $facRank->id,
                            'rank_level' => $facLevel,
                            'rank_name' => $facRank->name,
                            'rank_code' => $facRank->code,
                            'rule_id' => $facInfo['rule_id'],
                            'calculation_basis' => $facInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                            'rate' => $facInfo['rate'],
                            'amount' => $facAmount,
                            'component_type' => 'facilitator',
                            'reason' => "Year 1 Regular Facilitator entitlement (Rank {$facLevel} {$facRank->name}) allocated to {$originatingAgent->name}.",
                        ]],
                        'rule_id' => $facInfo['rule_id'] ?? null,
                        'rate' => $facInfo['rate'],
                        'amount' => $facAmount,
                        'allocation_reason' => "Year 1 Regular Facilitator entitlement (Rank {$facLevel} {$facRank->name}) allocated to {$originatingAgent->name}.",
                    ];
                }
            }

            return [
                'pool_cap' => $poolCap,
                'total_allocated' => $runningTotal,
                'eligible_ranks_count' => $eligibleRanksCount,
                'bundles' => $bundles,
            ];
        }

        if ($useGlobalRankRule) {
            if ($year === 1) {
                if ($facLevel >= 1 && isset($rankRates[$facLevel]) && $rankRates[$facLevel]['eligible']) {
                    $facInfo = $rankRates[$facLevel];
                    $facRank = $ranksByLevel[$facLevel];
                    $facAmount = $capAmount($facInfo['is_fixed']
                        ? $facInfo['fixed_amount']
                        : $this->decimalMulPercent($baseAmountNorm, $facInfo['rate']));
                    $allocatedLevels[$facLevel] = true;

                    if (bccomp($facAmount, '0.00', 2) > 0) {
                        $directComponents[] = [
                            'rank' => $facRank,
                            'rank_id' => $facRank->id,
                            'rank_level' => $facLevel,
                            'rank_name' => $facRank->name,
                            'rank_code' => $facRank->code,
                            'rule_id' => $facInfo['rule_id'],
                            'calculation_basis' => $facInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                            'rate' => $facInfo['rate'],
                            'amount' => $facAmount,
                            'component_type' => 'facilitator',
                            'reason' => "Year 1 Spot Facilitator entitlement (Rank {$facLevel} {$facRank->name}) allocated to {$originatingAgent->name}.",
                        ];
                    }
                } elseif ($facLevel >= 1) {
                    // Facilitator rank exists but is 0%/ineligible in Year 1 — do not reallocate it or fall back to own rank.
                    $allocatedLevels[$facLevel] = true;
                }

                // Ranks 2..ownRank inclusive become ONE combined Regular Override bundle for the originating agent.
                $startOverrideLevel = $facLevel >= 1 ? $facLevel + 1 : 2;
                if ($originatingLevel >= $startOverrideLevel) {
                    foreach ($ranksByLevel as $rLevel => $rRank) {
                        if ($rLevel < $startOverrideLevel || $rLevel > $originatingLevel) {
                            continue;
                        }

                        if (isset($allocatedLevels[$rLevel]) || ! isset($rankRates[$rLevel]) || ! $rankRates[$rLevel]['eligible']) {
                            continue;
                        }

                        $compInfo = $rankRates[$rLevel];
                        $compAmount = $capAmount($compInfo['is_fixed']
                            ? $compInfo['fixed_amount']
                            : $this->decimalMulPercent($baseAmountNorm, $compInfo['rate']));
                        $allocatedLevels[$rLevel] = true;

                        if (bccomp($compAmount, '0.00', 2) <= 0) {
                            continue;
                        }

                        $isOwnComponent = ($rLevel === $originatingLevel);
                        $componentLabel = $isOwnComponent ? 'own-rank' : 'intermediate rank';

                        $selfOverrideComponents[] = [
                            'rank' => $rRank,
                            'rank_id' => $rRank->id,
                            'rank_level' => $rLevel,
                            'rank_name' => $rRank->name,
                            'rank_code' => $rRank->code,
                            'rule_id' => $compInfo['rule_id'],
                            'calculation_basis' => $compInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                            'rate' => $compInfo['rate'],
                            'amount' => $compAmount,
                            'component_type' => $isOwnComponent ? 'own_rank' : 'intermediate_rank',
                            'reason' => "Year 1 Regular Override {$componentLabel} entitlement (Rank {$rLevel} {$rRank->name}) allocated to {$originatingAgent->name}.",
                        ];
                    }
                }
            } else {
                $startLevel = $facLevel >= 1 ? $facLevel : 1;

                foreach ($ranksByLevel as $rLevel => $rRank) {
                    if ($rLevel < $startLevel || $rLevel > $originatingLevel) {
                        continue;
                    }

                    if (isset($allocatedLevels[$rLevel]) || ! isset($rankRates[$rLevel]) || ! $rankRates[$rLevel]['eligible']) {
                        continue;
                    }

                    $compInfo = $rankRates[$rLevel];
                    $compAmount = $capAmount($compInfo['is_fixed']
                        ? $compInfo['fixed_amount']
                        : $this->decimalMulPercent($baseAmountNorm, $compInfo['rate']));
                    $allocatedLevels[$rLevel] = true;

                    if (bccomp($compAmount, '0.00', 2) <= 0) {
                        continue;
                    }

                    $isFacComponent = ($facLevel >= 1 && $rLevel === $facLevel);
                    $isOwnComponent = ($rLevel === $originatingLevel);
                    $componentType = $isFacComponent
                        ? 'facilitator'
                        : ($isOwnComponent ? 'own_rank' : 'intermediate_rank');
                    $componentLabel = $isFacComponent
                        ? 'Facilitator'
                        : ($isOwnComponent ? 'own-rank' : 'cumulative intermediate rank');

                    $directComponents[] = [
                        'rank' => $rRank,
                        'rank_id' => $rRank->id,
                        'rank_level' => $rLevel,
                        'rank_name' => $rRank->name,
                        'rank_code' => $rRank->code,
                        'rule_id' => $compInfo['rule_id'],
                        'calculation_basis' => $compInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                        'rate' => $compInfo['rate'],
                        'amount' => $compAmount,
                        'component_type' => $componentType,
                        'reason' => "Year {$year} cumulative {$componentLabel} entitlement (Rank {$rLevel} {$rRank->name}) allocated to {$originatingAgent->name}.",
                    ];
                }
            }
        } elseif ($originatingLevel >= 1 && isset($rankRates[$originatingLevel]) && $rankRates[$originatingLevel]['eligible']) {
            $paidInfo = $rankRates[$originatingLevel];
            $paidRank = $ranksByLevel[$originatingLevel];
            $paidAmount = $capAmount($paidInfo['is_fixed']
                ? $paidInfo['fixed_amount']
                : $this->decimalMulPercent($baseAmountNorm, $paidInfo['rate']));
            $allocatedLevels[$originatingLevel] = true;

            if (bccomp($paidAmount, '0.00', 2) > 0) {
                $directComponents[] = [
                    'rank' => $paidRank,
                    'rank_id' => $paidRank->id,
                    'rank_level' => $originatingLevel,
                    'rank_name' => $paidRank->name,
                    'rank_code' => $paidRank->code,
                    'rule_id' => $paidInfo['rule_id'],
                    'calculation_basis' => $paidInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                    'rate' => $paidInfo['rate'],
                    'amount' => $paidAmount,
                    'component_type' => 'own_rank',
                    'reason' => "Direct commission for originating member {$originatingAgent->name} (Rank {$originatingLevel} {$originatingRank?->name}).",
                ];
            }
        }

        if ($includeDirectBundle && $directComponents !== []) {
            $combinedRate = '0.000';
            $combinedAmount = '0.00';
            foreach ($directComponents as $comp) {
                $combinedRate = bcadd($combinedRate, $comp['rate'], 3);
                $combinedAmount = $this->decimalAdd($combinedAmount, $comp['amount'], 2);
            }

            $primaryComponent = $directComponents[count($directComponents) - 1];
            $directRangeLabel = static::formatRankRangesLabel(array_column($directComponents, 'rank_level'));
            $directReason = count($directComponents) > 2
                ? sprintf(
                    'Year %d cumulative %s (%s) = %s%% for %s.',
                    $year,
                    $directRangeLabel,
                    implode(' + ', array_map(
                        fn (array $c): string => "R{$c['rank_level']} {$c['rate']}%",
                        $directComponents
                    )),
                    $combinedRate,
                    $originatingAgent->name
                )
                : (count($directComponents) === 2
                    ? sprintf(
                        'Year %d %s = %s%% for %s.',
                        $year,
                        implode(' + ', array_map(
                            fn (array $c): string => match ($c['component_type']) {
                                'facilitator' => 'Facilitator ',
                                'own_rank' => 'Own Rank ',
                                default => 'Cumulative ',
                            }."(Rank {$c['rank_level']} {$c['rank_name']} {$c['rate']}%)",
                            $directComponents
                        )),
                        $combinedRate,
                        $originatingAgent->name
                    )
                    : $directComponents[0]['reason']);

            $bundles[] = [
                'recipient_agent' => $originatingAgent,
                'recipient_rank' => $originatingRank,
                'commission_type' => $directBundleType,
                'is_override' => false,
                'is_gap' => false,
                'original_rank' => $primaryComponent['rank'],
                'missing_ranks' => null,
                'own_allocation' => null,
                'direct_components' => $directComponents,
                'rule_id' => count($directComponents) === 1 ? ($directComponents[0]['rule_id'] ?? null) : null,
                'rate' => $combinedRate,
                'amount' => $combinedAmount,
                'allocation_reason' => $directReason,
            ];
        }

        if ($includeDirectBundle && $selfOverrideComponents !== []) {
            $overrideCombinedRate = '0.000';
            $overrideCombinedAmount = '0.00';
            foreach ($selfOverrideComponents as $comp) {
                $overrideCombinedRate = bcadd($overrideCombinedRate, $comp['rate'], 3);
                $overrideCombinedAmount = $this->decimalAdd($overrideCombinedAmount, $comp['amount'], 2);
            }

            $primaryOverrideComponent = $selfOverrideComponents[count($selfOverrideComponents) - 1];
            $overrideRangeLabel = static::formatRankRangesLabel(array_column($selfOverrideComponents, 'rank_level'));
            $selfOverrideReason = count($selfOverrideComponents) === 1
                ? $selfOverrideComponents[0]['reason']
                : sprintf(
                    'Year 1 Regular Override %s (%s) = %s%% for %s.',
                    $overrideRangeLabel,
                    implode(' + ', array_map(
                        fn (array $c): string => "R{$c['rank_level']} {$c['rate']}%",
                        $selfOverrideComponents
                    )),
                    $overrideCombinedRate,
                    $originatingAgent->name
                );

            $bundles[] = [
                'recipient_agent' => $originatingAgent,
                'recipient_rank' => $originatingRank,
                'commission_type' => Commission::TYPE_REGULAR,
                'is_override' => true,
                'is_gap' => false,
                'original_rank' => $primaryOverrideComponent['rank'],
                'missing_ranks' => null,
                'own_allocation' => null,
                'direct_components' => $selfOverrideComponents,
                'rule_id' => count($selfOverrideComponents) === 1 ? ($selfOverrideComponents[0]['rule_id'] ?? null) : null,
                'rate' => $overrideCombinedRate,
                'amount' => $overrideCombinedAmount,
                'allocation_reason' => $selfOverrideReason,
            ];
        }

        // Step 2: Traverse actual upline hierarchy with cycle & eligibility guards
        $ddAgent = Agent::getDeputyDirectorAgent();
        $ddActive = $ddAgent !== null && $ddAgent->isActive();
        $ddId = $ddActive ? (int) $ddAgent->id : null;
        $ddRank = $ddActive ? $this->getEffectiveRankForAgent($ddAgent, $transactionDate) : null;
        $ddLevel = $ddActive ? max($this->getRankOrder($ddRank), $maxRankLevel) : 0;

        $eligibleUpline = [];
        $highestLevelSoFar = $originatingLevel;
        $visited = [(int) $originatingAgent->id => true];
        $current = $originatingAgent;

        while ($current->parent_agent_id) {
            $ancestor = Agent::withTrashed()->with('rank')->find($current->parent_agent_id);
            if (! $ancestor || isset($visited[(int) $ancestor->id])) {
                break;
            }
            $visited[(int) $ancestor->id] = true;
            $current = $ancestor;

            // Soft-deleted / inactive / suspended / non-active members cannot collect rank or gap commissions
            if ($ancestor->trashed() || ! $ancestor->isActive()) {
                continue;
            }

            $ancestorRank = $this->getEffectiveRankForAgent($ancestor, $transactionDate);
            if (! $ancestorRank) {
                continue;
            }

            $ancestorLevel = $this->getRankOrder($ancestorRank);
            // Skip same-rank or lower-rank upline members
            if ($ancestorLevel <= $highestLevelSoFar) {
                continue;
            }

            $isSuperAdminAncestor = ($ddId !== null && (int) $ancestor->id === $ddId) || $ancestor->isDeputyDirector();
            $rankIsEligible = isset($rankRates[$ancestorLevel]) && $rankRates[$ancestorLevel]['eligible'];

            // Intermediate members must hold an eligible rank in the scheme to collect own/gap commission;
            // Super Admin (Rank 12) always remains eligible as final fallback recipient for vacant gaps.
            if (! $rankIsEligible && ! $isSuperAdminAncestor) {
                continue;
            }

            $eligibleUpline[] = [
                'agent' => $ancestor,
                'rank' => $ancestorRank,
                'level' => $ancestorLevel,
                'is_dd' => $isSuperAdminAncestor,
            ];
            $highestLevelSoFar = $ancestorLevel;
        }

        // Shares of ranks below the originating member have nobody in the upline to collect them,
        // so they belong to the Super Admin.
        $belowItems = [];
        if ($ddActive) {
            for ($rLevel = 1; $rLevel <= $originatingLevel; $rLevel++) {
                if (isset($allocatedLevels[$rLevel]) || ! isset($rankRates[$rLevel]) || ! $rankRates[$rLevel]['eligible']) {
                    continue;
                }

                $info = $rankRates[$rLevel];
                $rRank = $ranksByLevel[$rLevel];
                $rAmount = $capAmount($info['is_fixed']
                    ? $info['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $info['rate']));
                $allocatedLevels[$rLevel] = true;

                if (bccomp($rAmount, '0.00', 2) <= 0) {
                    continue;
                }

                $belowItems[] = [
                    'rank_id' => $rRank->id,
                    'rank_level' => $rLevel,
                    'rank_name' => $rRank->name,
                    'rank_code' => $rRank->code,
                    'rule_id' => $info['rule_id'],
                    'calculation_basis' => $info['calculation_basis'],
                    'rate' => $info['rate'],
                    'amount' => $rAmount,
                    'reason' => "Rank {$rLevel} ({$rRank->name}) share is not used by originating member {$originatingAgent->name} and is assigned to Super Admin {$ddAgent->name}.",
                ];
            }
        }

        // Step 3: Allocate vacant (gap) ranks to the next eligible higher-ranking member,
        // and occupied ranks to their respective eligible holders.
        $cursor = $originatingLevel + 1;
        $ddHandled = ($ddId !== null && (int) $originatingAgent->id === $ddId);

        foreach ($eligibleUpline as $entry) {
            /** @var Agent $recipient */
            $recipient = $entry['agent'];
            /** @var AgentRank $recipientRank */
            $recipientRank = $entry['rank'];
            $recipientLevel = (int) $entry['level'];
            if ($entry['is_dd'] || ($ddId !== null && (int) $recipient->id === $ddId)) {
                $ddHandled = true;
            }

            // Collect missing eligible ranks strictly between $cursor and $recipientLevel - 1
            $gapItems = [];
            $gapRateSum = '0.000';
            $gapAmountSum = '0.00';

            for ($rLevel = $cursor; $rLevel < $recipientLevel; $rLevel++) {
                if (isset($allocatedLevels[$rLevel]) || ! isset($rankRates[$rLevel]) || ! $rankRates[$rLevel]['eligible']) {
                    continue;
                }

                $info = $rankRates[$rLevel];
                $rRank = $ranksByLevel[$rLevel];
                $rRawAmount = $info['is_fixed']
                    ? $info['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $info['rate']);
                $rAmount = $capAmount($rRawAmount);
                $allocatedLevels[$rLevel] = true;

                if (bccomp($rAmount, '0.00', 2) <= 0) {
                    continue;
                }

                $gapRateSum = bcadd($gapRateSum, $info['rate'], 3);
                $gapAmountSum = $this->decimalAdd($gapAmountSum, $rAmount, 2);
                $gapItems[] = [
                    'rank_id' => $rRank->id,
                    'rank_level' => $rLevel,
                    'rank_name' => $rRank->name,
                    'rank_code' => $rRank->code,
                    'rule_id' => $info['rule_id'],
                    'calculation_basis' => $info['calculation_basis'],
                    'rate' => $info['rate'],
                    'amount' => $rAmount,
                    'reason' => "Vacant Rank {$rLevel} ({$rRank->name}) collected by {$recipient->name} (Rank {$recipientLevel} {$recipientRank->name}).",
                ];
            }

            if ($belowItems !== [] && (int) $recipient->id === $ddId) {
                foreach ($belowItems as $item) {
                    $gapRateSum = bcadd($gapRateSum, $item['rate'], 3);
                    $gapAmountSum = $this->decimalAdd($gapAmountSum, $item['amount'], 2);
                }
                $gapItems = array_merge($belowItems, $gapItems);
                $belowItems = [];
            }

            // Resolve recipient's own occupied-rank commission (if eligible & unallocated)
            $ownAllocation = null;
            $ownInfo = null;
            $ownAmount = '0.00';
            if (! isset($allocatedLevels[$recipientLevel]) && isset($rankRates[$recipientLevel]) && $rankRates[$recipientLevel]['eligible']) {
                $ownInfo = $rankRates[$recipientLevel];
                $ownRawAmount = $ownInfo['is_fixed']
                    ? $ownInfo['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $ownInfo['rate']);
                $ownAmount = $capAmount($ownRawAmount);
                $allocatedLevels[$recipientLevel] = true;

                if (bccomp($ownAmount, '0.00', 2) > 0) {
                    $ownReason = $entry['is_dd']
                        ? "Apex Rank {$recipientLevel} ({$recipientRank->name}) commission allocated to Super Admin {$recipient->name} from originating member {$originatingAgent->name}."
                        : "Occupied rank commission for Rank {$recipientLevel} ({$recipientRank->name}) allocated to active upline member {$recipient->name} from originating member {$originatingAgent->name}.";
                    $ownAllocation = [
                        'rank' => $recipientRank,
                        'rank_id' => $recipientRank->id,
                        'rank_level' => $recipientLevel,
                        'rank_name' => $recipientRank->name,
                        'rule_id' => $ownInfo['rule_id'],
                        'calculation_basis' => $ownInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                        'rate' => $ownInfo['rate'],
                        'amount' => $ownAmount,
                        'reason' => $ownReason,
                    ];
                }
            }

            // Combine Super Admin (Rank 12 DD) Gap + Own into ONE ledger bundle; keep intermediate uplines separate
            if ($entry['is_dd'] && $gapItems !== [] && $ownAllocation !== null) {
                $missingLabel = $this->formatRankRangesLabel(array_column($gapItems, 'rank_level'));
                $combinedRate = bcadd($gapRateSum, $ownAllocation['rate'], 3);
                $combinedAmount = $this->decimalAdd($gapAmountSum, $ownAllocation['amount'], 2);
                $bundles[] = [
                    'recipient_agent' => $recipient,
                    'recipient_rank' => $recipientRank,
                    'commission_type' => $nonFacBundleType,
                    'is_override' => true,
                    'is_gap' => true,
                    'original_rank' => $recipientRank,
                    'missing_ranks' => $gapItems,
                    'own_allocation' => $ownAllocation,
                    'rule_id' => $ownAllocation['rule_id'] ?? ($gapItems[0]['rule_id'] ?? null),
                    'rate' => $combinedRate,
                    'amount' => $combinedAmount,
                    'allocation_reason' => "Super Admin (Rank {$recipientLevel} {$recipientRank->name} {$ownAllocation['rate']}%) + Gap commission for vacant {$missingLabel} ({$gapRateSum}%) = {$combinedRate}% allocated to {$recipient->name} from originating member {$originatingAgent->name}.",
                ];
            } else {
                if ($gapItems !== []) {
                    $missingLabel = $this->formatRankRangesLabel(array_column($gapItems, 'rank_level'));
                    $prefix = $entry['is_dd'] ? 'Super Admin (Rank 12) fallback gap commission' : 'Gap commission';
                    $bundles[] = [
                        'recipient_agent' => $recipient,
                        'recipient_rank' => $recipientRank,
                        'commission_type' => $nonFacBundleType,
                        'is_override' => true,
                        'is_gap' => true,
                        'original_rank' => count($gapItems) === 1 ? $ranksByLevel[(int) $gapItems[0]['rank_level']] : null,
                        'missing_ranks' => $gapItems,
                        'own_allocation' => null,
                        'rule_id' => $gapItems[0]['rule_id'] ?? null,
                        'rate' => $gapRateSum,
                        'amount' => $gapAmountSum,
                        'allocation_reason' => "{$prefix} for vacant {$missingLabel} allocated to {$recipient->name} (Rank {$recipientLevel} {$recipientRank->name}) from originating member {$originatingAgent->name}.",
                    ];
                }

                if ($ownAllocation !== null && $ownInfo !== null) {
                    $bundles[] = [
                        'recipient_agent' => $recipient,
                        'recipient_rank' => $recipientRank,
                        'commission_type' => $nonFacBundleType,
                        'is_override' => true,
                        'is_gap' => false,
                        'original_rank' => $recipientRank,
                        'missing_ranks' => null,
                        'own_allocation' => null,
                        'rule_id' => $ownInfo['rule_id'],
                        'rate' => $ownInfo['rate'],
                        'amount' => $ownAmount,
                        'allocation_reason' => $ownAllocation['reason'],
                    ];
                }
            }

            $cursor = $recipientLevel + 1;
        }

        // Step 4: Super Admin (Rank 12) fallback for any remaining unallocated upper ranks
        if ($ddActive && ! $ddHandled) {
            $ddRankObj = $ddRank ?? ($ranksByLevel[$ddLevel] ?? null);
            $effectiveDdLevel = $ddRank ? $this->getRankOrder($ddRank) : $maxRankLevel;

            $remainingGapItems = [];
            $remainingGapRate = '0.000';
            $remainingGapAmount = '0.00';

            for ($rLevel = $cursor; $rLevel <= $maxRankLevel; $rLevel++) {
                // Skip DD's own level for gap list; resolve DD's own level cleanly below
                if ($rLevel === $effectiveDdLevel) {
                    continue;
                }
                if (isset($allocatedLevels[$rLevel]) || ! isset($rankRates[$rLevel]) || ! $rankRates[$rLevel]['eligible']) {
                    continue;
                }

                $info = $rankRates[$rLevel];
                $rRank = $ranksByLevel[$rLevel];
                $rRawAmount = $info['is_fixed']
                    ? $info['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $info['rate']);
                $rAmount = $capAmount($rRawAmount);
                $allocatedLevels[$rLevel] = true;

                if (bccomp($rAmount, '0.00', 2) <= 0) {
                    continue;
                }

                $remainingGapRate = bcadd($remainingGapRate, $info['rate'], 3);
                $remainingGapAmount = $this->decimalAdd($remainingGapAmount, $rAmount, 2);
                $remainingGapItems[] = [
                    'rank_id' => $rRank->id,
                    'rank_level' => $rLevel,
                    'rank_name' => $rRank->name,
                    'rank_code' => $rRank->code,
                    'rule_id' => $info['rule_id'],
                    'calculation_basis' => $info['calculation_basis'],
                    'rate' => $info['rate'],
                    'amount' => $rAmount,
                    'reason' => "Unallocated vacant Rank {$rLevel} ({$rRank->name}) assigned to Super Admin fallback {$ddAgent->name} (Rank {$effectiveDdLevel}).",
                ];
            }

            foreach ($belowItems as $item) {
                $remainingGapRate = bcadd($remainingGapRate, $item['rate'], 3);
                $remainingGapAmount = $this->decimalAdd($remainingGapAmount, $item['amount'], 2);
            }
            $remainingGapItems = array_merge($belowItems, $remainingGapItems);
            $belowItems = [];

            $ddOwnAllocation = null;
            $ddOwnRankObj = $ranksByLevel[$effectiveDdLevel] ?? $ddRankObj;
            if (! isset($allocatedLevels[$effectiveDdLevel]) && isset($rankRates[$effectiveDdLevel]) && $rankRates[$effectiveDdLevel]['eligible']) {
                $ddInfo = $rankRates[$effectiveDdLevel];
                $ddRawAmount = $ddInfo['is_fixed']
                    ? $ddInfo['fixed_amount']
                    : $this->decimalMulPercent($baseAmountNorm, $ddInfo['rate']);
                $ddAmount = $capAmount($ddRawAmount);
                $allocatedLevels[$effectiveDdLevel] = true;

                if (bccomp($ddAmount, '0.00', 2) > 0) {
                    $ddOwnAllocation = [
                        'rank' => $ddOwnRankObj,
                        'rank_id' => $ddOwnRankObj?->id,
                        'rank_level' => $effectiveDdLevel,
                        'rank_name' => $ddOwnRankObj?->name ?? $ddRankObj?->name,
                        'rule_id' => $ddInfo['rule_id'],
                        'calculation_basis' => $ddInfo['calculation_basis'] ?? CommissionRule::BASIS_DEPOSIT_AMOUNT,
                        'rate' => $ddInfo['rate'],
                        'amount' => $ddAmount,
                        'reason' => "Apex Rank {$effectiveDdLevel} ({$ddRankObj?->name}) commission allocated to Super Admin {$ddAgent->name} from originating member {$originatingAgent->name}.",
                    ];
                }
            }

            // Combine Super Admin (Rank 12) fallback gap + own apex commission into ONE record
            if ($remainingGapItems !== [] && $ddOwnAllocation !== null) {
                $missingLabel = $this->formatRankRangesLabel(array_column($remainingGapItems, 'rank_level'));
                $combinedRate = bcadd($remainingGapRate, $ddOwnAllocation['rate'], 3);
                $combinedAmount = $this->decimalAdd($remainingGapAmount, $ddOwnAllocation['amount'], 2);
                $bundles[] = [
                    'recipient_agent' => $ddAgent,
                    'recipient_rank' => $ddRankObj,
                    'commission_type' => $nonFacBundleType,
                    'is_override' => true,
                    'is_gap' => true,
                    'original_rank' => $ddOwnRankObj,
                    'missing_ranks' => $remainingGapItems,
                    'own_allocation' => $ddOwnAllocation,
                    'rule_id' => $ddOwnAllocation['rule_id'] ?? ($remainingGapItems[0]['rule_id'] ?? null),
                    'rate' => $combinedRate,
                    'amount' => $combinedAmount,
                    'allocation_reason' => "Super Admin (Rank {$effectiveDdLevel} {$ddRankObj?->name} {$ddOwnAllocation['rate']}%) + fallback gap commission for vacant {$missingLabel} ({$remainingGapRate}%) = {$combinedRate}% allocated to {$ddAgent->name} from originating member {$originatingAgent->name}.",
                ];
            } elseif ($remainingGapItems !== []) {
                $missingLabel = $this->formatRankRangesLabel(array_column($remainingGapItems, 'rank_level'));
                $bundles[] = [
                    'recipient_agent' => $ddAgent,
                    'recipient_rank' => $ddRankObj,
                    'commission_type' => $nonFacBundleType,
                    'is_override' => true,
                    'is_gap' => true,
                    'original_rank' => count($remainingGapItems) === 1 ? $ranksByLevel[(int) $remainingGapItems[0]['rank_level']] : null,
                    'missing_ranks' => $remainingGapItems,
                    'own_allocation' => null,
                    'rule_id' => $remainingGapItems[0]['rule_id'] ?? null,
                    'rate' => $remainingGapRate,
                    'amount' => $remainingGapAmount,
                    'allocation_reason' => "Super Admin (Rank {$effectiveDdLevel}) fallback gap commission for unallocated vacant {$missingLabel} from originating member {$originatingAgent->name}.",
                ];
            } elseif ($ddOwnAllocation !== null) {
                $bundles[] = [
                    'recipient_agent' => $ddAgent,
                    'recipient_rank' => $ddRankObj,
                    'commission_type' => $nonFacBundleType,
                    'is_override' => true,
                    'is_gap' => false,
                    'original_rank' => $ddOwnRankObj,
                    'missing_ranks' => null,
                    'own_allocation' => null,
                    'rule_id' => $ddOwnAllocation['rule_id'],
                    'rate' => $ddOwnAllocation['rate'],
                    'amount' => $ddOwnAllocation['amount'],
                    'allocation_reason' => $ddOwnAllocation['reason'],
                ];
            }
        }

        if ($belowItems !== []) {
            $missingLabel = $this->formatRankRangesLabel(array_column($belowItems, 'rank_level'));
            $belowRate = '0.000';
            $belowAmount = '0.00';
            foreach ($belowItems as $item) {
                $belowRate = bcadd($belowRate, $item['rate'], 3);
                $belowAmount = $this->decimalAdd($belowAmount, $item['amount'], 2);
            }
            $bundles[] = [
                'recipient_agent' => $ddAgent,
                'recipient_rank' => $ddRank,
                'commission_type' => $nonFacBundleType,
                'is_override' => true,
                'is_gap' => true,
                'original_rank' => count($belowItems) === 1 ? $ranksByLevel[(int) $belowItems[0]['rank_level']] : null,
                'missing_ranks' => $belowItems,
                'own_allocation' => null,
                'rule_id' => $belowItems[0]['rule_id'] ?? null,
                'rate' => $belowRate,
                'amount' => $belowAmount,
                'allocation_reason' => "Super Admin gap commission for vacant {$missingLabel} from originating member {$originatingAgent->name}.",
            ];
        }

        return [
            'pool_cap' => $poolCap,
            'total_allocated' => $runningTotal,
            'eligible_ranks_count' => $eligibleRanksCount,
            'bundles' => $bundles,
        ];
    }

    /**
     * Resolve the configured commission rate and eligibility for a single rank in a specific slot.
     * Never hardcodes commission percentages and never falls back to generic rules for upline/gap ranks.
     *
     * @return array{
     *     eligible: bool,
     *     rate: string,
     *     rule_id: ?int,
     *     source: string,
     *     calculation_basis: string,
     *     is_fixed: bool,
     *     fixed_amount: string
     * }
     */
    public function resolveRankRateForSlot(
        ?DepositScheme $scheme,
        ?Deposit $deposit,
        int $year,
        int $tenureMonths,
        AgentRank $rank,
        ?string $transactionDate,
        string $commissionType = Commission::TYPE_REGULAR,
        bool $isDirectSlot = false,
        bool $allowSpotFallbackToRegular = false,
        bool $allowRegularFallbackToSpot = false
    ): array {
        $none = [
            'eligible' => false,
            'rate' => '0.000',
            'rule_id' => null,
            'source' => 'none',
            'calculation_basis' => CommissionRule::BASIS_DEPOSIT_AMOUNT,
            'is_fixed' => false,
            'fixed_amount' => '0.00',
        ];

        if ($scheme && $this->isRankExplicitlyIneligibleForYear($scheme, $year, $rank)) {
            return $none;
        }

        // 1. Dynamic scheme_commission_rules (primary source for spot & regular rates)
        if ($scheme) {
            $dynRule = $this->resolveDynamicRule($scheme, $year, $tenureMonths, $rank, $transactionDate);
            if ($dynRule) {
                if ($commissionType === Commission::TYPE_SPOT && $year === 1) {
                    $spotRate = (float) $dynRule->spot_commission_rate;
                    $regRate = (float) $dynRule->regular_commission_rate;
                    $chosen = $spotRate > 0 ? $spotRate : ($allowSpotFallbackToRegular ? $regRate : 0.0);
                    if ($chosen > 0) {
                        return [
                            'eligible' => true,
                            'rate' => number_format($chosen, 3, '.', ''),
                            'rule_id' => null,
                            'source' => 'scheme_commission_rule',
                            'calculation_basis' => $scheme->isRecurringFrequency() ? CommissionRule::BASIS_COLLECTION_AMOUNT : CommissionRule::BASIS_DEPOSIT_AMOUNT,
                            'is_fixed' => false,
                            'fixed_amount' => '0.00',
                        ];
                    }

                    return $none;
                }

                $regRate = (float) $dynRule->regular_commission_rate;
                $spotRate = (float) $dynRule->spot_commission_rate;
                $chosenRegular = $regRate > 0 ? $regRate : ($year === 1 && $allowRegularFallbackToSpot ? $spotRate : 0.0);
                if ($chosenRegular > 0) {
                    return [
                        'eligible' => true,
                        'rate' => number_format($chosenRegular, 3, '.', ''),
                        'rule_id' => null,
                        'source' => 'scheme_commission_rule',
                        'calculation_basis' => $scheme->isRecurringFrequency() ? CommissionRule::BASIS_COLLECTION_AMOUNT : CommissionRule::BASIS_DEPOSIT_AMOUNT,
                        'is_fixed' => false,
                        'fixed_amount' => '0.00',
                    ];
                }

                // Dynamic rule has zero regular rate (e.g. Spot-only Year 1): do not leak spot rate from DepositSchemeRankCommission.
                return $none;
            }
        }

        // If spot slot requested and no dynamic spot rate exists (and fallback disallowed), do not pull regular legacy rules
        if ($commissionType === Commission::TYPE_SPOT && $year === 1 && ! $allowSpotFallbackToRegular) {
            return $none;
        }

        // 2. DepositSchemeRankCommission / CommissionRule (legacy fallback)
        if ($deposit) {
            $legacyRule = $this->findApplicableRuleForDeposit($deposit, $year, $deposit->agent, $rank, $isDirectSlot);
            if ($legacyRule && $legacyRule->isActive()) {
                $isFixed = $legacyRule->commission_type === CommissionRule::TYPE_FIXED;
                $rateVal = (float) $legacyRule->rate;
                if ($rateVal > 0) {
                    return [
                        'eligible' => true,
                        'rate' => $isFixed ? '0.000' : number_format($rateVal, 3, '.', ''),
                        'rule_id' => $legacyRule->exists ? $legacyRule->id : null,
                        'source' => $legacyRule->exists ? 'commission_rule' : 'deposit_scheme_rank_commission',
                        'calculation_basis' => (string) ($legacyRule->calculation_basis ?? CommissionRule::BASIS_DEPOSIT_AMOUNT),
                        'is_fixed' => $isFixed,
                        'fixed_amount' => $isFixed ? number_format($rateVal, 2, '.', '') : '0.00',
                    ];
                }
            }
        } elseif ($scheme) {
            // Lead / deposit-less scheme lookup
            $rankComm = DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                ->where('rank_id', $rank->id)
                ->where('payout_year', $year)
                ->first()
                ?? DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                    ->where('rank_id', $rank->id)
                    ->where('payout_year', 1)
                    ->first();

            if ($rankComm && $rankComm->is_eligible && (float) $rankComm->commission_percentage > 0) {
                return [
                    'eligible' => true,
                    'rate' => number_format((float) $rankComm->commission_percentage, 3, '.', ''),
                    'rule_id' => null,
                    'source' => 'deposit_scheme_rank_commission',
                    'calculation_basis' => 'LEAD_AMOUNT',
                    'is_fixed' => false,
                    'fixed_amount' => '0.00',
                ];
            }

            $today = $transactionDate ?? Carbon::today()->toDateString();
            $rule = CommissionRule::active()
                ->where('deposit_scheme_id', $scheme->id)
                ->where('rank_id', $rank->id)
                ->where('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
                ->first();

            if ($rule && (float) $rule->rate > 0) {
                $isFixed = $rule->commission_type === CommissionRule::TYPE_FIXED;

                return [
                    'eligible' => true,
                    'rate' => $isFixed ? '0.000' : number_format((float) $rule->rate, 3, '.', ''),
                    'rule_id' => $rule->id,
                    'source' => 'commission_rule',
                    'calculation_basis' => 'LEAD_AMOUNT',
                    'is_fixed' => $isFixed,
                    'fixed_amount' => $isFixed ? number_format((float) $rule->rate, 2, '.', '') : '0.00',
                ];
            }
        }

        return $none;
    }

    /**
     * Persist immutable per-rank allocation snapshot rows enforcing single active allocation per rank & slot.
     *
     * @param  array<int, array<string, mixed>>|null  $missingRanks
     * @param  array<string, mixed>|null  $ownAllocation
     * @param  array<int, array<string, mixed>>|null  $directComponents
     */
    protected function recordRankAllocationsForCommission(
        Commission $commission,
        string $sourceType,
        int $sourceId,
        string $allocationSlot,
        Agent $originatingAgent,
        Agent $recipientAgent,
        ?AgentRank $recipientRank,
        string $baseAmount,
        string $rate,
        string $allocatedAmount,
        bool $isGap,
        ?array $missingRanks,
        ?AgentRank $originalRank,
        ?string $allocationReason,
        ?array $ownAllocation = null,
        ?array $directComponents = null
    ): void {
        $recipientLevel = $this->getRankOrder($recipientRank);
        $recipientRankName = $recipientRank?->name ?? 'Unranked';

        if (! $isGap && is_array($directComponents) && $directComponents !== []) {
            foreach ($directComponents as $comp) {
                $compLevel = (int) ($comp['rank_level'] ?? 0);
                $compAmount = number_format((float) ($comp['amount'] ?? 0), 2, '.', '');
                if ($compLevel < 1 || bccomp($compAmount, '0.00', 2) <= 0) {
                    continue;
                }

                CommissionRankAllocation::create([
                    'commission_ledger_id' => $commission->id,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'allocation_slot' => $allocationSlot,
                    'deposit_id' => $commission->deposit_id,
                    'lead_id' => $commission->lead_id,
                    'deposit_collection_id' => $commission->deposit_collection_id,
                    'collection_payment_id' => $commission->collection_payment_id,
                    'originating_agent_id' => $originatingAgent->id,
                    'recipient_agent_id' => $recipientAgent->id,
                    'original_rank_id' => $comp['rank_id'] ?? null,
                    'original_rank_level' => $compLevel,
                    'original_rank_name' => (string) ($comp['rank_name'] ?? "Rank {$compLevel}"),
                    'recipient_rank_id' => $recipientRank?->id,
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : 0,
                    'recipient_rank_name' => $recipientRankName,
                    'is_gap' => false,
                    'commission_type' => (string) ($commission->commission_type ?? Commission::TYPE_REGULAR),
                    'payout_year' => max(1, (int) ($commission->payout_year ?? 1)),
                    'period' => $commission->period,
                    'base_amount' => $baseAmount,
                    'rate' => (string) ($comp['rate'] ?? '0.000'),
                    'allocated_amount' => $compAmount,
                    'allocation_reason' => (string) ($comp['reason'] ?? $allocationReason ?? ''),
                    'status' => CommissionRankAllocation::STATUS_ACTIVE,
                    'active_unique_key' => CommissionRankAllocation::buildActiveUniqueKey($allocationSlot, $compLevel),
                ]);
            }

            return;
        }

        if ($isGap && is_array($missingRanks) && $missingRanks !== []) {
            foreach ($missingRanks as $item) {
                $origLevel = (int) ($item['rank_level'] ?? 0);
                if ($origLevel < 1) {
                    continue;
                }

                CommissionRankAllocation::create([
                    'commission_ledger_id' => $commission->id,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'allocation_slot' => $allocationSlot,
                    'deposit_id' => $commission->deposit_id,
                    'lead_id' => $commission->lead_id,
                    'deposit_collection_id' => $commission->deposit_collection_id,
                    'collection_payment_id' => $commission->collection_payment_id,
                    'originating_agent_id' => $originatingAgent->id,
                    'recipient_agent_id' => $recipientAgent->id,
                    'original_rank_id' => $item['rank_id'] ?? null,
                    'original_rank_level' => $origLevel,
                    'original_rank_name' => (string) ($item['rank_name'] ?? "Rank {$origLevel}"),
                    'recipient_rank_id' => $recipientRank?->id,
                    'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : 0,
                    'recipient_rank_name' => $recipientRankName,
                    'is_gap' => true,
                    'commission_type' => (string) ($commission->commission_type ?? Commission::TYPE_REGULAR),
                    'payout_year' => max(1, (int) ($commission->payout_year ?? 1)),
                    'period' => $commission->period,
                    'base_amount' => $baseAmount,
                    'rate' => (string) ($item['rate'] ?? '0.000'),
                    'allocated_amount' => (string) ($item['amount'] ?? '0.00'),
                    'allocation_reason' => (string) ($item['reason'] ?? $allocationReason ?? ''),
                    'status' => CommissionRankAllocation::STATUS_ACTIVE,
                    'active_unique_key' => CommissionRankAllocation::buildActiveUniqueKey($allocationSlot, $origLevel),
                ]);
            }

            // When Super Admin's own apex rank commission is combined into this ledger record, also record its rank snapshot row
            if (is_array($ownAllocation) && $ownAllocation !== []) {
                $ownRank = $ownAllocation['rank'] ?? $originalRank ?? $recipientRank;
                $ownLevel = (int) ($ownAllocation['rank_level'] ?? $this->getRankOrder($ownRank));
                if ($ownLevel >= 1) {
                    CommissionRankAllocation::create([
                        'commission_ledger_id' => $commission->id,
                        'source_type' => $sourceType,
                        'source_id' => $sourceId,
                        'allocation_slot' => $allocationSlot,
                        'deposit_id' => $commission->deposit_id,
                        'lead_id' => $commission->lead_id,
                        'deposit_collection_id' => $commission->deposit_collection_id,
                        'collection_payment_id' => $commission->collection_payment_id,
                        'originating_agent_id' => $originatingAgent->id,
                        'recipient_agent_id' => $recipientAgent->id,
                        'original_rank_id' => $ownAllocation['rank_id'] ?? $ownRank?->id,
                        'original_rank_level' => $ownLevel,
                        'original_rank_name' => (string) ($ownAllocation['rank_name'] ?? $ownRank?->name ?? "Rank {$ownLevel}"),
                        'recipient_rank_id' => $recipientRank?->id,
                        'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : 0,
                        'recipient_rank_name' => $recipientRankName,
                        'is_gap' => false,
                        'commission_type' => (string) ($commission->commission_type ?? Commission::TYPE_REGULAR),
                        'payout_year' => max(1, (int) ($commission->payout_year ?? 1)),
                        'period' => $commission->period,
                        'base_amount' => $baseAmount,
                        'rate' => (string) ($ownAllocation['rate'] ?? '0.000'),
                        'allocated_amount' => (string) ($ownAllocation['amount'] ?? '0.00'),
                        'allocation_reason' => (string) ($ownAllocation['reason'] ?? $allocationReason ?? ''),
                        'status' => CommissionRankAllocation::STATUS_ACTIVE,
                        'active_unique_key' => CommissionRankAllocation::buildActiveUniqueKey($allocationSlot, $ownLevel),
                    ]);
                }
            }

            return;
        }

        $origLevel = $this->getRankOrder($originalRank ?? $recipientRank);
        if ($origLevel < 1) {
            return;
        }

        CommissionRankAllocation::create([
            'commission_ledger_id' => $commission->id,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'allocation_slot' => $allocationSlot,
            'deposit_id' => $commission->deposit_id,
            'lead_id' => $commission->lead_id,
            'deposit_collection_id' => $commission->deposit_collection_id,
            'collection_payment_id' => $commission->collection_payment_id,
            'originating_agent_id' => $originatingAgent->id,
            'recipient_agent_id' => $recipientAgent->id,
            'original_rank_id' => ($originalRank ?? $recipientRank)?->id,
            'original_rank_level' => $origLevel,
            'original_rank_name' => (string) (($originalRank ?? $recipientRank)?->name ?? "Rank {$origLevel}"),
            'recipient_rank_id' => $recipientRank?->id,
            'recipient_rank_level' => $recipientLevel > 0 ? $recipientLevel : 0,
            'recipient_rank_name' => $recipientRankName,
            'is_gap' => false,
            'commission_type' => (string) ($commission->commission_type ?? Commission::TYPE_REGULAR),
            'payout_year' => max(1, (int) ($commission->payout_year ?? 1)),
            'period' => $commission->period,
            'base_amount' => $baseAmount,
            'rate' => $rate,
            'allocated_amount' => $allocatedAmount,
            'allocation_reason' => (string) ($allocationReason ?? ''),
            'status' => CommissionRankAllocation::STATUS_ACTIVE,
            'active_unique_key' => CommissionRankAllocation::buildActiveUniqueKey($allocationSlot, $origLevel),
        ]);
    }

    /**
     * Reverse all active rank allocations attached to a commission ledger row.
     */
    protected function reverseAllocationsForCommission(Commission $commission): void
    {
        CommissionRankAllocation::where('commission_ledger_id', $commission->id)
            ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
            ->update([
                'status' => CommissionRankAllocation::STATUS_REVERSED,
                'active_unique_key' => null,
            ]);
    }

    /**
     * Build the full transaction commission distribution breakdown for a given commission record.
     *
     * @return array{
     *     commissions: Collection<int, Commission>,
     *     rank_allocations: Collection<int, CommissionRankAllocation>,
     *     direct_total: float,
     *     override_total: float,
     *     gap_total: float,
     *     grand_total: float
     * }
     */
    public function getTransactionBreakdown(Commission $commission): array
    {
        $commQuery = Commission::with([
            'agent' => fn ($q) => $q->withTrashed()->with('rank'),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'rankAllocations.originalRank',
            'lead',
            'deposit.scheme',
            'rule',
        ]);

        if ($commission->deposit_id) {
            $commQuery->where('deposit_id', $commission->deposit_id);
        } elseif ($commission->lead_id) {
            $commQuery->where('lead_id', $commission->lead_id);
        } else {
            $commQuery->where('id', $commission->id);
        }

        $commissions = $commQuery
            ->orderBy('payout_year')
            ->orderBy('period')
            ->orderBy('is_gap')
            ->orderBy('is_override')
            ->orderBy('id')
            ->get();

        $allocQuery = CommissionRankAllocation::with([
            'originatingAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'recipientAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'recipientRank',
            'commission',
        ]);

        if ($commission->deposit_id) {
            $allocQuery->where('deposit_id', $commission->deposit_id);
        } elseif ($commission->lead_id) {
            $allocQuery->where('lead_id', $commission->lead_id);
        } else {
            $allocQuery->where('commission_ledger_id', $commission->id);
        }

        $rankAllocations = $allocQuery
            ->orderBy('payout_year')
            ->orderBy('period')
            ->orderBy('original_rank_level')
            ->orderBy('id')
            ->get();

        $active = $commissions->reject(fn (Commission $c): bool => $c->isRejected());

        $directSum = '0.00';
        $overrideSum = '0.00';
        $gapSum = '0.00';

        foreach ($active as $row) {
            $amt = number_format((float) $row->calculated_amount, 2, '.', '');
            if ($row->isGap()) {
                $gapParts = $row->getGapComponentSummary();
                if ($gapParts['has_own']) {
                    $gapSum = $this->decimalAdd($gapSum, number_format($gapParts['gap_amount'], 2, '.', ''), 2);
                    $overrideSum = $this->decimalAdd($overrideSum, number_format($gapParts['own_amount'], 2, '.', ''), 2);
                } else {
                    $gapSum = $this->decimalAdd($gapSum, $amt, 2);
                }
            } elseif ($row->is_override) {
                $overrideSum = $this->decimalAdd($overrideSum, $amt, 2);
            } else {
                $directSum = $this->decimalAdd($directSum, $amt, 2);
            }
        }

        $grandSum = $this->decimalAdd($this->decimalAdd($directSum, $overrideSum, 2), $gapSum, 2);

        return [
            'commissions' => $commissions,
            'rank_allocations' => $rankAllocations,
            'direct_total' => (float) $directSum,
            'override_total' => (float) $overrideSum,
            'gap_total' => (float) $gapSum,
            'grand_total' => (float) $grandSum,
        ];
    }

    /**
     * Restrict a commission query to active rows OR manually rejected rows,
     * while allowing system-reversed/recalculated rows (deposit/lead/collection reversal) to be regenerated.
     */
    protected function applyActiveOrManuallyRejectedConstraint($query): void
    {
        $query->where('status', '!=', Commission::STATUS_REJECTED)
            ->orWhere(function ($rq): void {
                $rq->where('status', Commission::STATUS_REJECTED)
                    ->where(function ($rrq): void {
                        $rrq->whereNull('rejection_reason')
                            ->orWhere(function ($nrq): void {
                                $nrq->where('rejection_reason', 'not like', 'Deposit [%] cancelled/rejected:%')
                                    ->where('rejection_reason', 'not like', 'Deposit [%] modified:%')
                                    ->where('rejection_reason', 'not like', 'Lead [%] cancelled/reversed:%')
                                    ->where('rejection_reason', 'not like', 'Collection [%] reversed:%')
                                    ->where('rejection_reason', 'not like', 'Pigmi/DD collection [%] reversed:%')
                                    ->where('rejection_reason', 'not like', 'Audit reconciliation:%');
                            });
                    });
            });
    }

    /**
     * Build a deterministic slot key identifying a single commission allocation event.
     */
    protected function buildAllocationSlot(
        string $sourceType,
        int $sourceId,
        int $year,
        string $commissionType,
        ?string $period = null,
        bool $includePeriod = false
    ): string {
        $base = "{$sourceType}:{$sourceId}:y{$year}";
        if ($includePeriod && $period !== null && $period !== '') {
            $base .= ":p{$period}";
        }

        return "{$base}:{$commissionType}";
    }

    /**
     * Scale per-rank missing-rank breakdown items for scheduled sub-annual slices with penny reconciliation.
     *
     * @param  array<int, array<string, mixed>>  $missingRanks
     * @return array<int, array<string, mixed>>
     */
    protected function scaleMissingRanksForSlice(array $missingRanks, int $slicesInYear, bool $isLastSlice): array
    {
        if ($slicesInYear <= 1) {
            return $missingRanks;
        }

        $scaled = [];
        foreach ($missingRanks as $item) {
            $annualRate = (string) ($item['rate'] ?? '0.000');
            $annualAmt = (string) ($item['amount'] ?? '0.00');
            $sliceRate = $this->roundHalfUpDecimal(bcdiv($annualRate, (string) $slicesInYear, 6), 3);
            $baseAmt = bcdiv($annualAmt, (string) $slicesInYear, 2);
            $sliceAmt = $isLastSlice
                ? $this->decimalSub($annualAmt, bcmul($baseAmt, (string) ($slicesInYear - 1), 2), 2)
                : $baseAmt;

            $item['rate'] = $sliceRate;
            $item['amount'] = $sliceAmt;
            $scaled[] = $item;
        }

        return $scaled;
    }

    /**
     * Format rank level integers into compact human-readable ranges (e.g. "Ranks 2–4, 6–7").
     *
     * @param  array<int, int|string>  $levels
     */
    public static function formatRankRangesLabel(array $levels): string
    {
        $clean = array_values(array_unique(array_map('intval', $levels)));
        sort($clean, SORT_NUMERIC);

        if ($clean === []) {
            return 'Ranks';
        }

        if (count($clean) === 1) {
            return 'Rank '.$clean[0];
        }

        $ranges = [];
        $start = $clean[0];
        $prev = $clean[0];
        for ($i = 1, $len = count($clean); $i < $len; $i++) {
            if ($clean[$i] === $prev + 1) {
                $prev = $clean[$i];

                continue;
            }
            $ranges[] = $start === $prev ? (string) $start : "{$start}–{$prev}";
            $start = $clean[$i];
            $prev = $clean[$i];
        }
        $ranges[] = $start === $prev ? (string) $start : "{$start}–{$prev}";

        return 'Ranks '.implode(', ', $ranges);
    }

    /**
     * Round a numeric decimal string using exact decimal half-up rounding via bcmath.
     */
    public function roundHalfUpDecimal(string $value, int $precision = 2): string
    {
        $normalized = trim($value);
        if ($normalized === '' || ! is_numeric($normalized)) {
            return number_format(0, $precision, '.', '');
        }

        $isNegative = str_starts_with($normalized, '-');
        $absValue = $isNegative ? substr($normalized, 1) : $normalized;
        $factor = '0.'.str_repeat('0', $precision).'5';
        $rounded = bcadd($absValue, $factor, $precision);

        if ($isNegative && bccomp($rounded, '0', $precision) > 0) {
            return '-'.$rounded;
        }

        return $rounded;
    }

    /**
     * Add two decimal strings with bcmath precision.
     */
    public function decimalAdd(string $a, string $b, int $scale = 2): string
    {
        return bcadd($a, $b, $scale);
    }

    /**
     * Subtract two decimal strings with bcmath precision.
     */
    public function decimalSub(string $a, string $b, int $scale = 2): string
    {
        return bcsub($a, $b, $scale);
    }

    /**
     * Multiply a base monetary amount by a percentage rate using exact decimal arithmetic (half-up to 2 decimals).
     */
    public function decimalMulPercent(string $baseAmount, string $ratePercent): string
    {
        $rateFraction = bcdiv($ratePercent, '100', 8);
        $rawProduct = bcmul($baseAmount, $rateFraction, 6);

        return $this->roundHalfUpDecimal($rawProduct, 2);
    }
}
