<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Database\Seeders\AgentRankSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RdBenefitRatesAlignmentTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Arrange RD1Y–RD7Y schemes with stale rates, then execute the alignment migration.
     */
    private function runRdAlignmentMigration(): void
    {
        if (AgentRank::count() < 12) {
            (new AgentRankSeeder)->run();
        }

        $ranks = AgentRank::orderBy('level')->get();

        for ($tenureYears = 1; $tenureYears <= 7; $tenureYears++) {
            $scheme = DepositScheme::updateOrCreate(
                ['code' => "RD{$tenureYears}Y"],
                [
                    'name' => "RD {$tenureYears} Year",
                    'scheme_type' => DepositScheme::TYPE_RD,
                    'min_amount' => 500.00,
                    'tenure' => $tenureYears,
                    'tenure_unit' => DepositScheme::TENURE_YEARS,
                    'interest_rate' => 7.50,
                    'collection_frequency' => DepositScheme::FREQ_MONTHLY,
                    'payment_frequency' => PaymentFrequency::Monthly->value,
                    'commission_payout_frequency' => PaymentFrequency::Monthly->value,
                    'total_commission_percentage' => 99.99,
                    'status' => DepositScheme::STATUS_ACTIVE,
                ]
            );

            $rank1 = $ranks->firstWhere('level', 1);
            if ($rank1) {
                DepositSchemeRankCommission::updateOrCreate(
                    [
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rank1->id,
                        'payout_year' => 1,
                    ],
                    ['commission_percentage' => 12.00, 'is_eligible' => true]
                );
                SchemeCommissionRule::updateOrCreate(
                    [
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rank1->id,
                        'year_number' => 1,
                    ],
                    [
                        'tenure_months' => $tenureYears * 12,
                        'spot_commission_rate' => 12.000,
                        'regular_commission_rate' => 0.000,
                        'is_active' => true,
                    ]
                );
            }

            if ($tenureYears === 7) {
                foreach ($ranks->where('level', '>=', 2) as $uplineRank) {
                    DepositSchemeRankCommission::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $uplineRank->id,
                            'payout_year' => 7,
                        ],
                        ['commission_percentage' => 0.50, 'is_eligible' => true]
                    );
                    SchemeCommissionRule::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $uplineRank->id,
                            'year_number' => 7,
                        ],
                        [
                            'tenure_months' => 84,
                            'spot_commission_rate' => 0.000,
                            'regular_commission_rate' => 0.500,
                            'is_active' => true,
                        ]
                    );
                }
            }
        }

        $migration = require database_path('migrations/2026_12_21_044946_update_rd_schemes_to_official_benefit_rates.php');
        $migration->up();
    }

    /**
     * Create a test hierarchy consisting of an active Level 1 agent reporting directly to Super Admin (Level 12).
     *
     * @return array{runner: User, ddAgent: Agent, fa: Agent, customer: Customer}
     */
    private function arrangeLevel1UnderSuperAdmin(string $tag): array
    {
        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $branch = Branch::firstOrCreate(['code' => "BR_{$tag}"], ['name' => "{$tag} Test Branch", 'status' => 'active']);

        $r1 = AgentRank::where('level', 1)->firstOrFail();
        $r12 = AgentRank::where('level', 12)->firstOrFail();

        $ddAgent = Agent::getDeputyDirectorAgent();
        if (! $ddAgent || ! $ddAgent->isActive()) {
            $ddUser = User::create([
                'name' => "{$tag} Super Admin",
                'email' => "sa_{$tag}_".uniqid().'@multicred.com',
                'password' => bcrypt('password'),
                'branch_id' => $branch->id,
            ]);
            $ddUser->roles()->attach($saRole->id);
            $ddAgent = Agent::create([
                'user_id' => $ddUser->id,
                'branch_id' => $branch->id,
                'rank_id' => $r12->id,
                'agent_id' => "DD_{$tag}_".rand(100, 999),
                'member_code' => "DD_{$tag}_".rand(100, 999),
                'name' => "{$tag} Super Admin",
                'email' => $ddUser->email,
                'phone' => '98'.rand(10000000, 99999999),
                'joining_date' => now()->toDateString(),
                'status' => 'active',
                'is_active' => true,
            ]);
        }

        $runner = $ddAgent->user ?? User::create([
            'name' => "{$tag} Runner",
            'email' => "run_{$tag}_".uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $runner->roles()->syncWithoutDetaching([$saRole->id]);

        $faUser = User::create([
            'name' => "{$tag} FA Agent",
            'email' => "fa_{$tag}_".uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $faUser->roles()->attach($agentRole->id);
        $fa = Agent::create([
            'user_id' => $faUser->id,
            'branch_id' => $branch->id,
            'rank_id' => $r1->id,
            'parent_agent_id' => $ddAgent->id,
            'agent_id' => "FA_{$tag}_".rand(100, 999),
            'member_code' => "FA_{$tag}_".rand(100, 999),
            'name' => "{$tag} FA Agent",
            'email' => $faUser->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $custUser = User::create([
            'name' => "{$tag} Customer",
            'email' => "cust_{$tag}_".uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $customer = Customer::create([
            'user_id' => $custUser->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'customer_number' => "CUST_{$tag}_".rand(1000, 9999),
            'name' => "{$tag} Customer",
            'mobile_no' => '96'.rand(10000000, 99999999),
            'status' => Customer::STATUS_ACTIVE,
        ]);

        return [
            'runner' => $runner,
            'ddAgent' => $ddAgent,
            'fa' => $fa,
            'customer' => $customer,
        ];
    }

    public function test_rd_schemes_match_official_workbook_commission_rates_and_eligibility(): void
    {
        $this->runRdAlignmentMigration();

        $expectedTotals = [
            'RD1Y' => 16.25,
            'RD2Y' => 28.25,
            'RD3Y' => 39.50,
            'RD4Y' => 56.00,
            'RD5Y' => 75.00,
            'RD6Y' => 83.50,
            'RD7Y' => 87.50,
        ];

        $expectedMatrices = [
            'RD1Y' => [
                1 => [1 => 8.00, 2 => 2.00, 3 => 2.00, 4 => 1.00, 5 => 1.00, 6 => 0.50, 7 => 0.50, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD2Y' => [
                1 => [1 => 9.00, 2 => 2.00, 3 => 2.00, 4 => 1.00, 5 => 1.00, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.25, 12 => 0.25],
                2 => [1 => 4.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 1.00, 6 => 0.50, 7 => 0.50, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD3Y' => [
                1 => [1 => 9.00, 2 => 2.00, 3 => 2.00, 4 => 1.00, 5 => 1.00, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                2 => [1 => 4.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                3 => [1 => 4.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD4Y' => [
                1 => [1 => 10.00, 2 => 2.00, 3 => 2.00, 4 => 1.00, 5 => 1.00, 6 => 1.00, 7 => 1.00, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                2 => [1 => 4.00, 2 => 2.00, 3 => 2.00, 4 => 1.00, 5 => 1.00, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                3 => [1 => 4.00, 2 => 2.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                4 => [1 => 4.00, 2 => 2.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD5Y' => [
                1 => [1 => 12.00, 2 => 5.00, 3 => 3.00, 4 => 2.00, 5 => 2.00, 6 => 1.00, 7 => 1.00, 8 => 1.00, 9 => 1.00, 10 => 1.00, 11 => 0.50, 12 => 0.50],
                2 => [1 => 6.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                3 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                4 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                5 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD6Y' => [
                1 => [1 => 12.00, 2 => 5.00, 3 => 3.00, 4 => 2.00, 5 => 2.00, 6 => 1.00, 7 => 1.00, 8 => 1.00, 9 => 1.00, 10 => 1.00, 11 => 0.50, 12 => 0.50],
                2 => [1 => 6.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                3 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                4 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                5 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                6 => [1 => 5.00, 2 => 0.50, 3 => 0.50, 4 => 0.50, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
            ],
            'RD7Y' => [
                1 => [1 => 12.00, 2 => 5.00, 3 => 3.00, 4 => 2.00, 5 => 2.00, 6 => 1.00, 7 => 1.00, 8 => 1.00, 9 => 1.00, 10 => 1.00, 11 => 0.50, 12 => 0.50],
                2 => [1 => 6.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                3 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.50, 6 => 0.50, 7 => 0.50, 8 => 0.50, 9 => 0.50, 10 => 0.50, 11 => 0.50, 12 => 0.50],
                4 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                5 => [1 => 5.00, 2 => 1.00, 3 => 1.00, 4 => 1.00, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                6 => [1 => 5.00, 2 => 0.50, 3 => 0.50, 4 => 0.50, 5 => 0.25, 6 => 0.25, 7 => 0.25, 8 => 0.25, 9 => 0.25, 10 => 0.25, 11 => 0.25, 12 => 0.25],
                7 => [1 => 4.00, 2 => 0.00, 3 => 0.00, 4 => 0.00, 5 => 0.00, 6 => 0.00, 7 => 0.00, 8 => 0.00, 9 => 0.00, 10 => 0.00, 11 => 0.00, 12 => 0.00],
            ],
        ];

        $ranksByLevel = AgentRank::orderBy('level')->get()->keyBy('level');
        $this->assertCount(12, $ranksByLevel);

        foreach ($expectedMatrices as $code => $years) {
            $scheme = DepositScheme::where('code', $code)->first();
            $this->assertNotNull($scheme, "Missing RD scheme {$code}");
            $this->assertSame($expectedTotals[$code], (float) $scheme->total_commission_percentage, "Unexpected total for {$code}");
            $this->assertSame(PaymentFrequency::Monthly, $scheme->getPaymentFrequency());
            $this->assertSame(PaymentFrequency::Monthly, $scheme->getCommissionPayoutFrequency());

            $expectedActiveCount = 0;

            foreach ($years as $yr => $rates) {
                foreach ($rates as $level => $expectedRate) {
                    $rank = $ranksByLevel->get($level);
                    $this->assertNotNull($rank);
                    $expectedEligible = $expectedRate > 0;
                    if ($expectedEligible) {
                        $expectedActiveCount++;
                    }

                    $dsrc = DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                        ->where('rank_id', $rank->id)
                        ->where('payout_year', $yr)
                        ->first();
                    $this->assertNotNull($dsrc, "Missing rank commission {$code} Y{$yr} L{$level}");
                    $this->assertSame($expectedRate, (float) $dsrc->commission_percentage, "Rate mismatch DSRC {$code} Y{$yr} L{$level}");
                    $this->assertSame($expectedEligible, (bool) $dsrc->is_eligible, "Eligibility mismatch DSRC {$code} Y{$yr} L{$level}");

                    $scr = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
                        ->where('rank_id', $rank->id)
                        ->where('year_number', $yr)
                        ->first();
                    $this->assertNotNull($scr, "Missing scheme rule {$code} Y{$yr} L{$level}");
                    $this->assertSame($yr === 1 ? $expectedRate : 0.00, (float) $scr->spot_commission_rate, "Spot mismatch SCR {$code} Y{$yr} L{$level}");
                    $this->assertSame($yr > 1 ? $expectedRate : 0.00, (float) $scr->regular_commission_rate, "Regular mismatch SCR {$code} Y{$yr} L{$level}");
                    $this->assertSame($expectedEligible, (bool) $scr->is_active, "Active mismatch SCR {$code} Y{$yr} L{$level}");
                }
            }

            $activeCommissionRules = CommissionRule::where('deposit_scheme_id', $scheme->id)
                ->where('status', CommissionRule::STATUS_ACTIVE)
                ->count();
            $this->assertSame($expectedActiveCount, $activeCommissionRules, "Active commission_rules count mismatch for {$code}");
        }
    }

    public function test_rd3y_generates_monthly_direct_and_combined_super_admin_gap_commissions(): void
    {
        $this->runRdAlignmentMigration();
        $env = $this->arrangeLevel1UnderSuperAdmin('RD3');

        $rd3y = DepositScheme::where('code', 'RD3Y')->firstOrFail();
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_RD3_'.uniqid(),
            'customer_id' => $env['customer']->id,
            'agent_id' => $env['fa']->id,
            'branch_id' => $env['fa']->branch_id,
            'deposit_scheme_id' => $rd3y->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'amount' => 1000.00,
            'start_date' => '2026-12-01',
            'deposit_date' => '2026-12-01',
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.50,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $env['runner']->id,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $env['runner']);
        $this->assertCount(72, $commissions);

        $expectedByYear = [
            1 => ['type' => Commission::TYPE_SPOT, 'direct_rate' => 9.000, 'direct_amt' => 90.00, 'sa_rate' => 9.500, 'sa_amt' => 95.00],
            2 => ['type' => Commission::TYPE_REGULAR, 'direct_rate' => 4.000, 'direct_amt' => 40.00, 'sa_rate' => 7.000, 'sa_amt' => 70.00],
            3 => ['type' => Commission::TYPE_REGULAR, 'direct_rate' => 4.000, 'direct_amt' => 40.00, 'sa_rate' => 6.000, 'sa_amt' => 60.00],
        ];

        foreach ($expectedByYear as $year => $exp) {
            $yearRows = $commissions->where('payout_year', $year);
            $directRows = $yearRows->where('agent_id', $env['fa']->id)->where('is_override', false);
            $saRows = $yearRows->where('agent_id', $env['ddAgent']->id)->where('is_gap', true);

            $this->assertCount(12, $directRows);
            $this->assertCount(12, $saRows);

            $this->assertTrue($directRows->every(
                fn (Commission $c): bool => $c->commission_type === $exp['type']
                    && (float) $c->commission_rate === $exp['direct_rate']
                    && (float) $c->commission_amount === $exp['direct_amt']
            ));
            $this->assertTrue($saRows->every(
                fn (Commission $c): bool => $c->commission_type === $exp['type']
                    && (float) $c->commission_rate === $exp['sa_rate']
                    && (float) $c->commission_amount === $exp['sa_amt']
            ));
        }

        $this->assertSame(4740.00, round((float) $commissions->sum('commission_amount'), 2));
    }

    public function test_rd7y_year_7_awards_only_rank_1_with_no_upline_override_or_gap(): void
    {
        $this->runRdAlignmentMigration();
        $env = $this->arrangeLevel1UnderSuperAdmin('RD7');

        $rd7y = DepositScheme::where('code', 'RD7Y')->firstOrFail();
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_RD7_'.uniqid(),
            'customer_id' => $env['customer']->id,
            'agent_id' => $env['fa']->id,
            'branch_id' => $env['fa']->branch_id,
            'deposit_scheme_id' => $rd7y->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'amount' => 1000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 7,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.00,
            'status' => Deposit::STATUS_APPROVED,
            'created_by' => $env['runner']->id,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $env['runner']);
        $year7 = $commissions->where('payout_year', 7);

        $directYear7 = $year7->where('agent_id', $env['fa']->id)->where('is_override', false);
        $this->assertCount(12, $directYear7);
        $this->assertTrue($directYear7->every(
            fn (Commission $c): bool => $c->commission_type === Commission::TYPE_REGULAR
                && (float) $c->commission_rate === 4.000
                && (float) $c->commission_amount === 40.00
        ));

        $this->assertCount(0, $year7->where('is_override', true));
        $this->assertCount(0, $year7->where('is_gap', true));
    }
}
