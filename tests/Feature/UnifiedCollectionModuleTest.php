<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\CollectionAssignmentHistory;
use App\Models\CollectionPayment;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositInstallmentPenalty;
use App\Models\DepositScheme;
use App\Models\FinancialLedgerEntry;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\Setting;
use App\Models\User;
use App\Services\CollectionAssignmentService;
use App\Services\DepositSchemeCollectionService;
use App\Services\DepositSettlementService;
use App\Services\PigmiCollectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnifiedCollectionModuleTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin;

    protected Branch $branch;

    protected Agent $agentA;

    protected Agent $agentB;

    protected Customer $customer;

    protected DepositScheme $rdScheme;

    protected DepositScheme $fdScheme;

    protected Deposit $rdDeposit;

    protected Deposit $fdDeposit;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'Unified Test Branch',
            'code' => 'UTB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Unified SA',
            'email' => 'unified_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin = User::create([
            'name' => 'Unified Branch Admin',
            'email' => 'unified_ba_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $this->branchAdmin->roles()->attach($adminRole->id);

        $userA = User::create([
            'name' => 'Agent Alpha',
            'email' => 'agent_a_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $userA->roles()->attach($agentRole->id);

        $this->agentA = Agent::create([
            'user_id' => $userA->id,
            'name' => 'Agent Alpha',
            'email' => $userA->email,
            'phone' => '9876543210',
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $userB = User::create([
            'name' => 'Agent Beta',
            'email' => 'agent_b_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $userB->roles()->attach($agentRole->id);

        $this->agentB = Agent::create([
            'user_id' => $userB->id,
            'name' => 'Agent Beta',
            'email' => $userB->email,
            'phone' => '9876543211',
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->activateExistingAgent($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 5000,
            'daily_collection_limit' => 20000,
            'monthly_collection_limit' => 200000,
            'daily_transaction_limit' => 25,
        ], [], $this->superAdmin);

        $pigmiService->activateExistingAgent($this->agentB, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 5000,
            'daily_collection_limit' => 20000,
            'monthly_collection_limit' => 200000,
            'daily_transaction_limit' => 25,
        ], [], $this->superAdmin);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'Ramesh Kumar',
            'mobile' => '9123456789',
            'branch_id' => $this->branch->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );
        $fdType = SchemeType::firstOrCreate(
            ['code' => 'FD'],
            ['name' => 'Fixed Deposit', 'calculation_type' => 'LUMP_SUM', 'is_active' => true]
        );

        $this->rdScheme = DepositScheme::create([
            'name' => 'Test RD Scheme',
            'code' => 'TRD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => 'RD',
            'min_amount' => 100,
            'max_amount' => 50000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.0,
            'collection_frequency' => 'MONTHLY',
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->fdScheme = DepositScheme::create([
            'name' => 'Test FD Scheme',
            'code' => 'TFD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $fdType->id,
            'scheme_type' => 'FD',
            'min_amount' => 1000,
            'max_amount' => 500000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 9.0,
            'collection_frequency' => 'ONE_TIME',
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->rdDeposit = Deposit::create([
            'deposit_number' => 'DEP-RD-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => 'RD',
            'amount' => 1000.00,
            'start_date' => now()->subMonth()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 8.0,
            'maturity_date' => now()->addMonths(11)->toDateString(),
            'maturity_amount' => 12600.00,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        DepositCollection::create([
            'deposit_id' => $this->rdDeposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'installment_number' => 1,
            'due_date' => now()->subDays(5)->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $this->fdDeposit = Deposit::create([
            'deposit_number' => 'DEP-FD-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $this->fdScheme->id,
            'deposit_type' => 'FD',
            'amount' => 5000.00,
            'start_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'ONE_TIME',
            'interest_rate' => 9.0,
            'maturity_date' => now()->addYear()->toDateString(),
            'maturity_amount' => 5450.00,
            'status' => Deposit::STATUS_ACTIVE,
        ]);
    }

    public function test_only_super_admin_can_manage_customer_assignments_and_revocation_is_immediate(): void
    {
        // Branch admin cannot access customer assignment page
        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.assignments'))
            ->assertStatus(403);

        // Super admin assigns only RD deposit to Agent A
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.assignments.assign'), [
                'customer_id' => $this->customer->id,
                'agent_id' => $this->agentA->id,
                'assign_all' => false,
                'deposit_ids' => [$this->rdDeposit->id],
                'reason' => 'Initial RD assignment',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('collection_assignment_histories', [
            'customer_id' => $this->customer->id,
            'deposit_id' => $this->rdDeposit->id,
            'new_agent_id' => $this->agentA->id,
            'action' => CollectionAssignmentHistory::ACTION_ASSIGNED,
        ]);

        // Agent A can see RD deposit, cannot access FD deposit
        Sanctum::actingAs($this->agentA->user);
        $this->getJson('/api/v1/agent/pigmi/deposits')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.deposit_id', $this->rdDeposit->id);

        $this->getJson("/api/v1/agent/pigmi/deposits/{$this->fdDeposit->id}")
            ->assertStatus(403);

        // Reassign to Agent B -> Agent A access is immediately revoked
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.assignments.assign'), [
                'customer_id' => $this->customer->id,
                'agent_id' => $this->agentB->id,
                'assign_all' => true,
                'reason' => 'Reassigned to Beta',
            ])
            ->assertRedirect();

        Sanctum::actingAs($this->agentA->user);
        $this->getJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}")
            ->assertStatus(403);

        Sanctum::actingAs($this->agentB->user);
        $this->getJson('/api/v1/agent/pigmi/deposits')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_agent_permissions_enforce_cash_upi_registration_and_scheme_restrictions(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->updateAgentLimits($this->agentA, [
            'is_pigmi_enabled' => true,
            'allow_cash' => false,
            'allow_upi' => true,
            'allow_new_customer_registration' => false,
            'allow_all_schemes' => false,
            'scheme_ids' => [$this->rdScheme->id],
        ], $this->superAdmin);

        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customer, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);

        // Only RD scheme is returned
        $this->getJson('/api/v1/agent/pigmi/schemes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->rdScheme->id);

        // New customer registration is blocked
        $this->postJson('/api/v1/agent/pigmi/customers', [
            'name' => 'Blocked Customer',
            'mobile' => '9998887776',
        ])->assertStatus(422);

        // Cash collection is blocked
        $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 1000,
            'payment_method' => 'CASH',
        ])->assertStatus(422);
    }

    public function test_deposit_scheme_collection_verification_duplicate_utr_and_reversal(): void
    {
        Setting::set('pigmi.auto_verify_upi', '0', 'boolean', 'pigmi');

        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customer, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);

        $utr = (string) random_int(100000000000, 999999999999);
        // Submit 1500 (1000 for overdue installment #1 + 500 partial advance for installment #2)
        $resp = $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 1500,
            'payment_method' => 'UPI_QR',
            'utr_number' => $utr,
            'collection_mode' => 'MULTIPLE',
            'idempotency_key' => 'idem-dep-1',
        ])->assertStatus(201);

        $submissionId = (int) $resp->json('data.id');

        // Idempotency returns same submission
        $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 1500,
            'payment_method' => 'UPI_QR',
            'utr_number' => $utr,
            'idempotency_key' => 'idem-dep-1',
        ])->assertStatus(201)->assertJsonPath('data.id', $submissionId);

        // Duplicate UTR blocked
        $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 500,
            'payment_method' => 'UPI_QR',
            'utr_number' => $utr,
            'idempotency_key' => 'idem-dep-2',
        ])->assertStatus(422);

        // Pending acknowledgment receipt is available
        $this->getJson("/api/v1/agent/pigmi/deposit-collections/{$submissionId}/receipt")
            ->assertOk()
            ->assertJsonPath('is_pending_acknowledgment', true);

        // Admin verifies submission -> posts to DepositCollection & CollectionPayment
        $submission = DepositCollectionSubmission::findOrFail($submissionId);
        app(DepositSchemeCollectionService::class)->verifySubmission($submission, $this->branchAdmin, 'Verified via bank');

        $this->assertEquals(1500.00, (float) DepositCollection::where('deposit_id', $this->rdDeposit->id)->sum('paid_amount'));
        $this->assertEquals(2, CollectionPayment::where('deposit_id', $this->rdDeposit->id)->count());

        // Authorized reversal restores balances
        app(DepositSchemeCollectionService::class)->reverseSubmission($submission->fresh(), $this->superAdmin, 'Duplicate entry');
        $this->assertEquals(0.00, (float) DepositCollection::where('deposit_id', $this->rdDeposit->id)->sum('paid_amount'));
        $this->assertEquals(0, CollectionPayment::where('deposit_id', $this->rdDeposit->id)->count());
    }

    public function test_pigmi_collection_reversal_and_pdf_receipt_download(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $account = $pigmiService->enrollOrUpdateCustomerAccount($this->customer, [
            'assigned_agent_id' => $this->agentA->id,
            'target_amount' => 10000,
            'daily_expected_amount' => 500,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);

        $colResp = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'amount' => 500,
            'payment_method' => 'CASH',
            'idempotency_key' => 'idem-pigmi-rev-1',
        ])->assertStatus(201);

        $collectionId = (int) $colResp->json('data.id');

        // Download PDF receipt
        $pdfResp = $this->get("/api/v1/agent/pigmi/collections/{$collectionId}/receipt/pdf");
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));

        // Reverse verified Pigmi collection
        $collection = PigmiCollection::findOrFail($collectionId);
        $pigmiService->reverseCollection($collection, $this->superAdmin, 'Entered wrong amount');

        $this->assertEquals(0.00, (float) $account->fresh()->total_verified_deposits);
        $this->assertDatabaseHas('pigmi_customer_ledgers', [
            'pigmi_collection_id' => $collectionId,
            'entry_type' => 'REVERSAL',
            'amount' => 500.00,
        ]);
    }

    public function test_collection_reminders_command_runs_cleanly(): void
    {
        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customer, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);

        $this->artisan('pigmi:send-collection-reminders')
            ->assertExitCode(0);
    }

    public function test_advance_installments_can_be_collected_again_after_a_reversal(): void
    {
        $service = app(DepositSchemeCollectionService::class);

        $first = $this->submitRdCollection(2000);
        $service->verifySubmission($first, $this->branchAdmin);
        $service->reverseSubmission($first->fresh(), $this->superAdmin, 'Bounced');

        $service->verifySubmission($this->submitRdCollection(2000), $this->branchAdmin);

        $rows = DepositCollection::where('deposit_id', $this->rdDeposit->id)->orderBy('installment_number')->get();
        $this->assertSame([1, 2], $rows->pluck('installment_number')->all());
        $this->assertEquals(2000.00, (float) $rows->sum('paid_amount'));
    }

    public function test_collections_cannot_be_verified_or_reversed_once_the_deposit_is_closed(): void
    {
        $service = app(DepositSchemeCollectionService::class);

        $verified = $this->submitRdCollection(1000);
        $service->verifySubmission($verified, $this->branchAdmin);
        $pending = $this->submitRdCollection(1000);
        $this->rdDeposit->update(['status' => Deposit::STATUS_CLOSED]);

        foreach ([
            fn () => $service->verifySubmission($pending->fresh(), $this->branchAdmin),
            fn () => $service->reverseSubmission($verified->fresh(), $this->superAdmin, 'Too late'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected a closed deposit to reject the change.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }

        $this->assertEquals(1000.00, (float) DepositCollection::where('deposit_id', $this->rdDeposit->id)->sum('paid_amount'));
    }

    public function test_a_deposit_cannot_be_closed_while_a_collection_is_waiting_for_verification(): void
    {
        $this->submitRdCollection(1000);

        $result = app(DepositSettlementService::class)->executeDirectClose($this->rdDeposit, $this->superAdmin);

        $this->assertStringContainsString('waiting for verification', (string) $result['error']);
        $this->assertSame(Deposit::STATUS_ACTIVE, $this->rdDeposit->fresh()->status);
    }

    public function test_reversing_a_collection_reopens_the_late_fee_it_paid(): void
    {
        $service = app(DepositSchemeCollectionService::class);
        DepositCollection::where('deposit_id', $this->rdDeposit->id)->update(['due_date' => now()->subDays(40)->toDateString()]);

        $submission = $this->submitRdCollection(1000, 20);
        $service->verifySubmission($submission, $this->branchAdmin);
        $penalty = DepositInstallmentPenalty::where('deposit_id', $this->rdDeposit->id)->firstOrFail();
        $this->assertSame(DepositInstallmentPenalty::STATUS_PAID, $penalty->status);

        $service->reverseSubmission($submission->fresh(), $this->superAdmin, 'Wrong UTR');

        $penalty->refresh();
        $this->assertSame(DepositInstallmentPenalty::STATUS_ASSESSED, $penalty->status);
        $this->assertSame('20.00', $penalty->outstanding_penalty);
        $this->assertEquals(0.00, (float) $penalty->collection->penalty_paid_amount);
        $this->assertEquals(0.00, $this->netLatePenaltyIncome());

        $service->verifySubmission($this->submitRdCollection(1000, 20), $this->branchAdmin);

        $this->assertSame(DepositInstallmentPenalty::STATUS_PAID, $penalty->fresh()->status);
        $this->assertEquals(20.00, $this->netLatePenaltyIncome());
    }

    public function test_reversing_an_advance_pigmi_collection_restores_the_target_and_keeps_an_inactive_account_inactive(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $account = $pigmiService->enrollOrUpdateCustomerAccount($this->customer, [
            'assigned_agent_id' => $this->agentA->id,
            'target_amount' => 1000,
            'daily_expected_amount' => 500,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        Sanctum::actingAs($this->agentA->user);
        $response = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'amount' => 1500,
            'payment_method' => 'CASH',
            'allow_advance' => true,
            'idempotency_key' => 'idem-pigmi-adv-1',
        ])->assertStatus(201);
        $collection = PigmiCollection::findOrFail((int) $response->json('data.id'));
        if (! $collection->isVerified()) {
            $pigmiService->verifyCollection($collection, $this->superAdmin, null, true);
        }
        $this->assertEquals(1500.00, (float) $account->fresh()->target_amount);

        $account->update(['status' => PigmiCustomerAccount::STATUS_INACTIVE]);
        $pigmiService->reverseCollection($collection->fresh(), $this->superAdmin, 'Entered wrong amount');

        $account->refresh();
        $this->assertEquals(1000.00, (float) $account->target_amount);
        $this->assertEquals(1000.00, (float) $account->outstanding_balance);
        $this->assertSame(PigmiCustomerAccount::STATUS_INACTIVE, $account->status);
    }

    protected function submitRdCollection(float $amount, float $penalty = 0): DepositCollectionSubmission
    {
        Setting::set('pigmi.auto_verify_upi', '0', 'boolean', 'pigmi');
        app(CollectionAssignmentService::class)->assignCustomerToAgent($this->customer, $this->agentA, [
            'assign_all' => true,
        ], $this->superAdmin);
        Sanctum::actingAs($this->agentA->user);

        $response = $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => $amount,
            'penalty_amount' => $penalty,
            'payment_method' => 'UPI_QR',
            'utr_number' => (string) random_int(100000000000, 999999999999),
            'collection_mode' => 'MULTIPLE',
            'idempotency_key' => 'idem-'.Str::random(12),
        ])->assertStatus(201);

        return DepositCollectionSubmission::findOrFail((int) $response->json('data.id'));
    }

    protected function netLatePenaltyIncome(): float
    {
        $entries = FinancialLedgerEntry::where('deposit_id', $this->rdDeposit->id)
            ->where('account_head', FinancialLedgerEntry::HEAD_LATE_PENALTY_INCOME)
            ->get();

        return (float) $entries->where('direction', FinancialLedgerEntry::DIRECTION_CREDIT)->sum('amount')
            - (float) $entries->where('direction', FinancialLedgerEntry::DIRECTION_DEBIT)->sum('amount');
    }
}
