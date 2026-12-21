<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AgentNotificationPopupTest extends TestCase
{
    use DatabaseTransactions;

    protected Branch $branch;

    protected AgentRank $rank;

    protected User $agentUser;

    protected Agent $agent;

    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_NOTIF_TEST'],
            ['name' => 'Notif Test Branch', 'is_active' => true, 'address' => 'Test Address', 'phone' => '1234567890', 'email' => 'notif@test.com']
        );

        $this->rank = AgentRank::first() ?? AgentRank::create([
            'code' => 'RANK_'.uniqid(),
            'name' => 'Test Rank',
            'level' => ((int) AgentRank::max('level')) + 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $this->agentUser = User::create([
            'name' => 'Agent Notif User',
            'email' => 'agent_notif_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'member_code' => 'AG_'.uniqid(),
            'name' => 'Agent Notif User',
            'email' => $this->agentUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876500000',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => 'active',
            'joining_date' => now()->subMonths(1),
        ]);

        $this->regularUser = User::create([
            'name' => 'Non Agent User',
            'email' => 'regular_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
        ]);
    }

    public function test_agent_notification_popup_renders_in_agent_layout(): void
    {
        $response = $this->actingAs($this->agentUser)->get(route('agent.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('agentNotificationBell', false);
        $response->assertSee('agentNotificationPopup', false);
        $response->assertSee('agent-notif-popup-card', false);
        $response->assertSee('Notifications', false);
    }

    public function test_agent_notifications_feed_json_endpoint(): void
    {
        $response = $this->actingAs($this->agentUser)->getJson(route('agent.notifications.feed'));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'unread_count',
            'counts' => [
                'total',
                'unread',
                'commissions',
                'deposits',
                'career',
                'leads',
                'notices',
            ],
            'notifications',
        ]);
        $this->assertTrue($response->json('success'));
    }

    public function test_unauthenticated_or_non_agent_cannot_access_notification_feed(): void
    {
        // Guest user
        $guestResponse = $this->getJson(route('agent.notifications.feed'));
        $this->assertContains($guestResponse->status(), [401, 403, 302]);

        // Non-agent user
        $nonAgentResponse = $this->actingAs($this->regularUser)->getJson(route('agent.notifications.feed'));
        $nonAgentResponse->assertStatus(403);
    }

    public function test_agent_can_mark_single_notification_as_read(): void
    {
        $response = $this->actingAs($this->agentUser)->postJson(
            route('agent.notifications.mark-read', ['id' => 100099])
        );

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Notification marked as read.',
        ]);
    }

    public function test_agent_can_mark_all_notifications_as_read(): void
    {
        $response = $this->actingAs($this->agentUser)->postJson(
            route('agent.notifications.mark-all-read')
        );

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    public function test_feed_reflects_actual_agent_commissions_and_deposits(): void
    {
        $customer = Customer::create([
            'customer_number' => 'CUST_'.uniqid(),
            'name' => 'Test Customer',
            'customer_type' => 'individual',
            'mobile' => '9998887777',
            'date_of_birth' => '1990-01-01',
            'email' => 'cust_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => 'active',
        ]);

        $scheme = DepositScheme::first() ?? DepositScheme::create([
            'code' => 'SCH_'.uniqid(),
            'name' => 'Standard Deposit Scheme',
            'type' => 'fixed',
            'status' => 'active',
            'interest_rate' => 7.5,
            'minimum_amount' => 1000,
            'maximum_amount' => 500000,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_'.uniqid(),
            'account_number' => 'ACC_'.uniqid(),
            'customer_id' => $customer->id,
            'agent_id' => $this->agent->id,
            'scheme_id' => $scheme->id,
            'branch_id' => $this->branch->id,
            'amount' => 25000.00,
            'status' => Deposit::STATUS_ACTIVE,
            'opening_date' => now()->toDateString(),
            'maturity_date' => now()->addYear()->toDateString(),
        ]);

        $commission = Commission::create([
            'commission_number' => 'COM_'.uniqid(),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'base_amount' => 25000.00,
            'commission_rate' => 3.0,
            'commission_amount' => 750.00,
            'period' => now()->format('Y-m'),
            'tds_amount' => 37.50,
            'net_amount' => 712.50,
            'status' => Commission::STATUS_APPROVED,
        ]);

        $feedResponse = $this->actingAs($this->agentUser)->getJson(route('agent.notifications.feed'));
        $feedResponse->assertStatus(200);

        $notifications = collect($feedResponse->json('notifications'));
        $hasCommissionNotif = $notifications->contains(function ($item) {
            return $item['category'] === 'commissions';
        });
        $hasDepositNotif = $notifications->contains(function ($item) {
            return $item['category'] === 'deposits';
        });

        $this->assertTrue($hasCommissionNotif, 'Feed should contain the agent commission notification.');
        $this->assertTrue($hasDepositNotif, 'Feed should contain the agent deposit notification.');
    }
}
