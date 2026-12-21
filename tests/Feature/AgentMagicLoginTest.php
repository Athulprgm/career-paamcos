<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Mail\AgentLoginLinkMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AgentMagicLoginTest extends TestCase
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
                'email' => 'superadmin_magic_'.uniqid().'@example.com',
                'password' => Hash::make('password123'),
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_MAGIC_'.uniqid()],
            [
                'name' => 'Magic Test Branch',
                'email' => 'magic.branch@example.com',
                'phone' => '9876543210',
                'is_active' => true,
            ]
        );

        $this->rank = AgentRank::first() ?? AgentRank::create([
            'code' => 'RANK_'.uniqid(),
            'name' => 'Field Executive',
            'level' => 1,
            'status' => 'active',
        ]);

        $this->agentUser = User::create([
            'name' => 'Field Agent Smith',
            'email' => 'smith_'.uniqid().'@example.com',
            'password' => Hash::make('secretPass123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->agentUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'member_code' => 'AGM_'.uniqid(),
            'agent_id' => 'AGM_'.uniqid(),
            'name' => 'Field Agent Smith',
            'email' => $this->agentUser->email,
            'password' => Hash::make('secretPass123'),
            'phone' => '9876543210',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->subMonths(1)->toDateString(),
        ]);
    }

    public function test_agent_can_generate_valid_signed_login_link(): void
    {
        $link = $this->agent->generateLoginLink(7);

        $this->assertNotEmpty($link);
        $this->assertStringContainsString('/agent/magic-login/'.$this->agent->id, $link);
        $this->assertStringContainsString('signature=', $link);
        $this->assertStringContainsString('expires=', $link);
        $this->assertStringContainsString('hash=', $link);
    }

    public function test_agent_can_log_in_via_valid_signed_magic_login_link(): void
    {
        $link = $this->agent->generateLoginLink(7);

        $response = $this->get($link);

        $response->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($this->agentUser);

        $this->assertTrue(
            AuditLog::where('event', 'agent_magic_login')
                ->where('auditable_id', $this->agent->id)
                ->exists()
        );
    }

    public function test_magic_login_fails_with_invalid_or_expired_signature(): void
    {
        // Expired URL
        $expiredLink = URL::temporarySignedRoute(
            'agent.magic-login',
            now()->subHour(),
            [
                'agent' => $this->agent->id,
                'hash' => sha1($this->agent->id.$this->agent->email.$this->agent->created_at),
            ]
        );

        $response = $this->get($expiredLink);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_magic_login_fails_with_tampered_hash(): void
    {
        $validLink = $this->agent->generateLoginLink(7);
        $tamperedLink = str_replace('hash=', 'hash=tampered_', $validLink);

        $response = $this->get($tamperedLink);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_pending_agent_cannot_log_in_via_magic_link(): void
    {
        $this->agent->update(['status' => Agent::STATUS_PENDING]);
        $link = $this->agent->generateLoginLink(7);

        $response = $this->get($link);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_inactive_agent_cannot_log_in_via_magic_link(): void
    {
        $this->agent->update(['status' => Agent::STATUS_INACTIVE]);
        $link = $this->agent->generateLoginLink(7);

        $response = $this->get($link);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_super_admin_can_view_login_link_on_agent_show_page(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('admin.agents.show', $this->agent));

        $response->assertStatus(200);
        $response->assertSee('Agent Portal Login Link');
        $response->assertSee('Copy Link');
        $response->assertSee('Send Link via Email');
        $response->assertSee(route('agent.login'));
        $response->assertDontSee('/agent/magic-login/');
    }

    public function test_super_admin_can_send_login_link_via_email(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->superAdmin)->post(
            route('admin.agents.send-login-link', $this->agent)
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Mail::assertSent(AgentLoginLinkMail::class, function (AgentLoginLinkMail $mail) {
            return $mail->hasTo($this->agent->email) &&
                   $mail->loginLink === route('agent.login');
        });

        $this->assertTrue(
            AuditLog::where('event', 'agent_login_link_sent')
                ->where('auditable_id', $this->agent->id)
                ->exists()
        );
    }

    public function test_super_admin_can_fetch_login_link_json(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(
            route('admin.agents.login-link', $this->agent)
        );

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'agent_id' => $this->agent->id,
            'email' => $this->agent->email,
        ]);
        $response->assertJsonStructure(['login_link', 'send_email_url']);
    }

    public function test_welcome_email_on_agent_creation_includes_magic_login_url(): void
    {
        Mail::fake();

        $agentEmail = 'new_agent_'.uniqid().'@example.com';

        $response = $this->actingAs($this->superAdmin)->post(route('admin.agents.store'), [
            'name' => 'Newly Created Agent',
            'email' => $agentEmail,
            'phone' => '9988776655',
            'joining_date' => now()->toDateString(),
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => 'active',
            'send_welcome_email' => '1',
        ]);

        $response->assertRedirect(route('admin.agents.index'));

        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $mail) use ($agentEmail) {
            return $mail->hasTo($agentEmail) &&
                   ! empty($mail->magicLoginUrl) &&
                   str_contains($mail->magicLoginUrl, '/agent/magic-login/');
        });
    }

    public function test_acceptance_email_on_agent_verification_includes_magic_login_url(): void
    {
        Mail::fake();

        $pendingAgent = Agent::create([
            'member_code' => 'PEND_'.uniqid(),
            'agent_id' => 'PEND_'.uniqid(),
            'name' => 'Pending Agent Verification',
            'email' => 'pending_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
            'phone' => '9123456789',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'status' => Agent::STATUS_PENDING,
            'joining_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($this->superAdmin)->post(
            route('admin.agents.accept', $pendingAgent)
        );

        $response->assertRedirect();
        $this->assertEquals(Agent::STATUS_ACTIVE, $pendingAgent->fresh()->status);

        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $mail) use ($pendingAgent) {
            return $mail->hasTo($pendingAgent->email) &&
                   ! empty($mail->magicLoginUrl) &&
                   str_contains($mail->magicLoginUrl, '/agent/magic-login/');
        });
    }

    public function test_agent_magic_login_switches_session_if_already_logged_in_as_admin(): void
    {
        $this->actingAs($this->superAdmin);
        $this->assertEquals(Auth::id(), $this->superAdmin->id);

        $link = $this->agent->generateLoginLink(7);

        $response = $this->get($link);

        $response->assertRedirect(route('agent.dashboard'));
        $this->assertEquals(Auth::id(), $this->agentUser->id);
    }

    public function test_agent_login_link_email_renders_minimal_ui_successfully(): void
    {
        $link = $this->agent->generateLoginLink(7);
        $mailable = new AgentLoginLinkMail(
            agent: $this->agent,
            loginLink: $link,
            expiresAt: now()->addDays(7)
        );

        $html = $mailable->render();

        $this->assertStringContainsString('DIRECT ACCESS', $html);
        $this->assertStringContainsString('Sign in to your Agent Portal.', $html);
        $this->assertStringContainsString($this->agent->name, $html);
        $this->assertStringContainsString($this->agent->email, $html);
        $this->assertStringContainsString('Sign in to Agent Portal', $html);
        $this->assertStringContainsString('Security guidelines', $html);
    }
}
