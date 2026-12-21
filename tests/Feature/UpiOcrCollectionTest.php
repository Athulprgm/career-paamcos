<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\CollectionPayment;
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
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpiOcrCollectionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin;

    protected User $otherBranchAdmin;

    protected User $agentUser;

    protected Agent $agent;

    protected Branch $branch;

    protected Branch $otherBranch;

    protected Customer $customer;

    protected PigmiCustomerAccount $pigmiAccount;

    protected Deposit $rdDeposit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'OCR Primary Branch',
            'code' => 'OCR'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);
        $this->otherBranch = Branch::create([
            'name' => 'OCR Other Branch',
            'code' => 'OOB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'OCR Super Admin',
            'email' => 'ocr_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin = User::create([
            'name' => 'OCR Branch Admin',
            'email' => 'ocr_ba_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $this->branchAdmin->roles()->attach($adminRole->id);

        $this->otherBranchAdmin = User::create([
            'name' => 'Other Branch Admin',
            'email' => 'ocr_oba_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->otherBranch->id,
        ]);
        $this->otherBranchAdmin->roles()->attach($adminRole->id);

        $this->agentUser = User::create([
            'name' => 'OCR Field Agent',
            'email' => 'ocr_ag_'.uniqid().'@example.com',
            'password' => bcrypt('AgentPass@123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'name' => $this->agentUser->name,
            'email' => $this->agentUser->email,
            'phone' => '9812345670',
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'Suresh Nair',
            'mobile' => '9895001122',
            'email' => 'suresh_ocr_'.uniqid().'@example.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        app(PigmiQrService::class)->updateSettings([
            'bank_name' => 'Federal Bank',
            'payee_name' => 'Pristine Agro Society',
            'upi_id' => 'pristineagro@fbl',
            'qr_enabled' => true,
        ], null, $this->superAdmin);

        app(PigmiCollectionService::class)->activateExistingAgent($this->agent, [
            'is_pigmi_enabled' => true,
            'per_transaction_limit' => 5000,
            'daily_collection_limit' => 25000,
            'monthly_collection_limit' => 200000,
            'daily_transaction_limit' => 30,
        ], [
            ['customer_id' => $this->customer->id, 'target_amount' => 10000],
        ], $this->superAdmin);

        $this->pigmiAccount = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );
        $rdScheme = DepositScheme::create([
            'name' => 'OCR RD Scheme',
            'code' => 'ORD'.Str::upper(Str::random(4)),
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

        $this->rdDeposit = Deposit::create([
            'deposit_number' => 'DEP-OCR-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $rdScheme->id,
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
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => now()->subDays(2)->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);
    }

    public function test_validates_12_digit_utr_format_across_pigmi_and_ocr_deposit_endpoints(): void
    {
        Sanctum::actingAs($this->agentUser);
        $pastIst = CarbonImmutable::now('Asia/Kolkata')->subMinutes(5);

        // Short / alphanumeric / >12 digits non-empty UTRs are rejected on Pigmi UPI
        foreach (['123456', 'UTR123456789', '1234567890123'] as $badUtr) {
            $this->postJson('/api/v1/agent/pigmi/collections', [
                'pigmi_customer_account_id' => $this->pigmiAccount->id,
                'amount' => 500,
                'payment_method' => 'UPI',
                'utr_number' => $badUtr,
                'transaction_date' => $pastIst->toDateString(),
                'transaction_time' => $pastIst->format('H:i:s'),
                'ocr_capture_used' => true,
            ])->assertStatus(422);
        }

        // Alphanumeric / invalid non-empty UTR rejected on Deposit collection
        $this->postJson('/api/v1/agent/pigmi/deposits/'.$this->rdDeposit->id.'/collect', [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'utr_number' => 'ABC123456789',
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
            'ocr_capture_used' => true,
        ])->assertStatus(422);

        // Optional: without OCR capture OR with OCR capture & blank UTR, Pigmi UPI submits cleanly as PENDING
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
        ])->assertCreated()
            ->assertJsonPath('data.status', PigmiCollection::STATUS_PENDING);

        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => '',
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
            'ocr_capture_used' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', PigmiCollection::STATUS_PENDING);

        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => 'UPI1766051520123',
        ])->assertCreated()
            ->assertJsonPath('data.status', PigmiCollection::STATUS_PENDING);

        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.verifications', ['tab' => 'all']))
            ->assertOk()
            ->assertSee('UTR not provided (optional)')
            ->assertDontSee('UTR is not a standard 12-digit numeric UPI reference.');
    }

    public function test_validates_asia_kolkata_timestamp_and_rejects_future_date_or_time(): void
    {
        Sanctum::actingAs($this->agentUser);
        $nowIst = CarbonImmutable::now('Asia/Kolkata');
        $futureDate = $nowIst->addDay();
        $futureTime = $nowIst->addHours(2);

        // Future date in IST rejected
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => '405192837461',
            'transaction_date' => $futureDate->toDateString(),
            'transaction_time' => '10:00:00',
            'ocr_capture_used' => true,
        ])->assertStatus(422);

        // Same day future time in IST rejected (if today has room before midnight, test both scenarios safely)
        if ($futureTime->toDateString() === $nowIst->toDateString()) {
            $this->postJson('/api/v1/agent/pigmi/deposits/'.$this->rdDeposit->id.'/collect', [
                'amount' => 1000,
                'payment_method' => 'UPI_QR',
                'utr_number' => '405192837462',
                'transaction_date' => $futureTime->toDateString(),
                'transaction_time' => $futureTime->format('H:i:s'),
                'ocr_capture_used' => true,
            ])->assertStatus(422);
        }

        // Valid past IST timestamp accepted
        $validIst = $nowIst->subMinutes(10);
        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => '405192837463',
            'transaction_date' => $validIst->toDateString(),
            'transaction_time' => $validIst->format('h:i A'),
            'ocr_capture_used' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.transaction_date', $validIst->toDateString())
            ->assertJsonPath('data.transaction_time', $validIst->format('H:i:00'));
    }

    public function test_prevents_duplicate_utr_across_modules_and_allows_reuse_only_after_rejection(): void
    {
        Sanctum::actingAs($this->agentUser);
        $pastIst = CarbonImmutable::now('Asia/Kolkata')->subMinutes(8);
        $sharedUtr = '512345678901';

        // 1. Submit Pigmi collection with sharedUtr
        $res = $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => $sharedUtr,
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
        ])->assertCreated();

        $pigmiCollectionId = (int) $res->json('data.id');

        // 2. Duplicate UTR in Deposit collection must fail with 422
        $this->postJson('/api/v1/agent/pigmi/deposits/'.$this->rdDeposit->id.'/collect', [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'utr_number' => $sharedUtr,
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors('utr_number');

        // 3. Reject the Pigmi collection -> active_utr_key released
        $this->actingAs($this->branchAdmin)
            ->post(route('admin.pigmi.collections.reject', $pigmiCollectionId), [
                'rejection_reason' => 'Wrong customer selected',
            ])
            ->assertSessionHasNoErrors();

        // 4. Now the same UTR can be submitted in Deposit collection (and blocks Pigmi while active)
        $this->actingAs($this->superAdmin);
        Sanctum::actingAs($this->agentUser);

        $depRes = $this->postJson('/api/v1/agent/pigmi/deposits/'.$this->rdDeposit->id.'/collect', [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'utr_number' => $sharedUtr,
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
        ])->assertCreated();

        $this->assertNotNull($depRes->json('data.id'));

        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => $sharedUtr,
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors('utr_number');

        // 5. External CollectionPayment reference also blocks submission
        $ledgerUtr = '612345678902';
        $dueInstallment = DepositCollection::where('deposit_id', $this->rdDeposit->id)->firstOrFail();
        CollectionPayment::create([
            'payment_number' => 'PAY-TEST-001',
            'deposit_collection_id' => $dueInstallment->id,
            'deposit_id' => $this->rdDeposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'collected_by' => $this->agentUser->id,
            'amount' => 500,
            'payment_date' => $pastIst->toDateString(),
            'payment_method' => 'UPI',
            'reference_number' => $ledgerUtr,
        ]);

        $this->postJson('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'amount' => 500,
            'payment_method' => 'UPI',
            'utr_number' => $ledgerUtr,
        ])->assertStatus(422);
    }

    public function test_stores_evidence_on_private_local_disk_and_enforces_pending_status_and_audit_logs(): void
    {
        // Even if someone toggled pigmi.auto_verify_upi = 1, OCR / UPI captures MUST remain PENDING
        Setting::set('pigmi.auto_verify_upi', '1', 'pigmi');

        Sanctum::actingAs($this->agentUser);
        $pastIst = CarbonImmutable::now('Asia/Kolkata')->subMinutes(15);
        $rawOtr = '712345678908';
        $editedUtr = '712345678909';

        $photo = UploadedFile::fake()->image('gpay_success.jpg', 720, 1280);

        $response = $this->post('/api/v1/agent/pigmi/collections', [
            'pigmi_customer_account_id' => $this->pigmiAccount->id,
            'customer_id' => $this->customer->id,
            'amount' => 750,
            'payment_method' => 'UPI',
            'utr_number' => $editedUtr,
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
            'ocr_capture_used' => 1,
            'ocr_raw_utr' => $rawOtr,
            'ocr_raw_date' => $pastIst->toDateString(),
            'ocr_raw_time' => $pastIst->format('H:i:s'),
            'ocr_corrected' => 1,
            'ocr_correction_fields' => json_encode(['utr_number']),
            'ocr_warnings' => json_encode(['Double check last digit']),
            'screenshot' => $photo,
        ])->assertCreated()
            ->assertJsonPath('data.status', PigmiCollection::STATUS_PENDING)
            ->assertJsonPath('data.ocr_capture_used', true)
            ->assertJsonPath('data.ocr_corrected', true);

        $collectionId = (int) $response->json('data.id');
        $collection = PigmiCollection::findOrFail($collectionId);

        $this->assertSame(PigmiCollection::STATUS_PENDING, $collection->status);
        $this->assertEquals(0.0, (float) $this->pigmiAccount->fresh()->total_verified_deposits);

        // Private storage check: stored on 'local' disk, NOT 'public' disk
        Storage::disk('local')->assertExists($collection->screenshot_path);
        Storage::disk('public')->assertMissing($collection->screenshot_path);

        // Signed URL works for mobile app preview
        $signedUrl = (string) $response->json('data.screenshot_url');
        $this->assertNotEmpty($signedUrl);
        $this->get($signedUrl)->assertOk();

        // Admin evidence endpoint: same branch admin allowed, different branch admin 403
        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.collections.evidence', $collection))
            ->assertOk();

        $this->actingAs($this->otherBranchAdmin)
            ->get(route('admin.pigmi.collections.evidence', $collection))
            ->assertStatus(403);

        // Audit logs recorded for submission + OCR manual correction
        $this->assertTrue(
            AuditLog::where('event', 'pigmi_collection_submitted')
                ->where('auditable_id', $collection->id)
                ->exists()
        );
        $this->assertTrue(
            AuditLog::where('event', 'pigmi_ocr_data_corrected')
                ->where('auditable_id', $collection->id)
                ->exists()
        );

        // Admin dashboard shows txn date/time, UTR, OCR badges & evidence action
        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.verifications', ['tab' => 'all']))
            ->assertOk()
            ->assertSee($editedUtr)
            ->assertSee('OCR Edited')
            ->assertSee($pastIst->format('d M Y'));

        // Authorized admin verifies after bank reconciliation
        $this->actingAs($this->branchAdmin)
            ->post(route('admin.pigmi.collections.verify', $collection), [
                'verification_remarks' => 'Matched against bank credit statement',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(PigmiCollection::STATUS_VERIFIED, $collection->fresh()->status);
        $this->assertEquals(750.0, (float) $this->pigmiAccount->fresh()->total_verified_deposits);
        $this->assertTrue(
            AuditLog::where('event', 'pigmi_collection_verified')
                ->where('auditable_id', $collection->id)
                ->exists()
        );
    }

    public function test_deposit_ocr_submission_logs_correction_and_renders_on_admin_dashboard(): void
    {
        Sanctum::actingAs($this->agentUser);
        $pastIst = CarbonImmutable::now('Asia/Kolkata')->subMinutes(12);
        $photo = UploadedFile::fake()->image('phonepe_receipt.jpg', 720, 1280);

        $res = $this->post('/api/v1/agent/pigmi/deposits/'.$this->rdDeposit->id.'/collect', [
            'amount' => 1000,
            'payment_method' => 'UPI_QR',
            'utr_number' => '812345678912',
            'transaction_date' => $pastIst->toDateString(),
            'transaction_time' => $pastIst->format('H:i:s'),
            'ocr_capture_used' => 1,
            'ocr_raw_utr' => '812345678910',
            'ocr_raw_date' => $pastIst->toDateString(),
            'ocr_raw_time' => $pastIst->format('H:i:s'),
            'ocr_corrected' => 1,
            'ocr_correction_fields' => json_encode(['utr_number']),
            'screenshot' => $photo,
        ])->assertCreated()
            ->assertJsonPath('data.status', DepositCollectionSubmission::STATUS_PENDING)
            ->assertJsonPath('data.ocr_capture_used', true)
            ->assertJsonPath('data.ocr_corrected', true);

        $submissionId = (int) $res->json('data.id');
        $submission = DepositCollectionSubmission::findOrFail($submissionId);

        Storage::disk('local')->assertExists($submission->screenshot_path);
        $this->assertTrue(
            AuditLog::where('event', 'deposit_collection_ocr_corrected')
                ->where('auditable_id', $submission->id)
                ->exists()
        );

        // Admin evidence endpoint
        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.deposit-submissions.evidence', $submission))
            ->assertOk();

        // Dashboard renders Deposit submission with OCR Edited badge & UTR
        $this->actingAs($this->branchAdmin)
            ->get(route('admin.pigmi.verifications', ['tab' => 'all']))
            ->assertOk()
            ->assertSee('812345678912')
            ->assertSee('OCR Edited');
    }
}
