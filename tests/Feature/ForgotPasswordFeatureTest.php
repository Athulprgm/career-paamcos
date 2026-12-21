<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ForgotPasswordFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);

        $this->superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first()
            ?? User::factory()->create([
                'email' => 'superadmin_pwd_'.uniqid().'@example.com',
                'password' => Hash::make('password123'),
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_PWD_'.uniqid()],
            [
                'name' => 'Northern Hub Branch',
                'email' => 'northern.pwd@example.com',
                'phone' => '9876543210',
                'is_active' => true,
            ]
        );
    }

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $redirectResponse = $this->get('/forgot-password');
        $redirectResponse->assertRedirect(route('superadmin.password.request'));

        $response = $this->get('/superadmin/forgot-password');
        $response->assertStatus(200);
        $response->assertSee('Forgot Password?');
        $response->assertSee('Send Reset Link');
        $response->assertSee('Back to Login');
    }

    public function test_login_screen_contains_forgot_password_link(): void
    {
        $response = $this->get('/superadmin/login');
        $response->assertStatus(200);
        $response->assertSee(route('password.request'));
        $response->assertSee('Forgot password?');
    }

    public function test_authenticated_users_are_redirected_away_from_forgot_password(): void
    {
        $response = $this->actingAs($this->superAdmin)->get('/superadmin/forgot-password');
        $response->assertRedirect(route('superadmin.dashboard'));
    }

    public function test_reset_link_can_be_requested_with_valid_email(): void
    {
        Mail::fake();

        $testEmail = 'reset.user.'.uniqid().'@example.com';
        $user = User::factory()->create([
            'name' => 'Test Reset User',
            'email' => $testEmail,
            'password' => Hash::make('oldSecretPass123'),
        ]);

        $response = $this->post('/forgot-password', [
            'email' => $testEmail,
        ]);

        $response->assertSessionHas('status');
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($testEmail) {
            return $mail->hasTo($testEmail) &&
                   ! empty($mail->token) &&
                   str_contains($mail->resetUrl, $mail->token);
        });

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'password_reset_requested',
            'user_id' => $user->id,
        ]);
    }

    public function test_reset_link_can_be_requested_with_agent_code(): void
    {
        Mail::fake();

        $agentRank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Agent Rank Test',
            'code' => 'RANK_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);

        $agentUser = User::factory()->create([
            'name' => 'Agent Reset User',
            'email' => 'agent.reset.'.uniqid().'@example.com',
            'password' => Hash::make('oldPass123'),
        ]);

        $agentCode = 'AG'.rand(10000, 99999);
        Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $agentRank->id,
            'member_code' => $agentCode,
            'agent_id' => $agentCode,
            'name' => 'Agent Reset User',
            'email' => $agentUser->email,
            'phone' => '9876543211',
            'status' => 'active',
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('oldPass123'),
        ]);

        $response = $this->post('/superadmin/forgot-password', [
            'email' => $agentCode,
        ]);

        $response->assertSessionHas('status');
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($agentUser) {
            return $mail->hasTo($agentUser->email);
        });
    }

    public function test_reset_link_can_be_requested_with_staff_code(): void
    {
        Mail::fake();

        $position = StaffPosition::first() ?? StaffPosition::create([
            'name' => 'Position Test',
            'code' => 'POS_'.uniqid(),
            'is_active' => true,
        ]);

        $staffUser = User::factory()->create([
            'name' => 'Staff Reset User',
            'email' => 'staff.reset.'.uniqid().'@example.com',
            'password' => Hash::make('oldPass123'),
        ]);

        $staffCode = 'STF_'.uniqid();
        Staff::create([
            'user_id' => $staffUser->id,
            'branch_id' => $this->branch->id,
            'position_id' => $position->id,
            'staff_code' => $staffCode,
            'employee_id' => $staffCode,
            'name' => 'Staff Reset User',
            'email' => $staffUser->email,
            'phone' => '9876543212',
            'status' => 'active',
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('oldPass123'),
        ]);

        $response = $this->post('/forgot-password', [
            'email' => $staffCode,
        ]);

        $response->assertSessionHas('status');
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($staffUser) {
            return $mail->hasTo($staffUser->email);
        });
    }

    public function test_reset_link_request_with_unknown_identifier_does_not_leak_or_send_mail(): void
    {
        Mail::fake();

        $response = $this->post('/forgot-password', [
            'email' => 'nonexistent_account_'.uniqid().'@example.com',
        ]);

        $response->assertSessionHas('status');
        Mail::assertNothingSent();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'password_reset_requested_unknown',
        ]);
    }

    public function test_reset_password_screen_can_be_rendered_with_token(): void
    {
        $user = User::factory()->create([
            'email' => 'render.test.'.uniqid().'@example.com',
        ]);
        $token = Password::broker()->createToken($user);

        $response = $this->get("/reset-password/{$token}?email=".urlencode($user->email));
        $response->assertStatus(200);
        $response->assertSee('Reset Password');
        $response->assertSee('New Password');
        $response->assertSee('Confirm New Password');
        $response->assertSee($user->email);
    }

    public function test_password_can_be_reset_with_valid_token_and_confirmation(): void
    {
        $user = User::factory()->create([
            'name' => 'Reset Verified User',
            'email' => 'verified.reset.'.uniqid().'@example.com',
            'password' => Hash::make('oldPassword123'),
        ]);

        $rank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Rank Test',
            'code' => 'RNK_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);

        $syncCode = 'AG'.rand(10000, 99999);
        $agent = Agent::create([
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'member_code' => $syncCode,
            'agent_id' => $syncCode,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '9876543213',
            'status' => 'active',
            'joining_date' => now()->toDateString(),
            'password' => $user->password,
        ]);

        $token = Password::broker()->createToken($user);
        $newPassword = 'BrandNewPassword123#';

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(password_verify($newPassword, $user->password));

        $agent->refresh();
        $this->assertTrue(password_verify($newPassword, $agent->password));

        // Token should now be invalidated/deleted
        $this->assertFalse(Password::broker()->tokenExists($user, $token));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'password_reset_completed',
            'user_id' => $user->id,
        ]);
    }

    public function test_password_reset_fails_with_invalid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'invalid.token.'.uniqid().'@example.com',
            'password' => Hash::make('oldPassword123'),
        ]);

        $response = $this->post('/reset-password', [
            'token' => 'completely-invalid-token-string',
            'email' => $user->email,
            'password' => 'NewValidPassword123',
            'password_confirmation' => 'NewValidPassword123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertTrue(password_verify('oldPassword123', $user->fresh()->password));
    }

    public function test_password_reset_validation_rules_enforce_min_length_and_confirmation(): void
    {
        $user = User::factory()->create([
            'email' => 'validation.test.'.uniqid().'@example.com',
        ]);
        $token = Password::broker()->createToken($user);

        // Password too short (< 8)
        $responseShort = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short1',
            'password_confirmation' => 'short1',
        ]);
        $responseShort->assertSessionHasErrors('password');

        // Confirmation mismatch
        $responseMismatch = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'validPass123',
            'password_confirmation' => 'differentPass123',
        ]);
        $responseMismatch->assertSessionHasErrors('password');
    }

    public function test_mail_preview_route_is_accessible_in_testing(): void
    {
        $response = $this->get('/mail-preview/reset-password');
        $response->assertStatus(200);
        $response->assertSee('Reset Your Password');
        $response->assertSee('Security Notification');
    }

    public function test_agent_portal_login_contains_agent_scoped_forgot_password_link(): void
    {
        $response = $this->get(route('agent.login'));

        $response->assertOk();
        $response->assertSee(route('password.request', ['portal' => 'agent']), false);
        $response->assertSee('Forgot password?');
    }

    public function test_agent_api_forgot_password_sends_reset_link_email_and_resets_via_agent_portal(): void
    {
        Mail::fake();

        $agentRank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Agent Rank API Test',
            'code' => 'RANK_API_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $email = 'mobile.agent.'.uniqid().'@example.com';
        $agentUser = User::factory()->create([
            'name' => 'Mobile Agent One',
            'email' => $email,
            'password' => Hash::make('OldAgentPass@123'),
        ]);
        $agentUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $agentCode = 'AGAPI'.rand(10000, 99999);
        $agent = Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $agentRank->id,
            'member_code' => $agentCode,
            'agent_id' => $agentCode,
            'name' => 'Mobile Agent One',
            'email' => $email,
            'phone' => '9876500111',
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('OldAgentPass@123'),
        ]);

        // Issue an existing API token that must be revoked when password resets
        $agentUser->createToken('old-device');
        $this->assertDatabaseCount('personal_access_tokens', $agentUser->tokens()->count());

        $apiResponse = $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => $email,
        ]);

        $apiResponse->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        $capturedResetUrl = null;
        $capturedToken = null;

        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($email, &$capturedResetUrl, &$capturedToken): bool {
            $capturedResetUrl = $mail->resetUrl;
            $capturedToken = $mail->token;

            return $mail->hasTo($email)
                && ! empty($mail->token)
                && str_contains($mail->resetUrl, $mail->token)
                && str_contains($mail->resetUrl, 'portal=agent');
        });

        $this->assertNotNull($capturedResetUrl);
        $this->assertNotNull($capturedToken);

        // Visiting emailed reset link renders reset screen with Agent Portal back link
        $resetFormResponse = $this->get("/reset-password/{$capturedToken}?email=".urlencode($email).'&portal=agent');
        $resetFormResponse->assertOk();
        $resetFormResponse->assertSee('Reset Password');
        $resetFormResponse->assertSee(route('agent.login'), false);

        // Submitting new password redirects to Common Agent Portal login and updates credentials
        $newPassword = 'NewAgentPass#2026';
        $resetSubmitResponse = $this->post('/reset-password', [
            'token' => $capturedToken,
            'email' => $email,
            'portal' => 'agent',
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);

        $resetSubmitResponse->assertRedirect(route('agent.login'));
        $resetSubmitResponse->assertSessionHas('status');

        $agentUser->refresh();
        $agent->refresh();
        $this->assertTrue(password_verify($newPassword, $agentUser->password));
        $this->assertTrue(password_verify($newPassword, $agent->password));
        $this->assertSame($newPassword, $agent->getViewablePassword());
        $this->assertSame(0, $agentUser->tokens()->count());

        // Agent can immediately log in through the mobile API with the new password
        $loginResponse = $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => $agentCode,
            'password' => $newPassword,
        ]);
        $loginResponse->assertOk()->assertJsonStructure(['token', 'agent']);
    }

    public function test_agent_api_forgot_password_provisions_missing_user_row_for_agent_with_email(): void
    {
        Mail::fake();

        $agentRank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Agent Rank Provision Test',
            'code' => 'RANK_PRV_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);

        $email = 'orphan.agent.'.uniqid().'@example.com';
        $agentCode = 'AGORPH'.rand(10000, 99999);

        $agent = Agent::create([
            'user_id' => null,
            'branch_id' => $this->branch->id,
            'rank_id' => $agentRank->id,
            'member_code' => $agentCode,
            'agent_id' => $agentCode,
            'name' => 'Orphan Agent',
            'email' => $email,
            'phone' => '9876500222',
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('TempPass@123'),
        ]);

        $response = $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => $email,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $agent->refresh();
        $this->assertNotNull($agent->user_id);

        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($email): bool {
            return $mail->hasTo($email) && $mail->accountType === 'Agent';
        });
    }

    public function test_agent_api_forgot_password_validation_and_superadmin_isolation(): void
    {
        Mail::fake();

        // 1. Empty payload -> 422
        $this->postJson('/api/v1/agent/auth/forgot-password', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // 2. Malformed email -> 422
        $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => 'invalid-email@',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        // 3. Unknown email -> 200 generic response without sending mail
        $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => 'nobody_'.uniqid().'@example.com',
        ])->assertOk()->assertJson(['success' => true]);
        Mail::assertNothingSent();

        // 4. Super Admin email cannot trigger reset from agent mobile API
        $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => $this->superAdmin->email,
        ])->assertOk()->assertJson(['success' => true]);
        Mail::assertNothingSent();

        // 5. Agent with synthetic @pigmi.local placeholder email queried by Agent ID -> 422
        $agentRank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Pigmi Rank',
            'code' => 'RANK_PIG_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);
        $pigmiCode = 'AGPIG'.rand(10000, 99999);
        Agent::create([
            'user_id' => null,
            'branch_id' => $this->branch->id,
            'rank_id' => $agentRank->id,
            'member_code' => $pigmiCode,
            'agent_id' => $pigmiCode,
            'name' => 'Pigmi No Email Agent',
            'email' => strtolower($pigmiCode).'@pigmi.local',
            'phone' => '9876500333',
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('TempPass@123'),
        ]);

        $this->postJson('/api/v1/agent/auth/forgot-password', [
            'email' => $pigmiCode,
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        Mail::assertNothingSent();
    }

    public function test_agent_api_reset_password_endpoint_completes_reset(): void
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $agentRank = AgentRank::first() ?? AgentRank::create([
            'name' => 'API Reset Rank',
            'code' => 'RANK_RST_'.uniqid(),
            'level' => 1,
            'minimum_active_deposits' => 0,
            'status' => 'active',
        ]);

        $email = 'api.reset.'.uniqid().'@example.com';
        $user = User::factory()->create([
            'email' => $email,
            'password' => Hash::make('InitialPass@123'),
        ]);
        $user->roles()->syncWithoutDetaching([$agentRole->id]);

        $agentCode = 'AGARST'.rand(10000, 99999);
        $agent = Agent::create([
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $agentRank->id,
            'member_code' => $agentCode,
            'agent_id' => $agentCode,
            'name' => 'API Reset Agent',
            'email' => $email,
            'phone' => '9876500444',
            'status' => Agent::STATUS_ACTIVE,
            'joining_date' => now()->toDateString(),
            'password' => Hash::make('InitialPass@123'),
        ]);

        $token = Password::broker()->createToken($user);
        $newPassword = 'ApiResetPass@999';

        $this->postJson('/api/v1/agent/auth/reset-password', [
            'token' => $token,
            'email' => $email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertTrue(password_verify($newPassword, $user->fresh()->password));
        $this->assertTrue(password_verify($newPassword, $agent->fresh()->password));
        $this->assertSame($newPassword, $agent->fresh()->getViewablePassword());
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }
}
