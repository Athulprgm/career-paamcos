<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\Staff;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\ShareManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QaDepositsLeadsSharesRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdminA;

    protected User $branchAdminB;

    protected User $staffCreateOnly;

    protected User $staffViewOnly;

    protected User $staffVerifier;

    protected User $orphanAgentUser;

    protected User $agentUserA;

    protected User $freeAgentUser;

    protected Branch $branchA;

    protected Branch $branchB;

    protected CareerLevel $rank;

    protected Agent $agentA;

    protected Agent $agentB;

    protected Agent $freeAgent;

    protected Customer $customerA;

    protected Customer $seniorCustomerA;

    protected DepositScheme $fdScheme;

    protected DepositScheme $inactiveScheme;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branchA = Branch::create([
            'name' => 'QA Rem Branch A',
            'code' => 'QRA'.Str::upper(Str::random(5)),
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'QA Rem Branch B',
            'code' => 'QRB'.Str::upper(Str::random(5)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'QA Rem SuperAdmin',
            'email' => 'qarem_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdminA = User::create([
            'name' => 'QA Rem Branch Admin A',
            'email' => 'qarem_baa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->branchAdminA->roles()->attach($adminRole->id);

        $this->branchAdminB = User::create([
            'name' => 'QA Rem Branch Admin B',
            'email' => 'qarem_bab_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchB->id,
        ]);
        $this->branchAdminB->roles()->attach($adminRole->id);

        $this->staffCreateOnly = $this->createStaff(['view-deposits', 'create-deposits'], $this->branchA);
        $this->staffViewOnly = $this->createStaff(['view-deposits'], $this->branchA);
        $this->staffVerifier = $this->createStaff(['view-deposits', 'verify-deposits'], $this->branchA);

        $this->orphanAgentUser = User::create([
            'name' => 'QA Rem Orphan Agent',
            'email' => 'qarem_orphan_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->orphanAgentUser->roles()->attach($agentRole->id);

        $this->agentUserA = User::create([
            'name' => 'QA Rem Agent A',
            'email' => 'qarem_aga_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->agentUserA->roles()->attach($agentRole->id);
        $this->agentA = Agent::create([
            'user_id' => $this->agentUserA->id,
            'branch_id' => $this->branchA->id,
            'rank_id' => $this->rank->id,
            'name' => $this->agentUserA->name,
            'email' => $this->agentUserA->email,
            'phone' => '9810000001',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $agentUserB = User::create([
            'name' => 'QA Rem Agent B',
            'email' => 'qarem_agb_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchB->id,
        ]);
        $agentUserB->roles()->attach($agentRole->id);
        $this->agentB = Agent::create([
            'user_id' => $agentUserB->id,
            'branch_id' => $this->branchB->id,
            'rank_id' => $this->rank->id,
            'name' => $agentUserB->name,
            'email' => $agentUserB->email,
            'phone' => '9810000002',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->freeAgentUser = User::create([
            'name' => 'QA Rem Free Agent',
            'email' => 'qarem_free_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->freeAgentUser->roles()->attach($agentRole->id);
        $this->freeAgent = Agent::create([
            'user_id' => $this->freeAgentUser->id,
            'branch_id' => null,
            'rank_id' => $this->rank->id,
            'name' => $this->freeAgentUser->name,
            'email' => $this->freeAgentUser->email,
            'phone' => '9810000003',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->customerA = Customer::create([
            'customer_number' => 'CUST_QR_'.uniqid(),
            'name' => 'QA Rem Customer A',
            'mobile' => '9710000001',
            'date_of_birth' => '1990-01-01',
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->seniorCustomerA = Customer::create([
            'customer_number' => 'CUST_QRS_'.uniqid(),
            'name' => 'QA Rem Senior Customer A',
            'mobile' => '9710000002',
            'date_of_birth' => '1950-01-01',
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->fdScheme = DepositScheme::create([
            'name' => 'QA Rem FD Scheme',
            'code' => 'QRFD'.Str::upper(Str::random(4)),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000.00,
            'max_amount' => 500000.00,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'senior_citizen_extra_rate' => 0.50,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_payout_frequency' => DepositScheme::PAYOUT_AT_MATURITY,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->inactiveScheme = DepositScheme::create([
            'name' => 'QA Rem Inactive Scheme',
            'code' => 'QRIN'.Str::upper(Str::random(4)),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000.00,
            'max_amount' => 500000.00,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'status' => DepositScheme::STATUS_INACTIVE,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function createStaff(array $permissions, Branch $branch): User
    {
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $user = User::create([
            'name' => 'QA Staff '.Str::random(5),
            'email' => 'qarem_stf_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $user->roles()->attach($staffRole->id);
        Staff::create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'staff_code' => 'SC'.Str::random(6),
            'employee_id' => 'EC'.Str::random(6),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '98'.random_int(10000000, 99999999),
            'permissions' => $permissions,
            'status' => 'active',
        ]);

        return $user->fresh();
    }

    protected function createDeposit(string $status, ?Branch $branch = null, ?Agent $agent = null, ?int $createdBy = null): Deposit
    {
        $branch ??= $this->branchA;
        $agent ??= $this->agentA;

        return Deposit::create([
            'deposit_number' => 'DEP_QR_'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $this->fdScheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 10000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_rate' => 8.00,
            'maturity_date' => now()->addYear()->toDateString(),
            'maturity_amount' => 10800.00,
            'status' => $status,
            'created_by' => $createdBy ?? $this->superAdmin->id,
        ]);
    }

    public function test_destroy_deposit_forbids_cross_branch_and_blocks_active_or_matured_or_closed_deposits(): void
    {
        $activeDeposit = $this->createDeposit(Deposit::STATUS_ACTIVE);
        $draftDeposit = $this->createDeposit(Deposit::STATUS_DRAFT);

        $this->actingAs($this->branchAdminB)
            ->delete(route('admin.deposits.destroy', $draftDeposit))
            ->assertForbidden();

        $this->actingAs($this->branchAdminA)
            ->delete(route('admin.deposits.destroy', $activeDeposit))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('deposits', ['id' => $activeDeposit->id, 'deleted_at' => null]);

        $this->actingAs($this->branchAdminA)
            ->delete(route('admin.deposits.destroy', $draftDeposit))
            ->assertRedirect(route('admin.deposits.index'));

        $this->assertSoftDeleted('deposits', ['id' => $draftDeposit->id]);
    }

    public function test_destroy_lead_forbids_cross_branch_and_blocks_converted_or_linked_leads(): void
    {
        $leadA = Lead::create([
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'name' => 'Cross Branch Lead',
            'mobile' => '9800000101',
            'status' => Lead::STATUS_NEW,
        ]);

        $this->actingAs($this->branchAdminB)
            ->delete(route('admin.leads.destroy', $leadA))
            ->assertForbidden();

        $linkedDeposit = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL);
        $linkedDeposit->update(['lead_id' => $leadA->id]);

        $this->actingAs($this->branchAdminA)
            ->delete(route('admin.leads.destroy', $leadA))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('leads', ['id' => $leadA->id, 'deleted_at' => null]);
    }

    public function test_staff_with_create_deposits_only_cannot_self_activate_deposit_on_store(): void
    {
        $this->actingAs($this->staffCreateOnly)
            ->post(route('admin.deposits.store'), [
                'customer_id' => $this->customerA->id,
                'branch_id' => $this->branchA->id,
                'agent_id' => $this->agentA->id,
                'deposit_scheme_id' => $this->fdScheme->id,
                'amount' => 10000.00,
                'start_date' => now()->toDateString(),
                'status_action' => 'active',
            ])
            ->assertForbidden();

        $this->actingAs($this->staffCreateOnly)
            ->post(route('admin.deposits.store'), [
                'customer_id' => $this->customerA->id,
                'branch_id' => $this->branchA->id,
                'agent_id' => $this->agentA->id,
                'deposit_scheme_id' => $this->fdScheme->id,
                'amount' => 10000.00,
                'start_date' => now()->toDateString(),
                'status' => Deposit::STATUS_ACTIVE,
            ])
            ->assertForbidden();

        $this->actingAs($this->staffCreateOnly)
            ->post(route('admin.deposits.store'), [
                'customer_id' => $this->customerA->id,
                'branch_id' => $this->branchA->id,
                'agent_id' => $this->agentA->id,
                'deposit_scheme_id' => $this->fdScheme->id,
                'amount' => 10000.00,
                'start_date' => now()->toDateString(),
                'status_action' => 'pending',
            ])
            ->assertRedirect();

        $deposit = Deposit::where('customer_id', $this->customerA->id)->latest('id')->firstOrFail();
        $this->assertSame(Deposit::STATUS_PENDING_APPROVAL, $deposit->status);
        $this->assertNull($deposit->approved_by);
        $this->assertSame(0, Commission::where('deposit_id', $deposit->id)->count());
    }

    public function test_orphan_agent_without_profile_is_denied_deposit_access(): void
    {
        $deposit = $this->createDeposit(Deposit::STATUS_ACTIVE);

        $this->actingAs($this->orphanAgentUser)
            ->get(route('admin.deposits.show', $deposit))
            ->assertForbidden();

        $this->actingAs($this->orphanAgentUser)
            ->get(route('admin.deposits.index'))
            ->assertForbidden();
    }

    public function test_edit_and_update_block_active_or_approved_deposits_and_enforce_term_validations(): void
    {
        $activeDeposit = $this->createDeposit(Deposit::STATUS_ACTIVE);
        $approvedDeposit = $this->createDeposit(Deposit::STATUS_APPROVED);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.edit', $activeDeposit))
            ->assertRedirect(route('admin.deposits.show', $activeDeposit))
            ->assertSessionHas('error');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $approvedDeposit), [
                'deposit_scheme_id' => $this->fdScheme->id,
                'agent_id' => $this->agentA->id,
                'amount' => 15000.00,
                'tenure' => 1,
                'tenure_unit' => 'YEARS',
                'start_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('admin.deposits.show', $approvedDeposit))
            ->assertSessionHas('error');

        $pendingDeposit = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $pendingDeposit), [
                'deposit_scheme_id' => $this->inactiveScheme->id,
                'agent_id' => $this->agentA->id,
                'amount' => 15000.00,
                'tenure' => 1,
                'tenure_unit' => 'YEARS',
                'start_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('deposit_scheme_id');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $pendingDeposit), [
                'deposit_scheme_id' => $this->fdScheme->id,
                'agent_id' => $this->agentA->id,
                'amount' => 15000.00,
                'tenure' => 3,
                'tenure_unit' => 'YEARS',
                'start_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('tenure');
    }

    public function test_create_and_store_enforce_lead_branch_access(): void
    {
        $leadB = Lead::create([
            'branch_id' => $this->branchB->id,
            'agent_id' => $this->agentB->id,
            'name' => 'Branch B Lead',
            'mobile' => '9800000202',
            'status' => Lead::STATUS_NEW,
        ]);

        $this->actingAs($this->branchAdminA)
            ->get(route('admin.deposits.create', ['lead_id' => $leadB->id]))
            ->assertForbidden();

        $this->actingAs($this->branchAdminA)
            ->post(route('admin.deposits.store'), [
                'lead_id' => $leadB->id,
                'deposit_scheme_id' => $this->fdScheme->id,
                'amount' => 10000.00,
                'start_date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_verify_and_return_require_verify_deposits_permission_and_maker_checker(): void
    {
        $deposit = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL, createdBy: $this->staffVerifier->id);

        $this->actingAs($this->staffViewOnly)
            ->post(route('admin.deposits.verify', $deposit), ['remarks' => 'Attempt'])
            ->assertForbidden();

        $this->actingAs($this->staffVerifier)
            ->post(route('admin.deposits.verify', $deposit), ['remarks' => 'Self verify attempt'])
            ->assertForbidden();

        $otherStaffDeposit = $this->createDeposit(Deposit::STATUS_PENDING_APPROVAL, createdBy: $this->superAdmin->id);

        $this->actingAs($this->staffVerifier)
            ->post(route('admin.deposits.verify', $otherStaffDeposit), ['remarks' => 'Verified cleanly'])
            ->assertRedirect();

        $this->assertSame($this->staffVerifier->id, $otherStaffDeposit->fresh()->verified_by);
    }

    public function test_respects_explicit_senior_citizen_opt_out_on_store(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.store'), [
                'customer_id' => $this->seniorCustomerA->id,
                'branch_id' => $this->branchA->id,
                'agent_id' => $this->agentA->id,
                'deposit_scheme_id' => $this->fdScheme->id,
                'amount' => 10000.00,
                'tenure' => 1,
                'tenure_unit' => 'YEARS',
                'start_date' => now()->toDateString(),
                'is_senior_citizen' => '0',
                'status_action' => 'pending',
            ])
            ->assertRedirect();

        $deposit = Deposit::where('customer_id', $this->seniorCustomerA->id)->latest('id')->firstOrFail();
        $this->assertFalse((bool) $deposit->is_senior_citizen);
        $this->assertSame('8.00', (string) $deposit->interest_rate);
    }

    public function test_daily_and_weekly_rd_calculations_are_consistent(): void
    {
        // DD 1Y @ 100/day, 7% => 365 days, principal 36500, avg days 183, interest 1281.00, maturity 37781.00
        $ddYear = Deposit::calculateMaturityAmount(100.00, 7.00, 1, 'YEARS', 'DD', 'DAILY');
        $ddMonths = Deposit::calculateMaturityAmount(100.00, 7.00, 12, 'MONTHS', 'DD', 'DAILY');
        $this->assertSame(37781.00, $ddYear);
        $this->assertSame(37781.00, $ddMonths);

        // Weekly RD 12 WEEKS @ 1000/week, 0% => 12 weekly installments = 12000.00
        $weeklyRdZero = Deposit::calculateMaturityAmount(1000.00, 0.00, 12, 'WEEKS', 'RD', 'WEEKLY');
        $this->assertSame(12000.00, $weeklyRdZero);

        $weeklyRdDeposit = new Deposit([
            'deposit_type' => 'RD',
            'collection_frequency' => DepositScheme::FREQ_WEEKLY,
            'amount' => 1000.00,
            'interest_rate' => 8.00,
            'tenure' => 12,
            'tenure_unit' => 'WEEKS',
        ]);
        $breakdown = $weeklyRdDeposit->getRdInterestBreakdown();
        $this->assertSame(12000.00, $breakdown['total_principal']);
        $this->assertCount(12, $breakdown['schedule']);
    }

    public function test_lead_status_transitions_and_free_field_agent_branch_validation(): void
    {
        // Free-field agent must supply an active branch when creating a lead
        $this->actingAs($this->freeAgentUser)
            ->post(route('agent.leads.store'), [
                'name' => 'No Branch Lead',
                'mobile' => '9800000303',
                'status' => Lead::STATUS_NEW,
            ])
            ->assertSessionHasErrors('branch_id');

        // Cannot create lead directly as CONVERTED
        $this->actingAs($this->agentUserA)
            ->post(route('agent.leads.store'), [
                'name' => 'Fake Converted Lead',
                'mobile' => '9800000404',
                'status' => Lead::STATUS_CONVERTED,
            ])
            ->assertSessionHasErrors('status');

        $convertedLead = Lead::create([
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'name' => 'Already Converted Lead',
            'mobile' => '9800000505',
            'status' => Lead::STATUS_CONVERTED,
            'converted_at' => now(),
        ]);

        // Cannot revert CONVERTED lead back to NEW
        $this->actingAs($this->branchAdminA)
            ->patch(route('admin.leads.update-status', $convertedLead), [
                'status' => Lead::STATUS_NEW,
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_free_field_agent_shares_are_restricted_to_super_admin_and_require_verify_before_distinct_approval(): void
    {
        $shareService = app(ShareManagementService::class);
        $tx = $shareService->recordSharePurchase([
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'holder_id' => $this->freeAgent->id,
            'shares_count' => 5,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => now()->toDateString(),
        ], $this->freeAgentUser);

        // Branch admin cannot view or access free-field agent share account/transaction
        $this->actingAs($this->branchAdminA)
            ->get(route('admin.shares.transactions'))
            ->assertOk()
            ->assertDontSee($tx->transaction_number);

        $this->actingAs($this->branchAdminA)
            ->get(route('admin.shares.transactions.show', $tx))
            ->assertForbidden();

        // Cannot approve directly from PENDING_VERIFICATION
        $this->assertFalse($tx->canBeApproved());
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.transactions.approve', $tx))
            ->assertSessionHas('error');
        $this->assertSame(ShareTransaction::STATUS_PENDING_VERIFICATION, $tx->fresh()->status);

        // Verifier verifies, then cannot self-approve
        $shareService->verifyTransaction($tx, $this->superAdmin, 'Verified cash');
        $tx->refresh();
        $this->assertSame(ShareTransaction::STATUS_VERIFIED, $tx->status);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.transactions.approve', $tx))
            ->assertSessionHas('error');
        $this->assertSame(ShareTransaction::STATUS_VERIFIED, $tx->fresh()->status);

        // Distinct Super Admin approves
        $saRole = Role::where('slug', 'super_admin')->firstOrFail();
        $superAdminApprover = User::create([
            'name' => 'QA Rem SuperAdmin Approver',
            'email' => 'qarem_sa2_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $superAdminApprover->roles()->attach($saRole->id);

        $this->actingAs($superAdminApprover)
            ->post(route('admin.shares.transactions.approve', $tx))
            ->assertRedirect();

        $tx->refresh();
        $this->assertSame(ShareTransaction::STATUS_APPROVED, $tx->status);
        $this->assertSame($this->superAdmin->id, $tx->verified_by);
        $this->assertSame($superAdminApprover->id, $tx->approved_by);
    }

    public function test_api_support_ticket_accepts_omitted_category_and_priority_with_defaults(): void
    {
        Sanctum::actingAs($this->agentUserA);

        $this->postJson('/api/v1/agent/support-tickets', [
            'subject' => 'Minimal ticket payload',
            'message' => 'Submitting a ticket without category or priority.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.category', 'general')
            ->assertJsonPath('data.priority', SupportTicket::PRIORITY_NORMAL);
    }

    public function test_create_blade_contains_dd_average_days_half_yearly_brochure_and_weeks_fixes(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('admin.deposits.create'));

        $response->assertOk();
        $response->assertSee('const averageDays = (days + 1) / 2;', false);
        $response->assertSee("profile.mrpMethod === 'BROCHURE_FLAT_10'", false);
        $response->assertSee("['MONTHLY', 'QUARTERLY', 'HALF_YEARLY', 'ANNUALLY']", false);
        $response->assertSee("unit === 'WEEKS'", false);
        $response->assertSee('function formatTenureLabel', false);
        $response->assertSee('<input type="hidden" name="is_senior_citizen" value="0">', false);
    }

    public function test_deposit_collections_migration_file_exists_for_unique_installment_guard(): void
    {
        $this->assertTrue(class_exists(DepositCollection::class));
        $matches = glob(database_path('migrations/*_add_unique_installment_to_deposit_collections.php'));
        $this->assertNotEmpty($matches);
    }

    public function test_a_deposit_returned_for_correction_goes_back_for_approval_once_saved(): void
    {
        $deposit = $this->createDeposit(Deposit::STATUS_DRAFT);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $deposit), [
                'deposit_scheme_id' => $this->fdScheme->id,
                'agent_id' => $this->agentA->id,
                'amount' => 15000.00,
                'tenure' => 1,
                'tenure_unit' => 'YEARS',
                'start_date' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(Deposit::STATUS_PENDING_APPROVAL, $deposit->fresh()->status);
        $this->assertSame(0, $deposit->commissions()->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_APPROVED])->count());
    }
}
