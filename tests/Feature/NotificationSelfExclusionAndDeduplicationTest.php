<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AgentNotification;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PromotionRequest;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Services\AgentNotificationService;
use App\Services\CareerPerformanceService;
use App\Services\CommissionService;
use App\Services\FcmService;
use App\Services\NotificationRecipientFilter;
use App\Services\PigmiCollectionService;
use App\Services\ShareManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationSelfExclusionAndDeduplicationTest extends TestCase
{
    use DatabaseTransactions;

    protected Branch $branch;

    protected AgentRank $rank;

    protected AgentRank $seniorRank;

    protected User $superAdminUser;

    protected User $agentAUser;

    protected Agent $agentA;

    protected User $agentBUser;

    protected Agent $agentB;

    protected string $agentAToken;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_SELF_EXCL'],
            [
                'name' => 'Self Exclusion Branch',
                'is_active' => true,
                'address' => 'Test Address',
                'phone' => '9876500099',
                'email' => 'selfexcl@test.com',
            ]
        );

        $this->rank = AgentRank::where('level', 1)->first() ?? AgentRank::create([
            'code' => 'SE_RANK_'.uniqid(),
            'name' => 'Advisor',
            'level' => 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $this->seniorRank = AgentRank::where('level', '>', 1)->orderBy('level')->first() ?? AgentRank::create([
            'code' => 'SE_SR_'.uniqid(),
            'name' => 'Senior Advisor',
            'level' => 2,
            'sort_order' => 2,
            'status' => 'active',
        ]);

        $this->superAdminUser = User::create([
            'name' => 'Super Admin Actor',
            'email' => 'sa_self_excl_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->superAdminUser->roles()->attach($superAdminRole->id);

        // Agent A (upline / acting user)
        $this->agentAUser = User::create([
            'name' => 'Agent Alpha',
            'email' => 'agent_alpha_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->agentAUser->roles()->attach($agentRole->id);

        $this->agentA = Agent::create([
            'user_id' => $this->agentAUser->id,
            'agent_id' => 'PAGSE'.rand(10000, 99999),
            'member_code' => 'PAGSE'.rand(10000, 99999),
            'name' => 'Agent Alpha',
            'email' => $this->agentAUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876540001',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->seniorRank->id,
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->subMonths(6),
            'pigmi_enabled' => true,
        ]);

        // Agent B (downline / other recipient)
        $this->agentBUser = User::create([
            'name' => 'Agent Beta',
            'email' => 'agent_beta_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->agentBUser->roles()->attach($agentRole->id);

        $this->agentB = Agent::create([
            'user_id' => $this->agentBUser->id,
            'agent_id' => 'PAGSE'.rand(10000, 99999),
            'member_code' => 'PAGSE'.rand(10000, 99999),
            'name' => 'Agent Beta',
            'email' => $this->agentBUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876540002',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'parent_agent_id' => $this->agentA->id,
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->subMonths(2),
            'pigmi_enabled' => true,
        ]);

        $this->agentAToken = $this->agentAUser->createToken('agent-a-mobile')->plainTextToken;
    }

    protected function configureFakeFcm(): void
    {
        $opensslConfig = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        if (is_file('C:/xampp8.2/php/extras/ssl/openssl.cnf')) {
            $opensslConfig['config'] = 'C:/xampp8.2/php/extras/ssl/openssl.cnf';
        }
        $res = openssl_pkey_new($opensslConfig);
        $this->assertNotFalse($res);
        openssl_pkey_export($res, $privateKeyPem, null, $opensslConfig);

        $serviceAccountJson = json_encode([
            'project_id' => 'pristine-self-excl-test',
            'client_email' => 'fcm-se@pristine-self-excl-test.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ]);

        config()->set('services.firebase.enabled', true);
        config()->set('services.firebase.project_id', 'pristine-self-excl-test');
        config()->set('services.firebase.credentials', $serviceAccountJson);
        Cache::forget('fcm_oauth_access_token_'.md5('fcm-se@pristine-self-excl-test.iam.gserviceaccount.com'));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-oauth-token'], 200),
            'https://fcm.googleapis.com/v1/projects/pristine-self-excl-test/messages:send' => Http::response(['name' => 'projects/pristine-self-excl-test/messages/1'], 200),
        ]);
    }

    protected function registerDevice(Agent $agent, User $user, string $token, string $platform = 'android'): AgentDeviceToken
    {
        return AgentDeviceToken::create([
            'agent_id' => $agent->id,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'platform' => $platform,
            'is_active' => true,
        ]);
    }

    public function test_agent_converting_own_lead_does_not_receive_self_notification_while_admin_action_notifies_agent(): void
    {
        $this->configureFakeFcm();
        $this->registerDevice($this->agentA, $this->agentAUser, 'agent-a-device-1');
        $this->registerDevice($this->agentA, $this->agentAUser, 'agent-a-device-2', 'ios');

        $lead = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'name' => 'Self Convert Lead',
            'mobile' => '9876511101',
            'status' => Lead::STATUS_INTERESTED,
            'expected_amount' => 25000,
            'created_by' => $this->agentAUser->id,
        ]);

        // Agent A converts their own lead via API
        $res = $this->patchJson("/api/v1/agent/leads/{$lead->id}/quick-status", [
            'status' => Lead::STATUS_CONVERTED,
        ], [
            'Authorization' => 'Bearer '.$this->agentAToken,
            'Accept' => 'application/json',
        ]);
        $res->assertStatus(200);

        // Agent A must NOT receive an in-app notification or push on ANY of their devices
        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'lead_converted',
            'entity_id' => $lead->id,
        ]);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'messages:send'));

        // Now Super Admin updates another lead belonging to Agent A -> Agent A MUST receive notification + push
        $lead2 = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'name' => 'Admin Updated Lead',
            'mobile' => '9876511102',
            'status' => Lead::STATUS_NEW,
            'expected_amount' => 50000,
            'created_by' => $this->agentAUser->id,
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->superAdminUser)->patch(
            route('admin.leads.update-status', $lead2),
            ['status' => Lead::STATUS_CONVERTED]
        )->assertRedirect();

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'lead_converted',
            'entity_id' => $lead2->id,
        ]);
    }

    public function test_agent_recruiting_downline_does_not_receive_self_notification_while_admin_approval_notifies_both(): void
    {
        $this->configureFakeFcm();
        $this->registerDevice($this->agentA, $this->agentAUser, 'upline-device-1');

        $downlineUser = User::create([
            'name' => 'New Recruit',
            'email' => 'recruit_se_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);

        $newDownline = Agent::create([
            'user_id' => $downlineUser->id,
            'agent_id' => 'PAGDL'.rand(10000, 99999),
            'member_code' => 'PAGDL'.rand(10000, 99999),
            'name' => 'New Recruit',
            'email' => $downlineUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876500123',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'parent_agent_id' => $this->agentA->id,
            'status' => Agent::STATUS_PENDING,
            'joining_date' => now()->toDateString(),
        ]);

        // Agent A submits their own downline recruitment -> must NOT self-notify
        $this->actingAs($this->agentAUser);
        app(AgentNotificationService::class)->notifyDownlineEvent($newDownline, 'recruited');

        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'downline_recruited',
            'entity_id' => $newDownline->id,
        ]);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'messages:send'));

        // Super Admin accepts downline -> both downline and upline Agent A MUST be notified
        $this->actingAs($this->superAdminUser)->post(route('admin.agents.accept', $newDownline), [
            'branch_id' => $this->branch->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $newDownline->id,
            'type' => 'account_activated',
        ]);
        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'downline_activated',
            'entity_id' => $newDownline->id,
        ]);
    }

    public function test_share_purchase_by_agent_suppresses_self_notification_while_admin_verification_and_approval_notify(): void
    {
        $this->configureFakeFcm();
        $this->registerDevice($this->agentA, $this->agentAUser, 'share-agent-device');

        $shareAccount = ShareAccount::create([
            'share_account_number' => 'SHA_SE_'.uniqid(),
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'total_shares' => 0,
            'total_amount' => 0,
            'status' => ShareAccount::STATUS_ACTIVE,
        ]);

        $transaction = ShareTransaction::create([
            'transaction_number' => 'SHTX_SE_'.uniqid(),
            'share_account_id' => $shareAccount->id,
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'purchase_type' => ShareTransaction::PURCHASE_INITIAL,
            'shares_count' => 10,
            'share_price' => 100.00,
            'amount' => 1000.00,
            'payment_mode' => 'UPI',
            'payment_reference' => 'UTR_SE_'.uniqid(),
            'payment_date' => now()->toDateString(),
            'receipt_number' => 'SHRC_SE_'.uniqid(),
            'status' => ShareTransaction::STATUS_PENDING_VERIFICATION,
            'created_by' => $this->agentAUser->id,
        ]);

        // Agent A records their own share purchase -> must NOT receive self-notification
        app(AgentNotificationService::class)->notifyShareEvent($transaction, 'recorded', performedBy: $this->agentAUser);

        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'share_purchase_recorded',
            'entity_id' => $transaction->id,
        ]);

        // Super Admin verifies -> Agent A MUST receive notification
        app(ShareManagementService::class)->verifyTransaction($transaction, $this->superAdminUser, 'Verified');

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'share_payment_verified',
            'entity_id' => $transaction->id,
        ]);
    }

    public function test_pigmi_collection_verification_and_rejection_notify_agent_but_exclude_self_action(): void
    {
        $this->configureFakeFcm();
        $this->registerDevice($this->agentA, $this->agentAUser, 'pigmi-agent-device');

        $customer = Customer::create([
            'customer_number' => 'CUST_PG_'.uniqid(),
            'name' => 'Pigmi Customer',
            'customer_type' => 'individual',
            'mobile' => '9876599001',
            'date_of_birth' => '1990-01-01',
            'email' => 'pigmicust_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'status' => 'active',
        ]);

        $pigmiAccount = PigmiCustomerAccount::create([
            'pigmi_account_number' => 'PGACC_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'daily_amount' => 100.00,
            'outstanding_balance' => 0,
            'total_collected' => 0,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
        ]);

        $collection = PigmiCollection::create([
            'collection_number' => 'PGCOL_'.uniqid(),
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'customer_id' => $customer->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'amount' => 100.00,
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CASH_'.uniqid(),
            'active_utr_key' => 'KEY_'.uniqid(),
            'collection_date' => now()->toDateString(),
            'status' => PigmiCollection::STATUS_PENDING,
        ]);

        // Admin verifies collection -> Agent A MUST receive verified notification
        app(PigmiCollectionService::class)->verifyCollection($collection, $this->superAdminUser);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'category' => AgentNotification::CATEGORY_PIGMI,
            'type' => 'pigmi_collection_verified',
            'entity_id' => $collection->id,
        ]);

        // If a dual-role user (Super Admin + Agent) verifies their own collection -> must NOT self-notify
        $superAdminRole = Role::where('slug', 'super_admin')->firstOrFail();
        $this->agentAUser->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $collection2 = PigmiCollection::create([
            'collection_number' => 'PGCOL2_'.uniqid(),
            'pigmi_customer_account_id' => $pigmiAccount->id,
            'customer_id' => $customer->id,
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'amount' => 200.00,
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CASH2_'.uniqid(),
            'active_utr_key' => 'KEY2_'.uniqid(),
            'collection_date' => now()->toDateString(),
            'status' => PigmiCollection::STATUS_PENDING,
        ]);

        app(PigmiCollectionService::class)->rejectCollection($collection2, $this->agentAUser->fresh(), 'Self test reject');

        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'pigmi_collection_rejected',
            'entity_id' => $collection2->id,
        ]);
    }

    public function test_commission_batch_excludes_acting_user_and_notifies_other_eligible_agent_once(): void
    {
        $this->configureFakeFcm();
        $this->registerDevice($this->agentA, $this->agentAUser, 'batch-agent-a-device');
        $this->registerDevice($this->agentB, $this->agentBUser, 'batch-agent-b-device');

        $customer = Customer::create([
            'customer_number' => 'CUST_CB_'.uniqid(),
            'name' => 'Batch Customer',
            'customer_type' => 'individual',
            'mobile' => '9876588001',
            'date_of_birth' => '1985-04-12',
            'email' => 'batchcust_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentB->id,
            'status' => 'active',
        ]);

        $scheme = DepositScheme::first() ?? DepositScheme::create([
            'code' => 'SCH_CB_'.uniqid(),
            'name' => 'FD Batch',
            'type' => 'fixed',
            'scheme_type' => 'FD',
            'status' => 'active',
            'interest_rate' => 7.5,
            'minimum_amount' => 1000,
            'maximum_amount' => 500000,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_CB_'.uniqid(),
            'account_number' => 'ACC_CB_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agentB->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'amount' => 100000.00,
            'status' => Deposit::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
        ]);

        $commA = Commission::create([
            'commission_number' => 'COM_A_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'base_amount' => 100000.00,
            'rate' => 1.0,
            'commission_rate' => 1.0,
            'calculated_amount' => 1000.00,
            'commission_amount' => 1000.00,
            'period' => now()->format('Y-m'),
            'status' => Commission::STATUS_PENDING,
            'is_override' => true,
        ]);

        $commB = Commission::create([
            'commission_number' => 'COM_B_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentB->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'base_amount' => 100000.00,
            'rate' => 3.0,
            'commission_rate' => 3.0,
            'calculated_amount' => 3000.00,
            'commission_amount' => 3000.00,
            'period' => now()->format('Y-m'),
            'status' => Commission::STATUS_PENDING,
            'is_override' => false,
        ]);

        // Suppose Agent A performed the action -> Agent A excluded, Agent B receives exactly 1 notification
        app(AgentNotificationService::class)->notifyDepositCommissionBatch(
            $deposit,
            collect([$commA, $commB]),
            performedBy: $this->agentAUser
        );

        $this->assertDatabaseMissing('agent_notifications', [
            'agent_id' => $this->agentA->id,
            'type' => 'commission_earned',
            'entity_id' => $commA->id,
        ]);

        $this->assertSame(1, AgentNotification::where('agent_id', $this->agentB->id)
            ->where('type', 'commission_earned')
            ->where('entity_id', $commB->id)
            ->count());
    }

    public function test_notify_many_and_fcm_deduplicate_recipients_and_exclude_all_actor_devices(): void
    {
        $this->configureFakeFcm();

        // Agent A (actor) has two devices
        $this->registerDevice($this->agentA, $this->agentAUser, 'actor-android-1', 'android');
        $this->registerDevice($this->agentA, $this->agentAUser, 'actor-ios-2', 'ios');

        // Agent B (eligible recipient) has one device
        $this->registerDevice($this->agentB, $this->agentBUser, 'recipient-b-device-1', 'android');

        /** @var AgentNotificationService $service */
        $service = app(AgentNotificationService::class);

        // Pass duplicate Agent B entries and actor Agent A
        $created = $service->notifyMany(
            agents: [$this->agentA, $this->agentB, $this->agentB],
            category: AgentNotification::CATEGORY_DEPOSITS,
            type: 'deposit_created',
            title: 'New Deposit Recorded',
            body: 'Test multi-recipient dispatch',
            entityType: 'deposit',
            entityId: 999888,
            performedBy: $this->agentAUser
        );

        // Only 1 notification created (for Agent B), 0 for Agent A
        $this->assertCount(1, $created);
        $this->assertSame($this->agentB->id, $created->first()->agent_id);

        // Duplicate call for the same event/entity within dedupe window is suppressed
        $duplicate = $service->notify(
            agent: $this->agentB,
            category: AgentNotification::CATEGORY_DEPOSITS,
            type: 'deposit_created',
            title: 'New Deposit Recorded',
            body: 'Test multi-recipient dispatch',
            entityType: 'deposit',
            entityId: 999888,
            performedBy: $this->agentAUser
        );
        $this->assertNull($duplicate);

        // Direct FcmService call targeting acting user is also blocked across ALL devices
        $diag = app(FcmService::class)->sendDiagnosticPush(
            agent: $this->agentA,
            title: 'Should be skipped',
            body: 'Self push blocked',
            data: ['type' => 'deposit_created'],
            performedBy: $this->agentAUser
        );
        $this->assertTrue($diag['skipped_self'] ?? false);
        $this->assertSame(0, $diag['sent_count']);

        // Token filter deduplicates duplicate tokens and excludes actor user's tokens
        $filter = app(NotificationRecipientFilter::class);
        $dupToken1 = new AgentDeviceToken(['agent_id' => $this->agentB->id, 'user_id' => $this->agentBUser->id, 'token' => 'dup-tok', 'token_hash' => hash('sha256', 'dup-tok')]);
        $dupToken2 = new AgentDeviceToken(['agent_id' => $this->agentB->id, 'user_id' => $this->agentBUser->id, 'token' => 'dup-tok', 'token_hash' => hash('sha256', 'dup-tok')]);
        $actorToken = new AgentDeviceToken(['agent_id' => $this->agentB->id, 'user_id' => $this->agentAUser->id, 'token' => 'actor-tok', 'token_hash' => hash('sha256', 'actor-tok')]);

        $filteredTokens = $filter->filterDeviceTokens(collect([$dupToken1, $dupToken2, $actorToken]), $this->agentAUser->id);
        $this->assertCount(1, $filteredTokens);
        $this->assertSame('dup-tok', $filteredTokens->first()->token);
    }

    public function test_intentional_exceptions_and_branch_notice_self_exclusion_preserve_audit_logs(): void
    {
        $service = app(AgentNotificationService::class);

        // 1. Security alert & scheduled reminder exceptions MUST still deliver even when actor == recipient
        $securityNotif = $service->notify(
            agent: $this->agentA,
            category: AgentNotification::CATEGORY_BRANCH_NOTICES,
            type: 'security_alert',
            title: 'Password Changed',
            body: 'Your account password was updated.',
            sendPush: false,
            performedBy: $this->agentAUser
        );
        $this->assertNotNull($securityNotif);

        $reminderNotif = $service->notify(
            agent: $this->agentA,
            category: AgentNotification::CATEGORY_LEADS,
            type: 'lead_follow_up_reminder',
            title: 'Follow-up Reminder',
            body: 'Lead due today.',
            sendPush: false,
            performedBy: $this->agentAUser
        );
        $this->assertNotNull($reminderNotif);

        // 2. Audit logs are preserved, while user's own audited actions are excluded from their branch notices feed
        $ownAudit = AuditLog::record(
            event: 'deposit_approved',
            description: 'Approved by Agent Alpha',
            branchId: $this->branch->id,
            user: $this->agentAUser
        );
        $otherAudit = AuditLog::record(
            event: 'deposit_approved',
            description: 'Approved by Super Admin',
            branchId: $this->branch->id,
            user: $this->superAdminUser
        );

        $this->assertDatabaseHas('audit_logs', ['id' => $ownAudit->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $otherAudit->id]);

        $feed = $service->getNotifications($this->agentA, 'all', 50, true);
        $bodies = collect($feed['notifications'])->pluck('body');

        $this->assertFalse($bodies->contains('Approved by Agent Alpha'));
        $this->assertTrue($bodies->contains('Approved by Super Admin'));
    }

    public function test_promotion_rejection_and_commission_payment_by_admin_still_notify_agent(): void
    {
        $promoReq = PromotionRequest::create([
            'request_number' => 'PROMO_SE_'.uniqid(),
            'agent_id' => $this->agentB->id,
            'branch_id' => $this->branch->id,
            'current_level_id' => $this->rank->id,
            'proposed_level_id' => $this->seniorRank->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PENDING_REVIEW,
            'requested_by' => $this->agentBUser->id,
            'request_date' => now()->toDateString(),
        ]);

        app(CareerPerformanceService::class)->rejectPromotion($promoReq, 'Criteria pending', $this->superAdminUser);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentB->id,
            'type' => 'promotion_rejected',
            'entity_id' => $promoReq->id,
        ]);

        // Commission approval & payment by Super Admin notifies Agent B
        $customer = Customer::create([
            'customer_number' => 'CUST_CP_'.uniqid(),
            'name' => 'Comm Pay Customer',
            'customer_type' => 'individual',
            'mobile' => '9876577001',
            'date_of_birth' => '1988-08-08',
            'email' => 'commpay_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentB->id,
            'status' => 'active',
        ]);

        $scheme = DepositScheme::first() ?? DepositScheme::create([
            'code' => 'SCH_CP_'.uniqid(),
            'name' => 'FD Pay',
            'type' => 'fixed',
            'scheme_type' => 'FD',
            'status' => 'active',
            'interest_rate' => 7.5,
            'minimum_amount' => 1000,
            'maximum_amount' => 500000,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_CP_'.uniqid(),
            'account_number' => 'ACC_CP_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agentB->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'amount' => 20000.00,
            'status' => Deposit::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
        ]);

        $commission = Commission::create([
            'commission_number' => 'COM_CP_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentB->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'base_amount' => 20000.00,
            'rate' => 2.5,
            'commission_rate' => 2.5,
            'calculated_amount' => 500.00,
            'commission_amount' => 500.00,
            'period' => now()->format('Y-m'),
            'status' => Commission::STATUS_PENDING,
        ]);

        $commissionService = app(CommissionService::class);
        $commissionService->approve($commission, $this->superAdminUser);
        $commissionService->markPayable($commission->fresh(), $this->superAdminUser);
        $commissionService->pay($commission->fresh(), [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BANK_TRANSFER',
            'reference_number' => 'UTR_SE_12345',
        ], $this->superAdminUser);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agentB->id,
            'type' => 'commission_paid',
            'entity_id' => $commission->id,
        ]);
    }

    public function test_synthetic_in_app_notifications_exclude_self_performed_actions(): void
    {
        $customer = Customer::create([
            'customer_number' => 'CUST_SYN_'.uniqid(),
            'name' => 'Synthetic Self Customer',
            'customer_type' => 'individual',
            'mobile' => '9876566001',
            'date_of_birth' => '1990-02-02',
            'email' => 'synself_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentA->id,
            'status' => 'active',
        ]);

        $scheme = DepositScheme::first() ?? DepositScheme::create([
            'code' => 'SCH_SYN_'.uniqid(),
            'name' => 'FD Synthetic',
            'type' => 'fixed',
            'scheme_type' => 'FD',
            'status' => 'active',
            'interest_rate' => 7.5,
            'minimum_amount' => 1000,
            'maximum_amount' => 500000,
        ]);

        // Self-created deposit (not near maturity) -> should NOT appear in synthetic feed
        $selfDeposit = Deposit::create([
            'deposit_number' => 'DEP_SELF_'.uniqid(),
            'account_number' => 'ACC_SELF_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agentA->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'amount' => 10000.00,
            'status' => Deposit::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
            'created_by' => $this->agentAUser->id,
            'approved_by' => $this->agentAUser->id,
        ]);

        // Self-requested pending promotion -> should NOT appear in synthetic feed
        $selfPromo = PromotionRequest::create([
            'request_number' => 'PROMO_SELF_'.uniqid(),
            'agent_id' => $this->agentA->id,
            'branch_id' => $this->branch->id,
            'current_level_id' => $this->rank->id,
            'proposed_level_id' => $this->seniorRank->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PENDING_REVIEW,
            'requested_by' => $this->agentAUser->id,
            'request_date' => now()->toDateString(),
        ]);

        $feed = app(AgentNotificationService::class)->getNotifications($this->agentA, 'all', 50, true);
        $entityKeys = collect($feed['notifications'])
            ->map(fn (array $item): string => "{$item['entity_type']}:{$item['entity_id']}");

        $this->assertFalse($entityKeys->contains("deposit:{$selfDeposit->id}"));
        $this->assertFalse($entityKeys->contains("promotion_request:{$selfPromo->id}"));
    }
}
