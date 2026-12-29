<?php

namespace Tests\Feature;

use App\Mail\SharePurchaseInvoiceMail;
use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AgentNotification;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\FinancialYear;
use App\Models\PigmiCollection;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\ShareAccount;
use App\Models\User;
use App\Services\CollectionAssignmentService;
use App\Services\DepositSchemeCollectionService;
use App\Services\PigmiCollectionService;
use App\Services\ShareManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentAppIntegrationParityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected CareerLevel $rank;

    protected Agent $agentA;

    protected Agent $agentB;

    protected Agent $childAgent;

    protected Agent $grandchildAgent;

    protected Customer $customer;

    protected DepositScheme $rdScheme;

    protected Deposit $rdDeposit;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'Parity Branch',
            'code' => 'PRB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Parity Super Admin',
            'email' => 'parity_sa_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->agentA = $this->createActiveAgent($agentRole, 'Agent A');
        $this->agentB = $this->createActiveAgent($agentRole, 'Agent B');
        $this->childAgent = $this->createActiveAgent($agentRole, 'Direct Child', $this->agentA->id);
        $this->grandchildAgent = $this->createActiveAgent($agentRole, 'Indirect Grandchild', $this->childAgent->id);

        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->activateExistingAgent($this->agentA, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 50000,
            'daily_collection_limit' => 200000,
            'monthly_collection_limit' => 500000,
            'daily_transaction_limit' => 50,
            'allow_cash' => true,
            'allow_upi' => true,
            'allow_all_schemes' => true,
        ], [], $this->superAdmin);

        $pigmiService->activateExistingAgent($this->agentB, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 50000,
            'daily_collection_limit' => 200000,
            'monthly_collection_limit' => 500000,
            'daily_transaction_limit' => 50,
        ], [], $this->superAdmin);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'Parity Customer',
            'mobile' => '9898989898',
            'email' => 'parity_cust_'.uniqid().'@example.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );

        $this->rdScheme = DepositScheme::create([
            'name' => 'Parity RD Scheme',
            'code' => 'PRD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => 'RD',
            'min_amount' => 100,
            'max_amount' => 50000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.5,
            'collection_frequency' => 'MONTHLY',
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->rdDeposit = Deposit::create([
            'deposit_number' => 'DEP-PAR-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'amount' => 12000,
            'installment_amount' => 1000,
            'interest_rate' => 7.5,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'start_date' => now()->toDateString(),
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        app(CollectionAssignmentService::class)->assignCustomerToAgent(
            $this->customer,
            $this->agentA,
            ['assign_all' => true],
            $this->superAdmin
        );
    }

    protected function createActiveAgent(Role $agentRole, string $name, ?int $parentAgentId = null): Agent
    {
        $email = Str::slug($name).'_'.uniqid().'@example.com';
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach($agentRole->id);

        return Agent::create([
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'parent_agent_id' => $parentAgentId,
            'name' => $name,
            'email' => $email,
            'phone' => '98'.random_int(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    public function test_reversed_pigmi_collection_is_excluded_from_dashboard_and_history_totals_and_notifies_agent(): void
    {
        $pigmiService = app(PigmiCollectionService::class);
        $account = $pigmiService->enrollOrUpdateCustomerAccount($this->customer, [
            'daily_expected_amount' => 100,
            'target_amount' => 5000,
            'assigned_agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
        ], $this->superAdmin);

        $kept = $pigmiService->submitCollection($this->agentA, [
            'pigmi_customer_account_id' => $account->id,
            'amount' => 500,
            'payment_method' => 'CASH',
            'collection_date' => now()->toDateString(),
            'idempotency_key' => 'keep-'.uniqid(),
        ], null, $this->agentA->user);
        if (! $kept->isVerified()) {
            $kept = $pigmiService->verifyCollection($kept, $this->superAdmin, 'Verified');
        }

        $rev = $pigmiService->submitCollection($this->agentA, [
            'pigmi_customer_account_id' => $account->id,
            'amount' => 300,
            'payment_method' => 'CASH',
            'collection_date' => now()->toDateString(),
            'idempotency_key' => 'rev-'.uniqid(),
        ], null, $this->agentA->user);
        if (! $rev->isVerified()) {
            $rev = $pigmiService->verifyCollection($rev, $this->superAdmin, 'Verified');
        }
        $pigmiService->reverseCollection($rev, $this->superAdmin, 'Entered twice');

        $this->assertTrue(
            AgentNotification::where('agent_id', $this->agentA->id)
                ->where('type', 'pigmi_collection_reversed')
                ->where('entity_id', $rev->id)
                ->exists()
        );

        Sanctum::actingAs($this->agentA->user);

        $dashRes = $this->getJson('/api/v1/agent/pigmi/dashboard')->assertOk();
        $this->assertEquals(500.0, (float) $dashRes->json('kpis.today_cash_amount'));
        $this->assertEquals(500.0, (float) $dashRes->json('kpis.monthly_cash_amount'));
        $this->assertSame(1, (int) $dashRes->json('kpis.reversed_count'));
        $this->assertEquals(500.0, (float) $dashRes->json('cash_settlement_summary.pending_settlement'));

        $histRes = $this->getJson('/api/v1/agent/pigmi/collections')->assertOk();
        $this->assertEquals(500.0, (float) $histRes->json('summary.today_amount'));
        $this->assertEquals(500.0, (float) $histRes->json('summary.cash_amount'));

        $detailRes = $this->getJson("/api/v1/agent/pigmi/collections/{$rev->id}")->assertOk();
        $this->assertSame(PigmiCollection::STATUS_REVERSED, $detailRes->json('status'));
        $this->assertSame('Entered twice', $detailRes->json('reversal_reason'));
    }

    public function test_deposit_collection_show_receipt_signed_url_summary_email_and_idor(): void
    {
        Mail::fake();

        $service = app(DepositSchemeCollectionService::class);
        $submission = $service->submitDepositCollection(
            $this->agentA,
            $this->rdDeposit,
            [
                'amount' => 1000,
                'payment_method' => 'CASH',
                'collection_date' => now()->toDateString(),
                'collection_mode' => 'ADVANCE',
                'idempotency_key' => 'dep-parity-'.uniqid(),
            ],
            null,
            $this->agentA->user
        );

        Sanctum::actingAs($this->agentA->user);

        $this->getJson("/api/v1/agent/pigmi/deposit-collections/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('id', $submission->id)
            ->assertJsonPath('collection_mode', 'ADVANCE');

        $receiptRes = $this->getJson("/api/v1/agent/pigmi/deposit-collections/{$submission->id}/receipt")
            ->assertOk();
        $this->assertNotEmpty($receiptRes->json('printable_url'));

        $histRes = $this->getJson('/api/v1/agent/pigmi/deposit-collections')->assertOk();
        $this->assertEquals(1000.0, (float) $histRes->json('summary.today_amount'));
        $this->assertEquals(1000.0, (float) $histRes->json('summary.cash_amount'));

        $this->postJson("/api/v1/agent/pigmi/deposit-collections/{$submission->id}/send-email", [
            'email' => $this->customer->email,
        ])->assertOk()->assertJsonPath('success', true);

        // IDOR check: Agent B cannot read or email Agent A's submission
        Sanctum::actingAs($this->agentB->user);
        $this->getJson("/api/v1/agent/pigmi/deposit-collections/{$submission->id}")->assertNotFound();
        $this->postJson("/api/v1/agent/pigmi/deposit-collections/{$submission->id}/send-email")->assertNotFound();
    }

    public function test_share_invoice_send_email_endpoint_enforces_approval_and_ownership(): void
    {
        Mail::fake();

        $shareService = app(ShareManagementService::class);
        $tx = $shareService->recordSharePurchase([
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'holder_id' => $this->agentA->id,
            'shares_count' => 10,
            'payment_mode' => 'CASH',
            'payment_date' => now()->toDateString(),
            'idempotency_key' => 'sh-mail-'.uniqid(),
        ], $this->agentA->user);

        Sanctum::actingAs($this->agentA->user);
        $this->postJson("/api/v1/agent/shares/transactions/{$tx->id}/send-email")->assertForbidden();

        $approver = User::create([
            'name' => 'Parity Approver',
            'email' => 'parity_approver_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
        ]);
        $approver->roles()->attach(Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active'])->id);

        $tx = $shareService->verifyTransaction($tx, $this->superAdmin, 'Verified');
        $tx = $shareService->approveTransaction($tx, $approver, 'Approved');

        $this->postJson("/api/v1/agent/shares/transactions/{$tx->id}/send-email", [
            'email' => 'recipient@example.com',
        ])->assertOk()->assertJsonPath('success', true);

        Mail::assertSent(SharePurchaseInvoiceMail::class, fn ($mail) => $mail->hasTo('recipient@example.com'));

        Sanctum::actingAs($this->agentB->user);
        $this->postJson("/api/v1/agent/shares/transactions/{$tx->id}/send-email")->assertNotFound();
    }

    public function test_downline_scope_direct_indirect_all_and_tree_idor(): void
    {
        Sanctum::actingAs($this->agentA->user);

        $directRes = $this->getJson('/api/v1/agent/downlines?scope=direct')->assertOk();
        $this->assertSame(1, (int) $directRes->json('kpis.direct_count'));
        $this->assertSame(1, (int) $directRes->json('kpis.indirect_count'));
        $this->assertSame(2, (int) $directRes->json('kpis.total_downlines'));
        $this->assertCount(1, $directRes->json('data'));
        $this->assertSame($this->childAgent->id, $directRes->json('data.0.id'));

        $indirectRes = $this->getJson('/api/v1/agent/downlines?scope=indirect')->assertOk();
        $this->assertCount(1, $indirectRes->json('data'));
        $this->assertSame($this->grandchildAgent->id, $indirectRes->json('data.0.id'));
        $this->assertSame(2, $indirectRes->json('data.0.depth'));
        $this->assertFalse((bool) $indirectRes->json('data.0.is_direct'));

        $this->getJson("/api/v1/agent/downlines/{$this->grandchildAgent->id}")
            ->assertOk()
            ->assertJsonPath('depth', 2);

        $this->getJson("/api/v1/agent/downlines/{$this->agentB->id}")->assertNotFound();
    }

    public function test_career_targets_endpoint_returns_fy_summary(): void
    {
        FinancialYear::firstOrCreate(
            ['code' => 'FY2026-27'],
            [
                'name' => 'FY 2026-27',
                'start_date' => '2026-04-01',
                'end_date' => '2027-03-31',
                'is_current' => true,
                'status' => 'active',
            ]
        );

        Sanctum::actingAs($this->agentA->user);
        $this->getJson('/api/v1/agent/career/targets')
            ->assertOk()
            ->assertJsonStructure([
                'financial_year' => ['id', 'code', 'name'],
                'targets' => ['total_deposit', 'fd_percentage', 'rd_percentage', 'recruitment'],
                'deposit' => ['total_achieved', 'total_percentage', 'is_target_met'],
                'recruitment' => ['target', 'achieved', 'percentage', 'is_recruitment_met'],
            ]);
    }

    public function test_deactivating_agent_revokes_sanctum_and_device_tokens(): void
    {
        $token = $this->agentA->user->createToken('mobile-test');
        AgentDeviceToken::create([
            'agent_id' => $this->agentA->id,
            'user_id' => $this->agentA->user->id,
            'token' => 'fcm-token-'.uniqid(),
            'token_hash' => hash('sha256', 'fcm-token-'.uniqid()),
            'platform' => 'android',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.agents.toggle-status', $this->agentA))
            ->assertRedirect();

        $this->assertSame(0, $this->agentA->user->tokens()->count());
        $this->assertSame(0, AgentDeviceToken::where('agent_id', $this->agentA->id)->where('is_active', true)->count());
        $this->assertNotNull($token->accessToken);
    }

    public function test_self_password_change_revokes_other_sessions_only(): void
    {
        $otherToken = $this->agentA->user->createToken('old-device');
        $currentToken = $this->agentA->user->createToken('current-device');

        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->postJson('/api/v1/agent/profile/password', [
                'current_password' => 'password123',
                'new_password' => 'NewSecret@123',
                'new_password_confirmation' => 'NewSecret@123',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
    }
}
