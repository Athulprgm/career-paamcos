<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\PigmiAgentSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuperAdminAgentPasswordViewTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin;

    protected User $staffUser;

    protected Branch $branch;

    protected AgentRank $rank;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin', 'status' => 'active']);
        $staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);
        Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::create([
            'name' => 'Password Audit Branch '.uniqid(),
            'code' => 'PAB_'.rand(1000, 9999),
            'is_active' => true,
        ]);

        $this->rank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Associate '.uniqid(),
            'code' => 'ASSOC_'.uniqid(),
            'level' => 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $this->superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first()
            ?? User::create([
                'name' => 'Super Admin Test',
                'email' => 'sa_pwd_'.uniqid().'@example.com',
                'password' => Hash::make('SuperSecret123!'),
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $this->branchAdmin = User::create([
            'name' => 'Branch Admin Test',
            'email' => 'ba_pwd_'.uniqid().'@example.com',
            'password' => Hash::make('BranchSecret123!'),
            'branch_id' => $this->branch->id,
        ]);
        $this->branchAdmin->roles()->attach($adminRole->id);

        $this->staffUser = User::create([
            'name' => 'Staff Test',
            'email' => 'staff_pwd_'.uniqid().'@example.com',
            'password' => Hash::make('StaffSecret123!'),
            'branch_id' => $this->branch->id,
        ]);
        $this->staffUser->roles()->attach($staffRole->id);
    }

    /**
     * Helper to create a test agent with an optional stored viewable password.
     */
    protected function createAgentWithUser(?string $plainPassword = null, bool $pigmiOnly = false): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $code = 'AGT_PV_'.rand(10000, 99999);
        $email = 'agent_pv_'.uniqid().'@example.com';
        $effectivePassword = $plainPassword ?? 'LegacyPass@123';

        $user = User::create([
            'name' => 'Agent '.$code,
            'email' => $email,
            'password' => Hash::make($effectivePassword),
            'branch_id' => $this->branch->id,
        ]);
        $user->roles()->attach($agentRole->id);

        $agent = Agent::create([
            'user_id' => $user->id,
            'agent_id' => $code,
            'member_code' => $code,
            'name' => 'Agent '.$code,
            'email' => $email,
            'password' => Hash::make($effectivePassword),
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        if ($plainPassword !== null) {
            $agent->saveViewablePassword($plainPassword);
        }

        if ($pigmiOnly) {
            PigmiAgentSetting::create([
                'agent_id' => $agent->id,
                'is_pigmi_enabled' => true,
                'is_pigmi_only' => true,
            ]);
        }

        return $agent;
    }

    public function test_guest_is_redirected_from_agent_passwords_endpoints(): void
    {
        $agent = $this->createAgentWithUser('AgentPass@123');

        $this->get(route('superadmin.agent-passwords.index'))
            ->assertRedirect(route('superadmin.login'));

        $this->post(route('superadmin.agent-passwords.reveal', $agent))
            ->assertRedirect(route('superadmin.login'));

        $this->post(route('superadmin.agent-passwords.reveal-all'))
            ->assertRedirect(route('superadmin.login'));

        $this->post(route('superadmin.agent-passwords.reset', $agent))
            ->assertRedirect(route('superadmin.login'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonSuperAdminRolesProvider(): array
    {
        return [
            'branch admin' => ['branch_admin'],
            'staff' => ['staff'],
            'agent' => ['agent'],
        ];
    }

    #[DataProvider('nonSuperAdminRolesProvider')]
    public function test_non_super_admin_cannot_access_or_reveal_agent_passwords(string $roleKey): void
    {
        $targetAgent = $this->createAgentWithUser('SecretAgent#2026');

        $actor = match ($roleKey) {
            'branch_admin' => $this->branchAdmin,
            'staff' => $this->staffUser,
            'agent' => $this->createAgentWithUser('OwnPass@123')->user,
        };

        $this->actingAs($actor)
            ->get(route('superadmin.agent-passwords.index'))
            ->assertForbidden();

        $this->actingAs($actor)
            ->postJson(route('superadmin.agent-passwords.reveal', $targetAgent))
            ->assertForbidden();

        $this->actingAs($actor)
            ->postJson(route('superadmin.agent-passwords.reveal-all'), ['agent_ids' => [$targetAgent->id]])
            ->assertForbidden();

        $this->actingAs($actor)
            ->postJson(route('superadmin.agent-passwords.reset', $targetAgent), ['password' => 'HackPass@123'])
            ->assertForbidden();
    }

    public function test_branch_admin_cannot_see_password_reveal_controls_on_agent_views(): void
    {
        $agent = $this->createAgentWithUser('BranchAgent#123');

        $showResponse = $this->actingAs($this->branchAdmin)->get(route('admin.agents.show', $agent));
        $showResponse->assertOk();
        $showResponse->assertDontSee('Agent Password (Super Admin)');
        $showResponse->assertDontSee(route('superadmin.agent-passwords.reveal', $agent), false);

        $indexResponse = $this->actingAs($this->branchAdmin)->get(route('admin.agents.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee(route('superadmin.agent-passwords.index'), false);
    }

    public function test_super_admin_can_view_all_agents_passwords_directory_and_filters(): void
    {
        $normalAgent = $this->createAgentWithUser('NormalPass@2026', false);
        $pigmiAgent = $this->createAgentWithUser('PigmiPass@2026', true);
        $legacyAgent = $this->createAgentWithUser(null, false);

        // Ensure Super Admin's own Deputy Director agent profile is NOT listed
        $ddAgent = $this->superAdmin->ensureSuperAdminAgentProfile();
        $this->assertNotNull($ddAgent);

        $response = $this->actingAs($this->superAdmin)->get(route('superadmin.agent-passwords.index'));
        $response->assertOk();
        $response->assertSee($normalAgent->name);
        $response->assertSee($pigmiAgent->name);
        $response->assertSee($legacyAgent->name);
        $response->assertSee('Not captured yet');
        $response->assertDontSee($ddAgent->agent_id);

        // Plaintext passwords must NOT be leaked in initial HTML response
        $response->assertDontSee('NormalPass@2026');
        $response->assertDontSee('PigmiPass@2026');

        // Filter by Pigmi Only
        $pigmiOnlyRes = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-passwords.index', ['type' => 'pigmi_only']));
        $pigmiOnlyRes->assertOk();
        $pigmiOnlyRes->assertSee($pigmiAgent->name);
        $pigmiOnlyRes->assertDontSee($normalAgent->name);

        // Filter by password_status=missing
        $missingRes = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-passwords.index', ['password_status' => 'missing']));
        $missingRes->assertOk();
        $missingRes->assertSee($legacyAgent->name);
        $missingRes->assertDontSee($normalAgent->name);
    }

    public function test_super_admin_cannot_reveal_or_reset_super_admin_dd_agent_profile(): void
    {
        $ddAgent = $this->superAdmin->ensureSuperAdminAgentProfile();
        $this->assertNotNull($ddAgent);

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reveal', $ddAgent))
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reset', $ddAgent), ['password' => 'Attempt123'])
            ->assertForbidden();
    }

    public function test_super_admin_can_reveal_single_and_bulk_agent_passwords_with_audit_logs(): void
    {
        $agent1 = $this->createAgentWithUser('AlphaPwd#901');
        $agent2 = $this->createAgentWithUser('BetaPwd#902', true);

        // Verify stored raw column is encrypted (not plaintext)
        $rawEncrypted = DB::table('agents')->where('id', $agent1->id)->value('encrypted_password');
        $this->assertNotNull($rawEncrypted);
        $this->assertNotSame('AlphaPwd#901', $rawEncrypted);

        // Single reveal
        $singleRes = $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reveal', $agent1));

        $singleRes->assertOk()->assertJson([
            'success' => true,
            'agent_id' => $agent1->id,
            'has_password' => true,
            'password' => 'AlphaPwd#901',
        ]);

        $this->assertTrue(
            AuditLog::where('event', 'agent_password_viewed')
                ->where('auditable_id', $agent1->id)
                ->exists()
        );

        // Audit log must never contain plaintext password
        $auditRow = AuditLog::where('event', 'agent_password_viewed')
            ->where('auditable_id', $agent1->id)
            ->latest('id')
            ->first();
        $this->assertStringNotContainsString('AlphaPwd#901', (string) $auditRow->description);

        // Bulk reveal
        $bulkRes = $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reveal-all'), [
                'agent_ids' => [$agent1->id, $agent2->id],
            ]);

        $bulkRes->assertOk()->assertJson([
            'success' => true,
            'revealed_count' => 2,
            'passwords' => [
                (string) $agent1->id => [
                    'has_password' => true,
                    'password' => 'AlphaPwd#901',
                ],
                (string) $agent2->id => [
                    'has_password' => true,
                    'password' => 'BetaPwd#902',
                ],
            ],
        ]);

        $this->assertTrue(
            AuditLog::where('event', 'agent_passwords_bulk_viewed')->exists()
        );
    }

    public function test_encrypted_password_is_hidden_from_model_serialization_and_api_responses(): void
    {
        $agent = $this->createAgentWithUser('HiddenSecret#88');
        $array = $agent->toArray();
        $json = $agent->toJson();

        $this->assertArrayNotHasKey('encrypted_password', $array);
        $this->assertArrayNotHasKey('password', $array);
        $this->assertStringNotContainsString('HiddenSecret#88', $json);

        Sanctum::actingAs($agent->user);
        $apiRes = $this->getJson('/api/v1/agent/profile');
        $apiRes->assertOk();
        $this->assertStringNotContainsString('HiddenSecret#88', $apiRes->getContent());
        $this->assertStringNotContainsString('encrypted_password', $apiRes->getContent());
    }

    public function test_creating_and_updating_agent_via_admin_stores_and_preserves_encrypted_password(): void
    {
        Mail::fake();
        $email = 'admin_create_pwd_'.uniqid().'@example.com';

        $this->actingAs($this->superAdmin)->post(route('admin.agents.store'), [
            'name' => 'Created Via Admin',
            'agent_id' => 'AGT_ADM_'.rand(1000, 9999),
            'email' => $email,
            'phone' => '9876501234',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'password' => 'InitialPass@55',
            'send_welcome_email' => '0',
        ])->assertRedirect(route('admin.agents.index'));

        $agent = Agent::where('email', $email)->firstOrFail();
        $this->assertSame('InitialPass@55', $agent->getViewablePassword());

        // Updating without password preserves both hash and encrypted_password
        $this->actingAs($this->superAdmin)->put(route('admin.agents.update', $agent), [
            'name' => 'Updated Name Only',
            'agent_id' => $agent->agent_id,
            'email' => $agent->email,
            'phone' => '9876501235',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'password' => '',
        ])->assertRedirect(route('admin.agents.index'));

        $agent->refresh();
        $this->assertSame('InitialPass@55', $agent->getViewablePassword());
        $this->assertTrue(Hash::check('InitialPass@55', $agent->user->password));

        // Updating with new password updates encrypted_password
        $this->actingAs($this->superAdmin)->put(route('admin.agents.update', $agent), [
            'name' => 'Updated With Password',
            'agent_id' => $agent->agent_id,
            'email' => $agent->email,
            'phone' => '9876501235',
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'password' => 'UpdatedPass@99',
        ])->assertRedirect(route('admin.agents.index'));

        $agent->refresh();
        $this->assertSame('UpdatedPass@99', $agent->getViewablePassword());
        $this->assertTrue(Hash::check('UpdatedPass@99', $agent->user->password));
    }

    public function test_downline_recruit_and_pigmi_collection_agent_creation_store_encrypted_password(): void
    {
        Mail::fake();

        // 1. Web downline recruitment
        $sponsor = $this->createAgentWithUser('SponsorPass@11');
        $recruitEmail = 'web_recruit_'.uniqid().'@example.com';

        $this->actingAs($sponsor->user)->post(route('agent.agents.store'), [
            'name' => 'Web Recruit Agent',
            'email' => $recruitEmail,
            'phone' => '9811122233',
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'password' => 'WebRecruit@77',
            'send_welcome_email' => '0',
        ])->assertRedirect(route('agent.agents.index'));

        $webRecruit = Agent::where('email', $recruitEmail)->firstOrFail();
        $this->assertSame('WebRecruit@77', $webRecruit->getViewablePassword());

        // 2. API downline recruitment
        $apiEmail = 'api_recruit_'.uniqid().'@example.com';
        Sanctum::actingAs($sponsor->user);
        $this->postJson('/api/v1/agent/downlines', [
            'name' => 'API Recruit Agent',
            'email' => $apiEmail,
            'phone' => '9811122244',
            'rank_id' => $this->rank->id,
            'password' => 'ApiRecruit@88',
        ])->assertCreated();

        $apiRecruit = Agent::where('email', $apiEmail)->firstOrFail();
        $this->assertSame('ApiRecruit@88', $apiRecruit->getViewablePassword());

        // 3. Dedicated Pigmi collection agent creation + update
        $pigmiEmail = 'pigmi_create_'.uniqid().'@example.com';
        $this->actingAs($this->superAdmin)->post(route('admin.pigmi.agents.create-collection-agent.store'), [
            'name' => 'Pigmi Dedicated',
            'email' => $pigmiEmail,
            'phone' => '9811122255',
            'password' => 'PigmiPass@44',
            'send_welcome_email' => '0',
        ])->assertRedirect(route('admin.pigmi.agents'));

        $pigmiAgent = Agent::where('email', $pigmiEmail)->firstOrFail();
        $this->assertSame('PigmiPass@44', $pigmiAgent->getViewablePassword());

        $this->actingAs($this->superAdmin)->put(route('admin.pigmi.agents.update', $pigmiAgent), [
            'name' => 'Pigmi Dedicated Updated',
            'email' => $pigmiEmail,
            'phone' => '9811122255',
            'status' => Agent::STATUS_ACTIVE,
            'password' => 'PigmiNew@66',
        ])->assertRedirect(route('admin.pigmi.agents.show', $pigmiAgent));

        $this->assertSame('PigmiNew@66', $pigmiAgent->fresh()->getViewablePassword());
    }

    public function test_agent_api_password_change_updates_encrypted_password(): void
    {
        $agent = $this->createAgentWithUser('StartPass@123');

        Sanctum::actingAs($agent->user);
        $this->postJson('/api/v1/agent/profile/password', [
            'current_password' => 'StartPass@123',
            'new_password' => 'MobileChanged@456',
            'new_password_confirmation' => 'MobileChanged@456',
        ])->assertOk();

        $this->assertSame('MobileChanged@456', $agent->fresh()->getViewablePassword());
    }

    public function test_forgot_password_reset_updates_encrypted_password(): void
    {
        $agent = $this->createAgentWithUser('StartPass@123');

        $token = Password::broker()->createToken($agent->user);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $agent->email,
            'password' => 'ResetViaLink@789',
            'password_confirmation' => 'ResetViaLink@789',
        ])->assertRedirect(route('login'));

        $this->assertSame('ResetViaLink@789', $agent->fresh()->getViewablePassword());
    }

    public function test_legacy_agent_without_encrypted_password_captures_password_on_login(): void
    {
        // Legacy agent created before encrypted_password tracking
        $legacyAgent = $this->createAgentWithUser(null, false);
        $this->assertNull($legacyAgent->getViewablePassword());

        // Logs in via Common Agent Portal
        $this->post(route('agent.login.post'), [
            'login' => $legacyAgent->agent_id,
            'password' => 'LegacyPass@123',
        ])->assertRedirect(route('agent.dashboard'));

        $this->assertSame('LegacyPass@123', $legacyAgent->fresh()->getViewablePassword());

        // Another legacy agent logs in via Mobile API
        $legacyApiAgent = $this->createAgentWithUser(null, false);
        $this->assertNull($legacyApiAgent->getViewablePassword());

        $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => $legacyApiAgent->email,
            'password' => 'LegacyPass@123',
        ])->assertOk();

        $this->assertSame('LegacyPass@123', $legacyApiAgent->fresh()->getViewablePassword());
    }

    public function test_super_admin_can_reset_agent_password_from_password_directory_and_email_agent(): void
    {
        Mail::fake();
        $legacyAgent = $this->createAgentWithUser(null, false);
        $this->assertNull($legacyAgent->getViewablePassword());

        $response = $this->actingAs($this->superAdmin)->post(
            route('superadmin.agent-passwords.reset', $legacyAgent),
            [
                'password' => 'SuperReset@2026',
                'send_welcome_email' => '1',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $legacyAgent->refresh();
        $this->assertSame('SuperReset@2026', $legacyAgent->getViewablePassword());
        $this->assertTrue(Hash::check('SuperReset@2026', $legacyAgent->password));
        $this->assertTrue(Hash::check('SuperReset@2026', $legacyAgent->user->password));

        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $mail) use ($legacyAgent): bool {
            return $mail->hasTo($legacyAgent->email)
                && $mail->rawPassword === 'SuperReset@2026';
        });

        // Verify agent can actually log in with the new password
        $this->post(route('superadmin.logout'));
        $this->post(route('agent.login.post'), [
            'login' => $legacyAgent->email,
            'password' => 'SuperReset@2026',
        ])->assertRedirect(route('agent.dashboard'));
    }

    public function test_super_admin_sees_password_controls_on_agent_show_edit_index_and_pigmi_show(): void
    {
        $normalAgent = $this->createAgentWithUser('ShowPass@111', false);
        $pigmiAgent = $this->createAgentWithUser('PigmiShow@222', true);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.show', $normalAgent))
            ->assertOk()
            ->assertSee('Agent Password (Super Admin)')
            ->assertSee(route('superadmin.agent-passwords.reveal', $normalAgent), false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.edit', $normalAgent))
            ->assertOk()
            ->assertSee('Agent Password (Super Admin)')
            ->assertSee(route('superadmin.agent-passwords.reveal', $normalAgent), false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.agents.index'))
            ->assertOk()
            ->assertSee('Agent Passwords')
            ->assertSee(route('superadmin.agent-passwords.index'), false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.agents.show', $pigmiAgent))
            ->assertOk()
            ->assertSee('Agent Password (Super Admin)')
            ->assertSee(route('superadmin.agent-passwords.reveal', $pigmiAgent), false);
    }
}
