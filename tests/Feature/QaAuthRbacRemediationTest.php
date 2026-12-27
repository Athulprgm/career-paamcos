<?php

namespace Tests\Feature;

use App\Mail\AgentLoginLinkMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PigmiAgentSetting;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PromotionRequest;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\Staff;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QaAuthRbacRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected Role $superAdminRole;

    protected Role $adminRole;

    protected Role $staffRole;

    protected Role $agentRole;

    protected User $superAdmin;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $branchAdminA;

    protected StaffPosition $position;

    protected AgentRank $rank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $this->staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);
        $this->agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branchA = Branch::create([
            'name' => 'QA Auth Branch A',
            'code' => 'QAA_'.Str::upper(Str::random(5)),
            'email' => 'branch_a_'.uniqid().'@example.com',
            'password' => Hash::make('BranchPass@123'),
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'QA Auth Branch B',
            'code' => 'QAB_'.Str::upper(Str::random(5)),
            'email' => 'branch_b_'.uniqid().'@example.com',
            'password' => Hash::make('BranchPassB@123'),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'QA Auth SuperAdmin',
            'email' => 'qa_auth_sa_'.uniqid().'@example.com',
            'password' => Hash::make('SuperSecret@123'),
        ]);
        $this->superAdmin->roles()->attach($this->superAdminRole->id);

        $this->branchAdminA = User::create([
            'name' => 'QA Auth BranchAdmin A',
            'email' => 'qa_auth_ba_'.uniqid().'@example.com',
            'password' => Hash::make('BranchAdmin@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $this->branchAdminA->roles()->attach($this->adminRole->id);

        $this->position = StaffPosition::first() ?? StaffPosition::create([
            'name' => 'QA Officer',
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $this->rank = AgentRank::first() ?? AgentRank::create([
            'name' => 'QA Advisor',
            'code' => 'QA_ADV_'.uniqid(),
            'level' => 1,
            'sort_order' => 1,
            'status' => 'active',
        ]);
    }

    protected function makeAgent(?int $branchId, bool $pigmiOnly = false, string $status = Agent::STATUS_ACTIVE): Agent
    {
        $email = 'qa_ag_'.uniqid().'@example.com';
        $code = 'QAG'.strtoupper(Str::random(6));

        $user = User::create([
            'name' => 'Agent '.$code,
            'email' => $email,
            'password' => Hash::make('AgentPass@123'),
            'branch_id' => $branchId,
        ]);
        $user->roles()->attach($this->agentRole->id);

        $agent = Agent::create([
            'user_id' => $user->id,
            'agent_id' => $code,
            'member_code' => $code,
            'name' => 'Agent '.$code,
            'email' => $email,
            'password' => Hash::make('AgentPass@123'),
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branchId,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => $status,
        ]);
        $agent->saveViewablePassword('AgentPass@123');

        if ($pigmiOnly) {
            PigmiAgentSetting::create([
                'agent_id' => $agent->id,
                'is_pigmi_enabled' => true,
                'is_pigmi_only' => true,
            ]);
        }

        return $agent;
    }

    public function test_staff_store_and_update_reject_privileged_role_assignment(): void
    {
        Mail::fake();

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.staff.store'), [
                'name' => 'Escalated Staff',
                'employee_id' => 'ESC_'.uniqid(),
                'email' => 'esc_'.uniqid().'@example.com',
                'password' => 'StrongPass@123',
                'phone' => '9876543210',
                'branch_id' => $this->branchA->id,
                'position_id' => $this->position->id,
                'role_id' => $this->superAdminRole->id,
                'joining_date' => now()->toDateString(),
                'status' => 'active',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role_id']);

        $staff = Staff::create([
            'name' => 'Admin Linked Staff',
            'employee_id' => 'ADMLINK_'.uniqid(),
            'staff_code' => 'AL'.random_int(10000, 99999),
            'email' => $this->branchAdminA->email,
            'phone' => '9876543210',
            'branch_id' => $this->branchA->id,
            'position_id' => $this->position->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'user_id' => $this->branchAdminA->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.staff.update', $staff), [
                'name' => 'Hijacked',
                'employee_id' => $staff->employee_id,
                'email' => $staff->email,
                'phone' => '9876543210',
                'branch_id' => $this->branchA->id,
                'position_id' => $this->position->id,
                'joining_date' => now()->toDateString(),
                'status' => 'active',
            ])
            ->assertForbidden();
    }

    public function test_cross_account_email_takeover_blocked_across_staff_agent_and_branch(): void
    {
        Mail::fake();
        $originalPasswordHash = $this->superAdmin->password;

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.staff.store'), [
                'name' => 'Takeover Staff',
                'employee_id' => 'TKV_S_'.uniqid(),
                'email' => $this->superAdmin->email,
                'password' => 'PwnedPass@123',
                'phone' => '9876543210',
                'branch_id' => $this->branchA->id,
                'position_id' => $this->position->id,
                'joining_date' => now()->toDateString(),
                'status' => 'active',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.agents.store'), [
                'name' => 'Takeover Agent',
                'email' => $this->superAdmin->email,
                'password' => 'PwnedPass@123',
                'phone' => '9876543210',
                'rank_id' => $this->rank->id,
                'joining_date' => now()->toDateString(),
                'status' => 'active',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.branches.store'), [
                'name' => 'Takeover Branch',
                'code' => 'TKV_'.Str::upper(Str::random(4)),
                'email' => $this->superAdmin->email,
                'password' => 'PwnedPass@123',
                'is_active' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame($originalPasswordHash, $this->superAdmin->fresh()->password);
    }

    public function test_branch_update_password_does_not_overwrite_unrelated_branch_admins(): void
    {
        Mail::fake();

        $dedicatedAdmin = User::create([
            'name' => $this->branchA->name.' Admin',
            'email' => $this->branchA->email,
            'password' => Hash::make('OldBranch@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $dedicatedAdmin->roles()->attach($this->adminRole->id);

        $otherAdminOriginalHash = $this->branchAdminA->password;

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.branches.update', $this->branchA), [
                'name' => $this->branchA->name,
                'code' => $this->branchA->code,
                'email' => $this->branchA->email,
                'password' => 'NewBranch@456',
                'is_active' => '1',
            ])
            ->assertRedirect(route('superadmin.branches.index'));

        $this->assertTrue(Hash::check('NewBranch@456', $dedicatedAdmin->fresh()->password));
        $this->assertSame($otherAdminOriginalHash, $this->branchAdminA->fresh()->password);
    }

    public function test_branch_admin_cannot_access_null_branch_or_superadmin_agents(): void
    {
        $freeFieldAgent = $this->makeAgent(null);
        $ddAgent = $this->superAdmin->ensureSuperAdminAgentProfile();

        $this->actingAs($this->branchAdminA)
            ->get(route('admin.agents.show', $freeFieldAgent))
            ->assertForbidden();

        $this->actingAs($this->branchAdminA)
            ->get(route('admin.agents.edit', $freeFieldAgent))
            ->assertForbidden();

        $this->actingAs($this->branchAdminA)
            ->post(route('admin.agents.toggle-status', $freeFieldAgent))
            ->assertForbidden();

        if ($ddAgent) {
            $this->actingAs($this->branchAdminA)
                ->get(route('admin.agents.edit', $ddAgent))
                ->assertForbidden();

            $this->actingAs($this->branchAdminA)
                ->post(route('admin.agents.toggle-status', $ddAgent))
                ->assertForbidden();
        }
    }

    public function test_agent_password_reveal_all_requires_agent_ids_and_reset_revokes_tokens(): void
    {
        Mail::fake();
        $agent = $this->makeAgent($this->branchA->id);
        $agent->user->createToken('mobile-device');
        $oldRemember = Str::random(60);
        $agent->user->setRememberToken($oldRemember);
        $agent->user->saveQuietly();

        // Empty payload must not bypass max:200
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reveal-all'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['agent_ids']);

        // Valid bulk reveal logs exact agent_ids
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reveal-all'), [
                'agent_ids' => [$agent->id],
            ])
            ->assertOk()
            ->assertJsonPath('revealed_count', 1);

        $audit = AuditLog::where('event', 'agent_passwords_bulk_viewed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertContains($agent->id, $audit->new_values['agent_ids'] ?? []);

        // Reset rejects passwords shorter than 8 chars
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reset', $agent), ['password' => 'short7'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Reset revokes Sanctum tokens and rotates remember_token
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reset', $agent), ['password' => 'ValidNew@2026'])
            ->assertOk();

        $this->assertSame(0, $agent->user->tokens()->count());
        $this->assertNotSame($oldRemember, $agent->user->fresh()->getRememberToken());
    }

    public function test_agent_password_reset_blocks_hijacking_non_agent_user_by_email(): void
    {
        $unlinkedAgent = Agent::create([
            'user_id' => null,
            'agent_id' => 'UNL_'.Str::upper(Str::random(5)),
            'member_code' => 'UNL_'.Str::upper(Str::random(5)),
            'name' => 'Unlinked Conflict Agent',
            'email' => $this->superAdmin->email,
            'phone' => '9876543210',
            'branch_id' => $this->branchA->id,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $originalHash = $this->superAdmin->password;

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.agent-passwords.reset', $unlinkedAgent), [
                'password' => 'AttemptHijack@123',
            ])
            ->assertStatus(422);

        $this->assertSame($originalHash, $this->superAdmin->fresh()->password);
    }

    public function test_branch_admin_controller_guards_targets_preserves_other_roles_and_does_not_copy_password(): void
    {
        $staffOnly = User::create([
            'name' => 'Not Branch Admin',
            'email' => 'notba_'.uniqid().'@example.com',
            'password' => Hash::make('StaffOnly@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $staffOnly->roles()->attach($this->staffRole->id);

        $this->actingAs($this->superAdmin)->get(route('superadmin.branch-admins.edit', $staffOnly))->assertNotFound();
        $this->actingAs($this->superAdmin)->delete(route('superadmin.branch-admins.destroy', $staffOnly))->assertNotFound();
        $this->actingAs($this->superAdmin)->get(route('superadmin.branch-admins.edit', $this->superAdmin))->assertNotFound();

        $dualUser = User::create([
            'name' => $this->branchA->name.' Admin',
            'email' => 'real_named_ba_'.uniqid().'@example.com',
            'password' => Hash::make('DualUserPass@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $dualUser->roles()->attach([$this->adminRole->id, $this->staffRole->id]);

        // Index renders portable query and still shows legitimately named "<Branch> Admin"
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.branch-admins.index'))
            ->assertOk()
            ->assertSee($dualUser->email);

        // Moving branch without password must not copy branch B password hash
        $originalHash = $dualUser->password;
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.branch-admins.update', $dualUser), [
                'name' => $dualUser->name,
                'email' => $dualUser->email,
                'branch_id' => $this->branchB->id,
            ])
            ->assertRedirect(route('superadmin.branch-admins.index'));

        $this->assertSame($originalHash, $dualUser->fresh()->password);

        // Destroy detaches only admin role and keeps staff role + branch_id
        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.branch-admins.destroy', $dualUser))
            ->assertRedirect(route('superadmin.branch-admins.index'));

        $dualUser->refresh()->load('roles');
        $this->assertFalse($dualUser->hasRole('admin'));
        $this->assertTrue($dualUser->hasRole('staff'));
        $this->assertSame($this->branchB->id, $dualUser->branch_id);
    }

    public function test_branch_destroy_blocks_when_linked_entities_exist(): void
    {
        $branchWithCustomer = Branch::create(['name' => 'Cust Branch', 'code' => 'CB_'.Str::upper(Str::random(4)), 'is_active' => true]);
        Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Linked Cust',
            'mobile' => '9876540001',
            'branch_id' => $branchWithCustomer->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superAdmin)->delete(route('superadmin.branches.destroy', $branchWithCustomer));
        $this->assertDatabaseHas('branches', ['id' => $branchWithCustomer->id]);

        $branchWithLead = Branch::create(['name' => 'Lead Branch', 'code' => 'LB_'.Str::upper(Str::random(4)), 'is_active' => true]);
        $agent = $this->makeAgent(null);
        Lead::create([
            'agent_id' => $agent->id,
            'branch_id' => $branchWithLead->id,
            'name' => 'Linked Lead',
            'mobile' => '9876540002',
            'status' => Lead::STATUS_NEW,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)->delete(route('superadmin.branches.destroy', $branchWithLead));
        $this->assertDatabaseHas('branches', ['id' => $branchWithLead->id]);

        $branchWithPromo = Branch::create(['name' => 'Promo Branch', 'code' => 'PB_'.Str::upper(Str::random(4)), 'is_active' => true]);
        PromotionRequest::create([
            'request_number' => 'PR_'.Str::upper(Str::random(6)),
            'agent_id' => $agent->id,
            'branch_id' => $branchWithPromo->id,
            'current_level_id' => $this->rank->id,
            'proposed_level_id' => $this->rank->id,
            'status' => PromotionRequest::STATUS_PENDING_REVIEW,
            'requested_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)->delete(route('superadmin.branches.destroy', $branchWithPromo));
        $this->assertDatabaseHas('branches', ['id' => $branchWithPromo->id]);

        $branchWithShare = Branch::create(['name' => 'Share Branch', 'code' => 'SB_'.Str::upper(Str::random(4)), 'is_active' => true]);
        ShareAccount::create([
            'share_account_number' => 'SA_'.Str::upper(Str::random(6)),
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'agent_id' => $agent->id,
            'branch_id' => $branchWithShare->id,
            'status' => ShareAccount::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)->delete(route('superadmin.branches.destroy', $branchWithShare));
        $this->assertDatabaseHas('branches', ['id' => $branchWithShare->id]);

        $branchWithPigmi = Branch::create(['name' => 'Pigmi Branch', 'code' => 'PGB_'.Str::upper(Str::random(4)), 'is_active' => true]);
        $cust = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Pigmi Cust',
            'mobile' => '9876540003',
            'status' => Customer::STATUS_ACTIVE,
        ]);
        PigmiCustomerAccount::create([
            'pigmi_account_number' => 'PGA_'.Str::upper(Str::random(6)),
            'customer_id' => $cust->id,
            'branch_id' => $branchWithPigmi->id,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superAdmin)->delete(route('superadmin.branches.destroy', $branchWithPigmi));
        $this->assertDatabaseHas('branches', ['id' => $branchWithPigmi->id]);
    }

    public function test_orphaned_agent_and_pigmi_only_and_empty_perm_staff_are_restricted(): void
    {
        $orphanedAgentUser = User::create([
            'name' => 'Orphaned Agent',
            'email' => 'orphan_'.uniqid().'@example.com',
            'password' => Hash::make('Orphan@123'),
        ]);
        $orphanedAgentUser->roles()->attach($this->agentRole->id);

        $this->actingAs($orphanedAgentUser)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $pigmiOnly = $this->makeAgent($this->branchA->id, pigmiOnly: true);
        $this->actingAs($pigmiOnly->user)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($pigmiOnly->user)->get(route('admin.commissions.index'))->assertForbidden();
        $this->actingAs($pigmiOnly->user)->get(route('admin.deposits.index'))->assertForbidden();
        $this->actingAs($pigmiOnly->user)->get(route('admin.career.overview'))->assertForbidden();

        $emptyStaffUser = User::create([
            'name' => 'Empty Perm Staff',
            'email' => 'empty_staff_'.uniqid().'@example.com',
            'password' => Hash::make('Staff@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $emptyStaffUser->roles()->attach($this->staffRole->id);
        Staff::create([
            'user_id' => $emptyStaffUser->id,
            'name' => $emptyStaffUser->name,
            'employee_id' => 'EPS_'.uniqid(),
            'staff_code' => 'EPS_'.uniqid(),
            'email' => $emptyStaffUser->email,
            'phone' => '9876543210',
            'branch_id' => $this->branchA->id,
            'position_id' => $this->position->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'permissions' => [],
        ]);

        $normalAgent = $this->makeAgent($this->branchA->id);
        $this->actingAs($emptyStaffUser)->get(route('admin.career.overview'))->assertForbidden();
        $this->actingAs($emptyStaffUser)->post(route('admin.career.requests.store', $normalAgent))->assertForbidden();

        // Branch Admin cannot submit promotion request for null-branch agent
        $freeFieldAgent = $this->makeAgent(null);
        $this->actingAs($this->branchAdminA)
            ->post(route('admin.career.requests.store', $freeFieldAgent))
            ->assertForbidden();

        // view-pigmi read-only staff cannot POST send-email
        $pigmiViewerUser = User::create([
            'name' => 'Pigmi Viewer',
            'email' => 'pigmi_view_'.uniqid().'@example.com',
            'password' => Hash::make('Staff@123'),
            'branch_id' => $this->branchA->id,
        ]);
        $pigmiViewerUser->roles()->attach($this->staffRole->id);
        Staff::create([
            'user_id' => $pigmiViewerUser->id,
            'name' => $pigmiViewerUser->name,
            'employee_id' => 'PV_'.uniqid(),
            'staff_code' => 'PV_'.uniqid(),
            'email' => $pigmiViewerUser->email,
            'phone' => '9876543210',
            'branch_id' => $this->branchA->id,
            'position_id' => $this->position->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'permissions' => ['view-pigmi'],
        ]);

        $custForPigmi = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Pigmi Viewer Cust',
            'mobile' => '9876540099',
            'branch_id' => $this->branchA->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $pigmiAcc = PigmiCustomerAccount::create([
            'pigmi_account_number' => 'PGAV_'.Str::upper(Str::random(6)),
            'customer_id' => $custForPigmi->id,
            'assigned_agent_id' => $normalAgent->id,
            'branch_id' => $this->branchA->id,
            'status' => PigmiCustomerAccount::STATUS_ACTIVE,
        ]);
        $pigmiCol = PigmiCollection::create([
            'collection_number' => 'PGC_'.Str::upper(Str::random(6)),
            'pigmi_customer_account_id' => $pigmiAcc->id,
            'customer_id' => $custForPigmi->id,
            'agent_id' => $normalAgent->id,
            'branch_id' => $this->branchA->id,
            'amount' => 100.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CASH_'.Str::upper(Str::random(8)),
            'status' => PigmiCollection::STATUS_VERIFIED,
        ]);

        $this->actingAs($pigmiViewerUser)
            ->post(route('admin.pigmi.collections.send-email', $pigmiCol))
            ->assertForbidden();
    }

    public function test_mobile_api_pigmi_only_scoping_orphaned_fail_closed_and_profile_validations(): void
    {
        Storage::fake('public');

        // Orphaned Sanctum user fails closed on EnsureFullAgentMiddleware routes
        $orphanUser = User::create([
            'name' => 'Orphan API User',
            'email' => 'orphan_api_'.uniqid().'@example.com',
            'password' => Hash::make('Orphan@123'),
        ]);
        $orphanUser->roles()->attach($this->agentRole->id);
        Sanctum::actingAs($orphanUser);
        $this->getJson('/api/v1/agent/profile/share-card')->assertForbidden();
        $this->getJson('/api/v1/agent/lookups/bootstrap')->assertForbidden();

        // Pigmi-only scoping
        $pigmiOnly = $this->makeAgent($this->branchA->id, pigmiOnly: true);
        Sanctum::actingAs($pigmiOnly->user);
        $this->getJson('/api/v1/agent/profile/share-card')->assertForbidden();

        $dash = $this->getJson('/api/v1/agent/dashboard')->assertOk();
        $dash->assertJsonPath('is_pigmi_only', true)
            ->assertJsonMissingPath('recent_leads')
            ->assertJsonMissingPath('recent_commissions')
            ->assertJsonMissingPath('share_summary');

        $prof = $this->getJson('/api/v1/agent/profile')->assertOk();
        $prof->assertJsonPath('share_card', null)
            ->assertJsonPath('share_invoices', []);

        // Inactive agent blocked on lookups/bootstrap
        $inactiveAgent = $this->makeAgent($this->branchA->id, status: Agent::STATUS_INACTIVE);
        Sanctum::actingAs($inactiveAgent->user);
        $this->getJson('/api/v1/agent/lookups/bootstrap')->assertForbidden();

        // Active agent: BUG-0026 javascript: supporting_link, BUG-0055 duplicate email, BUG-0045 image upload
        $activeAgent = $this->makeAgent($this->branchA->id);
        $otherAgent = $this->makeAgent($this->branchA->id);
        Sanctum::actingAs($activeAgent->user);

        $this->postJson('/api/v1/agent/profile/requests', [
            'name' => 'Valid Name Change',
            'supporting_link' => 'javascript:alert(1)',
        ])->assertStatus(422)->assertJsonValidationErrors(['supporting_link']);

        $this->postJson('/api/v1/agent/profile/requests', [
            'email' => $otherAgent->email,
            'email_action' => 'update',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->post('/api/v1/agent/profile/requests', [
            'profile_image' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
            'supporting_link' => 'https://example.com/proof',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post('/api/v1/agent/downlines', [
            'name' => 'API Uploaded Recruit',
            'email' => 'api_up_'.uniqid().'@example.com',
            'phone' => '9876500112',
            'rank_id' => $this->rank->id,
            'profile_image' => UploadedFile::fake()->image('recruit.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_magic_login_hardening_and_rate_limiting_and_guest_middleware(): void
    {
        Mail::fake();

        $magicRoute = Route::getRoutes()->getByName('agent.magic-login');
        $this->assertNotNull($magicRoute);
        $this->assertContains('signed', $magicRoute->gatherMiddleware());
        $this->assertContains('throttle:10,1', $magicRoute->gatherMiddleware());

        $apiLoginRoute = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'api/v1/agent/auth/login');
        $this->assertNotNull($apiLoginRoute);
        $this->assertContains('throttle:10,1', $apiLoginRoute->gatherMiddleware());

        foreach (['branch.login', 'branch.login.post', 'agent.login', 'agent.login.post'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route);
            $this->assertContains('guest', $route->gatherMiddleware());
        }

        $agent = $this->makeAgent($this->branchA->id);

        // send-login-link sends signed magic link
        $this->actingAs($this->superAdmin)
            ->post(route('admin.agents.send-login-link', $agent))
            ->assertRedirect();

        Mail::assertSent(AgentLoginLinkMail::class, fn (AgentLoginLinkMail $mail): bool => str_contains($mail->loginLink, '/agent/magic-login/') && str_contains($mail->loginLink, 'signature='));

        // login-link returns signed magic link JSON
        $linkRes = $this->actingAs($this->superAdmin)
            ->getJson(route('admin.agents.login-link', $agent))
            ->assertOk();
        $link = (string) $linkRes->json('login_link');
        $this->assertStringContainsString('/agent/magic-login/'.$agent->id, $link);

        // Does NOT swap active Super Admin session on GET
        $this->actingAs($this->superAdmin)->get($link);
        $this->assertAuthenticatedAs($this->superAdmin);

        // Fresh guest login succeeds once, then replay is rejected
        $this->post(route('superadmin.logout'));
        $this->get($link)->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($agent->user);

        $this->post(route('logout'));
        $this->get($link)->assertRedirect(route('login'))->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_inactive_branch_terminates_authenticated_sessions_across_middlewares(): void
    {
        $inactiveBranch = Branch::create([
            'name' => 'Deactivated Branch',
            'code' => 'DEAD_'.Str::upper(Str::random(4)),
            'is_active' => false,
        ]);

        $deadAdmin = User::create([
            'name' => 'Dead Branch Admin',
            'email' => 'dead_ba_'.uniqid().'@example.com',
            'password' => Hash::make('Pass@123'),
            'branch_id' => $inactiveBranch->id,
        ]);
        $deadAdmin->roles()->attach($this->adminRole->id);

        $this->actingAs($deadAdmin)
            ->get(route('branch-admin.dashboard'))
            ->assertRedirect(route('superadmin.login'));
        $this->assertGuest();

        $this->actingAs($deadAdmin)
            ->get(route('admin.deposits.index'))
            ->assertRedirect(route('superadmin.login'));
        $this->assertGuest();

        $deadAgent = $this->makeAgent($inactiveBranch->id);
        $this->actingAs($deadAgent->user)
            ->get(route('agent.dashboard'))
            ->assertRedirect(route('agent.login'));
        $this->assertGuest();
    }

    public function test_branch_code_rejects_slashes_and_views_use_show_toast_and_safe_checkbox_and_clipboard(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.branches.store'), [
                'name' => 'Slash Branch',
                'code' => 'BR/01',
                'is_active' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-passwords.index'))
            ->assertOk()
            ->assertSee('window.showToast', false)
            ->assertDontSee('window.Toast.error', false);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.branches.create'))
            ->assertOk()
            ->assertSee('name="is_active" value="0"', false)
            ->assertSee('pattern="[A-Za-z0-9_-]+"', false);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.branches.index'))
            ->assertOk()
            ->assertSee('copyBranchPortalUrl', false)
            ->assertSee("document.execCommand('copy')", false);
    }
}
