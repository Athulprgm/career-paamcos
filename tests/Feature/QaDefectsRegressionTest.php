<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\CollectionCustomerAssignment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\Setting;
use App\Models\User;
use App\Services\AgentNotificationService;
use App\Services\CollectionAssignmentService;
use App\Services\PigmiCollectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QaDefectsRegressionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $branchAdminA;

    protected User $branchAdminB;

    protected CareerLevel $rank;

    protected Agent $agentA;

    protected Agent $pigmiOnlyAgent;

    protected Customer $customerA;

    protected DepositScheme $rdScheme;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branchA = Branch::create([
            'name' => 'QA Branch Alpha',
            'code' => 'QAA'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'QA Branch Beta',
            'code' => 'QAB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'QA Super Admin',
            'email' => 'qa_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdminA = User::create([
            'name' => 'QA Branch Admin A',
            'email' => 'qa_ba_a_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->branchAdminA->roles()->attach($adminRole->id);

        $this->branchAdminB = User::create([
            'name' => 'QA Branch Admin B',
            'email' => 'qa_ba_b_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchB->id,
        ]);
        $this->branchAdminB->roles()->attach($adminRole->id);

        $agentUserA = User::create([
            'name' => 'QA Field Agent A',
            'email' => 'qa_ag_a_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $agentUserA->roles()->attach($agentRole->id);

        $this->agentA = Agent::create([
            'user_id' => $agentUserA->id,
            'name' => 'QA Field Agent A',
            'email' => $agentUserA->email,
            'phone' => '9876000001',
            'branch_id' => $this->branchA->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->activateExistingAgent($this->agentA, [
            'is_pigmi_enabled' => true,
            'allow_cash' => true,
            'allow_upi' => true,
            'allow_all_schemes' => true,
            'per_transaction_limit' => 2000,
            'daily_collection_limit' => 2500,
            'monthly_collection_limit' => 4000,
            'daily_transaction_limit' => 2,
        ], [], $this->superAdmin);

        $dedicated = $pigmiService->createDedicatedCollectionAgent([
            'name' => 'QA Pigmi Only Agent',
            'email' => 'qa_pigmi_only_'.uniqid().'@example.com',
            'phone' => '9876000002',
            'password' => 'Secret@123',
            'branch_id' => $this->branchA->id,
            'rank_id' => $this->rank->id,
        ], [
            'per_transaction_limit' => 5000,
            'daily_collection_limit' => 25000,
            'monthly_collection_limit' => 100000,
            'daily_transaction_limit' => 20,
        ], [], false, $this->superAdmin);

        $this->pigmiOnlyAgent = $dedicated['agent'];

        $this->customerA = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'QA Customer Alpha',
            'mobile' => '9876111111',
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );

        $this->rdScheme = DepositScheme::create([
            'name' => 'QA Monthly RD '.uniqid(),
            'code' => 'QARD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => DepositScheme::TYPE_RD,
            'payment_frequency' => PaymentFrequency::Monthly->value,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'min_amount' => 100,
            'max_amount' => 50000,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
    }

    public function test_pigmi_customers_with_active_deposits_remain_visible_in_customers_and_dashboard(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $pigmiAccount = $pigmiService->enrollOrUpdateCustomerAccount($this->customerA, [
            'assigned_agent_id' => $this->agentA->id,
            'target_amount' => 10000,
            'daily_expected_amount' => 200,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        $activeDeposit = Deposit::create([
            'deposit_number' => 'DEP-VIS-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 500.00,
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 7.0,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 6226.98,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customerA, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);

        $dashboard = $this->getJson('/api/v1/agent/pigmi/dashboard')->assertOk();
        $dashboard->assertJsonPath('kpis.assigned_pigmi_accounts_count', 1)
            ->assertJsonPath('kpis.assigned_deposit_accounts_count', 1)
            ->assertJsonPath('kpis.missed_today_count', 1);

        $customers = $this->getJson('/api/v1/agent/pigmi/customers')->assertOk();
        $customers->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pigmi_customer_account_id', $pigmiAccount->id)
            ->assertJsonPath('data.0.customer_id', $this->customerA->id);

        $missedToday = $this->getJson('/api/v1/agent/pigmi/customers?filter=missed_today')->assertOk();
        $missedToday->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pigmi_customer_account_id', $pigmiAccount->id);

        // Also remains visible when deposit transitions to MATURED
        $activeDeposit->update(['status' => Deposit::STATUS_MATURED]);

        $this->getJson('/api/v1/agent/pigmi/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pigmi_customer_account_id', $pigmiAccount->id);
    }

    public function test_combined_pigmi_and_deposit_daily_tx_monthly_limits_and_cash_auto_verify_setting(): void
    {
        Setting::set('pigmi.auto_verify_cash', '0', 'boolean', 'pigmi');
        Setting::set('pigmi.auto_verify_upi', '0', 'boolean', 'pigmi');

        $pigmiService = app(PigmiCollectionService::class);
        $pigmiAccount = $pigmiService->enrollOrUpdateCustomerAccount($this->customerA, [
            'assigned_agent_id' => $this->agentA->id,
            'target_amount' => 20000,
            'daily_expected_amount' => 500,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP-LIM-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 1000.00,
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 7.0,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 12453.96,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customerA, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);

        // 1. Pigmi Cash collection respects pigmi.auto_verify_cash=0 -> stays PENDING
        $pigmiRes = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'amount' => 1500,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-pigmi-1',
        ])->assertCreated();

        $pigmiRes->assertJsonPath('data.status', PigmiCollection::STATUS_PENDING)
            ->assertJsonPath('limits.remaining_daily_amount', 1000)
            ->assertJsonPath('limits.remaining_daily_transactions', 1);

        // 2. Deposit collection exceeding remaining daily limit (2500 - 1500 = 1000) is blocked
        $this->postJson("/api/v1/agent/pigmi/deposits/{$deposit->id}/collect", [
            'amount' => 1200,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-dep-fail-amt',
        ])->assertStatus(422);

        // 3. Valid Deposit UPI collection without UTR (UTR remains optional) consumes 2nd daily tx
        $depRes = $this->postJson("/api/v1/agent/pigmi/deposits/{$deposit->id}/collect", [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'idempotency_key' => 'qa-lim-dep-2',
        ])->assertCreated();

        $depRes->assertJsonPath('limits.remaining_daily_amount', 0)
            ->assertJsonPath('limits.remaining_daily_transactions', 0);

        // 4. Raise daily amount limit to 5000 while keeping daily_transaction_limit=2 -> both Pigmi and Deposit are blocked by combined tx count!
        $pigmiService->updateAgentLimits($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 2000,
            'daily_collection_limit' => 5000,
            'monthly_collection_limit' => 5000,
            'daily_transaction_limit' => 2,
        ], $this->superAdmin);

        $this->postJson("/api/v1/agent/pigmi/deposits/{$deposit->id}/collect", [
            'amount' => 200,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-dep-fail-tx',
        ])->assertStatus(422);

        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'amount' => 200,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-pigmi-fail-tx',
        ])->assertStatus(422);

        // 5. Raise daily_transaction_limit & test combined monthly limit across dates (yesterday + today = 2500; monthly limit 3000)
        $pigmiService->updateAgentLimits($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 2000,
            'daily_collection_limit' => 5000,
            'monthly_collection_limit' => 3000,
            'daily_transaction_limit' => 10,
        ], $this->superAdmin);

        // 2500 already used this month -> trying 600 on Pigmi or Deposit exceeds 3000 monthly limit
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'amount' => 600,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-pigmi-fail-month',
        ])->assertStatus(422);

        $this->postJson("/api/v1/agent/pigmi/deposits/{$deposit->id}/collect", [
            'amount' => 600,
            'payment_method' => 'CASH',
            'idempotency_key' => 'qa-lim-dep-fail-month',
        ])->assertStatus(422);
    }

    public function test_admin_pigmi_operations_blade_views_return_http_200(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.assignments'))
            ->assertOk()
            ->assertSee('Customer & Deposit Account Assignments', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.audit-logs'))
            ->assertOk()
            ->assertSee('Collection Financial Audit Logs', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.settlements'))
            ->assertOk()
            ->assertSee('Agent Cash Collection & Settlements', false);
    }

    public function test_pigmi_operations_controller_enforces_branch_scoping_for_branch_admins(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $accountA = $pigmiService->enrollOrUpdateCustomerAccount($this->customerA, [
            'assigned_agent_id' => $this->agentA->id,
            'target_amount' => 10000,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        $depositA = Deposit::create([
            'deposit_number' => 'DEP-BRA-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 500.00,
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 7.0,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 6226.98,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $pendingVerifySub = DepositCollectionSubmission::create([
            'collection_number' => 'DCS-TST-'.Str::upper(Str::random(6)),
            'deposit_id' => $depositA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'amount' => 500.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => DepositCollectionSubmission::METHOD_UPI_QR,
            'utr_number' => 'UTRBRTEST111',
            'active_utr_key' => 'UTRBRTEST111',
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'installment_count' => 1,
            'status' => DepositCollectionSubmission::STATUS_PENDING,
        ]);

        $pendingRejectSub = DepositCollectionSubmission::create([
            'collection_number' => 'DCS-TST-'.Str::upper(Str::random(6)),
            'deposit_id' => $depositA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'amount' => 500.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => DepositCollectionSubmission::METHOD_UPI_QR,
            'utr_number' => 'UTRBRTEST222',
            'active_utr_key' => 'UTRBRTEST222',
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'installment_count' => 1,
            'status' => DepositCollectionSubmission::STATUS_PENDING,
        ]);

        $verifiedPigmi = PigmiCollection::create([
            'collection_number' => 'PGM-BRA-'.Str::upper(Str::random(6)),
            'receipt_number' => 'RCP-BRA-'.Str::upper(Str::random(6)),
            'pigmi_customer_account_id' => $accountA->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'amount' => 400.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CASH-BRA-1',
            'status' => PigmiCollection::STATUS_VERIFIED,
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        // Cross-branch Branch Admin B MUST receive 403 on all 4 operations
        $this->actingAs($this->branchAdminB)
            ->post(route('admin.pigmi.deposit-submissions.verify', $pendingVerifySub))
            ->assertStatus(403);

        $this->actingAs($this->branchAdminB)
            ->post(route('admin.pigmi.deposit-submissions.reject', $pendingRejectSub), [
                'rejection_reason' => 'Cross branch reject attempt',
            ])
            ->assertStatus(403);

        $this->actingAs($this->branchAdminB)
            ->post(route('admin.pigmi.collections.reverse', $verifiedPigmi), [
                'reversal_reason' => 'Cross branch reversal attempt',
            ])
            ->assertStatus(403);

        // Own-branch Branch Admin A CAN verify, reject, and reverse
        $this->actingAs($this->branchAdminA)
            ->post(route('admin.pigmi.deposit-submissions.verify', $pendingVerifySub))
            ->assertRedirect();
        $this->assertSame(DepositCollectionSubmission::STATUS_VERIFIED, $pendingVerifySub->fresh()->status);

        // Cross-branch Branch Admin B still cannot reverse the verified deposit submission
        $this->actingAs($this->branchAdminB)
            ->post(route('admin.pigmi.deposit-submissions.reverse', $pendingVerifySub), [
                'reversal_reason' => 'Cross branch deposit reversal attempt',
            ])
            ->assertStatus(403);

        $this->actingAs($this->branchAdminA)
            ->post(route('admin.pigmi.deposit-submissions.reverse', $pendingVerifySub), [
                'reversal_reason' => 'Own branch reversal',
            ])
            ->assertRedirect();
        $this->assertSame(DepositCollectionSubmission::STATUS_REVERSED, $pendingVerifySub->fresh()->status);

        $this->actingAs($this->branchAdminA)
            ->post(route('admin.pigmi.deposit-submissions.reject', $pendingRejectSub), [
                'rejection_reason' => 'Own branch reject',
            ])
            ->assertRedirect();
        $this->assertSame(DepositCollectionSubmission::STATUS_REJECTED, $pendingRejectSub->fresh()->status);

        $this->actingAs($this->branchAdminA)
            ->post(route('admin.pigmi.collections.reverse', $verifiedPigmi), [
                'reversal_reason' => 'Own branch pigmi reversal',
            ])
            ->assertRedirect();
        $this->assertSame(PigmiCollection::STATUS_REVERSED, $verifiedPigmi->fresh()->status);
    }

    public function test_notification_deep_links_pigmi_only_filtering_active_deposit_sync_and_lead_location(): void
    {
        // 1. Admin creates an ACTIVE deposit with agent_id assigned -> CollectionCustomerAssignment synced automatically
        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.store'), [
                'customer_id' => $this->customerA->id,
                'branch_id' => $this->branchA->id,
                'agent_id' => $this->agentA->id,
                'deposit_scheme_id' => $this->rdScheme->id,
                'amount' => 500,
                'start_date' => now()->toDateString(),
                'deposit_date' => now()->toDateString(),
                'status_action' => 'active',
                'payment_mode' => 'CASH',
            ])
            ->assertRedirect();

        $createdDeposit = Deposit::where('customer_id', $this->customerA->id)
            ->where('deposit_scheme_id', $this->rdScheme->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertDatabaseHas('collection_customer_assignments', [
            'agent_id' => $this->agentA->id,
            'customer_id' => $this->customerA->id,
            'deposit_id' => $createdDeposit->id,
            'account_type' => CollectionCustomerAssignment::TYPE_DEPOSIT,
            'is_active' => true,
        ]);

        // Agent A can see and collect on the newly created ACTIVE deposit immediately
        Sanctum::actingAs($this->agentA->user);
        $this->getJson('/api/v1/agent/pigmi/deposits')
            ->assertOk()
            ->assertJsonFragment(['deposit_id' => $createdDeposit->id]);

        // 2. Deposit collection verified & rejected notifications use /pigmi/deposits/{deposit_id}, NOT /pigmi/history
        Setting::set('pigmi.auto_verify_upi', '0', 'boolean', 'pigmi');
        $subVerifyResp = $this->postJson("/api/v1/agent/pigmi/deposits/{$createdDeposit->id}/collect", [
            'amount' => 500,
            'payment_method' => 'UPI_QR',
            'idempotency_key' => 'qa-notif-dep-1',
        ])->assertCreated();

        $subRejectResp = $this->postJson("/api/v1/agent/pigmi/deposits/{$createdDeposit->id}/collect", [
            'amount' => 500,
            'payment_method' => 'UPI_QR',
            'idempotency_key' => 'qa-notif-dep-2',
        ])->assertCreated();

        $subVerify = DepositCollectionSubmission::findOrFail((int) $subVerifyResp->json('data.id'));
        $subReject = DepositCollectionSubmission::findOrFail((int) $subRejectResp->json('data.id'));

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.deposit-submissions.verify', $subVerify))
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.deposit-submissions.reject', $subReject), [
                'rejection_reason' => 'Unmatched payment',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'deposit_collection_verified',
            'entity_id' => $subVerify->id,
            'link_route' => "/pigmi/deposits/{$createdDeposit->id}",
        ]);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'deposit_collection_rejected',
            'entity_id' => $subReject->id,
            'link_route' => "/pigmi/deposits/{$createdDeposit->id}",
        ]);

        // 3. Pigmi-only agents never receive /commissions or /commissions/{id} notifications
        $pigmiDeposit = Deposit::create([
            'deposit_number' => 'DEP-PIGONLY-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->pigmiOnlyAgent->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 500.00,
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 7.0,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 6226.98,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $commission = Commission::create([
            'commission_number' => 'COM-PIGONLY-'.uniqid(),
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->pigmiOnlyAgent->id,
            'deposit_id' => $pigmiDeposit->id,
            'customer_id' => $this->customerA->id,
            'base_amount' => 500.00,
            'rate' => 2.0,
            'commission_rate' => 2.0,
            'calculated_amount' => 10.00,
            'commission_amount' => 10.00,
            'period' => now()->format('Y-m'),
            'status' => Commission::STATUS_PENDING,
        ]);

        $notifService = app(AgentNotificationService::class);
        $notifService->notifyCommissionEvent($commission, 'created', performedBy: $this->superAdmin);
        $notifService->notifyDepositEvent($pigmiDeposit, 'activated', performedBy: $this->superAdmin);

        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->pigmiOnlyAgent->id,
            'category' => AgentNotification::CATEGORY_COMMISSIONS,
        ]);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->pigmiOnlyAgent->id,
            'type' => 'deposit_activated',
            'link_route' => "/pigmi/deposits/{$pigmiDeposit->id}",
        ]);

        Sanctum::actingAs($this->pigmiOnlyAgent->user);
        $pigmiNotifs = $this->getJson('/api/v1/agent/notifications')->assertOk();
        foreach ($pigmiNotifs->json('data') as $item) {
            $route = (string) ($item['link_route'] ?? '');
            $this->assertStringStartsNotWith('/commissions', $route);
        }

        // 4. Lead city/location mapping preserves submitted city/location instead of falling back to Satara
        Sanctum::actingAs($this->agentA->user);
        $leadCreate = $this->postJson('/api/v1/agent/leads', [
            'name' => 'Lead Location Tester',
            'mobile' => '9876222333',
            'branch_id' => $this->branchA->id,
            'city' => 'Kolhapur',
            'status' => Lead::STATUS_NEW,
        ])->assertCreated();

        $leadId = (int) $leadCreate->json('data.id');
        $leadCreate->assertJsonPath('data.city', 'Kolhapur')
            ->assertJsonPath('data.location', 'Kolhapur')
            ->assertJsonPath('data.address', 'Kolhapur');

        $leadUpdate = $this->putJson("/api/v1/agent/leads/{$leadId}", [
            'location' => 'Sangli',
        ])->assertOk();

        $leadUpdate->assertJsonPath('data.city', 'Sangli')
            ->assertJsonPath('data.location', 'Sangli')
            ->assertJsonPath('data.address', 'Sangli');
    }
}
