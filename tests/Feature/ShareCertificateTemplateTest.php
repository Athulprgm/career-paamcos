<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShareCertificateTemplateTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin1;

    protected User $branchAdmin2;

    protected User $agentUser1;

    protected User $agentUser2;

    protected Branch $branch1;

    protected Branch $branch2;

    protected Agent $agent1;

    protected Agent $agent2;

    protected Customer $customer;

    protected DepositScheme $scheme;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch1 = Branch::create(['name' => 'Kanhangad Main Branch', 'code' => 'KHD'.Str::upper(Str::random(4)), 'is_active' => true]);
        $this->branch2 = Branch::create(['name' => 'Kasaragod Branch', 'code' => 'KSG'.Str::upper(Str::random(4)), 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin Cert',
            'email' => 'sa_cert_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin1 = User::create([
            'name' => 'Branch Admin 1',
            'email' => 'ba1_cert_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1->roles()->attach($adminRole->id);

        $this->branchAdmin2 = User::create([
            'name' => 'Branch Admin 2',
            'email' => 'ba2_cert_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->branchAdmin2->roles()->attach($adminRole->id);

        $this->agentUser1 = User::create([
            'name' => 'Agent One',
            'email' => 'ag1_cert_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->agentUser1->roles()->attach($agentRole->id);

        $this->agentUser2 = User::create([
            'name' => 'Agent Two',
            'email' => 'ag2_cert_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->agentUser2->roles()->attach($agentRole->id);

        $rank = AgentRank::first();

        $this->agent1 = Agent::create([
            'agent_id' => 'AGC1'.random_int(10000, 99999),
            'member_code' => 'MEMC1'.random_int(10000, 99999),
            'user_id' => $this->agentUser1->id,
            'name' => 'Raghavan Nair',
            'email' => 'ag1_rec_'.uniqid().'@example.com',
            'phone' => '94'.random_int(10000000, 99999999),
            'address' => 'Main Road, Kanhangad',
            'place' => 'Kasaragod',
            'branch_id' => $this->branch1->id,
            'rank_id' => $rank?->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->agent2 = Agent::create([
            'agent_id' => 'AGC2'.random_int(10000, 99999),
            'member_code' => 'MEMC2'.random_int(10000, 99999),
            'user_id' => $this->agentUser2->id,
            'name' => 'Other Agent',
            'email' => 'ag2_rec_'.uniqid().'@example.com',
            'phone' => '95'.random_int(10000000, 99999999),
            'branch_id' => $this->branch2->id,
            'rank_id' => $rank?->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->customer = Customer::create([
            'customer_number' => 'PAAM-MEM-'.random_int(10000, 99999),
            'name' => 'Sreejith Narayanan Nair',
            'mobile' => '93'.random_int(10000000, 99999999),
            'date_of_birth' => now()->subYears(38)->toDateString(),
            'address' => "Pristine Villa, Near Bus Stand,\nHosdurg, Kanhangad",
            'pin_code' => '671315',
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->scheme = DepositScheme::create([
            'name' => 'FD Cert Test Scheme',
            'code' => 'FDCT'.Str::upper(Str::random(4)),
            'deposit_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 8.50,
            'min_amount' => 1000.00,
            'max_amount' => 1000000.00,
            'is_active' => true,
        ]);
    }

    public function test_admin_certificate_renders_a4_landscape_template_with_dynamic_customer_and_nominee_data(): void
    {
        Deposit::create([
            'deposit_number' => 'DEPCT'.random_int(100000, 999999),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 25000.00,
            'start_date' => '2026-01-01',
            'deposit_date' => '2026-01-01',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_rate' => 8.50,
            'maturity_date' => '2027-01-01',
            'maturity_amount' => 27125.00,
            'nominee_name' => 'Anjali Sreejith',
            'nominee_relation' => 'Spouse',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->branchAdmin1->id,
        ]);

        $account = ShareAccount::create([
            'share_account_number' => 'SHACT'.random_int(100000, 999999),
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch1->id,
            'total_shares' => 25,
            'total_amount' => 2500.00,
            'status' => ShareAccount::STATUS_ACTIVE,
        ]);

        $tx = ShareTransaction::create([
            'transaction_number' => 'SHTXC'.random_int(100000, 999999),
            'receipt_number' => 'SHRCC'.random_int(100000, 999999),
            'share_account_id' => $account->id,
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch1->id,
            'purchase_type' => ShareTransaction::PURCHASE_INITIAL,
            'shares_count' => 25,
            'share_price' => 100.00,
            'amount' => 2500.00,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => '2026-12-28',
            'status' => ShareTransaction::STATUS_APPROVED,
            'certificate_number' => 'SHC'.random_int(100000, 999999),
            'share_range_from' => 1201,
            'share_range_to' => 1225,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'created_by' => $this->branchAdmin1->id,
        ]);

        $response = $this->actingAs($this->branchAdmin1)
            ->get(route('admin.shares.transactions.certificate', $tx));

        $response->assertOk()
            ->assertSee('PRISTINE AGRO AND ALLIED MULTISTATE CO-OPERATIVE SOCIETY LTD.')
            ->assertSee('MSCS/CR/1725/2026/MINISTRY CO-OPERATION | GOVT. OF INDIA')
            ->assertSee('SHARE CERTIFICATE')
            ->assertSee('size: A4 landscape;', false)
            ->assertSee('297mm')
            ->assertSee('210mm')
            ->assertDontSee('share-certificate-template.jpg')
            ->assertSee($tx->certificate_number)
            ->assertSee($tx->transaction_number)
            ->assertSee($this->branch1->name)
            ->assertSee($this->customer->customer_number)
            ->assertSee($this->customer->name)
            ->assertSee('PIN: 671315')
            ->assertSee('38 Years')
            ->assertSee('Anjali Sreejith')
            ->assertSee('Spouse')
            ->assertSee('25')
            ->assertSee('Rs. 2,500.00/-')
            ->assertSee('Two Thousand Five Hundred Rupees Only')
            ->assertSee('001201')
            ->assertSee('001225');
    }

    public function test_certificate_preserves_branch_authorization_and_approval_rules_and_agent_signed_access(): void
    {
        $account = ShareAccount::create([
            'share_account_number' => 'SHAGT'.random_int(100000, 999999),
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'total_shares' => 10,
            'total_amount' => 1000.00,
            'status' => ShareAccount::STATUS_ACTIVE,
        ]);

        $pendingTx = ShareTransaction::create([
            'transaction_number' => 'SHTXP'.random_int(100000, 999999),
            'share_account_id' => $account->id,
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'purchase_type' => ShareTransaction::PURCHASE_INITIAL,
            'shares_count' => 10,
            'share_price' => 100.00,
            'amount' => 1000.00,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => '2026-12-28',
            'status' => ShareTransaction::STATUS_PENDING_VERIFICATION,
            'created_by' => $this->agentUser1->id,
        ]);

        // Unapproved transaction cannot be viewed as a certificate
        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.shares.transactions.certificate', $pendingTx))
            ->assertForbidden();

        $approvedTx = ShareTransaction::create([
            'transaction_number' => 'SHTXA'.random_int(100000, 999999),
            'share_account_id' => $account->id,
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'purchase_type' => ShareTransaction::PURCHASE_INITIAL,
            'shares_count' => 10,
            'share_price' => 100.00,
            'amount' => 1000.00,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => '2026-12-28',
            'status' => ShareTransaction::STATUS_APPROVED,
            'certificate_number' => 'SHC'.random_int(100000, 999999),
            'share_range_from' => 2001,
            'share_range_to' => 2010,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'created_by' => $this->agentUser1->id,
        ]);

        // Cross-branch admin is forbidden
        $this->actingAs($this->branchAdmin2)
            ->get(route('admin.shares.transactions.certificate', $approvedTx))
            ->assertForbidden();

        // Another agent is forbidden
        $this->actingAs($this->agentUser2)
            ->get(route('agent.shares.certificate', $approvedTx))
            ->assertForbidden();

        // Owning agent can view in portal
        $this->actingAs($this->agentUser1)
            ->get(route('agent.shares.certificate', $approvedTx))
            ->assertOk()
            ->assertSee($approvedTx->certificate_number)
            ->assertSee($this->agent1->name)
            ->assertSee($this->agent1->member_code)
            ->assertSee('Main Road, Kanhangad, Kasaragod')
            ->assertSee('One Thousand Rupees Only');

        // Signed URL for mobile app works without web session
        $signedUrl = URL::temporarySignedRoute(
            'shares.signed.certificate',
            now()->addMinutes(15),
            ['shareTransaction' => $approvedTx->id, 'agent_id' => $this->agent1->id]
        );
        $this->get($signedUrl)
            ->assertOk()
            ->assertSee($approvedTx->certificate_number);
    }
}
