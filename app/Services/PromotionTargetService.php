<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AgentPromotionHistory;
use App\Models\AgentPromotionProgress;
use App\Models\AuditLog;
use App\Models\CareerHistory;
use App\Models\CareerLevel;
use App\Models\CollectionPayment;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\FinancialYear;
use App\Models\Lead;
use App\Models\PromotionAdjustment;
use App\Models\PromotionContribution;
use App\Models\PromotionRankTarget;
use App\Models\PromotionRequest;
use App\Models\PromotionRule;
use App\Models\PromotionSchemeWeightage;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Centralized Agent Rank Promotion Target Calculation Engine.
 *
 * All financial calculations use PHP BCMath strictly (never floating-point arithmetic).
 * Completely independent from commission and gap commission distribution logic.
 */
class PromotionTargetService
{
    public const INTERNAL_SCALE = 8;

    public const MONEY_SCALE = 2;

    public const PERCENT_SCALE = 4;

    public function __construct(
        protected ?PromotionEligibilityService $eligibilityService = null,
        protected ?AgentNotificationService $notificationService = null,
    ) {
        $this->eligibilityService ??= app(PromotionEligibilityService::class);
        $this->notificationService ??= app(AgentNotificationService::class);
    }

    // ─── Exact BCMath Financial Helpers ──────────────────────────────────────

    /**
     * Normalise any numeric input into an exact decimal string with the requested scale.
     */
    public function toDecimal(string|int|float|null $value, int $scale = self::MONEY_SCALE): string
    {
        if ($value === null || $value === '') {
            return bcadd('0', '0', $scale);
        }

        if (is_int($value)) {
            return bcadd((string) $value, '0', $scale);
        }

        if (is_float($value)) {
            $formatted = number_format($value, $scale + 2, '.', '');

            return $this->roundDecimal($formatted, $scale);
        }

        $clean = trim(str_replace([',', '₹', ' '], '', $value));
        if ($clean === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $clean)) {
            return bcadd('0', '0', $scale);
        }

