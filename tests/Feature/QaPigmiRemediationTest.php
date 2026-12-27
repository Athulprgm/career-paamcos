<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\Setting;
use App\Models\User;
use App\Services\CollectionAssignmentService;
use App\Services\DepositSchemeCollectionService;
use App\Services\PigmiCollectionService;
use App\Services\UpiPaymentValidationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

class QaPigmiRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdminA;

    protected User $branchAdminB;

    protected Branch $branchA;

    protected Branch $branchB;

    protected CareerLevel $rank;

    protected Agent $agentA;

    protected Agent $agentB;

    protected Customer $customerA;

    protected DepositScheme $rdScheme;

    protected Deposit $rdDeposit;

    protected PigmiCustomerAccount $pigmiAccountA;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $baRole = Role::firstOrCreate(['slug' => 'branch_admin'], ['name' => 'Branch Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branchA = Branch::create(['name' => 'QA Branch A', 'code' => 'QBA'.Str::upper(Str::random(4)), 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'QA Branch B', 'code' => 'QBB'.Str::upper(Str::random(4)), 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'QA SA',
            'email' => 'qa_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdminA = User::create([
            'name' => 'QA BA A',
            'email' => 'qa_baa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->branchAdminA->roles()->attach($baRole->id);

        $this->branchAdminB = User::create([
            'name' => 'QA BA B',
            'email' => 'qa_bab_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchB->id,
        ]);
        $this->branchAdminB->roles()->attach($baRole->id);

        $agentUserA = User::create([
            'name' => 'QA Agent A',
            'email' => 'qa_aga_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branchA->id,
        ]);
        $agentUserA->roles()->attach($agentRole->id);
        $this->agentA = Agent::create([
            'user_id' => $agentUserA->id,
            'branch_id' => $this->branchA->id,
            'rank_id' => $this->rank->id,
            'name' => $agentUserA->name,
            'email' => $agentUserA->email,
            'phone' => '9899001101',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $agentUserB = User::create([
            'name' => 'QA Agent B',
            'email' => 'qa_agb_'.uniqid().'@example.com',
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
            'phone' => '9899001102',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        Setting::set('pigmi.qr_enabled', true, 'boolean', 'pigmi');
        Setting::set('pigmi.upi_id', 'society@sbi', 'string', 'pigmi');
        Setting::set('pigmi.auto_verify_upi', false, 'boolean', 'pigmi');
        Setting::set('pigmi.auto_verify_cash', true, 'boolean', 'pigmi');
        Setting::set('pigmi.max_backdate_days', 7, 'integer', 'pigmi');
        Setting::clearRuntimeCache();

        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->activateExistingAgent($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 25000,
            'daily_collection_limit' => 50000,
            'monthly_collection_limit' => 500000,
            'daily_transaction_limit' => 20,
        ], [], $this->superAdmin);
        $pigmiService->activateExistingAgent($this->agentB, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 25000,
            'daily_collection_limit' => 50000,
            'monthly_collection_limit' => 500000,
            'daily_transaction_limit' => 20,
        ], [], $this->superAdmin);

        $this->customerA = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'QA Customer A',
            'mobile' => '9899002201',
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->pigmiAccountA = $pigmiService->enrollOrUpdateCustomerAccount($this->customerA, [
            'assigned_agent_id' => $this->agentA->id,
            'daily_expected_amount' => 200,
            'target_amount' => 0,
            'interest_rate' => 10.00,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );

        $this->rdScheme = DepositScheme::create([
            'name' => 'QA RD '.Str::upper(Str::random(4)),
            'code' => 'QRD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $rdType->id,
            'collection_frequency' => 'MONTHLY',
            'min_amount' => 500,
            'max_amount' => 50000,
            'min_tenure' => 3,
            'max_tenure' => 60,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->rdDeposit = Deposit::create([
            'deposit_number' => 'DEP-QAR-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customerA->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'deposit_type' => 'RD',
            'collection_frequency' => 'MONTHLY',
            'amount' => 1000.00,
            'tenure' => 3,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'start_date' => now()->subMonths(2)->toDateString(),
            'maturity_date' => now()->addMonth()->toDateString(),
            'maturity_amount' => 3100.00,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        DepositCollection::create([
            'deposit_id' => $this->rdDeposit->id,
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $this->agentA->id,
            'installment_number' => 1,
            'due_date' => now()->subDays(10)->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        app(CollectionAssignmentService::class)->assignCustomerToAgent(
            $this->customerA,
            $this->agentA,
            ['assign_all' => true],
            $this->superAdmin
        );
    }

    public function test_bug0037_recurring_overpayment_cap_and_api_max_validation(): void
    {
        Sanctum::actingAs($this->agentA->user);

        // Exceeds scheduled 3-month recurring balance (3000)
        $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 4000,
            'payment_method' => 'CASH',
        ])->assertStatus(422);

        // Exceeds API max validation bound
        $this->postJson("/api/v1/agent/pigmi/deposits/{$this->rdDeposit->id}/collect", [
            'amount' => 100000000,
            'payment_method' => 'CASH',
        ])->assertStatus(422);
    }

    public function test_bug0038_and_bug0039_reverse_submission_and_advance_installment_attribution(): void
    {
        Setting::set('pigmi.auto_verify_cash', false, 'boolean', 'pigmi');
        app(CollectionAssignmentService::class)->assignCustomerToAgent(
            $this->customerA,
            $this->agentB,
            ['assign_all' => true],
            $this->superAdmin
        );

        $service = app(DepositSchemeCollectionService::class);
        $utr = '423456789012';

        $submission = $service->submitDepositCollection(
            $this->agentB,
            $this->rdDeposit,
            [
                'amount' => 2000,
                'payment_method' => 'UPI_QR',
                'utr_number' => $utr,
                'collection_mode' => 'MULTIPLE',
            ],
            null,
            $this->agentB->user
        );

        // BUG-0080: agent cannot self-verify directly
        try {
            $service->verifySubmission($submission, $this->agentB->user, 'Self verify attempt');
            $this->fail('Expected ValidationException when agent attempts self-verification.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $verified = $service->verifySubmission($submission, $this->superAdmin, 'Verified');
        $allocs = $verified->allocation_summary;
        $this->assertCount(2, $allocs);

        $advanceInstId = (int) $allocs[1]['deposit_collection_id'];
        $advanceInst = DepositCollection::findOrFail($advanceInstId);
        // BUG-0039: advance installment attributes agent_id to sourcing agent ($deposit->agent_id = agentA)
        $this->assertSame((int) $this->agentA->id, (int) $advanceInst->agent_id);

        // Simulate generated commission + active rank allocation tied to installment #1
        $inst1Id = (int) $allocs[0]['deposit_collection_id'];
        $commission = Commission::create([
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'deposit_id' => $this->rdDeposit->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_collection_id' => $inst1Id,
            'base_amount' => 1000.00,
            'commission_rate' => 5.00,
            'commission_amount' => 50.00,
            'status' => Commission::STATUS_APPROVED,
        ]);
        $allocation = CommissionRankAllocation::create([
            'commission_ledger_id' => $commission->id,
            'source_type' => CommissionRankAllocation::SOURCE_COLLECTION,
            'source_id' => $inst1Id,
            'allocation_slot' => "col:{$inst1Id}",
            'deposit_id' => $this->rdDeposit->id,
            'deposit_collection_id' => $inst1Id,
            'originating_agent_id' => $this->agentA->id,
            'recipient_agent_id' => $this->agentA->id,
            'original_rank_level' => 1,
            'original_rank_name' => $this->rank->name,
            'recipient_rank_level' => 1,
            'recipient_rank_name' => $this->rank->name,
            'base_amount' => 1000.00,
            'rate' => 5.000,
            'allocated_amount' => 50.00,
            'status' => CommissionRankAllocation::STATUS_ACTIVE,
            'active_unique_key' => CommissionRankAllocation::buildActiveUniqueKey("col:{$inst1Id}", 1),
        ]);

        // Reversal reverses commission + allocation, clears UTR, soft-deletes advance row, marks overdue
        $service->reverseSubmission($verified, $this->superAdmin, 'Reversal QA check');

        $this->assertSame(Commission::STATUS_REJECTED, $commission->fresh()->status);
        $this->assertSame(CommissionRankAllocation::STATUS_REVERSED, $allocation->fresh()->status);
        $this->assertNull($allocation->fresh()->active_unique_key);

        $inst1 = DepositCollection::findOrFail($inst1Id);
        $this->assertSame(DepositCollection::STATUS_OVERDUE, $inst1->status);
        $this->assertNull($inst1->reference_number);
        $this->assertNull($inst1->verified_by);
        $this->assertNull(DepositCollection::find($advanceInstId));

        // UTR can now be validated as unique again
        app(UpiPaymentValidationService::class)->assertUniqueUtrAcrossModules($utr);
    }

    public function test_bug0075_accrued_interest_excludes_reversed_credits(): void
    {
        $collection = PigmiCollection::create([
            'collection_number' => 'PGM-REV-'.Str::upper(Str::random(5)),
            'receipt_number' => 'RCP-REV-'.Str::upper(Str::random(5)),
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'amount' => 10000.00,
            'collection_date' => now()->subDays(365)->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CSH-REV-'.Str::upper(Str::random(5)),
            'status' => PigmiCollection::STATUS_REVERSED,
        ]);

        PigmiCustomerLedger::create([
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'pigmi_collection_id' => $collection->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'entry_type' => PigmiCustomerLedger::ENTRY_CREDIT,
            'amount' => 10000.00,
            'verified_deposits_before' => 0,
            'verified_deposits_after' => 10000,
            'outstanding_before' => 0,
            'outstanding_after' => 0,
            'collection_date' => now()->subDays(365)->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => $collection->utr_number,
            'receipt_number' => $collection->receipt_number,
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        PigmiCustomerLedger::create([
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'pigmi_collection_id' => $collection->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'entry_type' => PigmiCustomerLedger::ENTRY_REVERSAL,
            'amount' => 10000.00,
            'verified_deposits_before' => 10000,
            'verified_deposits_after' => 0,
            'outstanding_before' => 0,
            'outstanding_after' => 0,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => $collection->utr_number,
            'receipt_number' => $collection->receipt_number.'-REV',
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        $this->assertSame(0.00, $this->pigmiAccountA->fresh()->calculateAccruedInterest());
    }

    public function test_bug0076_backdate_bound_and_limit_enforcement(): void
    {
        $validator = app(UpiPaymentValidationService::class);
        $yesterday = Carbon::now(UpiPaymentValidationService::TIMEZONE)->subDay()->toDateString();
        $this->assertSame($yesterday, $validator->validateCollectionDate($yesterday));

        try {
            $validator->validateCollectionDate(Carbon::now(UpiPaymentValidationService::TIMEZONE)->subDays(30)->toDateString());
            $this->fail('Expected ValidationException for overly backdated collection date.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Daily limit bypass via yesterday's collection_date created today is blocked
        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->updateAgentLimits($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 1000,
            'daily_collection_limit' => 1000,
            'monthly_collection_limit' => 5000,
            'daily_transaction_limit' => 5,
        ], $this->superAdmin);

        $pigmiService->submitCollection($this->agentA, [
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'amount' => 1000,
            'payment_method' => 'CASH',
            'collection_date' => $yesterday,
        ], null, $this->agentA->user);

        try {
            $pigmiService->submitCollection($this->agentA, [
                'pigmi_customer_account_id' => $this->pigmiAccountA->id,
                'amount' => 500,
                'payment_method' => 'CASH',
                'collection_date' => Carbon::now(UpiPaymentValidationService::TIMEZONE)->toDateString(),
            ], null, $this->agentA->user);
            $this->fail('Expected ValidationException blocking daily limit bypass via backdating.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_bug0077_auto_verify_upi_requires_complete_proof_metadata(): void
    {
        Setting::set('pigmi.auto_verify_upi', true, 'boolean', 'pigmi');
        Setting::clearRuntimeCache();

        $pigmiService = app(PigmiCollectionService::class);
        $collection = $pigmiService->submitCollection($this->agentA, [
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'amount' => 250,
            'payment_method' => 'UPI_QR',
        ], null, $this->agentA->user);

        $this->assertSame(PigmiCollection::STATUS_PENDING, $collection->status);
    }

    public function test_bug0079_and_bug0081_null_branch_scope_and_settlement_guards(): void
    {
        $nullBranchAgentUser = User::create([
            'name' => 'Free Field QA',
            'email' => 'qa_free_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $nullBranchAgent = Agent::create([
            'user_id' => $nullBranchAgentUser->id,
            'branch_id' => null,
            'rank_id' => $this->rank->id,
            'name' => $nullBranchAgentUser->name,
            'email' => $nullBranchAgentUser->email,
            'phone' => '9899003301',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
        app(PigmiCollectionService::class)->activateExistingAgent($nullBranchAgent, ['is_pigmi_enabled' => true], [], $this->superAdmin);

        // Branch admin cannot view null-branch agent
        $this->actingAs($this->branchAdminA)
            ->get(route('admin.pigmi.agents.show', $nullBranchAgent))
            ->assertStatus(403);

        // Branch admin cannot assign cross-branch agent
        $this->actingAs($this->branchAdminA)
            ->post(route('admin.pigmi.customers.store'), [
                'creation_mode' => 'new',
                'name' => 'Cross Branch Test',
                'mobile' => '9899004401',
                'assigned_agent_id' => $this->agentB->id,
            ])
            ->assertStatus(403);

        // Future settlement date rejected
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.settlements.store'), [
                'agent_id' => $this->agentA->id,
                'settled_amount' => 100,
                'settlement_date' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors('settlement_date');
    }

    public function test_bug0083_receipt_endpoints_block_rejected_and_reversed(): void
    {
        $collection = PigmiCollection::create([
            'collection_number' => 'PGM-BLK-'.Str::upper(Str::random(5)),
            'pigmi_customer_account_id' => $this->pigmiAccountA->id,
            'customer_id' => $this->customerA->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branchA->id,
            'amount' => 100,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CSH-BLK-'.Str::upper(Str::random(5)),
            'status' => PigmiCollection::STATUS_REVERSED,
        ]);

        Sanctum::actingAs($this->agentA->user);
        $this->get("/api/v1/agent/pigmi/collections/{$collection->id}/receipt/pdf")->assertStatus(403);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.collections.receipt', $collection))
            ->assertStatus(403);
    }

    public function test_bug0084_agent_show_view_has_single_permissions_card_and_reversed_badge(): void
    {
        $content = (string) file_get_contents(resource_path('views/admin/pigmi/agent-show.blade.php'));
        $this->assertSame(1, substr_count($content, 'Granular Collection & Scheme Permissions'));
        $this->assertSame(1, substr_count($content, 'id="permPigmiDaily"'));
        $this->assertStringContainsString('STATUS_REVERSED', $content);
        $this->assertStringContainsString('>Reversed<', $content);
    }

    public function test_bug0115_estimate_total_installments_matches_deposit_formulas(): void
    {
        $service = app(DepositSchemeCollectionService::class);
        $method = new ReflectionMethod($service, 'estimateTotalInstallments');
        $method->setAccessible(true);

        $weeklyDeposit = new Deposit(['tenure' => 12, 'tenure_unit' => 'WEEKS']);
        $this->assertSame(12, $method->invoke($service, $weeklyDeposit, 'WEEKLY', false));

        $dailyYearDeposit = new Deposit(['tenure' => 1, 'tenure_unit' => 'YEARS']);
        $this->assertSame(365, $method->invoke($service, $dailyYearDeposit, 'DAILY', false));
    }
}
