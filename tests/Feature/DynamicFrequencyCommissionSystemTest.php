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
use App\Models\Lead;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DynamicFrequencyCommissionSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $agentUser;

    protected Agent $agent;

    protected AgentRank $rank;

    protected Branch $branch;

    protected CommissionService $commissionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::factory()->create([
            'email' => 'sa_dyn_test_'.uniqid().'@test.com',
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_DYN_'.uniqid()],
            ['name' => 'Dynamic Branch Test', 'is_active' => true]
        );

        $this->rank = AgentRank::where('level', 1)->first() ?? AgentRank::create([
            'code' => 'L1_DYN_'.uniqid(),
            'name' => 'Level 1 Agent',
            'level' => 1,
            'sort_order' => 1,
        ]);

        $this->agentUser = User::factory()->create([
            'email' => 'ag_dyn_user_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
        ]);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'agent_id' => 'AG_DYN_'.uniqid(),
            'name' => 'Dynamic Test Agent',
            'phone' => '98'.rand(10000000, 99999999),
            'email' => 'agent_dyn_'.uniqid().'@test.com',
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => 'active',
            'created_by' => $this->superAdmin->id,
        ]);
    }

    protected function createCustomer(Agent $agent): Customer
    {
        return Customer::create([
            'customer_number' => 'CUST_DYN_'.uniqid(),
            'name' => 'Dynamic Test Customer',
            'customer_type' => 'INDIVIDUAL',
            'mobile' => '99'.rand(10000000, 99999999),
            'date_of_birth' => '1990-01-01',
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    /**
     * Test 1: Zero hardcoding of scheme names or types - works with arbitrary names and dynamic payment frequencies.
     */
    public function test_zero_hardcoded_scheme_names_and_dynamic_payment_frequency(): void
    {
        $customScheme = DepositScheme::create([
            'code' => 'SCH_PIGMY_'.uniqid(),
            'name' => 'Custom Pigmy Daily Savings 365',
            'scheme_type' => 'CUSTOM_PIGMY',
            'payment_frequency' => PaymentFrequency::Daily->value,
            'collection_frequency' => 'DAILY',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 6.50,
            'min_amount' => 100,
            'max_amount' => 50000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->assertEquals(PaymentFrequency::Daily, $customScheme->getPaymentFrequency());
        $this->assertTrue($customScheme->isRecurringFrequency());
        $this->assertEquals(365, $customScheme->getPaymentFrequency()->installmentsPerYear());

        $oneTimeScheme = DepositScheme::create([
            'code' => 'SCH_CG_'.uniqid(),
            'name' => 'Wealth Multiplying Certificate',
            'scheme_type' => 'CERTIFICATE_2026',
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => 'ONE_TIME',
            'tenure' => 36,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 10.00,
            'min_amount' => 25000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->assertEquals(PaymentFrequency::OneTime, $oneTimeScheme->getPaymentFrequency());
        $this->assertFalse($oneTimeScheme->isRecurringFrequency());
        $this->assertEquals(1, $oneTimeScheme->getPaymentFrequency()->installmentsPerYear());
    }

    /**
     * Test 2: First-Year deposit strictly creates separated Spot and Regular commissions.
     */
    public function test_first_year_deposit_creates_separated_spot_and_regular_commissions(): void
    {
        $scheme = DepositScheme::create([
            'code' => 'SCH_DYN_'.uniqid(),
            'name' => 'Special Dynamic Plan 1Y',
            'scheme_type' => 'SPECIAL',
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => 'ONE_TIME',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        // Create Year 1 rule: Spot = 2.5%, Regular = 5.0%
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 12,
            'spot_commission_rate' => 2.50,
            'regular_commission_rate' => 5.00,
            'is_active' => true,
        ]);

        $customer = $this->createCustomer($this->agent);
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_DYN_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'SPECIAL',
            'amount' => 100000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 108000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $createdCommissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(2, $createdCommissions);

        $spot = $createdCommissions->firstWhere('commission_type', CommissionType::Spot->value);
        $regular = $createdCommissions->firstWhere('commission_type', CommissionType::Regular->value);

        $this->assertNotNull($spot, 'Spot commission row was not created');
        $this->assertNotNull($regular, 'Regular commission row was not created');

        $this->assertEquals(100000.00, (float) $spot->base_amount);
        $this->assertEquals(2.50, (float) $spot->commission_rate);
        $this->assertEquals(2500.00, (float) $spot->commission_amount);
        $this->assertTrue($spot->isSpot());
        $this->assertFalse($spot->isRegular());

        $this->assertEquals(100000.00, (float) $regular->base_amount);
        $this->assertEquals(5.00, (float) $regular->commission_rate);
        $this->assertEquals(5000.00, (float) $regular->commission_amount);
        $this->assertTrue($regular->isRegular());
        $this->assertFalse($regular->isSpot());
    }

    /**
     * Test 3: Subsequent recurring installment only generates Regular commission for the policy year without second Spot.
     */
    public function test_subsequent_installment_only_generates_regular_commission(): void
    {
        $scheme = DepositScheme::create([
            'code' => 'SCH_RECUR_'.uniqid(),
            'name' => 'Recurring Dynamic Deposit 2Y',
            'scheme_type' => 'RECURRING',
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => 'MONTHLY',
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'min_amount' => 1000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        // Year 1: Spot = 3.0%, Regular = 4.0%
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 24,
            'spot_commission_rate' => 3.00,
            'regular_commission_rate' => 4.00,
            'is_active' => true,
        ]);

        // Year 2: Spot = 0.0%, Regular = 2.0%
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 2,
            'tenure_months' => 24,
            'spot_commission_rate' => 0.00,
            'regular_commission_rate' => 2.00,
            'is_active' => true,
        ]);

        $customer = $this->createCustomer($this->agent);
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_REC_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'RECURRING',
            'amount' => 5000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'maturity_date' => now()->addMonths(24)->toDateString(),
            'maturity_amount' => 130000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // First deposit: gets Spot (3%) and Regular (4%)
        $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // Now an installment arrives in Year 2 (month 14)
        $collection = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_'.uniqid(),
            'installment_number' => 14,
            'due_date' => now()->addMonths(14)->toDateString(),
            'due_amount' => 5000.00,
            'paid_amount' => 5000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $paymentYear2 = CollectionPayment::create([
            'deposit_collection_id' => $collection->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'amount' => 5000.00,
            'payment_date' => now()->addMonths(14)->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $this->superAdmin->id,
        ]);

        $installmentCommissions = $this->commissionService->processCollectionPaymentCommission($paymentYear2, $this->superAdmin);

        // Only Regular commission generated
        $this->assertCount(1, $installmentCommissions);
        $installmentComm = $installmentCommissions->first();
        $this->assertEquals(CommissionType::Regular->value, $installmentComm->commission_type);
        $this->assertEquals(2.00, (float) $installmentComm->commission_rate, 'Year 2 regular commission rate should apply');
        $this->assertEquals(100.00, (float) $installmentComm->commission_amount);
    }

    /**
     * Test 4: Idempotency guarantee prevents duplicate Spot and Regular commissions on retries.
     */
    public function test_idempotency_prevents_duplicate_commissions(): void
    {
        $scheme = DepositScheme::create([
            'code' => 'SCH_IDEMP_'.uniqid(),
            'name' => 'Idempotency Scheme',
            'scheme_type' => 'FD',
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => 'ONE_TIME',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'min_amount' => 1000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 12,
            'spot_commission_rate' => 1.50,
            'regular_commission_rate' => 3.00,
            'is_active' => true,
        ]);

        $customer = $this->createCustomer($this->agent);
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_IDEMP_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'FD',
            'amount' => 50000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 53500.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $firstRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(2, $firstRun);

        // Second run (simulating retry)
        $secondRun = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertCount(2, $secondRun);

        // Database total count for this deposit must strictly remain 2
        $dbCount = Commission::where('deposit_id', $deposit->id)->count();
        $this->assertEquals(2, $dbCount);
    }

    /**
     * Test 5: SuperAdmin scheme configuration saves payment_frequency and dynamic rules into scheme_commission_rules.
     */
    public function test_superadmin_can_save_payment_frequency_and_dynamic_rules(): void
    {
        $uniqueCode = 'TEST_SCH_'.rand(1000, 9999);
        $response = $this->actingAs($this->superAdmin)
            ->post(route('superadmin.fd-commissions.store'), [
                'name' => 'Super Dynamic Test Scheme',
                'code' => $uniqueCode,
                'scheme_type' => 'FD',
                'payment_frequency' => PaymentFrequency::Quarterly->value,
                'collection_frequency' => 'QUARTERLY',
                'interest_payout_frequency' => 'AT_MATURITY',
                'interest_rate' => 8.50,
                'senior_citizen_extra_rate' => 0.50,
                'tenure' => 12,
                'tenure_unit' => 'MONTHS',
                'min_amount' => 5000,
                'status' => 'ACTIVE',
                'payout_year' => 1,
                'ranks' => [
                    0 => [
                        'rank_id' => $this->rank->id,
                        'is_eligible' => '1',
                        'spot_commission_rate' => 1.75,
                        'commission_percentage' => 4.25,
                    ],
                ],
            ]);

        $response->assertSessionHasNoErrors();

        $savedScheme = DepositScheme::where('code', $uniqueCode)->first();
        $this->assertNotNull($savedScheme);
        $this->assertEquals(PaymentFrequency::Quarterly->value, $savedScheme->payment_frequency);

        $savedRule = SchemeCommissionRule::where('deposit_scheme_id', $savedScheme->id)
            ->where('rank_id', $this->rank->id)
            ->where('year_number', 1)
            ->first();

        $this->assertNotNull($savedRule, 'Scheme commission rule was not persisted');
        $this->assertEquals(1.75, (float) $savedRule->spot_commission_rate);
        $this->assertEquals(4.25, (float) $savedRule->regular_commission_rate);
    }

    /**
     * Test 6: Agent Dashboard separates Spot and Regular KPIs (Paid vs Pending) and supports filtering.
     */
    public function test_agent_dashboard_separates_spot_and_regular_kpis_and_filter(): void
    {
        $scheme = DepositScheme::create([
            'code' => 'SCH_DASH_'.uniqid(),
            'name' => 'Dashboard Test Scheme',
            'scheme_type' => 'FD',
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => 'ONE_TIME',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        $customer = $this->createCustomer($this->agent);
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_DASH_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'FD',
            'amount' => 100000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 107000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // Create Paid Spot Commission
        Commission::create([
            'commission_number' => 'COMM_SPOT_'.uniqid(),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => CommissionType::Spot->value,
            'base_amount' => 100000.00,
            'commission_rate' => 2.00,
            'commission_amount' => 2000.00,
            'status' => Commission::STATUS_PAID,
            'paid_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        // Create Pending Regular Commission
        Commission::create([
            'commission_number' => 'COMM_REG_'.uniqid(),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => CommissionType::Regular->value,
            'base_amount' => 100000.00,
            'commission_rate' => 5.00,
            'commission_amount' => 5000.00,
            'status' => Commission::STATUS_PENDING,
            'created_by' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->agentUser)->get(route('agent.dashboard'));
        $response->assertOk();
        $response->assertSee('Spot Commission');
        $response->assertSee('Regular Commission');

        // Test filter
        $spotFilterResponse = $this->actingAs($this->agentUser)
            ->get(route('agent.dashboard', ['commission_type' => 'spot']));
        $spotFilterResponse->assertOk();
    }

    /**
     * Test 7: Real-world user scenario - FD (one-time), RD (monthly), Kisan (yearly) with separate Year 1 Spot Commissions.
     */
    public function test_rd_monthly_fd_onetime_kisan_yearly_frequency_and_spot_separation(): void
    {
        $customer = $this->createCustomer($this->agent);

        // ─── 1. FD: One-Time Payment, One-Time Commission + Year 1 Spot Commission ───
        $fdScheme = DepositScheme::create([
            'code' => 'SCH_FD_'.uniqid(),
            'name' => 'Fixed Deposit 1 Year',
            'scheme_type' => 'FD',
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => 'ONE_TIME',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 9.00,
            'min_amount' => 10000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $fdScheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 12,
            'spot_commission_rate' => 2.00, // 2% Spot
            'regular_commission_rate' => 6.00, // 6% Regular
            'is_active' => true,
        ]);

        $fdDeposit = Deposit::create([
            'deposit_number' => 'DEP_FD_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $fdScheme->id,
            'deposit_type' => 'FD',
            'amount' => 100000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 9.00,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 109000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $fdCommissions = $this->commissionService->calculateAndCreateForDeposit($fdDeposit, $this->superAdmin);
        $this->assertCount(2, $fdCommissions);

        $fdSpot = $fdCommissions->firstWhere('commission_type', CommissionType::Spot->value);
        $fdRegular = $fdCommissions->firstWhere('commission_type', CommissionType::Regular->value);

        $this->assertNotNull($fdSpot);
        $this->assertEquals(2000.00, (float) $fdSpot->commission_amount);
        $this->assertNotNull($fdRegular);
        $this->assertEquals(6000.00, (float) $fdRegular->commission_amount);

        // ─── 2. RD: Monthly Payment, Monthly Commission + Year 1 Spot Commission ───
        $rdScheme = DepositScheme::create([
            'code' => 'SCH_RD_'.uniqid(),
            'name' => 'Recurring Deposit Monthly 2Y',
            'scheme_type' => 'RD',
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => 'MONTHLY',
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $rdScheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 24,
            'spot_commission_rate' => 3.00, // 3% Spot in Year 1
            'regular_commission_rate' => 4.00, // 4% Regular per month in Year 1
            'is_active' => true,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $rdScheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 2,
            'tenure_months' => 24,
            'spot_commission_rate' => 0.00, // No spot in Year 2
            'regular_commission_rate' => 2.00, // 2% Regular per month in Year 2
            'is_active' => true,
        ]);

        $rdDeposit = Deposit::create([
            'deposit_number' => 'DEP_RD_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $rdScheme->id,
            'deposit_type' => 'RD',
            'amount' => 5000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'maturity_date' => now()->addMonths(24)->toDateString(),
            'maturity_amount' => 130000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // Month 1 Collection via generateForCollection (Year 1 = Full Spot):
        $rdCollectionMonth1 = DepositCollection::create([
            'deposit_id' => $rdDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_RD1_'.uniqid(),
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 5000.00,
            'paid_amount' => 5000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdCommMonth1 = $this->commissionService->generateForCollection($rdCollectionMonth1, null, $this->superAdmin);
        $this->assertEquals(CommissionType::Spot->value, $rdCommMonth1->commission_type);
        $this->assertEquals(150.00, (float) $rdCommMonth1->commission_amount); // 3% Spot of 5000

        // Month 2 Collection (still Year 1 -> Spot Commission):
        $rdCollectionMonth2 = DepositCollection::create([
            'deposit_id' => $rdDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_RD2_'.uniqid(),
            'installment_number' => 2,
            'due_date' => now()->addMonth()->toDateString(),
            'due_amount' => 5000.00,
            'paid_amount' => 5000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdCommMonth2 = $this->commissionService->generateForCollection($rdCollectionMonth2, null, $this->superAdmin);
        $this->assertEquals(CommissionType::Spot->value, $rdCommMonth2->commission_type);
        $this->assertEquals(150.00, (float) $rdCommMonth2->commission_amount); // 3% Spot of 5000

        // Both Month 1 and Month 2 in Year 1 are Spot Commissions
        $rdSpotCount = Commission::where('deposit_id', $rdDeposit->id)
            ->where('commission_type', CommissionType::Spot->value)
            ->count();
        $this->assertEquals(2, $rdSpotCount);

        // Month 15 Collection (Year 2 -> Regular Commission):
        $rdCollectionMonth15 = DepositCollection::create([
            'deposit_id' => $rdDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_RD15_'.uniqid(),
            'installment_number' => 15,
            'due_date' => now()->addMonths(14)->toDateString(),
            'due_amount' => 5000.00,
            'paid_amount' => 5000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdCommMonth15 = $this->commissionService->generateForCollection($rdCollectionMonth15, null, $this->superAdmin);
        $this->assertEquals(CommissionType::Regular->value, $rdCommMonth15->commission_type);
        $this->assertEquals(2, (int) $rdCommMonth15->payout_year);
        $this->assertEquals(100.00, (float) $rdCommMonth15->commission_amount); // 2% Regular of 5000 in Year 2

        // ─── 3. Kisan: Yearly Payment, Yearly Commission (Year 1 = Spot, Year 2+ = Regular) ───
        $kisanScheme = DepositScheme::create([
            'code' => 'SCH_KISAN_'.uniqid(),
            'name' => 'Kisan Vikas Deposit Annual 3Y',
            'scheme_type' => 'KISAN',
            'payment_frequency' => PaymentFrequency::Yearly->value,
            'collection_frequency' => 'YEARLY',
            'tenure' => 36,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 9.50,
            'min_amount' => 20000,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $kisanScheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 1,
            'tenure_months' => 36,
            'spot_commission_rate' => 5.00, // 5% Spot in Year 1
            'regular_commission_rate' => 0.00,
            'is_active' => true,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $kisanScheme->id,
            'rank_id' => $this->rank->id,
            'year_number' => 2,
            'tenure_months' => 36,
            'spot_commission_rate' => 0.00,
            'regular_commission_rate' => 3.00, // 3% Yearly Regular in Year 2
            'is_active' => true,
        ]);

        $kisanDeposit = Deposit::create([
            'deposit_number' => 'DEP_KISAN_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $kisanScheme->id,
            'deposit_type' => 'KISAN',
            'amount' => 50000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 36,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 9.50,
            'maturity_date' => now()->addMonths(36)->toDateString(),
            'maturity_amount' => 200000.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // Year 1 Kisan Installment -> Spot Commission:
        $kisanCollectionYear1 = DepositCollection::create([
            'deposit_id' => $kisanDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_K1_'.uniqid(),
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 50000.00,
            'paid_amount' => 50000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $kisanCommYear1 = $this->commissionService->generateForCollection($kisanCollectionYear1, null, $this->superAdmin);
        $this->assertEquals(CommissionType::Spot->value, $kisanCommYear1->commission_type);
        $this->assertEquals(2500.00, (float) $kisanCommYear1->commission_amount); // 5% Spot of 50000
        $this->assertEquals(1, (int) $kisanCommYear1->payout_year);

        // Year 2 Kisan Installment (installment #2 for yearly frequency = Year 2 -> Regular Commission):
        $kisanCollectionYear2 = DepositCollection::create([
            'deposit_id' => $kisanDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collection_number' => 'COL_K2_'.uniqid(),
            'installment_number' => 2,
            'due_date' => now()->addYear()->toDateString(),
            'due_amount' => 50000.00,
            'paid_amount' => 50000.00,
            'status' => DepositCollection::STATUS_PAID,
            'created_by' => $this->superAdmin->id,
        ]);

        $kisanCommYear2 = $this->commissionService->generateForCollection($kisanCollectionYear2, null, $this->superAdmin);
        $this->assertEquals(CommissionType::Regular->value, $kisanCommYear2->commission_type);
        $this->assertEquals(2, (int) $kisanCommYear2->payout_year);
        $this->assertEquals(1500.00, (float) $kisanCommYear2->commission_amount); // 3% Regular of 50000 in Year 2

        // Spot count for Kisan must remain 1 (Year 1 only)
        $kisanSpotCount = Commission::where('deposit_id', $kisanDeposit->id)
            ->where('commission_type', CommissionType::Spot->value)
            ->count();
        $this->assertEquals(1, $kisanSpotCount);
    }

    /**
     * Test 8: Real flow - RD 1st Year (all 12 months) is Full Spot Commission; 2nd Year (Month 13+) is Regular Commission;
     * FD pays commission only once at opening.
     */
    public function test_rd_commission_follows_monthly_collections_and_fd_is_paid_once(): void
    {
        $customer = $this->createCustomer($this->agent);

        // ─── RD: Year 1 (12 months) = Full Spot (3%), Year 2 (Month 13+) = Regular (2%) ───
        $rdScheme = $this->createSchemeWithRules('RD Monthly', PaymentFrequency::Monthly, 24, [
            1 => ['spot' => 3.00, 'regular' => 0.00],
            2 => ['spot' => 0.00, 'regular' => 2.00],
        ]);
        $rdDeposit = $this->createDepositFor($customer, $rdScheme, 5000.00, 24);

        // Opening RD 2Y creates full upfront 24-month breakdown:
        // Year 1 (Months 1-12) = 12 Spot Commissions (3% of ₹5,000 = ₹150/month)
        // Year 2 (Months 13-24) = 12 Regular Commissions (2% of ₹5,000 = ₹100/month)
        $opening = $this->commissionService->calculateAndCreateForDeposit($rdDeposit, $this->superAdmin);
        $this->assertCount(24, $opening);
        $this->assertCount(12, $opening->where('payout_year', 1)->where('commission_type', 'spot'));
        $this->assertCount(12, $opening->where('payout_year', 2)->where('commission_type', 'regular'));

        $openingSpot = $opening->sortBy('period')->firstWhere('commission_type', 'spot');
        $this->assertNotNull($openingSpot);
        $this->assertEquals(150.00, (float) $openingSpot->commission_amount);
        $this->assertEquals(1, (int) $openingSpot->payout_year);

        // Installment #1 collection marked PAID -> links Month 1 Spot commission (idempotent, no duplicate)
        $month1 = $this->createDueCollection($rdDeposit, 1, now());
        $month1->update(['paid_amount' => 5000.00, 'status' => DepositCollection::STATUS_PAID]);
        $this->assertEquals(12, Commission::where('deposit_id', $rdDeposit->id)->where('commission_type', 'spot')->count());
        $this->assertEquals($month1->id, $openingSpot->fresh()->deposit_collection_id);

        // Months 2..12 marked PAID -> link remaining Year 1 Spot slots without creating duplicates
        for ($installment = 2; $installment <= 12; $installment++) {
            $this->createDueCollection($rdDeposit, $installment, now()->addMonthsNoOverflow($installment - 1))
                ->update(['paid_amount' => 5000.00, 'status' => DepositCollection::STATUS_PAID]);
        }
        $this->assertEquals(12, Commission::where('deposit_id', $rdDeposit->id)->where('commission_type', 'spot')->count());
        $this->assertEquals(12, Commission::where('deposit_id', $rdDeposit->id)->where('commission_type', 'regular')->count());

        // Month 13 = Year 2 -> links Month 13 Regular Commission at Year 2 rate (2% = ₹100) without duplicating
        $month13 = $this->createDueCollection($rdDeposit, 13, now()->addMonthsNoOverflow(12));
        $month13->update(['paid_amount' => 5000.00, 'status' => DepositCollection::STATUS_PAID]);
        $year2Comm = Commission::where('deposit_collection_id', $month13->id)->where('commission_type', 'regular')->first();
        $this->assertNotNull($year2Comm);
        $this->assertEquals(2, (int) $year2Comm->payout_year);
        $this->assertEquals(100.00, (float) $year2Comm->commission_amount);

        // Totals remain exact (12 Year-1 Spot + 12 Year-2 Regular = 24 entries)
        $this->assertEquals(12, Commission::where('deposit_id', $rdDeposit->id)->where('commission_type', 'spot')->count());
        $this->assertEquals(12, Commission::where('deposit_id', $rdDeposit->id)->where('commission_type', 'regular')->count());

        // ─── FD: one-time payment -> one-time Spot commission ───
        $fdScheme = $this->createSchemeWithRules('FD One Time', PaymentFrequency::OneTime, 12, [
            1 => ['spot' => 2.00, 'regular' => 0.00],
        ]);
        $fdDeposit = $this->createDepositFor($customer, $fdScheme, 100000.00, 12);
        $this->commissionService->calculateAndCreateForDeposit($fdDeposit, $this->superAdmin);

        $this->createDueCollection($fdDeposit, 1, now())
            ->update(['paid_amount' => 100000.00, 'status' => DepositCollection::STATUS_PAID]);

        $this->assertEquals(1, Commission::where('deposit_id', $fdDeposit->id)->where('commission_type', 'spot')->count());
        $this->assertEquals(0, Commission::where('deposit_id', $fdDeposit->id)->where('commission_type', 'regular')->count());
    }

    public function test_rd_two_year_lead_conversion_generates_12_spot_and_12_regular_monthly_commissions_with_detailed_month_views(): void
    {
        $customer = $this->createCustomer($this->agent);

        $rd2Y = DepositScheme::create([
            'code' => 'RD2Y_TEST_'.uniqid(),
            'name' => 'RD 2 Year Monthly Plan',
            'scheme_type' => DepositScheme::TYPE_RD,
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => PaymentFrequency::Monthly->value,
            'min_amount' => 500,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        SchemeCommissionRule::create([
            'deposit_scheme_id' => $rd2Y->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 1,
            'spot_commission_rate' => 12.000,
            'regular_commission_rate' => 0.000,
            'is_active' => true,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $rd2Y->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 2,
            'spot_commission_rate' => 0.000,
            'regular_commission_rate' => 6.000,
            'is_active' => true,
        ]);

        // 1. Agent adds a lead interested in RD 2 Year
        $this->actingAs($this->agentUser)->post(route('agent.leads.store'), [
            'branch_id' => $this->branch->id,
            'status' => Lead::STATUS_INTERESTED,
            'name' => 'RD Two Year Lead Customer',
            'mobile' => '98'.rand(10000000, 99999999),
            'interested_scheme_id' => $rd2Y->id,
            'expected_amount' => 5000.00,
        ])->assertRedirect();

        $lead = Lead::where('agent_id', $this->agent->id)->latest('id')->firstOrFail();

        // 2. Lead converts into active RD 2-Year deposit (₹5,000/mo for 2 Years)
        $this->actingAs($this->superAdmin)->post(route('admin.deposits.store'), [
            'customer_id' => $customer->id,
            'lead_id' => $lead->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $rd2Y->id,
            'amount' => 5000.00,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'start_date' => '2026-11-19',
            'status_action' => 'active',
        ])->assertRedirect();

        $deposit = Deposit::where('deposit_scheme_id', $rd2Y->id)->latest('id')->firstOrFail();

        $directComms = Commission::where('deposit_id', $deposit->id)
            ->where('agent_id', $this->agent->id)
            ->where('is_override', false)
            ->orderBy('payout_year')
            ->orderBy('period')
            ->get();

        // Exactly 24 monthly commissions: 12 Spot (Year 1 = ₹600/mo) + 12 Regular (Year 2 = ₹300/mo)
        $this->assertCount(24, $directComms);

        $yr1Spot = $directComms->where('payout_year', 1)->values();
        $yr2Reg = $directComms->where('payout_year', 2)->values();
        $this->assertCount(12, $yr1Spot);
        $this->assertCount(12, $yr2Reg);

        $this->assertTrue($yr1Spot->every(fn ($c) => $c->commission_type === 'spot' && (float) $c->commission_amount === 600.00));
        $this->assertTrue($yr2Reg->every(fn ($c) => $c->commission_type === 'regular' && (float) $c->commission_amount === 300.00));
        $this->assertSame('2026-11', $yr1Spot->first()->period);
        $this->assertSame('2027-10', $yr1Spot->last()->period);
        $this->assertSame('2027-11', $yr2Reg->first()->period);
        $this->assertSame('2028-10', $yr2Reg->last()->period);

        // 3. Detailed month-based commission display across Admin & Agent views
        $depositShow = $this->actingAs($this->superAdmin)->get(route('admin.deposits.show', $deposit));
        $depositShow->assertOk();
        $depositShow->assertSee('Monthly Commission Schedule (Month-Based)');
        $depositShow->assertSee('Month 1');
        $depositShow->assertSee('Month 12');
        $depositShow->assertSee('Month 13');
        $depositShow->assertSee('Month 24');
        $depositShow->assertSee('7,200.00');
        $depositShow->assertSee('3,600.00');

        $commIndex = $this->actingAs($this->superAdmin)->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]));
        $commIndex->assertOk();
        $commIndex->assertSee('Month 1');
        $commIndex->assertSee('Month 24');

        $adminLeadShow = $this->actingAs($this->superAdmin)->get(route('admin.leads.show', $lead));
        $adminLeadShow->assertOk();
        $adminLeadShow->assertSee('Month 1');
        $adminLeadShow->assertSee('Month 24');
        $adminLeadShow->assertSee('7,200.00');

        $agentLeadShow = $this->actingAs($this->agentUser)->get(route('agent.leads.show', $lead));
        $agentLeadShow->assertOk();
        $agentLeadShow->assertSee('Month 1');
        $agentLeadShow->assertSee('Month 24');

        $agentDash = $this->actingAs($this->agentUser)->get(route('agent.dashboard'));
        $agentDash->assertOk();
        $agentDash->assertSee('Month 1');
    }

    public function test_fd_one_time_and_kisan_two_year_yearly_commissions_generate_without_monthly_splitting(): void
    {
        $customer = $this->createCustomer($this->agent);

        // 1. FD 2-Year (One-Time Payment -> One-Time Commission, never monthly)
        $fd2Y = DepositScheme::create([
            'code' => 'FD2Y_TEST_'.uniqid(),
            'name' => 'FD 2 Year One-Time Plan',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::OneTime->value,
            'min_amount' => 5000,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $fd2Y->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 2,
            'spot_commission_rate' => 0.000,
            'regular_commission_rate' => 2.000,
            'is_active' => true,
        ]);
        $fdDeposit = $this->createDepositFor($customer, $fd2Y, 100000.00, 24);
        $fdComms = $this->commissionService->calculateAndCreateForDeposit($fdDeposit, $this->superAdmin);
        $this->assertCount(1, $fdComms);
        $this->assertSame('regular', $fdComms->first()->commission_type);
        $this->assertEquals(2000.00, (float) $fdComms->first()->commission_amount);

        // 2. Kisan (KSP) 2-Year (Yearly Payment -> Year 1 Spot + Year 2 Yearly Regular, NO monthly)
        $ksp2Y = DepositScheme::create([
            'code' => 'KSP2Y_TEST_'.uniqid(),
            'name' => 'Kissan Samrudhi Plan (KSP) 2 Year',
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => PaymentFrequency::Yearly->value,
            'collection_frequency' => DepositScheme::FREQ_YEARLY,
            'commission_payout_frequency' => PaymentFrequency::Yearly->value,
            'min_amount' => 15000,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'ksp_configuration' => DepositScheme::getKspConfigForPeriod(2),
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $ksp2Y->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 1,
            'spot_commission_rate' => 1.000,
            'regular_commission_rate' => 0.000,
            'is_active' => true,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $ksp2Y->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 2,
            'spot_commission_rate' => 0.000,
            'regular_commission_rate' => 2.000,
            'is_active' => true,
        ]);

        $kspDeposit = $this->createDepositFor($customer, $ksp2Y, 15000.00, 24);
        $kspComms = $this->commissionService->calculateAndCreateForDeposit($kspDeposit, $this->superAdmin)
            ->where('agent_id', $this->agent->id)
            ->where('is_override', false)
            ->sortBy('payout_year')
            ->values();

        // Exact 2 yearly entries: Year 1 Spot (₹150) + Year 2 Yearly Regular (₹300), NO monthly splitting
        $this->assertCount(2, $kspComms);
        $this->assertSame('spot', $kspComms[0]->commission_type);
        $this->assertEquals(1, (int) $kspComms[0]->payout_year);
        $this->assertEquals(150.00, (float) $kspComms[0]->commission_amount);

        $this->assertSame('regular', $kspComms[1]->commission_type);
        $this->assertEquals(2, (int) $kspComms[1]->payout_year);
        $this->assertEquals(300.00, (float) $kspComms[1]->commission_amount);

        $kspShow = $this->actingAs($this->superAdmin)->get(route('admin.deposits.show', $kspDeposit));
        $kspShow->assertOk();
        $kspShow->assertSee('Yearly Commission Schedule (No Monthly)');
        $kspShow->assertDontSee('Month 1 ');
    }

    public function test_superadmin_edit_shows_all_year_tabs_for_multiyear_recurring_scheme_even_with_single_year_rule(): void
    {
        $scheme = DepositScheme::create([
            'code' => 'RD2Y_TAB_'.uniqid(),
            'name' => 'RD 2 Year Legacy Rule Scheme',
            'scheme_type' => DepositScheme::TYPE_RD,
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'commission_payout_frequency' => PaymentFrequency::Monthly->value,
            'min_amount' => 500,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.50,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Only Year 2 exists initially (legacy DB scenario)
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'payout_year' => 2,
            'commission_percentage' => 6.00,
            'is_eligible' => true,
        ]);
        SchemeCommissionRule::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'tenure_months' => 24,
            'year_number' => 2,
            'spot_commission_rate' => 0.000,
            'regular_commission_rate' => 6.000,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('superadmin.fd-commissions.edit', $scheme));
        $response->assertOk();
        $response->assertSee('id="yearSelectionCard"', false);
        $response->assertViewHas('activeYears', [1, 2]);
    }

    /**
     * @param  array<int, array{spot: float, regular: float}>  $ratesByYear
     */
    protected function createSchemeWithRules(string $name, PaymentFrequency $frequency, int $tenureMonths, array $ratesByYear): DepositScheme
    {
        $scheme = DepositScheme::create([
            'code' => 'SCH_'.strtoupper(substr(md5(uniqid('', true)), 0, 10)),
            'name' => $name,
            'scheme_type' => 'CUSTOM',
            'payment_frequency' => $frequency->value,
            'collection_frequency' => strtoupper($frequency->value),
            'tenure' => $tenureMonths,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'min_amount' => 100,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        foreach ($ratesByYear as $year => $rates) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->rank->id,
                'year_number' => $year,
                'tenure_months' => $tenureMonths,
                'spot_commission_rate' => $rates['spot'],
                'regular_commission_rate' => $rates['regular'],
                'is_active' => true,
            ]);
        }

        return $scheme;
    }

    protected function createDepositFor(Customer $customer, DepositScheme $scheme, float $amount, int $tenureMonths): Deposit
    {
        return Deposit::create([
            'deposit_number' => 'DEP_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'amount' => $amount,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => $tenureMonths,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'maturity_date' => now()->addMonths($tenureMonths)->toDateString(),
            'maturity_amount' => $amount * 1.1,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    protected function createDueCollection(Deposit $deposit, int $installment, CarbonInterface $dueDate): DepositCollection
    {
        return DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'branch_id' => $deposit->branch_id,
            'agent_id' => $deposit->agent_id,
            'installment_number' => $installment,
            'due_date' => $dueDate->toDateString(),
            'due_amount' => (float) $deposit->amount,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);
    }
}
