<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminLoginRestrictionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected User $branchAdmin;

    protected User $staffUser;

    protected Staff $staff;

    protected User $agentUser;

    protected Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Super Admin
        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Administrator']);
        $this->superAdmin = User::firstOrCreate(
            ['email' => 'super_test_'.uniqid().'@example.com'],
            [
                'name' => 'Root Super Admin',
                'password' => Hash::make('SuperSecretPass123!'),
                'email_verified_at' => now(),
            ]
        );
        if (! $this->superAdmin->hasRole('super_admin')) {
            $this->superAdmin->roles()->attach($superAdminRole->id);
        }

        // 2. Branch
        $branchCode = 'BR-RESTR-'.strtoupper(substr(uniqid(), -4));
        $this->branch = Branch::create([
            'name' => 'Kochi Central Branch',
            'code' => $branchCode,
            'email' => 'kochi_'.uniqid().'@example.com',
            'password' => Hash::make('BranchPass123!'),
            'is_active' => true,
        ]);

        // 3. Branch Admin
        $branchAdminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $this->branchAdmin = User::create([
            'name' => 'Kochi Branch Admin',
            'email' => 'kochi_admin_'.uniqid().'@example.com',
            'password' => Hash::make('BranchAdminPass123!'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->branchAdmin->roles()->attach($branchAdminRole->id);

        // 4. Branch Staff
        $staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff Member']);
        $this->staffUser = User::create([
            'name' => 'Kochi Branch Staff',
            'email' => 'kochi_staff_'.uniqid().'@example.com',
            'password' => Hash::make('StaffPass123!'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->staffUser->roles()->attach($staffRole->id);

        $this->staff = Staff::create([
            'user_id' => $this->staffUser->id,
            'branch_id' => $this->branch->id,
            'name' => $this->staffUser->name,
            'email' => $this->staffUser->email,
            'staff_code' => 'STF-'.strtoupper(substr(uniqid(), -4)),
            'employee_id' => 'EMP-'.strtoupper(substr(uniqid(), -4)),
            'phone' => '+91 9800011122',
            'status' => 'active',
            'joining_date' => now()->toDateString(),
        ]);

        // 5. Agent
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Field Agent']);
        $this->agentUser = User::create([
            'name' => 'Kochi Field Agent',
            'email' => 'kochi_agent_'.uniqid().'@example.com',
            'password' => Hash::make('AgentPass123!'),
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $careerLevel = CareerLevel::first() ?? CareerLevel::create([
            'level_name' => 'Level 1',
            'level_order' => 1,
            'commission_rate' => 5.0,
        ]);

        $this->agent = Agent::create([
            'user_id' => $this->agentUser->id,
            'branch_id' => $this->branch->id,
            'name' => $this->agentUser->name,
            'email' => $this->agentUser->email,
            'agent_id' => 'AGT-'.strtoupper(substr(uniqid(), -4)),
            'member_code' => 'MBR-'.strtoupper(substr(uniqid(), -4)),
            'phone' => '+91 9877766655',
            'status' => 'active',
            'rank_id' => $careerLevel->id,
            'joining_date' => now()->toDateString(),
        ]);
    }

    public function test_superadmin_can_log_in_via_superadmin_portal_using_email(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->superAdmin->email,
            'password' => 'SuperSecretPass123!',
        ]);

        $response->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($this->superAdmin);
    }

    public function test_superadmin_can_log_in_using_admin_and_superadmin_username_shortcuts(): void
    {
        $responseAdmin = $this->post(route('superadmin.login.post'), [
            'login' => 'admin',
            'password' => 'SuperSecretPass123!',
        ]);
        $responseAdmin->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($this->superAdmin);

        $this->post(route('logout'));

        $responseSuper = $this->post(route('superadmin.login.post'), [
            'login' => 'superadmin',
            'password' => 'SuperSecretPass123!',
        ]);
        $responseSuper->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($this->superAdmin);
    }

    public function test_branch_admin_cannot_log_in_via_superadmin_portal_using_email(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->branchAdmin->email,
            'password' => 'BranchAdminPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        // Error message should direct them to branch login portal
        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Branch Admin accounts cannot log in through the Super Admin portal', $errors[0]);
        $this->assertStringContainsString($this->branch->login_url, $errors[0]);

        // Audit log records rejected attempt
        $log = AuditLog::where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString($this->branchAdmin->email, $log->description);
    }

    public function test_branch_admin_cannot_log_in_via_superadmin_portal_using_branch_code(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->branch->code,
            'password' => 'BranchPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Branch logins are not supported on the Super Admin portal', $errors[0]);
        $this->assertStringContainsString($this->branch->name, $errors[0]);
        $this->assertStringContainsString($this->branch->login_url, $errors[0]);
    }

    public function test_branch_admin_shortcut_is_rejected_on_superadmin_portal(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => 'branchadmin',
            'password' => 'AnyPassword123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Branch Admin accounts cannot log in through the Super Admin portal', $errors[0]);
    }

    public function test_branch_staff_cannot_log_in_via_superadmin_portal_using_email(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->staffUser->email,
            'password' => 'StaffPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Branch staff accounts cannot log in through the Super Admin portal', $errors[0]);
        $this->assertStringContainsString($this->branch->login_url, $errors[0]);
    }

    public function test_branch_staff_cannot_log_in_via_superadmin_portal_using_staff_code(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->staff->staff_code,
            'password' => 'StaffPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Branch staff accounts cannot log in through the Super Admin portal', $errors[0]);
        $this->assertStringContainsString($this->branch->login_url, $errors[0]);
    }

    public function test_agent_cannot_log_in_via_superadmin_portal_using_email(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->agentUser->email,
            'password' => 'AgentPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Agent accounts cannot log in through the Super Admin portal', $errors[0]);
        $this->assertStringContainsString(route('agent.login'), $errors[0]);
    }

    public function test_agent_cannot_log_in_via_superadmin_portal_using_agent_id(): void
    {
        $response = $this->post(route('superadmin.login.post'), [
            'login' => $this->agent->agent_id,
            'password' => 'AgentPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();

        $errors = session('errors')->get('login');
        $this->assertStringContainsString('Agent accounts cannot log in through the Super Admin portal', $errors[0]);
        $this->assertStringContainsString(route('agent.login'), $errors[0]);
    }

    public function test_superadmin_login_page_renders_with_super_admin_portal_branding(): void
    {
        $response = $this->get(route('superadmin.login'));

        $response->assertOk();
        $response->assertSee('Super Admin Portal');
        $response->assertSee('Super Admin Sign In');
        $response->assertSee('Super Admin Email or Username');
        $response->assertSee('Looking for Branch Login?');
    }
}
