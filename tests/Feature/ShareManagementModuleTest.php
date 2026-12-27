<?php

namespace Tests\Feature;

use App\Mail\SharePurchaseInvoiceMail;
use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\Staff;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShareManagementModuleTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin1;

    protected User $branchAdmin2;

    protected User $staffVerifier;

    protected User $staffNoAccess;

    protected User $agentUser1;

    protected User $agentUser2;

    protected Branch $branch1;

    protected Branch $branch2;

    protected Agent $agent1;

    protected Agent $agent2;

    protected Customer $customer1;

    protected Customer $customer2;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch1 = Branch::create(['name' => 'Share Branch One', 'code' => 'SHBR1'.Str::random(4), 'is_active' => true]);
        $this->branch2 = Branch::create(['name' => 'Share Branch Two', 'code' => 'SHBR2'.Str::random(4), 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'SA Share',
            'email' => 'sa_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin1 = User::create([
            'name' => 'BA Share 1',
            'email' => 'ba1_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1->roles()->attach($adminRole->id);

        $this->branchAdmin2 = User::create([
            'name' => 'BA Share 2',
            'email' => 'ba2_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->branchAdmin2->roles()->attach($adminRole->id);

        $this->staffVerifier = User::create([
            'name' => 'Staff Verifier',
            'email' => 'stf1_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->staffVerifier->roles()->attach($staffRole->id);
        Staff::create([
            'user_id' => $this->staffVerifier->id,
            'branch_id' => $this->branch1->id,
            'staff_code' => 'S1'.Str::random(6),
            'employee_id' => 'E1'.Str::random(6),
            'name' => $this->staffVerifier->name,
            'email' => $this->staffVerifier->email,
            'phone' => '9899000001',
            'permissions' => ['view-shares', 'create-shares', 'verify-shares'],
            'status' => 'active',
        ]);

        $this->staffNoAccess = User::create([
            'name' => 'Staff No Share',
            'email' => 'stf2_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->staffNoAccess->roles()->attach($staffRole->id);
        Staff::create([
            'user_id' => $this->staffNoAccess->id,
            'branch_id' => $this->branch1->id,
            'staff_code' => 'S2'.Str::random(6),
            'employee_id' => 'E2'.Str::random(6),
            'name' => $this->staffNoAccess->name,
            'email' => $this->staffNoAccess->email,
            'phone' => '9899000002',
            'permissions' => ['view-leads'],
            'status' => 'active',
        ]);

        $this->agentUser1 = User::create([
            'name' => 'Agent Share 1',
            'email' => 'ag1_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->agentUser1->roles()->attach($agentRole->id);
        $this->agent1 = Agent::create([
            'user_id' => $this->agentUser1->id,
            'branch_id' => $this->branch1->id,
            'rank_id' => $rank->id,
            'name' => $this->agentUser1->name,
            'email' => $this->agentUser1->email,
            'phone' => '9800000001',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->agentUser2 = User::create([
            'name' => 'Agent Share 2',
            'email' => 'ag2_share_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->agentUser2->roles()->attach($agentRole->id);
        $this->agent2 = Agent::create([
            'user_id' => $this->agentUser2->id,
            'branch_id' => $this->branch2->id,
            'rank_id' => $rank->id,
            'name' => $this->agentUser2->name,
            'email' => $this->agentUser2->email,
            'phone' => '9800000002',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->customer1 = Customer::create([
            'customer_number' => 'CUST_SH_'.uniqid(),
            'name' => 'Customer Share 1',
            'mobile' => '9700000001',
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->customer2 = Customer::create([
            'customer_number' => 'CUST_SH_'.uniqid(),
            'name' => 'Customer Share 2',
            'mobile' => '9700000002',
            'branch_id' => $this->branch2->id,
            'agent_id' => $this->agent2->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    public function test_enforces_minimum_initial_shares_for_agent_and_customer(): void
    {
        // Agent buying fewer than 5 initial shares fails
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 4,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('shares_count');

        // Agent buying 5 initial shares (₹500) succeeds
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $agentAccount = ShareAccount::where('agent_id', $this->agent1->id)->firstOrFail();
        $agentTx = ShareTransaction::where('share_account_id', $agentAccount->id)->firstOrFail();
        $this->assertSame('500.00', (string) $agentTx->amount);
        $this->assertSame(ShareTransaction::PURCHASE_INITIAL, $agentTx->purchase_type);
        $this->assertSame(ShareTransaction::STATUS_PENDING_VERIFICATION, $agentTx->status);

        // Customer buying 1 initial share (₹100) succeeds
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 1,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_ONLINE_UPI,
                'payment_reference' => 'UPI-CUST-001',
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $custAccount = ShareAccount::where('customer_id', $this->customer1->id)->firstOrFail();
        $custTx = ShareTransaction::where('share_account_id', $custAccount->id)->firstOrFail();
        $this->assertSame('100.00', (string) $custTx->amount);
        $this->assertSame(ShareTransaction::PURCHASE_INITIAL, $custTx->purchase_type);
    }

    public function test_full_verification_approval_additional_purchase_certificate_and_receipt_workflow(): void
    {
        // 1. Staff records initial 5 shares for agent1
        $this->actingAs($this->staffVerifier)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_BANK_TRANSFER,
                'payment_reference' => 'NEFT-9001',
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $tx1 = ShareTransaction::where('agent_id', $this->agent1->id)->latest('id')->firstOrFail();

        // Certificate cannot be viewed before approval
        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.transactions.certificate', $tx1))
            ->assertForbidden();

        // Receipt can be viewed immediately
        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.transactions.receipt', $tx1))
            ->assertOk()
            ->assertSee($tx1->receipt_number)
            ->assertSee('500.00');

        // 2. Staff verifies payment
        $this->actingAs($this->staffVerifier)
            ->post(route('admin.shares.transactions.verify', $tx1), [
                'verification_remarks' => 'NEFT matched in bank statement',
            ])
            ->assertRedirect();

        $tx1->refresh();
        $this->assertSame(ShareTransaction::STATUS_VERIFIED, $tx1->status);

        // Staff without approve-shares cannot approve
        $this->actingAs($this->staffVerifier)
            ->post(route('admin.shares.transactions.approve', $tx1))
            ->assertForbidden();

        // 3. Branch Admin of Branch 1 approves allotment
        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.shares.transactions.approve', $tx1))
            ->assertRedirect();

        $tx1->refresh();
        $account = $tx1->shareAccount->fresh();

        $this->assertSame(ShareTransaction::STATUS_APPROVED, $tx1->status);
        $this->assertNotNull($tx1->certificate_number);
        $this->assertNotNull($tx1->share_range_from);
        $this->assertSame($tx1->share_range_from + 4, $tx1->share_range_to);
        $this->assertSame(5, $account->total_shares);
        $this->assertSame('500.00', (string) $account->total_amount);
        $this->assertSame(ShareAccount::STATUS_ACTIVE, $account->status);

        // Digital certificate renders
        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.shares.transactions.certificate', $tx1))
            ->assertOk()
            ->assertSee($tx1->certificate_number)
            ->assertSee('Digital Share Certificate');

        // Audit logs & notification created
        $this->assertTrue(AuditLog::where('auditable_type', ShareTransaction::class)->where('auditable_id', $tx1->id)->where('event', 'share_purchase_approved')->exists());
        $this->assertTrue(AgentNotification::where('agent_id', $this->agent1->id)->where('category', AgentNotification::CATEGORY_SHARES)->where('type', 'share_purchase_approved')->exists());

        // 4. Additional share purchase (< 5 shares, e.g. 2 shares = ₹200) is now allowed
        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 2,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $tx2 = ShareTransaction::where('agent_id', $this->agent1->id)->where('id', '!=', $tx1->id)->firstOrFail();
        $this->assertSame(ShareTransaction::PURCHASE_ADDITIONAL, $tx2->purchase_type);

        $this->actingAs($this->staffVerifier)
            ->post(route('admin.shares.transactions.verify', $tx2))
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.transactions.approve', $tx2))
            ->assertRedirect();

        $tx2->refresh();
        $account->refresh();

        $this->assertSame(7, $account->total_shares);
        $this->assertSame('700.00', (string) $account->total_amount);
        $this->assertSame($tx1->share_range_to + 1, $tx2->share_range_from);
        $this->assertSame($tx1->share_range_to + 2, $tx2->share_range_to);
    }

    public function test_prevents_duplicate_allocations_and_double_approvals(): void
    {
        $idempotencyKey = (string) Str::uuid();

        // First submission
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CHEQUE,
                'payment_reference' => 'CHQ-771122',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $idempotencyKey,
            ])
            ->assertRedirect();

        // Replay with same idempotency key does NOT create duplicate transaction
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CHEQUE,
                'payment_reference' => 'CHQ-771122',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $idempotencyKey,
            ])
            ->assertRedirect();

        $this->assertSame(1, ShareAccount::where('agent_id', $this->agent1->id)->count());
        $this->assertSame(1, ShareTransaction::where('agent_id', $this->agent1->id)->count());

        // Second pending INITIAL purchase with different key is blocked
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('shares_count');

        // Duplicate payment reference for another customer is blocked
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 2,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CHEQUE,
                'payment_reference' => 'CHQ-771122',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('payment_reference');

        // Double approval does not double credit shares (distinct creator, verifier, approver)
        $tx = ShareTransaction::where('agent_id', $this->agent1->id)->firstOrFail();
        $this->actingAs($this->staffVerifier)->post(route('admin.shares.transactions.verify', $tx));
        $this->actingAs($this->branchAdmin1)->post(route('admin.shares.transactions.approve', $tx));
        $this->actingAs($this->branchAdmin1)->post(route('admin.shares.transactions.approve', $tx));

        $this->assertSame(5, $tx->shareAccount->fresh()->total_shares);
    }

    public function test_rejection_does_not_credit_shares(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 3,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $tx = ShareTransaction::where('customer_id', $this->customer1->id)->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.transactions.reject', $tx), [
                'rejection_reason' => 'Cash deposit slip missing',
            ])
            ->assertRedirect();

        $tx->refresh();
        $account = $tx->shareAccount->fresh();

        $this->assertSame(ShareTransaction::STATUS_REJECTED, $tx->status);
        $this->assertSame('Cash deposit slip missing', $tx->rejection_reason);
        $this->assertSame(0, $account->total_shares);
        $this->assertSame('0.00', (string) $account->total_amount);
    }

    public function test_enforces_branch_isolation_and_role_permissions(): void
    {
        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 2,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $tx = ShareTransaction::where('customer_id', $this->customer1->id)->firstOrFail();

        // Branch 2 Admin cannot access or approve Branch 1's share account or transaction
        $this->actingAs($this->branchAdmin2)->get(route('admin.shares.show', $tx->share_account_id))->assertForbidden();
        $this->actingAs($this->branchAdmin2)->get(route('admin.shares.transactions.show', $tx))->assertForbidden();
        $this->actingAs($this->branchAdmin2)->post(route('admin.shares.transactions.approve', $tx))->assertForbidden();

        // Staff without share permissions is blocked
        $this->actingAs($this->staffNoAccess)->get(route('admin.shares.index'))->assertForbidden();

        // Agent cannot access /admin/shares
        $this->actingAs($this->agentUser1)->get(route('admin.shares.index'))->assertForbidden();

        // Agent can access /agent/shares and submit for self
        $this->actingAs($this->agentUser1)->get(route('agent.shares.index'))->assertOk();
        $this->actingAs($this->agentUser1)
            ->post(route('agent.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        // Agent cannot submit for another agent's customer
        $this->actingAs($this->agentUser1)
            ->post(route('agent.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'customer_id' => $this->customer2->id,
                'shares_count' => 1,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_admin_dashboards_and_share_capital_report_and_csv_export_work(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ]);

        $tx = ShareTransaction::where('agent_id', $this->agent1->id)->firstOrFail();
        $this->actingAs($this->staffVerifier)->post(route('admin.shares.transactions.verify', $tx));
        $this->actingAs($this->branchAdmin1)->post(route('admin.shares.transactions.approve', $tx));

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('Share Capital')
            ->assertSee('Total Shareholders')
            ->assertSee('Approved Shares')
            ->assertSee($tx->transaction_number);

        $this->actingAs($this->branchAdmin1)
            ->get(route('branch-admin.dashboard'))
            ->assertOk()
            ->assertSee('Share Capital')
            ->assertSee($tx->transaction_number);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.reports.shares'))
            ->assertOk()
            ->assertSee($tx->transaction_number)
            ->assertSee($tx->certificate_number);

        $exportResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.reports.shares.export'));
        $exportResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $exportResponse->headers->get('content-type'));

        // Search & filter endpoints + AJAX holder-summary + Staff/Agent dashboards
        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.index', ['holder_type' => 'AGENT', 'search' => $this->agent1->name]))
            ->assertOk()
            ->assertSee($this->agent1->name);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.transactions', ['status' => 'APPROVED', 'search' => $tx->certificate_number]))
            ->assertOk()
            ->assertSee($tx->transaction_number);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.shares.holder-summary', ['holder_type' => 'AGENT', 'holder_id' => $this->agent1->id]))
            ->assertOk()
            ->assertJsonPath('total_shares', 5)
            ->assertJsonPath('purchase_type', 'ADDITIONAL')
            ->assertJsonPath('minimum_shares', 1);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.create'))
            ->assertOk();

        $this->actingAs($this->staffVerifier)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Share Purchases to Verify');

        $this->actingAs($this->agentUser1)
            ->get(route('agent.dashboard'))
            ->assertOk()
            ->assertSee('My Shares (5)');
    }

    public function test_holder_summary_enforces_branch_isolation_and_staff_create_permission(): void
    {
        $staffCreateOnly = User::create([
            'name' => 'Staff Create Only',
            'email' => 'stf_create_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staffCreateOnly->roles()->attach($staffRole->id);
        Staff::create([
            'user_id' => $staffCreateOnly->id,
            'branch_id' => $this->branch1->id,
            'staff_code' => 'SC'.Str::random(6),
            'employee_id' => 'EC'.Str::random(6),
            'name' => $staffCreateOnly->name,
            'email' => $staffCreateOnly->email,
            'phone' => '9899000099',
            'permissions' => ['create-shares'],
            'status' => 'active',
        ]);

        // Staff with create-shares can call holder-summary for own branch customer
        $this->actingAs($staffCreateOnly)
            ->getJson(route('admin.shares.holder-summary', ['holder_type' => 'CUSTOMER', 'holder_id' => $this->customer1->id]))
            ->assertOk()
            ->assertJsonPath('found', true);

        // Branch 1 Admin cannot inspect Branch 2 Customer's share summary
        $this->actingAs($this->branchAdmin1)
            ->getJson(route('admin.shares.holder-summary', ['holder_type' => 'CUSTOMER', 'holder_id' => $this->customer2->id]))
            ->assertForbidden();
    }

    public function test_suspended_account_case_insensitive_ref_and_cross_holder_idempotency_guards(): void
    {
        $key = (string) Str::uuid();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => 'agent',
                'holder_id' => $this->agent1->id,
                'shares_count' => 5,
                'payment_mode' => 'bank_transfer',
                'payment_reference' => 'UTR-CASE-100',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $key,
            ])
            ->assertRedirect();

        // Case-insensitive duplicate payment reference is blocked
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 1,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_BANK_TRANSFER,
                'payment_reference' => 'utr-case-100',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('payment_reference');

        // Reusing another shareholder's idempotency key is rejected
        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_CUSTOMER,
                'holder_id' => $this->customer1->id,
                'shares_count' => 1,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $key,
            ])
            ->assertSessionHasErrors('idempotency_key');

        // Approve then suspend account; new purchase is rejected
        $tx = ShareTransaction::where('agent_id', $this->agent1->id)->firstOrFail();
        $this->actingAs($this->superAdmin)->post(route('admin.shares.transactions.approve', $tx));

        $tx->shareAccount->update(['status' => ShareAccount::STATUS_SUSPENDED]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'holder_id' => $this->agent1->id,
                'shares_count' => 1,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('holder_id');
    }

    public function test_free_field_agent_transactions_and_agent_notifications_shares_filter(): void
    {
        $rank = CareerLevel::firstOrFail();
        $freeUser = User::create([
            'name' => 'Free Field Agent',
            'email' => 'free_sh_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $freeUser->roles()->attach(Role::where('slug', 'agent')->firstOrFail()->id);
        $freeAgent = Agent::create([
            'user_id' => $freeUser->id,
            'branch_id' => null,
            'rank_id' => $rank->id,
            'name' => $freeUser->name,
            'email' => $freeUser->email,
            'phone' => '9800000099',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        // Free-field agent purchases shares via agent portal
        $this->actingAs($freeUser)
            ->post(route('agent.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $freeTx = ShareTransaction::where('agent_id', $freeAgent->id)->firstOrFail();
        $this->assertNull($freeTx->shareAccount->branch_id);

        // Branch admin can see free-field agent transaction in queue
        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.shares.transactions'))
            ->assertOk()
            ->assertSee($freeTx->transaction_number);

        // Agent should NOT receive a self-notification for their own share purchase submission
        $this->actingAs($freeUser)
            ->get(route('agent.notifications', ['type' => 'shares']))
            ->assertOk()
            ->assertDontSee($freeTx->transaction_number);

        // Agent share portal filters (holder_type, status, search) render cleanly
        $this->actingAs($freeUser)
            ->get(route('agent.shares.index', ['holder_type' => 'AGENT', 'status' => 'PENDING_VERIFICATION', 'search' => $freeTx->transaction_number]))
            ->assertOk()
            ->assertSee($freeTx->transaction_number);

        // Share Capital Report KPIs respect holder_type filter; admin approval notifies the agent
        $this->actingAs($this->superAdmin)->post(route('admin.shares.transactions.approve', $freeTx));

        // Agent notifications supports shares category filter once admin acts on the transaction
        $this->actingAs($freeUser)
            ->get(route('agent.notifications', ['type' => 'shares']))
            ->assertOk()
            ->assertSee($freeTx->transaction_number);

        $reportService = app(ReportService::class);
        $custFilteredReport = $reportService->getShareReportData(['holder_type' => ShareAccount::HOLDER_CUSTOMER]);
        $this->assertSame(0, $custFilteredReport['summary']['agent_shareholders']);
    }

    public function test_super_admin_approval_sends_invoice_email_and_updates_agent_web_profile_share_card(): void
    {
        Mail::fake();

        // Agent buys 5 initial shares
        $this->actingAs($this->agentUser1)
            ->post(route('agent.shares.store'), [
                'holder_type' => ShareAccount::HOLDER_AGENT,
                'shares_count' => 5,
                'payment_mode' => ShareTransaction::PAYMENT_MODE_ONLINE_UPI,
                'payment_reference' => 'UPI-INV-001',
                'payment_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        Mail::assertNothingSent();

        $tx = ShareTransaction::where('agent_id', $this->agent1->id)->latest('id')->firstOrFail();

        // Distinct verifier verifies before Super Admin approves share purchase
        $this->actingAs($this->staffVerifier)
            ->post(route('admin.shares.transactions.verify', $tx))
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.shares.transactions.approve', $tx))
            ->assertRedirect();

        $tx->refresh();

        Mail::assertSent(SharePurchaseInvoiceMail::class, function (SharePurchaseInvoiceMail $mail) use ($tx): bool {
            $rendered = $mail->render();

            return $mail->hasTo($this->agent1->email)
                && str_contains($rendered, (string) $tx->receipt_number)
                && str_contains($rendered, (string) $tx->certificate_number)
                && str_contains($rendered, (string) $tx->distinctive_range_label);
        });

        // Agent web profile shows Share Card and Approved Invoice
        $this->actingAs($this->agentUser1)
            ->get(route('superadmin.profile'))
            ->assertOk()
            ->assertSee('Member Equity Share Card')
            ->assertSee($tx->shareAccount->share_account_number)
            ->assertSee($tx->receipt_number)
            ->assertSee($tx->certificate_number);

        // Printable Share Card page on web works
        $this->actingAs($this->agentUser1)
            ->get(route('agent.shares.card'))
            ->assertOk()
            ->assertSee('Member Equity Share Card')
            ->assertSee($tx->receipt_number);

        // Admin agent profile also displays the agent's Share Card & invoice
        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.show', $this->agent1))
            ->assertOk()
            ->assertSee('Member Equity Share Card')
            ->assertSee($tx->receipt_number);
    }
}
