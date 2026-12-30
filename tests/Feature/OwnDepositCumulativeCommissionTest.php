<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CareerHistory;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\DashboardAnalyticsService;
use App\Services\PrideVoucherService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnDepositCumulativeCommissionTest extends TestCase
{
    use DatabaseTransactions;

    private CommissionService $commissionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);
    }

    /**
     * @return array<int, array<int, float>>
     */
    private static function rdMatrixRates(): array
    {
        return [
            1 => [1 => 9.0, 2 => 2.0, 3 => 2.0, 4 => 1.0, 5 => 1.0, 6 => 0.5, 7 => 0.5, 8 => 0.5, 9 => 0.5, 10 => 0.5, 11 => 0.25, 12 => 0.25],
            2 => [1 => 4.0, 2 => 1.0, 3 => 1.0, 4 => 1.0, 5 => 1.0, 6 => 0.5, 7 => 0.5, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
        ];
    }

    public function test_example_a_rank_7_own_deposit_year_2_awards_cumulative_ranks_1_through_7(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Originating R7', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Monthly, 24, self::rdMatrixRates(), 'RD');

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-12-29');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        // Year 1: R1 Spot direct to agent (90.00), R2..R7 Regular Override to agent (70.00), R8..R12 Regular to Super Admin (20.00), Total 180.00
        $y1 = $commissions->where('payout_year', 1)->where('period', '2026-12');
        $directY1 = $y1->where('agent_id', $agentR7->id)->where('is_override', false)->sole();
        $selfOverrideY1 = $y1->where('agent_id', $agentR7->id)->where('is_override', true)->where('is_gap', false)->sole();
        $saY1 = $y1->where('agent_id', $env['superAdminAgent']->id)->sole();

        $this->assertSame(Commission::TYPE_SPOT, $directY1->commission_type);
        $this->assertSame(90.00, (float) $directY1->commission_amount);
        $this->assertSame(Commission::TYPE_REGULAR, $selfOverrideY1->commission_type);
        $this->assertSame(Commission::ALLOCATION_OVERRIDE, $selfOverrideY1->allocation_type);
        $this->assertTrue($selfOverrideY1->isSelfOverride());
        $this->assertSame(70.00, (float) $selfOverrideY1->commission_amount);
        $this->assertSame(7.0, (float) $selfOverrideY1->commission_rate);
        $this->assertSame(Commission::TYPE_REGULAR, $saY1->commission_type);
        $this->assertSame(20.00, (float) $saY1->commission_amount);
        $this->assertSame(160.00, $this->sumForAgent($y1, $agentR7));
        $this->assertSame(20.00, $this->sumForAgent($y1, $env['superAdminAgent']));
        $this->assertSame(180.00, $this->sumAll($y1));

        $y1OverrideAllocs = CommissionRankAllocation::where('commission_ledger_id', $selfOverrideY1->id)
            ->active()
            ->orderBy('original_rank_level')
            ->get();
        $this->assertSame([2, 3, 4, 5, 6, 7], $y1OverrideAllocs->pluck('original_rank_level')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([20.0, 20.0, 10.0, 10.0, 5.0, 5.0], $y1OverrideAllocs->pluck('allocated_amount')->map(fn ($v): float => (float) $v)->all());

        // Year 2: R1..R7 cumulative to agent (90.00), R8..R12 to Super Admin (12.50), Total 102.50
        $y2 = $commissions->where('payout_year', 2)->where('period', '2027-12');
        $directY2 = $y2->where('agent_id', $agentR7->id)->where('is_override', false)->sole();
        $saY2 = $y2->where('agent_id', $env['superAdminAgent']->id)->sole();

        $this->assertSame(90.00, (float) $directY2->commission_amount);
        $this->assertSame(9.0, (float) $directY2->commission_rate);
        $this->assertNull($directY2->rule_id);
        $this->assertSame(12.50, (float) $saY2->commission_amount);
        $this->assertSame(1.25, (float) $saY2->commission_rate);
        $this->assertSame(102.50, $this->sumAll($y2));

        $directAllocs = CommissionRankAllocation::where('commission_ledger_id', $directY2->id)
            ->active()
            ->orderBy('original_rank_level')
            ->get();
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $directAllocs->pluck('original_rank_level')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([40.0, 10.0, 10.0, 10.0, 10.0, 5.0, 5.0], $directAllocs->pluck('allocated_amount')->map(fn ($v): float => (float) $v)->all());

        $saAllocs = CommissionRankAllocation::where('commission_ledger_id', $saY2->id)
            ->active()
            ->orderBy('original_rank_level')
            ->get();
        $this->assertSame([8, 9, 10, 11, 12], $saAllocs->pluck('original_rank_level')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([2.5, 2.5, 2.5, 2.5, 2.5], $saAllocs->pluck('allocated_amount')->map(fn ($v): float => (float) $v)->all());

        // Never allow lower-rank components (R2..R6) inside Super Admin gap missing_ranks
        $saGapLevels = collect($saY2->missing_ranks ?? [])->pluck('rank_level')->map(fn ($v): int => (int) $v)->sort()->values()->all();
        $this->assertSame([8, 9, 10, 11], $saGapLevels);

        // Verify all 24 months exist without overflow or duplication
        $distinctPeriods = $commissions->pluck('period')->unique()->sort()->values()->all();
        $this->assertCount(24, $distinctPeriods);
        $this->assertSame('2027-02', $distinctPeriods[2]);
        $this->assertSame('2027-03', $distinctPeriods[3]);

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_example_b_rank_6_with_active_rank_7_upline_year_2_awards_cumulative_ranks_1_through_6(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $uplineR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Upline R7', $env['superAdminAgent']);
        $agentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Originating R6', $uplineR7);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Monthly, 24, self::rdMatrixRates(), 'RD');

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR6, 500.00, '2026-12-29');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        // Year 1: R1 Spot (45.00) + R2..R6 Regular Override (32.50) to R6, R7 Regular (2.50) to upline R7, R8..R12 Regular (10.00) to SA
        $y1 = $commissions->where('payout_year', 1)->where('period', '2026-12');
        $y1SelfOverride = $y1->where('agent_id', $agentR6->id)->where('is_override', true)->where('is_gap', false)->sole();
        $this->assertSame(Commission::TYPE_SPOT, $y1->where('agent_id', $agentR6->id)->where('is_override', false)->sole()->commission_type);
        $this->assertSame(Commission::TYPE_REGULAR, $y1SelfOverride->commission_type);
        $this->assertSame(32.50, (float) $y1SelfOverride->commission_amount);
        $this->assertSame(77.50, $this->sumForAgent($y1, $agentR6));
        $this->assertSame(Commission::TYPE_REGULAR, $y1->where('agent_id', $uplineR7->id)->sole()->commission_type);
        $this->assertSame(2.50, $this->sumForAgent($y1, $uplineR7));
        $this->assertSame(Commission::TYPE_REGULAR, $y1->where('agent_id', $env['superAdminAgent']->id)->sole()->commission_type);
        $this->assertSame(10.00, $this->sumForAgent($y1, $env['superAdminAgent']));
        $this->assertSame(90.00, $this->sumAll($y1));

        // Year 2 cumulative R1..R6 to R6, R7 to active R7 upline, R8..R12 to Super Admin
        $y2 = $commissions->where('payout_year', 2)->where('period', '2027-12');
        $directY2 = $y2->where('agent_id', $agentR6->id)->where('is_override', false)->sole();
        $uplineY2 = $y2->where('agent_id', $uplineR7->id)->sole();
        $saY2 = $y2->where('agent_id', $env['superAdminAgent']->id)->sole();

        $this->assertSame(42.50, (float) $directY2->commission_amount);
        $this->assertSame(8.5, (float) $directY2->commission_rate);
        $this->assertSame(2.50, (float) $uplineY2->commission_amount);
        $this->assertSame(6.25, (float) $saY2->commission_amount);
        $this->assertSame(51.25, $this->sumAll($y2));

        $directLevels = CommissionRankAllocation::where('commission_ledger_id', $directY2->id)
            ->active()
            ->orderBy('original_rank_level')
            ->pluck('original_rank_level')
            ->map(fn ($v): int => (int) $v)
            ->all();
        $this->assertSame([1, 2, 3, 4, 5, 6], $directLevels);

        $saGapLevels = collect($saY2->missing_ranks ?? [])->pluck('rank_level')->map(fn ($v): int => (int) $v)->sort()->values()->all();
        $this->assertSame([8, 9, 10, 11], $saGapLevels);

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function allRankLevelsProvider(): array
    {
        $cases = [];
        for ($lvl = 1; $lvl <= 12; $lvl++) {
            $cases["rank_{$lvl}"] = [$lvl];
        }

        return $cases;
    }

    #[DataProvider('allRankLevelsProvider')]
    public function test_every_rank_level_receives_exact_cumulative_sum_from_year_2_onwards(int $originatingLevel): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agent = $originatingLevel === 12
            ? $env['superAdminAgent']
            : $this->createAgent($env['branch'], $env['ranks'][$originatingLevel], "Agent R{$originatingLevel}", $env['superAdminAgent']);

        $rates = self::rdMatrixRates();
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, $rates, 'KSP_ALL');
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agent, 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $y1 = $commissions->where('payout_year', 1);
        $y2 = $commissions->where('payout_year', 2);

        // Year 1: direct bundle is R1 only
        $y1Direct = $y1->where('agent_id', $agent->id)->where('is_override', false)->sole();
        $this->assertSame(round($rates[1][1] * 10, 2), (float) $y1Direct->commission_amount);

        // Year 2: direct bundle is sum of R1..R(originatingLevel)
        $expectedDirectRate = 0.0;
        $expectedSaRate = 0.0;
        for ($l = 1; $l <= 12; $l++) {
            if ($l <= $originatingLevel) {
                $expectedDirectRate += $rates[2][$l];
            } else {
                $expectedSaRate += $rates[2][$l];
            }
        }

        $y2Direct = $y2->where('agent_id', $agent->id)->where('is_override', false)->sole();
        $this->assertSame(round($expectedDirectRate * 10, 2), (float) $y2Direct->commission_amount);
        $this->assertSame(round($expectedDirectRate, 3), (float) $y2Direct->commission_rate);

        $directLevels = CommissionRankAllocation::where('commission_ledger_id', $y2Direct->id)
            ->active()
            ->orderBy('original_rank_level')
            ->pluck('original_rank_level')
            ->map(fn ($v): int => (int) $v)
            ->all();
        $this->assertSame(range(1, $originatingLevel), $directLevels);

        if ($originatingLevel < 12) {
            $this->assertSame(round($expectedSaRate * 10, 2), $this->sumForAgent($y2, $env['superAdminAgent']));
        } else {
            $this->assertCount(1, $y2);
        }

        $this->assertSame(102.50, $this->sumAll($y2));
        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    /**
     * @return array<string, array{PaymentFrequency, PaymentFrequency, bool, string, int, float}>
     */
    public static function schemeVariationsProvider(): array
    {
        return [
            'RD monthly 36m' => [PaymentFrequency::Monthly, PaymentFrequency::Monthly, false, 'RD', 36, 1000.00],
            'RD partial 18m' => [PaymentFrequency::Monthly, PaymentFrequency::Monthly, false, 'RD', 18, 1000.00],
            'FD one-time yearly payout 48m' => [PaymentFrequency::OneTime, PaymentFrequency::Yearly, false, 'FD', 48, 10000.00],
            'FD rank table only 24m' => [PaymentFrequency::OneTime, PaymentFrequency::Yearly, true, 'FD', 24, 10000.00],
            'MIS quarterly payout 36m' => [PaymentFrequency::OneTime, PaymentFrequency::Quarterly, false, 'MIS', 36, 12000.00],
            'KSP yearly 60m' => [PaymentFrequency::Yearly, PaymentFrequency::Yearly, false, 'KSP', 60, 5000.00],
            'Future custom 7Y scheme' => [PaymentFrequency::Yearly, PaymentFrequency::Yearly, false, 'FUTURE_BOND', 84, 2000.00],
        ];
    }

    #[DataProvider('schemeVariationsProvider')]
    public function test_cumulative_rule_applies_dynamically_across_all_schemes_and_tenures(
        PaymentFrequency $payFreq,
        PaymentFrequency $payoutFreq,
        bool $rankTableOnly,
        string $schemeType,
        int $tenureMonths,
        float $amount
    ): void {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $uplineR8 = $this->createAgent($env['branch'], $env['ranks'][8], 'Upline R8', $env['superAdminAgent']);
        $agentR5 = $this->createAgent($env['branch'], $env['ranks'][5], 'Originating R5', $uplineR8);

        $years = (int) ceil($tenureMonths / 12);
        $yearRates = [];
        for ($yr = 1; $yr <= $years; $yr++) {
            $yearRates[$yr] = $yr === 1
                ? self::rdMatrixRates()[1]
                : self::rdMatrixRates()[2];
        }

        $scheme = $this->createMatrixScheme($payFreq, $tenureMonths, $yearRates, $schemeType, $payoutFreq, $rankTableOnly);
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR5, $amount, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $this->assertSame(range(1, $years), $commissions->pluck('payout_year')->unique()->sort()->values()->all());

        // Check Year 2 and final year
        foreach ([2, $years] as $yr) {
            $periodsInYear = $payFreq === PaymentFrequency::Monthly
                ? ($yr === $years && ($tenureMonths % 12) !== 0 ? ($tenureMonths % 12) : 12)
                : 1;
            $yrRows = $commissions->where('payout_year', $yr);
            $expectedPoolPerPeriod = round($amount * 10.25 / 100, 2);
            $expectedAgentPerPeriod = round($amount * 8.0 / 100, 2); // R1(4)+R2(1)+R3(1)+R4(1)+R5(1)
            $expectedUplinePerPeriod = round($amount * 0.75 / 100, 2); // vacant R6(0.5)+R7(0.5)? wait R6(0.5)+R7(0.5)+R8(0.25)=1.25%
            $expectedUplineGapAndOwn = round($amount * 1.25 / 100, 2);
            $expectedSaPerPeriod = round($amount * 1.0 / 100, 2); // R9..R12 = 0.25*4 = 1.0%

            $this->assertSame(round($expectedPoolPerPeriod * $periodsInYear, 2), $this->sumAll($yrRows), "{$schemeType} Y{$yr} total");
            $this->assertSame(round($expectedAgentPerPeriod * $periodsInYear, 2), $this->sumForAgent($yrRows, $agentR5), "{$schemeType} Y{$yr} agent");
            $this->assertSame(round($expectedUplineGapAndOwn * $periodsInYear, 2), $this->sumForAgent($yrRows, $uplineR8), "{$schemeType} Y{$yr} upline R8");
            $this->assertSame(round($expectedSaPerPeriod * $periodsInYear, 2), $this->sumForAgent($yrRows, $env['superAdminAgent']), "{$schemeType} Y{$yr} SA");
            unset($expectedUplinePerPeriod);
        }

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_ineligible_intermediate_ranks_and_inactive_upline_are_handled_without_fabricating_components(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $inactiveR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Inactive R6', $env['superAdminAgent']);
        $inactiveR6->update(['status' => Agent::STATUS_INACTIVE]);
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Originating R7', $inactiveR6);

        $rates = [
            1 => [1 => 9.0, 2 => 0.0, 3 => 2.0, 4 => 0.0, 5 => 1.0, 7 => 0.5, 12 => 1.0],
            2 => [1 => 4.0, 2 => 0.0, 3 => 1.0, 4 => 0.0, 5 => 1.0, 7 => 0.0, 8 => 0.5, 12 => 0.5],
        ];
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, $rates, 'SPARSE_RD');
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        // Even though R7 itself is 0% in Year 2, eligible ranks R1(4%)+R3(1%)+R5(1%) = 6% (₹60.00) must go to agent
        $y2 = $commissions->where('payout_year', 2);
        $directY2 = $y2->where('agent_id', $agentR7->id)->where('is_override', false)->sole();
        $this->assertSame(60.00, (float) $directY2->commission_amount);
        $this->assertSame(
            [1, 3, 5],
            CommissionRankAllocation::where('commission_ledger_id', $directY2->id)
                ->active()
                ->orderBy('original_rank_level')
                ->pluck('original_rank_level')
                ->map(fn ($v): int => (int) $v)
                ->all()
        );
        $this->assertSame(10.00, $this->sumForAgent($y2, $env['superAdminAgent']));
        $this->assertSame(0.00, $this->sumForAgent($y2, $inactiveR6));

        // Verify collection eligibility also recognizes eligible lower cumulative ranks when own rank is 0%
        $y2Col = DepositCollection::create([
            'collection_number' => 'COL_SPARSE_'.uniqid(),
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $agentR7->id,
            'branch_id' => $env['branch']->id,
            'installment_number' => 2,
            'due_date' => '2027-01-01',
            'collection_date' => '2027-01-01',
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);
        $rule = $this->commissionService->findApplicableRule($y2Col, 2);
        $this->assertNotNull($rule);
        $this->assertSame(6.0, (float) $rule->rate);

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_dd_collection_payment_and_standalone_pigmi_apply_cumulative_year_2_rates(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-29 10:00:00');
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'DD Agent R7', $env['superAdminAgent']);
        $ddScheme = $this->createMatrixScheme(PaymentFrequency::Daily, 24, self::rdMatrixRates(), 'DD');

        $deposit = $this->createOwnJoiningDeposit($env, $ddScheme, $agentR7, 1000.00, '2025-01-01');
        $colY2 = DepositCollection::create([
            'collection_number' => 'COL_DDY2_'.uniqid(),
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $agentR7->id,
            'branch_id' => $env['branch']->id,
            'installment_number' => 380,
            'due_date' => '2026-01-15',
            'collection_date' => '2026-12-29',
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);
        $payment = CollectionPayment::create([
            'receipt_number' => 'RCP_DDY2_'.uniqid(),
            'deposit_collection_id' => $colY2->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $agentR7->id,
            'branch_id' => $env['branch']->id,
            'amount' => 1000.00,
            'payment_date' => '2026-12-29',
            'payment_method' => 'CASH',
            'reference_number' => 'DDY2REF',
            'collected_by' => $env['admin']->id,
        ]);

        $paymentComms = $this->commissionService->processCollectionPaymentCommission($payment, $env['admin']);
        $this->assertSame(90.00, $this->sumForAgent($paymentComms, $agentR7));
        $this->assertSame(12.50, $this->sumForAgent($paymentComms, $env['superAdminAgent']));
        $this->assertSame(102.50, $this->sumAll($paymentComms));

        // Ensure idempotency on repeat payment commission processing
        $repeat = $this->commissionService->processCollectionPaymentCommission($payment, $env['admin']);
        $this->assertSame($paymentComms->pluck('id')->sort()->values()->all(), $repeat->pluck('id')->sort()->values()->all());

        // Standalone Pigmi account (normal customer collection uses single own rank)
        $pigmiCustomer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => 'individual',
            'name' => 'Pigmi Customer',
            'mobile' => (string) random_int(9400000000, 9499999999),
            'branch_id' => $env['branch']->id,
            'agent_id' => $agentR7->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $pigmiAccount = PigmiCustomerAccount::create([
            'pigmi_account_number' => 'PGM_'.uniqid(),
            'customer_id' => $pigmiCustomer->id,
            'branch_id' => $env['branch']->id,
            'assigned_agent_id' => $agentR7->id,
            'deposit_scheme_id' => $ddScheme->id,
            'daily_amount' => 1000.00,
            'tenure_years' => 2,
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
        ]);
        $pigmiCol = PigmiCollection::create([
            'collection_number' => 'PCOL_'.uniqid(),
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'customer_id' => $pigmiCustomer->id,
            'agent_id' => $agentR7->id,
            'branch_id' => $env['branch']->id,
            'amount' => 1000.00,
            'collection_date' => '2026-12-29',
            'payment_method' => 'CASH',
            'utr_number' => 'CASH-'.uniqid(),
            'status' => PigmiCollection::STATUS_VERIFIED,
            'verified_by' => $env['admin']->id,
            'verified_at' => now(),
        ]);
        $pigmiComms = $this->commissionService->generateForPigmiCollection($pigmiCol, $env['admin']);
        // Global rule: Year 2 pays cumulative R1–R7 (9% = ₹90.00) to R7, R8–R12 (1.25% = ₹12.50) to SA
        $this->assertSame(90.00, $this->sumForAgent($pigmiComms, $agentR7));
        $this->assertSame(12.50, $this->sumForAgent($pigmiComms, $env['superAdminAgent']));
        $this->assertSame(102.50, $this->sumAll($pigmiComms));

        $this->travelBack();
    }

    public function test_customer_deposit_and_second_own_deposit_follow_global_cumulative_rule(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Agent R7', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, self::rdMatrixRates(), 'RD_CUST');

        $joining = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-01-01');
        $secondOwn = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-02-01');
        $customerDep = $this->createCustomerDeposit($env, $scheme, $agentR7, 1000.00, '2026-02-01');

        $joinComms = $this->commissionService->calculateAndCreateForDeposit($joining, $env['admin']);
        $secondComms = $this->commissionService->calculateAndCreateForDeposit($secondOwn, $env['admin']);
        $custComms = $this->commissionService->calculateAndCreateForDeposit($customerDep, $env['admin']);

        $this->assertSame(90.00, $this->sumForAgent($joinComms->where('payout_year', 2), $agentR7));
        $this->assertSame(90.00, $this->sumForAgent($secondComms->where('payout_year', 2), $agentR7));
        $this->assertSame(90.00, $this->sumForAgent($custComms->where('payout_year', 2), $agentR7));
        $this->assertSame(12.50, $this->sumForAgent($custComms->where('payout_year', 2), $env['superAdminAgent']));
        $this->assertSame(160.00, $this->sumForAgent($custComms->where('payout_year', 1), $agentR7));
        $this->assertSame(20.00, $this->sumForAgent($custComms->where('payout_year', 1), $env['superAdminAgent']));
    }

    public function test_promotion_history_recalculation_and_reversal_preserve_cumulative_integrity(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agent = $this->createAgent($env['branch'], $env['ranks'][5], 'Promoted Agent', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, self::rdMatrixRates(), 'PROMO_CUM');

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agent, 1000.00, '2026-01-01');
        CareerHistory::create([
            'agent_id' => $agent->id,
            'previous_level_id' => $env['ranks'][5]->id,
            'new_level_id' => $env['ranks'][7]->id,
            'promotion_date' => '2026-06-01',
            'action' => CareerHistory::ACTION_PROMOTION,
            'remarks' => 'Later promotion',
            'approved_by' => $env['admin']->id,
        ]);
        $agent->update(['rank_id' => $env['ranks'][7]->id]);

        // Effective rank on 2026-01-01 is Rank 5 (cumulative R1..R5 = 8% = ₹80.00), NOT Rank 7 (9%)
        $initial = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $this->assertSame(80.00, $this->sumForAgent($initial->where('payout_year', 2), $agent));
        $this->assertSame(22.50, $this->sumForAgent($initial->where('payout_year', 2), $env['superAdminAgent']));

        // Recalculation reverses previous pending rows and rebuilds cleanly without duplicates
        $rebuilt = $this->commissionService->recalculateForDeposit($deposit, 'Rate refresh check', $env['admin']);
        $this->assertSame(80.00, $this->sumForAgent($rebuilt->where('payout_year', 2), $agent));
        $this->assertPoolAndUniquenessInvariant($deposit);

        // Reversal releases active_unique_key
        $reversed = $this->commissionService->cancelOrReverseForDeposit($deposit, 'Cancelled', $env['admin']);
        $this->assertNotEmpty($reversed);
        $this->assertSame(0, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
    }

    public function test_dashboard_analytics_does_not_overflow_february_into_march_on_month_end_dates(): void
    {
        $analytics = app(DashboardAnalyticsService::class);

        foreach (['2026-12-29 12:00:00', '2026-03-31 12:00:00', '2026-05-31 12:00:00'] as $testDate) {
            $this->travelTo($testDate);
            $series = $analytics->getMonthlyCashflowTrends(null, 12, null);
            $keys = array_column($series, 'key');

            $this->assertCount(12, $keys, "Expected 12 points on {$testDate}");
            $this->assertCount(12, array_unique($keys), "Duplicate month key detected on {$testDate}: ".implode(', ', $keys));
            $this->assertContains('2026-02', $keys, "Missing February 2026 on {$testDate}: ".implode(', ', $keys));
        }

        $this->travelBack();
    }

    public function test_audit_reconcile_reports_no_false_positives_and_fixes_legacy_missing_cumulative_ranks(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $uplineR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Upline R7', $env['superAdminAgent']);
        $agentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Agent R6', $uplineR7);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Monthly, 24, self::rdMatrixRates(), 'RD_AUD');

        // Healthy deposit must produce zero discrepancies
        $healthy = $this->createOwnJoiningDeposit($env, $scheme, $agentR6, 500.00, '2026-12-29');
        $this->commissionService->calculateAndCreateForDeposit($healthy, $env['admin']);

        $exitHealthy = Artisan::call('commission:audit-reconcile', [
            '--deposit' => $healthy->id,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitHealthy);
        $healthyReport = json_decode(Artisan::output(), true);
        $this->assertSame(0, (int) $healthyReport['summary']['deposits_with_discrepancies']);

        // Broken deposit (separate agent so it is their own joining deposit) simulating old bug (R1+R6 = 22.50, SA = 26.25 instead of 42.50 / 6.25)
        $brokenAgentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Broken Agent R6', $uplineR7);
        $broken = $this->createOwnJoiningDeposit($env, $scheme, $brokenAgentR6, 500.00, '2026-12-29');
        $brokenComms = $this->commissionService->calculateAndCreateForDeposit($broken, $env['admin']);
        $brokenY2Direct = $brokenComms->where('payout_year', 2)->where('period', '2027-12')->where('is_override', false)->sole();
        $brokenY2Sa = $brokenComms->where('payout_year', 2)->where('period', '2027-12')->where('agent_id', $env['superAdminAgent']->id)->sole();
        $brokenY2Direct->update(['commission_rate' => 4.5, 'rate' => 4.5, 'commission_amount' => 22.50, 'calculated_amount' => 22.50]);
        $brokenY2Sa->update(['commission_rate' => 5.25, 'rate' => 5.25, 'commission_amount' => 26.25, 'calculated_amount' => 26.25]);

        $exitDry = Artisan::call('commission:audit-reconcile', [
            '--deposit' => $broken->id,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitDry);
        $dryReport = json_decode(Artisan::output(), true);
        $this->assertTrue((bool) $dryReport['dry_run']);
        $this->assertSame(1, (int) $dryReport['summary']['deposits_with_discrepancies']);
        $finding = $dryReport['findings'][0];
        $this->assertContains('missing_cumulative_ranks', array_column($finding['issues'], 'category'));
        $this->assertNotEmpty($finding['beneficiary_differences'] ?? []);
        $this->assertSame(22.50, (float) $brokenY2Direct->fresh()->commission_amount);

        // Apply fixes PENDING deposit
        $exitApply = Artisan::call('commission:audit-reconcile', [
            '--deposit' => $broken->id,
            '--apply' => true,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitApply);
        $fixedDirect = Commission::where('deposit_id', $broken->id)
            ->where('payout_year', 2)
            ->where('period', '2027-12')
            ->where('is_override', false)
            ->where('status', Commission::STATUS_PENDING)
            ->sole();
        $this->assertSame(42.50, (float) $fixedDirect->commission_amount);

        // Approved/Payable/Paid deposit must never be modified automatically
        $lockedAgentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Locked Agent R6', $uplineR7);
        $locked = $this->createOwnJoiningDeposit($env, $scheme, $lockedAgentR6, 500.00, '2026-12-29');
        $lockedComms = $this->commissionService->calculateAndCreateForDeposit($locked, $env['admin']);
        $lockedY2Direct = $lockedComms->where('payout_year', 2)->where('period', '2027-12')->where('is_override', false)->sole();
        $lockedY2Direct->update(['status' => Commission::STATUS_APPROVED, 'commission_amount' => 22.50, 'calculated_amount' => 22.50]);

        Artisan::call('commission:audit-reconcile', [
            '--deposit' => $locked->id,
            '--apply' => true,
            '--json' => true,
        ]);
        $this->assertSame(Commission::STATUS_APPROVED, $lockedY2Direct->fresh()->status);
        $this->assertSame(22.50, (float) $lockedY2Direct->fresh()->commission_amount);
    }

    public function test_views_vouchers_reports_and_agent_api_expose_cumulative_rank_breakdown(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Agent R7 UI', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Monthly, 24, self::rdMatrixRates(), 'RD_UI');
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-12-29');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $y2Direct = $commissions->where('payout_year', 2)->where('period', '2027-12')->where('is_override', false)->sole();

        $this->assertStringContainsString('Ranks 1–7', $y2Direct->getOriginalRankDisplay());

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.show', $y2Direct))
            ->assertOk()
            ->assertSee('Cumulative')
            ->assertSee('Ranks 1–7')
            ->assertSee('90.00');

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Ranks 1–7')
            ->assertSee('90.00');

        $this->actingAs($env['admin'])
            ->get(route('admin.deposits.show', $deposit))
            ->assertOk()
            ->assertSee('Ranks 1–7')
            ->assertSee('90.00');

        $this->actingAs($env['admin'])
            ->get(route('admin.reports.commissions', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Ranks 1–7')
            ->assertSee('90.00');

        $voucher = app(PrideVoucherService::class)->forCommission($y2Direct);
        $this->assertSame(90.00, (float) $voucher['net_amount']);
        $this->assertStringContainsString('Ranks 1–7', (string) ($voucher['lines'][0]['narration'] ?? ''));

        $agentUser = User::factory()->create();
        $agentR7->update(['user_id' => $agentUser->id]);
        Sanctum::actingAs($agentUser);

        $apiRes = $this->getJson("/api/v1/agent/commissions/{$y2Direct->id}")->assertOk();
        $apiRes->assertJsonPath('commission_amount', 90);
        $apiRes->assertJsonPath('is_cumulative_direct', true);
        $apiRes->assertJsonPath('direct_components_summary', 'Ranks 1–7');
        $apiRes->assertJsonCount(7, 'direct_components');
        $apiRes->assertJsonPath('direct_components.0.rank_level', 1);
        $apiRes->assertJsonPath('direct_components.6.rank_level', 7);
    }

    public function test_audit_reconcile_excludes_closed_deposits_and_handles_second_own_deposit_flag_and_sub_annual_rounding(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Agent R6 Closed Check', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::OneTime, 24, self::rdMatrixRates(), 'FD_SLICE', PaymentFrequency::Monthly);

        // Prematurely closed deposit with reversed commissions must be excluded from audit & --apply
        $closedDeposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR6, 1000.00, '2026-01-01');
        $this->commissionService->calculateAndCreateForDeposit($closedDeposit, $env['admin']);
        $this->commissionService->cancelOrReverseForDeposit($closedDeposit, 'Premature closure', $env['admin']);
        $closedDeposit->update(['status' => Deposit::STATUS_CLOSED]);

        Artisan::call('commission:audit-reconcile', [
            '--deposit' => $closedDeposit->id,
            '--apply' => true,
            '--json' => true,
        ]);
        $closedReport = json_decode(Artisan::output(), true);
        $this->assertSame(0, (int) $closedReport['summary']['deposits_audited']);
        $this->assertSame(0, Commission::where('deposit_id', $closedDeposit->id)->where('status', '!=', Commission::STATUS_REJECTED)->count());

        // Second own deposit must report is_own_joining_deposit = false
        $secondOwn = $this->createOwnJoiningDeposit($env, $scheme, $agentR6, 1000.00, '2026-02-01');
        $secondComms = $this->commissionService->calculateAndCreateForDeposit($secondOwn, $env['admin']);
        $secondComms->first()->update(['commission_amount' => 1.00, 'calculated_amount' => 1.00]);

        Artisan::call('commission:audit-reconcile', [
            '--deposit' => $secondOwn->id,
            '--json' => true,
        ]);
        $secondReport = json_decode(Artisan::output(), true);
        $this->assertSame(1, (int) $secondReport['summary']['deposits_with_discrepancies']);
        $this->assertFalse((bool) $secondReport['findings'][0]['is_own_joining_deposit']);

        // Sub-annual monthly-sliced own joining deposit with odd component amounts must report zero discrepancies
        $freshAgentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Agent R7 Slice', $env['superAdminAgent']);
        $sliceDeposit = $this->createOwnJoiningDeposit($env, $scheme, $freshAgentR7, 1000.00, '2026-01-01');
        $this->commissionService->calculateAndCreateForDeposit($sliceDeposit, $env['admin']);

        Artisan::call('commission:audit-reconcile', [
            '--deposit' => $sliceDeposit->id,
            '--json' => true,
        ]);
        $sliceReport = json_decode(Artisan::output(), true);
        $this->assertSame(0, (int) $sliceReport['summary']['deposits_with_discrepancies']);
    }

    public function test_sync_fd_schemes_does_not_overwrite_own_joining_deposit_cumulative_commission(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR6 = $this->createAgent($env['branch'], $env['ranks'][6], 'Agent R6 FD Sync', $env['superAdminAgent']);

        $fd7 = DepositScheme::firstOrCreate(
            ['code' => 'FD7Y'],
            [
                'name' => 'FD 7 Year (84 Months)',
                'scheme_type' => 'FD',
                'tenure' => 7,
                'tenure_unit' => 'YEARS',
                'interest_rate' => 10.0,
                'total_commission_percentage' => 55.00,
                'status' => 'ACTIVE',
                'collection_frequency' => 'ONE_TIME',
                'payment_frequency' => 'one_time',
                'commission_payout_frequency' => 'one_time',
            ]
        );
        $fd2 = DepositScheme::firstOrCreate(
            ['code' => 'FD2Y'],
            [
                'name' => 'FD 2 Year (24 Months)',
                'scheme_type' => 'FD',
                'tenure' => 2,
                'tenure_unit' => 'YEARS',
                'interest_rate' => 8.0,
                'total_commission_percentage' => 0.00,
                'status' => 'ACTIVE',
                'collection_frequency' => 'ONE_TIME',
                'payment_frequency' => 'one_time',
                'commission_payout_frequency' => 'one_time',
            ]
        );

        foreach ([1, 2] as $yr) {
            foreach ([1, 2, 3, 4, 5, 6] as $lvl) {
                $rate = $yr === 1 ? ($lvl === 1 ? 6.0 : 1.0) : ($lvl === 1 ? 4.0 : 1.0);
                DepositSchemeRankCommission::updateOrCreate(
                    ['deposit_scheme_id' => $fd7->id, 'rank_id' => $env['ranks'][$lvl]->id, 'payout_year' => $yr],
                    ['commission_percentage' => $rate, 'is_eligible' => true]
                );
                DepositSchemeRankCommission::updateOrCreate(
                    ['deposit_scheme_id' => $fd2->id, 'rank_id' => $env['ranks'][$lvl]->id, 'payout_year' => $yr],
                    ['commission_percentage' => $rate, 'is_eligible' => true]
                );
            }
        }

        $deposit = $this->createOwnJoiningDeposit($env, $fd2, $agentR6, 1000.00, '2026-01-01');
        $deposit->update(['tenure' => 2, 'tenure_unit' => 'YEARS']);
        $comms = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $y2Direct = $comms->where('payout_year', 2)->where('is_override', false)->sole();
        $this->assertSame(90.00, (float) $y2Direct->commission_amount);

        Artisan::call('commission:sync-fd-schemes', [
            '--fix-deposits' => true,
            '--no-interaction' => true,
        ]);

        // Must preserve cumulative R1..R6 = 9% (₹90.00), NOT overwrite with single R6 = 1% (₹10.00)
        $this->assertSame(90.00, (float) $y2Direct->fresh()->commission_amount);
        $this->assertSame(9.0, (float) $y2Direct->fresh()->rate);
        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_year_1_self_regular_override_renders_in_views_and_voucher(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Agent R7 Y1 UI', $env['superAdminAgent']);
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, self::rdMatrixRates(), 'Y1_OV_UI');
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $y1Override = $commissions->where('payout_year', 1)->where('agent_id', $agentR7->id)->where('is_override', true)->sole();

        $this->assertTrue($y1Override->isSelfOverride());
        $this->assertSame('Regular Override', $y1Override->getAllocationTypeLabel());
        $this->assertStringContainsString('Ranks 2–7', $y1Override->getOriginalRankDisplay());

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.show', $y1Override))
            ->assertOk()
            ->assertSee('Regular Override Breakdown (Ranks 2–7)')
            ->assertSee('70.00');

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Override Ranks 2–7')
            ->assertSee('70.00');

        $voucher = app(PrideVoucherService::class)->forCommission($y1Override);
        $this->assertSame(70.00, (float) $voucher['net_amount']);
        $this->assertStringContainsString('Override Ranks 2–7', (string) ($voucher['lines'][0]['narration'] ?? ''));

        $agentUser = User::factory()->create();
        $agentR7->update(['user_id' => $agentUser->id]);
        Sanctum::actingAs($agentUser);

        $this->getJson("/api/v1/agent/commissions/{$y1Override->id}")
            ->assertOk()
            ->assertJsonPath('commission_type', Commission::TYPE_REGULAR)
            ->assertJsonPath('allocation_type', Commission::ALLOCATION_OVERRIDE)
            ->assertJsonPath('commission_amount', 70)
            ->assertJsonCount(6, 'rank_allocations');
    }

    public function test_two_component_cumulative_label_does_not_mislabel_intermediate_rank_as_own(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $agentR7 = $this->createAgent($env['branch'], $env['ranks'][7], 'Agent R7 Sparse UI', $env['superAdminAgent']);
        $rates = [
            1 => [1 => 9.0, 3 => 1.0, 12 => 1.0],
            2 => [1 => 4.0, 3 => 1.0, 12 => 1.0],
        ];
        $scheme = $this->createMatrixScheme(PaymentFrequency::Yearly, 24, $rates, 'SPARSE_UI');
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $agentR7, 1000.00, '2026-01-01');
        $comms = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $y2Direct = $comms->where('payout_year', 2)->where('is_override', false)->sole();

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Facilitator R1 (4.00%: ₹40.00) + R3 (1.00%: ₹10.00)')
            ->assertDontSee('Own R3');

        $this->actingAs($env['admin'])
            ->get(route('admin.reports.commissions', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Facilitator R1 (4.00%: ₹40.00) + R3 (1.00%: ₹10.00)')
            ->assertDontSee('Own R3');

        $this->assertSame(50.00, (float) $y2Direct->commission_amount);
    }

    /**
     * @return array{
     *     admin: User,
     *     superAdminAgent: Agent,
     *     branch: Branch,
     *     ranks: array<int, AgentRank>
     * }
     */
    private function bootstrapHierarchy(): array
    {
        $role = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $admin = User::factory()->create();
        $admin->roles()->attach($role->id);

        $branch = Branch::create([
            'code' => 'BR_CUM_'.uniqid(),
            'name' => 'Cumulative Test Branch '.uniqid(),
            'status' => 'active',
        ]);

        $ranks = [];
        for ($lvl = 1; $lvl <= 12; $lvl++) {
            $ranks[$lvl] = AgentRank::firstOrCreate(
                ['level' => $lvl],
                ['code' => $lvl === 1 ? 'FACILITATOR' : ($lvl === 12 ? 'DEPUTY_DIRECTOR' : "RANK_{$lvl}"), 'name' => $lvl === 1 ? 'Facilitator' : ($lvl === 12 ? 'Deputy Director' : "Rank {$lvl}")]
            );
        }

        $existingDd = Agent::getDeputyDirectorAgent();
        if ($existingDd && $existingDd->isActive()) {
            $superAdminAgent = $existingDd;
            $superAdminAgent->update(['rank_id' => $ranks[12]->id]);
        } else {
            $superAdminAgent = $this->createAgent($branch, $ranks[12], 'Super Admin Apex', null, $admin->id);
        }

        return compact('admin', 'superAdminAgent', 'branch', 'ranks');
    }

    private function createAgent(Branch $branch, AgentRank $rank, string $name, ?Agent $parent, ?int $userId = null): Agent
    {
        $code = 'CUM'.strtoupper(uniqid());

        return Agent::create([
            'user_id' => $userId,
            'name' => $name,
            'agent_id' => $code,
            'member_code' => $code,
            'email' => strtolower($code).'@example.com',
            'phone' => (string) random_int(9100000000, 9199999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'parent_agent_id' => $parent?->id,
            'joining_date' => '2023-01-01',
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    /**
     * @param  array<int, array<int, float>>  $yearRates
     */
    private function createMatrixScheme(
        PaymentFrequency $frequency,
        int $tenureMonths,
        array $yearRates,
        string $schemeType,
        ?PaymentFrequency $commissionPayoutFrequency = null,
        bool $rankTableOnly = false
    ): DepositScheme {
        $scheme = DepositScheme::create([
            'code' => $schemeType.'_'.uniqid(),
            'name' => "Scheme {$schemeType} ".uniqid(),
            'scheme_type' => $schemeType,
            'payment_frequency' => $frequency->value,
            'collection_frequency' => strtoupper($frequency->value),
            'commission_payout_frequency' => ($commissionPayoutFrequency ?? $frequency)->value,
            'tenure' => $tenureMonths,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'min_amount' => 100.00,
            'is_active' => true,
        ]);

        foreach ($yearRates as $year => $ranksMap) {
            foreach ($ranksMap as $level => $rate) {
                $rank = AgentRank::where('level', $level)->firstOrFail();

                if ($rankTableOnly) {
                    DepositSchemeRankCommission::create([
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rank->id,
                        'payout_year' => $year,
                        'commission_percentage' => $rate,
                        'is_eligible' => $rate > 0,
                    ]);

                    continue;
                }

                SchemeCommissionRule::create([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $rank->id,
                    'year_number' => $year,
                    'tenure_months' => $tenureMonths,
                    'spot_commission_rate' => $year === 1 ? $rate : 0.000,
                    'regular_commission_rate' => $year === 1 ? 0.000 : $rate,
                    'is_active' => $rate > 0,
                ]);
            }
        }

        return $scheme;
    }

    /**
     * @param  array<string, mixed>  $env
     */
    private function createOwnJoiningDeposit(array $env, DepositScheme $scheme, Agent $agent, float $amount, string $startDate): Deposit
    {
        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => 'individual',
            'name' => $agent->name,
            'mobile' => $agent->phone,
            'email' => $agent->email,
            'branch_id' => $env['branch']->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $start = Carbon::parse($startDate);
        $tenureMonths = (int) $scheme->tenure;

        return Deposit::create([
            'deposit_number' => 'CUM_OWN_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'self_agent_id' => $agent->id,
            'branch_id' => $env['branch']->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'collection_frequency' => $scheme->collection_frequency,
            'amount' => $amount,
            'start_date' => $start->toDateString(),
            'deposit_date' => $start->toDateString(),
            'tenure' => $tenureMonths,
            'tenure_unit' => 'MONTHS',
            'maturity_date' => Deposit::calculateMaturityDate($start, $tenureMonths, 'MONTHS')->toDateString(),
            'interest_rate' => 8.00,
            'status' => Deposit::STATUS_ACTIVE,
            'approved_at' => $start->copy(),
            'created_by' => $env['admin']->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $env
     */
    private function createCustomerDeposit(array $env, DepositScheme $scheme, Agent $agent, float $amount, string $startDate): Deposit
    {
        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => 'individual',
            'name' => 'Walk-in '.uniqid(),
            'mobile' => (string) random_int(9300000000, 9399999999),
            'branch_id' => $env['branch']->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $start = Carbon::parse($startDate);
        $tenureMonths = (int) $scheme->tenure;

        return Deposit::create([
            'deposit_number' => 'CUM_CUST_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'self_agent_id' => null,
            'branch_id' => $env['branch']->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'collection_frequency' => $scheme->collection_frequency,
            'amount' => $amount,
            'start_date' => $start->toDateString(),
            'deposit_date' => $start->toDateString(),
            'tenure' => $tenureMonths,
            'tenure_unit' => 'MONTHS',
            'maturity_date' => Deposit::calculateMaturityDate($start, $tenureMonths, 'MONTHS')->toDateString(),
            'interest_rate' => 8.00,
            'status' => Deposit::STATUS_ACTIVE,
            'approved_at' => $start->copy(),
            'created_by' => $env['admin']->id,
        ]);
    }

    /**
     * @param  Collection<int, Commission>  $rows
     */
    private function sumForAgent($rows, Agent $agent): float
    {
        return round((float) $rows->where('agent_id', $agent->id)->sum('commission_amount'), 2);
    }

    /**
     * @param  Collection<int, Commission>  $rows
     */
    private function sumAll($rows): float
    {
        return round((float) $rows->sum('commission_amount'), 2);
    }

    private function assertPoolAndUniquenessInvariant(Deposit $deposit): void
    {
        $activeAllocs = CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->get();
        $this->assertCount(
            $activeAllocs->count(),
            $activeAllocs->unique('active_unique_key'),
            'Duplicate active_unique_key detected in commission_rank_allocations'
        );

        $activeComms = Commission::where('deposit_id', $deposit->id)
            ->where('status', '!=', Commission::STATUS_REJECTED)
            ->get();
        $allocSum = round((float) $activeAllocs->sum('allocated_amount'), 2);
        $ledgerSum = round((float) $activeComms->sum('commission_amount'), 2);

        $this->assertSame($ledgerSum, $allocSum, 'Sum of active rank allocations must equal sum of commission ledger rows');
    }
}
