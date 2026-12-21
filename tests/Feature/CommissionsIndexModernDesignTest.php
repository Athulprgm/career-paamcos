<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CommissionsIndexModernDesignTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected Agent $agent;

    protected Customer $customer;

    protected DepositScheme $scheme;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::create([
            'name' => 'Super Admin UI Tester',
            'email' => 'sa_comm_ui_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_COMM_UI'],
            ['name' => 'UI Test Branch', 'status' => 'active']
        );

        $agentUser = User::create([
            'name' => 'UI Test Agent',
            'email' => 'agent_ui_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);

        $rank = AgentRank::firstOrCreate(['level' => 1], ['code' => 'ADV_UI', 'name' => 'Advisor']);

        $this->agent = Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'name' => 'UI Test Agent',
            'email' => $agentUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'member_code' => 'AG_UI_'.rand(100, 999),
            'agent_id' => 'AG_UI_'.rand(100, 999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $customerUser = User::create([
            'name' => 'UI Test Customer',
            'email' => 'cust_ui_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);

        $this->customer = Customer::create([
            'user_id' => $customerUser->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'name' => 'UI Test Customer',
            'mobile_no' => '91'.rand(10000000, 99999999),
            'customer_number' => 'CUST_UI_'.rand(100, 999),
            'status' => 'active',
        ]);

        $this->scheme = DepositScheme::create([
            'name' => 'Modern FD 3 Years',
            'code' => 'MFD3_'.rand(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 8.50,
            'tenure_months' => 36,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
    }

    public function test_commissions_page_renders_modern_kpi_cards_and_status_tabs(): void
    {
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_UI_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $this->scheme->id,
            'amount' => 100000,
            'tenure_months' => 36,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        Commission::create([
            'commission_number' => 'COM_UI_1_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'payout_year' => 1,
            'base_amount' => 100000,
            'commission_rate' => 5.0,
            'commission_amount' => 5000,
            'status' => Commission::STATUS_PENDING,
            'period' => '2026-10',
        ]);

        Commission::create([
            'commission_number' => 'COM_UI_2_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'payout_year' => 2,
            'base_amount' => 100000,
            'commission_rate' => 3.0,
            'commission_amount' => 3000,
            'status' => Commission::STATUS_PAID,
            'period' => '2027-10',
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('admin.commissions.index'));

        $response->assertStatus(200);

        // Header & KPI metric cards
        $response->assertSee('Commissions');
        $response->assertSee('Total Commission Pool');
        $response->assertSee('Pending Review');
        $response->assertSee('Ready For Payout');
        $response->assertSee('Settled & Paid', false);

        // Status segmented tabs
        $response->assertSee('All Records');
        $response->assertSee('Pending');
        $response->assertSee('Approved');
        $response->assertSee('Payable');
        $response->assertSee('Paid');
        $response->assertSee('Rejected');

        // Deposit & commission rows
        $response->assertSee($deposit->deposit_number);
        $response->assertSee($this->customer->name);
        $response->assertSee($this->agent->name);
        $response->assertSee($this->scheme->name);
        $response->assertSee('Year 1');
        $response->assertSee('Year 2');
        $response->assertSee('5,000.00');
        $response->assertSee('3,000.00');
        $response->assertSee('8,000.00'); // Group total
    }

    public function test_commissions_page_filtering_by_status(): void
    {
        $deposit = Deposit::create([
            'deposit_number' => 'DEP_FILT_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $this->scheme->id,
            'amount' => 50000,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $pendingComm = Commission::create([
            'commission_number' => 'COM_P_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'base_amount' => 50000,
            'commission_rate' => 4.0,
            'commission_amount' => 2000,
            'status' => Commission::STATUS_PENDING,
            'period' => '2026-10',
        ]);

        $paidComm = Commission::create([
            'commission_number' => 'COM_D_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'base_amount' => 50000,
            'commission_rate' => 4.0,
            'commission_amount' => 2000,
            'status' => Commission::STATUS_PAID,
            'period' => '2026-10',
        ]);

        // Filter Pending
        $pendingResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['status' => 'PENDING', 'search' => $pendingComm->commission_number]));

        $pendingResponse->assertStatus(200);
        $pendingResponse->assertSee($pendingComm->commission_number);
        $pendingResponse->assertDontSee($paidComm->commission_number);

        // Filter Paid
        $paidResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['status' => 'PAID', 'search' => $paidComm->commission_number]));

        $paidResponse->assertStatus(200);
        $paidResponse->assertSee($paidComm->commission_number);
        $paidResponse->assertDontSee($pendingComm->commission_number);
    }

    public function test_commissions_page_displays_each_agent_name_separately_for_direct_and_deputy_director_overrides(): void
    {
        $ddRank = AgentRank::firstOrCreate(['level' => 12], ['code' => 'DD_TEST', 'name' => 'Deputy Director']);
        $ddUser = User::create([
            'name' => 'DD Super Admin',
            'email' => 'dd_user_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $ddAgent = Agent::create([
            'user_id' => $ddUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $ddRank->id,
            'name' => 'DD Super Admin',
            'email' => $ddUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'member_code' => 'AG_DD_'.rand(100, 999),
            'agent_id' => 'AG_DD_'.rand(100, 999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
            'parent_agent_id' => null,
        ]);

        $directAgentRank = AgentRank::firstOrCreate(['level' => 1], ['code' => 'FAC_TEST', 'name' => 'Facilitator']);
        $directUser = User::create([
            'name' => 'Aami Direct Agent',
            'email' => 'aami_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $directAgent = Agent::create([
            'user_id' => $directUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $directAgentRank->id,
            'name' => 'Aami Direct Agent',
            'email' => $directUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'member_code' => 'AG_AAMI_'.rand(100, 999),
            'agent_id' => 'AG_AAMI_'.rand(100, 999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
            'parent_agent_id' => $ddAgent->id,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_HIER_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $directAgent->id,
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $this->scheme->id,
            'amount' => 5000,
            'tenure_months' => 24,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        // Direct agent commission (2.00% = 100)
        $directComm = Commission::create([
            'commission_number' => 'COM_DIR_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $directAgent->id,
            'customer_id' => $this->customer->id,
            'payout_year' => 2,
            'base_amount' => 5000,
            'commission_rate' => 2.0,
            'commission_amount' => 100,
            'status' => Commission::STATUS_PENDING,
            'period' => '2026-11',
        ]);

        // Deputy Director override commission (0.25% = 12.50)
        $ddComm = Commission::create([
            'commission_number' => 'COM_DD_'.uniqid(),
            'deposit_id' => $deposit->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $ddAgent->id,
            'customer_id' => $this->customer->id,
            'payout_year' => 2,
            'base_amount' => 5000,
            'commission_rate' => 0.25,
            'commission_amount' => 12.50,
            'status' => Commission::STATUS_PENDING,
            'period' => '2026-11',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]));

        $response->assertStatus(200);

        // Parent summary row should attribute to the sourcing direct agent
        $response->assertSee('Sourcing Agent');
        $response->assertSee($directAgent->name);
        $response->assertSee($directAgent->member_code);

        // Child rows must show individual agent names with appropriate role badges
        $response->assertSee('Direct');
        $response->assertSee('DD');
        $response->assertSee($ddAgent->name);
        $response->assertSee($ddAgent->member_code);
        $response->assertSee('100.00');
        $response->assertSee('12.50');
        $response->assertSee('112.50'); // Pool total

        // Also verify the status-list view (e.g. pending commissions)
        $statusResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.pending', ['search' => $deposit->deposit_number]));

        $statusResponse->assertStatus(200);
        $statusResponse->assertSee('Sourcing Agent');
        $statusResponse->assertSee($directAgent->name);
        $statusResponse->assertSee('Direct');
        $statusResponse->assertSee('DD');
        $statusResponse->assertSee($ddAgent->name);
    }

    public function test_commissions_index_shows_all_six_years_with_subtotals_and_combined_super_admin_gap(): void
    {
        $ddRank = AgentRank::firstOrCreate(['level' => 12], ['code' => 'DD_6Y', 'name' => 'Deputy Director']);
        $ddUser = User::create([
            'name' => 'Super Admin SixYear',
            'email' => 'sa_6y_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $ddAgent = Agent::create([
            'user_id' => $ddUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $ddRank->id,
            'agent_id' => 'DD6Y_'.rand(100, 999),
            'member_code' => 'DD6Y_'.rand(100, 999),
            'name' => 'Super Admin SixYear',
            'email' => $ddUser->email,
            'phone' => '98'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        // Ensure higher rank levels exist (2..11) for complete 6-year FD pool distribution
        $r2 = AgentRank::firstOrCreate(['level' => 2], ['code' => 'R2_6Y', 'name' => 'Senior Advisor']);
        $directRank = $this->agent->rank;
        $directAgent = $this->agent;
        $directAgent->update(['parent_agent_id' => $ddAgent->id]);

        $scheme6Y = DepositScheme::create([
            'name' => 'FD 6 Year Progressive',
            'code' => 'FD6Y_T_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => 'one_time',
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => 'one_time',
            'tenure' => 6,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Direct gets 1%..6% across Years 1..6; R2 gets 2%; DD gets 1% = 4%..9% per year -> 39% total
        for ($yr = 1; $yr <= 6; $yr++) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme6Y->id,
                'rank_id' => $directRank->id,
                'year_number' => $yr,
                'tenure_months' => 72,
                'spot_commission_rate' => $yr === 1 ? 1.00 : 0.00,
                'regular_commission_rate' => $yr === 1 ? 0.00 : (float) $yr,
                'is_active' => true,
            ]);
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme6Y->id,
                'rank_id' => $r2->id,
                'year_number' => $yr,
                'tenure_months' => 72,
                'spot_commission_rate' => $yr === 1 ? 2.00 : 0.00,
                'regular_commission_rate' => $yr === 1 ? 0.00 : 2.00,
                'is_active' => true,
            ]);
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme6Y->id,
                'rank_id' => $ddRank->id,
                'year_number' => $yr,
                'tenure_months' => 72,
                'spot_commission_rate' => $yr === 1 ? 1.00 : 0.00,
                'regular_commission_rate' => $yr === 1 ? 0.00 : 1.00,
                'is_active' => true,
            ]);
        }

        $deposit = Deposit::create([
            'deposit_number' => 'DEP6Y_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $directAgent->id,
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $scheme6Y->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 5000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 6,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        $commissions = app(CommissionService::class)->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // 2 rows per year (Direct + Combined Super Admin & Gap) across all 6 years = 12 rows
        $this->assertCount(12, $commissions);
        // Pool on ₹5,000 = Y1 ₹200 + Y2 ₹250 + Y3 ₹300 + Y4 ₹350 + Y5 ₹400 + Y6 ₹450 = ₹1,950.00
        $this->assertSame(1950.00, round((float) $commissions->sum('calculated_amount'), 2));

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['search' => $deposit->deposit_number]));

        $response->assertOk();
        $response->assertSee($deposit->deposit_number);
        $response->assertSee('Super Admin + Gap');
        for ($yr = 1; $yr <= 6; $yr++) {
            $response->assertSee("Year {$yr} Commission Total");
        }
        $response->assertSee('200.00');
        $response->assertSee('250.00');
        $response->assertSee('300.00');
        $response->assertSee('350.00');
        $response->assertSee('400.00');
        $response->assertSee('450.00');
        $response->assertSee('1,950.00');
    }
}
