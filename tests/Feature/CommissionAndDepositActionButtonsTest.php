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
use App\Models\Staff;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Verifies Commission & Deposit action button rendering and role/permission boundaries.
 */
class CommissionAndDepositActionButtonsTest extends TestCase
{
    use DatabaseTransactions;

    protected Branch $branch;

    protected StaffPosition $position;

    protected DepositScheme $scheme;

    protected Agent $agent;

    protected User $agentUser;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Action Button Branch '.uniqid(),
            'code' => 'BR_'.strtoupper(substr(uniqid(), -6)),
            'address' => '100 Action Street',
            'phone' => '9876543210',
            'email' => 'branch_'.uniqid().'@example.com',
            'is_active' => true,
        ]);

        $this->position = StaffPosition::first() ?? StaffPosition::create([
            'name' => 'Operations Officer',
            'code' => 'OPR_OFF_'.uniqid(),
            'is_active' => true,
        ]);

        $this->scheme = DepositScheme::first() ?? DepositScheme::create([
            'name' => 'FD Action Scheme '.uniqid(),
            'code' => 'FD_ACT_'.strtoupper(substr(uniqid(), -5)),
            'scheme_type' => 'FD',
            'duration_months' => 24,
            'interest_rate' => 7.5,
            'is_active' => true,
        ]);

        $rank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Advisor Rank '.uniqid(),
            'code' => 'RNK_'.strtoupper(substr(uniqid(), -5)),
            'level' => 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent']);
        $this->agentUser = User::create([
            'name' => 'Test Agent '.uniqid(),
            'email' => 'agent_btn_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->sync([$agentRole->id]);

        $uniq = strtoupper(substr(uniqid(), -6));
        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'member_code' => 'AGT_'.$uniq,
            'agent_id' => 'AGT_'.$uniq,
            'name' => $this->agentUser->name,
            'email' => $this->agentUser->email,
            'phone' => '9876501234',
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'status' => 'active',
            'joining_date' => now()->toDateString(),
        ]);

        $this->customer = Customer::create([
            'customer_number' => 'CUST_'.strtoupper(substr(uniqid(), -6)),
            'name' => 'Button Test Customer',
            'customer_type' => 'individual',
            'email' => 'cust_btn_'.uniqid().'@example.com',
            'mobile' => '9876500001',
            'date_of_birth' => '1990-01-01',
            'address' => '456 Ledger Avenue',
            'pin_code' => '682001',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => 'ACTIVE',
        ]);
    }

    /**
     * Create a user with a given role slug.
     */
    protected function createUserWithRole(string $roleSlug, ?int $branchId = null): User
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucwords(str_replace('_', ' ', $roleSlug))]
        );

        $user = User::create([
            'name' => ucfirst($roleSlug).' User '.uniqid(),
            'email' => $roleSlug.'_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
            'branch_id' => $branchId,
        ]);

        $user->roles()->sync([$role->id]);

        return $user;
    }

    /**
     * Create a staff user with specific permissions.
     *
     * @param  array<int, string>  $permissions
     */
    protected function createStaffUser(array $permissions): User
    {
        $user = $this->createUserWithRole('staff', $this->branch->id);

        Staff::create([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '98'.random_int(10000000, 99999999),
            'employee_id' => 'STF_'.strtoupper(substr(uniqid(), -6)),
            'branch_id' => $this->branch->id,
            'position_id' => $this->position->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'permissions' => $permissions,
            'user_id' => $user->id,
        ]);

        return $user->fresh();
    }

    /**
     * Create a deposit record for tests.
     */
    protected function createDeposit(string $status = Deposit::STATUS_ACTIVE, bool $verified = false): Deposit
    {
        $uniq = strtoupper(substr(uniqid(), -6));

        return Deposit::create([
            'deposit_number' => 'DEP_'.$uniq,
            'deposit_id' => 'DEP_'.$uniq,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => 'fixed',
            'amount' => 50000,
            'interest_rate' => 7.5,
            // Old enough that the year 2 and 3 commissions below are already due.
            'start_date' => now()->subYears(2)->toDateString(),
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'status' => $status,
            'verified_at' => $verified ? now() : null,
        ]);
    }

    /**
     * Create a commission record for tests.
     */
    protected function createCommission(string $status, ?Deposit $deposit = null, int $payoutYear = 1): Commission
    {
        $uniq = strtoupper(substr(uniqid(), -6));

        return Commission::create([
            'commission_number' => 'COM_'.$uniq,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $deposit?->id,
            'deposit_scheme_id' => $this->scheme->id,
            'payout_year' => $payoutYear,
            'base_amount' => 50000,
            'commission_rate' => 2.00,
            'commission_amount' => 1000.00,
            'period' => now()->format('Y-m'),
            'status' => $status,
        ]);
    }

    public function test_commissions_index_renders_all_status_action_buttons_and_approved_kpi_for_super_admin(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $multiYearDeposit = $this->createDeposit(Deposit::STATUS_ACTIVE, true);
        $groupedPending = $this->createCommission(Commission::STATUS_PENDING, $multiYearDeposit, 1);
        $groupedApproved = $this->createCommission(Commission::STATUS_APPROVED, $multiYearDeposit, 2);

        $singleDeposit = $this->createDeposit(Deposit::STATUS_ACTIVE, true);
        $singlePayable = $this->createCommission(Commission::STATUS_PAYABLE, $singleDeposit, 1);

        $standalonePending = $this->createCommission(Commission::STATUS_PENDING, null, 1);

        $response = $this->actingAs($superAdmin)->get(route('admin.commissions.index'));

        $response->assertOk();
        $response->assertSee('approved for payable queue', false);
        $response->assertSee('commissionRejectModal', false);
        $response->assertSee(route('admin.commissions.approve', $groupedPending), false);
        $response->assertSee(route('admin.commissions.reject', $groupedPending), false);
        $response->assertSee(route('admin.commissions.mark-payable', $groupedApproved), false);
        $response->assertSee(route('admin.commissions.pay', $singlePayable), false);
        $response->assertSee(route('admin.commissions.approve', $standalonePending), false);
        $response->assertSee(route('admin.commissions.reject', $standalonePending), false);
    }

    public function test_commissions_status_pages_overview_and_history_render_transition_buttons(): void
    {
        $branchAdmin = $this->createUserWithRole('admin', $this->branch->id);
        $deposit = $this->createDeposit(Deposit::STATUS_ACTIVE, true);

        $pending = $this->createCommission(Commission::STATUS_PENDING, $deposit, 1);
        $approved = $this->createCommission(Commission::STATUS_APPROVED, $deposit, 2);
        $payable = $this->createCommission(Commission::STATUS_PAYABLE, null, 1);

        $pendingResponse = $this->actingAs($branchAdmin)->get(route('admin.commissions.pending'));
        $pendingResponse->assertSee(route('admin.commissions.approve', $pending), false);
        $pendingResponse->assertSee(route('admin.commissions.reject', $pending), false);
        $pendingResponse->assertSee(route('admin.commissions.approved'), false);
        $pendingResponse->assertSee('commissionRejectModal', false);

        $approvedResponse = $this->actingAs($branchAdmin)->get(route('admin.commissions.approved'));
        $approvedResponse->assertSee(route('admin.commissions.mark-payable', $approved), false);

        $payableResponse = $this->actingAs($branchAdmin)->get(route('admin.commissions.payable'));
        $payableResponse->assertSee(route('admin.commissions.pay', $payable), false);

        $overviewResponse = $this->actingAs($branchAdmin)->get(route('admin.commissions.overview'));
        $overviewResponse->assertSee(route('admin.commissions.approve', $pending), false);
        $overviewResponse->assertSee(route('admin.commissions.mark-payable', $approved), false);
        $overviewResponse->assertSee(route('admin.commissions.pay', $payable), false);

        $historyResponse = $this->actingAs($branchAdmin)->get(route('admin.commissions.history'));
        $historyResponse->assertSee(route('admin.commissions.approve', $pending), false);
        $historyResponse->assertSee(route('admin.commissions.mark-payable', $approved), false);
        $historyResponse->assertSee(route('admin.commissions.pay', $payable), false);
    }

    public function test_commission_action_buttons_respect_staff_permissions_and_agent_isolation(): void
    {
        $staffApprover = $this->createStaffUser(['view-commissions', 'approve-commissions']);
        $staffViewer = $this->createStaffUser(['view-commissions']);
        $deposit = $this->createDeposit(Deposit::STATUS_ACTIVE, true);

        $pending = $this->createCommission(Commission::STATUS_PENDING, $deposit, 1);
        $approved = $this->createCommission(Commission::STATUS_APPROVED, $deposit, 2);
        $payable = $this->createCommission(Commission::STATUS_PAYABLE, null, 1);

        $approverResponse = $this->actingAs($staffApprover)->get(route('admin.commissions.index'));
        $approverResponse->assertSee(route('admin.commissions.approve', $pending), false);
        $approverResponse->assertSee(route('admin.commissions.reject', $pending), false);
        $approverResponse->assertSee(route('admin.commissions.mark-payable', $approved), false);
        $approverResponse->assertSee(route('admin.commissions.pay', $payable), false);

        $viewerResponse = $this->actingAs($staffViewer)->get(route('admin.commissions.index'));
        $viewerResponse->assertDontSee(route('admin.commissions.approve', $pending), false);
        $viewerResponse->assertDontSee(route('admin.commissions.reject', $pending), false);
        $viewerResponse->assertDontSee(route('admin.commissions.mark-payable', $approved), false);
        $viewerResponse->assertDontSee(route('admin.commissions.pay', $payable), false);

        $viewerShowResponse = $this->actingAs($staffViewer)->get(route('admin.commissions.show', $pending));
        $viewerShowResponse->assertDontSee(route('admin.commissions.approve', $pending), false);
        $viewerShowResponse->assertDontSee('id="rejectModal"', false);

        $agentShowResponse = $this->actingAs($this->agentUser)->get(route('admin.commissions.show', $pending));
        $agentShowResponse->assertDontSee(route('admin.commissions.approve', $pending), false);
        $agentShowResponse->assertDontSee('id="rejectModal"', false);
    }

    public function test_deposit_show_renders_commission_schedule_actions_and_post_verify_return_without_mature_or_close(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $deposit = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL, true);

        $pending = $this->createCommission(Commission::STATUS_PENDING, $deposit, 1);
        $approved = $this->createCommission(Commission::STATUS_APPROVED, $deposit, 2);
        $payable = $this->createCommission(Commission::STATUS_PAYABLE, $deposit, 3);

        $response = $this->actingAs($superAdmin)->get(route('admin.deposits.show', $deposit));

        $response->assertSee('Ledger #', false);
        $response->assertSee(route('admin.commissions.approve', $pending), false);
        $response->assertSee(route('admin.commissions.reject', $pending), false);
        $response->assertSee(route('admin.commissions.mark-payable', $approved), false);
        $response->assertSee(route('admin.commissions.pay', $payable), false);
        $response->assertSee('commissionRejectModal', false);
        $response->assertSee('Return to Maker for Rectification', false);
        $response->assertDontSee('Mark as Matured');
        $response->assertDontSee('Close Account');
        $response->assertDontSee('closeModal');
    }

    public function test_deposits_index_renders_role_scoped_workflow_actions_for_admin_and_staff(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $staffManager = $this->createStaffUser(['view-deposits', 'manage-deposits']);

        $pendingUnverified = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL, false);
        $approvedDeposit = $this->createDeposit(Deposit::STATUS_APPROVED, true);

        $adminResponse = $this->actingAs($superAdmin)->get(route('admin.deposits.index'));
        $adminResponse->assertSee(route('admin.deposits.verify', $pendingUnverified), false);
        $adminResponse->assertSee(route('admin.deposits.approve', $pendingUnverified), false);
        $adminResponse->assertSee(route('admin.deposits.reject', $pendingUnverified), false);
        $adminResponse->assertSee(route('admin.deposits.activate', $approvedDeposit), false);
        $adminResponse->assertSee(route('admin.deposits.edit', $pendingUnverified), false);
        $adminResponse->assertSee('depositRejectIndexModal', false);

        $staffResponse = $this->actingAs($staffManager)->get(route('admin.deposits.index'));
        $staffResponse->assertSee(route('admin.deposits.verify', $pendingUnverified), false);
        $staffResponse->assertSee(route('admin.deposits.reject', $pendingUnverified), false);
        $staffResponse->assertSee(route('admin.deposits.edit', $pendingUnverified), false);
        $staffResponse->assertDontSee(route('admin.deposits.approve', $pendingUnverified), false);
        $staffResponse->assertDontSee(route('admin.deposits.activate', $approvedDeposit), false);
    }
}
