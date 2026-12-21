<?php

namespace Tests\Feature;

use App\Enums\CommissionType;
use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CollectionPayment;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Database\Seeders\DailyDepositSchemeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DailyDepositSchemeSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_daily_deposit_scheme_seeder_creates_dd1y_dd2y_and_dd3y_with_official_rates_and_targets_idempotently(): void
    {
        $this->artisan('db:seed', ['--class' => DailyDepositSchemeSeeder::class, '--no-interaction' => true])
            ->assertSuccessful();

        $this->artisan('db:seed', ['--class' => DailyDepositSchemeSeeder::class, '--no-interaction' => true])
            ->assertSuccessful();

        $expectedSchemes = [
            'DD1Y' => ['tenure' => 1, 'total' => 5.50, 'promo' => 20.00],
            'DD2Y' => ['tenure' => 2, 'total' => 12.00, 'promo' => 40.00],
            'DD3Y' => ['tenure' => 3, 'total' => 19.50, 'promo' => 50.00],
        ];

        $ranksByLevel = AgentRank::orderBy('level')->get()->keyBy('level');
        $matrix = DepositScheme::getOfficialDdBenefitMatrix();

        foreach ($expectedSchemes as $code => $cfg) {
            $scheme = DepositScheme::where('code', $code)->first();
            $this->assertNotNull($scheme, "Missing seeded Daily Deposit scheme {$code}");
            $this->assertSame(DepositScheme::TYPE_DD, strtoupper((string) $scheme->scheme_type));
            $this->assertSame($cfg['tenure'], (int) $scheme->tenure);
            $this->assertSame(DepositScheme::TENURE_YEARS, strtoupper((string) $scheme->tenure_unit));
            $this->assertSame(PaymentFrequency::Daily, $scheme->getPaymentFrequency());
            $this->assertSame(PaymentFrequency::Daily, $scheme->getCommissionPayoutFrequency());
            $this->assertSame($cfg['promo'], (float) $scheme->promotion_target_percentage);
            $this->assertSame($cfg['total'], (float) $scheme->total_commission_percentage);
            $this->assertSame($cfg['tenure'] * 12, $scheme->rankCommissions()->count());
            $this->assertSame($cfg['tenure'] * 12, $scheme->schemeCommissionRules()->count());

            for ($yr = 1; $yr <= $cfg['tenure']; $yr++) {
                foreach ($matrix[$yr] as $lvl => $expectedRate) {
                    $rank = $ranksByLevel->get($lvl);
                    $this->assertNotNull($rank);

                    $rule = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
                        ->where('rank_id', $rank->id)
                        ->where('year_number', $yr)
                        ->first();

                    $this->assertNotNull($rule, "Missing rule for {$code} Y{$yr} L{$lvl}");
                    if ($yr === 1) {
                        $this->assertSame($expectedRate, (float) $rule->spot_commission_rate);
                        $this->assertSame(0.000, (float) $rule->regular_commission_rate);
                    } else {
                        $this->assertSame(0.000, (float) $rule->spot_commission_rate);
                        $this->assertSame($expectedRate, (float) $rule->regular_commission_rate);
                    }
                }
            }
        }
    }

    public function test_dd3y_daily_installment_commissions_follow_official_rates_with_combined_super_admin_gap(): void
    {
        $this->artisan('db:seed', ['--class' => DailyDepositSchemeSeeder::class, '--no-interaction' => true])
            ->assertSuccessful();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $branch = Branch::firstOrCreate(['code' => 'BR_DD_T'], ['name' => 'DD Test Branch', 'status' => 'active']);

        $r1 = AgentRank::firstOrCreate(['level' => 1], ['code' => 'FACILITATOR', 'name' => 'Facilitator']);
        $r12 = AgentRank::firstOrCreate(['level' => 12], ['code' => 'DEPUTY_DIRECTOR', 'name' => 'Deputy Director']);

        // Ensure an active Deputy Director / Super Admin agent exists
        $ddAgent = Agent::getDeputyDirectorAgent();
        if (! $ddAgent || ! $ddAgent->isActive()) {
            $ddUser = User::create([
                'name' => 'Super Admin DD Tester',
                'email' => 'sa_dd_'.uniqid().'@multicred.com',
                'password' => bcrypt('password'),
                'branch_id' => $branch->id,
            ]);
            $ddUser->roles()->attach($saRole->id);
            $ddAgent = Agent::create([
                'user_id' => $ddUser->id,
                'branch_id' => $branch->id,
                'rank_id' => $r12->id,
                'agent_id' => 'DD_T_'.rand(100, 999),
                'member_code' => 'DD_T_'.rand(100, 999),
                'name' => 'Super Admin DD Tester',
                'email' => $ddUser->email,
                'phone' => '98'.rand(10000000, 99999999),
                'joining_date' => now()->toDateString(),
                'status' => 'active',
                'is_active' => true,
            ]);
        }

        $superAdmin = $ddAgent->user ?? User::create([
            'name' => 'Super Admin Runner',
            'email' => 'sa_run_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $faUser = User::create([
            'name' => 'FA DD Agent',
            'email' => 'fa_dd_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $faUser->roles()->attach($agentRole->id);
        $fa = Agent::create([
            'user_id' => $faUser->id,
            'branch_id' => $branch->id,
            'rank_id' => $r1->id,
            'parent_agent_id' => $ddAgent->id,
            'agent_id' => 'FA_DD_'.rand(100, 999),
            'member_code' => 'FA_DD_'.rand(100, 999),
            'name' => 'FA DD Agent',
            'email' => $faUser->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $custUser = User::create([
            'name' => 'DD Customer',
            'email' => 'cust_dd_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $customer = Customer::create([
            'user_id' => $custUser->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'customer_number' => 'CUSTDD_'.rand(1000, 9999),
            'name' => 'DD Customer',
            'mobile_no' => '96'.rand(10000000, 99999999),
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $dd3y = DepositScheme::where('code', 'DD3Y')->firstOrFail();
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_DD3_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $fa->id,
            'branch_id' => $branch->id,
            'deposit_scheme_id' => $dd3y->id,
            'deposit_type' => DepositScheme::TYPE_DD,
            'collection_frequency' => DepositScheme::FREQ_DAILY,
            'amount' => 1000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'status' => Deposit::STATUS_APPROVED,
            'created_by' => $superAdmin->id,
        ]);

        $commissionService = app(CommissionService::class);

        // 1. Opening deposit generates Year 1 Spot (FA 4% = ₹40 + Combined Super Admin & Gap 1.5% = ₹15 => ₹55)
        $yr1Comms = $commissionService->calculateAndCreateForDeposit($deposit, $superAdmin);
        $this->assertCount(2, $yr1Comms);
        $this->assertSame(40.00, (float) $yr1Comms->firstWhere('agent_id', $fa->id)->calculated_amount);
        $ddYr1 = $yr1Comms->firstWhere('agent_id', $ddAgent->id);
        $this->assertSame(15.00, (float) $ddYr1->calculated_amount);
        $this->assertTrue($ddYr1->hasCombinedSuperAdminOwnRank());
        $this->assertSame(55.00, round((float) $yr1Comms->sum('calculated_amount'), 2));

        // 2. Year 2 daily installment #366 earns Regular 6.50% (FA 5% = ₹50 + Combined Super Admin & Gap 1.5% = ₹15 => ₹65)
        $colYr2 = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'collection_number' => 'COLD2_'.uniqid(),
            'installment_number' => 366,
            'due_date' => now()->addYear()->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $superAdmin->id,
        ]);
        $payYr2 = CollectionPayment::create([
            'deposit_collection_id' => $colYr2->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'amount' => 1000.00,
            'payment_date' => now()->addYear()->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $superAdmin->id,
        ]);
        $yr2Comms = $commissionService->processCollectionPaymentCommission($payYr2, $superAdmin);
        $this->assertCount(2, $yr2Comms);
        $this->assertSame(CommissionType::Regular->value, $yr2Comms->firstWhere('agent_id', $fa->id)->commission_type);
        $this->assertSame(50.00, (float) $yr2Comms->firstWhere('agent_id', $fa->id)->calculated_amount);
        $this->assertSame(15.00, (float) $yr2Comms->firstWhere('agent_id', $ddAgent->id)->calculated_amount);
        $this->assertSame(65.00, round((float) $yr2Comms->sum('calculated_amount'), 2));

        // 3. Year 3 daily installment #731 earns Regular 7.50% (FA 6% = ₹60 + Combined Super Admin & Gap 1.5% = ₹15 => ₹75)
        $colYr3 = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'collection_number' => 'COLD3_'.uniqid(),
            'installment_number' => 731,
            'due_date' => now()->addYears(2)->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $superAdmin->id,
        ]);
        $payYr3 = CollectionPayment::create([
            'deposit_collection_id' => $colYr3->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $fa->id,
            'amount' => 1000.00,
            'payment_date' => now()->addYears(2)->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $superAdmin->id,
        ]);
        $yr3Comms = $commissionService->processCollectionPaymentCommission($payYr3, $superAdmin);
        $this->assertCount(2, $yr3Comms);
        $this->assertSame(CommissionType::Regular->value, $yr3Comms->firstWhere('agent_id', $fa->id)->commission_type);
        $this->assertSame(60.00, (float) $yr3Comms->firstWhere('agent_id', $fa->id)->calculated_amount);
        $this->assertSame(15.00, (float) $yr3Comms->firstWhere('agent_id', $ddAgent->id)->calculated_amount);
        $this->assertSame(75.00, round((float) $yr3Comms->sum('calculated_amount'), 2));
    }
}
