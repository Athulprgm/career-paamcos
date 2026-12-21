<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\User;
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PigmiCollectionApiTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $existingUser;

    protected Agent $existingAgent;

    protected Customer $customer;

    protected PigmiCustomerAccount $pigmiAccount;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $branch = Branch::create([
            'name' => 'API Pigmi Branch',
            'code' => 'APG'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'API Pigmi SA',
            'email' => 'apipigmi_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->existingUser = User::create([
            'name' => 'API Pigmi Agent',
            'email' => 'apipigmi_ag_'.uniqid().'@example.com',
            'password' => bcrypt('AgentPass@123'),
            'branch_id' => $branch->id,
        ]);
        $this->existingUser->roles()->attach($agentRole->id);

        $this->existingAgent = Agent::create([
            'user_id' => $this->existingUser->id,
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'name' => $this->existingUser->name,
            'email' => $this->existingUser->email,
            'phone' => '9811112222',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'API Pigmi Customer',
            'mobile' => '9811113333',
            'email' => 'apipigmi_cust_'.uniqid().'@example.com',
            'branch_id' => $branch->id,
            'agent_id' => $this->existingAgent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        app(PigmiQrService::class)->updateSettings([
            'bank_name' => 'MultiCred Co-op Bank',
            'payee_name' => 'Pristine Agro Society',
            'upi_id' => 'multicred@sbi',
            'qr_enabled' => true,
        ], null, $this->superAdmin);

        app(PigmiCollectionService::class)->activateExistingAgent($this->existingAgent, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 2000,
            'daily_collection_limit' => 3000,
            'monthly_collection_limit' => 10000,
            'daily_transaction_limit' => 2,
        ], [
            ['customer_id' => $this->customer->id, 'target_amount' => 5000],
        ], $this->superAdmin);

        $this->pigmiAccount = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();
    }

    public function test_dedicated_pigmi_only_agent_can_login_and_is_blocked_from_non_pigmi_endpoints(): void
    {
        $email = 'pigmi_only_'.uniqid().'@example.com';

        $created = app(PigmiCollectionService::class)->createDedicatedCollectionAgent([
            'name' => 'Pigmi Only Collector',
            'email' => $email,
            'phone' => '9822223333',
            'password' => 'PigmiOnly@123',
        ], [
            'per_transaction_limit' => 5000,
            'daily_collection_limit' => 50000,
            'monthly_collection_limit' => 1000000,
            'daily_transaction_limit' => 50,
        ], [], false, $this->superAdmin);

        $loginRes = $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => $email,
            'password' => 'PigmiOnly@123',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('agent.pigmi_enabled', true)
            ->assertJsonPath('agent.is_pigmi_only', true);

        $token = $loginRes->json('token');

        // Pigmi dashboard works
        $this->withToken($token)->getJson('/api/v1/agent/pigmi/dashboard')->assertOk();

        // Non-Pigmi endpoints are forbidden for Pigmi-only agents
        $this->withToken($token)->getJson('/api/v1/agent/leads')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/agent/downlines')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/agent/commissions')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/agent/shares/summary')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/agent/career/evaluation')->assertStatus(403);
        $this->assertNotNull($created['agent']->id);
    }

    public function test_pigmi_api_enforces_limits_outstanding_balance_duplicate_utr_and_receipts(): void
    {
        Sanctum::actingAs($this->existingUser);

        // 1. Bank QR with prefilled amount
        $qrRes = $this->getJson('/api/v1/agent/pigmi/bank-qr?amount=1500');
        $qrRes->assertOk()
            ->assertJsonPath('qr_enabled', true)
            ->assertJsonPath('upi_id', 'multicred@sbi');
        $this->assertNotEmpty($qrRes->json('qr_matrix'));

        // 2. Exceeds per-transaction limit (2000)
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 2500,
            'utr_number' => 'UTRFAIL001',
        ])->assertStatus(422);

        // 3. Valid submission with screenshot (1800)
        $utr1 = (string) random_int(100000000000, 999999999999);
        $ss = UploadedFile::fake()->image('payment.jpg', 400, 600);
        $col1Res = $this->post('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 1800,
            'utr_number' => $utr1,
            'screenshot' => $ss,
        ], ['Accept' => 'application/json']);

        $col1Res->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('limits.remaining_daily_amount', 1200)
            ->assertJsonPath('limits.remaining_daily_transactions', 1);

        $col1Id = (int) $col1Res->json('data.id');

        // 4. Duplicate UTR rejected
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'utr_number' => $utr1,
        ])->assertStatus(422);

        // 5. Exceeds remaining daily limit (1200 left)
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 1500,
            'utr_number' => (string) random_int(100000000000, 999999999999),
        ])->assertStatus(422);

        // 6. Second valid submission uses up daily txn count (2 of 2)
        $col2Res = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 1200,
            'utr_number' => (string) random_int(100000000000, 999999999999),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('limits.remaining_daily_transactions', 0);

        $col2Id = (int) $col2Res->json('data.id');

        // 7. Third submission blocked by daily transaction count limit
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 100,
            'utr_number' => (string) random_int(100000000000, 999999999999),
        ])->assertStatus(422);

        // 8. Pending acknowledgment available while awaiting admin verification
        $this->getJson("/api/v1/agent/pigmi/collections/{$col1Id}/receipt")
            ->assertOk()
            ->assertJsonPath('is_pending_acknowledgment', true);

        // 9. Authorized admin verifies both UPI payments after bank reconciliation
        $pigmiService = app(PigmiCollectionService::class);
        $pigmiService->verifyCollection(PigmiCollection::findOrFail($col1Id), $this->superAdmin, 'Bank credit matched');
        $pigmiService->verifyCollection(PigmiCollection::findOrFail($col2Id), $this->superAdmin, 'Bank credit matched');

        // 10. Receipt now available & customer ledger reflects 3000 verified / 2000 outstanding
        $this->getJson("/api/v1/agent/pigmi/collections/{$col1Id}/receipt")
            ->assertOk()
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('ledger_after_balance', 3200);

        $this->getJson("/api/v1/agent/pigmi/customers/{$this->pigmiAccount->id}")
            ->assertOk()
            ->assertJsonPath('customer.total_verified_deposits', 3000)
            ->assertJsonPath('customer.outstanding_balance', 2000);
    }

    public function test_agent_can_register_edit_filter_customers_and_collect_cash_partial_and_advance(): void
    {
        Sanctum::actingAs($this->existingUser);

        // 1. Existing customer starts as missed_today
        $this->getJson('/api/v1/agent/pigmi/customers?filter=missed_today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.missed_today', true);

        // 2. Agent registers a new open-ended daily Pigmi customer
        $createRes = $this->postJson('/api/v1/agent/pigmi/customers', [
            'name' => 'New Field Customer',
            'mobile' => '9876543210',
            'daily_expected_amount' => 200,
            'address' => 'Main Road',
            'pin_code' => '560001',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.name', 'New Field Customer')
            ->assertJsonPath('data.daily_expected_amount', 200);

        $newAccountId = (int) $createRes->json('data.pigmi_customer_account_id');
        $this->assertNotEmpty($createRes->json('data.customer_number'));
        $this->assertNotEmpty($createRes->json('data.pigmi_account_number'));

        // 3. Edit customer details & daily collection amount
        $this->putJson("/api/v1/agent/pigmi/customers/{$newAccountId}", [
            'name' => 'New Field Customer Updated',
            'mobile' => '9876543210',
            'daily_expected_amount' => 250,
        ])->assertOk()
            ->assertJsonPath('data.name', 'New Field Customer Updated')
            ->assertJsonPath('data.daily_expected_amount', 250);

        // 4. Immediate partial CASH collection (no UTR required)
        $cashRes = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $newAccountId,
            'amount' => 150,
            'payment_method' => 'CASH',
            'remarks' => 'Partial cash payment',
        ]);

        $cashRes->assertCreated()
            ->assertJsonPath('data.payment_method', 'CASH')
            ->assertJsonPath('data.status', 'VERIFIED');

        // 5. Advance UPI collection stays PENDING until admin verifies bank credit
        $upiRes = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $newAccountId,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => (string) random_int(100000000000, 999999999999),
            'allow_advance' => true,
        ]);

        $upiRes->assertCreated()
            ->assertJsonPath('data.payment_method', 'UPI_QR')
            ->assertJsonPath('data.status', 'PENDING');

        // 6. Customer now appears under collected_today, not missed_today
        $this->getJson('/api/v1/agent/pigmi/customers?filter=collected_today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pigmi_customer_account_id', $newAccountId);

        // 7. History summary & payment_method filter
        $this->getJson('/api/v1/agent/pigmi/collections?payment_method=CASH')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.cash_amount', 150)
            ->assertJsonPath('summary.upi_amount', 500);

        // 8. Editing open-ended daily Pigmi customer after verified deposits must keep status ACTIVE (not COMPLETED)
        $this->putJson("/api/v1/agent/pigmi/customers/{$newAccountId}", [
            'name' => 'New Field Customer Active',
            'mobile' => '9876543210',
            'daily_expected_amount' => 300,
        ])->assertOk()
            ->assertJsonPath('data.status', 'ACTIVE');

        // 9. Raise daily limit for email flow check, submit with customer_email & send_email=false, then resend receipt email
        app(PigmiCollectionService::class)->updateAgentLimits($this->existingAgent, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 2000,
            'daily_collection_limit' => 3000,
            'monthly_collection_limit' => 10000,
            'daily_transaction_limit' => 5,
        ], $this->superAdmin);

        $emailColRes = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $newAccountId,
            'amount' => 200,
            'payment_method' => 'CASH',
            'customer_email' => 'field.cust@example.com',
            'send_email' => false,
        ]);

        $emailColRes->assertCreated()
            ->assertJsonPath('data.customer_email', 'field.cust@example.com');

        $emailColId = (int) $emailColRes->json('data.id');
        $this->postJson("/api/v1/agent/pigmi/collections/{$emailColId}/send-email", [
            'email' => 'field.cust@example.com',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('email', 'field.cust@example.com');
    }

    public function test_dedicated_pigmi_agent_can_login_by_email_agent_id_member_code_and_phone(): void
    {
        $created = app(PigmiCollectionService::class)->createDedicatedCollectionAgent(
            agentData: [
                'name' => 'Pigmi Login Tester',
                'agent_id' => 'PAG-LOGIN-901',
                'email' => 'pigmi.login.tester@example.com',
                'phone' => '9876501234',
                'password' => 'Secret@12345',
                'branch_id' => $this->existingAgent->branch_id,
                'rank_id' => $this->existingAgent->rank_id,
            ],
            limits: [
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
            ],
            customerAssignments: [],
            sendWelcomeEmail: false,
            actor: $this->superAdmin,
        );

        $agent = $created['agent'];
        $agent->updateQuietly(['member_code' => 'MEM-PIGMI-901']);

        foreach ([
            'pigmi.login.tester@example.com',
            'PAG-LOGIN-901',
            'pag-login-901',
            'MEM-PIGMI-901',
            '9876501234',
        ] as $identifier) {
            $loginResponse = $this->postJson('/api/v1/agent/auth/login', [
                'identifier' => $identifier,
                'password' => 'Secret@12345',
            ]);

            $loginResponse->assertOk()
                ->assertJsonPath('agent.id', $agent->id)
                ->assertJsonPath('agent.agent_id', 'PAG-LOGIN-901')
                ->assertJsonPath('agent.pigmi_enabled', true)
                ->assertJsonPath('agent.is_pigmi_only', true);

            $token = (string) $loginResponse->json('token');
            $this->assertNotSame('', $token);

            $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/v1/agent/auth/me')
                ->assertOk()
                ->assertJsonPath('agent.id', $agent->id)
                ->assertJsonPath('agent.is_pigmi_only', true);

            $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/v1/agent/pigmi/dashboard')
                ->assertOk();
        }
    }

    public function test_free_field_pigmi_agent_without_branch_can_register_customer_with_variable_daily_amount(): void
    {
        $created = app(PigmiCollectionService::class)->createDedicatedCollectionAgent(
            agentData: [
                'name' => 'Free Field Pigmi Agent',
                'agent_id' => 'PAG-FREE-902',
                'email' => 'free.field.pigmi@example.com',
                'phone' => '9876509999',
                'password' => 'Secret@12345',
                'branch_id' => null,
                'rank_id' => $this->existingAgent->rank_id,
            ],
            limits: [
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
            ],
            customerAssignments: [],
            sendWelcomeEmail: false,
            actor: $this->superAdmin,
        );

        $agent = $created['agent'];
        $this->assertNull($agent->branch_id);

        Sanctum::actingAs($agent->user);

        $createRes = $this->postJson('/api/v1/agent/pigmi/customers', [
            'name' => 'Free Field Pigmi Customer',
            'mobile' => '8778788778',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.name', 'Free Field Pigmi Customer')
            ->assertJsonPath('data.mobile', '8778788778');

        $accountId = (int) $createRes->json('data.pigmi_customer_account_id');
        $this->assertDatabaseHas('pigmi_customer_accounts', [
            'id' => $accountId,
            'branch_id' => null,
            'daily_expected_amount' => null,
        ]);

        // Collect a variable amount immediately
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $accountId,
            'amount' => 175,
            'payment_method' => 'CASH',
        ])->assertCreated()
            ->assertJsonPath('data.amount', 175);
    }
}
