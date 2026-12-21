<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Role;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SuperAdminDeputyDirectorAgentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_super_admin_dynamically_receives_deputy_director_agent_profile(): void
    {
        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], [
            'name' => 'Super Admin',
            'description' => 'Super Administrator',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'name' => 'Test Dynamically Super Admin',
            'email' => 'test_dyn_superadmin@multicred.com',
            'branch_id' => null,
        ]);
        $user->roles()->attach($superAdminRole->id);

        $agent = $user->ensureSuperAdminAgentProfile();

        $this->assertNotNull($agent);
        $this->assertEquals($user->id, $agent->user_id);
        $this->assertEquals('active', $agent->status);
        $this->assertNull($agent->branch_id);

        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $this->assertNotNull($ddRank);
        $this->assertEquals((int) $ddRank->id, (int) $agent->rank_id);
    }

    public function test_super_admin_agent_profile_accessor_dynamically_resolves_and_creates_if_missing(): void
    {
        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], [
            'name' => 'Super Admin',
            'description' => 'Super Administrator',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'name' => 'Test Accessor Super Admin',
            'email' => 'test_accessor_superadmin@multicred.com',
            'branch_id' => null,
        ]);
        $user->roles()->attach($superAdminRole->id);

        // Before accessing, ensure no agent exists for this user yet
        Agent::where('user_id', $user->id)->delete();

        // Access via dynamic relation property
        $agent = $user->agentProfile;

        $this->assertNotNull($agent);
        $this->assertEquals('active', $agent->status);
        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $this->assertEquals((int) $ddRank->id, (int) $agent->rank_id);
    }

    public function test_ensure_super_admin_agent_profile_reconciles_rank_if_altered(): void
    {
        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], [
            'name' => 'Super Admin',
            'description' => 'Super Administrator',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'name' => 'Test Reconcile Super Admin',
            'email' => 'test_reconcile_superadmin@multicred.com',
            'branch_id' => null,
        ]);
        $user->roles()->attach($superAdminRole->id);

        $agent = $user->ensureSuperAdminAgentProfile();

        // Artificially change rank to rank 1 (Facilitator)
        $rank1 = CareerLevel::where('level', 1)->first();
        $agent->update(['rank_id' => $rank1->id, 'status' => 'inactive']);

        // Call ensure
        $reconciled = $user->ensureSuperAdminAgentProfile();

        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $this->assertEquals((int) $ddRank->id, (int) $reconciled->rank_id);
        $this->assertEquals('active', $reconciled->status);
    }

    public function test_super_admin_deputy_director_can_source_deposit_and_appears_in_deposit_create(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $agent = $superAdmin->ensureSuperAdminAgentProfile();

        $branch = Branch::first() ?? Branch::create([
            'name' => 'Test Head Office Branch',
            'code' => 'THOB',
            'is_active' => true,
        ]);

        $scheme = DepositScheme::active()->first();
        if (! $scheme) {
            $scheme = DepositScheme::create([
                'name' => 'Fixed Deposit 12M Test',
                'code' => 'FD12M_TEST',
                'scheme_type' => DepositScheme::TYPE_FD,
                'min_amount' => 1000,
                'max_amount' => 10000000,
                'tenure' => 12,
                'tenure_unit' => 'MONTHS',
                'interest_rate' => 8.50,
                'status' => 'active',
            ]);
        }

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Direct SuperAdmin Client',
            'mobile' => '9888877777',
            'customer_type' => 'individual',
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('admin.deposits.create'));
        $response->assertStatus(200);
        $response->assertSee($agent->name);
        $response->assertSee('Deputy Director');

        $depositData = [
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $scheme->id,
            'amount' => 100000,
            'start_date' => now()->toDateString(),
            'status' => Deposit::STATUS_ACTIVE,
            'submit_as_active' => 1,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
        ];

        $storeResponse = $this->actingAs($superAdmin)->post(route('admin.deposits.store'), $depositData);
        $storeResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('deposits', [
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_agent_created_without_explicit_parent_defaults_to_deputy_director(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $ddAgent = $superAdmin->ensureSuperAdminAgentProfile();
        $rank1 = CareerLevel::where('level', 1)->first();

        $payload = [
            'name' => 'Direct Recruit Under DD',
            'email' => 'direct_recruit_dd_'.uniqid().'@multicred.com',
            'phone' => '9876543210',
            'rank_id' => $rank1->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            // Notice: parent_agent_id is omitted/blank
        ];

        $response = $this->actingAs($superAdmin)->post(route('admin.agents.store'), $payload);
        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.agents.index'));

        $createdAgent = Agent::where('email', $payload['email'])->first();
        $this->assertNotNull($createdAgent);
        $this->assertEquals((int) $ddAgent->id, (int) $createdAgent->parent_agent_id);
    }

    public function test_deputy_director_gets_allotted_commission_percentage_on_downline_agent_deposit(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $ddAgent = $superAdmin->ensureSuperAdminAgentProfile();
        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $rank1 = CareerLevel::where('level', 1)->first();

        $branch = Branch::first() ?? Branch::create(['name' => 'Comm Branch', 'code' => 'CB01', 'is_active' => true]);

        // Create downline agent under DD
        $facilitator = Agent::create([
            'name' => 'Facilitator Under DD',
            'agent_id' => 'FAC_'.uniqid(),
            'member_code' => 'FAC_'.uniqid(),
            'email' => 'fac_under_dd_'.uniqid().'@test.com',
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank1->id,
            'parent_agent_id' => $ddAgent->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        // Create or find scheme with configured rank commissions for Facilitator and Deputy Director
        $scheme = DepositScheme::create([
            'name' => 'FD DD Commission Test Scheme '.uniqid(),
            'code' => 'SCH_DD_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'status' => 'active',
            'total_commission_percentage' => 12.50,
        ]);

        // Facilitator gets 10%, Deputy Director gets 2.5%
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $rank1->id,
            'payout_year' => 1,
            'commission_percentage' => 10.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $ddRank->id,
            'payout_year' => 1,
            'commission_percentage' => 2.50,
            'is_eligible' => true,
        ]);

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Client of Facilitator',
            'mobile' => '98'.rand(10000000, 99999999),
            'customer_type' => 'individual',
            'branch_id' => $branch->id,
            'agent_id' => $facilitator->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_DD_TEST_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $facilitator->id,
            'deposit_scheme_id' => $scheme->id,
            'amount' => 100000, // ₹1,00,000
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => Deposit::STATUS_ACTIVE,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $superAdmin);

        // 1. Facilitator gets 10% = ₹10,000
        $facComm = $commissions->where('agent_id', $facilitator->id)->first();
        $this->assertNotNull($facComm);
        $this->assertEquals(10000.00, (float) $facComm->commission_amount);
        $this->assertEquals(10.00, (float) $facComm->rate);

        // 2. Deputy Director (Super Admin) gets allotted percentage: 2.5% = ₹2,500
        $ddComm = $commissions->where('agent_id', $ddAgent->id)->first();
        $this->assertNotNull($ddComm);
        $this->assertEquals(2500.00, (float) $ddComm->commission_amount);
        $this->assertEquals(2.50, (float) $ddComm->rate);
        $this->assertEquals(Commission::STATUS_PENDING, $ddComm->status);
    }

    public function test_deputy_director_is_top_in_agent_tree_view(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $ddAgent = $superAdmin->ensureSuperAdminAgentProfile();

        $response = $this->actingAs($superAdmin)->get(route('admin.agents.index', ['view' => 'tree']));
        $response->assertOk();
        $response->assertSee('agentHierarchyTree', false);
        $response->assertSee($ddAgent->name);
        $response->assertSee('Deputy Director');
    }

    public function test_deputy_director_gets_allotted_commission_even_if_agent_has_no_parent_in_tree(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $ddAgent = $superAdmin->ensureSuperAdminAgentProfile();
        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $rank1 = CareerLevel::where('level', 1)->first();

        $branch = Branch::first() ?? Branch::create(['name' => 'Root Agent Branch', 'code' => 'RAB01', 'is_active' => true]);

        // Agent with NULL parent_agent_id (not connected to DD in direct upline pointers)
        $rootAgent = Agent::create([
            'name' => 'Root Agent Without Parent',
            'agent_id' => 'ROOT_'.uniqid(),
            'member_code' => 'ROOT_'.uniqid(),
            'email' => 'root_noparent_'.uniqid().'@test.com',
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank1->id,
            'parent_agent_id' => null,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $scheme = DepositScheme::create([
            'name' => 'FD Root Agent Scheme '.uniqid(),
            'code' => 'SCH_ROOT_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'status' => 'active',
            'total_commission_percentage' => 12.00,
        ]);

        // Facilitator gets 8%, Deputy Director gets 2%
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $rank1->id,
            'payout_year' => 1,
            'commission_percentage' => 8.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $ddRank->id,
            'payout_year' => 1,
            'commission_percentage' => 2.00,
            'is_eligible' => true,
        ]);

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Customer of Root Agent',
            'mobile' => '98'.rand(10000000, 99999999),
            'customer_type' => 'individual',
            'branch_id' => $branch->id,
            'agent_id' => $rootAgent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_ROOT_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $rootAgent->id,
            'deposit_scheme_id' => $scheme->id,
            'amount' => 200000, // ₹2,00,000
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => Deposit::STATUS_ACTIVE,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $superAdmin);

        // 1. Root agent gets direct commission: 8% of 2,00,000 = ₹16,000
        $agentComm = $commissions->where('agent_id', $rootAgent->id)->first();
        $this->assertNotNull($agentComm);
        $this->assertEquals(16000.00, (float) $agentComm->commission_amount);
        $this->assertEquals(8.00, (float) $agentComm->rate);

        // 2. Deputy Director (Super Admin) at apex STILL gets allotted percentage: 2% of 2,00,000 = ₹4,000
        $ddComm = $commissions->where('agent_id', $ddAgent->id)->first();
        $this->assertNotNull($ddComm);
        $this->assertEquals(4000.00, (float) $ddComm->commission_amount);
        $this->assertEquals(2.00, (float) $ddComm->rate);
    }

    public function test_deputy_director_gets_override_when_intermediate_upline_chain_terminates_before_dd(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        $ddAgent = $superAdmin->ensureSuperAdminAgentProfile();
        $ddRank = CareerLevel::where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR')->first();
        $rank1 = CareerLevel::where('level', 1)->first(); // Facilitator
        $rank2 = CareerLevel::where('level', 2)->first(); // Field Officer

        $branch = Branch::first() ?? Branch::create(['name' => 'Chain Branch', 'code' => 'CHB01', 'is_active' => true]);

        // Intermediate upline with parent = null (does not reach DD directly)
        $fieldOfficer = Agent::create([
            'name' => 'Field Officer Upline',
            'agent_id' => 'FO_'.uniqid(),
            'member_code' => 'FO_'.uniqid(),
            'email' => 'fo_upline_'.uniqid().'@test.com',
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank2->id,
            'parent_agent_id' => null,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        // Direct agent under Field Officer
        $facilitator = Agent::create([
            'name' => 'Facilitator Downline',
            'agent_id' => 'FAC_'.uniqid(),
            'member_code' => 'FAC_'.uniqid(),
            'email' => 'fac_downline_'.uniqid().'@test.com',
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank1->id,
            'parent_agent_id' => $fieldOfficer->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $scheme = DepositScheme::create([
            'name' => 'FD Intermediate Chain Scheme '.uniqid(),
            'code' => 'SCH_CHAIN_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'status' => 'active',
            'total_commission_percentage' => 15.00,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $rank1->id,
            'payout_year' => 1,
            'commission_percentage' => 7.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $rank2->id,
            'payout_year' => 1,
            'commission_percentage' => 3.00,
            'is_eligible' => true,
        ]);
        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $ddRank->id,
            'payout_year' => 1,
            'commission_percentage' => 1.50,
            'is_eligible' => true,
        ]);

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Customer of Downline Facilitator',
            'mobile' => '98'.rand(10000000, 99999999),
            'customer_type' => 'individual',
            'branch_id' => $branch->id,
            'agent_id' => $facilitator->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_CHAIN_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $facilitator->id,
            'deposit_scheme_id' => $scheme->id,
            'amount' => 100000, // ₹1,00,000
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => Deposit::STATUS_ACTIVE,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $superAdmin);

        // 1. Direct agent (Facilitator) gets 7% = ₹7,000
        $facComm = $commissions->where('agent_id', $facilitator->id)->first();
        $this->assertNotNull($facComm);
        $this->assertEquals(7000.00, (float) $facComm->commission_amount);

        // 2. Intermediate upline (Field Officer) gets 3% = ₹3,000
        $foComm = $commissions->where('agent_id', $fieldOfficer->id)->first();
        $this->assertNotNull($foComm);
        $this->assertEquals(3000.00, (float) $foComm->commission_amount);

        // 3. Deputy Director (Super Admin) gets 1.5% = ₹1,500 at the apex
        $ddComm = $commissions->where('agent_id', $ddAgent->id)->first();
        $this->assertNotNull($ddComm);
        $this->assertEquals(1500.00, (float) $ddComm->commission_amount);
    }

    public function test_superadmin_fd_commissions_matrix_page_renders_with_direct_agent_and_dd_badges(): void
    {
        $superAdmin = User::where('email', 'superadmin@multicred.com')->first();
        if (! $superAdmin) {
            $superAdmin = User::factory()->create(['email' => 'superadmin@multicred.com']);
            $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
            $superAdmin->roles()->attach($superAdminRole->id);
        }

        // Test Index view
        $response = $this->actingAs($superAdmin)->get(route('superadmin.fd-commissions.index'));
        $response->assertOk();
        $response->assertSee('FD Commission Management');
        $response->assertSee('Deposit Schemes Matrix');
        $response->assertSee('Commission Matrix');
        $response->assertSee('Agent:');
        $response->assertSee('DD:');

        // Test Show view on any existing scheme
        $scheme = DepositScheme::active()->first();
        if ($scheme) {
            $showResponse = $this->actingAs($superAdmin)->get(route('superadmin.fd-commissions.show', $scheme));
            $showResponse->assertOk();
            $showResponse->assertSee('Apex / Super Admin');
            $showResponse->assertSee('Direct Agent');
            $showResponse->assertSee('Hierarchy &amp; Override Flow', false);

            $editResponse = $this->actingAs($superAdmin)->get(route('superadmin.fd-commissions.edit', $scheme));
            $editResponse->assertOk();
            $editResponse->assertSee('Apex / Super Admin');
            $editResponse->assertSee('Direct Agent');
        }

        // Test Create view
        $createResponse = $this->actingAs($superAdmin)->get(route('superadmin.fd-commissions.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Apex / Super Admin');
        $createResponse->assertSee('Direct Agent');
    }
}
