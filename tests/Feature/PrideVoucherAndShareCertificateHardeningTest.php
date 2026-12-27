<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\CustomerKyc;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\Setting;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Services\DepositSettlementService;
use App\Services\PigmiCollectionService;
use App\Services\ShareManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrideVoucherAndShareCertificateHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin1;

    protected User $branchAdmin2;

    protected User $agentUser;

    protected Branch $branch1;

    protected Branch $branch2;

    protected Agent $agent1;

    protected Customer $customer1;

    protected DepositScheme $fdScheme;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch1 = Branch::create(['name' => 'Pride Branch 1', 'code' => 'PRB1'.Str::upper(Str::random(4)), 'is_active' => true]);
        $this->branch2 = Branch::create(['name' => 'Pride Branch 2', 'code' => 'PRB2'.Str::upper(Str::random(4)), 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'SA Pride',
            'email' => 'sa_pride_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin1 = User::create([
            'name' => 'BA1 Pride',
            'email' => 'ba1_pride_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1->roles()->attach($adminRole->id);

        $this->branchAdmin2 = User::create([
            'name' => 'BA2 Pride',
            'email' => 'ba2_pride_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->branchAdmin2->roles()->attach($adminRole->id);

        $this->agentUser = User::create([
            'name' => 'Agent Pride',
            'email' => 'ag_pride_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $rank = AgentRank::first();

        $this->agent1 = Agent::create([
            'agent_id' => 'AGPRD'.random_int(10000, 99999),
            'member_code' => 'MPRD'.random_int(10000, 99999),
            'user_id' => $this->agentUser->id,
            'name' => 'Pride Advisor',
            'email' => 'ag_prd_'.uniqid().'@example.com',
            'phone' => '94'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'rank_id' => $rank?->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->customer1 = Customer::create([
            'customer_number' => 'CUSTPRD'.random_int(10000, 99999),
            'name' => 'Pride Member',
            'mobile' => '93'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->fdScheme = DepositScheme::create([
            'name' => 'FD 1Y Pride Test',
            'code' => 'FDPRD'.Str::upper(Str::random(4)),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.00,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'allow_premature_withdrawal' => true,
            'lock_in_months' => 0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
    }

    public function test_authorization_screen_sanitizes_legacy_nominee_gender_dob_and_aadhaar_expiry(): void
    {
        // Create deposit with placeholder nominee gender, placeholder DOB, and Aadhaar expiry via store endpoint
        $storeResp = $this->actingAs($this->branchAdmin1)->post(route('admin.deposits.store'), [
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $this->fdScheme->id,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'amount' => 50000,
            'start_date' => '2026-01-10',
            'status_action' => 'pending',
            'nominee_name' => 'Ananya Sharma',
            'nominee_relation' => 'Spouse',
            'nominee_gender' => 'N/A',
            'nominee_dob' => '1970-01-01',
            'kyc_id_type' => 'Aadhaar Card',
            'kyc_id_number' => '123456789012',
            'kyc_id_expiry_date' => '2099-12-31',
        ]);
        $storeResp->assertRedirect();

        $deposit = Deposit::where('customer_id', $this->customer1->id)->latest('id')->firstOrFail();
        $kyc = CustomerKyc::where('customer_id', $this->customer1->id)->firstOrFail();

        $this->assertNull($deposit->getRawOriginal('nominee_gender'));
        $this->assertNull($deposit->getRawOriginal('nominee_dob'));
        $this->assertNull($kyc->getRawOriginal('id_expiry_date'));

        // Simulate corrupted legacy DB values written directly bypassing Eloquent mutators
        DB::table('deposits')->where('id', $deposit->id)->update([
            'nominee_gender' => 'UNKNOWN',
            'nominee_dob' => '1900-01-01',
        ]);
        DB::table('customer_kyc')->where('id', $kyc->id)->update([
            'id_expiry_date' => '2099-12-31',
        ]);

        // Authorization screen MUST display sanitized labels and NEVER legacy placeholders
        $showResp = $this->actingAs($this->branchAdmin1)->get(route('admin.deposits.show', $deposit));
        $showResp->assertSee('Not Specified')
            ->assertSee('Not Provided')
            ->assertSee('Not Applicable (Aadhaar Does Not Expire)')
            ->assertDontSee('01 Jan 1900')
            ->assertDontSee('31 Dec 2099');
    }

    public function test_pride_vouchers_render_for_deposit_settlement_and_commission_with_branch_authorization(): void
    {
        $deposit = Deposit::create([
            'deposit_number' => 'DEPPRV'.random_int(100000, 999999),
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $this->fdScheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => '2025-01-01',
            'deposit_date' => '2025-01-01',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_rate' => 9.00,
            'maturity_date' => '2026-01-01',
            'maturity_amount' => 54500.00,
            'nominee_name' => 'Kavitha Nair',
            'nominee_relation' => 'Spouse',
            'nominee_gender' => 'FEMALE',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->branchAdmin1->id,
        ]);

        // Deposit Receipt Pride Voucher
        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.deposits.voucher', $deposit))
            ->assertSee('PRIDE AUTHORIZED VOUCHER')
            ->assertSee('DEPOSIT RECEIPT VOUCHER')
            ->assertSee($deposit->deposit_number)
            ->assertSee('Kavitha Nair');

        // Cross-branch forbidden
        $this->actingAs($this->branchAdmin2)
            ->get(route('admin.deposits.voucher', $deposit))
            ->assertForbidden();

        // Execute direct close -> Settlement Pride Voucher
        $result = app(DepositSettlementService::class)->executeDirectClose($deposit, $this->branchAdmin1, [
            'closure_date' => '2025-05-01',
            'payment_mode' => 'BANK_TRANSFER',
            'payment_reference' => 'UTRPRIDE01',
        ]);
        $settlement = $result['settlement'];
        $this->assertNotNull($settlement);

        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.deposits.settlements.voucher', [$deposit, $settlement]))
            ->assertSee('PRIDE AUTHORIZED VOUCHER')
            ->assertSee($settlement->voucher_number)
            ->assertSee('49,000.00');

        // Commission Pride Voucher
        $commission = Commission::create([
            'commission_number' => 'COMPRV'.random_int(10000, 99999),
            'deposit_id' => $deposit->id,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'base_amount' => 50000.00,
            'commission_rate' => 2.00,
            'commission_amount' => 1000.00,
            'status' => Commission::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->branchAdmin1)
            ->get(route('admin.commissions.voucher', $commission))
            ->assertSee('PRIDE AUTHORIZED VOUCHER')
            ->assertSee('COMMISSION PAYMENT VOUCHER')
            ->assertSee($commission->commission_number);

        $this->actingAs($this->branchAdmin2)
            ->get(route('admin.commissions.voucher', $commission))
            ->assertForbidden();
    }

    public function test_share_certificate_uniqueness_sequence_drift_recovery_repair_and_clean_display(): void
    {
        $shareService = app(ShareManagementService::class);

        // Simulate sequence drift: seed an approved share transaction with a higher SHC certificate ahead of counter
        $highNumber = 990000 + random_int(100, 900);
        $account = ShareAccount::create([
            'share_account_number' => 'SHA'.random_int(100000, 999999),
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'total_shares' => 5,
            'total_amount' => 500.00,
            'status' => ShareAccount::STATUS_ACTIVE,
        ]);

        $manualTx = ShareTransaction::create([
            'transaction_number' => 'SHTX'.random_int(100000, 999999),
            'receipt_number' => 'SHRC'.random_int(100000, 999999),
            'share_account_id' => $account->id,
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'purchase_type' => ShareTransaction::PURCHASE_INITIAL,
            'shares_count' => 5,
            'share_price' => 100.00,
            'amount' => 500.00,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => now()->toDateString(),
            'status' => ShareTransaction::STATUS_APPROVED,
            'certificate_number' => ' shc'.str_pad((string) $highNumber, 6, '0', STR_PAD_LEFT).' ',
            'share_range_from' => 1,
            'share_range_to' => 5,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        // Normalization on save trims & uppercases certificate_number
        $this->assertSame('SHC'.str_pad((string) $highNumber, 6, '0', STR_PAD_LEFT), $manualTx->certificate_number);

        // Deliberately push numbering counter setting behind existing max certificate
        Setting::set('numbering.share_certificate_next', (string) max(1, $highNumber - 10), 'integer', 'numbering');
        Setting::clearRuntimeCache();

        // Approving a new share purchase MUST recover sequence and generate a strictly greater unique SHC certificate
        $txNew = $shareService->recordSharePurchase([
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'holder_id' => $this->customer1->id,
            'shares_count' => 5,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => now()->toDateString(),
        ], $this->agentUser);
        $txNew = $shareService->verifyTransaction($txNew, $this->branchAdmin1, 'Verified for sequence drift test');
        $approved = $shareService->approveTransaction($txNew, $this->superAdmin);

        $this->assertNotNull($approved->certificate_number);
        $this->assertNotSame($manualTx->certificate_number, $approved->certificate_number);
        $this->assertMatchesRegularExpression('/^SHC\d{6,}$/', $approved->certificate_number);

        // Create an approved legacy transaction missing certificate_number and verify repair command fixes it
        $missingCertTx = ShareTransaction::create([
            'transaction_number' => 'SHTXM'.random_int(100000, 999999),
            'receipt_number' => null,
            'share_account_id' => $account->id,
            'holder_type' => ShareAccount::HOLDER_CUSTOMER,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'purchase_type' => ShareTransaction::PURCHASE_ADDITIONAL,
            'shares_count' => 2,
            'share_price' => 100.00,
            'amount' => 200.00,
            'payment_mode' => ShareTransaction::PAYMENT_MODE_CASH,
            'payment_date' => now()->toDateString(),
            'status' => ShareTransaction::STATUS_APPROVED,
            'certificate_number' => null,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        $this->artisan('shares:repair-certificates')->assertExitCode(0);
        $missingCertTx->refresh();
        $this->assertNotNull($missingCertTx->certificate_number);
        $this->assertMatchesRegularExpression('/^SHC\d{6,}$/', $missingCertTx->certificate_number);

        // Certificate view displays exact certificate number & does NOT confuse receipt ref with certificate number
        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.transactions.certificate', $missingCertTx))
            ->assertSee($missingCertTx->certificate_number)
            ->assertSee($missingCertTx->transaction_number);

        // Share account index & show views display certificate numbers cleanly
        $this->actingAs($this->superAdmin)
            ->get(route('admin.shares.show', $account))
            ->assertSee($approved->certificate_number);
    }

    public function test_unified_dd_pigmy_tenure_rates_and_backward_compatible_agent_api(): void
    {
        $pigmiService = app(PigmiCollectionService::class);

        $account2Y = $pigmiService->enrollOrUpdateCustomerAccount($this->customer1, [
            'branch_id' => $this->branch1->id,
            'assigned_agent_id' => $this->agent1->id,
            'tenure_years' => 2,
            'daily_expected_amount' => 100.00,
            'start_date' => '2026-01-01',
        ], $this->branchAdmin1);

        $this->assertSame(2, (int) $account2Y->tenure_years);
        $this->assertSame('6.50', number_format((float) $account2Y->interest_rate, 2, '.', ''));
        $this->assertSame('2028-01-01', $account2Y->maturity_date?->toDateString());
        $this->assertSame('DD_PIGMY', $account2Y->deposit_category);

        $deposit = Deposit::create([
            'deposit_number' => 'DEPAPI'.random_int(100000, 999999),
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $this->fdScheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000.00,
            'start_date' => '2025-01-01',
            'deposit_date' => '2025-01-01',
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_rate' => 9.00,
            'maturity_date' => '2026-01-01',
            'maturity_amount' => 54500.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->branchAdmin1->id,
        ]);

        $pigmiService->activateExistingAgent($this->agent1, [
            'is_pigmi_enabled' => true,
            'allow_cash' => true,
            'allow_upi' => true,
            'allow_all_schemes' => true,
        ], [], $this->superAdmin);

        // Backward-compatible Agent API lookups & settlement-preview
        Sanctum::actingAs($this->agentUser);

        $this->getJson('/api/v1/agent/lookups/bootstrap')
            ->assertOk()
            ->assertJsonPath('dd_pigmy_rates.1.interest_rate', 6)
            ->assertJsonPath('dd_pigmy_rates.2.interest_rate', 6.5)
            ->assertJsonPath('dd_pigmy_rates.3.interest_rate', 7)
            ->assertJsonPath('rd_penalty_policy.grace_period_days', 15);

        $this->getJson("/api/v1/agent/pigmi/deposits/{$deposit->id}/settlement-preview?closure_date=2025-04-01")
            ->assertOk()
            ->assertJsonPath('preview.deduction_amount', '1000.00')
            ->assertJsonPath('preview.net_payout_decimal', '49000.00');
    }
}
