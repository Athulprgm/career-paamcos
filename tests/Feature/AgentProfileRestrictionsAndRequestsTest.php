<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentProfileChangeRequest;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentProfileRestrictionsAndRequestsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $agentUser;

    protected Agent $agent;

    protected Branch $branch;

    protected AgentRank $rank;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $superAdminRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_TEST_PROF'],
            ['name' => 'Profile Test Branch', 'is_active' => true, 'address' => 'Branch Street', 'phone' => '9999999999', 'email' => 'proftest@test.com']
        );

        $this->rank = AgentRank::firstOrCreate(
            ['level' => 1],
            ['name' => 'Advisor', 'is_active' => true]
        );

        $this->superAdmin = User::create([
            'name' => 'Super Admin Officer',
            'email' => 'superadmin_prof_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->agentUser = User::create([
            'name' => 'Field Agent Original Name',
            'email' => 'agent_prof_'.uniqid().'@test.com',
            'password' => Hash::make('password123'),
            'branch_id' => null,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $this->agent = Agent::create([
            'name' => $this->agentUser->name,
            'agent_id' => 'AG_PRF_'.rand(1000, 9999),
            'member_code' => 'AG_PRF_'.rand(1000, 9999),
            'email' => $this->agentUser->email,
            'password' => Hash::make('password123'),
            'phone' => '9876543210',
            'place' => 'Original Place',
            'address' => 'Original Address',
            'branch_id' => null,
            'rank_id' => $this->rank->id,
            'user_id' => $this->agentUser->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    public function test_agent_cannot_directly_edit_email_mobile_name_place_or_image_on_web(): void
    {
        $response = $this->actingAs($this->agentUser)->put(route('superadmin.profile.update'), [
            'name' => 'Hacked New Name',
            'email' => 'hacked_email@test.com',
            'phone' => '9999999999',
            'place' => 'Unauthorized Locality',
            'profile_image' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        ]);

        $response->assertSessionHasErrors('protected_fields');

        $this->agent->refresh();
        $this->agentUser->refresh();

        $this->assertEquals('Field Agent Original Name', $this->agent->name);
        $this->assertEquals('Field Agent Original Name', $this->agentUser->name);
        $this->assertEquals('9876543210', $this->agent->phone);
        $this->assertEquals('Original Place', $this->agent->place);
    }

    public function test_agent_can_directly_edit_address_only_on_web(): void
    {
        $response = $this->actingAs($this->agentUser)->put(route('superadmin.profile.update'), [
            'address' => 'Door 45, Greenfield Street, Calicut',
        ]);

        $response->assertRedirect(route('superadmin.profile'));
        $response->assertSessionHas('success');

        $this->agent->refresh();
        $this->assertEquals('Original Place', $this->agent->place);
        $this->assertEquals('Door 45, Greenfield Street, Calicut', $this->agent->address);
    }

    public function test_agent_can_change_password_on_web(): void
    {
        $response = $this->actingAs($this->agentUser)->put(route('superadmin.profile.password'), [
            'current_password' => 'password123',
            'password' => 'NewSecuredPassword123!',
            'password_confirmation' => 'NewSecuredPassword123!',
        ]);

        $response->assertRedirect(route('superadmin.profile'));
        $response->assertSessionHas('success');

        $this->agentUser->refresh();
        $this->assertTrue(Hash::check('NewSecuredPassword123!', $this->agentUser->password));
    }

    public function test_agent_can_submit_change_request_with_urgent_link_and_phone(): void
    {
        $response = $this->actingAs($this->agentUser)->post(route('superadmin.profile.request-change'), [
            'phone' => '9123456789',
            'email' => 'updated_agent_email@test.com',
            'reason' => 'Lost SIM card, switched to new primary mobile number urgently',
            'supporting_link' => 'https://drive.google.com/file/d/test_affidavit_link',
            'is_urgent' => '1',
        ]);

        $response->assertRedirect(route('superadmin.profile'));
        $response->assertSessionHas('success');

        $req = AgentProfileChangeRequest::where('agent_id', $this->agent->id)->latest()->first();
        $this->assertNotNull($req);
        $this->assertEquals('9123456789', $req->phone);
        $this->assertEquals('updated_agent_email@test.com', $req->email);
        $this->assertTrue($req->is_urgent);
        $this->assertEquals('pending', $req->status);
        $this->assertStringContainsString('drive.google.com', $req->supporting_link);
    }

    public function test_agent_can_request_email_deletion(): void
    {
        $response = $this->actingAs($this->agentUser)->post(route('superadmin.profile.request-change'), [
            'email_action' => 'delete',
            'reason' => 'Please delete old unused personal email from agent account',
            'is_urgent' => '0',
        ]);

        $response->assertRedirect(route('superadmin.profile'));
        $response->assertSessionHas('success');

        $req = AgentProfileChangeRequest::where('agent_id', $this->agent->id)->latest()->first();
        $this->assertNotNull($req);
        $this->assertEquals('delete', $req->email_action);
        $this->assertNull($req->email);
    }

    public function test_superadmin_can_approve_change_request_and_changes_are_applied(): void
    {
        $req = AgentProfileChangeRequest::create([
            'agent_id' => $this->agent->id,
            'user_id' => $this->agentUser->id,
            'name' => 'Approved New Agent Name',
            'phone' => '9988776655',
            'place' => 'Approved New Locality',
            'email' => 'approved_new_email@test.com',
            'agent_code' => 'AG_NEW_CODE',
            'requested_changes' => [
                'name' => ['field' => 'Full Name', 'old' => $this->agent->name, 'new' => 'Approved New Agent Name'],
                'phone' => ['field' => 'Mobile Number', 'old' => $this->agent->phone, 'new' => '9988776655'],
                'place' => ['field' => 'Operating Locality', 'old' => $this->agent->place, 'new' => 'Approved New Locality'],
                'email' => ['field' => 'Email Address', 'old' => $this->agent->email, 'new' => 'approved_new_email@test.com'],
                'agent_code' => ['field' => 'Agent ID', 'old' => $this->agent->agent_id, 'new' => 'AG_NEW_CODE'],
            ],
            'reason' => 'Official ID and locality revision',
            'is_urgent' => true,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->superAdmin)->post(route('superadmin.agent-requests.approve', $req), [
            'admin_remarks' => 'Verified with supporting government ID and approved.',
        ]);

        $response->assertRedirect(route('superadmin.agent-requests.show', $req));
        $response->assertSessionHas('success');

        $req->refresh();
        $this->assertEquals('approved', $req->status);
        $this->assertEquals($this->superAdmin->id, $req->reviewed_by);

        // Verify changes applied to Agent and User
        $this->agent->refresh();
        $this->agentUser->refresh();

        $this->assertEquals('Approved New Agent Name', $this->agent->name);
        $this->assertEquals('Approved New Agent Name', $this->agentUser->name);
        $this->assertEquals('9988776655', $this->agent->phone);
        $this->assertEquals('Approved New Locality', $this->agent->place);
        $this->assertEquals('approved_new_email@test.com', $this->agent->email);
        $this->assertEquals('approved_new_email@test.com', $this->agentUser->email);
        $this->assertEquals('AG_NEW_CODE', $this->agent->agent_id);
    }

    public function test_superadmin_can_reject_change_request(): void
    {
        $req = AgentProfileChangeRequest::create([
            'agent_id' => $this->agent->id,
            'user_id' => $this->agentUser->id,
            'phone' => '9988776600',
            'reason' => 'Invalid reason',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->superAdmin)->post(route('superadmin.agent-requests.reject', $req), [
            'admin_remarks' => 'Rejected due to missing KYC document.',
        ]);

        $response->assertRedirect(route('superadmin.agent-requests.show', $req));
        $response->assertSessionHas('success');

        $req->refresh();
        $this->assertEquals('rejected', $req->status);
        $this->assertEquals('Rejected due to missing KYC document.', $req->admin_remarks);

        // Verify agent is unchanged
        $this->agent->refresh();
        $this->assertEquals('9876543210', $this->agent->phone);
    }

    public function test_api_agent_cannot_directly_update_place_or_credentials(): void
    {
        Sanctum::actingAs($this->agentUser);

        $response = $this->putJson('/api/v1/agent/profile', [
            'place' => 'New Unauthorized Locality',
            'phone' => '9000000000',
            'email' => 'hacked_api@test.com',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $response->assertJsonFragment([
            'message' => 'Directly editing operating locality, email, mobile number, name, ID, or profile photo is not allowed. Operating locality can only be changed by Superadmin. Please submit a profile change request.',
        ]);

        $this->agent->refresh();
        $this->assertEquals('Original Place', $this->agent->place);
    }

    public function test_api_agent_can_directly_update_address_only(): void
    {
        Sanctum::actingAs($this->agentUser);

        $response = $this->putJson('/api/v1/agent/profile', [
            'address' => 'Flat 4B, Marine Drive, Kochi',
        ]);

        $response->assertStatus(200);

        $this->agent->refresh();
        $this->assertEquals('Original Place', $this->agent->place);
        $this->assertEquals('Flat 4B, Marine Drive, Kochi', $this->agent->address);
    }

    public function test_api_agent_can_submit_change_request_and_list_requests(): void
    {
        Sanctum::actingAs($this->agentUser);

        $submitResponse = $this->postJson('/api/v1/agent/profile/requests', [
            'phone' => '9555544444',
            'reason' => 'Mobile number update requested via mobile app',
            'is_urgent' => true,
        ]);

        $submitResponse->assertStatus(201);
        $submitResponse->assertJson([
            'success' => true,
        ]);

        $listResponse = $this->getJson('/api/v1/agent/profile/requests');
        $listResponse->assertStatus(200);
        $listResponse->assertJson([
            'success' => true,
        ]);
        $this->assertCount(1, $listResponse->json('data'));
    }

    public function test_api_agent_cannot_request_agent_code_change(): void
    {
        Sanctum::actingAs($this->agentUser);

        $response = $this->postJson('/api/v1/agent/profile/requests', [
            'agent_code' => 'AG_NEW_CODE_HACK',
            'reason' => 'Requesting ID change',
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment([
            'message' => 'Agent ID / Member Code is a permanent identifier and cannot be changed or requested for change.',
        ]);
    }

    public function test_superadmin_profile_renders_modern_design(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('superadmin.profile'));
        $response->assertStatus(200);
        $response->assertSee('Profile Settings', false);
        $response->assertSee('Personal & Account Information', false);
        $response->assertSee('Update Account Password', false);
        $response->assertSee('Password Strength:', false);
    }

    public function test_agent_profile_renders_modern_design_and_request_modal(): void
    {
        $response = $this->actingAs($this->agentUser)->get(route('superadmin.profile'));
        $response->assertStatus(200);
        $response->assertSee('Protected Account Credentials', false);
        $response->assertSee('Request Changes to Superadmin', false);
        $response->assertSee('requestChangeModal', false);
        $response->assertSee('Mark as Urgent Request', false);
        $response->assertSee('New Profile Photo', false);
        $response->assertSee('Reason for Request', false);
    }

    public function test_superadmin_agent_requests_index_and_show_render_modern_design(): void
    {
        $changeReq = AgentProfileChangeRequest::create([
            'request_number' => 'REQ_TEST_101',
            'agent_id' => $this->agent->id,
            'user_id' => $this->agentUser->id,
            'phone' => '9988776655',
            'requested_changes' => [
                'phone' => ['field' => 'Mobile Number', 'old' => '9876543210', 'new' => '9988776655'],
            ],
            'reason' => 'SIM Card replacement',
            'is_urgent' => true,
            'status' => 'pending',
        ]);

        $indexResponse = $this->actingAs($this->superAdmin)->get(route('superadmin.agent-requests.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Agent Profile Change Requests', false);
        $indexResponse->assertSee('REQ_TEST_101', false);
        $indexResponse->assertSee('Urgent Pending', false);

        $showResponse = $this->actingAs($this->superAdmin)->get(route('superadmin.agent-requests.show', $changeReq));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Review Profile Change Request', false);
        $showResponse->assertSee('Requested Profile Changes', false);
        $showResponse->assertSee('Superadmin Review Decision', false);
        $showResponse->assertSee('Approve & Apply Changes', false);
        $showResponse->assertSee('Reject Request', false);
    }
}
