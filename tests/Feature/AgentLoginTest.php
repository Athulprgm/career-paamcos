<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AgentLoginTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected AgentRank $rank;

    protected Agent $agent;

    protected User $agentUser;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first()
            ?? User::factory()->create([
                'email' => 'superadmin_aglogin_'.uniqid().'@example.com',
                'password' => Hash::make('password123'),
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_AGL_'.uniqid()],
            [
                'name' => 'Common Agent Test Branch',
                'email' => 'aglogin.branch@example.com',
                'phone' => '9876543210',
                'is_active' => true,
            ]
        );

        $this->rank = AgentRank::first() ?? AgentRank::create([
            'code' => 'RANK_AGL_'.uniqid(),
            'name' => 'Associate',
            'level' => 1,
            'status' => 'active',
        ]);

        $this->agentUser = User::create([
            'name' => 'Free Field Agent',
            'email' => 'freefield_'.uniqid().'@example.com',
            'password' => Hash::make('AgentPass@2026'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $code = 'AGT_FF_'.rand(10000, 99999);
        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'member_code' => $code,
            'agent_id' => $code,
            'name' => 'Free Field Agent',
            'email' => $this->agentUser->email,
            'password' => Hash::make('AgentPass@2026'),
            'phone' => '9876543211',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->toDateString(),
        ]);
    }

    public function test_agent_direct_route_redirects_to_common_agent_login(): void
    {
        $response = $this->get(route('agent.direct'));

        $response->assertRedirect(route('agent.login'));
    }

    public function test_common_agent_login_page_renders_successfully(): void
    {
        $response = $this->get(route('agent.login'));

        $response->assertOk();
        $response->assertSee('Agent Portal');
        $response->assertSee('Agent ID, Member Code or email');
        $response->assertSee('Sign In to Agent Portal');
    }

    public function test_active_agent_can_login_via_email_on_common_agent_portal(): void
    {
        $response = $this->post(route('agent.login.post'), [
            'login' => $this->agent->email,
            'password' => 'AgentPass@2026',
        ]);

        $response->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($this->agentUser);
    }

    public function test_active_agent_can_login_via_agent_id_on_common_agent_portal(): void
    {
        $response = $this->post(route('agent.login.post'), [
            'login' => $this->agent->agent_id,
            'password' => 'AgentPass@2026',
        ]);

        $response->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($this->agentUser);
    }

    public function test_pending_agent_is_blocked_on_common_agent_portal(): void
    {
        $this->agent->update(['status' => Agent::STATUS_PENDING]);

        $response = $this->post(route('agent.login.post'), [
            'login' => $this->agent->email,
            'password' => 'AgentPass@2026',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_non_agent_user_is_rejected_on_common_agent_portal(): void
    {
        $response = $this->post(route('agent.login.post'), [
            'login' => $this->superAdmin->email,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_agent_welcome_email_shares_only_common_agent_login_url(): void
    {
        Mail::fake();

        $agentEmail = 'common_link_'.uniqid().'@example.com';

        $response = $this->actingAs($this->superAdmin)->post(route('admin.agents.store'), [
            'name' => 'Common Link Agent',
            'email' => $agentEmail,
            'phone' => '9988776655',
            'joining_date' => now()->toDateString(),
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => 'active',
            'send_welcome_email' => '1',
        ]);

        $response->assertRedirect(route('admin.agents.index'));

        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $mail) use ($agentEmail): bool {
            $html = $mail->render();

            return $mail->hasTo($agentEmail)
                && $mail->loginUrl === route('agent.login')
                && str_contains($html, route('agent.login'))
                && ! str_contains($html, '/branch/')
                && ! str_contains($html, '1-click verification');
        });
    }
}
