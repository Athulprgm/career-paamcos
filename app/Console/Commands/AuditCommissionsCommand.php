<?php

namespace App\Console\Commands;

use App\Enums\PaymentFrequency;
use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Deposit;
use App\Services\CommissionService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AuditCommissionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'commission:audit-reconcile
        {--deposit= : Filter by deposit ID or deposit number}
        {--scheme= : Filter by deposit scheme ID or code}
        {--agent= : Filter by agent ID or agent code}
        {--branch= : Filter by branch ID}
        {--period= : Filter by commission period (YYYY-MM)}
        {--status= : Filter by commission status (PENDING, APPROVED, PAYABLE, PAID, REJECTED)}
        {--from= : Filter deposits with start_date >= YYYY-MM-DD}
        {--to= : Filter deposits with start_date <= YYYY-MM-DD}
        {--apply : Apply safe recalculation ONLY to deposits whose active commissions are all PENDING}
        {--json : Output report as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit and optionally reconcile pending commissions against the global dynamic commission engine (dry-run by default).';

    public function __construct(public CommissionService $commissionService)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $asJson = (bool) $this->option('json');

        $deposits = $this->resolveDeposits();
        $orphanedAllocations = $this->findOrphanedRankAllocations();
        $findings = [];
        $reconciledDeposits = 0;
        $manualAdjustmentRequired = 0;

        foreach ($deposits as $deposit) {
            $depositAudit = $this->auditDeposit($deposit);
            if ($depositAudit['issues'] === []) {
                continue;
            }

            if ($apply) {
                $applied = $this->applySafeReconciliation($deposit, $depositAudit);
                $depositAudit['action_taken'] = $applied['action'];
                $depositAudit['after_total'] = $applied['after_total'];
                if ($applied['reconciled']) {
                    $reconciledDeposits++;
                } elseif ($applied['requires_manual']) {
                    $manualAdjustmentRequired++;
                }
            } else {
                $depositAudit['action_taken'] = $depositAudit['eligible_for_auto_fix']
                    ? 'DRY_RUN_ELIGIBLE_PENDING'
                    : 'DRY_RUN_REQUIRES_MANUAL_ADJUSTMENT';
                $depositAudit['after_total'] = $depositAudit['expected_total'];
                if (! $depositAudit['eligible_for_auto_fix']) {
                    $manualAdjustmentRequired++;
                }
            }

            $findings[] = $depositAudit;
        }

        $report = [
            'dry_run' => ! $apply,
            'executed_at' => now()->toIso8601String(),
            'filters' => array_filter([
                'deposit' => $this->option('deposit'),
                'scheme' => $this->option('scheme'),
                'agent' => $this->option('agent'),
                'branch' => $this->option('branch'),
                'period' => $this->option('period'),
                'status' => $this->option('status'),
                'from' => $this->option('from'),
                'to' => $this->option('to'),
            ]),
            'summary' => [
                'deposits_audited' => $deposits->count(),
                'deposits_with_discrepancies' => count($findings),
                'reconciled_deposits' => $reconciledDeposits,
                'manual_adjustment_required' => $manualAdjustmentRequired,
                'orphaned_rank_allocations_count' => $orphanedAllocations->count(),
                'total_before_amount' => round((float) collect($findings)->sum('actual_total'), 2),
                'total_expected_amount' => round((float) collect($findings)->sum('expected_total'), 2),
                'total_difference' => round((float) collect($findings)->sum('difference'), 2),
            ],
            'findings' => $findings,
            'orphaned_rank_allocations' => $orphanedAllocations->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'commission_ledger_id' => (int) $row->commission_ledger_id,
                'deposit_id' => $row->deposit_id ? (int) $row->deposit_id : null,
                'period' => $row->period,
                'original_rank_level' => (int) $row->original_rank_level,
                'allocated_amount' => (float) $row->allocated_amount,
                'status' => (string) $row->status,
            ])->values()->all(),
        ];

        if ($asJson) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->renderConsoleReport($report);

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Deposit>
     */
    protected function resolveDeposits(): Collection
    {
        $query = Deposit::with(['scheme', 'agent.rank', 'selfAgent.rank', 'branch', 'customer.agent.rank', 'lead.agent.rank'])
            ->whereNotIn('status', [Deposit::STATUS_REJECTED, Deposit::STATUS_CLOSED]);

        if ($depositFilter = $this->option('deposit')) {
            $query->where(function ($q) use ($depositFilter): void {
                if (is_numeric($depositFilter)) {
                    $q->where('id', (int) $depositFilter)->orWhere('deposit_number', (string) $depositFilter);
                } else {
                    $q->where('deposit_number', (string) $depositFilter);
                }
            });
        }

        if ($schemeFilter = $this->option('scheme')) {
            if (is_numeric($schemeFilter)) {
                $query->where('deposit_scheme_id', (int) $schemeFilter);
            } else {
                $query->whereHas('scheme', fn ($sq) => $sq->where('code', (string) $schemeFilter));
            }
        }

        if ($agentFilter = $this->option('agent')) {
            if (is_numeric($agentFilter)) {
                $query->where(function ($aq) use ($agentFilter): void {
                    $aq->where('agent_id', (int) $agentFilter)->orWhere('self_agent_id', (int) $agentFilter);
                });
            } else {
                $query->whereHas('agent', fn ($aq) => $aq->where('agent_id', (string) $agentFilter)->orWhere('member_code', (string) $agentFilter));
            }
        }

        if ($branchFilter = $this->option('branch')) {
            $query->where('branch_id', (int) $branchFilter);
        }

        if ($from = $this->option('from')) {
            $query->whereDate('start_date', '>=', $from);
        }

        if ($to = $this->option('to')) {
            $query->whereDate('start_date', '<=', $to);
        }

        if ($this->option('period') || $this->option('status')) {
            $period = $this->option('period');
            $status = $this->option('status') ? strtoupper((string) $this->option('status')) : null;
            $query->whereHas('commissions', function ($cq) use ($period, $status): void {
                if ($period) {
                    $cq->where('period', (string) $period);
                }
                if ($status) {
                    $cq->where('status', $status);
                }
            });
        } else {
            $query->whereHas('commissions');
        }

        return $query->orderBy('id')->get();
    }

    /**
     * Detect orphaned commission_rank_allocations rows whose parent ledger record no longer exists.
     *
     * @return Collection<int, object>
     */
    protected function findOrphanedRankAllocations(): Collection
    {
        return DB::table('commission_rank_allocations as cra')
            ->leftJoin('commission_ledgers as cl', 'cl.id', '=', 'cra.commission_ledger_id')
            ->whereNull('cl.id')
            ->select([
                'cra.id',
                'cra.commission_ledger_id',
                'cra.deposit_id',
                'cra.period',
                'cra.original_rank_level',
                'cra.allocated_amount',
                'cra.status',
            ])
            ->orderBy('cra.id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function auditDeposit(Deposit $deposit): array
    {
        $commissionsQuery = Commission::with('rankAllocations')
            ->where('deposit_id', $deposit->id)
            ->where('status', '!=', Commission::STATUS_REJECTED);

        if ($period = $this->option('period')) {
            $commissionsQuery->where('period', (string) $period);
        }
        if ($status = $this->option('status')) {
            $commissionsQuery->where('status', strtoupper((string) $status));
        }

        $actualComms = $commissionsQuery->orderBy('payout_year')->orderBy('period')->orderBy('id')->get();
        $allActiveComms = Commission::where('deposit_id', $deposit->id)
            ->where('status', '!=', Commission::STATUS_REJECTED)
            ->get();

        $issues = [];
        $hasLockedStatus = $allActiveComms->contains(fn (Commission $c): bool => in_array(
            strtoupper((string) $c->status),
            [Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE, Commission::STATUS_PAID],
            true
        ));
        $hasCollectionLinked = $allActiveComms->contains(
            fn (Commission $c): bool => $c->deposit_collection_id !== null || $c->collection_payment_id !== null
        );

        // Detect duplicate active ledger entries for the same slot
        $seenSlots = [];
        foreach ($actualComms as $row) {
            $slotKey = implode('|', [
                (int) $row->agent_id,
                strtolower((string) $row->commission_type),
                (int) $row->is_override,
                (int) $row->is_gap,
                (int) ($row->payout_year ?? 1),
                (string) ($row->period ?? ''),
            ]);
            if (isset($seenSlots[$slotKey])) {
                $issues[] = ['category' => 'duplicate_commission', 'detail' => "Duplicate active commission {$row->commission_number} for agent #{$row->agent_id} period {$row->period}."];
            }
            $seenSlots[$slotKey] = true;

            $activeAllocs = $row->rankAllocations->where('status', CommissionRankAllocation::STATUS_ACTIVE);
            if ($activeAllocs->isEmpty()) {
                $issues[] = ['category' => 'missing_components', 'detail' => "Commission {$row->commission_number} has no active rank allocation snapshots."];
            } else {
                $allocSum = round((float) $activeAllocs->sum('allocated_amount'), 2);
                $rowAmt = round((float) $row->commission_amount, 2);
                if (abs($allocSum - $rowAmt) > 0.01) {
                    $issues[] = ['category' => 'missing_components', 'detail' => "Commission {$row->commission_number} ledger amount ₹{$rowAmt} != allocation snapshot sum ₹{$allocSum}."];
                }
            }
        }

        // Compute expected commission slots using the shared engine
        $expectedRows = $this->buildExpectedRows($deposit);
        $periodFilter = $this->option('period') ? (string) $this->option('period') : null;
        if ($periodFilter !== null) {
            $expectedRows = array_values(array_filter(
                $expectedRows,
                fn (array $r): bool => $r['period'] === $periodFilter
            ));
        }

        $expectedTotal = round((float) collect($expectedRows)->sum('amount'), 2);
        $actualTotal = round((float) $actualComms->sum('commission_amount'), 2);

        $expectedByExactSlot = [];
        $expectedPeriodsByType = [];
        $expectedByAgent = [];
        foreach ($expectedRows as $exp) {
            $exactKey = implode('|', [
                $exp['agent_id'],
                $exp['year'],
                $exp['period'],
                $exp['commission_type'],
                (int) $exp['is_override'],
                (int) $exp['is_gap'],
            ]);
            $expectedByExactSlot[$exactKey] = $exp;

            $typeKey = implode('|', [
                $exp['agent_id'],
                $exp['year'],
                $exp['commission_type'],
                (int) $exp['is_override'],
                (int) $exp['is_gap'],
            ]);
            $expectedPeriodsByType[$typeKey][] = $exp['period'];
            $expectedByAgent[$exp['agent_id']] = [
                'agent_id' => $exp['agent_id'],
                'agent_name' => $exp['agent_name'],
                'rank_name' => $exp['rank_name'],
                'expected' => round(($expectedByAgent[$exp['agent_id']]['expected'] ?? 0.0) + $exp['amount'], 2),
                'actual' => 0.0,
            ];
        }

        $actualByExactSlot = [];
        $actualByAgent = [];
        foreach ($actualComms as $row) {
            $rowAgentId = (int) $row->agent_id;
            $rowAmt = round((float) $row->commission_amount, 2);
            $actualByAgent[$rowAgentId] = round(($actualByAgent[$rowAgentId] ?? 0.0) + $rowAmt, 2);

            if (! isset($expectedByAgent[$rowAgentId])) {
                $expectedByAgent[$rowAgentId] = [
                    'agent_id' => $rowAgentId,
                    'agent_name' => $row->agent?->name ?? "Agent #{$rowAgentId}",
                    'rank_name' => $row->recipient_rank_name ?? $row->agent?->rank?->name ?? '—',
                    'expected' => 0.0,
                    'actual' => 0.0,
                ];
            }

            $exactKey = implode('|', [
                $rowAgentId,
                (int) ($row->payout_year ?? 1),
                (string) $row->period,
                strtolower((string) $row->commission_type),
                (int) $row->is_override,
                (int) $row->is_gap,
            ]);
            $actualByExactSlot[$exactKey] = round(($actualByExactSlot[$exactKey] ?? 0.0) + $rowAmt, 2);

            if (! isset($expectedByExactSlot[$exactKey])) {
                $typeKey = implode('|', [
                    $rowAgentId,
                    (int) ($row->payout_year ?? 1),
                    strtolower((string) $row->commission_type),
                    (int) $row->is_override,
                    (int) $row->is_gap,
                ]);
                if (isset($expectedPeriodsByType[$typeKey])) {
                    $issues[] = [
                        'category' => 'incorrect_period',
                        'detail' => "Commission {$row->commission_number} period {$row->period} is not in contractual periods (".implode(', ', array_unique($expectedPeriodsByType[$typeKey])).').',
                    ];
                } else {
                    $issues[] = [
                        'category' => 'incorrect_beneficiary',
                        'detail' => "Unexpected active commission {$row->commission_number} (agent #{$rowAgentId}, Y{$row->payout_year}, {$row->period}, ₹{$rowAmt}).",
                    ];
                }
            }
        }

        foreach ($expectedByExactSlot as $exactKey => $meta) {
            $expAmt = round((float) $meta['amount'], 2);
            if (! array_key_exists($exactKey, $actualByExactSlot)) {
                $issues[] = [
                    'category' => $meta['is_cumulative_direct'] ? 'missing_cumulative_ranks' : 'missing_period',
                    'detail' => "Missing Y{$meta['year']} {$meta['period']} {$meta['commission_type']} for agent #{$meta['agent_id']} ({$meta['agent_name']}): expected ₹{$expAmt}.",
                ];

                continue;
            }

            $actAmt = round((float) $actualByExactSlot[$exactKey], 2);
            if (abs($expAmt - $actAmt) <= 0.01) {
                continue;
            }

            $category = 'financial_difference';
            if (! $meta['is_override'] && $meta['is_cumulative_direct'] && $actAmt < $expAmt) {
                $category = 'missing_cumulative_ranks';
            } elseif (! $meta['is_override'] && $meta['has_facilitator_component'] && $actAmt < $expAmt) {
                $category = 'missing_facilitator';
            } elseif (! $meta['is_override']) {
                $category = 'incorrect_own_rank';
            } elseif ($meta['is_gap'] && $meta['is_super_admin']) {
                $category = 'incorrect_super_admin';
            } elseif ($meta['is_gap']) {
                $category = 'incorrect_gap';
            }

            $issues[] = [
                'category' => $category,
                'detail' => "Y{$meta['year']} {$meta['period']} {$meta['commission_type']} agent #{$meta['agent_id']} ({$meta['agent_name']}): actual ₹{$actAmt} vs expected ₹{$expAmt}.",
            ];
        }

        $beneficiaryDifferences = [];
        foreach ($expectedByAgent as $agentId => $entry) {
            $act = round((float) ($actualByAgent[$agentId] ?? 0.0), 2);
            $exp = round((float) $entry['expected'], 2);
            $diff = round($exp - $act, 2);
            $beneficiaryDifferences[] = [
                'agent_id' => $agentId,
                'agent_name' => $entry['agent_name'],
                'rank_name' => $entry['rank_name'],
                'actual_amount' => $act,
                'expected_amount' => $exp,
                'difference' => $diff,
            ];
        }

        $directAgent = $this->commissionService->resolveLeadGeneratingAgent($deposit);

        return [
            'deposit_id' => $deposit->id,
            'deposit_number' => $deposit->deposit_number,
            'scheme_code' => $deposit->scheme?->code,
            'is_own_joining_deposit' => $directAgent !== null && $deposit->isJoiningDepositOf($directAgent),
            'actual_total' => $actualTotal,
            'expected_total' => $expectedTotal,
            'difference' => round($expectedTotal - $actualTotal, 2),
            'eligible_for_auto_fix' => ! $hasLockedStatus && ! $hasCollectionLinked,
            'blocked_reason' => $hasLockedStatus
                ? 'Contains APPROVED/PAYABLE/PAID historical records'
                : ($hasCollectionLinked ? 'Contains collection-linked commission records' : null),
            'beneficiary_differences' => $beneficiaryDifferences,
            'issues' => $issues,
        ];
    }

    /**
     * @return array<int, array{
     *     agent_id: int,
     *     agent_name: string,
     *     rank_name: string,
     *     year: int,
     *     period: string,
     *     commission_type: string,
     *     is_override: bool,
     *     is_gap: bool,
     *     is_super_admin: bool,
     *     has_facilitator_component: bool,
     *     is_cumulative_direct: bool,
     *     amount: float
     * }>
     */
    protected function buildExpectedRows(Deposit $deposit): array
    {
        $directAgent = $this->commissionService->resolveLeadGeneratingAgent($deposit);
        $scheme = $deposit->scheme;
        if (! $directAgent || ! $directAgent->isActive() || ! $scheme || (float) $deposit->amount <= 0) {
            return [];
        }

        $depositDate = $deposit->deposit_date ?? $deposit->start_date;
        $baseDate = Carbon::parse($depositDate ?? now())->startOfDay();
        $txDate = $baseDate->toDateString();
        $effectiveRank = $this->commissionService->getEffectiveRankForAgent($directAgent, $depositDate);
        $tenureMonths = max(1, $deposit->getTenureInMonths());
        $scheduleYears = max(1, (int) ceil($tenureMonths / 12), $deposit->getTenureInYears());
        $baseAmount = number_format((float) $deposit->amount, 2, '.', '');
        $paymentFreq = $scheme->getPaymentFrequency();
        $payoutFreq = $scheme->getCommissionPayoutFrequency();
        $hasExplicitYear1Spot = $this->commissionService->hasExplicitYear1Spot($scheme, $tenureMonths, $txDate);
        $isCollectionRecurring = $scheme->isRecurringFrequency();
        $rows = [];

        if ($paymentFreq === PaymentFrequency::Monthly) {
            for ($monthIndex = 1; $monthIndex <= $tenureMonths; $monthIndex++) {
                $year = (int) ceil($monthIndex / 12);
                $period = $baseDate->copy()->addMonthsNoOverflow($monthIndex - 1)->format('Y-m');
                $type = $year === 1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR;
                $plan = $this->commissionService->planGapDistribution(
                    $directAgent, $effectiveRank, $scheme, $deposit, $year, $tenureMonths, $baseAmount, $type, $txDate, true, $year === 1 && ! $hasExplicitYear1Spot
                );
                $this->appendPlanExpectedRows($rows, $plan, $year, $period, $type);
            }

            return $rows;
        }

        // Non-monthly, non-yearly recurring schemes (e.g. Daily/DD, Weekly, Quarterly) only create Year 1 Spot at opening
        if ($isCollectionRecurring && $paymentFreq !== PaymentFrequency::Yearly && ! $scheme->isKsp()) {
            $period = $baseDate->format('Y-m');
            $type = $hasExplicitYear1Spot ? Commission::TYPE_SPOT : ($scheduleYears === 1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR);
            $plan = $this->commissionService->planGapDistribution(
                $directAgent, $effectiveRank, $scheme, $deposit, 1, $tenureMonths, $baseAmount, $type, $txDate, true, ! $hasExplicitYear1Spot
            );
            $this->appendPlanExpectedRows($rows, $plan, 1, $period, $type);

            return $rows;
        }

        // Sub-annual scheduled payouts on one-time lump-sum schemes (Monthly / Quarterly / Half-Yearly)
        if (! $isCollectionRecurring && in_array($payoutFreq, [PaymentFrequency::Monthly, PaymentFrequency::Quarterly, PaymentFrequency::HalfYearly], true)) {
            $stepMonths = match ($payoutFreq) {
                PaymentFrequency::Monthly => 1,
                PaymentFrequency::Quarterly => 3,
                PaymentFrequency::HalfYearly => 6,
                default => 12,
            };

            $ranSpotPlanForYear1 = false;
            if ($hasExplicitYear1Spot) {
                $spotPlan = $this->commissionService->planGapDistribution(
                    $directAgent, $effectiveRank, $scheme, $deposit, 1, $tenureMonths, $baseAmount, Commission::TYPE_SPOT, $txDate, true, false
                );
                $this->appendPlanExpectedRows($rows, $spotPlan, 1, $baseDate->format('Y-m'), Commission::TYPE_SPOT);
                $ranSpotPlanForYear1 = true;
            }

            for ($year = 1; $year <= $scheduleYears; $year++) {
                $monthsCoveredBefore = ($year - 1) * 12;
                $monthsInThisYear = min(12, max(1, $tenureMonths - $monthsCoveredBefore));
                $slicesInYear = max(1, (int) ceil($monthsInThisYear / $stepMonths));
                $plan = $this->commissionService->planGapDistribution(
                    $directAgent, $effectiveRank, $scheme, $deposit, $year, $tenureMonths, $baseAmount, Commission::TYPE_REGULAR, $txDate, true, false, $year === 1 && $ranSpotPlanForYear1
                );

                foreach ($plan['bundles'] as $bundle) {
                    $annualAmtStr = number_format((float) $bundle['amount'], 2, '.', '');
                    if (bccomp($annualAmtStr, '0.00', 2) <= 0) {
                        continue;
                    }
                    $bundleIsGap = (bool) ($bundle['is_gap'] ?? false);
                    $bundleIsOverride = (bool) ($bundle['is_override'] ?? false);
                    $bundleType = (string) ($bundle['commission_type'] ?? Commission::TYPE_REGULAR);
                    $directComps = $bundle['direct_components'] ?? [];
                    $missingRanks = is_array($bundle['missing_ranks'] ?? null) ? $bundle['missing_ranks'] : [];
                    $ownAllocation = is_array($bundle['own_allocation'] ?? null) ? $bundle['own_allocation'] : [];
                    $componentsForSlice = ($bundleIsGap && $missingRanks !== [])
                        ? array_merge($missingRanks, $ownAllocation !== [] ? [$ownAllocation] : [])
                        : ((! $bundleIsGap && $directComps !== []) ? $directComps : []);

                    if ($componentsForSlice !== []) {
                        $annualAmtStr = '0.00';
                        foreach ($componentsForSlice as $item) {
                            $annualAmtStr = bcadd($annualAmtStr, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
                        }
                    }

                    $baseSlice = bcdiv($annualAmtStr, (string) $slicesInYear, 2);
                    $running = '0.00';
                    $hasFac = collect($directComps)->contains(fn (array $c): bool => ($c['component_type'] ?? '') === 'facilitator');
                    $isCumulativeDirect = ! $bundleIsOverride && count($directComps) > 1;
                    $recipient = $bundle['recipient_agent'];

                    for ($sliceIdx = 0; $sliceIdx < $slicesInYear; $sliceIdx++) {
                        $isLastSlice = $sliceIdx === $slicesInYear - 1;
                        if ($componentsForSlice !== []) {
                            $sliceAmt = $this->sumScaledComponentsForSlice($componentsForSlice, $slicesInYear, $isLastSlice);
                        } else {
                            $sliceAmt = $isLastSlice
                                ? bcsub($annualAmtStr, $running, 2)
                                : $baseSlice;
                        }
                        $running = bcadd($running, $sliceAmt, 2);
                        if (bccomp($sliceAmt, '0.00', 2) <= 0) {
                            continue;
                        }
                        $rows[] = [
                            'agent_id' => (int) $recipient->id,
                            'agent_name' => (string) $recipient->name,
                            'rank_name' => (string) ($bundle['recipient_rank']?->name ?? '—'),
                            'year' => $year,
                            'period' => $baseDate->copy()->addMonthsNoOverflow($monthsCoveredBefore + ($sliceIdx * $stepMonths))->format('Y-m'),
                            'commission_type' => $bundleType,
                            'is_override' => $bundleIsOverride,
                            'is_gap' => $bundleIsGap,
                            'is_super_admin' => (bool) $recipient->isDeputyDirector(),
                            'has_facilitator_component' => $hasFac,
                            'is_cumulative_direct' => $isCumulativeDirect,
                            'amount' => (float) $sliceAmt,
                        ];
                    }
                }
            }

            return $rows;
        }

        for ($year = 1; $year <= $scheduleYears; $year++) {
            $period = $baseDate->copy()->addYearsNoOverflow($year - 1)->format('Y-m');
            $ranSpotPlanForYear1 = false;
            if ($year === 1 && $hasExplicitYear1Spot) {
                $spotPlan = $this->commissionService->planGapDistribution(
                    $directAgent, $effectiveRank, $scheme, $deposit, 1, $tenureMonths, $baseAmount, Commission::TYPE_SPOT, $txDate, true, false
                );
                $this->appendPlanExpectedRows($rows, $spotPlan, 1, $period, Commission::TYPE_SPOT);
                $ranSpotPlanForYear1 = true;
            }

            $type = ($paymentFreq === PaymentFrequency::Yearly || $scheme->isKsp()) && $year === 1
                ? Commission::TYPE_SPOT
                : Commission::TYPE_REGULAR;
            if ($type === Commission::TYPE_SPOT && $hasExplicitYear1Spot) {
                continue;
            }

            $plan = $this->commissionService->planGapDistribution(
                $directAgent, $effectiveRank, $scheme, $deposit, $year, $tenureMonths, $baseAmount, $type, $txDate, true, $type === Commission::TYPE_SPOT && ! $hasExplicitYear1Spot, $year === 1 && $ranSpotPlanForYear1
            );
            $this->appendPlanExpectedRows($rows, $plan, $year, $period, $type);
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $plan
     */
    protected function appendPlanExpectedRows(array &$rows, array $plan, int $year, string $period, string $type): void
    {
        foreach ($plan['bundles'] as $bundle) {
            $amount = round((float) $bundle['amount'], 2);
            if ($amount <= 0) {
                continue;
            }

            $directComps = $bundle['direct_components'] ?? [];
            $hasFac = collect($directComps)->contains(fn (array $c): bool => ($c['component_type'] ?? '') === 'facilitator');
            $isCumulativeDirect = ! (bool) ($bundle['is_override'] ?? false) && count($directComps) > 1;
            $recipient = $bundle['recipient_agent'];

            $rows[] = [
                'agent_id' => (int) $recipient->id,
                'agent_name' => (string) $recipient->name,
                'rank_name' => (string) ($bundle['recipient_rank']?->name ?? '—'),
                'year' => $year,
                'period' => $period,
                'commission_type' => (string) ($bundle['commission_type'] ?? $type),
                'is_override' => (bool) ($bundle['is_override'] ?? false),
                'is_gap' => (bool) ($bundle['is_gap'] ?? false),
                'is_super_admin' => (bool) $recipient->isDeputyDirector(),
                'has_facilitator_component' => $hasFac,
                'is_cumulative_direct' => $isCumulativeDirect,
                'amount' => $amount,
            ];
        }
    }

    /**
     * Sum per-component slice amounts matching CommissionService::splitAndCreateScheduledSlices().
     *
     * @param  array<int, array<string, mixed>>  $components
     */
    protected function sumScaledComponentsForSlice(array $components, int $slicesInYear, bool $isLastSlice): string
    {
        if ($slicesInYear <= 1) {
            $sum = '0.00';
            foreach ($components as $item) {
                $sum = bcadd($sum, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
            }

            return $sum;
        }

        $sum = '0.00';
        foreach ($components as $item) {
            $annualAmt = (string) ($item['amount'] ?? '0.00');
            $baseAmt = bcdiv($annualAmt, (string) $slicesInYear, 2);
            $sliceAmt = $isLastSlice
                ? bcsub($annualAmt, bcmul($baseAmt, (string) ($slicesInYear - 1), 2), 2)
                : $baseAmt;
            $sum = bcadd($sum, $sliceAmt, 2);
        }

        return $sum;
    }

    /**
     * @param  array<string, mixed>  $depositAudit
     * @return array{reconciled: bool, requires_manual: bool, action: string, after_total: float}
     */
    protected function applySafeReconciliation(Deposit $deposit, array $depositAudit): array
    {
        if ($deposit->isClosed() || $deposit->isRejected()) {
            return [
                'reconciled' => false,
                'requires_manual' => false,
                'action' => 'SKIPPED_CLOSED_OR_REJECTED_DEPOSIT',
                'after_total' => (float) $depositAudit['actual_total'],
            ];
        }

        if (! $depositAudit['eligible_for_auto_fix']) {
            return [
                'reconciled' => false,
                'requires_manual' => true,
                'action' => ($depositAudit['blocked_reason'] ?? null) === 'Contains collection-linked commission records'
                    ? 'SKIPPED_COLLECTION_LINKED_RECORDS'
                    : 'SKIPPED_LOCKED_HISTORICAL_RECORDS',
                'after_total' => (float) $depositAudit['actual_total'],
            ];
        }

        $afterTotal = DB::transaction(function () use ($deposit): float {
            $lockedDeposit = Deposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            $pendingRows = Commission::where('deposit_id', $lockedDeposit->id)
                ->where('status', Commission::STATUS_PENDING)
                ->lockForUpdate()
                ->get();

            foreach ($pendingRows as $row) {
                $row->update([
                    'status' => Commission::STATUS_REJECTED,
                    'rejected_at' => now(),
                    'rejection_reason' => 'Audit reconciliation: recalculated to match global dynamic commission rules',
                ]);

                CommissionRankAllocation::where('commission_ledger_id', $row->id)
                    ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                    ->update([
                        'status' => CommissionRankAllocation::STATUS_REVERSED,
                        'active_unique_key' => null,
                    ]);
            }

            $rebuilt = $this->commissionService->calculateAndCreateForDeposit($lockedDeposit);
            $newTotal = round((float) $rebuilt->sum('commission_amount'), 2);

            AuditLog::record(
                event: 'commission_audit_reconciled',
                description: "Reconciled pending commissions for Deposit [{$lockedDeposit->deposit_number}] via commission:audit-reconcile.",
                auditable: $lockedDeposit,
                newValues: ['rebuilt_count' => $rebuilt->count(), 'rebuilt_total' => $newTotal],
                amount: $newTotal
            );

            return $newTotal;
        });

        return [
            'reconciled' => true,
            'requires_manual' => false,
            'action' => 'RECONCILED_PENDING',
            'after_total' => $afterTotal,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    protected function renderConsoleReport(array $report): void
    {
        $mode = $report['dry_run'] ? 'DRY-RUN (no changes written)' : 'APPLY MODE (PENDING records only)';
        $this->info("PAAMCOS Commission Audit & Reconciliation — {$mode}");

        $summary = $report['summary'];
        $this->table(
            ['Metric', 'Value'],
            [
                ['Deposits Audited', $summary['deposits_audited']],
                ['Deposits with Discrepancies', $summary['deposits_with_discrepancies']],
                ['Reconciled Deposits', $summary['reconciled_deposits']],
                ['Manual Adjustment Required (APPROVED/PAYABLE/PAID)', $summary['manual_adjustment_required']],
                ['Orphaned rank_allocations Rows', $summary['orphaned_rank_allocations_count']],
                ['Total Before (₹)', number_format((float) $summary['total_before_amount'], 2)],
                ['Total Expected (₹)', number_format((float) $summary['total_expected_amount'], 2)],
                ['Total Difference (₹)', number_format((float) $summary['total_difference'], 2)],
            ]
        );

        if ($report['findings'] !== []) {
            $this->table(
                ['Deposit #', 'Scheme', 'Before (₹)', 'Expected (₹)', 'After (₹)', 'Diff (₹)', 'Issues', 'Action'],
                array_map(fn (array $f): array => [
                    $f['deposit_number'],
                    $f['scheme_code'] ?? '—',
                    number_format((float) $f['actual_total'], 2),
                    number_format((float) $f['expected_total'], 2),
                    number_format((float) $f['after_total'], 2),
                    number_format((float) $f['difference'], 2),
                    count($f['issues']),
                    $f['action_taken'],
                ], $report['findings'])
            );

            $benRows = [];
            foreach ($report['findings'] as $f) {
                foreach ($f['beneficiary_differences'] ?? [] as $bd) {
                    if (abs((float) $bd['difference']) <= 0.01) {
                        continue;
                    }
                    $benRows[] = [
                        $f['deposit_number'],
                        $bd['agent_name'],
                        $bd['rank_name'],
                        number_format((float) $bd['actual_amount'], 2),
                        number_format((float) $bd['expected_amount'], 2),
                        number_format((float) $bd['difference'], 2),
                    ];
                }
            }

            if ($benRows !== []) {
                $this->info('Beneficiary-Wise Financial Differences');
                $this->table(['Deposit #', 'Beneficiary', 'Rank', 'Current (₹)', 'Expected (₹)', 'Difference (₹)'], $benRows);
            }
        }

        if ($report['orphaned_rank_allocations'] !== []) {
            $this->warn("Detected {$summary['orphaned_rank_allocations_count']} orphaned commission_rank_allocations rows (not modified automatically).");
            $this->table(
                ['Allocation ID', 'Missing Ledger ID', 'Deposit ID', 'Period', 'Rank Level', 'Amount (₹)', 'Status'],
                array_map(fn (array $r): array => [
                    $r['id'],
                    $r['commission_ledger_id'],
                    $r['deposit_id'] ?? '—',
                    $r['period'] ?? '—',
                    $r['original_rank_level'],
                    number_format((float) $r['allocated_amount'], 2),
                    $r['status'],
                ], $report['orphaned_rank_allocations'])
            );
        }
    }
}
