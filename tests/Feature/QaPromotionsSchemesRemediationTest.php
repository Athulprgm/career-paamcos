<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeInterestRate;
use App\Models\Lead;
use App\Models\PromotionAdjustment;
use App\Models\PromotionContribution;
use App\Models\PromotionRankTarget;
use App\Models\PromotionRequest;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CareerPerformanceService;
use App\Services\FdCommissionSchemeService;
use App\Services\PromotionTargetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QaPromotionsSchemesRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected AgentRank $agentRank1;

    protected AgentRank $agentRank2;

    protected CareerLevel $rank1;

    protected CareerLevel $rank2;

    protected CareerLevel $rank3;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::create([
            'name' => 'QA Super Admin',
            'email' => 'qa_sa_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_QA_DOMC'],
            ['name' => 'QA Domain C Branch', 'is_active' => true]
        );

        $this->agentRank1 = AgentRank::firstOrCreate(
            ['level' => 1],
            ['code' => 'QA_R1', 'name' => 'QA Rank 1', 'sort_order' => 1, 'status' => 'active']
        );
        $this->agentRank2 = AgentRank::firstOrCreate(
            ['level' => 2],
            ['code' => 'QA_R2', 'name' => 'QA Rank 2', 'sort_order' => 2, 'status' => 'active']
        );

        $this->rank1 = CareerLevel::where('level', 1)->firstOrFail();
        $this->rank2 = CareerLevel::where('level', 2)->firstOrFail();
        $this->rank3 = CareerLevel::where('level', 3)->firstOrFail();
    }

    protected function makeAgent(CareerLevel $rank): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::create([
            'name' => 'QA Agent '.uniqid(),
            'email' => 'qa_agent_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $user->roles()->attach($agentRole->id);

        return Agent::create([
            'user_id' => $user->id,
            'member_code' => 'QAC'.rand(100000, 999999),
            'agent_id' => 'QAC'.rand(100000, 999999),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '98'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => 'active',
        ]);
    }

    protected function makeScheme(array $overrides = []): DepositScheme
    {
        return DepositScheme::create(array_merge([
            'name' => 'QA Scheme '.uniqid(),
            'code' => 'QA'.strtoupper(substr(uniqid(), -8)),
            'scheme_type' => DepositScheme::TYPE_FD,
            'min_amount' => 1000,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'senior_citizen_extra_rate' => 0.50,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'status' => DepositScheme::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ], $overrides));
    }

    protected function makeDeposit(Agent $agent, DepositScheme $scheme, float $amount): Deposit
    {
        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'QA Customer '.uniqid(),
            'customer_type' => 'individual',
            'mobile' => '97'.rand(10000000, 99999999),
            'branch_id' => $agent->branch_id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $lead = Lead::create([
            'branch_id' => $agent->branch_id,
            'agent_id' => $agent->id,
            'name' => $customer->name,
            'mobile' => $customer->mobile,
            'interested_scheme_id' => $scheme->id,
            'expected_amount' => $amount,
            'status' => Lead::STATUS_CONVERTED,
            'converted_customer_id' => $customer->id,
            'converted_at' => now(),
            'created_by' => $agent->user_id,
        ]);

        return Deposit::create([
            'deposit_number' => 'DEP_QA_'.uniqid(),
            'customer_id' => $customer->id,
            'lead_id' => $lead->id,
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
            'maturity_date' => now()->addYears(max(1, (int) $scheme->tenure))->toDateString(),
            'status' => Deposit::STATUS_ACTIVE,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);
    }

    /**
     * BUG-0041: Reversals dropdown must submit PromotionContribution::REVIEW_DEDUCTED.
     */
    public function test_bug_0041_reversals_view_uses_review_deducted_constant(): void
    {
        $agent = $this->makeAgent($this->rank1);
        $scheme = $this->makeScheme();
        $deposit = $this->makeDeposit($agent, $scheme, 50000);

        PromotionContribution::create([
            'contribution_number' => 'PC-QA-REV-'.uniqid(),
            'agent_id' => $agent->id,
            'source_agent_id' => $agent->id,
            'downline_depth' => 0,
            'contribution_type' => PromotionContribution::TYPE_PERSONAL,
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'branch_id' => $agent->branch_id,
            'deposit_scheme_id' => $scheme->id,
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure_years' => 1,
            'tenure_months' => 12,
            'current_rank_id' => $this->rank1->id,
            'target_rank_id' => $this->rank2->id,
            'original_deposit_amount' => 50000,
            'eligible_deposit_amount' => 50000,
            'weightage_percentage' => 100,
            'credited_amount' => 50000,
            'transaction_date' => now()->toDateString(),
            'period_key' => 'ALL',
            'idempotency_key' => 'qa-rev-'.uniqid(),
            'status' => PromotionContribution::STATUS_REVERSED,
            'is_finalized' => true,
            'requires_post_promotion_review' => true,
            'post_promotion_review_status' => PromotionContribution::REVIEW_PENDING,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.promotion-management.reversals'));

        $response->assertOk();
        $response->assertSee('value="'.PromotionContribution::REVIEW_DEDUCTED.'"', false);
        $response->assertDontSee('value="deduct_next_cycle"', false);
    }

    /**
     * BUG-0035: Regular/spot rate calculation, negative rejection, and combined 100% cap.
     */
    public function test_bug_0035_commission_totals_and_combined_caps_are_enforced(): void
    {
        $service = app(FdCommissionSchemeService::class);

        $total = $service->calculateTotalCommission([
            [
                'rank_id' => $this->agentRank1->id,
                'is_eligible' => true,
                'regular_commission_rate' => 4.25,
                'spot_commission_rate' => 1.75,
            ],
        ]);
        $this->assertSame(6.00, $total);

        $this->expectException(ValidationException::class);
        $service->calculateTotalCommission([
            [
                'rank_id' => $this->agentRank1->id,
                'is_eligible' => true,
                'regular_commission_rate' => -1.00,
                'spot_commission_rate' => 0.00,
            ],
        ]);
    }

    /**
     * BUG-0035: Multi-year years_data must enforce combined regular + spot <= 100% and non-negative rates.
     */
    public function test_bug_0035_years_data_rejects_combined_over_100_and_negative_rates(): void
    {
        $combinedOver100 = json_encode([
            '1' => [
                ['rank_id' => $this->agentRank1->id, 'eligible' => true, 'pct' => 60, 'spot_pct' => 50],
            ],
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.fd-commissions.store'), [
                'name' => 'Over 100 Combined Scheme',
                'code' => 'OVR'.rand(1000, 9999),
                'scheme_type' => DepositScheme::TYPE_FD,
                'interest_rate' => 7.50,
                'tenure' => 1,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'status' => DepositScheme::STATUS_ACTIVE,
                'years_data' => $combinedOver100,
                'ranks' => [
                    ['rank_id' => $this->agentRank1->id, 'is_eligible' => 1, 'commission_percentage' => 10],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ranks']);

        $negativeSpot = json_encode([
            '1' => [
                ['rank_id' => $this->agentRank1->id, 'eligible' => true, 'pct' => 5, 'spot_pct' => -2],
            ],
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('superadmin.fd-commissions.store'), [
                'name' => 'Negative Spot Scheme',
                'code' => 'NGS'.rand(1000, 9999),
                'scheme_type' => DepositScheme::TYPE_FD,
                'interest_rate' => 7.50,
                'tenure' => 1,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'status' => DepositScheme::STATUS_ACTIVE,
                'years_data' => $negativeSpot,
                'ranks' => [
                    ['rank_id' => $this->agentRank1->id, 'is_eligible' => 1, 'commission_percentage' => 5],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ranks']);
    }

    /**
     * BUG-0057: Invalid years_data JSON or non-existent rank_id returns HTTP 422 instead of FK HTTP 500.
     */
    public function test_bug_0057_invalid_years_data_returns_422(): void
    {
        $invalidPayloads = [
            'not-json',
            json_encode(['0' => [['rank_id' => $this->agentRank1->id, 'eligible' => true, 'pct' => 5]]]),
            json_encode(['1' => [['rank_id' => 999999999, 'eligible' => true, 'pct' => 5]]]),
            json_encode(['1' => [['rank_id' => true, 'eligible' => true, 'pct' => 5]]]),
            json_encode(['1' => [['rank_id' => $this->agentRank1->id, 'eligible' => 'maybe', 'pct' => 5]]]),
        ];

        foreach ($invalidPayloads as $payload) {
            $this->actingAs($this->superAdmin)
                ->postJson(route('superadmin.fd-commissions.store'), [
                    'name' => 'Invalid Years Data Scheme',
                    'code' => 'IYD'.rand(10000, 99999),
                    'scheme_type' => DepositScheme::TYPE_FD,
                    'interest_rate' => 7.50,
                    'tenure' => 1,
                    'tenure_unit' => DepositScheme::TENURE_YEARS,
                    'status' => DepositScheme::STATUS_ACTIVE,
                    'years_data' => $payload,
                    'ranks' => [
                        ['rank_id' => $this->agentRank1->id, 'is_eligible' => 1, 'commission_percentage' => 5],
                    ],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['years_data']);
        }
    }

    /**
     * BUG-0031 & BUG-0065: No silent hidden force=1 in index or show modals; accurate counts and safe default deletion.
     */
    public function test_bug_0031_and_0065_delete_modals_remove_hidden_force_and_default_safe(): void
    {
        $scheme = $this->makeScheme();
        $agent = $this->makeAgent($this->rank1);
        $this->makeDeposit($agent, $scheme, 25000);

        $indexResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee('<input type="hidden" name="force" value="1">', false);

        $showResponse = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.fd-commissions.show', $scheme));
        $showResponse->assertOk();
        $showResponse->assertSee('id="deleteModal"', false);
        $showResponse->assertDontSee('<input type="hidden" name="force" value="1">', false);
        $showResponse->assertSee('Linked Deposits:');

        $this->actingAs($this->superAdmin)
            ->delete(route('superadmin.fd-commissions.destroy', $scheme))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('deposit_schemes', [
            'id' => $scheme->id,
            'deleted_at' => null,
        ]);
    }

    /**
     * BUG-0036: syncInterestRates([]) must preserve the primary rate row.
     */
    public function test_bug_0036_empty_sync_interest_rates_preserves_primary_rate(): void
    {
        $scheme = $this->makeScheme(['tenure' => 2, 'tenure_unit' => DepositScheme::TENURE_YEARS, 'interest_rate' => 9.25]);
        $primaryRate = $scheme->syncPrimaryInterestRate($this->superAdmin->id);
        $extraRate = $scheme->interestRates()->create([
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 11.00,
            'status' => DepositSchemeInterestRate::STATUS_ACTIVE,
            'effective_from' => now()->toDateString(),
            'created_by' => $this->superAdmin->id,
        ]);

        $scheme->syncInterestRates([], $this->superAdmin->id);

        $this->assertDatabaseHas('deposit_scheme_interest_rates', [
            'id' => $primaryRate->id,
            'deleted_at' => null,
        ]);
        $this->assertSoftDeleted('deposit_scheme_interest_rates', [
            'id' => $extraRate->id,
        ]);
    }

    /**
     * BUG-0074: hasOverlap() must detect equivalent normalized tenures without false positives.
     */
    public function test_bug_0074_interest_rate_has_overlap_normalizes_equivalent_tenures(): void
    {
        $scheme = $this->makeScheme();

        DepositSchemeInterestRate::create([
            'deposit_scheme_id' => $scheme->id,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'status' => DepositSchemeInterestRate::STATUS_ACTIVE,
            'effective_from' => '2026-01-01',
            'created_by' => $this->superAdmin->id,
        ]);
        DepositSchemeInterestRate::create([
            'deposit_scheme_id' => $scheme->id,
            'tenure' => 4,
            'tenure_unit' => 'WEEKS',
            'interest_rate' => 4.50,
            'status' => DepositSchemeInterestRate::STATUS_ACTIVE,
            'effective_from' => '2026-01-01',
            'created_by' => $this->superAdmin->id,
        ]);

        $this->assertTrue(DepositSchemeInterestRate::hasOverlap($scheme->id, 12, DepositScheme::TENURE_MONTHS, '2026-06-01'));
        $this->assertTrue(DepositSchemeInterestRate::hasOverlap($scheme->id, 365, DepositScheme::TENURE_DAYS, '2026-06-01'));
        $this->assertTrue(DepositSchemeInterestRate::hasOverlap($scheme->id, 28, DepositScheme::TENURE_DAYS, '2026-06-01'));
        $this->assertFalse(DepositSchemeInterestRate::hasOverlap($scheme->id, 30, DepositScheme::TENURE_DAYS, '2026-06-01'));
        $this->assertFalse(DepositSchemeInterestRate::hasOverlap($scheme->id, 18, DepositScheme::TENURE_MONTHS, '2026-06-01'));
    }

    /**
     * BUG-0051: GET requests must not mutate promotion progress snapshots or sync interest rates.
     */
    public function test_bug_0051_get_requests_are_side_effect_free(): void
    {
        $agent = $this->makeAgent($this->rank1);
        $beforeCount = DB::table('agent_promotion_progress')->count();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.promotion-management.index', ['recalculate_all' => 1]))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.promotion-management.agents.show', ['agent' => $agent, 'recalculate' => 1]))
            ->assertOk();

        $this->assertSame($beforeCount, DB::table('agent_promotion_progress')->count());

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.interest-rates.sync'))
            ->assertStatus(405);
    }

    /**
     * BUG-0072: Setting all ranks ineligible must deactivate prior CommissionRule and SchemeCommissionRule rows.
     */
    public function test_bug_0072_all_ranks_ineligible_deactivates_prior_rules(): void
    {
        $service = app(FdCommissionSchemeService::class);
        $scheme = $service->createScheme([
            'name' => 'QA Deactivate Rules Scheme',
            'code' => 'DR'.rand(10000, 99999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'interest_rate' => 7.50,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'status' => DepositScheme::STATUS_ACTIVE,
        ], [
            ['rank_id' => $this->agentRank1->id, 'is_eligible' => true, 'commission_percentage' => 3.00],
        ], $this->superAdmin->id);

        $this->assertDatabaseHas('commission_rules', [
            'deposit_scheme_id' => $scheme->id,
            'status' => CommissionRule::STATUS_ACTIVE,
        ]);

        $service->syncCommissionRules($scheme, [
            ['rank_id' => $this->agentRank1->id, 'is_eligible' => false, 'commission_percentage' => 0.00],
        ], $this->superAdmin->id);

        $this->assertSame(0, CommissionRule::where('deposit_scheme_id', $scheme->id)->where('status', CommissionRule::STATUS_ACTIVE)->count());

        $service->syncDynamicSchemeCommissionRules($scheme, []);
        $this->assertSame(0, SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)->where('is_active', true)->count());
    }

    /**
     * BUG-0092: Under carry_full same-period, resolving a post-promotion reversal as deducted_next_cycle must not double-deduct.
     */
    public function test_bug_0092_deducted_next_cycle_does_not_double_deduct_under_carry_full(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'career.carry_forward_mode'],
            ['value' => PromotionRankTarget::CARRY_FULL, 'type' => 'string', 'group' => 'career', 'updated_at' => now()]
        );

        $service = app(PromotionTargetService::class);
        $agent = $this->makeAgent($this->rank1);
        $scheme = $this->makeScheme(['tenure' => 5, 'tenure_unit' => DepositScheme::TENURE_YEARS]);

        $service->createNewWeightageVersion([
            'deposit_scheme_id' => $scheme->id,
            'scheme_type' => 'FD',
            'tenure_years' => 5,
            'weightage_percentage' => 100,
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        $service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 250000,
            'composition_enabled' => false,
            'contribution_scope' => PromotionRankTarget::SCOPE_PERSONAL,
            'carry_forward_mode' => PromotionRankTarget::CARRY_FULL,
            'effective_from' => now()->subMonth()->toDateString(),
        ], $this->superAdmin);

        $dep1 = $this->makeDeposit($agent, $scheme, 100000);
        $dep2 = $this->makeDeposit($agent, $scheme, 200000);
        $service->recordContributionForDeposit($dep1, $this->superAdmin, false);
        $service->recordContributionForDeposit($dep2, $this->superAdmin, false);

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
        $service->finalizePromotion($agent, $req, null, $this->superAdmin);

        $service->reverseDepositContributions($dep1, 'Reversed after promotion', $this->superAdmin);
        $contrib = PromotionContribution::where('deposit_id', $dep1->id)->where('agent_id', $agent->id)->firstOrFail();

        $service->resolvePostPromotionReview($contrib, PromotionContribution::REVIEW_DEDUCTED, 'Deduct once', $this->superAdmin);

        $progress = $service->recalculateAgentProgress($agent, null, false);
        $this->assertSame('200000.00', (string) $progress->total_achieved_amount);
        $this->assertSame(0, PromotionAdjustment::where('agent_id', $agent->id)->count());
    }

    /**
     * BUG-0093: Post-promotion downgrade must refuse multi-rank rollback when agent has advanced further.
     */
    public function test_bug_0093_downgrade_rejects_skipping_intermediate_rank(): void
    {
        $service = app(PromotionTargetService::class);
        $agent = $this->makeAgent($this->rank3);
        $scheme = $this->makeScheme();
        $deposit = $this->makeDeposit($agent, $scheme, 100000);

        $contribution = PromotionContribution::create([
            'contribution_number' => 'PC-QA-'.uniqid(),
            'agent_id' => $agent->id,
            'source_agent_id' => $agent->id,
            'downline_depth' => 0,
            'contribution_type' => PromotionContribution::TYPE_PERSONAL,
            'deposit_id' => $deposit->id,
            'customer_id' => $deposit->customer_id,
            'branch_id' => $agent->branch_id,
            'deposit_scheme_id' => $scheme->id,
            'scheme_type' => 'FD',
            'tenure_years' => 1,
            'tenure_months' => 12,
            'current_rank_id' => $this->rank1->id,
            'target_rank_id' => $this->rank2->id,
            'original_deposit_amount' => 100000,
            'eligible_deposit_amount' => 100000,
            'weightage_percentage' => 20,
            'credited_amount' => 20000,
            'transaction_date' => now()->toDateString(),
            'period_key' => 'ALL',
            'verification_status' => 'verified',
            'status' => PromotionContribution::STATUS_REVERSED,
            'is_finalized' => true,
            'requires_post_promotion_review' => true,
            'post_promotion_review_status' => PromotionContribution::REVIEW_PENDING,
            'idempotency_key' => 'qa_bug_0093_'.uniqid(),
        ]);

        try {
            $service->resolvePostPromotionReview($contribution, PromotionContribution::REVIEW_DOWNGRADED, 'Attempt rollback', $this->superAdmin);
            $this->fail('Expected ValidationException for multi-rank rollback.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rank', $e->errors());
        }

        $this->assertSame($this->rank3->id, $agent->fresh()->rank_id);
        $this->assertSame(PromotionContribution::REVIEW_PENDING, $contribution->fresh()->post_promotion_review_status);
    }

    /**
     * BUG-0094: approveAndPromote and rejectPromotion must re-check status under lock inside DB::transaction.
     */
    public function test_bug_0094_stale_promotion_request_cannot_flip_terminal_status(): void
    {
        $careerService = app(CareerPerformanceService::class);
        $agent = $this->makeAgent($this->rank1);

        $request = PromotionRequest::create([
            'request_number' => 'PR-QA-'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $agent->branch_id,
            'current_level_id' => $this->rank1->id,
            'proposed_level_id' => $this->rank2->id,
            'performance_period' => now()->format('Y-m'),
            'status' => PromotionRequest::STATUS_PENDING_REVIEW,
            'requested_by' => $this->superAdmin->id,
            'request_date' => now()->toDateString(),
        ]);

        $staleCopy = PromotionRequest::findOrFail($request->id);
        $request->update(['status' => PromotionRequest::STATUS_PROMOTED]);

        try {
            $careerService->rejectPromotion($staleCopy, 'Late rejection', $this->superAdmin);
            $this->fail('Expected ValidationException when rejecting an already promoted request.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(PromotionRequest::STATUS_PROMOTED, $request->fresh()->status);

        try {
            $careerService->approveAndPromote($staleCopy, $this->superAdmin, 'Duplicate approval');
            $this->fail('Expected ValidationException when approving an already promoted request.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    /**
     * BUG-0095: Scheduling future-dated weightages and rank targets keeps current rules active until effective_from - 1 day.
     */
    public function test_bug_0095_future_dated_rules_keep_current_version_active(): void
    {
        $service = app(PromotionTargetService::class);
        $agent = $this->makeAgent($this->rank1);
        $scheme = $this->makeScheme(['tenure' => 3, 'tenure_unit' => DepositScheme::TENURE_YEARS]);
        $deposit = $this->makeDeposit($agent, $scheme, 100000);

        $w1 = $service->createNewWeightageVersion([
            'deposit_scheme_id' => $scheme->id,
            'scheme_type' => 'FD',
            'tenure_years' => 3,
            'weightage_percentage' => 40,
            'effective_from' => now()->subDays(10)->toDateString(),
        ], $this->superAdmin);

        $futureStart = now()->addDays(15)->toDateString();
        $expectedEnd = now()->addDays(14)->toDateString();

        $service->createNewWeightageVersion([
            'deposit_scheme_id' => $scheme->id,
            'scheme_type' => 'FD',
            'tenure_years' => 3,
            'weightage_percentage' => 60,
            'effective_from' => $futureStart,
        ], $this->superAdmin);

        $w1->refresh();
        $this->assertTrue($w1->is_active);
        $this->assertSame($expectedEnd, $w1->effective_to?->toDateString());
        $this->assertSame('40.0000', $service->resolveWeightage($deposit, $this->rank2, now()->toDateString())['weightage_percentage']);
        $this->assertSame('60.0000', $service->resolveWeightage($deposit, $this->rank2, $futureStart)['weightage_percentage']);

        $t1 = $service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 500000,
            'effective_from' => now()->subDays(10)->toDateString(),
        ], $this->superAdmin);

        $service->createNewRankTargetVersion([
            'from_rank_id' => $this->rank1->id,
            'to_rank_id' => $this->rank2->id,
            'required_promotion_target' => 750000,
            'effective_from' => $futureStart,
        ], $this->superAdmin);

        $t1->refresh();
        $this->assertTrue($t1->is_active);
        $this->assertSame($expectedEnd, $t1->effective_to?->toDateString());
        $this->assertSame('500000.00', (string) $service->resolveRankTarget($agent, $this->rank2, now()->toDateString())?->required_promotion_target);
        $this->assertSame('750000.00', (string) $service->resolveRankTarget($agent, $this->rank2, $futureStart)?->required_promotion_target);
        $this->assertSame('500000.00', (string) $service->resolveRankTargetForTransition($this->rank1->id, $this->rank2->id, now()->toDateString())?->required_promotion_target);
    }
}
