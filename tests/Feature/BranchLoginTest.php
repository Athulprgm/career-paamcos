<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BranchLoginTest extends TestCase
{
    use DatabaseTransactions;

    protected ?User $superAdmin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first();
        if (! $this->superAdmin) {
            $this->superAdmin = User::factory()->create([
                'email' => 'branch_login_sa_'.uniqid().'@multicred.test',
                'password' => Hash::make('password'),
            ]);
            $this->superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        }
    }

    public function test_branch_model_has_login_url_accessor(): void
    {
        $branch = Branch::create([
            'name' => 'Kochi Coastal Branch',
            'code' => 'KC-'.strtoupper(substr(uniqid(), -4)),
            'email' => 'kochi@multicred.test',
            'is_active' => true,
        ]);

        $expectedUrl = route('branch.login', ['code' => $branch->code]);
        $this->assertEquals($expectedUrl, $branch->login_url);
    }

    public function test_visiting_branch_direct_url_redirects_to_branch_login(): void
    {
        $code = 'DIR-'.strtoupper(substr(uniqid(), -4));
        $branch = Branch::create([
            'name' => 'Direct Route Branch',
            'code' => $code,
            'is_active' => true,
        ]);

        $response = $this->get(route('branch.direct', ['code' => $code]));

        $response->assertRedirect(route('branch.login', ['code' => $code]));
    }

    public function test_visiting_nonexistent_branch_login_returns_404(): void
    {
        $response = $this->get(route('branch.login', ['code' => 'NON-EXISTENT-XYZ-999']));

        $response->assertNotFound();
    }

    public function test_branch_login_page_renders_separate_design_with_branch_name_and_details(): void
    {
        $code = 'DSG-'.strtoupper(substr(uniqid(), -4));
        $branch = Branch::create([
            'name' => 'Special Design Testing Branch',
            'code' => $code,
            'address' => '456 Heritage Square, Palakkad',
            'phone' => '+91 9123456789',
            'email' => 'design_branch@multicred.test',
            'is_active' => true,
        ]);

        $response = $this->get(route('branch.login', ['code' => $code]));

        $response->assertOk();
        $response->assertViewIs('branch.auth.login');

        // Check Branch Name and Code are rendered prominently
        $response->assertSee('Special Design Testing Branch');
        $response->assertSee($code);
        $response->assertSee('Branch Sign In');
        $response->assertSee('Sign In to Special Design Testing Branch');
        $response->assertSee('action="'.route('branch.login.post', ['code' => $code]).'"', false);
    }

    public function test_branch_admin_can_log_in_via_dedicated_branch_login_page_using_email(): void
    {
        $code = 'LOG-'.strtoupper(substr(uniqid(), -4));
        $email = 'admin_'.strtolower(substr(uniqid(), -5)).'@multicred.test';

        $branch = Branch::create([
            'name' => 'Login Auth Branch',
            'code' => $code,
            'email' => $email,
            'password' => Hash::make('BranchPassword123!'),
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $admin = User::create([
            'name' => 'Portal Branch Admin',
            'email' => $email,
            'password' => Hash::make('BranchPassword123!'),
            'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);
        $admin->roles()->attach($adminRole->id);

        $response = $this->post(route('branch.login.post', ['code' => $code]), [
            'login' => $email,
            'password' => 'BranchPassword123!',
        ]);

        $response->assertRedirect(route('branch-admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        // Verify audit log has recorded the portal login
        $log = AuditLog::where('event', 'login')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals($admin->id, $log->user_id);
        $this->assertStringContainsString($code, $log->description);
    }

    public function test_branch_admin_can_log_in_via_dedicated_branch_login_page_using_branch_code(): void
    {
        $code = 'CODE-'.strtoupper(substr(uniqid(), -4));
        $email = 'code_'.strtolower(substr(uniqid(), -5)).'@multicred.test';

        $branch = Branch::create([
            'name' => 'Code Access Branch',
            'code' => $code,
            'email' => $email,
            'password' => Hash::make('BranchPassword123!'),
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $admin = User::create([
            'name' => 'Code Portal Admin',
            'email' => $email,
            'password' => Hash::make('BranchPassword123!'),
            'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);
        $admin->roles()->attach($adminRole->id);

        // Sign in providing the branch code as login
        $response = $this->post(route('branch.login.post', ['code' => $code]), [
            'login' => $code,
            'password' => 'BranchPassword123!',
        ]);

        $response->assertRedirect(route('branch-admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_user_from_different_branch_cannot_log_in_to_this_branch_portal(): void
    {
        $codeA = 'BRA-'.strtoupper(substr(uniqid(), -4));
        $branchA = Branch::create([
            'name' => 'Branch Alpha',
            'code' => $codeA,
            'email' => 'branch_a@multicred.test',
            'password' => Hash::make('AlphaPass123!'),
            'is_active' => true,
        ]);

        $codeB = 'BRB-'.strtoupper(substr(uniqid(), -4));
        $branchB = Branch::create([
            'name' => 'Branch Beta',
            'code' => $codeB,
            'email' => 'branch_b@multicred.test',
            'password' => Hash::make('BetaPass123!'),
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $adminB = User::create([
            'name' => 'Branch B Admin',
            'email' => 'admin_b@multicred.test',
            'password' => Hash::make('BetaPass123!'),
            'branch_id' => $branchB->id,
            'email_verified_at' => now(),
        ]);
        $adminB->roles()->attach($adminRole->id);

        // Admin of Branch B tries to log into Branch A's dedicated login portal
        $response = $this->post(route('branch.login.post', ['code' => $codeA]), [
            'login' => 'admin_b@multicred.test',
            'password' => 'BetaPass123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();
    }

    public function test_superadmin_can_log_in_via_any_branch_login_portal(): void
    {
        $code = 'SP-'.strtoupper(substr(uniqid(), -4));
        $branch = Branch::create([
            'name' => 'Super Access Branch',
            'code' => $code,
            'is_active' => true,
        ]);

        $this->superAdmin->update([
            'password' => Hash::make('SuperAdminPass123!'),
        ]);

        $response = $this->post(route('branch.login.post', ['code' => $code]), [
            'login' => $this->superAdmin->email,
            'password' => 'SuperAdminPass123!',
        ]);

        $response->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($this->superAdmin);
    }

    public function test_inactive_branch_blocks_login_with_clear_message(): void
    {
        $code = 'INACT-'.strtoupper(substr(uniqid(), -4));
        $email = 'inactive@multicred.test';

        $branch = Branch::create([
            'name' => 'Deactivated Branch',
            'code' => $code,
            'email' => $email,
            'password' => Hash::make('InactiveSecret123!'),
            'is_active' => false,
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $admin = User::create([
            'name' => 'Inactive Branch Admin',
            'email' => $email,
            'password' => Hash::make('InactiveSecret123!'),
            'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);
        $admin->roles()->attach($adminRole->id);

        $response = $this->post(route('branch.login.post', ['code' => $code]), [
            'login' => $email,
            'password' => 'InactiveSecret123!',
        ]);

        $response->assertSessionHasErrors(['login']);
        $this->assertGuest();
    }

    public function test_superadmin_creating_branch_provides_branch_login_link_and_sends_email(): void
    {
        Mail::fake();

        $code = 'BR-NEW-'.strtoupper(substr(uniqid(), -4));
        $email = 'new_branch_'.strtolower(substr(uniqid(), -4)).'@example.com';

        $response = $this->actingAs($this->superAdmin)->post(route('superadmin.branches.store'), [
            'name' => 'New Regional Hub',
            'code' => $code,
            'email' => $email,
            'phone' => '+91 9888877777',
            'address' => '789 Commercial Boulevard',
            'password' => 'InitialPass123!',
            'is_active' => '1',
            'send_welcome_email' => '1',
        ]);

        $response->assertRedirect(route('superadmin.branches.index'));
        $response->assertSessionHas('created_branch');

        $createdBranchData = session('created_branch');
        $this->assertEquals($code, $createdBranchData['code']);
        $this->assertEquals(route('branch.login', ['code' => $code]), $createdBranchData['login_url']);
        $this->assertArrayNotHasKey('raw_password', $createdBranchData);

        // Verify welcome email received the dedicated branch login link
        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $mail) use ($code) {
            return $mail->loginUrl === route('branch.login', ['code' => $code])
                && $mail->identifier === $code;
        });
    }

    public function test_branches_index_and_edit_pages_display_branch_login_link(): void
    {
        $code = 'DSP-'.strtoupper(substr(uniqid(), -4));
        $branch = Branch::create([
            'name' => 'Display Test Branch',
            'code' => $code,
            'is_active' => true,
        ]);

        $expectedUrl = route('branch.login', ['code' => $code]);

        // Check index page displays the portal link
        $indexResponse = $this->actingAs($this->superAdmin)->get(route('superadmin.branches.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee($expectedUrl);
        $indexResponse->assertSee('Login Portal');

        // Check edit page displays the portal link
        $editResponse = $this->actingAs($this->superAdmin)->get(route('superadmin.branches.edit', $branch));
        $editResponse->assertOk();
        $editResponse->assertSee($expectedUrl);
        $editResponse->assertSee('Branch Login Portal');
        $editResponse->assertSee('Open Branch Login Portal');
    }
}
