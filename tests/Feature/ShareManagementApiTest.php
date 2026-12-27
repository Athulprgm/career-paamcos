<?php

namespace Tests\Feature;

use App\Mail\SharePurchaseInvoiceMail;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Services\ShareManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShareManagementApiTest extends TestCase
{
    use DatabaseTransactions;

    protected User $adminUser;

    protected User $agentUser;

    protected Agent $agent;

    protected Customer $ownCustomer;

    protected Customer $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $branch = Branch::create(['name' => 'API Share Branch', 'code' => 'APISH'.Str::random(4), 'is_active' => true]);

        $this->adminUser = User::create([
            'name' => 'API SA',
            'email' => 'apisa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->adminUser->roles()->attach($saRole->id);

        $this->agentUser = User::create([
            'name' => 'API Agent',
            'email' => 'apiag_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);
        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'name' => $this->agentUser->name,
            'email' => $this->agentUser->email,
            'phone' => '9811111111',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $otherUser = User::create([
            'name' => 'Other API Agent',
            'email' => 'apiag2_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $otherUser->roles()->attach($agentRole->id);
        $otherAgent = Agent::create([
            'user_id' => $otherUser->id,
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'name' => $otherUser->name,
            'email' => $otherUser->email,
            'phone' => '9822222222',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->ownCustomer = Customer::create([
            'customer_number' => 'CUST_API_1_'.uniqid(),
            'name' => 'Own Customer',
            'mobile' => '9711111111',
            'branch_id' => $branch->id,
            'agent_id' => $this->agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->otherCustomer = Customer::create([
            'customer_number' => 'CUST_API_2_'.uniqid(),
            'name' => 'Other Customer',
            'mobile' => '9722222222',
            'branch_id' => $branch->id,
            'agent_id' => $otherAgent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    public function test_flutter_agent_api_bootstrap_dashboard_and_share_lifecycle(): void
    {
        Sanctum::actingAs($this->agentUser);

        $this->getJson('/api/v1/agent/lookups/bootstrap')
            ->assertOk()
            ->assertJsonPath('share_config.share_value', 100)
            ->assertJsonPath('share_config.min_agent_initial_shares', 5)
            ->assertJsonPath('share_config.min_customer_initial_shares', 1);

        $this->getJson('/api/v1/agent/dashboard')
            ->assertOk()
            ->assertJsonPath('share_summary.total_shares', 0);

        $this->getJson('/api/v1/agent/shares/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->ownCustomer->id);

        // Agent minimum initial shares validation via API
        $this->postJson('/api/v1/agent/shares/purchase', [
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'shares_count' => 3,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
        ])->assertStatus(422);

        // Agent cannot buy shares for another agent's customer
        $this->postJson('/api/v1/agent/shares/purchase', [
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->otherCustomer->id,
            'shares_count' => 1,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
        ])->assertForbidden();

        // Agent submits 5 initial shares for self
        $purchaseRes = $this->postJson('/api/v1/agent/shares/purchase', [
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'shares_count' => 5,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_ONLINE_UPI,
            'payment_reference' => 'API-UPI-123',
        ])->assertCreated();

        $txId = (int) $purchaseRes->json('data.id');
        $this->assertSame(500, (int) $purchaseRes->json('data.amount'));

        // Receipt available immediately; certificate blocked until approved
        $this->getJson("/api/v1/agent/shares/transactions/{$txId}/receipt")->assertOk();
        $this->getJson("/api/v1/agent/shares/transactions/{$txId}/certificate")->assertForbidden();

        // Admin verifies & approves the share purchase with distinct verifier and approver
        $verifier = User::factory()->create();
        $tx = ShareTransaction::findOrFail($txId);
        app(ShareManagementService::class)->verifyTransaction($tx, $verifier);
        app(ShareManagementService::class)->approveTransaction($tx->fresh(), $this->adminUser);

        // Certificate and summary reflect approved balance
        $this->getJson("/api/v1/agent/shares/transactions/{$txId}/certificate")
            ->assertOk()
            ->assertJsonPath('shares_count', 5)
            ->assertJsonPath('total_amount', 500);

        $this->getJson('/api/v1/agent/shares/summary')
            ->assertOk()
            ->assertJsonPath('kpis.total_shares', 5)
            ->assertJsonPath('kpis.total_share_capital', 500)
            ->assertJsonPath('kpis.certificates_count', 1);

        $this->getJson('/api/v1/agent/shares/transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Signed printable URLs work without web session cookies (e.g. mobile WebView/browser)
        $receiptUrl = (string) $this->getJson("/api/v1/agent/shares/transactions/{$txId}/receipt")
            ->assertOk()
            ->json('printable_url');
        $certUrl = (string) $this->getJson("/api/v1/agent/shares/transactions/{$txId}/certificate")
            ->assertOk()
            ->json('printable_url');

        $this->app['auth']->forgetGuards();
        $this->assertTrue(auth('web')->guest());
        $this->get($receiptUrl)->assertOk()->assertSee($tx->receipt_number);
        $this->get($certUrl)->assertOk()->assertSee($tx->fresh()->certificate_number);

        // Tampered signature is rejected
        $this->get($certUrl.'tamper')->assertForbidden();
    }

    public function test_mobile_api_normalizes_case_and_exposes_customer_pending_flags(): void
    {
        Sanctum::actingAs($this->agentUser);

        $purchaseRes = $this->postJson('/api/v1/agent/shares/purchase', [
            'holder_type' => 'customer',
            'customer_id' => $this->ownCustomer->id,
            'shares_count' => 2,
            'payment_mode' => 'online_upi',
            'payment_reference' => 'MOB-CUST-UPI-01',
        ])->assertCreated();

        $this->assertSame('CUSTOMER', $purchaseRes->json('data.holder_type'));
        $this->assertSame('ONLINE_UPI', $purchaseRes->json('data.payment_mode'));

        $this->getJson('/api/v1/agent/shares/customers')
            ->assertOk()
            ->assertJsonPath('data.0.has_pending_initial_purchase', true)
            ->assertJsonPath('data.0.pending_purchases_count', 1);

        $this->getJson('/api/v1/agent/shares/summary')
            ->assertOk()
            ->assertJsonPath('kpis.pending_customer_purchases_count', 1);
    }

    public function test_agent_mobile_api_profile_exposes_share_card_invoices_and_invoice_endpoint(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->agentUser);

        $purchaseRes = $this->postJson('/api/v1/agent/shares/purchase', [
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'shares_count' => 6,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_BANK_TRANSFER,
            'payment_reference' => 'NEFT-PROF-600',
        ])->assertCreated();

        $txId = (int) $purchaseRes->json('data.id');

        // Invoice endpoint blocked until Super Admin approval
        $this->getJson("/api/v1/agent/shares/transactions/{$txId}/invoice")->assertForbidden();

        // Verify & approve share purchase -> invoice email dispatched
        $verifier = User::factory()->create();
        $tx = ShareTransaction::findOrFail($txId);
        app(ShareManagementService::class)->verifyTransaction($tx, $verifier);
        app(ShareManagementService::class)->approveTransaction($tx->fresh(), $this->adminUser);
        $tx->refresh();

        Mail::assertSent(SharePurchaseInvoiceMail::class, function (SharePurchaseInvoiceMail $mail): bool {
            return $mail->hasTo($this->agent->email);
        });

        // Mobile Profile API returns Share Card + Share Invoices
        $profileRes = $this->getJson('/api/v1/agent/profile')
            ->assertOk()
            ->assertJsonPath('share_card.total_shares', 6)
            ->assertJsonPath('share_card.total_share_capital', 600)
            ->assertJsonPath('share_card.latest_certificate_number', $tx->certificate_number)
            ->assertJsonPath('share_invoices.0.invoice_number', $tx->receipt_number)
            ->assertJsonPath('share_invoices.0.certificate_number', $tx->certificate_number);

        // Dedicated profile/share-card endpoint returns Share Card & Invoices
        $this->getJson('/api/v1/agent/profile/share-card')
            ->assertOk()
            ->assertJsonPath('share_card.total_shares', 6)
            ->assertJsonPath('invoices.0.invoice_number', $tx->receipt_number);

        // Dedicated share invoice endpoint returns approved invoice + signed URLs
        $invoiceRes = $this->getJson("/api/v1/agent/shares/transactions/{$txId}/invoice")
            ->assertOk()
            ->assertJsonPath('invoice_number', $tx->receipt_number)
            ->assertJsonPath('certificate_number', $tx->certificate_number)
            ->assertJsonPath('amount', 600);

        $cardUrl = (string) $profileRes->json('share_card.card_url');
        $printableInvoiceUrl = (string) $invoiceRes->json('printable_url');

        $this->app['auth']->forgetGuards();
        $this->assertTrue(auth('web')->guest());

        // Signed Share Card & Invoice URLs render without web session cookies
        $this->get($cardUrl)->assertOk()->assertSee('Member Equity Share Card')->assertSee($tx->receipt_number);
        $this->get($printableInvoiceUrl)->assertOk()->assertSee($tx->receipt_number);
    }
}
