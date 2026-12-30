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
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\PrideVoucherService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CommissionGlobalOwnDepositRuleTest extends TestCase
{
    use DatabaseTransactions;

    private CommissionService $commissionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);
    }

    public function test_case_a_production_regression_own_deposit_year2_no_upline(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Monthly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 9.000, 3 => 1.000, 5 => 1.000, 12 => 7.500],
                2 => [1 => 4.000, 5 => 0.500, 8 => 2.250, 12 => 3.500],
            ],
            schemeType: 'RD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year1 = $commissions->where('payout_year', 1)->where('period', '2026-01');
        $y1Direct = $year1->where('agent_id', $env['agentNoUpline']->id)->where('is_override', false)->sole();
        $y1SelfOverride = $year1->where('agent_id', $env['agentNoUpline']->id)->where('is_override', true)->where('is_gap', false)->sole();
        $this->assertSame(Commission::TYPE_SPOT, $y1Direct->commission_type);
        $this->assertSame(90.00, (float) $y1Direct->commission_amount);
        $this->assertSame(Commission::TYPE_REGULAR, $y1SelfOverride->commission_type);
        $this->assertSame(20.00, (float) $y1SelfOverride->commission_amount);
        $this->assertSame(110.00, $this->sumForAgent($year1, $env['agentNoUpline']));
        $this->assertSame(75.00, $this->sumForAgent($year1, $env['superAdminAgent']));
        $this->assertSame(Commission::TYPE_REGULAR, $year1->where('agent_id', $env['superAdminAgent']->id)->sole()->commission_type);
        $this->assertSame(185.00, $this->sumAll($year1));

        $year2 = $commissions->where('payout_year', 2)->where('period', '2027-01');
        $directRow = $year2->where('agent_id', $env['agentNoUpline']->id)->where('is_override', false)->sole();

        $this->assertSame(45.00, (float) $directRow->commission_amount);
        $this->assertSame(4.50, (float) $directRow->commission_rate);
        $this->assertSame(57.50, $this->sumForAgent($year2, $env['superAdminAgent']));
        $this->assertSame(102.50, $this->sumAll($year2));

        $directAllocs = CommissionRankAllocation::where('commission_ledger_id', $directRow->id)
            ->active()
            ->orderBy('original_rank_level')
            ->get();
        $this->assertCount(2, $directAllocs);
        $this->assertSame([1, 5], $directAllocs->pluck('original_rank_level')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([40.00, 5.00], $directAllocs->pluck('allocated_amount')->map(fn ($v): float => (float) $v)->all());

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_case_b_production_regression_own_deposit_year2_with_upline(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Monthly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 9.000, 3 => 1.000, 6 => 1.000, 12 => 7.500],
                2 => [1 => 4.000, 3 => 0.500, 6 => 0.500, 9 => 2.000, 12 => 3.250],
            ],
            schemeType: 'RD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 500.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year2 = $commissions->where('payout_year', 2)->where('period', '2027-01');
        $directRow = $year2->where('agent_id', $env['agentWithUpline']->id)->where('is_override', false)->sole();

        $this->assertSame(22.50, (float) $directRow->commission_amount);
        $this->assertSame(2.50, $this->sumForAgent($year2, $env['upline']));
        $this->assertSame(26.25, $this->sumForAgent($year2, $env['superAdminAgent']));
        $this->assertSame(51.25, $this->sumAll($year2));

        $directAllocs = CommissionRankAllocation::where('commission_ledger_id', $directRow->id)
            ->active()
            ->orderBy('original_rank_level')
            ->get();
        $this->assertSame([20.00, 2.50], $directAllocs->pluck('allocated_amount')->map(fn ($v): float => (float) $v)->all());

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    /**
     * @return array<string, array{PaymentFrequency, ?PaymentFrequency, bool, string, int, float, array<int, array<int, float>>}>
     */
    public static function universalSchemeProvider(): array
    {
        return [
            'monthly recurring RD 3 years' => [
                PaymentFrequency::Monthly,
                PaymentFrequency::Monthly,
                false,
                'RD',
                36,
                1000.00,
                [
                    1 => [1 => 9.0, 3 => 1.0, 6 => 1.5, 12 => 2.0],
                    2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    3 => [1 => 3.0, 3 => 0.5, 6 => 0.25, 12 => 0.75],
                ],
            ],
            'one-time FD yearly payout 4 years' => [
                PaymentFrequency::OneTime,
                PaymentFrequency::Yearly,
                false,
                'FD',
                48,
                10000.00,
                [
                    1 => [1 => 6.0, 3 => 1.0, 6 => 0.5, 12 => 1.5],
                    2 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    3 => [1 => 2.5, 3 => 0.5, 6 => 0.25, 12 => 0.75],
                    4 => [1 => 2.0, 3 => 0.25, 6 => 0.25, 12 => 0.5],
                ],
            ],
            'one-time MIS quarterly payout 3 years' => [
                PaymentFrequency::OneTime,
                PaymentFrequency::Quarterly,
                true,
                'MIS',
                36,
                12000.00,
                [
                    1 => [1 => 4.0, 3 => 1.0, 6 => 0.5, 12 => 1.0],
                    2 => [1 => 2.0, 3 => 0.4, 6 => 0.4, 12 => 0.8],
                    3 => [1 => 1.6, 3 => 0.4, 6 => 0.2, 12 => 0.6],
                ],
            ],
            'one-time half-yearly payout 2 years' => [
                PaymentFrequency::OneTime,
                PaymentFrequency::HalfYearly,
                true,
                'CUSTOM_HY',
                24,
                10000.00,
                [
                    1 => [1 => 5.0, 3 => 1.0, 6 => 0.5, 12 => 1.0],
                    2 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                ],
            ],
            'yearly recurring KSP 5 years' => [
                PaymentFrequency::Yearly,
                PaymentFrequency::Yearly,
                false,
                'KSP',
                60,
                5000.00,
                [
                    1 => [1 => 8.0, 3 => 1.0, 6 => 1.0, 12 => 2.0],
                    2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    3 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 0.5],
                    4 => [1 => 2.5, 3 => 0.25, 6 => 0.25, 12 => 0.5],
                    5 => [1 => 2.0, 3 => 0.25, 6 => 0.25, 12 => 0.5],
                ],
            ],
            'synthetic future scheme 12-year tenure no cap' => [
                PaymentFrequency::Yearly,
                PaymentFrequency::Yearly,
                false,
                'FUTURE_BOND',
                144,
                1000.00,
                [
                    1 => [1 => 10.0, 3 => 1.0, 6 => 1.0, 12 => 1.0],
                    2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    3 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    4 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    5 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                    6 => [1 => 2.5, 3 => 0.5, 6 => 0.5, 12 => 0.5],
                    7 => [1 => 2.5, 3 => 0.5, 6 => 0.5, 12 => 0.5],
                    8 => [1 => 2.0, 3 => 0.5, 6 => 0.25, 12 => 0.5],
                    9 => [1 => 2.0, 3 => 0.5, 6 => 0.25, 12 => 0.5],
                    10 => [1 => 1.5, 3 => 0.25, 6 => 0.25, 12 => 0.5],
                    11 => [1 => 1.5, 3 => 0.25, 6 => 0.25, 12 => 0.5],
                    12 => [1 => 1.0, 3 => 0.25, 6 => 0.25, 12 => 0.25],
                ],
            ],
            'synthetic partial-year 18-month monthly scheme' => [
                PaymentFrequency::Monthly,
                PaymentFrequency::Monthly,
                false,
                'FUTURE_RD18',
                18,
                1000.00,
                [
                    1 => [1 => 6.0, 3 => 1.0, 6 => 0.5, 12 => 1.5],
                    2 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
                ],
            ],
        ];
    }

    /**
     * @param  array<int, array<int, float>>  $yearRates
     */
    #[DataProvider('universalSchemeProvider')]
    public function test_own_joining_deposit_across_deposit_types_frequencies_and_future_schemes(
        PaymentFrequency $paymentFrequency,
        ?PaymentFrequency $payoutFrequency,
        bool $rankTableOnly,
        string $schemeType,
        int $tenureMonths,
        float $amount,
        array $yearRates
    ): void {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: $paymentFrequency,
            tenureMonths: $tenureMonths,
            yearRates: $yearRates,
            schemeType: $schemeType,
            commissionPayoutFrequency: $payoutFrequency,
            rankTableOnly: $rankTableOnly
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], $amount, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $expectedYears = (int) ceil($tenureMonths / 12);
        $this->assertSame(range(1, $expectedYears), $commissions->pluck('payout_year')->unique()->sort()->values()->all());

        foreach ($yearRates as $year => $rates) {
            $periodsInYear = match ($paymentFrequency) {
                PaymentFrequency::Monthly => $year === $expectedYears && ($tenureMonths % 12) !== 0 ? ($tenureMonths % 12) : 12,
                default => 1,
            };

            $yearComms = $commissions->where('payout_year', $year);
            $expectedPoolPerPeriod = round($amount * array_sum($rates) / 100, 2);
            $expectedFac = round($amount * ($rates[1] ?? 0.0) / 100, 2);
            $expectedOwn = round($amount * ($rates[3] ?? 0.0) / 100, 2);
            $expectedUpline = round($amount * ($rates[6] ?? 0.0) / 100, 2);
            $expectedDirectPerPeriod = $year === 1 ? round($expectedFac + $expectedOwn, 2) : round($expectedFac + $expectedOwn, 2);

            $this->assertSame(
                round($expectedPoolPerPeriod * $periodsInYear, 2),
                $this->sumAll($yearComms),
                "Year {$year} total pool mismatch for {$schemeType}"
            );
            $this->assertSame(
                round($expectedDirectPerPeriod * $periodsInYear, 2),
                $this->sumForAgent($yearComms, $env['agentWithUpline']),
                "Year {$year} originating agent mismatch for {$schemeType}"
            );
            $this->assertSame(
                round($expectedUpline * $periodsInYear, 2),
                $this->sumForAgent($yearComms, $env['upline']),
                "Year {$year} upline mismatch for {$schemeType}"
            );

            $directRows = $yearComms->where('agent_id', $env['agentWithUpline']->id)->where('is_override', false);
            foreach ($directRows as $directRow) {
                $allocLevels = CommissionRankAllocation::where('commission_ledger_id', $directRow->id)
                    ->active()
                    ->orderBy('original_rank_level')
                    ->pluck('original_rank_level')
                    ->map(fn ($v): int => (int) $v)
                    ->all();
                $expectedLevels = $year === 1 ? [1] : [1, 3];
                $this->assertSame($expectedLevels, $allocLevels, "Year {$year} direct allocation levels mismatch for {$schemeType}");
                $this->assertSame($year === 1 ? Commission::TYPE_SPOT : Commission::TYPE_REGULAR, $directRow->commission_type);
            }

            if ($year === 1) {
                $selfOverrideRows = $yearComms->where('agent_id', $env['agentWithUpline']->id)->where('is_override', true)->where('is_gap', false);
                $this->assertNotEmpty($selfOverrideRows, "Year 1 self Regular Override missing for {$schemeType}");
                foreach ($selfOverrideRows as $selfOverrideRow) {
                    $this->assertSame(Commission::TYPE_REGULAR, $selfOverrideRow->commission_type);
                    $this->assertSame(Commission::ALLOCATION_OVERRIDE, $selfOverrideRow->allocation_type);
                    $ovLevels = CommissionRankAllocation::where('commission_ledger_id', $selfOverrideRow->id)
                        ->active()
                        ->orderBy('original_rank_level')
                        ->pluck('original_rank_level')
                        ->map(fn ($v): int => (int) $v)
                        ->all();
                    $this->assertSame([3], $ovLevels);
                }
                foreach ($yearComms->where('agent_id', '!=', $env['agentWithUpline']->id) as $otherRow) {
                    $this->assertSame(Commission::TYPE_REGULAR, $otherRow->commission_type);
                }
            }
        }

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_year_one_zero_facilitator_rate_does_not_fallback_to_own_rank(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 0.000, 3 => 3.000, 6 => 2.000, 12 => 1.000],
                2 => [1 => 4.000, 3 => 1.000, 6 => 0.500, 12 => 0.500],
            ],
            schemeType: 'ZERO_FAC'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year1 = $commissions->where('payout_year', 1);
        $this->assertSame(0, $year1->where('agent_id', $env['agentWithUpline']->id)->where('is_override', false)->count());
        $y1SelfOverride = $year1->where('agent_id', $env['agentWithUpline']->id)->where('is_override', true)->sole();
        $this->assertSame(Commission::TYPE_REGULAR, $y1SelfOverride->commission_type);
        $this->assertSame(30.00, (float) $y1SelfOverride->commission_amount);
        $this->assertSame(20.00, $this->sumForAgent($year1, $env['upline']));
        $this->assertSame(10.00, $this->sumForAgent($year1, $env['superAdminAgent']));

        $year2 = $commissions->where('payout_year', 2);
        $this->assertSame(50.00, $this->sumForAgent($year2, $env['agentWithUpline']));
        $this->assertSame(5.00, $this->sumForAgent($year2, $env['upline']));
        $this->assertSame(5.00, $this->sumForAgent($year2, $env['superAdminAgent']));

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_originating_facilitator_never_receives_duplicate_facilitator_share(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 36,
            yearRates: [
                1 => [1 => 9.0, 6 => 1.0, 12 => 2.0],
                2 => [1 => 4.0, 6 => 0.5, 12 => 1.5],
                3 => [1 => 3.5, 6 => 0.5, 12 => 1.0],
            ],
            schemeType: 'FAC_SELF'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['facilitatorAgent'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $this->assertSame(90.00, $this->sumForAgent($commissions->where('payout_year', 1), $env['facilitatorAgent']));
        $this->assertSame(40.00, $this->sumForAgent($commissions->where('payout_year', 2), $env['facilitatorAgent']));
        $this->assertSame(35.00, $this->sumForAgent($commissions->where('payout_year', 3), $env['facilitatorAgent']));

        foreach ($commissions->where('agent_id', $env['facilitatorAgent']->id) as $row) {
            $this->assertCount(1, CommissionRankAllocation::where('commission_ledger_id', $row->id)->active()->get());
        }

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_originating_super_admin_own_joining_deposit_allocates_exact_pool(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 9.0, 5 => 2.0, 12 => 3.0],
                2 => [1 => 4.0, 5 => 1.0, 12 => 2.0],
            ],
            schemeType: 'SA_SELF'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['superAdminAgent'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year1 = $commissions->where('payout_year', 1);
        $this->assertSame(140.00, $this->sumForAgent($year1, $env['superAdminAgent']));
        $year1Direct = $year1->where('is_override', false)->sole();
        $this->assertSame(90.00, (float) $year1Direct->commission_amount);

        $year2 = $commissions->where('payout_year', 2);
        $this->assertSame(70.00, $this->sumForAgent($year2, $env['superAdminAgent']));
        $year2Direct = $year2->where('is_override', false)->sole();
        $this->assertSame(70.00, (float) $year2Direct->commission_amount);
        $this->assertSame(
            [1, 5, 12],
            CommissionRankAllocation::where('commission_ledger_id', $year2Direct->id)
                ->active()
                ->orderBy('original_rank_level')
                ->pluck('original_rank_level')
                ->map(fn ($v): int => (int) $v)
                ->all()
        );

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_collection_payment_and_direct_collection_use_contractual_period_and_leap_year(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-29 10:00:00');
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Daily,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 8.0, 3 => 1.0, 6 => 1.0, 12 => 2.0],
                2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
            ],
            schemeType: 'DD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 100.00, '2024-01-01');

        $day366Collection = DepositCollection::create([
            'collection_number' => 'COL_L366_'.uniqid(),
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $env['agentWithUpline']->id,
            'branch_id' => $env['branch']->id,
            'installment_number' => 366,
            'due_date' => '2024-12-31',
            'collection_date' => '2026-12-29',
            'due_amount' => 100.00,
            'paid_amount' => 100.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $day366Payment = CollectionPayment::create([
            'receipt_number' => 'RCP_L366_'.uniqid(),
            'deposit_collection_id' => $day366Collection->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $env['agentWithUpline']->id,
            'branch_id' => $env['branch']->id,
            'amount' => 100.00,
            'payment_date' => '2026-12-29',
            'payment_method' => 'CASH',
            'reference_number' => 'RCP_L366',
            'collected_by' => $env['admin']->id,
        ]);

        $day366Comms = $this->commissionService->processCollectionPaymentCommission($day366Payment, $env['admin']);
        $this->assertSame(1, (int) $day366Comms->first()->payout_year);
        $this->assertSame('2024-12', $day366Comms->first()->period);
        $this->assertSame(8.00, (float) $day366Comms->where('agent_id', $env['agentWithUpline']->id)->where('commission_type', Commission::TYPE_SPOT)->sole()->commission_amount);
        $this->assertSame(1.00, (float) $day366Comms->where('agent_id', $env['agentWithUpline']->id)->where('commission_type', Commission::TYPE_REGULAR)->where('is_override', true)->sole()->commission_amount);
        $this->assertSame(9.00, $this->sumForAgent($day366Comms, $env['agentWithUpline']));

        $year2Collection = DepositCollection::create([
            'collection_number' => 'COL_Y2_'.uniqid(),
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $env['agentWithUpline']->id,
            'branch_id' => $env['branch']->id,
            'installment_number' => 380,
            'due_date' => '2025-01-14',
            'collection_date' => '2026-12-29',
            'due_amount' => 100.00,
            'paid_amount' => 100.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $year2Payment = CollectionPayment::create([
            'receipt_number' => 'RCP_Y2_'.uniqid(),
            'deposit_collection_id' => $year2Collection->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'agent_id' => $env['agentWithUpline']->id,
            'branch_id' => $env['branch']->id,
            'amount' => 100.00,
            'payment_date' => '2026-12-29',
            'payment_method' => 'CASH',
            'reference_number' => 'RCP_Y2',
            'collected_by' => $env['admin']->id,
        ]);

        $year2Comms = $this->commissionService->processCollectionPaymentCommission($year2Payment, $env['admin']);
        $this->assertSame(2, (int) $year2Comms->first()->payout_year);
        $this->assertSame('2025-01', $year2Comms->first()->period);
        $this->assertSame(4.50, $this->sumForAgent($year2Comms, $env['agentWithUpline']));
        $this->assertSame(0.50, $this->sumForAgent($year2Comms, $env['upline']));
        $this->assertSame(1.00, $this->sumForAgent($year2Comms, $env['superAdminAgent']));
        $this->assertSame(6.00, $this->sumAll($year2Comms));

        $this->travelBack();
    }

    public function test_month_three_february_does_not_overflow_to_march_on_day_29(): void
    {
        $this->travelTo('2026-12-29 12:00:00');
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Monthly,
            tenureMonths: 12,
            yearRates: [1 => [1 => 9.0, 12 => 1.0]],
            schemeType: 'RD'
        );
        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-12-01');

        $month3Comm = new Commission([
            'period' => '2027-02',
            'payout_year' => 1,
            'notes' => 'Spot installment',
            'payout_remarks' => '',
        ]);
        $month4Comm = new Commission([
            'period' => '2027-03',
            'payout_year' => 1,
            'notes' => 'Spot installment',
            'payout_remarks' => '',
        ]);

        $m3 = CommissionService::describeScheduleEntry($month3Comm, $deposit);
        $m4 = CommissionService::describeScheduleEntry($month4Comm, $deposit);

        $this->assertSame('Feb 2027', $m3['period_label']);
        $this->assertSame(3, $m3['month_number']);
        $this->assertSame('Mar 2027', $m4['period_label']);
        $this->assertSame(4, $m4['month_number']);

        $this->assertSame('2026-02-28', Deposit::calculateMaturityDate('2026-01-31', 1, 'MONTHS')->toDateString());
        $this->assertSame('2025-02-28', Deposit::calculateMaturityDate('2024-02-29', 1, 'YEARS')->toDateString());

        $this->travelBack();
    }

    public function test_non_monthly_recurring_scheme_does_not_duplicate_year_one_spot_overrides(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Quarterly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 6.0, 3 => 1.0, 6 => 1.0, 12 => 2.0],
                2 => [1 => 3.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
            ],
            schemeType: 'QRD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2025-03-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $uplineYear1 = $commissions
            ->where('agent_id', $env['upline']->id)
            ->where('payout_year', 1)
            ->where('commission_type', Commission::TYPE_REGULAR);
        $this->assertCount(1, $uplineYear1);
        $this->assertSame('2025-03', $uplineYear1->first()->period);

        $saYear1 = $commissions
            ->where('agent_id', $env['superAdminAgent']->id)
            ->where('payout_year', 1)
            ->where('commission_type', Commission::TYPE_REGULAR);
        $this->assertCount(1, $saYear1);
        $this->assertSame('2025-03', $saYear1->first()->period);

        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_start_date_change_recalculates_pending_and_preserves_paid_commissions(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 6.0, 3 => 1.0, 12 => 2.0],
                2 => [1 => 3.0, 3 => 0.5, 12 => 1.0],
            ],
            schemeType: 'FD_UPD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-01-01');
        $deposit->update(['status' => Deposit::STATUS_PENDING_APPROVAL]);
        $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $paidRow = Commission::where('deposit_id', $deposit->id)->where('payout_year', 1)->where('is_override', false)->firstOrFail();
        $paidRow->update(['status' => Commission::STATUS_PAID, 'paid_at' => now()]);

        $this->actingAs($env['admin'])
            ->put(route('admin.deposits.update', $deposit), [
                'deposit_scheme_id' => $scheme->id,
                'amount' => 1000.00,
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'start_date' => '2026-05-01',
                'agent_id' => $env['agentNoUpline']->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(Commission::STATUS_PAID, $paidRow->fresh()->status);
        $year2Direct = Commission::where('deposit_id', $deposit->id)
            ->where('payout_year', 2)
            ->where('is_override', false)
            ->where('status', Commission::STATUS_PENDING)
            ->sole();
        $this->assertSame('2027-05', $year2Direct->period);
        // Cumulative eligible ranks R1 (3.0%) + R3 (0.5%) through Rank 5 = 35.00
        $this->assertSame(35.00, (float) $year2Direct->commission_amount);
    }

    public function test_repeated_activation_is_idempotent_and_respects_rank_promotion_history(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 6.0, 3 => 1.0, 6 => 2.0, 12 => 1.0],
                2 => [1 => 4.0, 3 => 0.5, 6 => 1.5, 12 => 1.0],
            ],
            schemeType: 'PROMO'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-01-01');
        CareerHistory::create([
            'agent_id' => $env['agentNoUpline']->id,
            'previous_level_id' => $env['ranks'][5]->id,
            'new_level_id' => $env['ranks'][6]->id,
            'promotion_date' => '2026-06-01',
            'action' => CareerHistory::ACTION_PROMOTION,
            'remarks' => 'Mid-year promotion',
            'approved_by' => $env['admin']->id,
        ]);
        $env['agentNoUpline']->update(['rank_id' => $env['ranks'][6]->id]);

        $firstRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $secondRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $this->assertSame($firstRun->pluck('id')->sort()->values()->all(), $secondRun->pluck('id')->sort()->values()->all());

        // Deposit dated 2026-01-01 must use effective rank at 2026-01-01 (Level 5 => cumulative R1 4.0% + R3 0.5% = 45.00), not post-dated Level 6 (+1.5%)
        $year2Direct = $firstRun->where('payout_year', 2)->where('is_override', false)->sole();
        $this->assertSame(45.00, (float) $year2Direct->commission_amount);
        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_inactive_intermediate_upline_and_vacant_ranks_roll_up_cleanly(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $env['upline']->update(['status' => Agent::STATUS_INACTIVE]);

        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 8.0, 3 => 1.0, 6 => 1.0, 12 => 2.0],
                2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
            ],
            schemeType: 'VACANT'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year2 = $commissions->where('payout_year', 2);
        $this->assertSame(45.00, $this->sumForAgent($year2, $env['agentWithUpline']));
        $this->assertSame(0.00, $this->sumForAgent($year2, $env['upline']));
        $this->assertSame(15.00, $this->sumForAgent($year2, $env['superAdminAgent']));
        $this->assertPoolAndUniquenessInvariant($deposit);
    }

    public function test_customer_deposit_and_later_own_deposit_follow_global_rule(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 8.0, 3 => 1.0, 6 => 1.0, 12 => 2.0],
                2 => [1 => 4.0, 3 => 0.5, 6 => 0.5, 12 => 1.0],
            ],
            schemeType: 'CUST'
        );

        $joining = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-01-01');
        $secondOwn = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-02-01');
        $customerDep = $this->createCustomerDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-02-01');

        $joinComms = $this->commissionService->calculateAndCreateForDeposit($joining, $env['admin']);
        $secondComms = $this->commissionService->calculateAndCreateForDeposit($secondOwn, $env['admin']);
        $custComms = $this->commissionService->calculateAndCreateForDeposit($customerDep, $env['admin']);

        $this->assertSame(90.00, $this->sumForAgent($secondComms->where('payout_year', 1), $env['agentWithUpline']));
        $this->assertSame(90.00, $this->sumForAgent($custComms->where('payout_year', 1), $env['agentWithUpline']));
        $this->assertSame(80.00, (float) $custComms->where('payout_year', 1)->where('agent_id', $env['agentWithUpline']->id)->where('commission_type', Commission::TYPE_SPOT)->sole()->commission_amount);
        $this->assertSame(10.00, (float) $custComms->where('payout_year', 1)->where('agent_id', $env['agentWithUpline']->id)->where('commission_type', Commission::TYPE_REGULAR)->where('is_override', true)->sole()->commission_amount);
        $this->assertSame(45.00, $this->sumForAgent($joinComms->where('payout_year', 2), $env['agentWithUpline']));
        $this->assertSame(45.00, $this->sumForAgent($secondComms->where('payout_year', 2), $env['agentWithUpline']));
        $this->assertSame(45.00, $this->sumForAgent($custComms->where('payout_year', 2), $env['agentWithUpline']));
    }

    public function test_later_year_with_only_facilitator_rate_awards_only_facilitator_and_zero_gap(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 8.0, 3 => 1.0, 12 => 2.0],
                2 => [1 => 5.0],
            ],
            schemeType: 'FAC_ONLY_Y2'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);

        $year2 = $commissions->where('payout_year', 2);
        $this->assertCount(1, $year2);
        $this->assertSame(50.00, $this->sumForAgent($year2, $env['agentWithUpline']));
        $this->assertSame(0.00, $this->sumForAgent($year2, $env['superAdminAgent']));
    }

    public function test_audit_reconcile_command_dry_run_default_and_apply_preserves_approved_payable_paid(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Yearly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 9.0, 5 => 1.0, 12 => 2.0],
                2 => [1 => 4.0, 5 => 0.5, 12 => 5.75],
            ],
            schemeType: 'AUDIT'
        );

        $pendingDep = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-01-01');
        $paidDep = $this->createOwnJoiningDeposit($env, $scheme, $env['agentWithUpline'], 1000.00, '2026-01-01');

        $pendingComms = $this->commissionService->calculateAndCreateForDeposit($pendingDep, $env['admin']);
        $paidComms = $this->commissionService->calculateAndCreateForDeposit($paidDep, $env['admin']);

        // Simulate legacy bug on PENDING Year 2 direct row (missing Facilitator 40.00)
        $pendingY2Direct = $pendingComms->where('payout_year', 2)->where('is_override', false)->sole();
        $pendingY2Direct->update(['commission_rate' => 0.50, 'rate' => 0.50, 'commission_amount' => 5.00, 'calculated_amount' => 5.00]);

        $paidY2Direct = $paidComms->where('payout_year', 2)->where('is_override', false)->sole();
        $paidY2Direct->update([
            'status' => Commission::STATUS_PAID,
            'commission_rate' => 0.50,
            'rate' => 0.50,
            'commission_amount' => 5.00,
            'calculated_amount' => 5.00,
        ]);

        // Dry run must NOT alter any rows
        $exitDry = Artisan::call('commission:audit-reconcile', [
            '--scheme' => $scheme->id,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitDry);
        $dryReport = json_decode(Artisan::output(), true);
        $this->assertTrue((bool) ($dryReport['dry_run'] ?? false));
        $this->assertGreaterThanOrEqual(2, (int) ($dryReport['summary']['deposits_with_discrepancies'] ?? 0));
        $this->assertSame(5.00, (float) $pendingY2Direct->fresh()->commission_amount);

        // Apply mode must fix ONLY pending deposit and preserve PAID deposit
        $exitApply = Artisan::call('commission:audit-reconcile', [
            '--deposit' => $pendingDep->id,
            '--apply' => true,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitApply);
        $newPendingY2Direct = Commission::where('deposit_id', $pendingDep->id)
            ->where('payout_year', 2)
            ->where('is_override', false)
            ->where('status', Commission::STATUS_PENDING)
            ->sole();
        $this->assertSame(45.00, (float) $newPendingY2Direct->commission_amount);

        $exitApplyPaid = Artisan::call('commission:audit-reconcile', [
            '--deposit' => $paidDep->id,
            '--apply' => true,
            '--json' => true,
        ]);
        $this->assertSame(0, $exitApplyPaid);
        $this->assertSame(Commission::STATUS_PAID, $paidY2Direct->fresh()->status);
        $this->assertSame(5.00, (float) $paidY2Direct->fresh()->commission_amount);
    }

    public function test_admin_views_reports_voucher_and_agent_api_show_dual_direct_components(): void
    {
        Mail::fake();
        $env = $this->bootstrapHierarchy();
        $scheme = $this->createMatrixScheme(
            frequency: PaymentFrequency::Monthly,
            tenureMonths: 24,
            yearRates: [
                1 => [1 => 9.0, 5 => 1.0, 12 => 7.5],
                2 => [1 => 4.0, 5 => 0.5, 12 => 5.75],
            ],
            schemeType: 'UI_RD'
        );

        $deposit = $this->createOwnJoiningDeposit($env, $scheme, $env['agentNoUpline'], 1000.00, '2026-01-01');
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $env['admin']);
        $year2Direct = $commissions->where('payout_year', 2)->where('period', '2027-01')->where('is_override', false)->sole();

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]))
            ->assertOk()
            ->assertSee('Facilitator')
            ->assertSee('45.00');

        $this->actingAs($env['admin'])
            ->get(route('admin.commissions.show', $year2Direct))
            ->assertOk()
            ->assertSee('40.00')
            ->assertSee('5.00');

        $voucher = app(PrideVoucherService::class)->forCommission($year2Direct);
        $this->assertSame(45.00, (float) $voucher['net_amount']);
        $this->assertStringContainsString('Facilitator', (string) ($voucher['lines'][0]['narration'] ?? ''));

        $agentUser = User::factory()->create();
        $env['agentNoUpline']->update(['user_id' => $agentUser->id]);
        Sanctum::actingAs($agentUser);

        $apiRes = $this->getJson("/api/v1/agent/commissions/{$year2Direct->id}")->assertOk();
        $apiRes->assertJsonPath('commission_amount', 45);
        $apiRes->assertJsonCount(2, 'direct_components');
        $apiRes->assertJsonPath('direct_components.0.allocated_amount', 40);
        $apiRes->assertJsonPath('direct_components.1.allocated_amount', 5);
    }

    /**
     * @return array{
     *     admin: User,
     *     superAdminAgent: Agent,
     *     branch: Branch,
     *     ranks: array<int, AgentRank>,
     *     facilitatorAgent: Agent,
     *     agentNoUpline: Agent,
     *     upline: Agent,
     *     agentWithUpline: Agent
     * }
     */
    private function bootstrapHierarchy(): array
    {
        $role = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $admin = User::factory()->create();
        $admin->roles()->attach($role->id);

        $branch = Branch::create([
            'code' => 'BR_GLB_'.uniqid(),
            'name' => 'Global Rule Branch '.uniqid(),
            'status' => 'active',
        ]);

        $ranks = [];
        for ($lvl = 1; $lvl <= 12; $lvl++) {
            $ranks[$lvl] = AgentRank::firstOrCreate(
                ['level' => $lvl],
                ['code' => $lvl === 1 ? 'FACILITATOR' : ($lvl === 12 ? 'DEPUTY_DIRECTOR' : "RANK_{$lvl}"), 'name' => $lvl === 1 ? 'Facilitator' : ($lvl === 12 ? 'Deputy Director' : "Rank {$lvl}")]
            );
        }

        // Reuse any active global Deputy Director agent if present so Agent::getDeputyDirectorAgent() matches
        $existingDd = Agent::getDeputyDirectorAgent();
        if ($existingDd && $existingDd->isActive()) {
            $superAdminAgent = $existingDd;
            $superAdminAgent->update(['rank_id' => $ranks[12]->id]);
        } else {
            $superAdminAgent = $this->createAgent($branch, $ranks[12], 'Super Admin Apex', null, $admin->id);
        }

        $facilitatorAgent = $this->createAgent($branch, $ranks[1], 'Facilitator Originator', null);
        $agentNoUpline = $this->createAgent($branch, $ranks[5], 'Direct No Upline', null);
        $upline = $this->createAgent($branch, $ranks[6], 'Active Higher Upline', null);
        $agentWithUpline = $this->createAgent($branch, $ranks[3], 'Direct With Upline', $upline);

        return compact('admin', 'superAdminAgent', 'branch', 'ranks', 'facilitatorAgent', 'agentNoUpline', 'upline', 'agentWithUpline');
    }

    private function createAgent(Branch $branch, AgentRank $rank, string $name, ?Agent $parent, ?int $userId = null): Agent
    {
        $code = 'GLB'.strtoupper(uniqid());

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
            'deposit_number' => 'GLB_OWN_'.uniqid(),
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
            'name' => 'Walk-in Customer '.uniqid(),
            'mobile' => (string) random_int(9300000000, 9399999999),
            'branch_id' => $env['branch']->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $start = Carbon::parse($startDate);
        $tenureMonths = (int) $scheme->tenure;

        return Deposit::create([
            'deposit_number' => 'GLB_CUST_'.uniqid(),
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
