<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentProfileChangeRequest;
use App\Models\AgentRank;
use App\Models\AgentTargetAssignment;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\PromotionRule;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StaffPosition;
use App\Models\User;
use App\Services\DashboardAnalyticsService;
use App\Services\SuperAdminMail\MimeMessageParser;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QaSuperAdminRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected AgentRank $rank;

    protected StaffPosition $position;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(
            ['slug' => 'super_admin'],
            ['name' => 'Super Admin', 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'QA Remediation Branch',
            'code' => 'BR_QA_'.uniqid(),
            'email' => 'branch_qa_'.uniqid().'@multicred.test',
            'is_active' => true,
        ]);

        $this->rank = AgentRank::create([
            'name' => 'QA Rank '.uniqid(),
            'code' => 'QA_RANK_'.strtoupper(uniqid()),
            'level' => ((int) (AgentRank::max('level') ?? 0)) + 1,
            'sort_order' => ((int) (AgentRank::max('sort_order') ?? 0)) + 1,
            'status' => 'active',
        ]);

        $this->position = StaffPosition::first() ?? StaffPosition::create([
            'name' => 'QA Position '.uniqid(),
            'code' => 'POS_QA_'.uniqid(),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'QA Super Admin',
            'email' => 'qa_sa_'.uniqid().'@multicred.test',
            'password' => Hash::make('password123'),
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);
        $this->superAdmin->load('roles');
    }

    public function test_mime_message_parser_strictly_sanitizes_html_and_rejects_dangerous_schemes(): void
    {
        $parser = new MimeMessageParser;

        $dirty = '<div onclick="alert(1)" style="color:#14532d;background:url(javascript:alert(2));width:expression(alert(3))">'
            .'<script>alert("xss")</script>'
            .'<style>body{background:url(evil)}</style>'
            .'<iframe src="https://evil.test" srcdoc="<script>alert(4)</script>"></iframe>'
            .'<svg onload="alert(5)"><circle/></svg>'
            .'<form action="/steal"><input name="x"></form>'
            .'<object data="evil.swf"></object>'
            .'<embed src="evil.swf">'
            .'<a href="&#x6a;avascript:alert(6)">bad1</a>'
            .'<a href="java&#x09;script:alert(61)">bad1b</a>'
            .'<a href="java%09script:alert(62)">bad1c</a>'
            .'<a href="vbscript:msgbox(1)">bad2</a>'
            .'<a href="data:text/html,<script>alert(7)</script>">bad3</a>'
            .'<a href="https://example.com/path">good</a>'
            .'<a href="mailto:test@example.com">mail</a>'
            .'<img src="data:image/svg+xml;base64,PHN2Zz4=" onerror="alert(8)">'
            .'<img src="https://example.com/logo.png" alt="Logo">'
            .'<p>Safe text</p>'
            .'</div>';

        $clean = $parser->sanitizeHtml($dirty);

        $this->assertStringNotContainsString('<script', strtolower($clean));
        $this->assertStringNotContainsString('<style', strtolower($clean));
        $this->assertStringNotContainsString('<iframe', strtolower($clean));
        $this->assertStringNotContainsString('<svg', strtolower($clean));
        $this->assertStringNotContainsString('<form', strtolower($clean));
        $this->assertStringNotContainsString('<object', strtolower($clean));
        $this->assertStringNotContainsString('<embed', strtolower($clean));
        $this->assertStringNotContainsString('onclick', strtolower($clean));
        $this->assertStringNotContainsString('onerror', strtolower($clean));
        $this->assertStringNotContainsString('srcdoc', strtolower($clean));
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringNotContainsString('vbscript:', strtolower($clean));
        $this->assertStringNotContainsString('data:', strtolower($clean));
        $this->assertStringNotContainsString('expression(', strtolower($clean));
        $this->assertStringContainsString('color: #14532d', $clean);
        $this->assertStringContainsString('href="https://example.com/path"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringContainsString('href="mailto:test@example.com"', $clean);
        $this->assertStringContainsString('src="https://example.com/logo.png"', $clean);
        $this->assertStringContainsString('<p>Safe text</p>', $clean);
    }

    public function test_supporting_link_rejects_unsafe_schemes_and_views_escape_legacy_links(): void
    {
        $agent = $this->createAgentUser();

        $this->actingAs($agent->user)
            ->post(route('superadmin.profile.request-change'), [
                'phone' => '9123400001',
                'reason' => 'Testing link validation',
                'supporting_link' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('supporting_link');

        $req = AgentProfileChangeRequest::create([
            'agent_id' => $agent->id,
            'user_id' => $agent->user_id,
            'phone' => '9123400001',
            'requested_changes' => [
                'phone' => ['field' => 'Mobile Number', 'old' => $agent->phone, 'new' => '9123400001'],
            ],
            'supporting_link' => 'javascript:alert(99)',
            'reason' => 'Legacy bad link',
            'status' => AgentProfileChangeRequest::STATUS_PENDING,
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-requests.index'))
            ->assertOk()
            ->assertDontSee('href="javascript:alert(99)"', false);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-requests.show', $req))
            ->assertOk()
            ->assertDontSee('href="javascript:alert(99)"', false);

        $this->actingAs($agent->user)
            ->get(route('superadmin.profile'))
            ->assertOk()
            ->assertDontSee('href="javascript:alert(99)"', false);
    }

    public function test_permissions_index_passes_unfiltered_groups_and_protects_slugs(): void
    {
        $corePerm = Permission::firstOrCreate(
            ['slug' => 'view-deposits'],
            ['name' => 'View Deposit Accounts', 'group' => 'deposits']
        );
        $customGroupPerm = Permission::create([
            'name' => 'QA Custom Action',
            'slug' => 'qa-custom-'.uniqid(),
            'group' => 'qa_unique_group',
        ]);

        $indexResp = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.permissions.index', ['group' => 'qa_unique_group']));

        $indexResp->assertOk();
        $indexResp->assertViewHas('groupedPermissions', fn ($g): bool => $g->has('qa_unique_group') && ! $g->has('deposits'));
        $indexResp->assertViewHas('allGroupedPermissions', fn ($g): bool => $g->has('qa_unique_group') && $g->has('deposits'));

        // Empty normalized slug rejected with 422 on JSON
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.permissions.store'), [
                'name' => '!!!',
                'slug' => '!!!',
                'group' => 'custom',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        // Duplicate normalized slug rejected
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.permissions.store'), [
                'name' => 'Duplicate Core',
                'slug' => 'VIEW DEPOSITS',
                'group' => 'deposits',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        // Staff allocation rejects unknown permission slugs
        $staff = $this->createStaffMember([$customGroupPerm->slug]);
        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.permissions.allocate-staff'), [
                'staff_id' => $staff->id,
                'permissions' => ['nonexistent-slug-xyz'],
            ])
            ->assertStatus(422);

        // Renaming custom slug rewrites staff JSON atomically
        $newSlug = 'qa-renamed-'.uniqid();
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.permissions.update', $customGroupPerm), [
                'name' => 'QA Custom Action Renamed',
                'slug' => $newSlug,
                'group' => 'qa_unique_group',
            ])
            ->assertRedirect(route('superadmin.permissions.index'));

        $this->assertContains($newSlug, $staff->fresh()->permissions);
        $this->assertNotContains($customGroupPerm->slug, $staff->fresh()->permissions);

        // Deleting core slug is blocked
        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.permissions.destroy', $corePerm))
            ->assertRedirect(route('superadmin.permissions.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('permissions', ['id' => $corePerm->id]);

        // Deleting custom slug prunes it from staff JSON
        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.permissions.destroy', $customGroupPerm))
            ->assertRedirect(route('superadmin.permissions.index'))
            ->assertSessionHas('success');
        $this->assertNotContains($newSlug, $staff->fresh()->permissions);

        // Seeding must not leave deprecated create-customers permission
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.permissions.seed'))
            ->assertRedirect(route('superadmin.permissions.index'));
        $this->assertDatabaseMissing('permissions', ['slug' => 'create-customers']);
    }

    public function test_agent_rank_code_preservation_sanitization_and_dependency_blocking(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.agent-ranks.store'), [
                'name' => 'Senior (Lead) Officer!',
                'sort_order' => 99,
                'status' => 'active',
            ])
            ->assertRedirect(route('superadmin.agent-ranks.index'));

        $created = AgentRank::where('name', 'Senior (Lead) Officer!')->firstOrFail();
        $this->assertSame('SENIOR_LEAD_OFFICER', $created->code);

        // Editing name preserves code
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.agent-ranks.update', $created), [
                'name' => 'Senior Executive Officer',
                'sort_order' => 99,
                'status' => 'active',
            ])
            ->assertRedirect(route('superadmin.agent-ranks.index'));

        $created->refresh();
        $this->assertSame('SENIOR_LEAD_OFFICER', $created->code);

        // Dependency checks block deletion when referenced by promotion_rules
        PromotionRule::create([
            'name' => 'QA Promo Rule '.uniqid(),
            'from_rank_id' => $this->rank->id,
            'to_rank_id' => $created->id,
            'min_team_deposit' => 100000,
            'min_individual_deposit' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.agent-ranks.destroy', $created))
            ->assertRedirect(route('superadmin.agent-ranks.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('ranks', ['id' => $created->id]);

        // Protected DEPUTY_DIRECTOR cannot be renamed in code or deleted
        $ddRank = AgentRank::firstOrCreate(
            ['code' => 'DEPUTY_DIRECTOR'],
            ['name' => 'Deputy Director', 'level' => 12, 'sort_order' => 12, 'status' => 'active']
        );

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.agent-ranks.update', $ddRank), [
                'name' => $ddRank->name,
                'code' => 'CHANGED_DD',
                'sort_order' => $ddRank->sort_order,
                'status' => 'active',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.agent-ranks.destroy', $ddRank))
            ->assertRedirect(route('superadmin.agent-ranks.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('ranks', ['id' => $ddRank->id]);
    }

    public function test_get_endpoints_are_read_only_and_storage_merge_preserves_newer_files(): void
    {
        $agent = $this->createAgentUser();
        $agent->user->update(['branch_id' => $this->branch->id]);

        $this->actingAs($agent->user)
            ->get(route('superadmin.profile'))
            ->assertOk();

        $this->assertSame($this->branch->id, $agent->user->fresh()->branch_id);

        $baseDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'qa_storage_remediation_'.uniqid('', true);
        $linkPath = $baseDir.DIRECTORY_SEPARATOR.'public_storage';
        $targetPath = $baseDir.DIRECTORY_SEPARATOR.'app_public';
        File::ensureDirectoryExists($targetPath);
        config()->set('filesystems.links', [$linkPath => $targetPath]);

        try {
            // GET must be strictly read-only
            $this->actingAs($this->superAdmin)
                ->getJson(route('superadmin.storage-link'))
                ->assertOk()
                ->assertJsonPath('results.0.status', 'missing');

            $this->assertFalse(is_link($linkPath) || file_exists($linkPath));
            $this->assertDatabaseMissing('audit_logs', [
                'user_id' => $this->superAdmin->id,
                'event' => 'storage_link_checked',
            ]);

            // POST replace_directory must preserve newer destination file and copy newer source file
            File::ensureDirectoryExists($linkPath);
            $olderSource = $linkPath.DIRECTORY_SEPARATOR.'keep-target.txt';
            $newerTarget = $targetPath.DIRECTORY_SEPARATOR.'keep-target.txt';
            File::put($olderSource, 'old-source-bytes');
            touch($olderSource, time() - 3600);
            File::put($newerTarget, 'new-target-bytes');
            touch($newerTarget, time());

            $newerSource = $linkPath.DIRECTORY_SEPARATOR.'take-source.txt';
            $olderTarget = $targetPath.DIRECTORY_SEPARATOR.'take-source.txt';
            File::put($olderTarget, 'old-target-bytes');
            touch($olderTarget, time() - 3600);
            File::put($newerSource, 'new-source-bytes');
            touch($newerSource, time());

            $this->actingAs($this->superAdmin)
                ->postJson(route('superadmin.storage-link'), ['replace_directory' => '1'])
                ->assertOk();

            $this->assertSame('new-target-bytes', File::get($newerTarget));
            $this->assertSame('new-source-bytes', File::get($olderTarget));
        } finally {
            if (is_link($linkPath)) {
                @unlink($linkPath);
            } elseif (windows_os() && is_dir($linkPath)) {
                @rmdir($linkPath);
            }
            if (is_dir($baseDir)) {
                File::deleteDirectory($baseDir);
            }
        }
    }

    public function test_profile_change_request_guards_email_uniqueness_transactions_and_deleted_agent_views(): void
    {
        $existingUser = User::create([
            'name' => 'Other User',
            'email' => 'taken_qa_'.uniqid().'@multicred.test',
            'password' => Hash::make('password123'),
        ]);
        $agent = $this->createAgentUser();

        // Submission rejects duplicate email
        $this->actingAs($agent->user)
            ->post(route('superadmin.profile.request-change'), [
                'email' => $existingUser->email,
                'reason' => 'Trying duplicate email',
            ])
            ->assertSessionHasErrors('email');

        // Model applyChanges also guards uniqueness inside transaction
        $conflictReq = AgentProfileChangeRequest::create([
            'agent_id' => $agent->id,
            'user_id' => $agent->user_id,
            'email' => $existingUser->email,
            'status' => AgentProfileChangeRequest::STATUS_PENDING,
        ]);

        try {
            $conflictReq->applyChanges($this->superAdmin);
            $this->fail('Expected DomainException for duplicate email.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('already registered', $e->getMessage());
        }
        $this->assertSame(AgentProfileChangeRequest::STATUS_PENDING, $conflictReq->fresh()->status);

        // Soft-deleted agent renders show view without HTTP 500 and approve returns redirect error
        $agent->delete();
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.agent-requests.show', $conflictReq))
            ->assertOk()
            ->assertSee('Agent Profile Unavailable / Archived');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.agent-requests.approve', $conflictReq))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_mail_delivery_send_bulk_requires_explicit_confirm_send_all(): void
    {
        Mail::fake();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.send-bulk'), [
                'dispatch_type' => 'due_reminders',
                'from_date' => Carbon::today()->toDateString(),
                'to_date' => Carbon::today()->addDays(7)->toDateString(),
            ])
            ->assertSessionHasErrors('deposit_ids');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.send-bulk'), [
                'dispatch_type' => 'due_reminders',
                'from_date' => Carbon::today()->toDateString(),
                'to_date' => Carbon::today()->addDays(7)->toDateString(),
                'confirm_send_all' => '1',
            ])
            ->assertRedirect();
    }

    public function test_dashboard_analytics_consistency_and_safe_advisor_avatar(): void
    {
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $namedAdmin = User::create([
            'name' => $this->branch->name.' Admin',
            'email' => 'legit_admin_'.uniqid().'@multicred.test',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $namedAdmin->roles()->attach($adminRole->id);

        $scheme = DepositScheme::create([
            'name' => 'QA FD Scheme',
            'code' => 'QFD_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 8.0,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $agent = $this->createAgentUser("O'Brien Advisor", $this->branch->id);
        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'QA Customer',
            'customer_type' => 'individual',
            'mobile' => '98'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        FinancialYear::query()->update(['is_current' => false]);
        $fy = FinancialYear::create([
            'name' => 'FY QA Current',
            'code' => 'FYQA_'.uniqid(),
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'is_current' => true,
            'status' => FinancialYear::STATUS_ACTIVE,
        ]);

        AgentTargetAssignment::create([
            'agent_id' => $agent->id,
            'financial_year_id' => $fy->id,
            'rank_id' => $this->rank->id,
            'total_deposit_target' => 500000,
            'fd_percentage' => 90,
            'rd_percentage' => 10,
            'effective_from' => $fy->start_date,
            'effective_to' => $fy->end_date,
            'status' => AgentTargetAssignment::STATUS_ACTIVE,
        ]);

        $approvedDeposit = Deposit::create([
            'deposit_number' => 'DEP_QA_APP_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 100000,
            'interest_rate' => 8.0,
            'maturity_date' => now()->addMonths(6)->toDateString(),
            'maturity_amount' => 108000,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => Deposit::STATUS_APPROVED,
            'created_by' => $this->superAdmin->id,
        ]);

        // Unpaid commission must not count in monthly outflows
        Commission::create([
            'commission_number' => 'COM_UNP_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $customer->id,
            'deposit_id' => $approvedDeposit->id,
            'period' => now()->format('Y-m'),
            'base_amount' => 100000,
            'rate' => 5,
            'calculated_amount' => 5000,
            'commission_amount' => 5000,
            'status' => Commission::STATUS_PENDING,
        ]);

        Commission::create([
            'commission_number' => 'COM_PAID_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $customer->id,
            'deposit_id' => $approvedDeposit->id,
            'period' => now()->format('Y-m'),
            'base_amount' => 100000,
            'rate' => 2,
            'calculated_amount' => 2000,
            'commission_amount' => 2000,
            'status' => Commission::STATUS_PAID,
            'payment_date' => now()->toDateString(),
        ]);

        // Prior-FY deposit must not count toward current-FY mobilization goal
        $oldDeposit = Deposit::create([
            'deposit_number' => 'DEP_QA_OLD_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 300000,
            'interest_rate' => 8.0,
            'maturity_date' => now()->addYear()->toDateString(),
            'maturity_amount' => 324000,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
        DB::table('deposits')->where('id', $oldDeposit->id)->update([
            'created_at' => now()->subYears(2),
            'deposit_date' => now()->subYears(2)->toDateString(),
        ]);

        $analytics = app(DashboardAnalyticsService::class);
        $treasury = $analytics->getTreasurySummary($this->branch->id);
        $this->assertSame(400000.0, $treasury['active_aum']);

        $goal = $analytics->getMobilizationGoal($this->branch->id);
        $this->assertSame(100000.0, $goal['achieved']);

        $trends = $analytics->getMonthlyCashflowTrends($this->branch->id, 1);
        $this->assertSame(2000.0, $trends[0]['commissions']);

        $response = $this->actingAs($this->superAdmin)->get(route('superadmin.dashboard'));
        $response->assertOk();
        $response->assertViewHas('topAgents', fn ($agents): bool => ! $agents->contains(fn (Agent $a): bool => $a->email === $this->superAdmin->email));
        $response->assertViewHas('stats', fn (array $s): bool => $s['branch_admins'] >= 1);
        $response->assertDontSee("innerText='O'", false);
    }

    public function test_blade_templates_avoid_unsafe_dom_sinks_and_global_submit_selector(): void
    {
        $toasts = File::get(resource_path('views/partials/toasts.blade.php'));
        $this->assertStringNotContainsString('toast.innerHTML', $toasts);

        $promoIndex = File::get(resource_path('views/superadmin/promotion-rules/index.blade.php'));
        $this->assertStringNotContainsString('chip.innerHTML', $promoIndex);

        foreach (['create', 'edit'] as $view) {
            $content = File::get(resource_path("views/superadmin/promotion-rules/{$view}.blade.php"));
            $this->assertStringNotContainsString('{!! json_encode($ranksList) !!}', $content);
            $this->assertStringContainsString('@json($ranksList)', $content);
            $this->assertStringNotContainsString("document.querySelector('button[type=\"submit\"]')", $content);
            $this->assertStringNotContainsString('toSelect.innerHTML', $content);
            $this->assertStringNotContainsString('helpTextEl.innerHTML', $content);
        }

        $mailView = File::get(resource_path('views/superadmin/mail/index.blade.php'));
        $this->assertStringContainsString('function sanitizeEmailHtml(', $mailView);
        $this->assertStringContainsString('sanitizeEmailHtml(prefill.body_html', $mailView);
        $this->assertStringContainsString('sanitizeEmailHtml(msg.html)', $mailView);
    }

    private function createAgentUser(string $name = 'QA Agent', ?int $branchId = null): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::create([
            'name' => $name,
            'email' => 'qa_agent_'.uniqid().'@multicred.test',
            'password' => Hash::make('password123'),
            'branch_id' => $branchId,
        ]);
        $user->roles()->attach($agentRole->id);
        $user->load('roles');

        $code = 'QAAG'.rand(10000, 99999);

        return Agent::create([
            'user_id' => $user->id,
            'name' => $name,
            'email' => $user->email,
            'phone' => '98'.rand(10000000, 99999999),
            'agent_id' => $code,
            'member_code' => $code,
            'branch_id' => $branchId,
            'rank_id' => $this->rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function createStaffMember(array $permissions): Staff
    {
        $staffRole = Role::firstOrCreate(['slug' => 'staff'], ['name' => 'Staff', 'status' => 'active']);
        $user = User::create([
            'name' => 'QA Staff',
            'email' => 'qa_staff_'.uniqid().'@multicred.test',
            'password' => Hash::make('password123'),
            'branch_id' => $this->branch->id,
        ]);
        $user->roles()->attach($staffRole->id);

        $code = 'QASTF'.rand(1000, 9999);

        return Staff::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'employee_id' => $code,
            'staff_code' => $code,
            'email' => $user->email,
            'phone' => '97'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'position_id' => $this->position->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'permissions' => $permissions,
        ]);
    }
}