        return $this->roundDecimal($clean, $scale);
    }

    /**
     * Half-up decimal rounding using BCMath (safe for both positive and negative numbers).
     */
    public function roundDecimal(string $value, int $scale = self::MONEY_SCALE): string
    {
        $clean = trim($value);
        if ($clean === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $clean)) {
            return bcadd('0', '0', $scale);
        }

        $isNegative = str_starts_with($clean, '-');
        $absValue = $isNegative ? substr($clean, 1) : $clean;
        $increment = '0.'.str_repeat('0', $scale).'5';

        $roundedAbs = bcadd($absValue, $increment, $scale);
        if ($isNegative && bccomp($roundedAbs, '0', $scale) !== 0) {
            return '-'.$roundedAbs;
        }

        return $roundedAbs;
    }

    /**
     * Eligible Promotion Amount = Eligible Deposit Amount × Promotion Weightage / 100
     */
    public function calculateWeightedCredit(string|int|float|null $eligibleAmount, string|int|float|null $weightagePercentage): string
    {
        $amount = $this->toDecimal($eligibleAmount, self::INTERNAL_SCALE);
        $weight = $this->toDecimal($weightagePercentage, self::INTERNAL_SCALE);

        if (bccomp($amount, '0', self::INTERNAL_SCALE) <= 0 || bccomp($weight, '0', self::INTERNAL_SCALE) <= 0) {
            return '0.00';
        }

        $product = bcmul($amount, $weight, self::INTERNAL_SCALE);
        $raw = bcdiv($product, '100', self::INTERNAL_SCALE);

        return $this->roundDecimal($raw, self::MONEY_SCALE);
    }

    /**
     * Progress / Share (%) = part / whole × 100
     */
    public function calculatePercentage(string|int|float|null $part, string|int|float|null $whole, int $scale = self::PERCENT_SCALE): string
    {
        $num = $this->toDecimal($part, self::INTERNAL_SCALE);
        $den = $this->toDecimal($whole, self::INTERNAL_SCALE);

        if (bccomp($den, '0', self::INTERNAL_SCALE) <= 0) {
            return $this->toDecimal('0', $scale);
        }

        $product = bcmul($num, '100', self::INTERNAL_SCALE);
        $raw = bcdiv($product, $den, self::INTERNAL_SCALE);

        return $this->roundDecimal($raw, $scale);
    }

    // ─── Policy & Rule Resolution ────────────────────────────────────────────

    /**
     * Load global promotion policy settings from the settings table.
     *
     * @return array<string, mixed>
     */
    public function getPolicySettings(): array
    {
        $rawMaxDepth = Setting::get('career.downline_max_depth', null);
        $maxDepth = ($rawMaxDepth !== null && $rawMaxDepth !== '' && is_numeric($rawMaxDepth))
            ? max(1, (int) $rawMaxDepth)
            : null;

        return [
            'composition_enabled' => filter_var(Setting::get('career.composition_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'composition_basis' => (string) (Setting::get('career.composition_basis', PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED) ?: PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED),
            'composition_mode' => (string) (Setting::get('career.composition_mode', PromotionRankTarget::COMPOSITION_MODE_MINIMUM) ?: PromotionRankTarget::COMPOSITION_MODE_MINIMUM),
            'mandatory_fd_percentage' => $this->toDecimal(Setting::get('career.fd_composition_percentage', '90.00'), 2),
            'mandatory_rd_percentage' => $this->toDecimal(Setting::get('career.rd_composition_percentage', '10.00'), 2),
            'rd_calculation_basis' => (string) (Setting::get('career.rd_calculation_basis', PromotionRankTarget::RD_BASIS_CONTRACTED) ?: PromotionRankTarget::RD_BASIS_CONTRACTED),
            'contribution_scope' => (string) (Setting::get('career.contribution_scope', PromotionRankTarget::SCOPE_BOTH) ?: PromotionRankTarget::SCOPE_BOTH),
            'downline_max_depth' => $maxDepth,
            'carry_forward_mode' => (string) (Setting::get('career.carry_forward_mode', PromotionRankTarget::CARRY_FULL) ?: PromotionRankTarget::CARRY_FULL),
            'require_payment_verification' => filter_var(Setting::get('career.require_payment_verification', '1'), FILTER_VALIDATE_BOOLEAN),
            'require_converted_lead' => filter_var(Setting::get('career.require_converted_lead', '0'), FILTER_VALIDATE_BOOLEAN),
            'auto_promotion_enabled' => filter_var(Setting::get('career.auto_promotion_enabled', '0'), FILTER_VALIDATE_BOOLEAN),
            'post_promotion_reversal_policy' => (string) (Setting::get('career.post_promotion_reversal_policy', PromotionRankTarget::REVERSAL_MANUAL_REVIEW) ?: PromotionRankTarget::REVERSAL_MANUAL_REVIEW),
        ];
    }

    /**
     * Resolve the active, date-effective PromotionRankTarget for an agent's next rank promotion.
     */
    public function resolveRankTarget(
        Agent $agent,
        ?CareerLevel $targetRank = null,
        ?string $asOfDate = null,
        ?int $financialYearId = null
    ): ?PromotionRankTarget {
        $currentRank = $agent->careerLevel ?? ($agent->rank_id ? CareerLevel::find($agent->rank_id) : null);
        if (! $currentRank) {
            return null;
        }

        $nextRank = $targetRank ?? $currentRank->nextLevel();
        if (! $nextRank) {
            return null;
        }

        $baseQuery = PromotionRankTarget::query()
            ->with(['fromRank', 'toRank', 'promotionRule', 'financialYear'])
            ->active()
            ->effective($asOfDate)
            ->where('from_rank_id', $currentRank->id)
            ->where('to_rank_id', $nextRank->id);

        if ($financialYearId !== null) {
            $explicitFy = (clone $baseQuery)
                ->where('financial_year_id', $financialYearId)
                ->orderByDesc('rule_version')
                ->orderByDesc('id')
                ->first();
            if ($explicitFy) {
                return $explicitFy;
            }
        }

        $currentFyTarget = (clone $baseQuery)
            ->whereHas('financialYear', fn (Builder $q) => $q
                ->where('is_current', true)
                ->where(fn (Builder $sq) => $sq->whereNull('status')->orWhere('status', '!=', FinancialYear::STATUS_CLOSED)))
            ->orderByDesc('rule_version')
            ->orderByDesc('id')
            ->first();

        if ($currentFyTarget) {
            return $currentFyTarget;
        }

        $globalTarget = (clone $baseQuery)
            ->whereNull('financial_year_id')
            ->orderByDesc('rule_version')
            ->orderByDesc('id')
            ->first();

        if ($globalTarget) {
            return $globalTarget;
        }

        $fallbackTarget = (clone $baseQuery)
            ->orderByDesc('rule_version')
            ->orderByDesc('id')
            ->first();

        if ($fallbackTarget) {
            return $fallbackTarget;
        }

        // Fallback dynamically from existing promotion_rules / ranks configuration (no hardcoded targets)
        $rule = $this->eligibilityService->findApplicableRule($agent, $nextRank, $asOfDate);
        $settings = $this->getPolicySettings();

        $requiredTarget = $rule
            ? $this->toDecimal($rule->min_team_deposit, 2)
            : $this->toDecimal($nextRank->minimum_deposit_amount ?? $nextRank->min_deposit_amount ?? '0.00', 2);

        $synthetic = new PromotionRankTarget([
            'promotion_rule_id' => $rule?->id,
            'from_rank_id' => $currentRank->id,
            'to_rank_id' => $nextRank->id,
            'financial_year_id' => $rule?->financial_year_id,
            'rule_version' => (int) ($rule?->rule_version ?? 1),
            'required_promotion_target' => $requiredTarget,
            'min_personal_target' => $rule ? $this->toDecimal($rule->min_individual_deposit, 2) : '0.00',
            'mandatory_fd_percentage' => $rule ? $this->toDecimal($rule->fd_composition_percentage, 2) : $settings['mandatory_fd_percentage'],
            'mandatory_rd_percentage' => $rule ? $this->toDecimal($rule->rd_composition_percentage, 2) : $settings['mandatory_rd_percentage'],
            'composition_enabled' => $rule ? (bool) ($rule->composition_enabled ?? $settings['composition_enabled']) : $settings['composition_enabled'],
            'composition_basis' => $rule?->composition_basis ?: $settings['composition_basis'],
            'composition_mode' => $rule?->composition_mode ?: $settings['composition_mode'],
            'rd_calculation_basis' => $rule?->rd_calculation_basis ?: $settings['rd_calculation_basis'],
            'contribution_scope' => $rule?->contribution_scope ?: $settings['contribution_scope'],
            'downline_max_depth' => $rule?->downline_max_depth ?? $settings['downline_max_depth'],
            'downline_levels' => $rule?->downline_levels,
            'eligible_source_rank_ids' => $rule?->eligible_source_rank_ids,
            'target_period' => $rule?->calculation_period ?: PromotionRule::PERIOD_ALL_TIME,
            'carry_forward_mode' => $rule?->carry_forward_mode ?: $settings['carry_forward_mode'],
            'require_payment_verification' => $rule ? (bool) ($rule->require_payment_verification ?? $settings['require_payment_verification']) : $settings['require_payment_verification'],
            'require_converted_lead' => $rule ? (bool) ($rule->require_converted_lead ?? $settings['require_converted_lead']) : $settings['require_converted_lead'],
            'auto_promote' => $rule ? (! $rule->requires_approval && $settings['auto_promotion_enabled']) : false,
            'post_promotion_reversal_policy' => $rule?->post_promotion_reversal_policy ?: $settings['post_promotion_reversal_policy'],
            'is_active' => true,
        ]);

        $synthetic->setRelation('fromRank', $currentRank);
        $synthetic->setRelation('toRank', $nextRank);
        if ($rule) {
            $synthetic->setRelation('promotionRule', $rule);
        }

        return $synthetic;
    }

    /**
     * Resolve the period key for progress/contribution bucketing based on target period configuration.
     */
    public function resolvePeriodKey(?PromotionRankTarget $target = null, ?string $date = null): string
    {
        $period = $target?->target_period ?: PromotionRule::PERIOD_ALL_TIME;
        $refDate = $date ? Carbon::parse($date) : Carbon::today();

        return match ($period) {
            PromotionRule::PERIOD_FINANCIAL_YEAR => $this->resolveFinancialYearCode($target?->financial_year_id, $refDate),
            PromotionRule::PERIOD_CURRENT_MONTH => 'M:'.$refDate->format('Y-m'),
            PromotionRule::PERIOD_CALENDAR_YEAR => 'Y:'.$refDate->format('Y'),
            PromotionRule::PERIOD_LAST_30_DAYS => 'ROLLING_30D',
            PromotionRule::PERIOD_LAST_90_DAYS => 'ROLLING_90D',
            PromotionRule::PERIOD_LAST_365_DAYS => 'ROLLING_365D',
            default => 'ALL',
        };
    }

    protected function resolveFinancialYearCode(?int $financialYearId, Carbon $refDate): string
    {
        if ($financialYearId) {
            $fy = FinancialYear::find($financialYearId);
            if ($fy && $fy->code) {
                return 'FY:'.$fy->code;
            }
        }

        $currentFy = FinancialYear::current()
            ?? FinancialYear::query()
                ->whereDate('start_date', '<=', $refDate->toDateString())
                ->whereDate('end_date', '>=', $refDate->toDateString())
                ->first();

        if ($currentFy && $currentFy->code) {
            return 'FY:'.$currentFy->code;
        }

        $startYear = $refDate->month >= 4 ? $refDate->year : $refDate->year - 1;
        $endYearShort = substr((string) ($startYear + 1), -2);

        return "FY:FY{$startYear}-{$endYearShort}";
    }

    /**
     * Normalize deposit scheme type to standard buckets (FD, RD, DD, or raw uppercase code).
     */
    public function normalizeSchemeType(?string $rawType): string
    {
        $clean = strtoupper(trim((string) $rawType));

        if (in_array($clean, ['RD', 'RECURRING', 'RECURRING DEPOSIT'], true)) {
            return 'RD';
        }
        if (DepositScheme::isDailyDepositType($clean)) {
            return 'DD';
        }
        if (in_array($clean, ['FD', 'FIXED', 'FIXED DEPOSIT', 'DOUBLE'], true)) {
            return 'FD';
        }

        return $clean !== '' ? $clean : 'OTHER';
    }

    /**
     * Resolve exact date-effective promotion weightage with rank-specific override precedence.
     * Never invents weightages for unspecified schemes or tenures.
     *
     * Priority:
     * 1. Rank-specific override matching exact deposit_scheme_id
     * 2. Rank-specific override matching scheme_type + tenure_years
     * 3. Standard rule matching exact deposit_scheme_id
     * 4. Standard rule matching scheme_type + tenure_years
     * 5. Unconfigured -> 0.0000%
     *
     * @return array{
     *     weightage_id: ?int,
     *     weightage_percentage: string,
     *     rule_version: int,
     *     scope: string,
     *     is_configured: bool,
     *     is_rank_override: bool,
     *     effective_from: ?string
     * }
     */
    public function resolveWeightage(
        Deposit $deposit,
        ?CareerLevel $targetRank = null,
        ?string $asOfDate = null
    ): array {
        $deposit->loadMissing('scheme');
        $scheme = $deposit->scheme;
        $schemeId = $deposit->deposit_scheme_id ?: $scheme?->id;
        $rawType = $deposit->deposit_type ?: $scheme?->scheme_type ?: 'FD';
        $schemeType = $this->normalizeSchemeType($rawType);
        $tenureYears = $deposit->getTenureInYears();
        $date = $asOfDate ?: ($deposit->start_date?->toDateString() ?? $deposit->deposit_date?->toDateString() ?? now()->toDateString());
        $targetRankId = $targetRank?->id;

        $baseQuery = PromotionSchemeWeightage::query()
            ->active()
            ->effective($date);

        // 1. Rank-specific exact scheme override
        if ($targetRankId && $schemeId) {
            $match = (clone $baseQuery)
                ->where('target_rank_id', $targetRankId)
                ->where('deposit_scheme_id', $schemeId)
                ->orderByDesc('rule_version')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($match) {
                return $this->formatWeightageResolution($match, 'rank_scheme_override', true);
            }
        }

        // 2. Rank-specific scheme_type + tenure override (only when whole tenure >= 1 year)
        if ($targetRankId && $tenureYears >= 1) {
            $match = (clone $baseQuery)
                ->where('target_rank_id', $targetRankId)
                ->whereNull('deposit_scheme_id')
                ->where('scheme_type', $schemeType)
                ->where('tenure_years', $tenureYears)
                ->orderByDesc('rule_version')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($match) {
                return $this->formatWeightageResolution($match, 'rank_tenure_override', true);
            }
        }

        // 3. Standard exact scheme rule
        if ($schemeId) {
            $match = (clone $baseQuery)
                ->whereNull('target_rank_id')
                ->where('deposit_scheme_id', $schemeId)
                ->orderByDesc('rule_version')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($match) {
                return $this->formatWeightageResolution($match, 'standard_scheme', false);
            }
        }

        // 4. Standard scheme_type + tenure rule (only when whole tenure >= 1 year)
        if ($tenureYears >= 1) {
            $match = (clone $baseQuery)
                ->whereNull('target_rank_id')
                ->whereNull('deposit_scheme_id')
                ->where('scheme_type', $schemeType)
                ->where('tenure_years', $tenureYears)
                ->orderByDesc('rule_version')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($match) {
                return $this->formatWeightageResolution($match, 'standard_tenure', false);
            }
        }

        // 5. Never invent weightages for unspecified schemes/tenures
        return [
            'weightage_id' => null,
            'weightage_percentage' => '0.0000',
            'rule_version' => 1,
            'scope' => 'unconfigured',
            'is_configured' => false,
            'is_rank_override' => false,
            'effective_from' => null,
        ];
    }

    /**
     * @return array{
     *     weightage_id: ?int,
     *     weightage_percentage: string,
     *     rule_version: int,
     *     scope: string,
     *     is_configured: bool,
     *     is_rank_override: bool,
     *     effective_from: ?string
     * }
     */
    protected function formatWeightageResolution(PromotionSchemeWeightage $weightage, string $scope, bool $isRankOverride): array
    {
        return [
            'weightage_id' => (int) $weightage->id,
            'weightage_percentage' => $this->toDecimal((string) $weightage->weightage_percentage, self::PERCENT_SCALE),
            'rule_version' => (int) $weightage->rule_version,
            'scope' => $scope,
            'is_configured' => true,
            'is_rank_override' => $isRankOverride,
            'effective_from' => $weightage->effective_from?->toDateString(),
        ];
    }

    // ─── Lead & Deposit Eligibility Validation ───────────────────────────────

    /**
     * Resolve the linked Lead record for a deposit, if any.
     */
    public function resolveLeadForDeposit(Deposit $deposit): ?Lead
    {
        if ($deposit->lead_id) {
            return Lead::withTrashed()->find($deposit->lead_id);
        }

        if ($deposit->customer_id) {
            return Lead::query()
                ->where('converted_customer_id', $deposit->customer_id)
                ->where('status', Lead::STATUS_CONVERTED)
                ->latest('id')
                ->first();
        }

        return null;
    }

    /**
     * Validate whether a deposit satisfies all active lead, customer, scheme, and payment eligibility rules.
     *
     * @return array{
     *     eligible: bool,
     *     reasons: array<int, string>,
     *     verification_status: string,
     *     lead: ?Lead,
     *     scheme_type: string,
     *     tenure_years: int,
     *     tenure_months: int
     * }
     */
    public function validateDepositEligibility(Deposit $deposit, ?PromotionRankTarget $target = null): array
    {
        $deposit->loadMissing(['customer', 'agent', 'scheme', 'lead']);
        $settings = $this->getPolicySettings();

        $requireVerification = $target ? (bool) $target->require_payment_verification : (bool) $settings['require_payment_verification'];
        $requireConvertedLead = $target ? (bool) $target->require_converted_lead : (bool) $settings['require_converted_lead'];

        $reasons = [];
        $scheme = $deposit->scheme;
        $schemeType = $this->normalizeSchemeType($deposit->deposit_type ?: $scheme?->scheme_type ?: 'FD');
        $tenureYears = $deposit->getTenureInYears();
        $tenureMonths = $deposit->getTenureInMonths();
        $lead = $this->resolveLeadForDeposit($deposit);

        if ($deposit->trashed()) {
            $reasons[] = 'Deposit has been deleted/cancelled.';
        }

        $eligibleStatuses = [Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE, Deposit::STATUS_MATURED];
        if (! in_array(strtoupper((string) $deposit->status), $eligibleStatuses, true)) {
            $reasons[] = "Deposit status [{$deposit->status}] is not eligible for promotion credit.";
        }

        $customer = $deposit->customer;
        if (! $customer || $customer->trashed() || strtoupper((string) $customer->status) !== Customer::STATUS_ACTIVE) {
            $reasons[] = 'Valid active customer association is required.';
        }

        $agent = $deposit->agent;
        if (! $agent || $agent->trashed() || strtolower((string) $agent->status) !== 'active') {
            $reasons[] = 'Valid active agent association is required.';
        }

        if (! $scheme || $scheme->trashed() || ! $scheme->isActive()) {
            $reasons[] = 'Deposit scheme must be active and eligible.';
        }

        // Lead checks: if a lead is explicitly attached and is rejected/pending, or if converted lead is mandatory
        if ($lead) {
            if ($lead->trashed()) {
                $reasons[] = 'Associated lead has been deleted.';
            } elseif (strtoupper((string) $lead->status) !== Lead::STATUS_CONVERTED) {
                $reasons[] = "Associated lead status [{$lead->status}] is not CONVERTED.";
            }
        } elseif ($requireConvertedLead) {
            $reasons[] = 'A successfully converted lead is required for promotion credit.';
        }

        // Payment verification check
        $hasVerifiedCollection = DepositCollection::query()
            ->where('deposit_id', $deposit->id)
            ->where(function (Builder $q): void {
                $q->where('verification_status', DepositCollection::VERIFY_VERIFIED)
                    ->orWhereIn('status', [DepositCollection::STATUS_PAID]);
            })
            ->exists();

        $isPaymentVerified = $deposit->verified_at !== null
            || $deposit->approved_at !== null
            || $hasVerifiedCollection;

        if ($requireVerification && ! $isPaymentVerified) {
            $reasons[] = 'Deposit payment verification is pending.';
        }

        $verificationStatus = $isPaymentVerified ? 'verified' : 'unverified';

        return [
            'eligible' => empty($reasons),
            'reasons' => $reasons,
            'verification_status' => $verificationStatus,
            'lead' => $lead,
            'scheme_type' => $schemeType,
            'tenure_years' => $tenureYears,
            'tenure_months' => $tenureMonths,
        ];
    }

    /**
     * Resolve eligible deposit amount according to the configured RD calculation basis.
     */
    public function resolveEligibleDepositAmount(
        Deposit $deposit,
        string $rdBasis = PromotionRankTarget::RD_BASIS_CONTRACTED,
        ?CollectionPayment $payment = null
    ): string {
        if ($payment !== null) {
            return $this->toDecimal((string) $payment->amount, self::MONEY_SCALE);
        }

        $schemeType = $this->normalizeSchemeType($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: 'FD');
        $principal = $this->toDecimal((string) $deposit->amount, self::MONEY_SCALE);

        if ($schemeType !== 'RD') {
            return $principal;
        }

        return match ($rdBasis) {
            PromotionRankTarget::RD_BASIS_VERIFIED_INSTALLMENTS => $this->sumVerifiedInstallments($deposit),
            PromotionRankTarget::RD_BASIS_INSTALLMENT_SCHEDULE => $this->roundDecimal(
                bcmul($principal, (string) max(1, $deposit->getTenureInMonths()), self::INTERNAL_SCALE),
                self::MONEY_SCALE
            ),
            default => $principal, // contracted_amount (deposit principal stored on deposits.amount)
        };
    }

    /**
     * Sum verified installment payments for a deposit using BCMath precision.
     */
    public function sumVerifiedInstallments(Deposit $deposit): string
    {
        $payments = CollectionPayment::query()
            ->where('deposit_id', $deposit->id)
            ->whereHas('collection', function (Builder $q): void {
                $q->whereNotIn('status', [DepositCollection::STATUS_CANCELLED])
                    ->where(function (Builder $sq): void {
                        $sq->where('verification_status', DepositCollection::VERIFY_VERIFIED)
                            ->orWhereIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_PARTIAL]);
                    });
            })
            ->pluck('amount');

        $total = '0.00';
        foreach ($payments as $amt) {
            $total = bcadd($total, $this->toDecimal((string) $amt, self::MONEY_SCALE), self::MONEY_SCALE);
        }

        return $total;
    }

    // ─── Contribution Recording & Reversals ──────────────────────────────────

    /**
     * Resolve beneficiary agents (personal + eligible upline ancestors) respecting scope, depth, levels & source rank rules.
     *
     * @return array<int, array{agent: Agent, depth: int, type: string, target: ?PromotionRankTarget}>
     */
    protected function resolveBeneficiaries(Agent $sourceAgent, ?PromotionRankTarget $sourceTarget = null): array
    {
        $beneficiaries = [];
        $settings = $this->getPolicySettings();

        // Check source agent personal scope
        $personalScope = $sourceTarget?->contribution_scope ?: $settings['contribution_scope'];
        if (in_array($personalScope, [PromotionRankTarget::SCOPE_PERSONAL, PromotionRankTarget::SCOPE_BOTH], true)) {
            $beneficiaries[] = [
                'agent' => $sourceAgent,
                'depth' => 0,
                'type' => PromotionContribution::TYPE_PERSONAL,
                'target' => $sourceTarget,
            ];
        }

        // Traverse upline hierarchy safely with loop protection
        $visited = [$sourceAgent->id => true];
        $cursorId = $sourceAgent->parent_agent_id;
        $depth = 1;
        $sourceRankId = (int) ($sourceAgent->rank_id ?? 0);

        while ($cursorId !== null && $depth <= 20) {
            if (isset($visited[$cursorId])) {
                break;
            }
            $visited[$cursorId] = true;

            $upline = Agent::with(['careerLevel'])->find($cursorId);
            if (! $upline || $upline->trashed()) {
                break;
            }

            if (strtolower((string) $upline->status) === 'active') {
                $uplineTarget = $this->resolveRankTarget($upline);
                $scope = $uplineTarget?->contribution_scope ?: $settings['contribution_scope'];
                $allowsDownline = in_array($scope, [PromotionRankTarget::SCOPE_DOWNLINE, PromotionRankTarget::SCOPE_BOTH], true);

                if ($allowsDownline) {
                    $maxDepth = $uplineTarget?->downline_max_depth ?? $settings['downline_max_depth'];
                    $allowedLevels = $uplineTarget?->downline_levels;
                    $eligibleSourceRanks = $uplineTarget?->eligible_source_rank_ids;

                    $depthOk = $maxDepth === null || $depth <= (int) $maxDepth;
                    $levelOk = empty($allowedLevels) || in_array($depth, array_map('intval', $allowedLevels), true);
                    $sourceRankOk = empty($eligibleSourceRanks) || in_array($sourceRankId, array_map('intval', $eligibleSourceRanks), true);

                    if ($depthOk && $levelOk && $sourceRankOk) {
                        $beneficiaries[] = [
                            'agent' => $upline,
                            'depth' => $depth,
                            'type' => PromotionContribution::TYPE_DOWNLINE,
                            'target' => $uplineTarget,
                        ];
                    }
                }
            }

            $cursorId = $upline->parent_agent_id;
            $depth++;
        }

        return $beneficiaries;
    }

    /**
     * Record idempotent promotion contribution(s) for a deposit (personal and eligible upline).
     *
     * @return Collection<int, PromotionContribution>
     */
    public function recordContributionForDeposit(
        Deposit $deposit,
        ?User $actor = null,
        bool $dispatchNotifications = true,
        bool $skipProgressRecalc = false
    ): Collection {
        $recorded = collect();
        $affectedAgents = [];

        DB::transaction(function () use ($deposit, $actor, &$recorded, &$affectedAgents): void {
            /** @var Deposit|null $lockedDeposit */
            $lockedDeposit = Deposit::withTrashed()
                ->with(['customer', 'agent.careerLevel', 'scheme', 'lead'])
                ->where('id', $deposit->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedDeposit) {
                return;
            }

            $sourceAgent = $lockedDeposit->agent;
            if (! $sourceAgent) {
                return;
            }

            $sourceTarget = $this->resolveRankTarget($sourceAgent);
            $eligibility = $this->validateDepositEligibility($lockedDeposit, $sourceTarget);

            if (! $eligibility['eligible']) {
                $reason = implode(' ', $eligibility['reasons']);
                $this->reverseDepositContributionsInsideTx($lockedDeposit, $reason, $actor, null, $affectedAgents);

                return;
            }

            $beneficiaries = $this->resolveBeneficiaries($sourceAgent, $sourceTarget);
            $txDate = ($lockedDeposit->start_date ?? $lockedDeposit->deposit_date ?? now())->toDateString();
            $originalAmount = $this->toDecimal((string) $lockedDeposit->amount, self::MONEY_SCALE);
            $lead = $eligibility['lead'];

            foreach ($beneficiaries as $entry) {
                /** @var Agent $beneficiary */
                $beneficiary = $entry['agent'];
                $depth = $entry['depth'];
                $type = $entry['type'];
                /** @var PromotionRankTarget|null $target */
                $target = $entry['target'];

                $periodKey = $this->resolvePeriodKey($target, $txDate);
                $rdBasis = $target?->rd_calculation_basis ?: $this->getPolicySettings()['rd_calculation_basis'];
                $eligibleAmount = $this->resolveEligibleDepositAmount($lockedDeposit, $rdBasis);

                if (bccomp($eligibleAmount, '0', self::MONEY_SCALE) <= 0) {
                    $existingZero = PromotionContribution::query()
                        ->where('deposit_id', $lockedDeposit->id)
                        ->where('agent_id', $beneficiary->id)
                        ->whereNull('collection_payment_id')
                        ->where('status', PromotionContribution::STATUS_CREDITED)
                        ->lockForUpdate()
                        ->first();
                    if ($existingZero) {
                        $existingZero->update([
                            'status' => PromotionContribution::STATUS_REVERSED,
                            'active_lead_agent_key' => null,
                            'reversal_reason' => 'Eligible deposit amount became zero (e.g. unverified or reversed installments).',
                            'reversed_at' => now(),
                            'reversed_by' => $actor?->id,
                            'requires_post_promotion_review' => (bool) $existingZero->is_finalized,
                            'post_promotion_review_status' => $existingZero->is_finalized ? PromotionContribution::REVIEW_PENDING : null,
                        ]);
                        $affectedAgents[$beneficiary->id] = ['agent' => $beneficiary, 'period_key' => $existingZero->period_key];
                    }

                    continue;
                }

                $targetRank = $target?->toRank ?? $beneficiary->careerLevel?->nextLevel();
                $weightage = $this->resolveWeightage($lockedDeposit, $targetRank, $txDate);
                $creditedAmount = $this->calculateWeightedCredit($eligibleAmount, $weightage['weightage_percentage']);

                // Duplicate lead prevention: one active credit per (lead/deposit, beneficiary)
                $leadOrDep = $lead ? "lead:{$lead->id}" : "dep:{$lockedDeposit->id}";
                $activeLeadAgentKey = "{$leadOrDep}:dep:{$lockedDeposit->id}:agent:{$beneficiary->id}:pay:0";
                $idempotencyKey = "dep:{$lockedDeposit->id}:agent:{$beneficiary->id}:rank:".($targetRank?->id ?? 0).":pay:0:ver:{$weightage['rule_version']}:p:{$periodKey}";

                // Check for existing active row for this deposit & beneficiary
                $existingActive = PromotionContribution::query()
                    ->where('deposit_id', $lockedDeposit->id)
                    ->where('agent_id', $beneficiary->id)
                    ->whereNull('collection_payment_id')
                    ->where('status', PromotionContribution::STATUS_CREDITED)
                    ->lockForUpdate()
                    ->first();

                if ($existingActive) {
                    // Never silently alter finalized promotion calculations
                    if ($existingActive->is_finalized) {
                        continue;
                    }

                    // Skip if values match exactly (fully idempotent)
                    if (
                        bccomp((string) $existingActive->original_deposit_amount, $originalAmount, self::MONEY_SCALE) === 0
                        && bccomp((string) $existingActive->eligible_deposit_amount, $eligibleAmount, self::MONEY_SCALE) === 0
                        && bccomp((string) $existingActive->weightage_percentage, $weightage['weightage_percentage'], self::PERCENT_SCALE) === 0
                        && bccomp((string) $existingActive->credited_amount, $creditedAmount, self::MONEY_SCALE) === 0
                    ) {
                        continue;
                    }

                    // Update unfinalized contribution if deposit amount or verified installments grew
                    $existingActive->update([
                        'original_deposit_amount' => $originalAmount,
                        'eligible_deposit_amount' => $eligibleAmount,
                        'weightage_percentage' => $weightage['weightage_percentage'],
                        'credited_amount' => $creditedAmount,
                        'calculation_basis' => $rdBasis,
                        'promotion_weightage_id' => $weightage['weightage_id'],
                        'rule_version' => $weightage['rule_version'],
                        'verification_status' => $eligibility['verification_status'],
                        'metadata' => array_merge($existingActive->metadata ?? [], [
                            'weightage_scope' => $weightage['scope'],
                            'is_rank_override' => $weightage['is_rank_override'],
                            'is_configured' => $weightage['is_configured'],
                            'updated_reason' => 'Deposit/installment amount refreshed prior to finalization',
                        ]),
                    ]);

                    $recorded->push($existingActive->fresh());
                    $affectedAgents[$beneficiary->id] = ['agent' => $beneficiary, 'period_key' => $periodKey];

                    continue;
                }

                // Prevent duplicate lead credit across different deposits pointing to the same lead (if lead already credited for this beneficiary)
                if ($lead && PromotionContribution::query()
                    ->where('lead_id', $lead->id)
                    ->where('agent_id', $beneficiary->id)
                    ->where('deposit_id', '!=', $lockedDeposit->id)
                    ->where('status', PromotionContribution::STATUS_CREDITED)
                    ->exists()
                ) {
                    continue;
                }

                // Also avoid colliding with a previously reversed idempotency_key
                $finalIdempotencyKey = $idempotencyKey;
                if (PromotionContribution::where('idempotency_key', $finalIdempotencyKey)->exists()) {
                    $finalIdempotencyKey .= ':r'.Str::lower(Str::random(6));
                }

                try {
                    $contribution = PromotionContribution::create([
                        'contribution_number' => 'PC-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                        'agent_id' => $beneficiary->id,
                        'source_agent_id' => $sourceAgent->id,
                        'downline_depth' => $depth,
                        'contribution_type' => $type,
                        'lead_id' => $lead?->id,
                        'deposit_id' => $lockedDeposit->id,
                        'collection_payment_id' => null,
                        'customer_id' => $lockedDeposit->customer_id,
                        'branch_id' => $lockedDeposit->branch_id ?? $beneficiary->branch_id,
                        'deposit_scheme_id' => $lockedDeposit->deposit_scheme_id,
                        'scheme_type' => $eligibility['scheme_type'],
                        'tenure_years' => $eligibility['tenure_years'],
                        'tenure_months' => $eligibility['tenure_months'],
                        'current_rank_id' => $beneficiary->rank_id,
                        'target_rank_id' => $targetRank?->id,
                        'promotion_rule_id' => $target?->promotion_rule_id,
                        'promotion_weightage_id' => $weightage['weightage_id'],
                        'rule_version' => $weightage['rule_version'],
                        'calculation_basis' => $eligibility['scheme_type'] === 'RD' ? $rdBasis : 'deposit_principal',
                        'original_deposit_amount' => $originalAmount,
                        'eligible_deposit_amount' => $eligibleAmount,
                        'weightage_percentage' => $weightage['weightage_percentage'],
                        'credited_amount' => $creditedAmount,
                        'transaction_date' => $txDate,
                        'period_key' => $periodKey,
                        'verification_status' => $eligibility['verification_status'],
                        'status' => PromotionContribution::STATUS_CREDITED,
                        'is_finalized' => false,
                        'idempotency_key' => $finalIdempotencyKey,
                        'active_lead_agent_key' => $activeLeadAgentKey,
                        'metadata' => [
                            'weightage_scope' => $weightage['scope'],
                            'is_rank_override' => $weightage['is_rank_override'],
                            'is_configured' => $weightage['is_configured'],
                            'deposit_number' => $lockedDeposit->deposit_number,
                            'scheme_name' => $lockedDeposit->scheme?->name,
                            'scheme_code' => $lockedDeposit->scheme?->code,
                            'lead_reference' => $lead ? "LD-{$lead->id}" : null,
                        ],
                    ]);

                    AuditLog::record(
                        event: 'promotion_credit_recorded',
                        description: "Credited ₹{$creditedAmount} ({$weightage['weightage_percentage']}% of ₹{$eligibleAmount}) toward promotion for Agent [{$beneficiary->name}] from Deposit [{$lockedDeposit->deposit_number}] ({$type}).",
                        auditable: $contribution,
                        newValues: $contribution->only([
                            'contribution_number', 'agent_id', 'source_agent_id', 'contribution_type',
                            'deposit_id', 'lead_id', 'scheme_type', 'original_deposit_amount',
                            'eligible_deposit_amount', 'weightage_percentage', 'credited_amount', 'rule_version',
                        ]),
                        amount: (float) $creditedAmount,
                        branchId: $contribution->branch_id,
                        user: $actor
                    );

                    $recorded->push($contribution);
                    $affectedAgents[$beneficiary->id] = ['agent' => $beneficiary, 'period_key' => $periodKey];
                } catch (UniqueConstraintViolationException) {
                    // Concurrent duplicate insert safely ignored (idempotent guarantee)
                    continue;
                }
            }
        });

        if ($dispatchNotifications) {
            foreach ($recorded as $contribution) {
                if (bccomp((string) $contribution->credited_amount, '0', self::MONEY_SCALE) > 0) {
                    $this->notifyNewCredit($contribution, $actor);
                }
            }
        }

        if (! $skipProgressRecalc) {
            foreach ($affectedAgents as $info) {
                $this->recalculateAgentProgress($info['agent'], $info['period_key'], $dispatchNotifications, false);
            }
        }

        return $recorded;
    }

    /**
     * Reverse contributions tied to a deposit (or specific collection payment).
     * Never automatically downgrades a promoted agent — flags finalized credits for manual admin review.
     */
    public function reverseDepositContributions(
        Deposit $deposit,
        string $reason,
        ?User $actor = null,
        ?int $collectionPaymentId = null
    ): int {
        $affectedAgents = [];
        $reversedCount = 0;

        DB::transaction(function () use ($deposit, $reason, $actor, $collectionPaymentId, &$affectedAgents, &$reversedCount): void {
            $reversedCount = $this->reverseDepositContributionsInsideTx($deposit, $reason, $actor, $collectionPaymentId, $affectedAgents);
        });

        foreach ($affectedAgents as $info) {
            $this->recalculateAgentProgress($info['agent'], $info['period_key'], false, false);
        }

        return $reversedCount;
    }

    /**
     * @param  array<int, array{agent: Agent, period_key: string}>  $affectedAgents
     */
    protected function reverseDepositContributionsInsideTx(
        Deposit $deposit,
        string $reason,
        ?User $actor,
        ?int $collectionPaymentId,
        array &$affectedAgents
    ): int {
        $query = PromotionContribution::query()
            ->with('agent')
            ->where('deposit_id', $deposit->id)
            ->where('status', PromotionContribution::STATUS_CREDITED)
            ->lockForUpdate();

        if ($collectionPaymentId !== null) {
            $query->where('collection_payment_id', $collectionPaymentId);
        }

        $rows = $query->get();
        $count = 0;

        foreach ($rows as $row) {
            $wasFinalized = (bool) $row->is_finalized;

            $row->update([
                'status' => PromotionContribution::STATUS_REVERSED,
                'active_lead_agent_key' => null,
                'reversal_reason' => trim($reason) !== '' ? trim($reason) : 'Deposit cancelled or reversed.',
                'reversed_at' => now(),
                'reversed_by' => $actor?->id,
                'requires_post_promotion_review' => $wasFinalized,
                'post_promotion_review_status' => $wasFinalized ? PromotionContribution::REVIEW_PENDING : null,
            ]);

            if ($wasFinalized) {
                AgentPromotionHistory::create([
                    'agent_id' => $row->agent_id,
                    'branch_id' => $row->branch_id,
                    'promotion_request_id' => $row->finalized_promotion_request_id,
                    'from_rank_id' => $row->current_rank_id,
                    'to_rank_id' => $row->target_rank_id,
                    'promotion_rule_id' => $row->promotion_rule_id,
                    'rule_version' => (int) $row->rule_version,
                    'period_key' => $row->period_key,
                    'action' => AgentPromotionHistory::ACTION_REVERSAL_REVIEW,
                    'approval_mode' => AgentPromotionHistory::APPROVAL_MANUAL,
                    'required_target_amount' => '0.00',
                    'achieved_weighted_amount' => $row->credited_amount,
                    'reason' => "Post-promotion deposit reversal flagged for review (no auto-downgrade): {$reason}",
                    'calculation_snapshot' => [
                        'contribution_id' => $row->id,
                        'deposit_id' => $row->deposit_id,
                        'credited_amount' => (string) $row->credited_amount,
                    ],
                ]);

                AuditLog::record(
                    event: 'promotion_post_reversal_flagged',
                    description: "Flagged finalized promotion contribution [{$row->contribution_number}] (₹{$row->credited_amount}) for Agent [{$row->agent?->name}] for admin review after reversal. Agent rank NOT automatically downgraded. Reason: {$reason}",
                    auditable: $row,
                    newValues: ['status' => 'reversed', 'requires_post_promotion_review' => true, 'reason' => $reason],
                    amount: (float) $row->credited_amount,
                    branchId: $row->branch_id,
                    user: $actor
                );
            } else {
                AuditLog::record(
                    event: 'promotion_credit_reversed',
                    description: "Reversed unfinalized promotion contribution [{$row->contribution_number}] (₹{$row->credited_amount}) for Agent [{$row->agent?->name}]. Reason: {$reason}",
                    auditable: $row,
                    newValues: ['status' => 'reversed', 'reason' => $reason],
                    amount: (float) $row->credited_amount,
                    branchId: $row->branch_id,
                    user: $actor
                );
            }

            if ($row->agent) {
                $affectedAgents[$row->agent_id] = ['agent' => $row->agent, 'period_key' => $row->period_key];
            }
            $count++;
        }

        return $count;
    }

    /**
     * Resolve a flagged post-promotion reversal review (manual governance workflow).
     */
    public function resolvePostPromotionReview(
        PromotionContribution $contribution,
        string $decision,
        string $notes,
        User $admin
    ): PromotionContribution {
        $cleanNotes = trim($notes);
        if ($cleanNotes === '') {
            throw ValidationException::withMessages(['notes' => 'Mandatory review notes are required.']);
        }

        $allowed = [
            PromotionContribution::REVIEW_KEPT_RANK,
            PromotionContribution::REVIEW_DEDUCTED,
            PromotionContribution::REVIEW_DOWNGRADED,
        ];
        if (! in_array($decision, $allowed, true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid review resolution decision.']);
        }

        if ($decision === PromotionContribution::REVIEW_DOWNGRADED && ! $admin->isSuperAdmin()) {
            throw ValidationException::withMessages(['authorization' => 'Only Super Admin can approve a rank downgrade after post-promotion reversal.']);
        }

        $targetPeriodKey = null;

        $resolved = DB::transaction(function () use ($contribution, $decision, $cleanNotes, $admin, &$targetPeriodKey): PromotionContribution {
            $locked = PromotionContribution::with('agent.careerLevel')->where('id', $contribution->id)->lockForUpdate()->firstOrFail();

            if (! $locked->requires_post_promotion_review || $locked->post_promotion_review_status !== PromotionContribution::REVIEW_PENDING) {
                throw ValidationException::withMessages(['status' => 'This contribution is not pending post-promotion review.']);
            }

            $deductionMode = null;

            if ($decision === PromotionContribution::REVIEW_DEDUCTED && $locked->agent) {
                $activeTarget = $this->resolveRankTarget($locked->agent);
                $targetPeriodKey = $activeTarget
                    ? $this->resolvePeriodKey($activeTarget)
                    : $locked->period_key;
                $carryMode = $activeTarget?->carry_forward_mode ?: $this->getPolicySettings()['carry_forward_mode'];

                // Under carry_full in the same period, marking the contribution STATUS_REVERSED already excludes it
                // from totalWeighted — creating a TYPE_DEBIT adjustment in that same period would double-deduct.
                $alreadyExcludedInActivePeriod = ($carryMode === PromotionRankTarget::CARRY_FULL && $targetPeriodKey === $locked->period_key);

                if ($alreadyExcludedInActivePeriod) {
                    $deductionMode = 'already_excluded_by_reversal';
                } else {
                    $deductionMode = 'adjustment_created';
                    $bucket = match ($locked->scheme_type) {
                        'FD' => PromotionAdjustment::BUCKET_FD,
                        'RD' => PromotionAdjustment::BUCKET_RD,
                        'DD' => PromotionAdjustment::BUCKET_DD,
                        default => PromotionAdjustment::BUCKET_GENERAL,
                    };
                    PromotionAdjustment::create([
                        'adjustment_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                        'agent_id' => $locked->agent_id,
                        'branch_id' => $locked->branch_id,
                        'target_rank_id' => $activeTarget?->to_rank_id ?? $locked->agent->careerLevel?->nextLevel()?->id,
                        'period_key' => $targetPeriodKey,
                        'bucket' => $bucket,
                        'adjustment_type' => PromotionAdjustment::TYPE_DEBIT,
                        'amount' => $locked->credited_amount,
                        'reason' => "Deduction from post-promotion reversal review ({$locked->contribution_number}): {$cleanNotes}",
                        'status' => PromotionAdjustment::STATUS_ACTIVE,
                        'created_by' => $admin->id,
                    ]);
                }
            }

            if ($decision === PromotionContribution::REVIEW_DOWNGRADED && $locked->agent && $locked->current_rank_id) {
                $agentLocked = Agent::where('id', $locked->agent_id)->lockForUpdate()->firstOrFail();

                if (! $locked->target_rank_id || (int) $agentLocked->rank_id !== (int) $locked->target_rank_id) {
                    $currentRankName = CareerLevel::find($agentLocked->rank_id)?->name ?? "Rank #{$agentLocked->rank_id}";
                    $promotedRankName = $locked->target_rank_id
                        ? (CareerLevel::find($locked->target_rank_id)?->name ?? "Rank #{$locked->target_rank_id}")
                        : 'unknown rank';
                    $rollbackRankName = CareerLevel::find($locked->current_rank_id)?->name ?? "Rank #{$locked->current_rank_id}";

                    throw ValidationException::withMessages([
                        'rank' => "Cannot directly downgrade agent from [{$currentRankName}] to [{$rollbackRankName}] because the agent's current rank does not match the promoted rank [{$promotedRankName}] for this contribution. Manual step-down review is required.",
                    ]);
                }

                $hasSubsequentPromotion = AgentPromotionHistory::query()
                    ->where('agent_id', $agentLocked->id)
                    ->whereIn('action', [AgentPromotionHistory::ACTION_PROMOTED, AgentPromotionHistory::ACTION_AUTO_PROMOTED])
                    ->where('from_rank_id', $locked->target_rank_id)
                    ->exists()
                    || CareerHistory::query()
                        ->where('agent_id', $agentLocked->id)
                        ->where('action', CareerHistory::ACTION_PROMOTION)
                        ->where('previous_level_id', $locked->target_rank_id)
                        ->exists();

                if ($hasSubsequentPromotion) {
                    throw ValidationException::withMessages([
                        'rank' => 'Cannot directly downgrade agent because subsequent promotion(s) exist after this contribution. Manual step-down review is required.',
                    ]);
                }

                $oldRankId = $agentLocked->rank_id;
                $agentLocked->update(['rank_id' => $locked->current_rank_id]);

                CareerHistory::create([
                    'agent_id' => $agentLocked->id,
                    'promotion_request_id' => $locked->finalized_promotion_request_id,
                    'previous_level_id' => $oldRankId,
                    'new_level_id' => $locked->current_rank_id,
                    'performance_period' => now()->format('Y-m'),
                    'promotion_date' => now()->toDateString(),
                    'approved_by' => $admin->id,
                    'action' => CareerHistory::ACTION_DEMOTION,
                    'remarks' => "Approved downgrade following post-promotion reversal review: {$cleanNotes}",
                ]);
            }

            $metadata = $locked->metadata ?? [];
            if ($deductionMode !== null) {
                $metadata['reversal_deduction_mode'] = $deductionMode;
                $metadata['reversal_deduction_period_key'] = $targetPeriodKey;
            }

            $locked->update([
                'post_promotion_review_status' => $decision,
                'post_promotion_review_notes' => $cleanNotes,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'metadata' => $metadata,
            ]);

            $historyReason = "Decision [{$decision}]: {$cleanNotes}";
            if ($deductionMode === 'already_excluded_by_reversal') {
                $historyReason .= ' (Reversed contribution already excluded from active period weighted total under carry_full; no duplicate debit adjustment created.)';
            }

            AgentPromotionHistory::create([
                'agent_id' => $locked->agent_id,
                'branch_id' => $locked->branch_id,
                'promotion_request_id' => $locked->finalized_promotion_request_id,
                'from_rank_id' => $locked->target_rank_id,
                'to_rank_id' => $decision === PromotionContribution::REVIEW_DOWNGRADED ? $locked->current_rank_id : $locked->target_rank_id,
                'promotion_rule_id' => $locked->promotion_rule_id,
                'rule_version' => (int) $locked->rule_version,
                'period_key' => $targetPeriodKey ?? $locked->period_key,
                'action' => $decision === PromotionContribution::REVIEW_DOWNGRADED
                    ? AgentPromotionHistory::ACTION_DOWNGRADED
                    : AgentPromotionHistory::ACTION_REVERSAL_RESOLVED,
                'approval_mode' => AgentPromotionHistory::APPROVAL_MANUAL,
                'achieved_weighted_amount' => $locked->credited_amount,
                'approved_by' => $admin->id,
                'reviewed_at' => now(),
                'reason' => $historyReason,
            ]);

            AuditLog::record(
                event: 'promotion_reversal_review_resolved',
                description: "Resolved post-promotion reversal review for [{$locked->contribution_number}] with decision [{$decision}]. Notes: {$cleanNotes}",
                auditable: $locked,
                newValues: ['decision' => $decision, 'notes' => $cleanNotes, 'deduction_mode' => $deductionMode, 'target_period_key' => $targetPeriodKey],
                amount: (float) $locked->credited_amount,
                branchId: $locked->branch_id,
                user: $admin
            );

            return $locked->fresh('agent');
        });

        if ($resolved->agent) {
            $this->recalculateAgentProgress($resolved->agent, $resolved->period_key, false, false);
            if ($targetPeriodKey !== null && $targetPeriodKey !== $resolved->period_key) {
                $this->recalculateAgentProgress($resolved->agent, $targetPeriodKey, false, false);
            }
        }

        return $resolved;
    }

    // ─── Manual Adjustments ──────────────────────────────────────────────────

    public function applyManualAdjustment(
        Agent $agent,
        string $bucket,
        string $adjustmentType,
        string|int|float $amount,
        string $reason,
        User $admin,
        ?string $periodKey = null
    ): PromotionAdjustment {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required for manual promotion adjustments.']);
        }

        $decimalAmount = $this->toDecimal($amount, self::MONEY_SCALE);
        if (bccomp($decimalAmount, '0', self::MONEY_SCALE) <= 0) {
            throw ValidationException::withMessages(['amount' => 'Adjustment amount must be greater than zero.']);
        }

        $target = $this->resolveRankTarget($agent);
        $resolvedPeriod = $periodKey ?: $this->resolvePeriodKey($target);

        $adjustment = DB::transaction(function () use ($agent, $bucket, $adjustmentType, $decimalAmount, $cleanReason, $admin, $target, $resolvedPeriod): PromotionAdjustment {
            $adj = PromotionAdjustment::create([
                'adjustment_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'agent_id' => $agent->id,
                'branch_id' => $agent->branch_id,
                'target_rank_id' => $target?->to_rank_id,
                'period_key' => $resolvedPeriod,
                'bucket' => in_array($bucket, [PromotionAdjustment::BUCKET_FD, PromotionAdjustment::BUCKET_RD, PromotionAdjustment::BUCKET_DD, PromotionAdjustment::BUCKET_GENERAL], true) ? $bucket : PromotionAdjustment::BUCKET_GENERAL,
                'adjustment_type' => $adjustmentType === PromotionAdjustment::TYPE_DEBIT ? PromotionAdjustment::TYPE_DEBIT : PromotionAdjustment::TYPE_CREDIT,
                'amount' => $decimalAmount,
                'reason' => $cleanReason,
                'status' => PromotionAdjustment::STATUS_ACTIVE,
                'created_by' => $admin->id,
            ]);

            AuditLog::record(
                event: 'promotion_manual_adjustment_created',
                description: "Applied manual {$adj->adjustment_type} adjustment [{$adj->adjustment_number}] of ₹{$decimalAmount} ({$adj->bucket}) to Agent [{$agent->name}]. Reason: {$cleanReason}",
                auditable: $adj,
                newValues: $adj->only(['adjustment_number', 'agent_id', 'bucket', 'adjustment_type', 'amount', 'period_key', 'reason']),
                amount: (float) $decimalAmount,
                branchId: $agent->branch_id,
                user: $admin
            );

            return $adj;
        });

        $this->recalculateAgentProgress($agent, $resolvedPeriod, true, false);

        return $adjustment;
    }

    public function reverseManualAdjustment(PromotionAdjustment $adjustment, string $reason, User $admin): PromotionAdjustment
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required to reverse a manual adjustment.']);
        }

        $reversed = DB::transaction(function () use ($adjustment, $cleanReason, $admin): PromotionAdjustment {
            $locked = PromotionAdjustment::with('agent')->where('id', $adjustment->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'status' => PromotionAdjustment::STATUS_REVERSED,
                'reversed_by' => $admin->id,
                'reversed_at' => now(),
                'reversal_reason' => $cleanReason,
            ]);

            AuditLog::record(
                event: 'promotion_manual_adjustment_reversed',
                description: "Reversed manual adjustment [{$locked->adjustment_number}] for Agent [{$locked->agent?->name}]. Reason: {$cleanReason}",
                auditable: $locked,
                newValues: ['status' => PromotionAdjustment::STATUS_REVERSED, 'reversal_reason' => $cleanReason],
                amount: (float) $locked->amount,
                branchId: $locked->branch_id,
                user: $admin
            );

            return $locked;
        });

        if ($reversed->agent) {
            $this->recalculateAgentProgress($reversed->agent, $reversed->period_key, false, false);
        }

        return $reversed;
    }

    // ─── Composition Validation & Progress Recalculation ─────────────────────

    /**
     * Validate mandatory FD/RD composition using exact BCMath arithmetic.
     *
     * @return array{
     *     enabled: bool,
     *     basis: string,
     *     mode: string,
     *     mandatory_fd_percentage: string,
     *     mandatory_rd_percentage: string,
     *     fd_value: string,
     *     rd_value: string,
     *     fd_required_amount: string,
     *     rd_required_amount: string,
     *     fd_share_percentage: string,
     *     rd_share_percentage: string,
     *     fd_remaining: string,
     *     rd_remaining: string,
     *     fd_met: bool,
     *     rd_met: bool,
     *     composition_met: bool
     * }
     */
    public function evaluateComposition(
        string $requiredTarget,
        string $fdActual,
        string $fdWeighted,
        string $rdActual,
        string $rdWeighted,
        string $fdPct = '90.00',
        string $rdPct = '10.00',
        bool $enabled = true,
        string $basis = PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED,
        string $mode = PromotionRankTarget::COMPOSITION_MODE_MINIMUM
    ): array {
        $target = $this->toDecimal($requiredTarget, self::MONEY_SCALE);
        $fdPctDec = $this->toDecimal($fdPct, 2);
        $rdPctDec = $this->toDecimal($rdPct, 2);

        $fdVal = $basis === PromotionRankTarget::COMPOSITION_BASIS_ACTUAL
            ? $this->toDecimal($fdActual, self::MONEY_SCALE)
            : $this->toDecimal($fdWeighted, self::MONEY_SCALE);
        $rdVal = $basis === PromotionRankTarget::COMPOSITION_BASIS_ACTUAL
            ? $this->toDecimal($rdActual, self::MONEY_SCALE)
            : $this->toDecimal($rdWeighted, self::MONEY_SCALE);

        $fdRequired = $this->roundDecimal(bcdiv(bcmul($target, $fdPctDec, self::INTERNAL_SCALE), '100', self::INTERNAL_SCALE), self::MONEY_SCALE);
        $rdRequired = $this->roundDecimal(bcdiv(bcmul($target, $rdPctDec, self::INTERNAL_SCALE), '100', self::INTERNAL_SCALE), self::MONEY_SCALE);

        $fdRdTotal = bcadd($fdVal, $rdVal, self::MONEY_SCALE);
        $fdShare = $this->calculatePercentage($fdVal, $fdRdTotal, 2);
        $rdShare = $this->calculatePercentage($rdVal, $fdRdTotal, 2);

        $fdRemaining = bccomp($fdRequired, $fdVal, self::MONEY_SCALE) > 0 ? bcsub($fdRequired, $fdVal, self::MONEY_SCALE) : '0.00';
        $rdRemaining = bccomp($rdRequired, $rdVal, self::MONEY_SCALE) > 0 ? bcsub($rdRequired, $rdVal, self::MONEY_SCALE) : '0.00';

        if (! $enabled) {
            return [
                'enabled' => false,
                'basis' => $basis,
                'mode' => $mode,
                'mandatory_fd_percentage' => $fdPctDec,
                'mandatory_rd_percentage' => $rdPctDec,
                'fd_value' => $fdVal,
                'rd_value' => $rdVal,
                'fd_required_amount' => $fdRequired,
                'rd_required_amount' => $rdRequired,
                'fd_share_percentage' => $fdShare,
                'rd_share_percentage' => $rdShare,
                'fd_remaining' => $fdRemaining,
                'rd_remaining' => $rdRemaining,
                'fd_met' => true,
                'rd_met' => true,
                'composition_met' => true,
            ];
        }

        if ($mode === PromotionRankTarget::COMPOSITION_MODE_EXACT) {
            $hasTotal = bccomp($fdRdTotal, '0', self::MONEY_SCALE) > 0;
            $fdDiff = bcsub($fdShare, $fdPctDec, 2);
            $rdDiff = bcsub($rdShare, $rdPctDec, 2);
            $fdAbs = str_starts_with($fdDiff, '-') ? substr($fdDiff, 1) : $fdDiff;
            $rdAbs = str_starts_with($rdDiff, '-') ? substr($rdDiff, 1) : $rdDiff;
            $fdMet = $hasTotal && bccomp($fdAbs, '0.01', 2) <= 0;
            $rdMet = $hasTotal && bccomp($rdAbs, '0.01', 2) <= 0;
        } else {
            // Minimum qualification requirement
            $fdMet = bccomp($target, '0', self::MONEY_SCALE) <= 0 || bccomp($fdVal, $fdRequired, self::MONEY_SCALE) >= 0;
            $rdMet = bccomp($target, '0', self::MONEY_SCALE) <= 0 || bccomp($rdVal, $rdRequired, self::MONEY_SCALE) >= 0;
        }

        return [
            'enabled' => true,
            'basis' => $basis,
            'mode' => $mode,
            'mandatory_fd_percentage' => $fdPctDec,
            'mandatory_rd_percentage' => $rdPctDec,
            'fd_value' => $fdVal,
            'rd_value' => $rdVal,
            'fd_required_amount' => $fdRequired,
            'rd_required_amount' => $rdRequired,
            'fd_share_percentage' => $fdShare,
            'rd_share_percentage' => $rdShare,
            'fd_remaining' => $fdRemaining,
            'rd_remaining' => $rdRemaining,
            'fd_met' => $fdMet,
            'rd_met' => $rdMet,
            'composition_met' => $fdMet && $rdMet,
        ];
    }

    /**
     * Sync all active/approved deposits attributable to an agent and their downline into promotion_contributions.
     */
    public function syncAgentDeposits(Agent $agent, ?User $actor = null): void
    {
        $sourceIds = array_merge([$agent->id], $this->eligibilityService->getDownlineAgentIds($agent));
        Deposit::query()
            ->whereIn('agent_id', $sourceIds)
            ->whereIn('status', [Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE, Deposit::STATUS_MATURED])
            ->chunkById(100, function (Collection $deposits) use ($actor): void {
                foreach ($deposits as $deposit) {
                    $this->recordContributionForDeposit($deposit, $actor, false, true);
                }
            });
    }

    /**
     * Recalculate and persist the materialized agent_promotion_progress snapshot.
     */
    public function recalculateAgentProgress(
        Agent $agent,
        ?string $periodKey = null,
        bool $dispatchNotifications = true,
        bool $syncMissingDeposits = false,
        bool $persist = true
    ): AgentPromotionProgress {
        if ($syncMissingDeposits && $persist) {
            $this->syncAgentDeposits($agent);
        }

        $agent->loadMissing(['careerLevel', 'branch']);
        $currentRank = $agent->careerLevel;
        $target = $this->resolveRankTarget($agent);
        $resolvedPeriodKey = $periodKey ?: $this->resolvePeriodKey($target);

        $existingProgress = AgentPromotionProgress::query()
            ->where('agent_id', $agent->id)
            ->where('period_key', $resolvedPeriodKey)
            ->first();
        $lastMilestone = (int) ($existingProgress?->last_milestone_notified ?? 0);

        $pendingReviewCount = PromotionContribution::query()
            ->where('agent_id', $agent->id)
            ->pendingPostPromotionReview()
            ->count();

        // Top rank (Deputy Director, Rank 12) or no next rank
        if (! $target || ! $target->toRank) {
            $snapshotAttributes = [
                'agent_id' => $agent->id,
                'period_key' => $resolvedPeriodKey,
                'branch_id' => $agent->branch_id,
                'current_rank_id' => $currentRank?->id,
                'target_rank_id' => null,
                'promotion_rule_id' => null,
                'rule_version' => 1,
                'required_target_amount' => '0.00',
                'total_actual_deposit_amount' => '0.00',
                'total_achieved_amount' => '0.00',
                'remaining_target_amount' => '0.00',
                'progress_percentage' => '100.0000',
                'composition_met' => true,
                'fd_met' => true,
                'rd_met' => true,
                'downline_criteria_met' => true,
                'is_eligible' => false,
                'eligibility_status' => $pendingReviewCount > 0 ? AgentPromotionProgress::STATUS_REVIEW_REQUIRED : AgentPromotionProgress::STATUS_MAX_RANK,
                'pending_review_count' => $pendingReviewCount,
                'unmet_conditions' => ['Agent is at the highest configured rank.'],
                'scheme_breakdown' => [],
                'calculated_at' => now(),
            ];

            if (! $persist) {
                return new AgentPromotionProgress($snapshotAttributes);
            }

            return AgentPromotionProgress::updateOrCreate(
                ['agent_id' => $agent->id, 'period_key' => $resolvedPeriodKey],
                $snapshotAttributes
            );
        }

        // Gather credited contributions respecting carry-forward rule
        $carryMode = $target->carry_forward_mode ?: PromotionRankTarget::CARRY_FULL;
        $contribQuery = PromotionContribution::query()
            ->with(['scheme:id,name,code,scheme_type,tenure,tenure_unit'])
            ->where('agent_id', $agent->id)
            ->where('period_key', $resolvedPeriodKey)
            ->where('status', PromotionContribution::STATUS_CREDITED);

        if ($carryMode === PromotionRankTarget::CARRY_NONE || $carryMode === PromotionRankTarget::CARRY_EXCESS) {
            $contribQuery->where('is_finalized', false);
        }

        $contributions = $contribQuery->get();

        // Carry-forward from previous promotion when mode is excess_only
        $carryForwardAmount = '0.00';
        if ($carryMode === PromotionRankTarget::CARRY_EXCESS) {
            $lastPromo = AgentPromotionHistory::query()
                ->where('agent_id', $agent->id)
                ->whereIn('action', [AgentPromotionHistory::ACTION_PROMOTED, AgentPromotionHistory::ACTION_AUTO_PROMOTED])
                ->latest('id')
                ->first();
            $carryForwardAmount = $lastPromo ? $this->toDecimal((string) $lastPromo->carry_forward_amount, self::MONEY_SCALE) : '0.00';
        }

        $totalActual = '0.00';
        $totalWeighted = '0.00';
        $fdActual = '0.00';
        $fdWeighted = '0.00';
        $rdActual = '0.00';
        $rdWeighted = '0.00';
        $ddActual = '0.00';
        $ddWeighted = '0.00';
        $otherActual = '0.00';
        $otherWeighted = '0.00';
        $personalWeighted = '0.00';
        $downlineWeighted = '0.00';

        $eligibleLeadIds = [];
        $eligibleDepositIds = [];
        $schemeBreakdownMap = [];

        foreach ($contributions as $c) {
            $actual = $this->toDecimal((string) $c->eligible_deposit_amount, self::MONEY_SCALE);
            $weighted = $this->toDecimal((string) $c->credited_amount, self::MONEY_SCALE);
            $type = strtoupper((string) $c->scheme_type);

            $totalActual = bcadd($totalActual, $actual, self::MONEY_SCALE);
            $totalWeighted = bcadd($totalWeighted, $weighted, self::MONEY_SCALE);

            if ($type === 'FD') {
                $fdActual = bcadd($fdActual, $actual, self::MONEY_SCALE);
                $fdWeighted = bcadd($fdWeighted, $weighted, self::MONEY_SCALE);
            } elseif ($type === 'RD') {
                $rdActual = bcadd($rdActual, $actual, self::MONEY_SCALE);
                $rdWeighted = bcadd($rdWeighted, $weighted, self::MONEY_SCALE);
            } elseif ($type === 'DD') {
                $ddActual = bcadd($ddActual, $actual, self::MONEY_SCALE);
                $ddWeighted = bcadd($ddWeighted, $weighted, self::MONEY_SCALE);
            } else {
                $otherActual = bcadd($otherActual, $actual, self::MONEY_SCALE);
                $otherWeighted = bcadd($otherWeighted, $weighted, self::MONEY_SCALE);
            }

            if ($c->contribution_type === PromotionContribution::TYPE_DOWNLINE) {
                $downlineWeighted = bcadd($downlineWeighted, $weighted, self::MONEY_SCALE);
            } else {
                $personalWeighted = bcadd($personalWeighted, $weighted, self::MONEY_SCALE);
            }

            if ($c->lead_id) {
                $eligibleLeadIds[$c->lead_id] = true;
            }
            if ($c->deposit_id) {
                $eligibleDepositIds[$c->deposit_id] = true;
            }

            $schemeKey = ($c->deposit_scheme_id ?? 0).':'.$type.':'.($c->tenure_years ?? 0);
            if (! isset($schemeBreakdownMap[$schemeKey])) {
                $schemeBreakdownMap[$schemeKey] = [
                    'scheme_id' => $c->deposit_scheme_id,
                    'scheme_name' => $c->scheme?->name ?? ($c->metadata['scheme_name'] ?? "{$type} ".($c->tenure_years ?? 0).' Year'),
                    'scheme_code' => $c->scheme?->code ?? ($c->metadata['scheme_code'] ?? ''),
                    'scheme_type' => $type,
                    'tenure_years' => (int) ($c->tenure_years ?? 0),
                    'weightage_percentage' => (string) $c->weightage_percentage,
                    'count' => 0,
                    'actual_amount' => '0.00',
                    'credited_amount' => '0.00',
                ];
            }
            $schemeBreakdownMap[$schemeKey]['count']++;
            $schemeBreakdownMap[$schemeKey]['actual_amount'] = bcadd($schemeBreakdownMap[$schemeKey]['actual_amount'], $actual, self::MONEY_SCALE);
            $schemeBreakdownMap[$schemeKey]['credited_amount'] = bcadd($schemeBreakdownMap[$schemeKey]['credited_amount'], $weighted, self::MONEY_SCALE);
        }

        // Apply active manual adjustments
        $adjustments = PromotionAdjustment::query()
            ->active()
            ->where('agent_id', $agent->id)
            ->where('period_key', $resolvedPeriodKey)
            ->get();

        $manualAdjustmentTotal = '0.00';
        foreach ($adjustments as $adj) {
            $signed = $adj->signedAmount();
            $manualAdjustmentTotal = bcadd($manualAdjustmentTotal, $signed, self::MONEY_SCALE);

            if ($adj->bucket === PromotionAdjustment::BUCKET_FD) {
                $fdWeighted = bcadd($fdWeighted, $signed, self::MONEY_SCALE);
            } elseif ($adj->bucket === PromotionAdjustment::BUCKET_RD) {
                $rdWeighted = bcadd($rdWeighted, $signed, self::MONEY_SCALE);
            } elseif ($adj->bucket === PromotionAdjustment::BUCKET_DD) {
                $ddWeighted = bcadd($ddWeighted, $signed, self::MONEY_SCALE);
            }
        }

        $totalAchieved = bcadd(bcadd($totalWeighted, $manualAdjustmentTotal, self::MONEY_SCALE), $carryForwardAmount, self::MONEY_SCALE);
        if (bccomp($totalAchieved, '0', self::MONEY_SCALE) < 0) {
            $totalAchieved = '0.00';
        }

        $requiredTarget = $this->toDecimal((string) $target->required_promotion_target, self::MONEY_SCALE);
        $remaining = bccomp($requiredTarget, $totalAchieved, self::MONEY_SCALE) > 0
            ? bcsub($requiredTarget, $totalAchieved, self::MONEY_SCALE)
            : '0.00';
        $progressPct = bccomp($requiredTarget, '0', self::MONEY_SCALE) > 0
            ? $this->calculatePercentage($totalAchieved, $requiredTarget, self::PERCENT_SCALE)
            : '100.0000';

        // Composition validation (separate from total weighted credit progress)
        $composition = $this->evaluateComposition(
            requiredTarget: $requiredTarget,
            fdActual: $fdActual,
            fdWeighted: $fdWeighted,
            rdActual: $rdActual,
            rdWeighted: $rdWeighted,
            fdPct: (string) $target->mandatory_fd_percentage,
            rdPct: (string) $target->mandatory_rd_percentage,
            enabled: (bool) $target->composition_enabled,
            basis: (string) $target->composition_basis,
            mode: (string) $target->composition_mode
        );

        // Downline qualifying agent tiers check (reusing existing PromotionEligibilityService)
        $downlineCriteriaMet = true;
        $unmetConditions = [];
        $rule = $target->promotionRule;

        if (strtolower((string) $agent->status) !== 'active') {
            $unmetConditions[] = 'Agent account status must be Active.';
        }

        $targetMet = bccomp($requiredTarget, '0', self::MONEY_SCALE) <= 0
            || bccomp($totalAchieved, $requiredTarget, self::MONEY_SCALE) >= 0;
        if (! $targetMet) {
            $unmetConditions[] = "Remaining weighted promotion target: ₹{$remaining} (Achieved ₹{$totalAchieved} of ₹{$requiredTarget}).";
        }

        $minPersonal = $this->toDecimal((string) $target->min_personal_target, self::MONEY_SCALE);
        $personalMet = bccomp($minPersonal, '0', self::MONEY_SCALE) <= 0
            || bccomp($personalWeighted, $minPersonal, self::MONEY_SCALE) >= 0;
        if (! $personalMet) {
            $persRem = bcsub($minPersonal, $personalWeighted, self::MONEY_SCALE);
            $unmetConditions[] = "Personal contribution requirement not met: shortfall ₹{$persRem}.";
        }

        if ($composition['enabled'] && ! $composition['composition_met']) {
            if (! $composition['fd_met']) {
                $unmetConditions[] = $composition['mode'] === PromotionRankTarget::COMPOSITION_MODE_EXACT
                    ? "Exact FD composition {$composition['mandatory_fd_percentage']}% not met (current: {$composition['fd_share_percentage']}%)."
                    : "Mandatory FD requirement ({$composition['mandatory_fd_percentage']}% = ₹{$composition['fd_required_amount']}) not met. Shortfall: ₹{$composition['fd_remaining']}.";
            }
            if (! $composition['rd_met']) {
                $unmetConditions[] = $composition['mode'] === PromotionRankTarget::COMPOSITION_MODE_EXACT
                    ? "Exact RD composition {$composition['mandatory_rd_percentage']}% not met (current: {$composition['rd_share_percentage']}%)."
                    : "Mandatory RD requirement ({$composition['mandatory_rd_percentage']}% = ₹{$composition['rd_required_amount']}) not met. Shortfall: ₹{$composition['rd_remaining']}.";
            }
        }

        if ($rule && ((int) $rule->min_qualifying_direct_facilitators > 0 || ! empty($rule->getQualifyingAgentTiers()))) {
            $fac = $this->eligibilityService->countQualifyingDirectAgents($agent, $rule);
            $downlineCriteriaMet = ! empty($fac['met']);
            if (! $downlineCriteriaMet) {
                foreach ($fac['tiers'] ?? [] as $tier) {
                    if (empty($tier['met'])) {
                        $unmetConditions[] = "Requires {$tier['required']} active direct {$tier['target_rank_name']}(s); currently {$tier['actual']}.";
                    }
                }
            }
        }

        $hasPendingRequest = PromotionRequest::query()
            ->where('agent_id', $agent->id)
            ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
            ->exists();

        $isEligible = strtolower((string) $agent->status) === 'active'
            && $targetMet
            && $personalMet
            && $composition['composition_met']
            && $downlineCriteriaMet
            && $pendingReviewCount === 0;

        $eligibilityStatus = AgentPromotionProgress::STATUS_IN_PROGRESS;
        if ($pendingReviewCount > 0) {
            $eligibilityStatus = AgentPromotionProgress::STATUS_REVIEW_REQUIRED;
        } elseif ($hasPendingRequest) {
            $eligibilityStatus = AgentPromotionProgress::STATUS_PENDING_REVIEW;
        } elseif ($isEligible) {
            $eligibilityStatus = AgentPromotionProgress::STATUS_ELIGIBLE;
        }

        $progressAttributes = [
            'agent_id' => $agent->id,
            'period_key' => $resolvedPeriodKey,
            'branch_id' => $agent->branch_id,
            'current_rank_id' => $currentRank?->id,
            'target_rank_id' => $target->to_rank_id,
            'promotion_rule_id' => $target->promotion_rule_id,
            'rule_version' => (int) $target->rule_version,
            'required_target_amount' => $requiredTarget,
            'total_actual_deposit_amount' => $totalActual,
            'total_achieved_amount' => $totalAchieved,
            'remaining_target_amount' => $remaining,
            'progress_percentage' => $progressPct,
            'fd_actual_amount' => $fdActual,
            'fd_weighted_amount' => $fdWeighted,
            'rd_actual_amount' => $rdActual,
            'rd_weighted_amount' => $rdWeighted,
            'dd_actual_amount' => $ddActual,
            'dd_weighted_amount' => $ddWeighted,
            'other_actual_amount' => $otherActual,
            'other_weighted_amount' => $otherWeighted,
            'personal_weighted_amount' => $personalWeighted,
            'downline_weighted_amount' => $downlineWeighted,
            'manual_adjustment_amount' => $manualAdjustmentTotal,
            'carry_forward_amount' => $carryForwardAmount,
            'eligible_lead_count' => count($eligibleLeadIds),
            'eligible_deposit_count' => count($eligibleDepositIds),
            'composition_enabled' => $composition['enabled'],
            'composition_basis' => $composition['basis'],
            'composition_mode' => $composition['mode'],
            'mandatory_fd_percentage' => $composition['mandatory_fd_percentage'],
            'mandatory_rd_percentage' => $composition['mandatory_rd_percentage'],
            'fd_met' => $composition['fd_met'],
            'rd_met' => $composition['rd_met'],
            'composition_met' => $composition['composition_met'],
            'downline_criteria_met' => $downlineCriteriaMet,
            'is_eligible' => $isEligible,
            'eligibility_status' => $eligibilityStatus,
            'last_milestone_notified' => $lastMilestone,
            'pending_review_count' => $pendingReviewCount,
            'unmet_conditions' => $unmetConditions,
            'scheme_breakdown' => array_values($schemeBreakdownMap),
            'metadata' => [
                'composition' => $composition,
                'contribution_scope' => $target->contribution_scope,
                'rd_calculation_basis' => $target->rd_calculation_basis,
                'carry_forward_mode' => $carryMode,
                'auto_promote' => (bool) $target->auto_promote,
                'target_rank_name' => $target->toRank->name,
                'target_rank_level' => (int) ($target->toRank->level ?? $target->toRank->sort_order ?? 0),
                'current_rank_name' => $currentRank?->name,
                'current_rank_level' => (int) ($currentRank?->level ?? $currentRank?->sort_order ?? 0),
                'min_personal_target' => $minPersonal,
                'personal_met' => $personalMet,
            ],
            'calculated_at' => now(),
        ];

        if (! $persist) {
            return new AgentPromotionProgress($progressAttributes);
        }

        $progress = AgentPromotionProgress::updateOrCreate(
            ['agent_id' => $agent->id, 'period_key' => $resolvedPeriodKey],
            $progressAttributes
        );

        if ($dispatchNotifications) {
            $this->dispatchMilestoneNotifications($agent, $progress, $target);
        }

        return $progress;
    }

    // ─── Finalization & Versioning ───────────────────────────────────────────

    /**
     * Finalize qualifying promotion contributions & write immutable agent_promotion_history snapshot.
     */
    public function finalizePromotion(
        Agent $agent,
        PromotionRequest $request,
        ?CareerHistory $careerHistory = null,
        ?User $reviewer = null,
        string $approvalMode = AgentPromotionHistory::APPROVAL_MANUAL,
        ?string $reason = null,
        ?AgentPromotionProgress $preUpdateProgress = null,
        ?PromotionRankTarget $preUpdateTarget = null
    ): AgentPromotionHistory {
        $target = $preUpdateTarget ?? $this->resolveRankTargetForTransition($request->current_level_id, $request->proposed_level_id);
        $periodKey = $preUpdateProgress?->period_key ?: $this->resolvePeriodKey($target);
        $progress = $preUpdateProgress ?? $this->recalculateAgentProgress($agent, $periodKey, false, false);

        return DB::transaction(function () use ($agent, $request, $careerHistory, $reviewer, $approvalMode, $reason, $target, $progress, $periodKey): AgentPromotionHistory {
            $required = $this->toDecimal((string) $progress->required_target_amount, self::MONEY_SCALE);
            $achieved = $this->toDecimal((string) $progress->total_achieved_amount, self::MONEY_SCALE);
            $carryMode = $target?->carry_forward_mode ?: PromotionRankTarget::CARRY_FULL;

            $carryForward = match ($carryMode) {
                PromotionRankTarget::CARRY_NONE => '0.00',
                PromotionRankTarget::CARRY_EXCESS => bccomp($achieved, $required, self::MONEY_SCALE) > 0
                    ? bcsub($achieved, $required, self::MONEY_SCALE)
                    : '0.00',
                default => $achieved,
            };

            // Lock all active unfinalized contributions so later rule changes never alter historical promotion math
            PromotionContribution::query()
                ->where('agent_id', $agent->id)
                ->where('period_key', $periodKey)
                ->where('status', PromotionContribution::STATUS_CREDITED)
                ->where('is_finalized', false)
                ->update([
                    'is_finalized' => true,
                    'finalized_promotion_request_id' => $request->id,
                ]);

            $history = AgentPromotionHistory::create([
                'agent_id' => $agent->id,
                'branch_id' => $agent->branch_id,
                'promotion_request_id' => $request->id,
                'career_history_id' => $careerHistory?->id,
                'from_rank_id' => $request->current_level_id,
                'to_rank_id' => $request->proposed_level_id,
                'promotion_rule_id' => $target?->promotion_rule_id ?? $request->promotion_rule_id,
                'rule_version' => (int) ($target?->rule_version ?? 1),
                'period_key' => $periodKey,
                'action' => $approvalMode === AgentPromotionHistory::APPROVAL_AUTOMATIC
                    ? AgentPromotionHistory::ACTION_AUTO_PROMOTED
                    : AgentPromotionHistory::ACTION_PROMOTED,
                'approval_mode' => $approvalMode,
                'required_target_amount' => $required,
                'achieved_weighted_amount' => $achieved,
                'fd_achieved_amount' => $progress->fd_weighted_amount,
                'rd_achieved_amount' => $progress->rd_weighted_amount,
                'personal_contribution_amount' => $progress->personal_weighted_amount,
                'downline_contribution_amount' => $progress->downline_weighted_amount,
                'manual_adjustment_amount' => $progress->manual_adjustment_amount,
                'carry_forward_amount' => $carryForward,
                'approved_by' => $reviewer?->id,
                'reviewed_at' => now(),
                'reason' => $reason ?? "Promoted via request {$request->request_number}.",
                'rule_snapshot' => $target?->toPolicySnapshot() ?? $request->rule_snapshot,
                'calculation_snapshot' => [
                    'progress_percentage' => (string) $progress->progress_percentage,
                    'eligible_lead_count' => (int) $progress->eligible_lead_count,
                    'eligible_deposit_count' => (int) $progress->eligible_deposit_count,
                    'composition' => $progress->metadata['composition'] ?? null,
                    'scheme_breakdown' => $progress->scheme_breakdown,
                    'carry_forward_mode' => $carryMode,
                ],
            ]);

            $this->notifyRankUpgraded($agent, $request, $history, $reviewer);

            return $history;
        });
    }

    /**
     * Resolve an active PromotionRankTarget explicitly from source rank ID and destination rank ID.
     */
    public function resolveRankTargetForTransition(?int $fromRankId, ?int $toRankId, ?string $asOfDate = null): ?PromotionRankTarget
    {
        if (! $fromRankId || ! $toRankId) {
            return null;
        }

        return PromotionRankTarget::query()
            ->with(['fromRank', 'toRank', 'promotionRule', 'financialYear'])
            ->active()
            ->effective($asOfDate)
            ->where('from_rank_id', $fromRankId)
            ->where('to_rank_id', $toRankId)
            ->orderByDesc('rule_version')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Create a new versioned weightage rule without mutating any finalized historical calculations.
     *
     * @param  array<string, mixed>  $data
     */
    public function createNewWeightageVersion(array $data, User $admin): PromotionSchemeWeightage
    {
        return DB::transaction(function () use ($data, $admin): PromotionSchemeWeightage {
            $targetRankId = ! empty($data['target_rank_id']) ? (int) $data['target_rank_id'] : null;
            $schemeId = ! empty($data['deposit_scheme_id']) ? (int) $data['deposit_scheme_id'] : null;
            $schemeType = $this->normalizeSchemeType($data['scheme_type'] ?? 'FD');
            $tenureYears = isset($data['tenure_years']) && $data['tenure_years'] !== '' ? (int) $data['tenure_years'] : null;
            $effectiveFrom = ! empty($data['effective_from']) ? Carbon::parse($data['effective_from'])->toDateString() : now()->toDateString();
            $weightage = $this->toDecimal($data['weightage_percentage'] ?? 0, self::PERCENT_SCALE);

            $prevQuery = PromotionSchemeWeightage::query()
                ->where(function (Builder $q) use ($targetRankId): void {
                    $targetRankId ? $q->where('target_rank_id', $targetRankId) : $q->whereNull('target_rank_id');
                })
                ->where(function (Builder $q) use ($schemeId): void {
                    $schemeId ? $q->where('deposit_scheme_id', $schemeId) : $q->whereNull('deposit_scheme_id');
                })
                ->where('scheme_type', $schemeType)
                ->where(function (Builder $q) use ($tenureYears): void {
                    $tenureYears !== null ? $q->where('tenure_years', $tenureYears) : $q->whereNull('tenure_years');
                });

            $previousActive = (clone $prevQuery)->where('is_active', true)->orderByDesc('rule_version')->first();
            $nextVersion = ((int) (clone $prevQuery)->max('rule_version')) + 1;

            $isFutureDated = $effectiveFrom > Carbon::today()->toDateString();

            if ($previousActive) {
                $prevEndDate = Carbon::parse($effectiveFrom)->subDay()->toDateString();
                $updates = [
                    'effective_to' => $previousActive->effective_from && $previousActive->effective_from->toDateString() > $prevEndDate
                        ? $previousActive->effective_from->toDateString()
                        : $prevEndDate,
                    'updated_by' => $admin->id,
                ];
                if (! $isFutureDated) {
                    $updates['is_active'] = false;
                }
                $previousActive->update($updates);
            }

            $rankTag = $targetRankId ? "rank:{$targetRankId}" : 'std';
            $targetTag = $schemeId ? "scheme:{$schemeId}" : "{$schemeType}:".($tenureYears ?? 'any').'y';
            $uniqueKey = "{$rankTag}:{$targetTag}:v{$nextVersion}";

            $newRule = PromotionSchemeWeightage::create([
                'promotion_rule_id' => ! empty($data['promotion_rule_id']) ? (int) $data['promotion_rule_id'] : null,
                'target_rank_id' => $targetRankId,
                'deposit_scheme_id' => $schemeId,
                'scheme_type' => $schemeType,
                'tenure_years' => $tenureYears,
                'tenure_months' => $tenureYears !== null ? $tenureYears * 12 : null,
                'weightage_percentage' => $weightage,
                'rule_version' => $nextVersion,
                'effective_from' => $effectiveFrom,
                'effective_to' => ! empty($data['effective_to']) ? Carbon::parse($data['effective_to'])->toDateString() : null,
                'is_active' => true,
                'is_standard_default' => $targetRankId === null,
                'calculation_basis' => $data['calculation_basis'] ?? null,
                'notes' => $data['notes'] ?? null,
                'unique_key' => $uniqueKey,
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]);

            AuditLog::record(
                event: 'promotion_weightage_version_created',
                description: "Created promotion weightage v{$nextVersion} ({$newRule->scope_label}, {$schemeType}".($tenureYears ? " {$tenureYears}Y" : '').") = {$weightage}% effective {$effectiveFrom}.",
                auditable: $newRule,
                oldValues: $previousActive ? ['version' => $previousActive->rule_version, 'weightage_percentage' => (string) $previousActive->weightage_percentage] : null,
                newValues: ['version' => $nextVersion, 'weightage_percentage' => $weightage, 'effective_from' => $effectiveFrom],
                user: $admin
            );

            return $newRule;
        });
    }

    /**
     * Create a new versioned rank target record without modifying past snapshots.
     *
     * @param  array<string, mixed>  $data
     */
    public function createNewRankTargetVersion(array $data, User $admin): PromotionRankTarget
    {
        return DB::transaction(function () use ($data, $admin): PromotionRankTarget {
            $fromRankId = (int) $data['from_rank_id'];
            $toRankId = (int) $data['to_rank_id'];
            $fyId = ! empty($data['financial_year_id']) ? (int) $data['financial_year_id'] : null;
            $effectiveFrom = ! empty($data['effective_from']) ? Carbon::parse($data['effective_from'])->toDateString() : now()->toDateString();

            $prevQuery = PromotionRankTarget::query()
                ->where('from_rank_id', $fromRankId)
                ->where('to_rank_id', $toRankId)
                ->where(function (Builder $q) use ($fyId): void {
                    $fyId ? $q->where('financial_year_id', $fyId) : $q->whereNull('financial_year_id');
                });

            $previousActive = (clone $prevQuery)->where('is_active', true)->orderByDesc('rule_version')->first();
            $nextVersion = ((int) (clone $prevQuery)->max('rule_version')) + 1;

            $isFutureDated = $effectiveFrom > Carbon::today()->toDateString();

            if ($previousActive) {
                $prevEndDate = Carbon::parse($effectiveFrom)->subDay()->toDateString();
                $updates = [
                    'effective_to' => $previousActive->effective_from && $previousActive->effective_from->toDateString() > $prevEndDate
                        ? $previousActive->effective_from->toDateString()
                        : $prevEndDate,
                    'updated_by' => $admin->id,
                ];
                if (! $isFutureDated) {
                    $updates['is_active'] = false;
                }
                $previousActive->update($updates);
            }

            $newTarget = PromotionRankTarget::create([
                'promotion_rule_id' => $previousActive?->promotion_rule_id ?? ($data['promotion_rule_id'] ?? null),
                'from_rank_id' => $fromRankId,
                'to_rank_id' => $toRankId,
                'financial_year_id' => $fyId,
                'rule_version' => $nextVersion,
                'required_promotion_target' => $this->toDecimal($data['required_promotion_target'] ?? 0, 2),
                'min_personal_target' => $this->toDecimal($data['min_personal_target'] ?? 0, 2),
                'mandatory_fd_percentage' => $this->toDecimal($data['mandatory_fd_percentage'] ?? 90, 2),
                'mandatory_rd_percentage' => $this->toDecimal($data['mandatory_rd_percentage'] ?? 10, 2),
                'composition_enabled' => (bool) ($data['composition_enabled'] ?? true),
                'composition_basis' => $data['composition_basis'] ?? PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED,
                'composition_mode' => $data['composition_mode'] ?? PromotionRankTarget::COMPOSITION_MODE_MINIMUM,
                'rd_calculation_basis' => $data['rd_calculation_basis'] ?? PromotionRankTarget::RD_BASIS_CONTRACTED,
                'contribution_scope' => $data['contribution_scope'] ?? PromotionRankTarget::SCOPE_BOTH,
                'downline_max_depth' => isset($data['downline_max_depth']) && $data['downline_max_depth'] !== '' ? (int) $data['downline_max_depth'] : null,
                'downline_levels' => ! empty($data['downline_levels']) ? array_values(array_map('intval', (array) $data['downline_levels'])) : null,
                'eligible_source_rank_ids' => ! empty($data['eligible_source_rank_ids']) ? array_values(array_map('intval', (array) $data['eligible_source_rank_ids'])) : null,
                'target_period' => $data['target_period'] ?? PromotionRule::PERIOD_ALL_TIME,
                'carry_forward_mode' => $data['carry_forward_mode'] ?? PromotionRankTarget::CARRY_FULL,
                'require_payment_verification' => (bool) ($data['require_payment_verification'] ?? true),
                'require_converted_lead' => (bool) ($data['require_converted_lead'] ?? false),
                'auto_promote' => (bool) ($data['auto_promote'] ?? false),
                'post_promotion_reversal_policy' => $data['post_promotion_reversal_policy'] ?? PromotionRankTarget::REVERSAL_MANUAL_REVIEW,
                'effective_from' => $effectiveFrom,
                'effective_to' => ! empty($data['effective_to']) ? Carbon::parse($data['effective_to'])->toDateString() : null,
                'is_active' => true,
                'notes' => $data['notes'] ?? null,
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]);

            AuditLog::record(
                event: 'promotion_rank_target_version_created',
                description: "Created promotion rank target v{$nextVersion} (Rank {$fromRankId} -> {$toRankId}) Target: ₹{$newTarget->required_promotion_target}, FD/RD: {$newTarget->mandatory_fd_percentage}%/{$newTarget->mandatory_rd_percentage}%.",
                auditable: $newTarget,
                oldValues: $previousActive?->toPolicySnapshot(),
                newValues: $newTarget->toPolicySnapshot(),
                user: $admin
            );

            return $newTarget;
        });
    }

    // ─── Notifications (Idempotent, Firebase Integrated) ─────────────────────

    protected function notifyNewCredit(PromotionContribution $contribution, ?User $actor = null): void
    {
        try {
            $agent = $contribution->agent ?? Agent::find($contribution->agent_id);
            if (! $agent) {
                return;
            }

            $key = "promo_credit:{$contribution->id}:agent:{$agent->id}";
            $creditText = number_format((float) $contribution->credited_amount, 2);
            $pctText = rtrim(rtrim((string) $contribution->weightage_percentage, '0'), '.');
            $depNum = $contribution->metadata['deposit_number'] ?? "DEP#{$contribution->deposit_id}";

            $this->dispatchIdempotentNotification(
                agent: $agent,
                idempotencyKey: $key,
                type: 'promotion_credit_earned',
                title: "Promotion Credit Added (₹{$creditText})",
                body: "₹{$creditText} ({$pctText}% {$contribution->scheme_type}) credited from {$depNum} toward your next rank target.",
                entityType: 'promotion_contribution',
                entityId: (int) $contribution->id,
                meta: strtoupper($contribution->contribution_type),
                data: [
                    'contribution_id' => (int) $contribution->id,
                    'credited_amount' => (string) $contribution->credited_amount,
                    'weightage_percentage' => (string) $contribution->weightage_percentage,
                ],
                performedBy: $actor
            );
        } catch (\Throwable $e) {
            Log::warning("Promotion credit notification error: {$e->getMessage()}");
        }
    }

    protected function dispatchMilestoneNotifications(Agent $agent, AgentPromotionProgress $progress, PromotionRankTarget $target): void
    {
        try {
            $pct = (string) $progress->progress_percentage;
            $rankKey = $target->to_rank_id;
            $period = $progress->period_key;
            $targetRankName = $target->toRank?->name ?? 'Next Rank';
            $highestMilestone = (int) $progress->last_milestone_notified;

            foreach ([50, 75, 100] as $milestone) {
                if (bccomp($pct, (string) $milestone, 4) >= 0) {
                    $key = "promo_milestone:{$agent->id}:rank:{$rankKey}:p:{$period}:m:{$milestone}";
                    $sent = $this->dispatchIdempotentNotification(
                        agent: $agent,
                        idempotencyKey: $key,
                        type: "promotion_milestone_{$milestone}",
                        title: "{$milestone}% Promotion Target Achieved!",
                        body: "You have reached {$milestone}% of your promotion target for {$targetRankName} (₹".number_format((float) $progress->total_achieved_amount, 2).' of ₹'.number_format((float) $progress->required_target_amount, 2).').',
                        entityType: 'promotion_progress',
                        entityId: (int) $progress->id,
                        meta: "{$milestone}%",
                        data: [
                            'milestone' => $milestone,
                            'target_rank_id' => $rankKey,
                            'progress_percentage' => $pct,
                        ],
                        allowSelfNotification: true
                    );
                    if ($sent && $milestone > $highestMilestone) {
                        $highestMilestone = $milestone;
                    }
                }
            }

            if ($highestMilestone > (int) $progress->last_milestone_notified) {
                $progress->updateQuietly(['last_milestone_notified' => $highestMilestone]);
            }

            if ($progress->is_eligible) {
                $eligKey = "promo_eligible:{$agent->id}:rank:{$rankKey}:p:{$period}";
                $this->dispatchIdempotentNotification(
                    agent: $agent,
                    idempotencyKey: $eligKey,
                    type: 'promotion_eligible',
                    title: "Eligible for {$targetRankName}!",
                    body: "Congratulations! All promotion requirements for {$targetRankName} are satisfied.",
                    entityType: 'promotion_progress',
                    entityId: (int) $progress->id,
                    meta: 'ELIGIBLE',
                    data: ['target_rank_id' => $rankKey],
                    allowSelfNotification: true
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Promotion milestone notification error: {$e->getMessage()}");
        }
    }

    protected function notifyRankUpgraded(Agent $agent, PromotionRequest $request, AgentPromotionHistory $history, ?User $actor = null): void
    {
        try {
            $toRank = $request->proposedLevel?->name ?? 'Next Rank';
            $key = "promo_rank_upgraded:{$agent->id}:req:{$request->id}";

            $this->dispatchIdempotentNotification(
                agent: $agent,
                idempotencyKey: $key,
                type: 'rank_upgraded',
                title: "Rank Upgraded to {$toRank}",
                body: "Your agent rank has officially been upgraded to {$toRank} (Rule v{$history->rule_version}).",
                entityType: 'promotion_history',
                entityId: (int) $history->id,
                meta: 'UPGRADED',
                data: ['to_rank_id' => (int) $request->proposed_level_id, 'rule_version' => (int) $history->rule_version],
                performedBy: $actor
            );
        } catch (\Throwable $e) {
            Log::warning("Rank upgrade notification error: {$e->getMessage()}");
        }
    }

    /**
     * Persist and send an idempotent promotion notification via existing AgentNotificationService & FcmService.
     *
     * @param  array<string, mixed>  $data
     */
    protected function dispatchIdempotentNotification(
        Agent $agent,
        string $idempotencyKey,
        string $type,
        string $title,
        string $body,
        string $entityType,
        int $entityId,
        string $meta,
        array $data = [],
        ?User $performedBy = null,
        bool $allowSelfNotification = false
    ): bool {
        if (AgentNotification::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return false;
        }

        try {
            $notif = $this->notificationService->notify(
                agent: $agent,
                category: AgentNotification::CATEGORY_CAREER,
                type: $type,
                title: $title,
                body: $body,
                entityType: $entityType,
                entityId: $entityId,
                linkRoute: '/career',
                webLink: route('agent.performance'),
                meta: $meta,
                data: $data,
                sendPush: true,
                performedBy: $performedBy,
                allowSelfNotification: $allowSelfNotification,
                idempotencyKey: $idempotencyKey
            );

            return $notif !== null;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    // ─── Query & API Payload Builders ────────────────────────────────────────

    /**
     * Reusable filtered statement query with eager loading (zero N+1 queries).
     *
     * @param  array<string, mixed>  $filters
     */
    public function getStatementQuery(?Agent $agent = null, array $filters = []): Builder
    {
        $query = PromotionContribution::query()
            ->with([
                'agent:id,name,agent_id,member_code,branch_id,rank_id',
                'sourceAgent:id,name,agent_id,member_code,rank_id',
                'customer:id,name,customer_number',
                'lead:id,name,mobile,status',
                'deposit:id,deposit_number,deposit_type,amount,tenure,tenure_unit,status',
                'scheme:id,name,code,scheme_type,tenure,tenure_unit',
                'targetRank:id,name,code,level',
                'branch:id,name,code',
            ]);

        if ($agent !== null) {
            $query->where('agent_id', $agent->id);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }
        if (! empty($filters['contribution_type']) && in_array($filters['contribution_type'], ['personal', 'downline'], true)) {
            $query->where('contribution_type', $filters['contribution_type']);
        }
        if (! empty($filters['scheme_type'])) {
            $query->where('scheme_type', strtoupper((string) $filters['scheme_type']));
        }
        if (! empty($filters['status'])) {
            $query->where('status', strtolower((string) $filters['status']));
        }
        if (! empty($filters['period_key'])) {
            $query->where('period_key', (string) $filters['period_key']);
        }
        if (! empty($filters['from_date'])) {
            $query->whereDate('transaction_date', '>=', (string) $filters['from_date']);
        }
        if (! empty($filters['to_date'])) {
            $query->whereDate('transaction_date', '<=', (string) $filters['to_date']);
        }

        return $query->orderByDesc('transaction_date')->orderByDesc('id');
    }

    /**
     * Build the single-source-of-truth server-calculated JSON payload for the agent portal and Flutter app.
     *
     * @return array<string, mixed>
     */
    public function getAgentProgressPayload(Agent $agent, ?string $periodKey = null, bool $persist = true): array
    {
        $progress = $this->recalculateAgentProgress($agent, $periodKey, false, false, $persist);
        $progress->loadMissing(['currentRank', 'targetRank']);

        $meta = $progress->metadata ?? [];
        $comp = $meta['composition'] ?? [];

        return [
            'agent_id' => (int) $agent->id,
            'period_key' => (string) $progress->period_key,
            'rule_version' => (int) $progress->rule_version,
            'calculated_at' => $progress->calculated_at?->toISOString(),
            'current_rank' => $progress->currentRank ? [
                'id' => (int) $progress->currentRank->id,
                'name' => (string) $progress->currentRank->name,
                'code' => (string) $progress->currentRank->code,
                'level' => (int) ($progress->currentRank->level ?? $progress->currentRank->sort_order ?? 1),
            ] : null,
            'next_rank' => $progress->targetRank ? [
                'id' => (int) $progress->targetRank->id,
                'name' => (string) $progress->targetRank->name,
                'code' => (string) $progress->targetRank->code,
                'level' => (int) ($progress->targetRank->level ?? $progress->targetRank->sort_order ?? 0),
            ] : null,
            'required_target_amount' => (float) $progress->required_target_amount,
            'total_actual_deposit_amount' => (float) $progress->total_actual_deposit_amount,
            'total_achieved_amount' => (float) $progress->total_achieved_amount,
            'remaining_target_amount' => (float) $progress->remaining_target_amount,
            'progress_percentage' => (float) $progress->progress_percentage,
            'personal_contribution' => (float) $progress->personal_weighted_amount,
            'downline_contribution' => (float) $progress->downline_weighted_amount,
            'manual_adjustment_amount' => (float) $progress->manual_adjustment_amount,
            'carry_forward_amount' => (float) $progress->carry_forward_amount,
            'eligible_lead_count' => (int) $progress->eligible_lead_count,
            'eligible_deposit_count' => (int) $progress->eligible_deposit_count,
            'composition' => [
                'enabled' => (bool) $progress->composition_enabled,
                'basis' => (string) $progress->composition_basis,
                'mode' => (string) $progress->composition_mode,
                'mandatory_fd_percentage' => (float) $progress->mandatory_fd_percentage,
                'mandatory_rd_percentage' => (float) $progress->mandatory_rd_percentage,
                'fd_actual_amount' => (float) $progress->fd_actual_amount,
                'fd_weighted_amount' => (float) $progress->fd_weighted_amount,
                'fd_required_amount' => (float) ($comp['fd_required_amount'] ?? 0),
                'fd_remaining_amount' => (float) ($comp['fd_remaining'] ?? 0),
                'fd_share_percentage' => (float) ($comp['fd_share_percentage'] ?? 0),
                'fd_met' => (bool) $progress->fd_met,
                'rd_actual_amount' => (float) $progress->rd_actual_amount,
                'rd_weighted_amount' => (float) $progress->rd_weighted_amount,
                'rd_required_amount' => (float) ($comp['rd_required_amount'] ?? 0),
                'rd_remaining_amount' => (float) ($comp['rd_remaining'] ?? 0),
                'rd_share_percentage' => (float) ($comp['rd_share_percentage'] ?? 0),
                'rd_met' => (bool) $progress->rd_met,
                'dd_actual_amount' => (float) $progress->dd_actual_amount,
                'dd_weighted_amount' => (float) $progress->dd_weighted_amount,
                'composition_met' => (bool) $progress->composition_met,
            ],
            'contribution_scope' => (string) ($meta['contribution_scope'] ?? 'both'),
            'rd_calculation_basis' => (string) ($meta['rd_calculation_basis'] ?? 'contracted_amount'),
            'carry_forward_mode' => (string) ($meta['carry_forward_mode'] ?? 'full'),
            'downline_criteria_met' => (bool) $progress->downline_criteria_met,
            'is_eligible' => (bool) $progress->is_eligible,
            'eligibility_status' => (string) $progress->eligibility_status,
            'pending_review_count' => (int) $progress->pending_review_count,
            'pending_requirements' => array_values($progress->unmet_conditions ?? []),
            'scheme_breakdown' => array_values(array_map(static fn (array $row): array => [
                'scheme_id' => $row['scheme_id'] ?? null,
                'scheme_name' => (string) ($row['scheme_name'] ?? ''),
                'scheme_code' => (string) ($row['scheme_code'] ?? ''),
                'scheme_type' => (string) ($row['scheme_type'] ?? ''),
                'tenure_years' => (int) ($row['tenure_years'] ?? 0),
                'weightage_percentage' => (float) ($row['weightage_percentage'] ?? 0),
                'count' => (int) ($row['count'] ?? 0),
                'actual_amount' => (float) ($row['actual_amount'] ?? 0),
                'credited_amount' => (float) ($row['credited_amount'] ?? 0),
            ], $progress->scheme_breakdown ?? [])),
            'has_pending_promotion_request' => PromotionRequest::query()
                ->where('agent_id', $agent->id)
                ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
                ->exists(),
            'can_request_promotion' => (bool) $progress->is_eligible
                && ! PromotionRequest::query()
                    ->where('agent_id', $agent->id)
                    ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
                    ->exists(),
        ];
    }

    /**
     * Format a single PromotionContribution record for API / UI statement display.
     *
     * @return array<string, mixed>
     */
    public function formatContribution(PromotionContribution $c): array
    {
        return [
            'id' => (int) $c->id,
            'contribution_number' => (string) $c->contribution_number,
            'customer_name' => (string) ($c->customer?->name ?? 'N/A'),
            'customer_number' => (string) ($c->customer?->customer_number ?? ''),
            'lead_id' => $c->lead_id ? (int) $c->lead_id : null,
            'lead_reference' => $c->lead_id ? 'LD-'.$c->lead_id : ($c->metadata['lead_reference'] ?? null),
            'deposit_id' => $c->deposit_id ? (int) $c->deposit_id : null,
            'deposit_number' => (string) ($c->deposit?->deposit_number ?? ($c->metadata['deposit_number'] ?? '')),
            'scheme_name' => (string) ($c->scheme?->name ?? ($c->metadata['scheme_name'] ?? $c->scheme_type)),
            'scheme_code' => (string) ($c->scheme?->code ?? ($c->metadata['scheme_code'] ?? '')),
            'scheme_type' => (string) $c->scheme_type,
            'tenure_years' => (int) ($c->tenure_years ?? 0),
            'tenure_months' => (int) ($c->tenure_months ?? 0),
            'original_deposit_amount' => (float) $c->original_deposit_amount,
            'eligible_deposit_amount' => (float) $c->eligible_deposit_amount,
            'applied_weightage_percentage' => (float) $c->weightage_percentage,
            'credited_amount' => (float) $c->credited_amount,
            'contribution_type' => (string) $c->contribution_type,
            'downline_depth' => (int) $c->downline_depth,
            'source_agent_name' => (string) ($c->sourceAgent?->name ?? ''),
            'source_agent_code' => (string) ($c->sourceAgent?->member_code ?? $c->sourceAgent?->agent_id ?? ''),
            'calculation_basis' => (string) $c->calculation_basis,
            'rule_version' => (int) $c->rule_version,
            'is_rank_override' => (bool) ($c->metadata['is_rank_override'] ?? false),
            'verification_status' => (string) $c->verification_status,
            'status' => (string) $c->status,
            'is_finalized' => (bool) $c->is_finalized,
            'requires_post_promotion_review' => (bool) $c->requires_post_promotion_review,
            'post_promotion_review_status' => $c->post_promotion_review_status,
            'reversal_reason' => $c->reversal_reason,
            'transaction_date' => $c->transaction_date?->toDateString(),
            'period_key' => (string) $c->period_key,
        ];
    }
}
