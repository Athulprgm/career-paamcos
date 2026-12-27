<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessControlRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'Access Branch', 'code' => 'ACC'.Str::upper(Str::random(5)), 'is_active' => true]);
    }

    public function test_api_login_never_returns_another_agents_account(): void
    {
        $victim = $this->createAgent($this->createUser('agent'), ['phone' => '9812345678']);
        $attackerUser = $this->createUser('agent', '9812345678@example.com', 'attacker-pass');
        $attacker = $this->createAgent($attackerUser, ['phone' => '9800000001']);

        $response = $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => '9812345678@example.com',
            'password' => 'attacker-pass',
        ])->assertOk();

        $this->assertSame($attacker->agent_id, $response->json('agent.agent_id'));
        $this->assertNotSame($victim->agent_id, $response->json('agent.agent_id'));
    }

    public function test_only_a_super_admin_can_assign_the_reserved_super_admin_email(): void
    {
        User::where('email', 'superadmin@multicred.com')->update(['email' => 'moved-'.uniqid().'@example.com']);
        $this->actingAs($this->createUser('admin'));

        $this->expectException(ValidationException::class);

        $this->createUser('agent', 'superadmin@multicred.com');
    }

    public function test_branch_admin_cannot_activate_a_pending_recruit(): void
    {
        $recruit = $this->createAgent($this->createUser('agent'), ['status' => 'pending']);
        $branchAdmin = $this->createUser('admin');

        $this->actingAs($branchAdmin)
            ->post(route('admin.agents.toggle-status', $recruit))
            ->assertForbidden();

        $this->assertSame('pending', $recruit->fresh()->status);
    }

    private function createUser(string $role, ?string $email = null, string $password = 'password'): User
    {
        $user = User::create([
            'name' => 'Access '.$role,
            'email' => $email ?? $role.'_'.uniqid().'@example.com',
            'password' => bcrypt($password),
            'branch_id' => $this->branch->id,
        ]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => ucfirst($role), 'status' => 'active'])->id);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createAgent(User $user, array $attributes = []): Agent
    {
        $code = 'ACC'.Str::upper(Str::random(8));

        return Agent::create(array_merge([
            'user_id' => $user->id,
            'agent_id' => $code,
            'member_code' => $code,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '97'.random_int(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'rank_id' => AgentRank::first()?->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ], $attributes));
    }
}
