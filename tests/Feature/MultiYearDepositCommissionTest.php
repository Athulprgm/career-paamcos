<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\CustomerKyc;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\FdCommissionSchemeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MultiYearDepositCommissionTest extends TestCase
{
    use DatabaseTransactions;

    protected ?User $superAdmin = null;

    protected ?Branch $branch = null;

    protected ?AgentRank $rankAdvisor = null;

    protected ?AgentRank $rankSenior = null;

    protected ?Agent $agent = null;

    protected ?Customer $customer = null;

    protected CommissionService $commissionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);

        // Setup Super Admin
        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::create([
            'name' => 'Super Admin Tester',
            'email' => 'sa_mycomm_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        // Setup Branch
        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_MY_COMM'],
            ['name' => 'Multi-Year Branch', 'status' => 'active']
        );

        // Setup Ranks
        $this->rankAdvisor = AgentRank::firstOrCreate(
            ['level' => 1],
            ['code' => 'ADVISOR_MY', 'name' => 'Advisor']
        );

        $this->rankSenior = AgentRank::firstOrCreate(
            ['level' => 2],
            ['code' => 'SR_ADVISOR_MY', 'name' => 'Senior Advisor']
        );

        // Setup Agent User & Agent Record
        $agentUser = User::create([
            'name' => 'Agent John Multi',
            'email' => 'agent_my_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rankAdvisor->id,
            'agent_id' => 'AGMY'.rand(1000, 9999),
            'agent_code' => 'AGMY'.rand(1000, 9999),
            'name' => 'Agent John Multi',
            'email' => $agentUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        // Setup Customer with Verified KYC
        $customerUser = User::create([
            'name' => 'Customer Alice',
            'email' => 'alice_my_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $custRole = Role::firstOrCreate(['slug' => 'customer'], ['name' => 'Customer', 'status' => 'active']);
        $customerUser->roles()->attach($custRole->id);

        $this->customer = Customer::create([
            'user_id' => $customerUser->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_number' => 'CUSTMY'.rand(1000, 9999),
            'name' => 'Customer Alice',
            'phone' => '97'.rand(10000000, 99999999),
            'status' => Customer::STATUS_ACTIVE,
        ]);

        CustomerKyc::create([
            'customer_id' => $this->customer->id,
            'kyc_status' => 'VERIFIED',
            'verified_at' => now(),
            'verified_by' => $this->superAdmin->id,
        ]);
    }

    /**
     * Test 1: Single-year deposit generates single commission record for Year 1.
     */
    public function test_single_year_deposit_generates_single_commission_record(): void
    {
        $scheme = DepositScheme::create([
            'name' => '1 Year Fixed Deposit Plan',
            'code' => 'FD1Y_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Configure Year 1 rank commission: 4.5%
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 4.50,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP1Y_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(1, $commissions);
        $comm = $commissions->first();

        $this->assertEquals(1, $comm->payout_year);
        $this->assertEquals(50000.00, (float) $comm->base_amount);
        $this->assertEquals(4.50, (float) $comm->rate);
        $this->assertEquals(2250.00, (float) $comm->commission_amount);
        $this->assertEquals(Commission::STATUS_PENDING, $comm->status);

        $this->assertDatabaseHas('commission_ledgers', [
            'deposit_id' => $deposit->id,
            'agent_id' => $this->agent->id,
            'payout_year' => 1,
            'commission_amount' => 2250.00,
        ]);
    }

    /**
     * Test 2: Multi-year deposit (3 years) with multi-year rates generates commissions for all years (Years 1, 2, and 3).
     */
    public function test_three_year_deposit_generates_all_configured_years_commissions(): void
    {
        $scheme = DepositScheme::create([
            'name' => '3 Year Cumulative FD Plan',
            'code' => 'FD3Y_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 5000,
            'interest_rate' => 8.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Configure Year 1 = 5.0%, Year 2 = 3.0%, Year 3 = 2.0%
        $rates = [1 => 5.00, 2 => 3.00, 3 => 2.00];
        foreach ($rates as $year => $rate) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankAdvisor->id,
                'payout_year' => $year,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
        }

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $principal = 100000.00;
        $deposit = Deposit::create([
            'deposit_number' => 'DEP3Y_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => $principal,
            'start_date' => Carbon::today(),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin)
            ->sortBy('payout_year')
            ->values();

        // All 3 tenure years generated with each year's distinct configured rate
        $this->assertCount(3, $commissions);
        $this->assertSame([1, 2, 3], $commissions->pluck('payout_year')->all());
        $this->assertSame(5000.00, (float) $commissions[0]->commission_amount);
        $this->assertSame(3000.00, (float) $commissions[1]->commission_amount);
        $this->assertSame(2000.00, (float) $commissions[2]->commission_amount);
        $this->assertSame(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Test 3: Verify full multi-year commission schedule across tenures 1 to 5 years.
     */
    public function test_exact_tenure_commission_for_all_available_tenures_1_to_5_years(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Universal Flexible FD Plan',
            'code' => 'FD_UNIV_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'interest_rate' => 8.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Configure rates: Year 1 = 3.0%, Year 2 = 3.5%, Year 3 = 4.0%, Year 4 = 4.5%, Year 5 = 5.0%
        $tenureRates = [
            1 => 3.00,
            2 => 3.50,
            3 => 4.00,
            4 => 4.50,
            5 => 5.00,
        ];

        foreach ($tenureRates as $yr => $pct) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankAdvisor->id,
                'payout_year' => $yr,
                'commission_percentage' => $pct,
                'is_eligible' => true,
            ]);
        }

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $amount = 100000.00;

        foreach ($tenureRates as $selectedTenure => $expectedFinalRate) {
            $deposit = Deposit::create([
                'deposit_number' => "DEP_{$selectedTenure}Y_".rand(1000, 9999),
                'customer_id' => $this->customer->id,
                'agent_id' => $this->agent->id,
                'branch_id' => $this->branch->id,
                'deposit_scheme_id' => $scheme->id,
                'deposit_type' => DepositScheme::TYPE_FD,
                'amount' => $amount,
                'start_date' => Carbon::today(),
                'tenure' => $selectedTenure,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'interest_rate' => 8.0,
                'status' => Deposit::STATUS_APPROVED,
            ]);

            $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin)
                ->sortBy('payout_year')
                ->values();

            $this->assertCount($selectedTenure, $commissions, "Failed for tenure {$selectedTenure} years: expected {$selectedTenure} commissions.");
            for ($yr = 1; $yr <= $selectedTenure; $yr++) {
                $yrComm = $commissions->firstWhere('payout_year', $yr);
                $this->assertNotNull($yrComm, "Missing payout_year {$yr} for tenure {$selectedTenure}.");
                $this->assertSame($tenureRates[$yr], (float) $yrComm->rate);
                $this->assertSame(round($amount * ($tenureRates[$yr] / 100), 2), (float) $yrComm->commission_amount);
            }
            $this->assertSame($expectedFinalRate, (float) $commissions->last()->rate);
        }
    }

    /**
     * Test 4: Respects rank-specific eligibility for the exact tenure year.
     * When Year 5 is ineligible, no commission is awarded for a 5-year deposit.
     */
    public function test_selective_year_eligibility_only_generates_commission_when_exact_tenure_year_is_eligible(): void
    {
        $scheme = DepositScheme::create([
            'name' => '5 Year Long Term Growth Plan',
            'code' => 'FD5Y_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 10000,
            'interest_rate' => 9.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Year 4 is eligible (1.5%), Year 5 is explicitly INELIGIBLE
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 4,
            'commission_percentage' => 1.50,
            'is_eligible' => true,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 5,
            'commission_percentage' => 1.00,
            'is_eligible' => false,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        // 5-Year Deposit (Ineligible for Year 5) -> No commission generated
        $deposit5Y = Deposit::create([
            'deposit_number' => 'DEP5Y_INEL_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 100000.00,
            'start_date' => Carbon::today(),
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions5Y = $this->commissionService->calculateAndCreateForDeposit($deposit5Y, $this->superAdmin);
        $this->assertEmpty($commissions5Y);
        $this->assertEquals(0, Commission::where('deposit_id', $deposit5Y->id)->count());

        // 4-Year Deposit (Eligible for Year 4) -> 1 commission generated
        $deposit4Y = Deposit::create([
            'deposit_number' => 'DEP4Y_ELIG_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 100000.00,
            'start_date' => Carbon::today(),
            'tenure' => 4,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions4Y = $this->commissionService->calculateAndCreateForDeposit($deposit4Y, $this->superAdmin);
        $this->assertCount(1, $commissions4Y);
        $this->assertEquals(4, $commissions4Y->first()->payout_year);
        $this->assertEquals(1500.00, (float) $commissions4Y->first()->commission_amount);
    }

    /**
     * Test 5: Scheme with single-tier commission rule (only Year 1 configured) applies full rate directly as single commission.
     * Does NOT divide the rate by tenure duration.
     */
    public function test_scheme_with_single_tier_commission_applies_full_rate_directly_as_single_commission(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Single-Tier RD Plan',
            'code' => 'RD_ST_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_RD,
            'tenure' => 36, // 36 months = 3 years
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'min_amount' => 500,
            'interest_rate' => 8.5,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Single commission rate configured on Year 1: 6.00%
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 6.00,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = Deposit::create([
            'deposit_number' => 'DEPRD3Y_ST_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 60000.00,
            'start_date' => Carbon::today(),
            'tenure' => 36,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 8.5,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // 36 months = 12 Year-1 Spot monthly entries + 24 Year-2/3 Regular monthly entries,
        // each applying the single tier's full 6.00% rate directly (0 overrides)
        $this->assertCount(36, $commissions);
        $this->assertCount(12, $commissions->where('payout_year', 1)->where('commission_type', 'spot'));
        $this->assertCount(24, $commissions->whereIn('payout_year', [2, 3])->where('commission_type', 'regular'));
        foreach ($commissions as $comm) {
            $this->assertFalse((bool) $comm->is_override);
            $this->assertEquals(6.00, (float) $comm->rate);
            $this->assertEquals(3600.00, (float) $comm->commission_amount);
        }
    }

    /**
     * Test 6: Idempotency & Duplicate prevention: calling calculateAndCreateForDeposit multiple times produces NO duplicate records.
     */
    public function test_duplicate_prevention_on_multiple_calculation_calls(): void
    {
        $scheme = DepositScheme::create([
            'name' => '2 Year Fixed Deposit',
            'code' => 'FD2Y_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 5000,
            'interest_rate' => 7.5,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 2,
            'commission_percentage' => 3.50,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = Deposit::create([
            'deposit_number' => 'DEPIDEM_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.5,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        // First execution
        $firstRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(1, $firstRun);
        $this->assertEquals(1, Commission::where('deposit_id', $deposit->id)->count());

        // Second execution
        $secondRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(1, $secondRun);

        // Database must STILL have exactly 1 record, NO duplicates
        $this->assertEquals(1, Commission::where('deposit_id', $deposit->id)->count());
    }

    /**
     * Test 7: Inactive agent does not get commissions generated.
     */
    public function test_inactive_agent_yields_no_commissions(): void
    {
        $this->agent->update(['status' => 'inactive', 'is_active' => false]);

        $scheme = DepositScheme::create([
            'name' => '1 Year Inactive Test FD',
            'code' => 'FD1Y_INACT_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 5.00,
            'is_eligible' => true,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_INACT_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertEmpty($commissions);
        $this->assertEquals(0, Commission::where('deposit_id', $deposit->id)->count());
    }

    /**
     * Test 8: End-to-end deposit store flow via Admin\DepositController generates exact-tenure single commission.
     */
    public function test_deposit_creation_via_controller_generates_exact_tenure_single_commission(): void
    {
        $scheme = DepositScheme::create([
            'name' => '2 Year Growth Deposit',
            'code' => 'FD2YG_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'interest_rate' => 7.5,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 4.00,
            'is_eligible' => true,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 2,
            'commission_percentage' => 2.50,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $response = $this->actingAs($this->superAdmin)->post(route('admin.deposits.store'), [
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'tenure' => 2,
            'tenure_unit' => 'YEARS',
            'amount' => 80000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $deposit = Deposit::where('customer_id', $this->customer->id)
            ->where('deposit_scheme_id', $scheme->id)
            ->first();

        $this->assertNotNull($deposit);
        // Year 1 (4.00% = ₹3,200) and Year 2 (2.50% = ₹2,000) generated for 2-year scheme
        $depositComms = $deposit->commissions()->reorder('payout_year')->get();
        $this->assertCount(2, $depositComms);
        $this->assertSame(3200.00, (float) $depositComms[0]->commission_amount);
        $this->assertSame(2000.00, (float) $depositComms[1]->commission_amount);
        $this->assertSame(5200.00, (float) $depositComms->sum('commission_amount'));
    }

    /**
     * Test 9: Deposit modification via Admin\DepositController reverses previous active commissions and recalculates exact-tenure commission.
     */
    public function test_deposit_modification_reverses_active_commissions_and_recalculates_exact_tenure_commission(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Flexible Modifiable Scheme',
            'code' => 'FD_MOD_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Year 1 = 3.0%, Year 3 = 5.0%
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 3.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 3,
            'commission_percentage' => 5.00,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        // 1. Initial 1-year deposit
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_MOD_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.0,
            'status' => Deposit::STATUS_PENDING_APPROVAL,
        ]);

        $initialCommissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(1, $initialCommissions);
        $initialComm = $initialCommissions->first();
        $this->assertEquals(1, $initialComm->payout_year);
        $this->assertEquals(1500.00, (float) $initialComm->commission_amount); // 3% of 50000

        // 2. Modify deposit terms to 3 Years and amount to ₹100,000 via controller
        $response = $this->actingAs($this->superAdmin)->put(route('admin.deposits.update', $deposit), [
            'deposit_scheme_id' => $scheme->id,
            'agent_id' => $this->agent->id,
            'amount' => 100000.00,
            'tenure' => 3,
            'tenure_unit' => 'YEARS',
            'start_date' => Carbon::today()->format('Y-m-d'),
            'payment_mode' => 'CASH',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        // Verify deposit updated
        $deposit->refresh();
        $this->assertEquals(3, $deposit->tenure);
        $this->assertEquals(100000.00, (float) $deposit->amount);

        // Previous commission must be marked REJECTED (audit history preserved)
        $initialComm->refresh();
        $this->assertEquals(Commission::STATUS_REJECTED, $initialComm->status);
        $this->assertStringContainsString('modified', $initialComm->rejection_reason);

        // New active commissions generated across Years 1..3 (Year 1 = 3%, Year 2 fallback = 3%, Year 3 = 5%)
        $activeComms = Commission::where('deposit_id', $deposit->id)
            ->where('status', Commission::STATUS_PENDING)
            ->orderBy('payout_year')
            ->get();

        $this->assertCount(3, $activeComms);
        $this->assertSame([1, 2, 3], $activeComms->pluck('payout_year')->all());
        $yr3Comm = $activeComms->firstWhere('payout_year', 3);
        $this->assertNotNull($yr3Comm);
        $this->assertSame(5.00, (float) $yr3Comm->rate);
        $this->assertSame(5000.00, (float) $yr3Comm->commission_amount);
        $this->assertSame(11000.00, (float) $activeComms->sum('commission_amount'));
    }

    /**
     * Test 10: Lead-generating agent attribution priority:
     * When deposit is linked to a lead with an active agent, that lead agent receives the commission.
     */
    public function test_lead_generating_agent_attribution_priority(): void
    {
        // Create second agent as the lead generator
        $leadAgentUser = User::create([
            'name' => 'Lead Gen Agent Bob',
            'email' => 'bob_lead_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $leadAgent = Agent::create([
            'user_id' => $leadAgentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rankAdvisor->id,
            'agent_id' => 'AGBOB'.rand(1000, 9999),
            'name' => 'Lead Gen Agent Bob',
            'email' => $leadAgentUser->email,
            'phone' => '91'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        // Create lead owned by Bob
        $lead = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $leadAgent->id,
            'name' => 'Prospective Client',
            'mobile' => '99'.rand(10000000, 99999999),
            'status' => Lead::STATUS_NEW,
        ]);

        $scheme = DepositScheme::create([
            'name' => '1 Year Attribution FD',
            'code' => 'FD1Y_ATTR_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 4.00,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        // Deposit created with agent_id = $this->agent->id, but lead_id = $lead->id
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_LEAD_'.rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id, // Secondary booking agent
            'lead_id' => $lead->id,          // Primary lead owner: Bob
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.0,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(1, $commissions);
        $comm = $commissions->first();

        // Lead generator Bob MUST receive the commission
        $this->assertEquals($leadAgent->id, $comm->agent_id);
        $this->assertEquals(2000.00, (float) $comm->commission_amount);
    }

    /**
     * Test 11: Commissions index displays main deposit details and exact tenure breakdown.
     */
    public function test_commissions_index_page_displays_deposit_and_exact_tenure_breakdown(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'RD 4 Year Special Plan '.uniqid(),
            'code' => 'RD_4Y_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_RD,
            'interest_rate' => 8.00,
            'tenure' => 4,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        for ($yr = 1; $yr <= 4; $yr++) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rankAdvisor->id,
                'payout_year' => $yr,
                'commission_percentage' => 1.50,
                'is_eligible' => true,
            ]);
        }

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_RD4Y_'.uniqid(),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'amount' => 60000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'maturity_date' => Carbon::today()->addYears(4)->format('Y-m-d'),
            'tenure' => 4,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(48, $commissions);
        $this->assertCount(12, $commissions->where('payout_year', 1)->where('commission_type', 'spot'));
        $this->assertCount(36, $commissions->whereIn('payout_year', [2, 3, 4])->where('commission_type', 'regular'));

        $comm = $commissions->firstWhere('payout_year', 4);
        $this->assertNotNull($comm);
        $this->assertEquals(4, $comm->payout_year);

        $response = $this->actingAs($this->superAdmin)->get(route('admin.commissions.index', ['page' => 1]));

        $response->assertStatus(200);
        // Deposit main row details
        $response->assertSee($deposit->deposit_number);
        $response->assertSee($scheme->name);
        $response->assertSee('4 Yr(s) Tenure');
        $response->assertSee($this->customer->name);
        $response->assertSee($this->agent->name);
        $response->assertSee(number_format($deposit->amount, 2));

        // Year-wise commission breakdown
        $response->assertSee('Year '.$comm->payout_year);
        $response->assertSee($comm->commission_number);
        $response->assertSee(number_format($comm->calculated_amount, 2));
    }

    public function test_admin_can_delete_deposit_and_cascade_commissions(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Delete Test Scheme '.uniqid(),
            'code' => 'SCH_DEL_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 7.0,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rankAdvisor->id,
            'payout_year' => 1,
            'commission_percentage' => 2.0,
            'is_eligible' => true,
        ]);

        app(FdCommissionSchemeService::class)->syncCommissionRules($scheme);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_DEL_'.uniqid(),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'amount' => 25000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'maturity_date' => Carbon::today()->addYears(1)->format('Y-m-d'),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertDatabaseHas('commission_ledgers', ['deposit_id' => $deposit->id]);

        // BUG-0032: ACTIVE deposits cannot be deleted directly
        $blockedResponse = $this->actingAs($this->superAdmin)->delete(route('admin.deposits.destroy', $deposit));
        $blockedResponse->assertRedirect();
        $blockedResponse->assertSessionHas('error');
        $this->assertNotSoftDeleted('deposits', ['id' => $deposit->id]);

        // DRAFT/PENDING deposits with only PENDING commissions can be deleted and cascade commissions
        $draftDeposit = Deposit::create([
            'deposit_number' => 'DEP_DEL_DR_'.uniqid(),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'amount' => 25000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'maturity_date' => Carbon::today()->addYears(1)->format('Y-m-d'),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_DRAFT,
        ]);

        $this->commissionService->calculateAndCreateForDeposit($draftDeposit, $this->superAdmin);
        $response = $this->actingAs($this->superAdmin)->delete(route('admin.deposits.destroy', $draftDeposit));
        $response->assertRedirect(route('admin.deposits.index'));

        $this->assertSoftDeleted('deposits', ['id' => $draftDeposit->id]);
        $this->assertSoftDeleted('commission_ledgers', ['deposit_id' => $draftDeposit->id]);
    }

    public function test_admin_can_delete_lead_and_unlink_deposits(): void
    {
        $lead = Lead::create([
            'lead_code' => 'LD_DEL_'.uniqid(),
            'name' => 'Lead to Delete',
            'mobile' => '98765'.rand(10000, 99999),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'status' => Lead::STATUS_NEW,
        ]);

        $scheme = DepositScheme::create([
            'name' => 'Lead Deposit Scheme '.uniqid(),
            'code' => 'LD_SCH_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 7.0,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_LD_'.uniqid(),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'lead_id' => $lead->id,
            'amount' => 10000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'maturity_date' => Carbon::today()->addYears(1)->format('Y-m-d'),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        // BUG-0073: Leads linked to deposits cannot be deleted
        $response = $this->actingAs($this->superAdmin)->delete(route('admin.leads.destroy', $lead));
        $response->assertRedirect();
        $response->assertSessionHas('error');

        $this->assertNotSoftDeleted('leads', ['id' => $lead->id]);
        $this->assertDatabaseHas('deposits', ['id' => $deposit->id, 'lead_id' => $lead->id]);
    }

    public function test_superadmin_can_delete_deposit_scheme_with_force(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Temporary Delete Scheme '.uniqid(),
            'code' => 'TMP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 7.50,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_SCH_'.uniqid(),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'amount' => 15000.00,
            'start_date' => Carbon::today()->format('Y-m-d'),
            'maturity_date' => Carbon::today()->addYears(1)->format('Y-m-d'),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($this->superAdmin)->delete(route('superadmin.fd-commissions.destroy', $scheme), ['force' => 1]);
        $response->assertRedirect(route('superadmin.fd-commissions.index'));

        $this->assertSoftDeleted('deposit_schemes', ['id' => $scheme->id]);
        $this->assertSoftDeleted('deposits', ['id' => $deposit->id]);
    }

    public function test_fd_rd_and_kisan_deposits_year_1_spot_commission_and_year_2_onwards_normal_commission(): void
    {
        // Ensure standard schemes exist cleanly when running against an unseeded test database
        $ensureScheme = function (string $code, array $attrs, array $yearRules): DepositScheme {
            $existing = DepositScheme::where('code', $code)->first();
            if ($existing) {
                return $existing;
            }

            $scheme = DepositScheme::create(array_merge(['code' => $code, 'status' => DepositScheme::STATUS_ACTIVE], $attrs));
            foreach ($yearRules as $yr => $cfg) {
                SchemeCommissionRule::create([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $this->rankAdvisor->id,
                    'year_number' => $yr,
                    'tenure_months' => $scheme->getTenureInMonths(),
                    'spot_commission_rate' => $cfg['spot'],
                    'regular_commission_rate' => $cfg['reg'],
                    'is_active' => true,
                ]);
                DepositSchemeRankCommission::create([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $this->rankAdvisor->id,
                    'payout_year' => $yr,
                    'commission_percentage' => $cfg['reg'] > 0 ? $cfg['reg'] : $cfg['spot'],
                    'is_eligible' => true,
                ]);
            }

            return $scheme;
        };

        $fd1Scheme = $ensureScheme('FD1Y', [
            'name' => 'FD 1 Year (12 Months)',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => 'one_time',
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => 'one_time',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.00,
        ], [1 => ['spot' => 1.00, 'reg' => 0.00]]);

        $fd3Scheme = $ensureScheme('FD3Y', [
            'name' => 'FD 3 Year (36 Months)',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => 'one_time',
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => 'yearly',
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
        ], [
            1 => ['spot' => 1.00, 'reg' => 0.00],
            2 => ['spot' => 0.00, 'reg' => 2.00],
            3 => ['spot' => 0.00, 'reg' => 3.00],
        ]);

        $rd1Matrix = DepositScheme::getOfficialRdBenefitMatrix(1);
        $rd1Scheme = $ensureScheme('RD1Y', [
            'name' => 'RD 1 Year',
            'scheme_type' => DepositScheme::TYPE_RD,
            'payment_frequency' => 'monthly',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => 'monthly',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.50,
        ], [1 => ['spot' => $rd1Matrix[1][1], 'reg' => 0.00]]);

        $rd3Matrix = DepositScheme::getOfficialRdBenefitMatrix(3);
        $rd3Scheme = $ensureScheme('RD3Y', [
            'name' => 'RD 3 Year',
            'scheme_type' => DepositScheme::TYPE_RD,
            'payment_frequency' => 'monthly',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => 'monthly',
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.50,
        ], [
            1 => ['spot' => $rd3Matrix[1][1], 'reg' => 0.00],
            2 => ['spot' => 0.00, 'reg' => $rd3Matrix[2][1]],
            3 => ['spot' => 0.00, 'reg' => $rd3Matrix[3][1]],
        ]);

        $kspMatrix = DepositScheme::getOfficialKspBenefitMatrix();
        $ksp1Scheme = $ensureScheme('KSP1Y', [
            'name' => 'Kisan 1 Year',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => 'yearly',
            'collection_frequency' => DepositScheme::FREQ_YEARLY,
            'commission_payout_frequency' => 'yearly',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'promotion_target_percentage' => 100.00,
            'ksp_configuration' => DepositScheme::getKspConfigForPeriod(1),
        ], [1 => ['spot' => $kspMatrix[1][1], 'reg' => 0.00]]);

        $ksp3Scheme = $ensureScheme('KSP3Y', [
            'name' => 'Kisan 3 Year',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => 'yearly',
            'collection_frequency' => DepositScheme::FREQ_YEARLY,
            'commission_payout_frequency' => 'yearly',
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'promotion_target_percentage' => 100.00,
            'ksp_configuration' => DepositScheme::getKspConfigForPeriod(3),
        ], [
            1 => ['spot' => $kspMatrix[1][1], 'reg' => 0.00],
            2 => ['spot' => 0.00, 'reg' => $kspMatrix[2][1]],
            3 => ['spot' => 0.00, 'reg' => $kspMatrix[3][1]],
        ]);

        // 1. FD 1 Year: Year 1 Spot Commission only (1.000%), No Regular Commission
        $fd1Deposit = Deposit::create([
            'deposit_number' => 'DEP_FD1_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $fd1Scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.00,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $fd1Comms = $this->commissionService->calculateAndCreateForDeposit($fd1Deposit, $this->superAdmin);
        $directFd1Comms = $fd1Comms->where('agent_id', $this->agent->id)->where('is_override', false);

        $this->assertCount(1, $directFd1Comms);
        $fd1Spot = $directFd1Comms->first();
        $this->assertSame(Commission::TYPE_SPOT, $fd1Spot->commission_type);
        $this->assertEquals(1, (int) $fd1Spot->payout_year);
        $this->assertEquals(1.000, (float) $fd1Spot->commission_rate);
        $this->assertEquals(500.00, (float) $fd1Spot->commission_amount);
        $this->assertCount(0, $directFd1Comms->where('commission_type', Commission::TYPE_REGULAR));

        // 2. FD 3 Year: Year 1 Spot (1.000%) + Year 2 Regular (2.000%) + Year 3 Regular (3.000%)
        $fd3Deposit = Deposit::create([
            'deposit_number' => 'DEP_FD3_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $fd3Scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 100000.00,
            'start_date' => Carbon::today(),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $fd3Comms = $this->commissionService->calculateAndCreateForDeposit($fd3Deposit, $this->superAdmin);
        $directFd3Comms = $fd3Comms->where('agent_id', $this->agent->id)->where('is_override', false)->sortBy('payout_year')->values();

        $this->assertCount(3, $directFd3Comms);
        $fd3Spot = $directFd3Comms->firstWhere('payout_year', 1);
        $fd3Yr2 = $directFd3Comms->firstWhere('payout_year', 2);
        $fd3Yr3 = $directFd3Comms->firstWhere('payout_year', 3);

        $this->assertSame(Commission::TYPE_SPOT, $fd3Spot->commission_type);
        $this->assertSame(1000.00, (float) $fd3Spot->commission_amount);

        $this->assertSame(Commission::TYPE_REGULAR, $fd3Yr2->commission_type);
        $this->assertSame(2000.00, (float) $fd3Yr2->commission_amount);

        $this->assertSame(Commission::TYPE_REGULAR, $fd3Yr3->commission_type);
        $this->assertSame(3000.00, (float) $fd3Yr3->commission_amount);

        // 3. RD 1 Year: 12 monthly Spot Commissions (8.000%), 0 Regular Commissions
        $rd1Deposit = Deposit::create([
            'deposit_number' => 'DEP_RD1_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $rd1Scheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 1000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.50,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $rd1Comms = $this->commissionService->calculateAndCreateForDeposit($rd1Deposit, $this->superAdmin);
        $directRd1Comms = $rd1Comms->where('agent_id', $this->agent->id)->where('is_override', false);

        $this->assertCount(12, $directRd1Comms);
        $this->assertTrue($directRd1Comms->every(fn ($c) => $c->commission_type === Commission::TYPE_SPOT && (int) $c->payout_year === 1 && (float) $c->commission_rate === 8.000 && (float) $c->commission_amount === 80.00));

        // 4. RD 3 Year: Year 1 = 12 Spot Commissions (9.000%), Year 2 = 12 Regular (4.000%), Year 3 = 12 Regular (4.000%)
        $rd3Deposit = Deposit::create([
            'deposit_number' => 'DEP_RD3_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $rd3Scheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 1000.00,
            'start_date' => Carbon::today(),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.50,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $rd3Comms = $this->commissionService->calculateAndCreateForDeposit($rd3Deposit, $this->superAdmin);
        $directRd3Comms = $rd3Comms->where('agent_id', $this->agent->id)->where('is_override', false);

        $this->assertCount(36, $directRd3Comms);
        $rd3Yr1 = $directRd3Comms->where('payout_year', 1);
        $rd3Yr2 = $directRd3Comms->where('payout_year', 2);
        $rd3Yr3 = $directRd3Comms->where('payout_year', 3);

        $this->assertCount(12, $rd3Yr1);
        $this->assertCount(12, $rd3Yr2);
        $this->assertCount(12, $rd3Yr3);

        $this->assertTrue($rd3Yr1->every(fn ($c) => $c->commission_type === Commission::TYPE_SPOT && (float) $c->commission_rate === 9.000 && (float) $c->commission_amount === 90.00));
        $this->assertTrue($rd3Yr2->every(fn ($c) => $c->commission_type === Commission::TYPE_REGULAR && (float) $c->commission_rate === 4.000 && (float) $c->commission_amount === 40.00));
        $this->assertTrue($rd3Yr3->every(fn ($c) => $c->commission_type === Commission::TYPE_REGULAR && (float) $c->commission_rate === 4.000 && (float) $c->commission_amount === 40.00));

        // 5. Kisan (KSP) 1 Year: Official Year 1 Spot Commission for FA (12.000% = ₹1,800.00 on ₹15,000), 0 Regular
        $ksp1Deposit = Deposit::create([
            'deposit_number' => 'DEP_KSP1_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $ksp1Scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 15000.00,
            'start_date' => Carbon::today(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $ksp1Comms = $this->commissionService->calculateAndCreateForDeposit($ksp1Deposit, $this->superAdmin);
        $directKsp1Comms = $ksp1Comms->where('agent_id', $this->agent->id)->where('is_override', false);

        $this->assertCount(1, $directKsp1Comms);
        $ksp1Spot = $directKsp1Comms->first();
        $this->assertSame(Commission::TYPE_SPOT, $ksp1Spot->commission_type);
        $this->assertEquals(1, (int) $ksp1Spot->payout_year);
        $this->assertEquals(12.000, (float) $ksp1Spot->commission_rate);
        $this->assertEquals(1800.00, (float) $ksp1Spot->commission_amount);

        // 6. Kisan (KSP) 3 Year: Official Y1 Spot (12% = ₹1,800), Y2 Regular (6% = ₹900), Y3 Regular (5% = ₹750)
        $ksp3Deposit = Deposit::create([
            'deposit_number' => 'DEP_KSP3_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $ksp3Scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 15000.00,
            'start_date' => Carbon::today(),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $ksp3Comms = $this->commissionService->calculateAndCreateForDeposit($ksp3Deposit, $this->superAdmin);
        $directKsp3Comms = $ksp3Comms->where('agent_id', $this->agent->id)->where('is_override', false);

        $this->assertCount(3, $directKsp3Comms);
        $ksp3Yr1 = $directKsp3Comms->firstWhere('payout_year', 1);
        $ksp3Yr2 = $directKsp3Comms->firstWhere('payout_year', 2);
        $ksp3Yr3 = $directKsp3Comms->firstWhere('payout_year', 3);

        $this->assertNotNull($ksp3Yr1);
        $this->assertSame(Commission::TYPE_SPOT, $ksp3Yr1->commission_type);
        $this->assertEquals(12.000, (float) $ksp3Yr1->commission_rate);
        $this->assertEquals(1800.00, (float) $ksp3Yr1->commission_amount);

        $this->assertNotNull($ksp3Yr2);
        $this->assertSame(Commission::TYPE_REGULAR, $ksp3Yr2->commission_type);
        $this->assertEquals(6.000, (float) $ksp3Yr2->commission_rate);
        $this->assertEquals(900.00, (float) $ksp3Yr2->commission_amount);

        $this->assertNotNull($ksp3Yr3);
        $this->assertSame(Commission::TYPE_REGULAR, $ksp3Yr3->commission_type);
        $this->assertEquals(5.000, (float) $ksp3Yr3->commission_rate);
        $this->assertEquals(750.00, (float) $ksp3Yr3->commission_amount);
    }

    public function test_kisan_samrudhi_ksp10y_official_benefit_rates_and_year_10_fa_only_distribution(): void
    {
        $ddRank = AgentRank::firstOrCreate(['level' => 12], ['code' => 'DEPUTY_DIRECTOR', 'name' => 'Deputy Director']);
        $ddUser = User::create([
            'name' => 'Super Admin KSP10Y',
            'email' => 'sa_ksp10_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $ddUser->roles()->attach($saRole->id);
        $ddAgent = Agent::create([
            'user_id' => $ddUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $ddRank->id,
            'agent_id' => 'DDKSP_'.rand(100, 999),
            'member_code' => 'DDKSP_'.rand(100, 999),
            'name' => 'Super Admin KSP10Y',
            'email' => $ddUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        // Ensure all 12 rank levels exist cleanly
        $ranksByLevel = [1 => $this->rankAdvisor, 2 => $this->rankSenior, 12 => $ddRank];
        foreach (range(3, 11) as $lvl) {
            $ranksByLevel[$lvl] = AgentRank::firstOrCreate(['level' => $lvl], ['code' => "RANK_{$lvl}", 'name' => "Rank {$lvl}", 'sort_order' => $lvl]);
        }

        $this->agent->update(['parent_agent_id' => $ddAgent->id]);

        $ksp10 = DepositScheme::firstOrCreate(
            ['code' => 'KSP10Y'],
            [
                'name' => 'Kissan Samrudhi Plan (KSP) 10 Year',
                'scheme_type' => DepositScheme::TYPE_FD,
                'payment_frequency' => 'yearly',
                'collection_frequency' => DepositScheme::FREQ_YEARLY,
                'commission_payout_frequency' => 'yearly',
                'tenure' => 10,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'interest_rate' => 0.00,
                'promotion_target_percentage' => 100.00,
                'ksp_configuration' => DepositScheme::getKspConfigForPeriod(10),
                'status' => DepositScheme::STATUS_ACTIVE,
            ]
        );

        $matrix = DepositScheme::getOfficialKspBenefitMatrix();
        foreach ($matrix as $yr => $levelRates) {
            foreach ($levelRates as $lvl => $pct) {
                $rank = $ranksByLevel[$lvl];
                DepositSchemeRankCommission::updateOrCreate(
                    ['deposit_scheme_id' => $ksp10->id, 'rank_id' => $rank->id, 'payout_year' => $yr],
                    ['commission_percentage' => $pct, 'is_eligible' => $pct > 0]
                );
                SchemeCommissionRule::updateOrCreate(
                    ['deposit_scheme_id' => $ksp10->id, 'rank_id' => $rank->id, 'year_number' => $yr],
                    [
                        'tenure_months' => 120,
                        'spot_commission_rate' => ($yr === 1 && $pct > 0) ? $pct : 0.000,
                        'regular_commission_rate' => ($yr > 1 && $pct > 0) ? $pct : 0.000,
                        'is_active' => $pct > 0,
                    ]
                );
            }
        }
        $ksp10->update(['promotion_target_percentage' => 100.00, 'total_commission_percentage' => 112.00]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_KSP10_'.uniqid(),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $ksp10->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 15000.00,
            'start_date' => Carbon::today(),
            'deposit_date' => Carbon::today(),
            'tenure' => 10,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'status' => Deposit::STATUS_APPROVED,
        ]);

        $comms = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // Years 1..9 have Direct + Combined Super Admin & Gap (18 rows); Year 10 has Direct FA only (1 row) = 19 rows
        $this->assertCount(19, $comms);
        $this->assertSame(100.00, (float) $ksp10->fresh()->promotion_target_percentage);

        // Total across all 10 years on ₹15,000 = 112% = ₹16,800.00
        $this->assertSame(16800.00, round((float) $comms->sum('calculated_amount'), 2));

        // Year 1: 30% = ₹4,500 (FA ₹1,800 + Combined Super Admin & Gap ₹2,700)
        $yr1 = $comms->where('payout_year', 1);
        $this->assertSame(4500.00, round((float) $yr1->sum('calculated_amount'), 2));

        // Year 10: FA 5% only = ₹750.00, Ranks 2..12 = 0%
        $yr10 = $comms->where('payout_year', 10);
        $this->assertCount(1, $yr10);
        $this->assertSame($this->agent->id, $yr10->first()->agent_id);
        $this->assertSame(750.00, (float) $yr10->first()->calculated_amount);
    }
}
