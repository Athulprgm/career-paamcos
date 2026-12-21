<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AgentApiContractTest extends TestCase
{
    use DatabaseTransactions;

    protected Branch $branch;

    protected AgentRank $rankAdvisor;

    protected AgentRank $rankSeniorAdvisor;

    protected User $activeUser;

    protected Agent $activeAgent;

    protected User $pendingUser;

    protected Agent $pendingAgent;

    protected string $activeToken;

    protected function setUp(): void
    {
        parent::setUp();

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_CONTRACT_01'],
            [
                'name' => 'Kochi Central Branch',
                'phone' => '0484-9988776',
                'city' => 'Kochi',
                'is_active' => true,
            ]
        );

        $this->rankAdvisor = AgentRank::where('level', 1)->first() ?? AgentRank::firstOrCreate(
            ['code' => 'ADV_LV1'],
            [
                'name' => 'Advisor',
                'position_name' => 'Advisor',
                'level' => 1,
                'sort_order' => 1,
                'status' => 'active',
            ]
        );

        $this->rankSeniorAdvisor = AgentRank::where('level', 2)->first() ?? AgentRank::firstOrCreate(
            ['code' => 'SR_ADV_LV2'],
            [
                'name' => 'Senior Advisor',
                'position_name' => 'Senior Advisor',
                'level' => 2,
                'sort_order' => 2,
                'status' => 'active',
            ]
        );

        // Active Agent
        $this->activeUser = User::firstOrCreate(
            ['email' => 'active.agent.test@multicred.com'],
            [
                'name' => 'Active Agent Alex',
                'password' => Hash::make('password123'),
                'branch_id' => $this->branch->id,
                'email_verified_at' => now(),
            ]
        );
        $this->activeUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $this->activeAgent = Agent::firstOrCreate(
            ['email' => 'active.agent.test@multicred.com'],
            [
                'user_id' => $this->activeUser->id,
                'agent_id' => 'PAGTEST01',
                'member_code' => 'PAGTEST01',
                'name' => 'Active Agent Alex',
                'phone' => '9876543210',
                'password' => Hash::make('password123'),
                'branch_id' => $this->branch->id,
                'rank_id' => $this->rankSeniorAdvisor->id,
                'status' => Agent::STATUS_ACTIVE,
                'place' => 'Kochi',
                'address' => 'Door 4B, Central Avenue',
                'joining_date' => now()->subMonths(6)->toDateString(),
            ]
        );

        // Pending Agent
        $this->pendingUser = User::firstOrCreate(
            ['email' => 'pending.agent.test@multicred.com'],
            [
                'name' => 'Pending Agent Paul',
                'password' => Hash::make('password123'),
                'branch_id' => $this->branch->id,
                'email_verified_at' => now(),
            ]
        );
        $this->pendingUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $this->pendingAgent = Agent::firstOrCreate(
            ['email' => 'pending.agent.test@multicred.com'],
            [
                'user_id' => $this->pendingUser->id,
                'agent_id' => 'PAGPEND01',
                'member_code' => 'PAGPEND01',
                'name' => 'Pending Agent Paul',
                'phone' => '9876543211',
                'password' => Hash::make('password123'),
                'branch_id' => $this->branch->id,
                'rank_id' => $this->rankAdvisor->id,
                'status' => Agent::STATUS_PENDING,
                'place' => 'Kochi',
                'address' => 'Door 10A, South Street',
                'joining_date' => now()->toDateString(),
            ]
        );

        $this->activeToken = $this->activeUser->createToken('test-token')->plainTextToken;
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->activeToken,
            'Accept' => 'application/json',
        ];
    }

    /**
     * Section 3.1: Agent Login & Status Gate
     */
    public function test_agent_login_success(): void
    {
        $response = $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => 'PAGTEST01',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'token',
                'agent' => [
                    'id',
                    'agent_id',
                    'member_code',
                    'name',
                    'email',
                    'phone',
                    'status',
                    'rank' => ['id', 'name', 'code', 'level'],
                    'branch' => ['id', 'name', 'code', 'phone', 'city'],
                ],
            ]);
    }

    public function test_agent_login_status_gate_failure_when_pending(): void
    {
        $response = $this->postJson('/api/v1/agent/auth/login', [
            'identifier' => 'PAGPEND01',
            'password' => 'password123',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'status' => 'pending',
            ]);
    }

    /**
     * Section 3.2: Get Current Session / Me
     */
    public function test_get_current_session_me(): void
    {
        $response = $this->getJson('/api/v1/agent/auth/me', $this->headers());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'agent' => [
                    'id',
                    'agent_id',
                    'name',
                    'email',
                    'status',
                ],
            ]);
    }

    /**
     * Section 3.3: Logout
     */
    public function test_logout(): void
    {
        $response = $this->postJson('/api/v1/agent/auth/logout', [], $this->headers());

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Logged out successfully.',
            ]);
    }

    /**
     * Section 4: Bootstrap / Lookups
     */
    public function test_bootstrap_lookups(): void
    {
        $response = $this->getJson('/api/v1/agent/lookups/bootstrap', $this->headers());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'branches',
                'schemes',
                'ranks',
            ]);
    }

    /**
     * Section 5: Dashboard Overview
     */
    public function test_dashboard_overview(): void
    {
        $response = $this->getJson('/api/v1/agent/dashboard', $this->headers());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'agent_card',
                'kpis' => [
                    'total_leads',
                    'new_leads_count',
                    'converted_leads',
                    'conversion_rate',
                    'pending_commission_amount',
                    'earned_commission_amount',
                    'due_today_follow_ups',
                    'overdue_follow_ups',
                    'total_downlines',
                ],
                'career_snapshot' => [
                    'current_rank_name',
                    'current_rank_level',
                    'composite_score',
                    'progress_percentage',
                    'eligibility_badge',
                ],
                'pending_follow_ups',
                'recent_leads',
                'recent_commissions',
            ]);
    }

    /**
     * Section 6: Leads CRUD & Business Rules
     */
    public function test_leads_lifecycle_and_deletion_rules(): void
    {
        // 1. Create Lead
        $createRes = $this->postJson('/api/v1/agent/leads', [
            'name' => 'Jane Cooper',
            'mobile' => '9876543211',
            'email' => 'jane@example.com',
            'address' => 'Hill View, Kochi',
            'branch_id' => $this->branch->id,
            'expected_amount' => 25000,
            'status' => 'NEW',
            'follow_up_date' => now()->addDays(2)->toDateString(),
            'notes' => 'Met at exhibition.',
        ], $this->headers());

        $createRes->assertStatus(201);
        $leadId = $createRes->json('id') ?? $createRes->json('data.id');
        $this->assertNotNull($leadId);

        // 2. Show Lead
        $showRes = $this->getJson("/api/v1/agent/leads/{$leadId}", $this->headers());
        $showRes->assertStatus(200)
            ->assertJsonPath('name', 'Jane Cooper')
            ->assertJsonPath('status', 'NEW');

        // 3. Quick Status Update
        $quickRes = $this->patchJson("/api/v1/agent/leads/{$leadId}/quick-status", [
            'status' => 'CONTACTED',
            'follow_up_date' => now()->addDays(5)->toDateString(),
            'notes' => 'Discussed interest rate benefits; callback scheduled.',
        ], $this->headers());

        $quickRes->assertStatus(200)
            ->assertJsonPath('success', true);

        // 4. List Leads & pipeline_banner structure
        $listRes = $this->getJson('/api/v1/agent/leads', $this->headers());
        $listRes->assertStatus(200)
            ->assertJsonStructure([
                'pipeline_banner' => [
                    'total_leads',
                    'new_leads',
                    'contacted_leads',
                    'interested_leads',
                    'converted_leads',
                    'not_interested_leads',
                    'total_pipeline_value',
                    'converted_value',
                    'due_today_count',
                ],
                'data',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        // 5. Delete Lead (non-converted can be deleted)
        $delRes = $this->deleteJson("/api/v1/agent/leads/{$leadId}", [], $this->headers());
        $delRes->assertStatus(200)
            ->assertJson(['success' => true]);

        // 6. Converted Lead deletion rule (must return 422)
        $convertedLead = Lead::create([
            'agent_id' => $this->activeAgent->id,
            'branch_id' => $this->branch->id,
            'name' => 'Converted Customer Mark',
            'mobile' => '9900112233',
            'status' => Lead::STATUS_CONVERTED,
            'converted_at' => now(),
            'created_by' => $this->activeUser->id,
        ]);

        $failDel = $this->deleteJson("/api/v1/agent/leads/{$convertedLead->id}", [], $this->headers());
        $failDel->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    /**
     * Section 7: Downline Management & Rank Level Restriction Rule
     */
    public function test_downline_management_and_rank_rule(): void
    {
        // 1. Next ID Preview
        $nextRes = $this->getJson('/api/v1/agent/downlines/next-id?name=Samuel&joining_date=2026-11-20', $this->headers());
        $nextRes->assertStatus(200)
            ->assertJsonStructure(['success', 'agent_id']);

        // 2. High Rank Recruitment restriction (fails with 422 if rank level > recruiting agent rank level)
        $superRank = AgentRank::where('level', '>', $this->rankSeniorAdvisor->level)->orderByDesc('level')->first();

        $failRecruit = $this->postJson('/api/v1/agent/downlines', [
            'name' => 'Overpowered Agent',
            'email' => 'overpowered@example.com',
            'phone' => '9812345678',
            'rank_id' => $superRank->id,
        ], $this->headers());

        $failRecruit->assertStatus(422);

        // 3. Allowed Rank Recruitment (rank level <= recruiting agent level)
        $okRecruit = $this->postJson('/api/v1/agent/downlines', [
            'name' => 'Junior Agent Dave',
            'email' => 'junior.dave@example.com',
            'phone' => '9812345679',
            'rank_id' => $this->rankAdvisor->id,
            'place' => 'Aluva',
        ], $this->headers());

        $okRecruit->assertStatus(201)
            ->assertJsonPath('name', 'Junior Agent Dave')
            ->assertJsonPath('status', 'pending');

        // 4. List Downlines
        $listRes = $this->getJson('/api/v1/agent/downlines', $this->headers());
        $listRes->assertStatus(200)
            ->assertJsonStructure([
                'kpis' => [
                    'total_downlines',
                    'active_count',
                    'pending_count',
                    'inactive_count',
                    'rejected_count',
                    'total_team_leads',
                    'total_team_collection',
                ],
                'data',
                'meta',
            ]);
    }

    /**
     * Section 8: Commission Ledger
     */
    public function test_commission_ledger(): void
    {
        // 1. Overview
        $overviewRes = $this->getJson('/api/v1/agent/commissions/overview', $this->headers());
        $overviewRes->assertStatus(200)
            ->assertJsonStructure([
                'period',
                'total_count',
                'total_amount',
                'pending_count',
                'approved_count',
                'payable_count',
                'paid_count',
                'rejected_count',
            ]);

        // 2. Paginated list
        $listRes = $this->getJson('/api/v1/agent/commissions', $this->headers());
        $listRes->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta',
            ]);
    }

    /**
     * Section 9: Career Progression & Promotion Center
     */
    public function test_career_progression_and_promotion_requests(): void
    {
        // 1. Evaluation
        $evalRes = $this->getJson('/api/v1/agent/career/evaluation', $this->headers());
        $evalRes->assertStatus(200)
            ->assertJsonStructure([
                'period',
                'current_rank',
                'composite_score',
                'eligibility_badge',
                'target_achievement',
                'performance_metrics',
                'eligibility_criteria',
            ]);

        // 2. Submit Promotion Request (must be next sequential rank, i.e. level 3)
        $nextRank = AgentRank::where('level', 3)->first();
        $submitRes = $this->postJson('/api/v1/agent/career/promotion-requests', [
            'proposed_level_id' => $nextRank->id,
            'remarks' => 'Met all required individual deposit targets.',
        ], $this->headers());

        $submitRes->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'request_id',
            ]);

        // 3. Career History
        $histRes = $this->getJson('/api/v1/agent/career/history', $this->headers());
        $histRes->assertStatus(200)
            ->assertJsonStructure([
                'career_history',
                'promotion_requests',
            ]);
    }

    /**
     * Section 10: Notification Center
     */
    public function test_notification_center(): void
    {
        $listRes = $this->getJson('/api/v1/agent/notifications', $this->headers());
        $listRes->assertStatus(200)
            ->assertJsonStructure([
                'unread_count',
                'data',
                'meta',
            ]);

        $markAllRes = $this->postJson('/api/v1/agent/notifications/mark-all-read', [], $this->headers());
        $markAllRes->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Section 11: Profile & SuperAdmin Governance Rules
     */
    public function test_profile_governance_and_password_change(): void
    {
        // 1. View profile
        $viewRes = $this->getJson('/api/v1/agent/profile', $this->headers());
        $viewRes->assertStatus(200)
            ->assertJsonPath('email', 'active.agent.test@multicred.com');

        // 2. Direct address update succeeds
        $upRes = $this->putJson('/api/v1/agent/profile', [
            'address' => 'Apartment 12C, Skyline Heights, MG Road, Kochi',
        ], $this->headers());
        $upRes->assertStatus(200)
            ->assertJsonPath('address', 'Apartment 12C, Skyline Heights, MG Road, Kochi');

        // 3. Direct modification of locked fields rejected with 422
        $failUp = $this->putJson('/api/v1/agent/profile', [
            'name' => 'Illegal Direct Name Change',
        ], $this->headers());
        $failUp->assertStatus(422)
            ->assertJsonStructure(['message']);

        // 4. Change Password via POST
        $pwdRes = $this->postJson('/api/v1/agent/profile/password', [
            'current_password' => 'password123',
            'new_password' => 'newSecurePassword456',
            'new_password_confirmation' => 'newSecurePassword456',
        ], $this->headers());
        $pwdRes->assertStatus(200)
            ->assertJson(['success' => true]);

        // 5. Change request with agent_code / agent_id rejected with 422
        $failChange = $this->postJson('/api/v1/agent/profile/requests', [
            'agent_id' => 'PAGMODIFIED',
            'reason' => 'Want a different agent ID',
        ], $this->headers());
        $failChange->assertStatus(422)
            ->assertJsonStructure(['message']);

        // 6. Valid change request succeeds with 201
        $okChange = $this->postJson('/api/v1/agent/profile/requests', [
            'name' => 'Alex J. Johnson',
            'phone' => '9876543219',
            'reason' => 'Corrected legal name spelling and updated SIM card.',
            'is_urgent' => true,
        ], $this->headers());
        $okChange->assertStatus(201)
            ->assertJsonPath('success', true);

        // 7. List change requests
        $reqsList = $this->getJson('/api/v1/agent/profile/requests', $this->headers());
        $reqsList->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    /**
     * Section 1 & 2: Status Gate Enforcement on Protected Endpoints
     */
    public function test_pending_agent_blocked_from_protected_endpoints(): void
    {
        $pendingToken = $this->pendingUser->createToken('pending-token')->plainTextToken;
        $pendingHeaders = [
            'Authorization' => 'Bearer '.$pendingToken,
            'Accept' => 'application/json',
        ];

        // 1. /dashboard -> 403
        $this->getJson('/api/v1/agent/dashboard', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 2. /leads -> 403
        $this->getJson('/api/v1/agent/leads', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 3. /downlines -> 403
        $this->getJson('/api/v1/agent/downlines', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 4. /commissions -> 403
        $this->getJson('/api/v1/agent/commissions', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 5. /career/evaluation -> 403
        $this->getJson('/api/v1/agent/career/evaluation', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 6. /notifications -> 403
        $this->getJson('/api/v1/agent/notifications', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 7. /profile -> 403
        $this->getJson('/api/v1/agent/profile', $pendingHeaders)
            ->assertStatus(403)
            ->assertJsonPath('status', 'pending');

        // 8. /auth/me allows pending agent to view own status profile for status-gate screen
        $this->getJson('/api/v1/agent/auth/me', $pendingHeaders)
            ->assertStatus(200)
            ->assertJsonPath('agent.status', 'pending');
    }
}
