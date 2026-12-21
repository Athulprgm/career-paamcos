<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AgentNotification;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\PromotionRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AgentNotificationService;
use App\Services\CareerPerformanceService;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentRealtimeNotificationsTest extends TestCase
{
    use DatabaseTransactions;

    protected Branch $branch;

    protected AgentRank $rank;

    protected User $superAdminUser;

    protected User $agentUser;

    protected Agent $agent;

    protected string $agentToken;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_RT_NOTIF'],
            [
                'name' => 'Realtime Notif Branch',
                'is_active' => true,
                'address' => 'Test Address',
                'phone' => '9876500011',
                'email' => 'rtnotif@test.com',
            ]
        );

        $this->rank = AgentRank::where('level', 1)->first() ?? AgentRank::create([
            'code' => 'RT_RANK_'.uniqid(),
            'name' => 'Advisor',
            'level' => 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $this->superAdminUser = User::create([
            'name' => 'Test Super Admin',
            'email' => 'sa_notif_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
        ]);
        $this->superAdminUser->roles()->attach($superAdminRole->id);

        $this->agentUser = User::create([
            'name' => 'Agent Realtime',
            'email' => 'agent_rt_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'agent_id' => 'PAGRT'.rand(10000, 99999),
            'member_code' => 'PAGRT'.rand(10000, 99999),
            'name' => 'Agent Realtime',
            'email' => $this->agentUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876541230',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->subMonths(3),
        ]);

        $this->agentToken = $this->agentUser->createToken('test-mobile')->plainTextToken;
    }

    /**
     * @return array<string, string>
     */
    protected function agentHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->agentToken,
            'Accept' => 'application/json',
        ];
    }

    public function test_agent_can_register_and_unregister_device_token(): void
    {
        $fcmToken = 'fcm-device-token-'.uniqid();

        $registerResponse = $this->postJson('/api/v1/agent/device-tokens', [
            'token' => $fcmToken,
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ], $this->agentHeaders());

        $registerResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('agent_device_tokens', [
            'agent_id' => $this->agent->id,
            'platform' => 'android',
            'device_name' => 'Pixel 8',
            'is_active' => true,
        ]);

        $unregisterResponse = $this->postJson('/api/v1/agent/device-tokens/unregister', [
            'token' => $fcmToken,
        ], $this->agentHeaders());

        $unregisterResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('agent_device_tokens', [
            'agent_id' => $this->agent->id,
            'token_hash' => hash('sha256', $fcmToken),
        ]);
    }

    public function test_commission_lifecycle_persists_notifications_and_dispatches_fcm_push(): void
    {
        // Generate ephemeral RSA keypair for testing FCM OAuth JWT signing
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
            'project_id' => 'pristine-test-proj',
            'client_email' => 'fcm-test@pristine-test-proj.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ]);

        config()->set('services.firebase.enabled', true);
        config()->set('services.firebase.project_id', 'pristine-test-proj');
        config()->set('services.firebase.credentials', $serviceAccountJson);
        Cache::forget('fcm_oauth_access_token_'.md5('fcm-test@pristine-test-proj.iam.gserviceaccount.com'));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-oauth-token'], 200),
            'https://fcm.googleapis.com/v1/projects/pristine-test-proj/messages:send' => Http::response(['name' => 'projects/pristine-test-proj/messages/1'], 200),
        ]);

        $fcmToken = 'fcm-test-token-'.uniqid();
        AgentDeviceToken::create([
            'agent_id' => $this->agent->id,
            'user_id' => $this->agentUser->id,
            'token_hash' => hash('sha256', $fcmToken),
            'token' => $fcmToken,
            'platform' => 'android',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'customer_number' => 'CUST_RT_'.uniqid(),
            'name' => 'Ramesh Menon',
            'customer_type' => 'individual',
            'mobile' => '9876511122',
            'date_of_birth' => '1988-05-10',
            'email' => 'ramesh_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => 'active',
        ]);

        $scheme = DepositScheme::first() ?? DepositScheme::create([
            'code' => 'SCH_RT_'.uniqid(),
            'name' => 'FD 12 Months',
            'type' => 'fixed',
            'scheme_type' => 'FD',
            'status' => 'active',
            'interest_rate' => 7.5,
            'minimum_amount' => 1000,
            'maximum_amount' => 500000,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_RT_'.uniqid(),
            'account_number' => 'ACC_RT_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'amount' => 50000.00,
            'status' => Deposit::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
        ]);

        $commission = Commission::create([
            'commission_number' => 'COM_RT_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'base_amount' => 50000.00,
            'rate' => 4.0,
            'commission_rate' => 4.0,
            'calculated_amount' => 2000.00,
            'commission_amount' => 2000.00,
            'period' => now()->format('Y-m'),
            'status' => Commission::STATUS_PENDING,
        ]);

        /** @var CommissionService $commissionService */
        $commissionService = app(CommissionService::class);

        $commissionService->approve($commission, $this->superAdminUser);
        $commissionService->markPayable($commission->fresh(), $this->superAdminUser);
        $commissionService->pay($commission->fresh(), [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BANK_TRANSFER',
            'reference_number' => 'UTR998877',
        ], $this->superAdminUser);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'category' => AgentNotification::CATEGORY_COMMISSIONS,
            'type' => 'commission_approved',
            'entity_id' => $commission->id,
        ]);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'category' => AgentNotification::CATEGORY_COMMISSIONS,
            'type' => 'commission_payable',
            'entity_id' => $commission->id,
        ]);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'category' => AgentNotification::CATEGORY_COMMISSIONS,
            'type' => 'commission_paid',
            'entity_id' => $commission->id,
            'link_route' => "/commissions/{$commission->id}",
        ]);

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'fcm.googleapis.com/v1/projects/pristine-test-proj/messages:send')
                && data_get($request->data(), 'message.data.category') === 'commissions';
        });

        // Verify mobile API lists these notifications and supports mark-read + unread count
        // (3 persisted commission notifications + 1 synthetic deposit notification = 4 unread total)
        $listRes = $this->getJson('/api/v1/agent/notifications?category=commissions', $this->agentHeaders());
        $listRes->assertStatus(200)
            ->assertJsonPath('counts.commissions', 3)
            ->assertJsonPath('unread_count', 4);

        $firstNotifId = (int) $listRes->json('data.0.id');
        $readRes = $this->patchJson("/api/v1/agent/notifications/{$firstNotifId}/read", [], $this->agentHeaders());
        $readRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 3);

        $meRes = $this->getJson('/api/v1/agent/auth/me', $this->agentHeaders());
        $meRes->assertStatus(200)
            ->assertJsonPath('agent.unread_notifications_count', 3);
    }

    public function test_lead_conversion_to_business_notifies_agent_and_deduplicates(): void
    {
        $lead = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'name' => 'Lakshmi Nair',
            'mobile' => '9847011223',
            'status' => Lead::STATUS_INTERESTED,
            'expected_amount' => 100000,
            'created_by' => $this->agentUser->id,
        ]);

        $res = $this->actingAs($this->superAdminUser)->patch(
            route('admin.leads.update-status', $lead),
            ['status' => Lead::STATUS_CONVERTED]
        );
        $res->assertRedirect();

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'category' => AgentNotification::CATEGORY_LEADS,
            'type' => 'lead_converted',
            'entity_type' => 'lead',
            'entity_id' => $lead->id,
            'link_route' => "/leads/{$lead->id}",
        ]);

        // Duplicate conversion call within window should not create a second notification
        app(AgentNotificationService::class)->notifyLeadConverted($lead->fresh());
        $count = AgentNotification::where('agent_id', $this->agent->id)
            ->where('type', 'lead_converted')
            ->where('entity_id', $lead->id)
            ->count();
        $this->assertSame(1, $count);

        // Clear web guard session from actingAs($superAdminUser) so Sanctum uses the Bearer token
        $this->app['auth']->forgetGuards();

        $apiList = $this->getJson('/api/v1/agent/notifications?category=leads', $this->agentHeaders());
        $apiList->assertStatus(200);
        $titles = collect($apiList->json('data'))->pluck('title');
        $this->assertTrue($titles->contains(fn (string $t): bool => str_contains($t, 'Lead Converted to Business: Lakshmi Nair')));
    }

    public function test_downline_activation_and_promotion_rejection_notify_agent(): void
    {
        $downlineUser = User::create([
            'name' => 'Downline Priya',
            'email' => 'downline_priya_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);

        $downline = Agent::create([
            'user_id' => $downlineUser->id,
            'agent_id' => 'PAGDL'.rand(10000, 99999),
            'member_code' => 'PAGDL'.rand(10000, 99999),
            'name' => 'Downline Priya',
            'email' => $downlineUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876500999',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'parent_agent_id' => $this->agent->id,
            'status' => Agent::STATUS_PENDING,
            'joining_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->superAdminUser)->post(route('admin.agents.accept', $downline), [
            'branch_id' => $this->branch->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $downline->id,
            'type' => 'account_activated',
        ]);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'type' => 'downline_activated',
            'entity_id' => $downline->id,
            'link_route' => "/downline/{$downline->id}",
        ]);

        $nextRank = AgentRank::where('level', '>', 1)->orderBy('level')->first() ?? AgentRank::create([
            'code' => 'SR_RT_'.uniqid(),
            'name' => 'Senior Advisor',
            'level' => 2,
            'sort_order' => 2,
            'status' => 'active',
        ]);

        $promoReq = PromotionRequest::create([
            'request_number' => 'PROMO_RT_'.uniqid(),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'current_level_id' => $this->rank->id,
            'proposed_level_id' => $nextRank->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PENDING_REVIEW,
            'request_date' => now()->toDateString(),
        ]);

        app(CareerPerformanceService::class)->rejectPromotion($promoReq, 'Minimum team target pending', $this->superAdminUser);

        $this->assertDatabaseHas('agent_notifications', [
            'agent_id' => $this->agent->id,
            'category' => AgentNotification::CATEGORY_CAREER,
            'type' => 'promotion_rejected',
            'entity_id' => $promoReq->id,
            'link_route' => '/career',
        ]);
    }

    public function test_follow_up_reminders_command_sends_once_per_day(): void
    {
        Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'name' => 'Due Lead Today',
            'mobile' => '9876522334',
            'status' => Lead::STATUS_CONTACTED,
            'follow_up_date' => now()->toDateString(),
            'created_by' => $this->agentUser->id,
        ]);

        $this->artisan('notifications:send-follow-up-reminders')
            ->assertExitCode(0);

        $this->artisan('notifications:send-follow-up-reminders')
            ->assertExitCode(0);

        $reminderCount = AgentNotification::where('agent_id', $this->agent->id)
            ->where('type', 'lead_follow_up_reminder')
            ->count();

        $this->assertSame(1, $reminderCount);
    }

    public function test_api_test_push_endpoint_and_artisan_command_return_diagnostics(): void
    {
        $res = $this->postJson('/api/v1/agent/notifications/test-push', [], $this->agentHeaders());
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'notification_id',
                'fcm' => ['configured', 'token_count', 'sent_count', 'errors'],
            ]);

        $this->assertDatabaseHas('agent_notifications', [
            'id' => $res->json('notification_id'),
            'agent_id' => $this->agent->id,
            'type' => 'test_push',
        ]);

        $this->artisan('notifications:test-push', ['agent' => $this->agent->agent_id])
            ->assertExitCode(0);
    }
}
