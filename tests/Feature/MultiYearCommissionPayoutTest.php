<?php

namespace Tests\Feature;

use App\Enums\CommissionType;
use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\FdCommissionSchemeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MultiYearCommissionPayoutTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected AgentRank $rankDirect;

    protected AgentRank $rankUpline;

    protected Agent $uplineAgent;

    protected Agent $directAgent;

    protected CommissionService $commissionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::create([
            'name' => 'Super Admin Payout Test',
            'email' => 'sa_myp_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_MYP_TEST'],
            ['name' => 'Multi Year Payout Branch', 'status' => 'active']
        );

        $this->rankDirect = AgentRank::firstOrCreate(
            ['level' => 1],
            ['code' => 'RANK_LVL_1', 'name' => 'Rank Level 1']
        );

        $this->rankUpline = AgentRank::firstOrCreate(
            ['level' => 2],
            ['code' => 'RANK_LVL_2', 'name' => 'Rank Level 2']
        );

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $uplineUser = User::create([
            'name' => 'Upline Payout Agent',
            'email' => 'upline_myp_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $uplineUser->roles()->attach($agentRole->id);

        $this->uplineAgent = Agent::create([
            'user_id' => $uplineUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rankUpline->id,
            'agent_id' => 'AGUP_'.uniqid(),
            'name' => 'Upline Payout Agent',
            'email' => $uplineUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'joining_date' => now()->subYear()->toDateString(),
            'status' => 'active',
        ]);

        $directUser = User::create([
            'name' => 'Direct Payout Agent',
            'email' => 'direct_myp_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $directUser->roles()->attach($agentRole->id);

        $this->directAgent = Agent::create([
            'user_id' => $directUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rankDirect->id,
            'parent_agent_id' => $this->uplineAgent->id,
            'agent_id' => 'AGDR_'.uniqid(),
            'name' => 'Direct Payout Agent',
            'email' => $directUser->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => 'active',
        ]);
    }

    /**
     * Create an active customer assigned to the direct agent.
     */
    protected function createCustomerForAgent(Agent $agent): Customer
    {
        $custUser = User::create([
            'name' => 'Customer MYP',
            'email' => 'cust_myp_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $custRole = Role::firstOrCreate(['slug' => 'customer'], ['name' => 'Customer', 'status' => 'active']);
        $custUser->roles()->attach($custRole->id);

        return Customer::create([
            'user_id' => $custUser->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'customer_number' => 'CMYP'.rand(10000, 99999),
            'name' => 'Customer MYP',
            'phone' => '96'.rand(10000000, 99999999),
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    /**
     * Create a deposit record bound to the given scheme.
     */
    protected function createDepositForScheme(DepositScheme $scheme, float $amount, ?Agent $agent = null): Deposit
    {
        $targetAgent = $agent ?? $this->directAgent;
        $customer = $this->createCustomerForAgent($targetAgent);

        return Deposit::create([
            'deposit_number' => 'DEPMYP_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $targetAgent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'amount' => $amount,
            'deposit_date' => Carbon::today()->toDateString(),
            'start_date' => Carbon::today()->toDateString(),
            'tenure' => $scheme->tenure,
            'tenure_unit' => $scheme->tenure_unit,
            'interest_rate' => $scheme->interest_rate ?? 7.50,
            'maturity_date' => Carbon::today()->addMonths($scheme->getTenureInMonths())->toDateString(),
            'maturity_amount' => $amount * 1.25,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_APPROVED,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    public function test_create_page_renders_multi_year_controls_and_commission_payout_select(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.create'));

        $response->assertStatus(200);
        $response->assertSee('id="yearSelectionCard"', false);
        $response->assertSee('id="btnAddYear"', false);
        $response->assertSee('id="btnSyncYearsFromTenure"', false);
        $response->assertSee('id="btnCopyYear1ToAll"', false);
        $response->assertSee('id="yearsDataInput"', false);
        $response->assertSee('name="commission_payout_frequency"', false);
        $response->assertSee('One Time (Lump Sum)', false);
        $response->assertSee('Monthly', false);
        $response->assertSee('Quarterly', false);
        $response->assertSee('Half Yearly', false);
        $response->assertSee('Yearly', false);
    }

    public function test_super_admin_can_create_multi_year_scheme_with_commission_payout_and_cumulative_over_100_percent(): void
    {
        // Configure 3 years where each year's pool is <= 100% (60% + 50% + 45% = 155% cumulative)
        $yearsData = [
            '1' => [
                ['rank_id' => $this->rankDirect->id, 'is_eligible' => true, 'commission_percentage' => 45.00, 'spot_commission_rate' => 2.00],
                ['rank_id' => $this->rankUpline->id, 'is_eligible' => true, 'commission_percentage' => 15.00, 'spot_commission_rate' => 0.00],
            ],
            '2' => [
                ['rank_id' => $this->rankDirect->id, 'is_eligible' => true, 'commission_percentage' => 40.00, 'spot_commission_rate' => 0.00],
                ['rank_id' => $this->rankUpline->id, 'is_eligible' => true, 'commission_percentage' => 10.00, 'spot_commission_rate' => 0.00],
            ],
            '3' => [
                ['rank_id' => $this->rankDirect->id, 'is_eligible' => true, 'commission_percentage' => 35.00, 'spot_commission_rate' => 0.00],
                ['rank_id' => $this->rankUpline->id, 'is_eligible' => true, 'commission_percentage' => 10.00, 'spot_commission_rate' => 0.00],
            ],
        ];

        $response = $this->actingAs($this->superAdmin)
            ->post(route('superadmin.fd-commissions.store'), [
                'name' => 'Multi Year 3Y Wealth FD',
                'code' => 'MYP3Y_'.uniqid(),
                'scheme_type' => DepositScheme::TYPE_FD,
                'tenure' => 3,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'payment_frequency' => PaymentFrequency::OneTime->value,
                'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
                'commission_payout_frequency' => PaymentFrequency::Yearly->value,
                'interest_rate' => 8.25,
                'senior_citizen_extra_rate' => 0.50,
                'interest_payout_frequency' => 'AT_MATURITY',
                'min_amount' => 5000,
                'max_amount' => 500000,
                'status' => DepositScheme::STATUS_ACTIVE,
                'payout_year' => 3,
                'years_data' => json_encode($yearsData),
                'ranks' => [
                    ['rank_id' => $this->rankDirect->id, 'is_eligible' => 1, 'commission_percentage' => 45.00, 'spot_commission_rate' => 2.00],
                    ['rank_id' => $this->rankUpline->id, 'is_eligible' => 1, 'commission_percentage' => 15.00, 'spot_commission_rate' => 0.00],
                ],
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertStatus(302);

        $scheme = DepositScheme::where('name', 'Multi Year 3Y Wealth FD')->latest('id')->firstOrFail();

        $this->assertSame(PaymentFrequency::Yearly->value, $scheme->commission_payout_frequency);
        $this->assertSame(PaymentFrequency::Yearly, $scheme->getCommissionPayoutFrequency());
        $this->assertSame(PaymentFrequency::OneTime->value, $scheme->payment_frequency);

        $this->assertDatabaseHas('deposit_scheme_rank_commissions', [
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 45.00,
            'is_eligible' => true,
        ]);
        $this->assertDatabaseHas('deposit_scheme_rank_commissions', [
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 2,
            'commission_percentage' => 40.00,
            'is_eligible' => true,
        ]);
        $this->assertDatabaseHas('deposit_scheme_rank_commissions', [
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 3,
            'commission_percentage' => 35.00,
            'is_eligible' => true,
        ]);

        // Spot applies to Year 1 only even if other years pass values
        $yr1Rule = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $this->rankDirect->id)
            ->where('year_number', 1)
            ->firstOrFail();
        $yr2Rule = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $this->rankDirect->id)
            ->where('year_number', 2)
            ->firstOrFail();

        $this->assertSame(2.00, (float) $yr1Rule->spot_commission_rate);
        $this->assertSame(0.00, (float) $yr2Rule->spot_commission_rate);
    }

    public function test_yearly_commission_payout_generates_per_year_regular_payouts_with_overrides_spot_and_idempotency(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Yearly Payout 3Y Plan',
            'code' => 'YPP3Y_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::Yearly->value,
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $ratesByYear = [
            1 => ['direct_spot' => 2.00, 'direct_reg' => 4.00, 'upline_reg' => 1.50],
            2 => ['direct_spot' => 0.00, 'direct_reg' => 3.00, 'upline_reg' => 1.00],
            3 => ['direct_spot' => 0.00, 'direct_reg' => 2.50, 'upline_reg' => 0.50],
        ];

        foreach ($ratesByYear as $yr => $cfg) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankDirect->id,
                'year_number' => $yr,
                'tenure_months' => $yr * 12,
                'spot_commission_rate' => $cfg['direct_spot'],
                'regular_commission_rate' => $cfg['direct_reg'],
                'is_active' => true,
            ]);
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankUpline->id,
                'year_number' => $yr,
                'tenure_months' => $yr * 12,
                'spot_commission_rate' => 0.00,
                'regular_commission_rate' => $cfg['upline_reg'],
                'is_active' => true,
            ]);
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankDirect->id,
                'payout_year' => $yr,
                'commission_percentage' => $cfg['direct_reg'],
                'is_eligible' => true,
            ]);
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankUpline->id,
                'payout_year' => $yr,
                'commission_percentage' => $cfg['upline_reg'],
                'is_eligible' => true,
            ]);
        }

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = $this->createDepositForScheme($scheme, 100000.00);
        $firstRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // Year 1 Spot (direct) + 3 Regular (direct, yrs 1-3) + 3 Regular overrides (upline, yrs 1-3) = 7 records
        $directSpot = $firstRun->where('agent_id', $this->directAgent->id)
            ->where('commission_type', CommissionType::Spot->value);
        $directRegulars = $firstRun->where('agent_id', $this->directAgent->id)
            ->where('commission_type', CommissionType::Regular->value)
            ->sortBy('payout_year')
            ->values();
        $uplineRegulars = $firstRun->where('agent_id', $this->uplineAgent->id)
            ->where('commission_type', CommissionType::Regular->value)
            ->sortBy('payout_year')
            ->values();

        $this->assertCount(1, $directSpot);
        $this->assertSame(2000.00, (float) $directSpot->first()->commission_amount);

        $this->assertCount(3, $directRegulars);
        $this->assertSame([1, 2, 3], $directRegulars->pluck('payout_year')->all());
        $this->assertSame([4000.00, 3000.00, 2500.00], $directRegulars->map(fn ($c) => (float) $c->commission_amount)->all());

        $this->assertCount(3, $uplineRegulars);
        $this->assertSame([1, 2, 3], $uplineRegulars->pluck('payout_year')->all());
        $this->assertSame([1500.00, 1000.00, 500.00], $uplineRegulars->map(fn ($c) => (float) $c->commission_amount)->all());

        // Second invocation must remain strictly idempotent (same IDs, zero duplicate rows in DB)
        $expectedDbCount = Commission::where('deposit_id', $deposit->id)->count();
        $secondRun = $this->commissionService->calculateAndCreateForDeposit($deposit->fresh(), $this->superAdmin);
        $this->assertSame($expectedDbCount, Commission::where('deposit_id', $deposit->id)->count());
        $this->assertSame(
            $firstRun->pluck('id')->sort()->values()->all(),
            $secondRun->pluck('id')->sort()->values()->all()
        );
    }

    public function test_monthly_and_quarterly_commission_payouts_reconcile_to_exact_annual_pool_without_duplicates(): void
    {
        // Monthly: ₹10,000 * 1.00% = ₹100.00 annual pool -> 12 monthly slices (11 * 8.33 + 8.37 = 100.00 exact)
        $monthlyScheme = DepositScheme::create([
            'name' => 'Monthly Agent Payout FD',
            'code' => 'MTHP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::Monthly->value,
            'interest_rate' => 7.50,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $monthlyScheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 1.00,
            'is_eligible' => true,
        ]);
        app(FdCommissionSchemeService::class)->syncCommissionRules($monthlyScheme);

        $monthlyDeposit = $this->createDepositForScheme($monthlyScheme, 10000.00);
        $monthlyComms = $this->commissionService->calculateAndCreateForDeposit($monthlyDeposit, $this->superAdmin);

        $directMonthly = $monthlyComms->where('agent_id', $this->directAgent->id)
            ->where('commission_type', CommissionType::Regular->value);

        $this->assertCount(12, $directMonthly);
        $this->assertSame(12, $directMonthly->pluck('period')->unique()->count());
        $this->assertSame(100.00, round((float) $directMonthly->sum('commission_amount'), 2));
        $monthlyDbCount = Commission::where('deposit_id', $monthlyDeposit->id)->count();
        $secondMonthlyRun = $this->commissionService->calculateAndCreateForDeposit($monthlyDeposit->fresh(), $this->superAdmin);
        $this->assertSame($monthlyDbCount, Commission::where('deposit_id', $monthlyDeposit->id)->count());
        $this->assertSame(
            $monthlyComms->pluck('id')->sort()->values()->all(),
            $secondMonthlyRun->pluck('id')->sort()->values()->all()
        );

        // Quarterly: ₹25,000 * 4.00% = ₹1,000.00 annual pool -> 4 quarterly slices totaling 1000.00
        $quarterlyScheme = DepositScheme::create([
            'name' => 'Quarterly Agent Payout FD',
            'code' => 'QTRP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::Quarterly->value,
            'interest_rate' => 7.50,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $quarterlyScheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 4.00,
            'is_eligible' => true,
        ]);
        app(FdCommissionSchemeService::class)->syncCommissionRules($quarterlyScheme);

        $quarterlyDeposit = $this->createDepositForScheme($quarterlyScheme, 25000.00);
        $quarterlyComms = $this->commissionService->calculateAndCreateForDeposit($quarterlyDeposit, $this->superAdmin);

        $directQuarterly = $quarterlyComms->where('agent_id', $this->directAgent->id)
            ->where('commission_type', CommissionType::Regular->value);

        $this->assertCount(4, $directQuarterly);
        $this->assertSame(1000.00, round((float) $directQuarterly->sum('commission_amount'), 2));
    }

    public function test_one_time_commission_payout_on_multi_year_scheme_creates_only_exact_tenure_year_and_spot(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'One Time 3Y Multi Tier FD',
            'code' => 'OT3Y_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::OneTime->value,
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        foreach ([1 => 3.00, 2 => 4.50, 3 => 6.00] as $yr => $rate) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankDirect->id,
                'year_number' => $yr,
                'tenure_months' => $yr * 12,
                'spot_commission_rate' => $yr === 1 ? 1.00 : 0.00,
                'regular_commission_rate' => $rate,
                'is_active' => true,
            ]);
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankDirect->id,
                'payout_year' => $yr,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
        }
        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = $this->createDepositForScheme($scheme, 100000.00);
        $comms = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $directComms = $comms->where('agent_id', $this->directAgent->id);
        $regular = $directComms->where('commission_type', CommissionType::Regular->value);
        $spot = $directComms->where('commission_type', CommissionType::Spot->value);

        $this->assertCount(1, $spot);
        $this->assertSame(1000.00, (float) $spot->first()->commission_amount);

        // Multi-year schemes always generate every configured year (Years 1, 2, and 3)
        $this->assertCount(3, $regular);
        $this->assertSame([1, 2, 3], $regular->sortBy('payout_year')->pluck('payout_year')->values()->all());
        $this->assertSame(13500.00, (float) $regular->sum('commission_amount'));
    }

    public function test_explicit_ineligibility_in_year_n_does_not_fall_back_to_year_1(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Ineligible Year 2 Guard FD',
            'code' => 'INEL2_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::Yearly->value,
            'interest_rate' => 7.50,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Eligible in Year 1 (5%), explicitly ineligible in Year 2 (0%)
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'year_number' => 1,
            'tenure_months' => 12,
            'spot_commission_rate' => 0.00,
            'regular_commission_rate' => 5.00,
            'is_active' => true,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'year_number' => 2,
            'tenure_months' => 24,
            'spot_commission_rate' => 0.00,
            'regular_commission_rate' => 0.00,
            'is_active' => false,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 5.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 2,
            'commission_percentage' => 0.00,
            'is_eligible' => false,
        ]);
        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = $this->createDepositForScheme($scheme, 50000.00);
        $comms = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $directRegulars = $comms->where('agent_id', $this->directAgent->id)
            ->where('commission_type', CommissionType::Regular->value);

        $this->assertCount(1, $directRegulars);
        $this->assertSame(1, (int) $directRegulars->first()->payout_year);
        $this->assertSame(2500.00, (float) $directRegulars->first()->commission_amount);

        // Explicitly invoking Year 2 must return null and not fall back to Year 1
        $yr2Direct = $this->commissionService->calculateAndCreateForDepositYear($deposit, 2, $this->superAdmin, 2);
        $this->assertNull($yr2Direct);
    }

    public function test_recurring_collection_payments_respect_yearly_and_one_time_commission_payout_caps(): void
    {
        // Case A: RD Monthly deposit with Yearly agent commission payout -> max 1 regular per policy year
        $yearlyRdScheme = DepositScheme::create([
            'name' => 'RD Monthly With Yearly Agent Payout',
            'code' => 'RDYR_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_RD,
            'tenure' => 24,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => PaymentFrequency::Yearly->value,
            'interest_rate' => 7.25,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        foreach ([1 => 4.00, 2 => 3.00] as $yr => $rate) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $yearlyRdScheme->id,
                'rank_id' => $this->rankDirect->id,
                'year_number' => $yr,
                'tenure_months' => $yr * 12,
                'spot_commission_rate' => 0.00,
                'regular_commission_rate' => $rate,
                'is_active' => true,
            ]);
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $yearlyRdScheme->id,
                'rank_id' => $this->rankDirect->id,
                'payout_year' => $yr,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
        }

        $rdDeposit = $this->createDepositForScheme($yearlyRdScheme, 5000.00);

        $makePayment = function (int $installmentNumber, Carbon $date) use ($rdDeposit): CollectionPayment {
            $col = DepositCollection::create([
                'deposit_id' => $rdDeposit->id,
                'customer_id' => $rdDeposit->customer_id,
                'branch_id' => $rdDeposit->branch_id,
                'agent_id' => $rdDeposit->agent_id,
                'collection_number' => 'COLMYP_'.uniqid(),
                'installment_number' => $installmentNumber,
                'due_date' => $date->toDateString(),
                'due_amount' => 5000.00,
                'paid_amount' => 5000.00,
                'status' => DepositCollection::STATUS_PAID,
                'created_by' => $this->superAdmin->id,
            ]);

            return CollectionPayment::create([
                'deposit_collection_id' => $col->id,
                'deposit_id' => $rdDeposit->id,
                'customer_id' => $rdDeposit->customer_id,
                'branch_id' => $rdDeposit->branch_id,
                'agent_id' => $rdDeposit->agent_id,
                'amount' => 5000.00,
                'payment_date' => $date->toDateString(),
                'payment_method' => 'CASH',
                'collected_by' => $this->superAdmin->id,
            ]);
        };

        $payM1 = $makePayment(1, Carbon::today());
        $payM2 = $makePayment(2, Carbon::today()->addMonth());
        $payM13 = $makePayment(13, Carbon::today()->addMonths(12));

        $c1 = $this->commissionService->processCollectionPaymentCommission($payM1, $this->superAdmin);
        $c2 = $this->commissionService->processCollectionPaymentCommission($payM2, $this->superAdmin);
        $c13 = $this->commissionService->processCollectionPaymentCommission($payM13, $this->superAdmin);

        $this->assertCount(1, $c1->where('agent_id', $this->directAgent->id));
        $this->assertCount(0, $c2->where('agent_id', $this->directAgent->id));
        $this->assertCount(1, $c13->where('agent_id', $this->directAgent->id));
        $this->assertSame(2, (int) $c13->where('agent_id', $this->directAgent->id)->first()->payout_year);

        // Case B: OneTime agent commission payout on RD deposit -> max 1 regular total across deposit lifetime
        $oneTimeRdScheme = DepositScheme::create([
            'name' => 'RD Monthly With One Time Agent Payout',
            'code' => 'RDOT_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_RD,
            'tenure' => 24,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => PaymentFrequency::OneTime->value,
            'interest_rate' => 7.25,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $oneTimeRdScheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 5.00,
            'is_eligible' => true,
        ]);

        $otDeposit = $this->createDepositForScheme($oneTimeRdScheme, 3000.00);

        $otCol1 = DepositCollection::create([
            'deposit_id' => $otDeposit->id,
            'customer_id' => $otDeposit->customer_id,
            'branch_id' => $otDeposit->branch_id,
            'agent_id' => $otDeposit->agent_id,
            'collection_number' => 'COLOT1_'.uniqid(),
            'installment_number' => 1,
            'due_date' => Carbon::today()->toDateString(),
            'due_amount' => 3000.00,
            'paid_amount' => 3000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);
        $otPay1 = CollectionPayment::create([
            'deposit_collection_id' => $otCol1->id,
            'deposit_id' => $otDeposit->id,
            'customer_id' => $otDeposit->customer_id,
            'branch_id' => $otDeposit->branch_id,
            'agent_id' => $otDeposit->agent_id,
            'amount' => 3000.00,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $this->superAdmin->id,
        ]);
        $otCol2 = DepositCollection::create([
            'deposit_id' => $otDeposit->id,
            'customer_id' => $otDeposit->customer_id,
            'branch_id' => $otDeposit->branch_id,
            'agent_id' => $otDeposit->agent_id,
            'collection_number' => 'COLOT2_'.uniqid(),
            'installment_number' => 14,
            'due_date' => Carbon::today()->addMonths(13)->toDateString(),
            'due_amount' => 3000.00,
            'paid_amount' => 3000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);
        $otPay2 = CollectionPayment::create([
            'deposit_collection_id' => $otCol2->id,
            'deposit_id' => $otDeposit->id,
            'customer_id' => $otDeposit->customer_id,
            'branch_id' => $otDeposit->branch_id,
            'agent_id' => $otDeposit->agent_id,
            'amount' => 3000.00,
            'payment_date' => Carbon::today()->addMonths(13)->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $this->superAdmin->id,
        ]);

        $otRes1 = $this->commissionService->processCollectionPaymentCommission($otPay1, $this->superAdmin);
        $otRes2 = $this->commissionService->processCollectionPaymentCommission($otPay2, $this->superAdmin);

        $this->assertCount(1, $otRes1->where('agent_id', $this->directAgent->id));
        $this->assertCount(0, $otRes2->where('agent_id', $this->directAgent->id));
    }

    public function test_show_edit_and_index_pages_display_commission_payout_and_multi_year_tabs_cleanly(): void
    {
        $multiScheme = DepositScheme::create([
            'name' => 'Display Multi Year Quarterly Plan',
            'code' => 'DMYQ_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::Quarterly->value,
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        foreach ([1 => 4.00, 2 => 3.50] as $yr => $rate) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $multiScheme->id,
                'rank_id' => $this->rankDirect->id,
                'payout_year' => $yr,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $multiScheme->id,
                'rank_id' => $this->rankDirect->id,
                'year_number' => $yr,
                'tenure_months' => $yr * 12,
                'spot_commission_rate' => $yr === 1 ? 1.00 : 0.00,
                'regular_commission_rate' => $rate,
                'is_active' => true,
            ]);
        }

        $singleScheme = DepositScheme::create([
            'name' => 'Display Single Year Plan',
            'code' => 'DSYP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::OneTime->value,
            'interest_rate' => 7.00,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $singleScheme->id,
            'rank_id' => $this->rankDirect->id,
            'payout_year' => 1,
            'commission_percentage' => 3.00,
            'is_eligible' => true,
        ]);

        $showResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.show', $multiScheme));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Quarterly');
        $showResponse->assertSee('id="showYearTabs"', false);
        $showResponse->assertSee('Year 1');
        $showResponse->assertSee('Year 2');

        $editMultiResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.edit', $multiScheme));
        $editMultiResponse->assertStatus(200);
        $editMultiResponse->assertSee('name="commission_payout_frequency"', false);
        $editMultiResponse->assertSee('id="yearSelectionCard"', false);
        $editMultiResponse->assertSee('data-remove-year="2"', false);

        $editSingleResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.edit', $singleScheme));
        $editSingleResponse->assertStatus(200);
        $editSingleResponse->assertSee('id="yearSelectionCard"', false);
        $editSingleResponse->assertSee('id="btnAddYear"', false);
        $editSingleResponse->assertDontSee('updatePayoutYear();~', false);

        $indexResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.index', ['search' => $multiScheme->code]));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Payout:');
        $indexResponse->assertSee('Quarterly');
    }
}
