<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PigmiCollectionModuleTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Role $agentRole;

    protected Branch $branch;

    protected CareerLevel $rank;

    protected Agent $existingAgent;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'Pigmi Test Branch',
            'code' => 'PGT'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Pigmi Super Admin',
            'email' => 'pigmi_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $existingUser = User::create([
            'name' => 'Existing Field Agent',
            'email' => 'existing_ag_'.uniqid().'@example.com',
            'password' => bcrypt('Secret123!'),
            'branch_id' => $this->branch->id,
        ]);
        $existingUser->roles()->attach($this->agentRole->id);

        $this->existingAgent = Agent::create([
            'user_id' => $existingUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'name' => $existingUser->name,
            'email' => $existingUser->email,
            'phone' => '9800001111',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Pigmi Customer One',
            'mobile' => '9800002222',
            'email' => 'pigmi_cust_'.uniqid().'@example.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->existingAgent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    public function test_super_admin_can_activate_existing_agent_and_assign_existing_customer(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => 25000,
            ]);

        $response->assertRedirect(route('admin.pigmi.agents'));

        $this->assertDatabaseHas('pigmi_agent_settings', [
            'agent_id' => $this->existingAgent->id,
            'is_pigmi_enabled' => 1,
            'is_pigmi_only' => 0,
            'per_transaction_limit' => '5000.00',
        ]);

        $this->assertDatabaseHas('pigmi_customer_accounts', [
            'customer_id' => $this->customer->id,
            'assigned_agent_id' => $this->existingAgent->id,
            'target_amount' => '25000.00',
            'outstanding_balance' => '25000.00',
            'total_verified_deposits' => '0.00',
        ]);

        // Ensure existing customer record was reused, not duplicated
        $this->assertSame(1, Customer::where('id', $this->customer->id)->count());
    }

    public function test_super_admin_can_create_dedicated_pigmi_collection_agent_and_update_bank_qr(): void
    {
        $email = 'dedicated_pigmi_'.uniqid().'@example.com';

        $createRes = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Dedicated Collector',
                'email' => $email,
                'phone' => '9800003333',
                'password' => 'Collect@123',
                'branch_id' => $this->branch->id,
                'per_transaction_limit' => 3000,
                'daily_collection_limit' => 30000,
                'monthly_collection_limit' => 500000,
                'daily_transaction_limit' => 25,
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => 15000,
                'send_welcome_email' => 0,
            ]);

        $createRes->assertRedirect(route('admin.pigmi.agents'));

        $newAgent = Agent::where('email', $email)->firstOrFail();
        $this->assertTrue($newAgent->isPigmiEnabled());
        $this->assertTrue($newAgent->isPigmiOnly());

        // Bank QR upload & configuration
        $qrFile = UploadedFile::fake()->image('bank-qr.png', 300, 300);
        $qrRes = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.bank-qr.update'), [
                'bank_name' => 'MultiCred Co-op Bank',
                'payee_name' => 'Pristine Agro Society',
                'upi_id' => 'multicred@sbi',
                'qr_enabled' => 1,
                'qr_image' => $qrFile,
            ]);

        $qrRes->assertRedirect(route('admin.pigmi.bank-qr'));
        $this->assertDatabaseHas('settings', [
            'key' => 'pigmi.upi_id',
            'value' => 'multicred@sbi',
        ]);

        $preview = $this->actingAs($this->superAdmin)
            ->getJson(route('admin.pigmi.bank-qr.preview', ['amount' => 750]));
        $preview->assertOk()
            ->assertJsonStructure(['upi_uri', 'qr_svg', 'qr_svg_data_uri']);
        $this->assertStringContainsString('am=750.00', $preview->json('upi_uri'));
    }

    public function test_admin_verification_and_rejection_lifecycle_and_exports(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => 10000,
            ]);

        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();

        $pendingCol = PigmiCollection::create([
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'amount' => 2500.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_UPI_QR,
            'utr_number' => 'UTR'.uniqid(),
            'status' => PigmiCollection::STATUS_PENDING,
        ]);

        // Confirmed ledger must NOT be updated while pending
        $account->refresh();
        $this->assertSame('0.00', (string) $account->total_verified_deposits);
        $this->assertSame('10000.00', (string) $account->outstanding_balance);

        // Verify payment as Super Admin
        $verifyRes = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.collections.verify', $pendingCol), [
                'verification_remarks' => 'Matched in bank statement',
            ]);
        $verifyRes->assertRedirect();

        $pendingCol->refresh();
        $account->refresh();
        $this->assertSame(PigmiCollection::STATUS_VERIFIED, $pendingCol->status);
        $this->assertNotEmpty($pendingCol->receipt_number);
        $this->assertSame('2500.00', (string) $account->total_verified_deposits);
        $this->assertSame('7500.00', (string) $account->outstanding_balance);
        $this->assertSame(1, PigmiCustomerLedger::where('pigmi_collection_id', $pendingCol->id)->count());

        // Reject a second submission and confirm ledger stays at 2500 / 7500
        $rejectCol = PigmiCollection::create([
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'amount' => 1000.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_UPI_QR,
            'utr_number' => 'UTRREJ'.uniqid(),
            'status' => PigmiCollection::STATUS_PENDING,
        ]);

        $rejectRes = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.collections.reject', $rejectCol), [
                'rejection_reason' => 'UTR not credited in bank account',
            ]);
        $rejectRes->assertRedirect();

        $rejectCol->refresh();
        $account->refresh();
        $this->assertSame(PigmiCollection::STATUS_REJECTED, $rejectCol->status);
        $this->assertNull($rejectCol->active_utr_key);
        $this->assertSame('2500.00', (string) $account->total_verified_deposits);
        $this->assertSame('7500.00', (string) $account->outstanding_balance);

        // Dashboard, Ledger, Reports & PDF/Excel exports
        $this->actingAs($this->superAdmin)->get(route('admin.pigmi.dashboard'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.pigmi.ledger.show', $account))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.pigmi.collections.receipt', $pendingCol))->assertOk();

        $pdfRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.reports.export', ['report_type' => 'daily', 'format' => 'pdf']));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdfRes->getContent());

        $excelRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.reports.export', ['report_type' => 'customer_ledger', 'format' => 'excel']));
        $excelRes->assertOk();
    }

    public function test_create_collection_agent_works_with_welcome_email_and_blank_optional_fields_and_shows_validation_errors(): void
    {
        $email = 'col_default_'.uniqid().'@example.com';

        $res = $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Default Flow Collector',
                'agent_id' => '',
                'email' => $email,
                'phone' => '9800004444',
                'password' => '',
                'branch_id' => '',
                'joining_date' => '',
                'send_welcome_email' => '1',
                'per_transaction_limit' => '5000',
                'daily_collection_limit' => '50000',
                'monthly_collection_limit' => '1000000',
                'daily_transaction_limit' => '50',
                'default_target_amount' => '50000',
            ]);

        $res->assertRedirect(route('admin.pigmi.agents'));
        $this->assertDatabaseHas('agents', ['email' => $email, 'status' => 'active']);
        $this->assertDatabaseHas('users', ['email' => $email]);

        // Duplicate email shows validation error cleanly
        $dupRes = $this->actingAs($this->superAdmin)
            ->from(route('admin.pigmi.agents.create-collection-agent'))
            ->followingRedirects()
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Duplicate Email Collector',
                'email' => $email,
                'phone' => '9800005555',
                'per_transaction_limit' => '5000',
                'daily_collection_limit' => '50000',
                'monthly_collection_limit' => '1000000',
                'daily_transaction_limit' => '50',
            ]);

        $dupRes->assertOk();
        $dupRes->assertSee('Please fix the following errors:');
    }

    public function test_normal_agent_and_collection_agent_web_login_and_pigmi_separation(): void
    {
        // 1. Normal agent without Pigmi enabled logs into agent.dashboard and cannot access agent.pigmi.dashboard
        $this->post(route('agent.login.post'), [
            'login' => $this->existingAgent->email,
            'password' => 'Secret123!',
        ])->assertRedirect(route('agent.dashboard'));

        $this->get(route('agent.pigmi.dashboard'))->assertForbidden();
        $this->post(route('logout'));

        // 2. Assign Pigmi to normal agent -> can now access agent.pigmi.dashboard AND agent.dashboard
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => 10000,
            ]);
        $this->post(route('logout'));

        $this->post(route('agent.login.post'), [
            'login' => $this->existingAgent->email,
            'password' => 'Secret123!',
        ])->assertRedirect(route('agent.dashboard'));
        $this->get(route('agent.pigmi.dashboard'))->assertOk();
        $this->post(route('logout'));

        // 3. Dedicated Pigmi-only collection agent logs into agent.pigmi.dashboard and is separated from agent.dashboard
        $collectorEmail = 'web_collector_'.uniqid().'@example.com';
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Web Pigmi Collector',
                'email' => $collectorEmail,
                'phone' => '9800006666',
                'password' => 'Collect@123',
                'branch_id' => $this->branch->id,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
                'send_welcome_email' => 0,
            ]);
        $this->post(route('logout'));

        $this->post(route('agent.login.post'), [
            'login' => $collectorEmail,
            'password' => 'Collect@123',
        ])->assertRedirect(route('agent.pigmi.dashboard'));

        $this->get(route('agent.dashboard'))->assertRedirect(route('agent.pigmi.dashboard'));
    }

    public function test_admin_open_ended_enrollment_auto_verify_toggle_email_and_agent_web_portal_features(): void
    {
        // 1. Admin enrolls existing customer with open-ended target (0) and toggles auto_verify_upi off
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
            ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.customers.store'), [
                'customer_id' => $this->customer->id,
                'assigned_agent_id' => $this->existingAgent->id,
                'target_amount' => 0,
                'daily_expected_amount' => 250,
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();
        $this->assertSame('0.00', (string) $account->target_amount);

        // Toggle auto_verify_upi off in Bank QR settings
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.bank-qr.update'), [
                'bank_name' => 'MultiCred Bank',
                'payee_name' => 'Pristine Agro',
                'upi_id' => 'pristine@sbi',
                'qr_enabled' => 1,
                'auto_verify_upi' => 0,
            ])
            ->assertRedirect(route('admin.pigmi.bank-qr'));

        // 2. Agent web portal: edit customer, view customer ledger, preview dynamic QR, submit cash & resend email
        $agentUser = $this->existingAgent->user;
        $this->actingAs($agentUser)
            ->get(route('agent.pigmi.customers.show', $account))
            ->assertOk()
            ->assertSee($account->pigmi_account_number);

        $this->actingAs($agentUser)
            ->put(route('agent.pigmi.customers.update', $account), [
                'name' => 'Updated Pigmi Customer',
                'mobile' => '9800002222',
                'daily_expected_amount' => 300,
            ])
            ->assertRedirect();

        $this->actingAs($agentUser)
            ->getJson(route('agent.pigmi.bank-qr.preview', ['amount' => 300]))
            ->assertOk()
            ->assertJsonPath('qr_enabled', true);

        $this->actingAs($agentUser)
            ->post(route('agent.pigmi.collections.store'), [
                'pigmi_customer_account_id' => $account->id,
                'amount' => 300,
                'payment_method' => 'CASH',
                'customer_email' => 'cash.receipt@example.com',
            ])
            ->assertRedirect(route('agent.pigmi.dashboard'));

        $col = PigmiCollection::where('pigmi_customer_account_id', $account->id)->latest('id')->firstOrFail();
        $this->assertSame(PigmiCollection::STATUS_VERIFIED, $col->status);

        // 3. Admin & Agent email resend + UPI-only report filter
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.collections.send-email', $col), [
                'email' => 'admin.resend@example.com',
            ])
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.reports', ['report_type' => 'upi']))
            ->assertOk()
            ->assertDontSee($col->collection_number);

        // 4. Staff nav has single Pigmi Collection section (no duplicate)
        $staffNav = view('staff.layouts.nav')->render();
        $this->assertSame(1, substr_count($staffNav, 'data-tooltip="Pigmi Collection"'));
    }

    public function test_admin_can_create_separate_pigmi_customer_without_deposit_connection(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
            ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.customers.store'), [
                'creation_mode' => 'new',
                'name' => 'Separate Pigmi Member',
                'mobile' => '9847001122',
                'email' => 'separate.pigmi@example.com',
                'assigned_agent_id' => $this->existingAgent->id,
                'daily_expected_amount' => 300,
                'address' => 'Main Bazaar Road',
                'pin_code' => '671315',
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $customer = Customer::where('mobile', '9847001122')->firstOrFail();
        $this->assertSame(Customer::TYPE_PIGMI, $customer->customer_type);

        $account = PigmiCustomerAccount::where('customer_id', $customer->id)->firstOrFail();
        $this->assertNull($account->deposit_id);
        $this->assertSame('0.00', (string) $account->target_amount);
        $this->assertSame('300.00', (string) $account->daily_expected_amount);

        // Admin Pigmi customers page renders without Deposit link UI
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.customers'))
            ->assertOk()
            ->assertSee('Add Pigmi Customer')
            ->assertDontSee('Link Active Deposit');
    }

    public function test_pigmi_interest_rate_configuration_and_accrued_interest_calculation(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 1000000,
                'daily_transaction_limit' => 50,
            ]);

        // 1. Create a Pigmi customer first, then update default interest rate and bulk-apply to active accounts
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.customers.store'), [
                'customer_id' => $this->customer->id,
                'assigned_agent_id' => $this->existingAgent->id,
                'target_amount' => 10000,
                'daily_expected_amount' => 200,
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.interest-rates.default'), [
                'default_interest_rate' => 6.50,
                'apply_to_active' => 1,
            ])
            ->assertRedirect();

        $account->refresh();
        $this->assertSame('6.50', (string) $account->interest_rate);

        // 2. Create another Pigmi customer with a custom interest rate
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.customers.store'), [
                'creation_mode' => 'new',
                'name' => 'Interest Rate Customer',
                'mobile' => '9847009988',
                'assigned_agent_id' => $this->existingAgent->id,
                'daily_expected_amount' => 500,
                'interest_rate' => 7.25,
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $customCustomer = Customer::where('mobile', '9847009988')->firstOrFail();
        $customAccount = PigmiCustomerAccount::where('customer_id', $customCustomer->id)->firstOrFail();
        $this->assertSame('7.25', (string) $customAccount->interest_rate);

        // 3. Update individual customer interest rate from the Interest Rate page
        $this->actingAs($this->superAdmin)
            ->put(route('admin.pigmi.interest-rates.customer', $account), [
                'interest_rate' => 8.00,
            ])
            ->assertRedirect();

        $account->refresh();
        $this->assertSame('8.00', (string) $account->interest_rate);

        // 4. Verify accrued interest calculation on a verified ledger entry held for 365 days
        $collection = PigmiCollection::create([
            'collection_number' => 'PGMCOL-INT-'.uniqid(),
            'receipt_number' => 'PGMRCP-INT-'.uniqid(),
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'amount' => 10000.00,
            'collection_date' => now()->subDays(365)->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CASH-INT-'.uniqid(),
            'status' => PigmiCollection::STATUS_VERIFIED,
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        PigmiCustomerLedger::create([
            'pigmi_customer_account_id' => $account->id,
            'pigmi_collection_id' => $collection->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'entry_type' => 'CREDIT',
            'amount' => 10000.00,
            'verified_deposits_before' => 0.00,
            'verified_deposits_after' => 10000.00,
            'outstanding_before' => 10000.00,
            'outstanding_after' => 0.00,
            'collection_date' => now()->subDays(365)->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => $collection->utr_number,
            'receipt_number' => $collection->receipt_number,
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        $account->update([
            'total_verified_deposits' => 10000.00,
            'outstanding_balance' => 0.00,
        ]);

        $this->assertEquals(800.00, $account->calculateAccruedInterest());
        $this->assertEquals(10800.00, $account->getTotalWithInterest());

        // 5. Render Interest Rate & Ledger pages
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.interest-rates'))
            ->assertOk()
            ->assertSee('Pigmi Interest Rate Management')
            ->assertSee('800.00');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.ledger.show', $account))
            ->assertOk()
            ->assertSee('8.00% p.a.')
            ->assertSee('800.00');
    }

    public function test_pigmi_collection_limits_are_optional_for_agents(): void
    {
        // Activate existing agent with all collection limits left blank (unlimited)
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => '',
                'daily_collection_limit' => '',
                'monthly_collection_limit' => '',
                'daily_transaction_limit' => '',
                'customer_ids' => [$this->customer->id],
            ])
            ->assertRedirect(route('admin.pigmi.agents'));

        $this->assertDatabaseHas('pigmi_agent_settings', [
            'agent_id' => $this->existingAgent->id,
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => null,
            'daily_collection_limit' => null,
            'monthly_collection_limit' => null,
            'daily_transaction_limit' => null,
        ]);

        // Create dedicated collection agent without limits
        $email = 'nolimit_'.uniqid().'@example.com';
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Unlimited Collector',
                'email' => $email,
                'phone' => '9800007777',
                'send_welcome_email' => '0',
            ])
            ->assertRedirect(route('admin.pigmi.agents'));

        $unlimitedAgent = Agent::where('email', $email)->firstOrFail();
        $this->assertDatabaseHas('pigmi_agent_settings', [
            'agent_id' => $unlimitedAgent->id,
            'per_transaction_limit' => null,
            'daily_collection_limit' => null,
            'monthly_collection_limit' => null,
            'daily_transaction_limit' => null,
        ]);

        // Agent with null limits can submit large cash collection without limit errors
        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();
        $this->actingAs($this->existingAgent->user)
            ->post(route('agent.pigmi.collections.store'), [
                'pigmi_customer_account_id' => $account->id,
                'amount' => 75000,
                'payment_method' => 'CASH',
            ])
            ->assertRedirect(route('agent.pigmi.dashboard'));

        $this->assertDatabaseHas('pigmi_collections', [
            'agent_id' => $this->existingAgent->id,
            'amount' => 75000.00,
        ]);

        // Admin limits, agents, and agent dashboard render cleanly with Unlimited
        $this->actingAs($this->superAdmin)->get(route('admin.pigmi.limits'))->assertOk()->assertSee('Unlimited');
        $this->actingAs($this->superAdmin)->get(route('admin.pigmi.agents'))->assertOk()->assertSee('Unlimited');
        $this->actingAs($this->existingAgent->user)->get(route('agent.pigmi.dashboard'))->assertOk()->assertSee('Unlimited');
    }

    public function test_normal_agents_and_collection_agents_are_separated_with_dedicated_show_page(): void
    {
        $dedicatedEmail = 'dedicated_sep_'.uniqid().'@example.com';

        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), [
                'name' => 'Dedicated Field Collector',
                'email' => $dedicatedEmail,
                'phone' => '9800008899',
                'branch_id' => $this->branch->id,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 25000,
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => 20000,
                'send_welcome_email' => 0,
            ])
            ->assertRedirect(route('admin.pigmi.agents'));

        $dedicatedAgent = Agent::where('email', $dedicatedEmail)->firstOrFail();

        // Normal agents index (both table and tree views) must include normal agents and exclude dedicated collection agents
        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.index', ['view' => 'table', 'search' => $this->existingAgent->email]))
            ->assertOk()
            ->assertSee($this->existingAgent->name);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.index', ['view' => 'table', 'search' => $dedicatedEmail]))
            ->assertOk()
            ->assertDontSee('Dedicated Field Collector');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.index', ['view' => 'tree']))
            ->assertOk()
            ->assertSee($this->existingAgent->name)
            ->assertDontSee('Dedicated Field Collector');

        // Accessing normal agent show page for a dedicated collection agent redirects to the dedicated collection agent show page
        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.show', $dedicatedAgent))
            ->assertRedirect(route('admin.pigmi.agents.show', $dedicatedAgent));

        // Dedicated collection agent show page renders cleanly with profile, limits, and assigned customer
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.agents.show', $dedicatedAgent))
            ->assertOk()
            ->assertSee('Dedicated Field Collector')
            ->assertSee('Dedicated Collection Agent')
            ->assertSee('Collection Limits')
            ->assertSee($this->customer->name);

        // Super Admin can update collection agent details from the dedicated show page
        $this->actingAs($this->superAdmin)
            ->put(route('admin.pigmi.agents.update', $dedicatedAgent), [
                'name' => 'Dedicated Collector Updated',
                'email' => $dedicatedEmail,
                'phone' => '9800009900',
                'branch_id' => $this->branch->id,
                'place' => 'North Zone',
                'status' => Agent::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('admin.pigmi.agents.show', $dedicatedAgent));

        $this->assertDatabaseHas('agents', [
            'id' => $dedicatedAgent->id,
            'name' => 'Dedicated Collector Updated',
            'phone' => '9800009900',
            'place' => 'North Zone',
        ]);

        // Normal agent without Pigmi setting cannot be opened on collection agent show page
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.agents.show', $this->existingAgent))
            ->assertRedirect(route('admin.pigmi.agents'));
    }

    public function test_collection_limits_and_customer_target_are_fully_optional_when_blank_or_zero(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.agents.activate-existing.store'), [
                'agent_id' => $this->existingAgent->id,
                'is_pigmi_enabled' => 1,
                'per_transaction_limit' => 0,
                'daily_collection_limit' => '',
                'monthly_collection_limit' => 0,
                'daily_transaction_limit' => '',
                'customer_ids' => [$this->customer->id],
                'default_target_amount' => '',
            ])
            ->assertRedirect(route('admin.pigmi.agents'));

        $this->assertDatabaseHas('pigmi_agent_settings', [
            'agent_id' => $this->existingAgent->id,
            'per_transaction_limit' => null,
            'daily_collection_limit' => null,
            'monthly_collection_limit' => null,
            'daily_transaction_limit' => null,
        ]);

        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();
        $account->update([
            'target_amount' => 10000,
            'total_verified_deposits' => 2500,
            'outstanding_balance' => 7500,
        ]);

        // Clearing target_amount on update makes the account open-ended without throwing a validation error
        $this->actingAs($this->superAdmin)
            ->put(route('admin.pigmi.customers.update', $account), [
                'assigned_agent_id' => $this->existingAgent->id,
                'target_amount' => '',
                'daily_expected_amount' => '',
                'status' => PigmiCustomerAccount::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $this->assertDatabaseHas('pigmi_customer_accounts', [
            'id' => $account->id,
            'target_amount' => '0.00',
            'outstanding_balance' => '0.00',
        ]);

        // Turning enable_limits OFF clears limits even if numeric values are still in the form inputs
        $this->actingAs($this->superAdmin)
            ->post(route('admin.pigmi.limits.update', $this->existingAgent), [
                'is_pigmi_enabled' => 1,
                'enable_limits' => 0,
                'per_transaction_limit' => 5000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 500000,
                'daily_transaction_limit' => 25,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pigmi_agent_settings', [
            'agent_id' => $this->existingAgent->id,
            'per_transaction_limit' => null,
            'daily_collection_limit' => null,
            'monthly_collection_limit' => null,
            'daily_transaction_limit' => null,
        ]);

        // Turning enable_target OFF clears target_amount even if a value is still in the form input
        $this->actingAs($this->superAdmin)
            ->put(route('admin.pigmi.customers.update', $account), [
                'assigned_agent_id' => $this->existingAgent->id,
                'enable_target' => 0,
                'target_amount' => 50000,
                'status' => PigmiCustomerAccount::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('admin.pigmi.customers'));

        $this->assertDatabaseHas('pigmi_customer_accounts', [
            'id' => $account->id,
            'target_amount' => '0.00',
            'outstanding_balance' => '0.00',
        ]);
    }

    public function test_admin_pigmi_customers_separates_daily_and_deposits_and_shows_detailed_view(): void
    {
        $pigmiAccount = PigmiCustomerAccount::create([
            'customer_id' => $this->customer->id,
            'assigned_agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'target_amount' => 15000,
            'outstanding_balance' => 15000,
            'daily_expected_amount' => 250,
            'interest_rate' => 6.00,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ]);

        $depositCustomer = Customer::create([
            'customer_number' => 'CUST-DEP-'.Str::upper(Str::random(5)),
            'name' => 'Scheme Deposit Customer',
            'mobile' => '9800009999',
            'email' => 'scheme.customer@example.test',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->existingAgent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $scheme = DepositScheme::first();
        $this->assertNotNull($scheme, 'Expected at least one seeded DepositScheme');

        $deposit = Deposit::create([
            'customer_id' => $depositCustomer->id,
            'agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'amount' => 5000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.5,
            'start_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
            'maturity_amount' => 5425,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // Even if the deposit customer also has a PigmiCustomerAccount, they must NOT show in ?tab=daily
        $overlapPigmiAccount = PigmiCustomerAccount::create([
            'customer_id' => $depositCustomer->id,
            'assigned_agent_id' => $this->existingAgent->id,
            'branch_id' => $this->branch->id,
            'target_amount' => 10000,
            'outstanding_balance' => 10000,
            'daily_expected_amount' => 200,
            'interest_rate' => 6.00,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ]);

        // Daily Collection tab shows pure Pigmi account and NOT the deposit customer or overlap Pigmi account
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.customers', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('Daily Collection (Pigmi)')
            ->assertSee('Deposits Collection (Schemes)')
            ->assertSee($pigmiAccount->pigmi_account_number)
            ->assertDontSee($deposit->deposit_number)
            ->assertDontSee($overlapPigmiAccount->pigmi_account_number);

        // Deposits Collection tab shows Scheme Deposit account and NOT the Pigmi account
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.customers', ['tab' => 'deposits']))
            ->assertOk()
            ->assertSee($deposit->deposit_number)
            ->assertSee($depositCustomer->name)
            ->assertDontSee($pigmiAccount->pigmi_account_number);

        // Detailed Customer Show page for Pigmi customer (daily tab)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.customers.show', ['customer' => $this->customer->id, 'tab' => 'daily']))
            ->assertOk()
            ->assertSee($this->customer->name)
            ->assertSee($pigmiAccount->pigmi_account_number)
            ->assertSee('Confirmed Daily Collection Ledger');

        // Detailed Customer Show page for Scheme Deposit customer (deposits tab)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.customers.show', ['customer' => $depositCustomer->id, 'tab' => 'deposits']))
            ->assertOk()
            ->assertSee($depositCustomer->name)
            ->assertSee($deposit->deposit_number)
            ->assertSee('Scheme Deposit Accounts')
            ->assertSee('Deposit Collection Submissions');
    }
}
