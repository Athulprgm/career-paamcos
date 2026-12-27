<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\Setting;
use App\Models\User;
use App\Services\CollectionAssignmentService;
use App\Services\PigmiCollectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PigmiAgentWebParityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected CareerLevel $rank;

    protected Role $agentRole;

    protected Agent $pigmiOnlyAgent;

    protected Agent $otherAgent;

    protected Agent $dualRoleAgent;

    protected DepositScheme $rdScheme;

    protected DepositScheme $fdScheme;

    protected Customer $customer;

    protected PigmiCustomerAccount $pigmiAccount;

    protected Deposit $rdDeposit;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'Web Parity Branch',
            'code' => 'WPB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Parity SA',
            'email' => 'parity_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        Setting::set('pigmi.qr_enabled', true, 'boolean', 'pigmi');
        Setting::set('pigmi.upi_id', 'society@sbi', 'string', 'pigmi');
        Setting::set('pigmi.bank_name', 'MultiCred Test Bank', 'string', 'pigmi');
        Setting::set('pigmi.payee_name', 'Pristine Agro Society', 'string', 'pigmi');
        Setting::set('pigmi.auto_verify_upi', false, 'boolean', 'pigmi');
        Setting::set('pigmi.auto_verify_cash', true, 'boolean', 'pigmi');
        Setting::clearRuntimeCache();

        $pigmiService = app(PigmiCollectionService::class);

        $dedicatedResult = $pigmiService->createDedicatedCollectionAgent(
            agentData: [
                'name' => 'Dedicated Web Agent',
                'email' => 'dedicated_web_'.uniqid().'@example.com',
                'phone' => '9811110001',
                'password' => 'Secret123!',
                'branch_id' => $this->branch->id,
            ],
            limits: [
                'allow_cash' => true,
                'allow_upi' => true,
                'allow_new_customer_registration' => true,
                'auto_assign_registered_customers' => true,
                'pigmi_daily_enabled' => true,
                'allow_all_schemes' => true,
                'per_transaction_limit' => 10000,
                'daily_collection_limit' => 50000,
                'monthly_collection_limit' => 500000,
                'daily_transaction_limit' => 30,
            ],
            sendWelcomeEmail: false,
            actor: $this->superAdmin
        );
        $this->pigmiOnlyAgent = $dedicatedResult['agent'];

        $otherResult = $pigmiService->createDedicatedCollectionAgent(
            agentData: [
                'name' => 'Other Collector',
                'email' => 'other_web_'.uniqid().'@example.com',
                'phone' => '9811110002',
                'password' => 'Secret123!',
                'branch_id' => $this->branch->id,
            ],
            limits: ['allow_cash' => true, 'allow_upi' => true],
            sendWelcomeEmail: false,
            actor: $this->superAdmin
        );
        $this->otherAgent = $otherResult['agent'];

        $dualUser = User::create([
            'name' => 'Dual Role Agent',
            'email' => 'dual_web_'.uniqid().'@example.com',
            'password' => bcrypt('Secret123!'),
            'branch_id' => $this->branch->id,
        ]);
        $dualUser->roles()->attach($this->agentRole->id);
        $this->dualRoleAgent = Agent::create([
            'user_id' => $dualUser->id,
            'name' => $dualUser->name,
            'email' => $dualUser->email,
            'phone' => '9811110003',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
        $pigmiService->activateExistingAgent($this->dualRoleAgent, ['is_pigmi_enabled' => true], [], $this->superAdmin);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'Ananya Saver',
            'mobile' => '9822220001',
            'email' => 'ananya_'.uniqid().'@example.com',
            'address' => 'Market Street',
            'pin_code' => '671315',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->pigmiOnlyAgent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->pigmiAccount = $pigmiService->enrollOrUpdateCustomerAccount($this->customer, [
            'assigned_agent_id' => $this->pigmiOnlyAgent->id,
            'daily_expected_amount' => 250,
            'target_amount' => 15000,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ], $this->superAdmin);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );
        $fdType = SchemeType::firstOrCreate(
            ['code' => 'FD'],
            ['name' => 'Fixed Deposit', 'calculation_type' => 'LUMP_SUM', 'is_active' => true]
        );

        $this->rdScheme = DepositScheme::create([
            'name' => 'Parity RD Scheme '.Str::upper(Str::random(3)),
            'code' => 'PRD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $rdType->id,
            'collection_frequency' => 'MONTHLY',
            'min_amount' => 500,
            'max_amount' => 50000,
            'min_tenure' => 12,
            'max_tenure' => 60,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->fdScheme = DepositScheme::create([
            'name' => 'Parity FD Scheme '.Str::upper(Str::random(3)),
            'code' => 'PFD'.Str::upper(Str::random(4)),
            'scheme_type_id' => $fdType->id,
            'collection_frequency' => 'ONE_TIME',
            'min_amount' => 1000,
            'max_amount' => 500000,
            'min_tenure' => 12,
            'max_tenure' => 60,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->rdDeposit = Deposit::create([
            'deposit_number' => 'DEP-PRD-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->pigmiOnlyAgent->id,
            'deposit_type' => 'RD',
            'collection_frequency' => 'MONTHLY',
            'amount' => 1000.00,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'start_date' => now()->subMonth()->toDateString(),
            'maturity_date' => now()->addMonths(11)->toDateString(),
            'maturity_amount' => 12500.00,
            'status' => Deposit::STATUS_ACTIVE,
        ]);

        DepositCollection::create([
            'deposit_id' => $this->rdDeposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->pigmiOnlyAgent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        app(CollectionAssignmentService::class)->assignCustomerToAgent(
            customer: $this->customer,
            agent: $this->pigmiOnlyAgent,
            options: ['assign_all' => true, 'reason' => 'Parity test setup'],
            actor: $this->superAdmin
        );
    }

    public function test_pigmi_only_agent_navigation_and_support_access(): void
    {
        $user = $this->pigmiOnlyAgent->user;

        // Pigmi-only agent can access Pigmi Hub & Support (matching app 5th tab)
        $this->actingAs($user)
            ->get(route('agent.pigmi.dashboard'))
            ->assertOk()
            ->assertSee('Pigmi Collection Hub')
            ->assertSee('Your next stop')
            ->assertSee('All Deposit Schemes')
            ->assertSee('Collect Deposit')
            ->assertSee('Help &amp; Support', false);

        $this->actingAs($user)
            ->get(route('agent.support.index'))
            ->assertOk();

        // Still separated from full-agent modules
        $this->actingAs($user)
            ->get(route('agent.leads.index'))
            ->assertRedirect(route('agent.pigmi.dashboard'));

        $this->actingAs($user)
            ->get(route('agent.dashboard'))
            ->assertRedirect(route('agent.pigmi.dashboard'));

        // Dual-role agent sees Pigmi Collection links on dashboard & nav
        $this->actingAs($this->dualRoleAgent->user)
            ->get(route('agent.dashboard'))
            ->assertOk()
            ->assertSee('Pigmi Collection')
            ->assertSee(route('agent.pigmi.dashboard'), false);
    }

    public function test_pigmi_customer_directory_create_with_kyc_and_edit_lifecycle(): void
    {
        $user = $this->pigmiOnlyAgent->user;

        $this->actingAs($user)->get(route('agent.pigmi.customers.index'))->assertOk()->assertSee('Ananya Saver');
        $this->actingAs($user)->get(route('agent.pigmi.customers.create'))->assertOk()->assertSee('Identity Verification');

        // Create with optional DOB & KYC and "Save & Collect First Deposit"
        $mobile = '983333'.random_int(1000, 9999);
        $createRes = $this->actingAs($user)->post(route('agent.pigmi.customers.store'), [
            'name' => 'Kiran KYC Saver',
            'mobile' => $mobile,
            'email' => 'kiran_'.uniqid().'@example.com',
            'date_of_birth' => '1992-05-15',
            'id_type' => 'PAN',
            'id_number' => 'ABCDE1234F',
            'daily_expected_amount' => 150,
            'target_amount' => 20000,
            'address' => 'River Bank Road',
            'pin_code' => '671316',
            'notes' => 'Visit mornings',
            'submit_action' => 'collect',
        ]);

        $newCustomer = Customer::where('mobile', $mobile)->firstOrFail();
        $newAccount = PigmiCustomerAccount::where('customer_id', $newCustomer->id)->firstOrFail();
        $createRes->assertRedirect(route('agent.pigmi.collect', ['accountId' => $newAccount->id]));

        $this->assertSame('1992-05-15', $newCustomer->date_of_birth?->toDateString());
        $this->assertDatabaseHas('customer_kyc', [
            'customer_id' => $newCustomer->id,
            'id_type' => 'PAN',
            'id_number' => 'ABCDE1234F',
        ]);

        // Edit page & update customer
        $this->actingAs($user)->get(route('agent.pigmi.customers.edit', $newAccount))->assertOk()->assertSee('ABCDE1234F');
        $this->actingAs($user)->put(route('agent.pigmi.customers.update', $newAccount), [
            'name' => 'Kiran Updated',
            'mobile' => $mobile,
            'date_of_birth' => '1992-05-15',
            'id_type' => 'PAN',
            'id_number' => 'ABCDE1234F',
            'daily_expected_amount' => 200,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
            'notes' => 'Visit evenings',
            'redirect_to' => 'show',
        ])->assertRedirect(route('agent.pigmi.customers.show', $newAccount));

        $this->actingAs($user)->get(route('agent.pigmi.customers.show', $newAccount))
            ->assertOk()
            ->assertSee('Kiran Updated')
            ->assertSee('Visit evenings')
            ->assertSee('ABCDE1234F');

        // Other agent cannot view/edit unassigned customer
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.customers.show', $newAccount))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.customers.edit', $newAccount))->assertForbidden();

        // Disabled registration blocks create form
        $this->pigmiOnlyAgent->pigmiSetting()->update(['allow_new_customer_registration' => false]);
        $this->actingAs($user)->get(route('agent.pigmi.customers.create'))->assertForbidden();
    }

    public function test_daily_pigmi_collect_detail_evidence_pending_ack_pdf_and_history(): void
    {
        $user = $this->pigmiOnlyAgent->user;

        $this->actingAs($user)
            ->get(route('agent.pigmi.collect', ['accountId' => $this->pigmiAccount->id]))
            ->assertOk()
            ->assertSee('Collect a Saving')
            ->assertSee('Ananya Saver');

        $utr = '425612345678';
        $evidence = UploadedFile::fake()->image('upi-proof.jpg', 400, 400);

        $storeRes = $this->actingAs($user)->post(route('agent.pigmi.collections.store'), [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 250,
            'payment_method' => 'UPI_QR',
            'utr_number' => $utr,
            'transaction_date' => now('Asia/Kolkata')->toDateString(),
            'transaction_time' => now('Asia/Kolkata')->subMinutes(5)->format('H:i'),
            'remarks' => 'Collected via GPay',
            'redirect_to' => 'detail',
            'screenshot' => $evidence,
        ]);

        $collection = PigmiCollection::where('utr_number', $utr)->firstOrFail();
        $storeRes->assertRedirect(route('agent.pigmi.collections.show', $collection));
        $this->assertSame(PigmiCollection::STATUS_PENDING, $collection->status);

        // Detail page & private evidence stream
        $this->actingAs($user)
            ->get(route('agent.pigmi.collections.show', $collection))
            ->assertOk()
            ->assertSee($utr)
            ->assertSee('Collected via GPay')
            ->assertSee('View Pending Acknowledgment');

        $this->actingAs($user)
            ->get(route('agent.pigmi.collections.evidence', $collection))
            ->assertOk();

        // Pending acknowledgment HTML & PDF download work before verification
        $this->actingAs($user)
            ->get(route('agent.pigmi.collections.receipt', $collection))
            ->assertOk()
            ->assertSee('Pending Acknowledgment');

        $pdfRes = $this->actingAs($user)
            ->get(route('agent.pigmi.collections.receipt.pdf', $collection));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdfRes->getContent());

        // History page filters
        $this->actingAs($user)
            ->get(route('agent.pigmi.history', ['status' => 'PENDING', 'payment_method' => 'UPI_QR', 'search' => $utr]))
            ->assertOk()
            ->assertSee($collection->collection_number);

        // Cross-agent isolation
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.collections.show', $collection))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.collections.evidence', $collection))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.collections.receipt', $collection))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.collections.receipt.pdf', $collection))->assertForbidden();

        // Rejected collection blocks receipt & PDF
        $collection->update(['status' => PigmiCollection::STATUS_REJECTED, 'rejection_reason' => 'Not found in bank']);
        $this->actingAs($user)->get(route('agent.pigmi.collections.receipt', $collection))->assertForbidden();
        $this->actingAs($user)->get(route('agent.pigmi.collections.receipt.pdf', $collection))->assertForbidden();
    }

    public function test_unified_deposit_scheme_collections_workflow_on_web(): void
    {
        $user = $this->pigmiOnlyAgent->user;

        // Deposit Accounts list & Collect Hub render authorized RD account
        $this->actingAs($user)
            ->get(route('agent.pigmi.deposits.index'))
            ->assertOk()
            ->assertSee($this->rdDeposit->deposit_number)
            ->assertSee('Ananya Saver');

        $this->actingAs($user)
            ->get(route('agent.pigmi.deposits.collect-account', $this->rdDeposit))
            ->assertOk()
            ->assertSee('Deposits Amount Collection')
            ->assertSee($this->rdScheme->name);

        // Other agent blocked from unauthorized deposit
        $this->actingAs($this->otherAgent->user)
            ->get(route('agent.pigmi.deposits.collect-account', $this->rdDeposit))
            ->assertForbidden();

        // Submit UPI deposit collection with proof
        $utr = '529987654321';
        $evidence = UploadedFile::fake()->image('dep-proof.png', 400, 400);

        $storeRes = $this->actingAs($user)->post(route('agent.pigmi.deposits.store', $this->rdDeposit), [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'utr_number' => $utr,
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'transaction_date' => now('Asia/Kolkata')->toDateString(),
            'transaction_time' => now('Asia/Kolkata')->subMinutes(3)->format('H:i'),
            'remarks' => 'RD installment paid',
            'screenshot' => $evidence,
        ]);

        $submission = DepositCollectionSubmission::where('utr_number', $utr)->firstOrFail();
        $storeRes->assertRedirect(route('agent.pigmi.deposit-collections.show', $submission));

        // Show detail, evidence, receipt ack, PDF, history & email
        $this->actingAs($user)
            ->get(route('agent.pigmi.deposit-collections.show', $submission))
            ->assertOk()
            ->assertSee($submission->collection_number)
            ->assertSee('RD installment paid');

        $this->actingAs($user)
            ->get(route('agent.pigmi.deposit-collections.evidence', $submission))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('agent.pigmi.deposit-collections.receipt', $submission))
            ->assertOk()
            ->assertSee('Pending Acknowledgment')
            ->assertSee($this->rdDeposit->deposit_number);

        $pdfRes = $this->actingAs($user)
            ->get(route('agent.pigmi.deposit-collections.receipt.pdf', $submission));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdfRes->getContent());

        $this->actingAs($user)
            ->get(route('agent.pigmi.deposit-collections.index', ['scheme_id' => $this->rdScheme->id]))
            ->assertOk()
            ->assertSee($submission->collection_number);

        $this->actingAs($user)
            ->post(route('agent.pigmi.deposit-collections.send-email', $submission), [
                'email' => 'deposit.receipt@example.com',
            ])
            ->assertRedirect();

        // Cross-agent isolation
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.deposit-collections.show', $submission))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.deposit-collections.evidence', $submission))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.deposit-collections.receipt', $submission))->assertForbidden();
        $this->actingAs($this->otherAgent->user)->get(route('agent.pigmi.deposit-collections.receipt.pdf', $submission))->assertForbidden();
    }
}
