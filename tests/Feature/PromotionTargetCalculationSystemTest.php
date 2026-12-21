<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AgentPromotionHistory;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\CollectionPayment;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\PromotionAdjustment;
use App\Models\PromotionContribution;
use App\Models\PromotionRankTarget;
use App\Models\PromotionRequest;
use App\Models\PromotionSchemeWeightage;
use App\Models\Role;
use App\Models\User;
use App\Services\CareerPerformanceService;
use App\Services\PromotionTargetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PromotionTargetCalculationSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected PromotionTargetService $service;

    protected CareerPerformanceService $careerService;

    protected User $superAdmin;

    protected Branch $branchA;

    protected Branch $branchB;

    protected CareerLevel $rank1;

    protected CareerLevel $rank2;

    protected CareerLevel $rank11;

    protected CareerLevel $rank12;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(PromotionTargetService::class);
        $this->careerService = app(CareerPerformanceService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);

        $this->branchA = Branch::firstOrCreate(['code' => 'BR_PTS_A'], ['name' => 'Promo Test Branch A', 'is_active' => true]);
        $this->branchB = Branch::firstOrCreate(['code' => 'BR_PTS_B'], ['name' => 'Promo Test Branch B', 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin PTS',
            'email' => 'sa_pts_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->rank1 = CareerLevel::where('level', 1)->firstOrFail();
        $this->rank2 = CareerLevel::where('level', 2)->firstOrFail();
        $this->rank11 = CareerLevel::where('level', 11)->firstOrFail();
        $this->rank12 = CareerLevel::where('level', 12)->firstOrFail();

        // Ensure clean deterministic policy for tests inside transaction
        $this->setSetting('career.composition_enabled', '1', 'boolean');
        $this->setSetting('career.composition_basis', 'weighted', 'string');
        $this->setSetting('career.composition_mode', 'minimum', 'string');
        $this->setSetting('career.rd_calculation_basis', 'contracted_amount', 'string');
        $this->setSetting('career.contribution_scope', 'both', 'string');
        $this->setSetting('career.require_payment_verification', '1', 'boolean');
        $this->setSetting('career.require_converted_lead', '0', 'boolean');
        $this->setSetting('career.auto_promotion_enabled', '0', 'boolean');
        $this->setSetting('career.downline_max_depth', '', 'string');
    }

    protected function setSetting(string $key, string $value, string $type): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'type' => $type, 'group' => 'career', 'updated_at' => now()]
        );
    }

    protected function makeAgent(string $name, CareerLevel $rank, Branch $branch, ?Agent $parent = null, string $status = 'active'): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::create([
            'name' => $name,
            'email' => 'agt_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $user->roles()->attach($agentRole->id);

        return Agent::create([
            'user_id' => $user->id,
            'member_code' => 'PTS'.rand(100000, 999999),
            'agent_id' => 'PTS'.rand(100000, 999999),
            'name' => $name,
            'email' => $user->email,
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'parent_agent_id' => $parent?->id,
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => $status,
        ]);
    }

    protected function makeDeposit(
        Agent $agent,
        string $schemeCode,
        float $amount,
        string $status = Deposit::STATUS_ACTIVE,
        bool $verified = true,
        ?string $leadStatus = Lead::STATUS_CONVERTED,
        ?string $customSchemeType = null,
        ?int $customTenureYears = null
    ): Deposit {
        $scheme = DepositScheme::where('code', $schemeCode)->first();
        if (! $scheme) {
            $schemeType = $customSchemeType ?? (str_starts_with($schemeCode, 'RD') ? 'RD' : 'FD');
            $tenure = $customTenureYears ?? (preg_match('/^(?:FD|RD)(\d+)Y$/i', $schemeCode, $m) ? (int) $m[1] : 1);
            $scheme = DepositScheme::create([
                'name' => "Test {$schemeCode} ".uniqid(),
                'code' => $schemeCode,
                'scheme_type' => $schemeType,
                'min_amount' => '100.00',
                'max_amount' => '50000000.00',
                'tenure' => $tenure,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'interest_rate' => '8.00',
                'collection_frequency' => $schemeType === 'RD' ? DepositScheme::FREQ_MONTHLY : DepositScheme::FREQ_ONE_TIME,
                'status' => DepositScheme::STATUS_ACTIVE,
                'created_by' => $this->superAdmin->id,
            ]);
        }

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Cust '.uniqid(),
            'customer_type' => 'individual',
            'mobile' => '91'.rand(10000000, 99999999),
            'branch_id' => $agent->branch_id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $lead = null;
        if ($leadStatus !== null) {
            $lead = Lead::create([
                'branch_id' => $agent->branch_id,
                'agent_id' => $agent->id,
                'name' => $customer->name,
                'mobile' => $customer->mobile,
                'interested_scheme_id' => $scheme->id,
                'expected_amount' => $amount,
                'status' => $leadStatus,
                'converted_customer_id' => $leadStatus === Lead::STATUS_CONVERTED ? $customer->id : null,
                'converted_at' => $leadStatus === Lead::STATUS_CONVERTED ? now() : null,
                'created_by' => $agent->user_id,
            ]);
        }

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_PTS_'.uniqid(),
            'customer_id' => $customer->id,
            'lead_id' => $lead?->id,
            'agent_id' => $agent->id,
            'branch_id' => $agent->branch_id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'amount' => $amount,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => $scheme->tenure,
            'tenure_unit' => $scheme->tenure_unit,
            'interest_rate' => $scheme->interest_rate,
            'maturity_date' => now()->addYears((int) $scheme->tenure)->toDateString(),
            'maturity_amount' => $amount * 1.15,
            'status' => $status,
            'approved_by' => $verified ? $this->superAdmin->id : null,
            'approved_at' => $verified ? now() : null,
            'verified_by' => $verified ? $this->superAdmin->id : null,
            'verified_at' => $verified ? now() : null,
        ]);

        return $deposit->fresh(['scheme', 'customer', 'agent', 'lead']);
    }

    public function test_all_standard_fd_and_rd_weightages_resolve_accurately(): void
    {
        $agent = $this->makeAgent('Weight Agent', $this->rank1, $this->branchA);

        $cases = [
            ['FD1Y', '20.0000', '20000.00'],
            ['FD2Y', '30.0000', '30000.00'],
            ['FD3Y', '40.0000', '40000.00'],
            ['FD5Y', '80.0000', '80000.00'],
            ['FD6Y', '80.0000', '80000.00'],
            ['RD1Y', '20.0000', '20000.00'],
            ['RD2Y', '30.0000', '30000.00'],
            ['RD3Y', '40.0000', '40000.00'],
            ['RD5Y', '80.0000', '80000.00'],
            ['RD6Y', '80.0000', '80000.00'],
            ['RD7Y', '90.0000', '90000.00'],
        ];

        foreach ($cases as [$code, $expectedPct, $expectedCredit]) {
            $deposit = $this->makeDeposit($agent, $code, 100000.00);
            $res = $this->service->resolveWeightage($deposit, $this->rank2);
            $this->assertTrue($res['is_configured'], "{$code} must be configured");
            $this->assertSame($expectedPct, $res['weightage_percentage'], "{$code} weightage mismatch");
            $this->assertSame($expectedCredit, $this->service->calculateWeightedCredit('100000.00', $res['weightage_percentage']));
            // Verify actual deposit balance & maturity amount remain completely untouched
            $this->assertEquals(100000.00, (float) $deposit->amount);
            $this->assertEquals(115000.00, (float) $deposit->maturity_amount);
        }

        // Unconfigured 7Y FD must NOT invent a weightage
        $fd7Unconfigured = $this->makeDeposit($agent, 'FD7Y_UNCONF_'.uniqid(), 100000.00, Deposit::STATUS_ACTIVE, true, Lead::STATUS_CONVERTED, 'FD', 7);
        $unconf = $this->service->resolveWeightage($fd7Unconfigured, $this->rank2);
        $this->assertFalse($unconf['is_configured']);
        $this->assertSame('0.0000', $unconf['weightage_percentage']);
    }

    public function test_section_6_calculation_example_matches_exact_totals(): void
    {
        $agent = $this->makeAgent('Example Agent', $this->rank1, $this->branchA);

        // Configure rank target explicitly to ₹5,00,000 for exact Section 6 verification
        $this->service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 500000,
            'mandatory_fd_percentage' => 90,
            'mandatory_rd_percentage' => 10,
            'composition_enabled' => true,
            'composition_basis' => 'weighted',
            'composition_mode' => 'minimum',
            'rd_calculation_basis' => 'contracted_amount',
            'contribution_scope' => 'personal',
            'carry_forward_mode' => 'full',
            'require_payment_verification' => true,
            'require_converted_lead' => true,
            'auto_promote' => false,
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        $d1 = $this->makeDeposit($agent, 'FD1Y', 100000); // 20% = 20,000
        $d2 = $this->makeDeposit($agent, 'FD3Y', 200000); // 40% = 80,000
        $d3 = $this->makeDeposit($agent, 'FD5Y', 100000); // 80% = 80,000
        $d4 = $this->makeDeposit($agent, 'RD7Y', 50000);  // 90% = 45,000

        foreach ([$d1, $d2, $d3, $d4] as $dep) {
            $this->service->recordContributionForDeposit($dep, $this->superAdmin, false);
        }

        $progress = $this->service->recalculateAgentProgress($agent, null, false);

        $this->assertSame('450000.00', (string) $progress->total_actual_deposit_amount);
        $this->assertSame('225000.00', (string) $progress->total_achieved_amount);
        $this->assertSame('275000.00', (string) $progress->remaining_target_amount);
        $this->assertSame('45.0000', (string) $progress->progress_percentage);
        $this->assertSame('180000.00', (string) $progress->fd_weighted_amount);
        $this->assertSame('45000.00', (string) $progress->rd_weighted_amount);
        $this->assertSame(4, $progress->eligible_lead_count);
    }

    public function test_deputy_director_rank_12_special_overrides_apply_with_standard_fallback(): void
    {
        $zdm = $this->makeAgent('ZDM Candidate', $this->rank11, $this->branchA);

        $fd1 = $this->makeDeposit($zdm, 'FD1Y', 100000);
        $fd2 = $this->makeDeposit($zdm, 'FD2Y', 100000);
        $fd3 = $this->makeDeposit($zdm, 'FD3Y', 100000);
        $fd5 = $this->makeDeposit($zdm, 'FD5Y', 100000);
        $rd7 = $this->makeDeposit($zdm, 'RD7Y', 100000);

        $r1 = $this->service->resolveWeightage($fd1, $this->rank12);
        $r2 = $this->service->resolveWeightage($fd2, $this->rank12);
        $r3 = $this->service->resolveWeightage($fd3, $this->rank12);
        $r5 = $this->service->resolveWeightage($fd5, $this->rank12);
        $r7 = $this->service->resolveWeightage($rd7, $this->rank12);

        $this->assertTrue($r1['is_rank_override']);
        $this->assertSame('20.0000', $r1['weightage_percentage']);
        $this->assertTrue($r2['is_rank_override']);
        $this->assertSame('40.0000', $r2['weightage_percentage']);
        $this->assertTrue($r3['is_rank_override']);
        $this->assertSame('50.0000', $r3['weightage_percentage']);

        // Remaining tenures inherit standard rules
        $this->assertFalse($r5['is_rank_override']);
        $this->assertSame('80.0000', $r5['weightage_percentage']);
        $this->assertFalse($r7['is_rank_override']);
        $this->assertSame('90.0000', $r7['weightage_percentage']);
    }

    public function test_ineligible_deposits_and_duplicate_leads_are_excluded(): void
    {
        $agent = $this->makeAgent('Eligibility Agent', $this->rank1, $this->branchA);

        $pendingDep = $this->makeDeposit($agent, 'FD3Y', 100000, Deposit::STATUS_PENDING_APPROVAL, false, Lead::STATUS_NEW);
        $rejectedDep = $this->makeDeposit($agent, 'FD3Y', 100000, Deposit::STATUS_REJECTED, false, Lead::STATUS_NOT_INTERESTED);
        $unverifiedDep = $this->makeDeposit($agent, 'FD3Y', 100000, Deposit::STATUS_ACTIVE, false, Lead::STATUS_CONVERTED);
        $validDep = $this->makeDeposit($agent, 'FD3Y', 100000, Deposit::STATUS_ACTIVE, true, Lead::STATUS_CONVERTED);

        $this->assertCount(0, $this->service->recordContributionForDeposit($pendingDep, $this->superAdmin, false));
        $this->assertCount(0, $this->service->recordContributionForDeposit($rejectedDep, $this->superAdmin, false));
        $this->assertCount(0, $this->service->recordContributionForDeposit($unverifiedDep, $this->superAdmin, false));

        // Record valid deposit twice (must never duplicate)
        $first = $this->service->recordContributionForDeposit($validDep, $this->superAdmin, false);
        $second = $this->service->recordContributionForDeposit($validDep, $this->superAdmin, false);

        $this->assertCount(1, $first);
        $this->assertCount(0, $second);
        $this->assertSame(1, PromotionContribution::where('deposit_id', $validDep->id)->where('agent_id', $agent->id)->count());
    }

    public function test_rd_verified_installments_basis_respects_partial_payments(): void
    {
        $agent = $this->makeAgent('RD Partial Agent', $this->rank1, $this->branchA);

        $this->service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 100000,
            'mandatory_fd_percentage' => 90,
            'mandatory_rd_percentage' => 10,
            'composition_enabled' => false,
            'rd_calculation_basis' => PromotionRankTarget::RD_BASIS_VERIFIED_INSTALLMENTS,
            'contribution_scope' => 'personal',
            'require_payment_verification' => true,
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        $rdDeposit = $this->makeDeposit($agent, 'RD3Y', 50000, Deposit::STATUS_ACTIVE, true, Lead::STATUS_CONVERTED);

        // No verified installments yet -> 0 contribution
        $this->service->recordContributionForDeposit($rdDeposit, $this->superAdmin, false);
        $this->assertSame(0, PromotionContribution::where('deposit_id', $rdDeposit->id)->where('status', 'credited')->count());

        // Add verified installment of ₹10,000 -> 40% of ₹10,000 = ₹4,000
        $coll = DepositCollection::create([
            'deposit_id' => $rdDeposit->id,
            'customer_id' => $rdDeposit->customer_id,
            'branch_id' => $rdDeposit->branch_id,
            'agent_id' => $agent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 10000,
            'paid_amount' => 10000,
            'collection_date' => now()->toDateString(),
            'status' => DepositCollection::STATUS_PAID,
            'verification_status' => DepositCollection::VERIFY_VERIFIED,
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);
        CollectionPayment::create([
            'deposit_collection_id' => $coll->id,
            'deposit_id' => $rdDeposit->id,
            'customer_id' => $rdDeposit->customer_id,
            'branch_id' => $rdDeposit->branch_id,
            'agent_id' => $agent->id,
            'amount' => 10000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'CASH',
            'collected_by' => $this->superAdmin->id,
        ]);

        $this->service->recordContributionForDeposit($rdDeposit, $this->superAdmin, false);
        $contrib = PromotionContribution::where('deposit_id', $rdDeposit->id)->where('agent_id', $agent->id)->where('status', 'credited')->firstOrFail();
        $this->assertSame('10000.00', (string) $contrib->eligible_deposit_amount);
        $this->assertSame('4000.00', (string) $contrib->credited_amount);
    }

    public function test_personal_and_downline_contribution_with_depth_limit(): void
    {
        $top = $this->makeAgent('Top Upline', $this->rank1, $this->branchA);
        $mid = $this->makeAgent('Mid Upline', $this->rank1, $this->branchA, $top);
        $leaf = $this->makeAgent('Leaf Agent', $this->rank1, $this->branchA, $mid);

        // Configure max depth = 1 so ONLY direct parent ($mid) receives downline credit, NOT $top
        $this->service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 200000,
            'mandatory_fd_percentage' => 90,
            'mandatory_rd_percentage' => 10,
            'contribution_scope' => 'both',
            'downline_max_depth' => 1,
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        $deposit = $this->makeDeposit($leaf, 'FD5Y', 100000); // 80% = 80,000
        $this->service->recordContributionForDeposit($deposit, $this->superAdmin, false);

        $this->assertDatabaseHas('promotion_contributions', [
            'deposit_id' => $deposit->id,
            'agent_id' => $leaf->id,
            'contribution_type' => 'personal',
            'downline_depth' => 0,
            'credited_amount' => '80000.00',
        ]);
        $this->assertDatabaseHas('promotion_contributions', [
            'deposit_id' => $deposit->id,
            'agent_id' => $mid->id,
            'contribution_type' => 'downline',
            'downline_depth' => 1,
            'credited_amount' => '80000.00',
        ]);
        $this->assertDatabaseMissing('promotion_contributions', [
            'deposit_id' => $deposit->id,
            'agent_id' => $top->id,
        ]);
    }

    public function test_post_promotion_reversal_flags_review_without_auto_downgrade(): void
    {
        $agent = $this->makeAgent('Reversal Review Agent', $this->rank1, $this->branchA);
        $deposit = $this->makeDeposit($agent, 'FD5Y', 100000);
        $this->service->recordContributionForDeposit($deposit, $this->superAdmin, false);

        $req = PromotionRequest::create([
            'agent_id' => $agent->id,
            'branch_id' => $agent->branch_id,
            'current_level_id' => $this->rank1->id,
            'proposed_level_id' => $this->rank2->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PROMOTED,
            'requested_by' => $this->superAdmin->id,
            'reviewed_by' => $this->superAdmin->id,
            'reviewed_at' => now(),
            'promoted_at' => now(),
        ]);

        $this->service->finalizePromotion($agent, $req, null, $this->superAdmin);
        $agent->update(['rank_id' => $this->rank2->id]);

        // Now reverse deposit after promotion
        $this->service->reverseDepositContributions($deposit, 'Customer cheque bounced', $this->superAdmin);

        // Agent must NOT be automatically downgraded
        $agent->refresh();
        $this->assertSame($this->rank2->id, $agent->rank_id);

        $contrib = PromotionContribution::where('deposit_id', $deposit->id)->where('agent_id', $agent->id)->firstOrFail();
        $this->assertSame('reversed', $contrib->status);
        $this->assertTrue($contrib->requires_post_promotion_review);
        $this->assertSame('pending', $contrib->post_promotion_review_status);

        $this->assertDatabaseHas('agent_promotion_history', [
            'agent_id' => $agent->id,
            'action' => AgentPromotionHistory::ACTION_REVERSAL_REVIEW,
        ]);

        // Resolve keeping rank
        $this->service->resolvePostPromotionReview($contrib, PromotionContribution::REVIEW_KEPT_RANK, 'Approved waiver by board', $this->superAdmin);
        $contrib->refresh();
        $this->assertSame(PromotionContribution::REVIEW_KEPT_RANK, $contrib->post_promotion_review_status);
        $this->assertSame($this->rank2->id, $agent->fresh()->rank_id);
    }

    public function test_rule_versioning_does_not_modify_finalized_historical_contributions(): void
    {
        $agent = $this->makeAgent('Version Safe Agent', $this->rank1, $this->branchA);
        $deposit = $this->makeDeposit($agent, 'FD3Y', 100000); // v1 = 40% = 40,000
        $this->service->recordContributionForDeposit($deposit, $this->superAdmin, false);

        $req = PromotionRequest::create([
            'agent_id' => $agent->id,
            'branch_id' => $agent->branch_id,
            'current_level_id' => $this->rank1->id,
            'proposed_level_id' => $this->rank2->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PROMOTED,
            'requested_by' => $this->superAdmin->id,
            'promoted_at' => now(),
        ]);
        $this->service->finalizePromotion($agent, $req, null, $this->superAdmin);

        // Ensure a v1 scheme-specific weightage exists when testing against a DB without pre-seeded scheme rows
        if (! PromotionSchemeWeightage::whereNull('target_rank_id')->where('deposit_scheme_id', $deposit->deposit_scheme_id)->exists()) {
            $this->service->createNewWeightageVersion([
                'target_rank_id' => null,
                'deposit_scheme_id' => $deposit->deposit_scheme_id,
                'scheme_type' => 'FD',
                'tenure_years' => 3,
                'weightage_percentage' => 40,
                'effective_from' => now()->subMonth()->toDateString(),
                'notes' => 'Initial v1 baseline',
            ], $this->superAdmin);
        }

        // Super Admin creates v2 changing FD3Y from 40% to 55%
        $v2 = $this->service->createNewWeightageVersion([
            'target_rank_id' => null,
            'deposit_scheme_id' => $deposit->deposit_scheme_id,
            'scheme_type' => 'FD',
            'tenure_years' => 3,
            'weightage_percentage' => 55,
            'effective_from' => now()->toDateString(),
            'notes' => 'Mid-year revision',
        ], $this->superAdmin);

        $this->assertSame(2, $v2->rule_version);

        // Finalized historical record stays at 40% / ₹40,000 / v1
        $historic = PromotionContribution::where('deposit_id', $deposit->id)->where('agent_id', $agent->id)->firstOrFail();
        $this->assertTrue($historic->is_finalized);
        $this->assertSame('40.0000', (string) $historic->weightage_percentage);
        $this->assertSame('40000.00', (string) $historic->credited_amount);
        $this->assertSame(1, (int) $historic->rule_version);
    }

    public function test_manual_adjustment_requires_reason_and_supports_reversal(): void
    {
        $agent = $this->makeAgent('Adjustment Agent', $this->rank1, $this->branchA);

        try {
            $this->service->applyManualAdjustment($agent, 'general', 'credit', 5000, '   ', $this->superAdmin);
            $this->fail('Expected ValidationException for empty reason');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $adj = $this->service->applyManualAdjustment($agent, 'fd', 'credit', 25000, 'Special festival campaign bonus', $this->superAdmin);
        $progressAfter = $this->service->recalculateAgentProgress($agent, null, false);
        $this->assertSame('25000.00', (string) $progressAfter->manual_adjustment_amount);
        $this->assertSame('25000.00', (string) $progressAfter->total_achieved_amount);

        $this->service->reverseManualAdjustment($adj, 'Entered in error', $this->superAdmin);
        $progressReversed = $this->service->recalculateAgentProgress($agent, null, false);
        $this->assertSame('0.00', (string) $progressReversed->manual_adjustment_amount);
        $this->assertSame(PromotionAdjustment::STATUS_REVERSED, $adj->fresh()->status);
    }

    public function test_milestone_notifications_never_duplicate(): void
    {
        $agent = $this->makeAgent('Milestone Agent', $this->rank1, $this->branchA);

        $this->service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 100000,
            'composition_enabled' => false,
            'contribution_scope' => 'personal',
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        // ₹1,00,000 FD5Y = 80% = ₹80,000 -> triggers 50% and 75% milestones!
        $deposit = $this->makeDeposit($agent, 'FD5Y', 100000);
        $this->service->recordContributionForDeposit($deposit, $this->superAdmin, true);
        // Recalculate again repeatedly -> must NOT duplicate milestone alerts
        $this->service->recalculateAgentProgress($agent, null, true);
        $this->service->recalculateAgentProgress($agent, null, true);

        $this->assertSame(1, AgentNotification::where('agent_id', $agent->id)->where('type', 'promotion_milestone_50')->count());
        $this->assertSame(1, AgentNotification::where('agent_id', $agent->id)->where('type', 'promotion_milestone_75')->count());
        $this->assertSame(0, AgentNotification::where('agent_id', $agent->id)->where('type', 'promotion_milestone_100')->count());
    }

    public function test_admin_pages_exports_and_mobile_api_endpoints_work_end_to_end(): void
    {
        $agent = $this->makeAgent('API Agent', $this->rank1, $this->branchA);
        $deposit = $this->makeDeposit($agent, 'FD3Y', 100000);
        $this->service->recordContributionForDeposit($deposit, $this->superAdmin, false);

        // Super Admin management screens & exports
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.weightages'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.targets'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.agents.show', $agent))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.reversals'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.history'))->assertOk();

        $csvRes = $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.export.csv'));
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('content-type'));

        $pdfRes = $this->actingAs($this->superAdmin)->get(route('superadmin.promotion-management.export.pdf'));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

        // Reset web guard so Sanctum authenticates strictly via the agent Bearer token
        $this->app['auth']->forgetGuards();

        // Mobile Agent API
        $token = $agent->user->createToken('test-promo')->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->getJson('/api/v1/agent/career/promotion-progress', $headers)
            ->assertOk()
            ->assertJsonPath('total_achieved_amount', 40000)
            ->assertJsonPath('eligible_lead_count', 1)
            ->assertJsonStructure([
                'agent_id',
                'period_key',
                'rule_version',
                'current_rank',
                'next_rank',
                'required_target_amount',
                'total_achieved_amount',
                'remaining_target_amount',
                'progress_percentage',
                'composition',
                'scheme_breakdown',
                'pending_requirements',
            ]);

        $this->getJson('/api/v1/agent/career/promotion-contributions', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.applied_weightage_percentage', 40)
            ->assertJsonPath('data.0.credited_amount', 40000)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_non_super_admin_cannot_access_promotion_management_admin_routes(): void
    {
        $agent = $this->makeAgent('Regular Agent', $this->rank1, $this->branchA);

        $this->actingAs($agent->user)
            ->get(route('superadmin.promotion-management.index'))
            ->assertStatus(403);
    }
}
