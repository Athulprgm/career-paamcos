<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $agentUser;

    protected Agent $agent;

    protected User $otherAgentUser;

    protected Agent $otherAgent;

    protected Branch $branch;

    protected AgentRank $rank;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_TEST_SUP'],
            ['name' => 'Support Test Branch', 'is_active' => true, 'address' => 'Main St', 'phone' => '9999999999', 'email' => 'suptest@test.com']
        );

        $this->rank = AgentRank::firstOrCreate(
            ['level' => 1],
            ['name' => 'Advisor', 'is_active' => true]
        );

        $this->superAdmin = User::create([
            'name' => 'Super Admin Support',
            'email' => 'superadmin_sup_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->agentUser = User::create([
            'name' => 'Agent One',
            'email' => 'agent1_sup_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'name' => $this->agentUser->name,
            'agent_id' => 'AG_SUP1_'.rand(1000, 9999),
            'member_code' => 'AG_SUP1_'.rand(1000, 9999),
            'email' => $this->agentUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876500001',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'user_id' => $this->agentUser->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $this->otherAgentUser = User::create([
            'name' => 'Agent Two',
            'email' => 'agent2_sup_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->otherAgentUser->roles()->attach($agentRole->id);

        $this->otherAgent = Agent::create([
            'name' => $this->otherAgentUser->name,
            'agent_id' => 'AG_SUP2_'.rand(1000, 9999),
            'member_code' => 'AG_SUP2_'.rand(1000, 9999),
            'email' => $this->otherAgentUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876500002',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'user_id' => $this->otherAgentUser->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    public function test_agent_api_can_create_list_view_and_reply_to_support_ticket(): void
    {
        Sanctum::actingAs($this->agentUser);

        $createResponse = $this->postJson('/api/v1/agent/support-tickets', [
            'subject' => 'Commission not showing for FD deposit',
            'category' => 'commission',
            'priority' => 'high',
            'message' => 'Please check my FD deposit commission from yesterday.',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.subject', 'Commission not showing for FD deposit')
            ->assertJsonPath('data.category', 'commission')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', SupportTicket::STATUS_OPEN)
            ->assertJsonCount(1, 'data.messages');

        $ticketId = (int) $createResponse->json('data.id');

        $listResponse = $this->getJson('/api/v1/agent/support-tickets');
        $listResponse->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.open', 1);

        $replyResponse = $this->postJson("/api/v1/agent/support-tickets/{$ticketId}/reply", [
            'message' => 'Deposit account number is FD-9988.',
        ]);

        $replyResponse->assertCreated()
            ->assertJsonCount(2, 'data.messages');

        // Another agent cannot view or reply to this ticket
        Sanctum::actingAs($this->otherAgentUser);
        $this->getJson("/api/v1/agent/support-tickets/{$ticketId}")->assertNotFound();
        $this->postJson("/api/v1/agent/support-tickets/{$ticketId}/reply", [
            'message' => 'Unauthorized reply',
        ])->assertNotFound();
    }

    public function test_superadmin_can_view_and_reply_and_agent_receives_reply_in_app_and_web(): void
    {
        Sanctum::actingAs($this->agentUser);

        $createResponse = $this->postJson('/api/v1/agent/support-tickets', [
            'subject' => 'Pigmi receipt email issue',
            'category' => 'pigmi',
            'priority' => 'urgent',
            'message' => 'Customer did not receive the Pigmi receipt email.',
        ])->assertCreated();

        $ticket = SupportTicket::findOrFail((int) $createResponse->json('data.id'));

        // Super Admin views index and ticket detail
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.support.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee('Pigmi receipt email issue');

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.support.show', $ticket))
            ->assertOk()
            ->assertSee('Customer did not receive the Pigmi receipt email.');

        $ticket->refresh();
        $this->assertSame(0, $ticket->admin_unread_count);

        // Super Admin replies and marks resolved
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.support.reply', $ticket), [
                'message' => 'We resent the receipt and verified the customer email.',
                'status' => SupportTicket::STATUS_RESOLVED,
            ])
            ->assertRedirect(route('superadmin.support.show', $ticket));

        $ticket->refresh();
        $this->assertSame(SupportTicket::STATUS_RESOLVED, $ticket->status);
        $this->assertSame(1, $ticket->agent_unread_count);
        $this->assertSame(SupportTicket::SENDER_SUPERADMIN, $ticket->last_reply_by_type);
        $this->assertNotNull($ticket->resolved_at);

        // Agent sees reply via API and reading clears agent_unread_count
        Sanctum::actingAs($this->agentUser);
        $this->getJson("/api/v1/agent/support-tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.status', SupportTicket::STATUS_RESOLVED)
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.is_from_admin', true);

        // Agent replying to a resolved ticket reopens it
        $this->postJson("/api/v1/agent/support-tickets/{$ticket->id}/reply", [
            'message' => 'Thank you, one more question about the next collection.',
        ])->assertCreated()
            ->assertJsonPath('data.status', SupportTicket::STATUS_OPEN);
    }

    public function test_agent_web_portal_can_create_view_and_reply_and_cannot_access_other_agent_tickets(): void
    {
        $this->actingAs($this->agentUser)
            ->get(route('agent.support.index'))
            ->assertOk()
            ->assertSee('Help &amp; Support', false);

        $this->actingAs($this->agentUser)
            ->post(route('agent.support.store'), [
                'subject' => 'Web portal support request',
                'category' => 'account',
                'priority' => 'normal',
                'message' => 'Need help updating my branch assignment.',
            ])
            ->assertRedirect();

        $ticket = SupportTicket::where('agent_id', $this->agent->id)->latest('id')->firstOrFail();

        $this->actingAs($this->agentUser)
            ->get(route('agent.support.show', $ticket))
            ->assertOk()
            ->assertSee('Web portal support request');

        $this->actingAs($this->agentUser)
            ->post(route('agent.support.reply', $ticket), [
                'message' => 'Following up on this request.',
            ])
            ->assertRedirect(route('agent.support.show', $ticket));

        $this->assertSame(2, $ticket->messages()->count());

        // Other agent is forbidden on web
        $this->actingAs($this->otherAgentUser)
            ->get(route('agent.support.show', $ticket))
            ->assertForbidden();

        // Agent cannot access Super Admin support routes
        $this->actingAs($this->agentUser)
            ->get(route('superadmin.support.index'))
            ->assertForbidden();
    }
}
