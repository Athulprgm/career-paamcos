<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CareerHistory;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GapCommissionCollectionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Agent $ddAgent;

    protected Branch $branch;

    protected DepositScheme $scheme;

    protected CommissionService $commissionService;

    /** @var array<int, AgentRank> */
    protected array $ranks = [];

    /** @var array<int, float> */
    protected array $rates = [
        1 => 4.00,
        2 => 1.50,
        3 => 1.00,
        4 => 0.80,
        5 => 0.70,
        6 => 0.50,
        7 => 0.40,
        8 => 0.30,
        9 => 0.30,
        10 => 0.20,
        11 => 0.20,
        12 => 0.10,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->commissionService = app(CommissionService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::where('email', 'superadmin@multicred.com')->first()
            ?? User::factory()->create([
                'name' => 'Gap Test Super Admin',
                'email' => 'superadmin@multicred.com',
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $this->branch = Branch::firstOrCreate(
            ['code' => 'BR_GAP_'.uniqid()],
            ['name' => 'Gap Commission Branch', 'is_active' => true]
        );

        for ($i = 1; $i <= 12; $i++) {
            $rank = AgentRank::where('level', $i)->first();
            if (! $rank) {
                $rank = AgentRank::create([
                    'code' => 'GAP_L'.$i.'_'.uniqid(),
                    'name' => $i === 1 ? 'Facilitator' : ($i === 12 ? 'Deputy Director' : "Rank Level {$i}"),
                    'level' => $i,
                    'sort_order' => $i,
                    'status' => 'active',
                ]);
            }
            $this->ranks[$i] = $rank;
        }

        $this->ddAgent = $this->superAdmin->ensureSuperAdminAgentProfile();

        $this->scheme = DepositScheme::create([
            'code' => 'SCH_GAP_'.uniqid(),
            'name' => 'Gap Test FD 1 Year',
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 8.50,
            'min_amount' => 1000,
            'max_amount' => 10000000,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'payment_frequency' => 'one_time',
            'commission_payout_frequency' => 'one_time',
            'total_commission_percentage' => 10.00,
            'status' => DepositScheme::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        foreach ($this->rates as $level => $rate) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $this->scheme->id,
                'rank_id' => $this->ranks[$level]->id,
                'payout_year' => 1,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
        }
    }

    protected function createAgent(int $level, ?Agent $parent = null, string $status = 'active'): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::factory()->create([
            'email' => 'gap_ag_'.uniqid().'@test.com',
            'branch_id' => $this->branch->id,
        ]);
        $user->roles()->attach($agentRole->id);

        $code = 'GAP'.strtoupper(substr(md5(uniqid('', true)), 0, 7));

        return Agent::create([
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'parent_agent_id' => $parent?->id,
            'rank_id' => $this->ranks[$level]->id,
            'agent_id' => $code,
            'member_code' => $code,
            'name' => "Agent R{$level} {$code}",
            'email' => $user->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => $status,
        ]);
    }

    protected function createDepositForAgent(Agent $agent, float $amount = 100000.00, ?Lead $lead = null, ?string $date = null): Deposit
    {
        $customer = Customer::create([
            'customer_number' => 'CGAP_'.uniqid(),
            'name' => 'Gap Customer '.uniqid(),
            'customer_type' => 'individual',
            'mobile' => '96'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $txDate = $date ?? now()->toDateString();

        return Deposit::create([
            'deposit_number' => 'DGAP_'.uniqid(),
            'customer_id' => $customer->id,
            'lead_id' => $lead?->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => $amount,
            'start_date' => $txDate,
            'deposit_date' => $txDate,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'interest_rate' => 8.50,
            'maturity_date' => now()->addYear()->toDateString(),
            'maturity_amount' => $amount * 1.085,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
            'status' => Deposit::STATUS_ACTIVE,
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
            'activated_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);
    }

    /**
     * Scenario D: Complete hierarchy (Ranks 1–12 all occupied by eligible members) produces zero gap commissions.
     */
    public function test_complete_hierarchy_generates_no_gap_commissions(): void
    {
        $chain = [12 => $this->ddAgent];
        for ($lvl = 11; $lvl >= 1; $lvl--) {
            $chain[$lvl] = $this->createAgent($lvl, $chain[$lvl + 1]);
        }

        $deposit = $this->createDepositForAgent($chain[1], 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(12, $commissions);
        $this->assertCount(0, $commissions->where('is_gap', true));

        foreach ($this->rates as $lvl => $rate) {
            $row = $commissions->where('agent_id', $chain[$lvl]->id)->first();
            $this->assertNotNull($row, "Missing commission row for Rank {$lvl}");
            $this->assertFalse($row->isGap());
            $this->assertEquals(round(100000.00 * $rate / 100, 2), (float) $row->commission_amount);
        }

        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Scenario A: Entire intermediate hierarchy missing (Rank 1 → Rank 12 Super Admin).
     */
    public function test_entire_intermediate_hierarchy_missing_allocates_ranks_2_to_12_to_super_admin(): void
    {
        $facilitator = $this->createAgent(1, $this->ddAgent);
        $deposit = $this->createDepositForAgent($facilitator, 100000.00);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $direct = $commissions->where('agent_id', $facilitator->id)->first();
        $ddOwn = $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', false)->first();
        $ddCombined = $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', true)->first();

        $this->assertNotNull($direct);
        $this->assertNull($ddOwn);
        $this->assertNotNull($ddCombined);

        $this->assertSame(4000.00, (float) $direct->commission_amount);
        // Super Admin receives a single combined record: Own Rank 12 (0.10% = ₹100) + Gap Ranks 2–11 (5.90% = ₹5,900) = ₹6,000
        $this->assertSame(6000.00, (float) $ddCombined->commission_amount);
        $this->assertSame(6.000, (float) $ddCombined->rate);
        $this->assertSame('Ranks 2–11', $ddCombined->getMissingRanksSummary());
        $this->assertTrue($ddCombined->hasCombinedSuperAdminOwnRank());
        $summary = $ddCombined->getGapComponentSummary();
        $this->assertSame(100.00, $summary['own_amount']);
        $this->assertSame(5900.00, $summary['gap_amount']);
        $this->assertSame(10000.00, (float) $commissions->sum('commission_amount'));

        // Every rank 1..12 allocated exactly once
        $allocLevels = CommissionRankAllocation::where('deposit_id', $deposit->id)
            ->active()
            ->pluck('original_rank_level')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(range(1, 12), $allocLevels);
    }

    /**
     * Single missing rank: Rank 1 → Rank 3 (Rank 2 missing) → Rank 4..12 occupied.
     */
    public function test_single_missing_rank_is_collected_by_next_higher_eligible_member(): void
    {
        $chain = [12 => $this->ddAgent];
        for ($lvl = 11; $lvl >= 3; $lvl--) {
            $chain[$lvl] = $this->createAgent($lvl, $chain[$lvl + 1]);
        }
        // Skip Rank 2 intentionally
        $chain[1] = $this->createAgent(1, $chain[3]);

        $deposit = $this->createDepositForAgent($chain[1], 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $gapRows = $commissions->where('is_gap', true);
        $this->assertCount(1, $gapRows);

        $rank3Gap = $gapRows->first();
        $this->assertEquals($chain[3]->id, $rank3Gap->agent_id);
        $this->assertEquals(1500.00, (float) $rank3Gap->commission_amount); // Rank 2 = 1.50%
        $this->assertEquals(2, $rank3Gap->original_rank_level);
        $this->assertEquals($this->ranks[2]->id, $rank3Gap->original_rank_id);
        $this->assertEquals(1000.00, (float) $commissions->where('agent_id', $chain[3]->id)->where('is_gap', false)->first()->commission_amount);
        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Scenario B: Multiple consecutive missing ranks (Rank 1 → Rank 5 → Rank 12).
     */
    public function test_scenario_b_multiple_consecutive_missing_ranks(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);

        $deposit = $this->createDepositForAgent($r1, 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // Rank 1: 4.00% = ₹4,000
        $this->assertEquals(4000.00, (float) $commissions->where('agent_id', $r1->id)->first()->commission_amount);

        // Rank 5: Own Rank 5 (0.70% = ₹700) + Gap Ranks 2–4 (1.50+1.00+0.80 = 3.30% = ₹3,300) = ₹4,000
        $r5Own = $commissions->where('agent_id', $r5->id)->where('is_gap', false)->first();
        $r5Gap = $commissions->where('agent_id', $r5->id)->where('is_gap', true)->first();
        $this->assertEquals(700.00, (float) $r5Own->commission_amount);
        $this->assertEquals(3300.00, (float) $r5Gap->commission_amount);
        $this->assertSame('Ranks 2–4', $r5Gap->getMissingRanksSummary());

        // Super Admin (Rank 12): Combined single record = Own Rank 12 (0.10% = ₹100) + Gap Ranks 6–11 (1.90% = ₹1,900) = ₹2,000
        $ddOwn = $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', false)->first();
        $ddCombined = $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', true)->first();
        $this->assertNull($ddOwn);
        $this->assertNotNull($ddCombined);
        $this->assertSame(2000.00, (float) $ddCombined->commission_amount);
        $this->assertSame('Ranks 6–11', $ddCombined->getMissingRanksSummary());
        $this->assertTrue($ddCombined->hasCombinedSuperAdminOwnRank());
        $summary = $ddCombined->getGapComponentSummary();
        $this->assertSame(100.00, $summary['own_amount']);
        $this->assertSame(1900.00, $summary['gap_amount']);

        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Scenario C: Multiple separate rank gaps (Rank 1 → Rank 5 → Rank 8 → Rank 12).
     */
    public function test_scenario_c_multiple_separate_rank_gaps(): void
    {
        $r8 = $this->createAgent(8, $this->ddAgent);
        $r5 = $this->createAgent(5, $r8);
        $r1 = $this->createAgent(1, $r5);

        $deposit = $this->createDepositForAgent($r1, 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        // Rank 1: 4.00% = ₹4,000
        $this->assertEquals(4000.00, (float) $commissions->where('agent_id', $r1->id)->sum('commission_amount'));
        // Rank 5: Ranks 2–5 = 1.5+1.0+0.8+0.7 = 4.00% = ₹4,000
        $this->assertEquals(4000.00, (float) $commissions->where('agent_id', $r5->id)->sum('commission_amount'));
        $this->assertSame('Ranks 2–4', $commissions->where('agent_id', $r5->id)->where('is_gap', true)->first()->getMissingRanksSummary());
        // Rank 8: Ranks 6–8 = 0.5+0.4+0.3 = 1.20% = ₹1,200
        $this->assertEquals(1200.00, (float) $commissions->where('agent_id', $r8->id)->sum('commission_amount'));
        $this->assertSame('Ranks 6–7', $commissions->where('agent_id', $r8->id)->where('is_gap', true)->first()->getMissingRanksSummary());
        // Super Admin (Rank 12): Ranks 9–12 = 0.3+0.2+0.2+0.1 = 0.80% = ₹800
        $this->assertEquals(800.00, (float) $commissions->where('agent_id', $this->ddAgent->id)->sum('commission_amount'));
        $this->assertSame('Ranks 9–11', $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', true)->first()->getMissingRanksSummary());

        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Only Rank 5 and the Super Admin exist: Year 1 pays R1 Spot (4%) + R2–R5 Regular Override (4%) to R5 and R6–R12 Regular to Super Admin.
     */
    public function test_only_one_middle_rank_agent_sends_every_vacant_rank_to_super_admin(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $deposit = $this->createDepositForAgent($r5, 100000.00);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(3, $commissions);
        $r5Spot = $commissions->where('agent_id', $r5->id)->where('commission_type', Commission::TYPE_SPOT)->sole();
        $r5Override = $commissions->where('agent_id', $r5->id)->where('commission_type', Commission::TYPE_REGULAR)->sole();
        $this->assertSame(4000.00, (float) $r5Spot->commission_amount);
        $this->assertSame(4000.00, (float) $r5Override->commission_amount);
        $this->assertTrue($r5Override->isSelfOverride());
        $this->assertEquals(8000.00, (float) $commissions->where('agent_id', $r5->id)->sum('commission_amount'));

        $ddRow = $commissions->where('agent_id', $this->ddAgent->id)->sole();
        $this->assertSame(Commission::TYPE_REGULAR, $ddRow->commission_type);
        $this->assertSame('Ranks 6–11', $ddRow->getMissingRanksSummary());
        $this->assertSame(2000.00, (float) $ddRow->commission_amount);
        $summary = $ddRow->getGapComponentSummary();
        $this->assertSame(100.00, $summary['own_amount']);
        $this->assertSame(1900.00, $summary['gap_amount']);

        $allocations = CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->get();
        $this->assertSame(range(1, 12), $allocations->pluck('original_rank_level')->sort()->values()->all());
        $this->assertEquals(10000.00, (float) $allocations->sum('allocated_amount'));

        $again = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertEquals(10000.00, (float) $again->sum('commission_amount'));
        $this->assertSame(3, Commission::where('deposit_id', $deposit->id)->count());
    }

    /**
     * A lead splits the same full pool (Year 1 = R1 Spot + R2–R5 Regular Override to agent, R6–R12 Regular to Super Admin).
     */
    public function test_leads_and_super_admin_business_also_distribute_the_full_pool(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $lead = Lead::create([
            'name' => 'Gap Lead',
            'mobile' => '95'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'agent_id' => $r5->id,
            'interested_scheme_id' => $this->scheme->id,
            'expected_amount' => 100000,
            'status' => Lead::STATUS_CONVERTED,
            'converted_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        $leadCommissions = $this->commissionService->calculateAndCreateForLead($lead, $this->superAdmin);
        $this->assertEquals(10000.00, (float) $leadCommissions->sum('commission_amount'));
        $this->assertEquals(8000.00, (float) $leadCommissions->where('agent_id', $r5->id)->sum('commission_amount'));
        $this->assertEquals(2000.00, (float) $leadCommissions->where('agent_id', $this->ddAgent->id)->sum('commission_amount'));

        $deposit = $this->createDepositForAgent($this->ddAgent, 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
        $this->assertEquals([$this->ddAgent->id], $commissions->pluck('agent_id')->unique()->values()->all());
    }

    /**
     * Super Admin fallback works even when the upline chain terminates with parent_agent_id = null.
     */
    public function test_super_admin_fallback_when_upline_chain_is_disconnected(): void
    {
        $r5 = $this->createAgent(5, null);
        $r1 = $this->createAgent(1, $r5);

        $deposit = $this->createDepositForAgent($r1, 50000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertEquals(2000.00, (float) $commissions->where('agent_id', $r1->id)->sum('commission_amount'));
        $this->assertEquals(2000.00, (float) $commissions->where('agent_id', $r5->id)->sum('commission_amount'));
        $this->assertEquals(1000.00, (float) $commissions->where('agent_id', $this->ddAgent->id)->sum('commission_amount'));
        $this->assertEquals(5000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Ineligible (inactive, suspended, or scheme-ineligible) intermediate members are skipped and their ranks flow upward.
     */
    public function test_ineligible_and_inactive_hierarchy_members_are_skipped(): void
    {
        // Make Rank 6 explicitly ineligible in the scheme
        DepositSchemeRankCommission::where('deposit_scheme_id', $this->scheme->id)
            ->where('rank_id', $this->ranks[6]->id)
            ->update(['is_eligible' => false]);

        $r8 = $this->createAgent(8, $this->ddAgent, 'active');
        $r6Ineligible = $this->createAgent(6, $r8, 'active');
        $r4Inactive = $this->createAgent(4, $r6Ineligible, 'inactive');
        $r1 = $this->createAgent(1, $r4Inactive, 'active');

        $deposit = $this->createDepositForAgent($r1, 100000.00);
        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertCount(0, $commissions->where('agent_id', $r4Inactive->id));
        $this->assertCount(0, $commissions->where('agent_id', $r6Ineligible->id));

        // Rank 8 collects vacant Ranks 2,3,4,5,7 (Rank 6 ineligible = 0%) => 1.5+1.0+0.8+0.7+0.4 = 4.40% = ₹4,400 + Rank 8 own ₹300
        $r8Gap = $commissions->where('agent_id', $r8->id)->where('is_gap', true)->first();
        $this->assertNotNull($r8Gap);
        $this->assertEquals(4400.00, (float) $r8Gap->commission_amount);
        $this->assertSame('Ranks 2–5, 7', $r8Gap->getMissingRanksSummary());

        // Pool excludes ineligible Rank 6 (0.50%), so total allocated = 9.50% = ₹9,500
        $this->assertEquals(9500.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * Self-referencing and circular parent_agent_id hierarchy updates are blocked.
     */
    public function test_prevents_self_referencing_and_circular_hierarchy(): void
    {
        $a = $this->createAgent(5, $this->ddAgent);
        $b = $this->createAgent(3, $a);

        try {
            $a->update(['parent_agent_id' => $a->id]);
            $this->fail('Expected ValidationException for self-referencing hierarchy.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_agent_id', $e->errors());
        }

        try {
            $a->update(['parent_agent_id' => $b->id]);
            $this->fail('Expected ValidationException for circular hierarchy.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_agent_id', $e->errors());
        }
    }

    /**
     * Duplicate transaction prevention & DB-level uniqueness constraint on commission_rank_allocations.
     */
    public function test_duplicate_prevention_and_active_unique_rank_slot_constraint(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);
        $deposit = $this->createDepositForAgent($r1, 100000.00);

        $first = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $second = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertEquals($first->count(), $second->count());
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());

        $sampleAlloc = CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->first();

        $this->expectException(UniqueConstraintViolationException::class);
        CommissionRankAllocation::create([
            'commission_ledger_id' => $sampleAlloc->commission_ledger_id,
            'source_type' => $sampleAlloc->source_type,
            'source_id' => $sampleAlloc->source_id,
            'allocation_slot' => $sampleAlloc->allocation_slot,
            'deposit_id' => $deposit->id,
            'originating_agent_id' => $r1->id,
            'recipient_agent_id' => $r5->id,
            'original_rank_id' => $sampleAlloc->original_rank_id,
            'original_rank_level' => $sampleAlloc->original_rank_level,
            'original_rank_name' => $sampleAlloc->original_rank_name,
            'recipient_rank_id' => $r5->rank_id,
            'recipient_rank_level' => 5,
            'recipient_rank_name' => $r5->rank->name,
            'is_gap' => false,
            'commission_type' => $sampleAlloc->commission_type,
            'payout_year' => 1,
            'base_amount' => 100000.00,
            'rate' => 1.000,
            'allocated_amount' => 1000.00,
            'status' => CommissionRankAllocation::STATUS_ACTIVE,
            'active_unique_key' => $sampleAlloc->active_unique_key,
        ]);
    }

    /**
     * Decimal precision & pool cap invariant: total distributed commission never exceeds configured commission pool.
     */
    public function test_decimal_precision_and_pool_cap_invariant(): void
    {
        $oddScheme = DepositScheme::create([
            'code' => 'SCH_ODD_'.uniqid(),
            'name' => 'Odd Rounding Pool FD',
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 8.00,
            'min_amount' => 100,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'status' => DepositScheme::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        // Use scheme_commission_rules (decimal 8,3): 3 ranks with 0.335% each => sum = 1.005% of ₹100 = ₹1.005 -> half-up cap ₹1.01
        foreach ([1, 2, 12] as $lvl) {
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $oddScheme->id,
                'rank_id' => $this->ranks[$lvl]->id,
                'year_number' => 1,
                'tenure_months' => 12,
                'spot_commission_rate' => 0.000,
                'regular_commission_rate' => 0.335,
                'is_active' => true,
            ]);
        }

        $r1 = $this->createAgent(1, $this->ddAgent);
        $plan = $this->commissionService->planGapDistribution(
            originatingAgent: $r1,
            originatingRank: $this->ranks[1],
            scheme: $oddScheme,
            deposit: null,
            year: 1,
            tenureMonths: 12,
            baseAmount: '100.00',
            commissionType: Commission::TYPE_REGULAR,
            transactionDate: now()->toDateString(),
            includeDirectBundle: true
        );

        $this->assertTrue(bccomp($plan['total_allocated'], $plan['pool_cap'], 2) <= 0);
        $this->assertSame('1.01', $plan['pool_cap']);
    }

    /**
     * Lead-based commission generation, reversal, and deposit reversal reverse both regular and gap commissions.
     */
    public function test_lead_and_deposit_reversal_reverses_regular_and_gap_commissions(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);

        $lead = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $r1->id,
            'name' => 'Gap Lead Prospect',
            'mobile' => '95'.rand(10000000, 99999999),
            'interested_scheme_id' => $this->scheme->id,
            'expected_amount' => 100000.00,
            'status' => Lead::STATUS_CONVERTED,
            'converted_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        $leadComms = $this->commissionService->calculateAndCreateForLead($lead, $this->superAdmin);
        $this->assertTrue($leadComms->where('is_gap', true)->isNotEmpty());
        $this->assertEquals(10000.00, (float) $leadComms->sum('commission_amount'));

        $reversedLead = $this->commissionService->cancelOrReverseForLead($lead, 'Lead cancelled', $this->superAdmin);
        $this->assertEquals($leadComms->count(), $reversedLead->count());
        $this->assertEquals(0, CommissionRankAllocation::where('lead_id', $lead->id)->active()->count());
        $this->assertEquals(12, CommissionRankAllocation::where('lead_id', $lead->id)->reversed()->count());

        // Deposit reversal
        $deposit = $this->createDepositForAgent($r1, 100000.00, $lead);
        $depComms = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertTrue($depComms->where('is_gap', true)->isNotEmpty());

        $reversedDep = $this->commissionService->cancelOrReverseForDeposit($deposit, 'Deposit cancelled', $this->superAdmin);
        $this->assertEquals($depComms->count(), $reversedDep->count());
        $this->assertEquals(0, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
    }

    /**
     * Historical commission integrity: later rank renames, rate updates, promotions, and hierarchy changes
     * do not alter stored gap commission allocations.
     */
    public function test_historical_commissions_remain_immutable_after_rate_and_hierarchy_changes(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);
        $deposit = $this->createDepositForAgent($r1, 100000.00, null, '2026-01-15');

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $r5Gap = $commissions->where('agent_id', $r5->id)->where('is_gap', true)->first();
        $originalAmount = (float) $r5Gap->commission_amount;
        $originalMissingSnapshot = $r5Gap->missing_ranks;

        // Mutate scheme rate, rank name, agent promotion, and parent hierarchy later
        DepositSchemeRankCommission::where('deposit_scheme_id', $this->scheme->id)
            ->where('rank_id', $this->ranks[2]->id)
            ->update(['commission_percentage' => 9.99]);
        $this->ranks[2]->update(['name' => 'Renamed Rank Two']);
        $r1->update(['rank_id' => $this->ranks[4]->id, 'parent_agent_id' => $this->ddAgent->id]);
        CareerHistory::create([
            'agent_id' => $r1->id,
            'previous_level_id' => $this->ranks[1]->id,
            'new_level_id' => $this->ranks[4]->id,
            'promotion_date' => '2026-06-01',
            'action' => CareerHistory::ACTION_PROMOTION,
            'approved_by' => $this->superAdmin->id,
        ]);

        $r5Gap->refresh();
        $this->assertEquals($originalAmount, (float) $r5Gap->commission_amount);
        $this->assertSame($originalMissingSnapshot, $r5Gap->missing_ranks);

        $allocRank2 = CommissionRankAllocation::where('deposit_id', $deposit->id)
            ->where('original_rank_level', 2)
            ->first();
        $this->assertNotEquals('Renamed Rank Two', $allocRank2->original_rank_name);
        $this->assertEquals(1500.00, (float) $allocRank2->allocated_amount);
    }

    /**
     * Admin panel views, filtering, breakdown page, Agent dashboard, and Mobile API expose gap commission details.
     */
    public function test_admin_panel_agent_portal_and_api_expose_gap_commission_breakdown(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);
        $deposit = $this->createDepositForAgent($r1, 100000.00);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $r5Gap = $commissions->where('agent_id', $r5->id)->where('is_gap', true)->first();

        // Admin index filtered to gap only
        $indexRes = $this->actingAs($this->superAdmin)->get(route('admin.commissions.index', [
            'allocation_type' => 'gap',
            'search' => $deposit->deposit_number,
        ]));
        $indexRes->assertOk();
        $indexRes->assertSee('Gap Commission');
        $indexRes->assertSee('Ranks 2–4');

        // Admin show displays full transaction breakdown
        $showRes = $this->actingAs($this->superAdmin)->get(route('admin.commissions.show', $r5Gap));
        $showRes->assertOk();
        $showRes->assertSee('Transaction Distribution Breakdown');
        $showRes->assertSee('Missing Rank Breakdown Covered by This Gap Commission');
        $showRes->assertSee($r1->name);

        // Agent portal dashboard
        $dashRes = $this->actingAs($r5->user)->get(route('agent.dashboard'));
        $dashRes->assertOk();
        $dashRes->assertSee('Direct Commission');
        $dashRes->assertSee('Gap Commission');
        $dashRes->assertSee('Total Earnings');

        // Agent privacy isolation: R5 opening own commission show page must NOT see DD's commission amount
        $agentShowRes = $this->actingAs($r5->user)->get(route('admin.commissions.show', $r5Gap));
        $agentShowRes->assertOk();
        $agentShowRes->assertDontSee($this->ddAgent->name);

        // Mobile API endpoints
        $token = $r5->user->createToken('gap-api-test')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $overviewRes = $this->getJson('/api/v1/agent/commissions/overview', $headers);
        $overviewRes->assertOk()
            ->assertJsonPath('gap_commission_amount', 3300);

        $listRes = $this->getJson('/api/v1/agent/commissions?allocation_type=gap', $headers);
        $listRes->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_gap', true)
            ->assertJsonPath('data.0.missing_ranks_summary', 'Ranks 2–4');

        $detailRes = $this->getJson('/api/v1/agent/commissions/'.$r5Gap->id, $headers);
        $detailRes->assertOk()
            ->assertJsonPath('is_gap', true)
            ->assertJsonCount(3, 'rank_allocations');

        $apiDashRes = $this->getJson('/api/v1/agent/dashboard', $headers);
        $apiDashRes->assertOk()
            ->assertJsonPath('kpis.gap_commission_amount', 3300);
    }

    /**
     * Concurrency lock integrity and post-reversal recalculation:
     * releasing active_unique_key on reversal lets fresh allocations succeed without violating uniqueness.
     */
    public function test_lock_serialization_and_recalculation_after_reversal(): void
    {
        $r5 = $this->createAgent(5, $this->ddAgent);
        $r1 = $this->createAgent(1, $r5);
        $deposit = $this->createDepositForAgent($r1, 100000.00);

        $first = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
        $this->assertEquals(10000.00, (float) $first->sum('commission_amount'));

        // Reversing marks all 12 rank allocations REVERSED and clears active_unique_key
        $this->commissionService->cancelOrReverseForDeposit($deposit, 'Reversal before recalculation', $this->superAdmin);
        $this->assertEquals(0, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->reversed()->count());
        $this->assertEquals(
            0,
            CommissionRankAllocation::where('deposit_id', $deposit->id)->whereNotNull('active_unique_key')->count()
        );

        // Re-running after reversal creates a fresh valid distribution while preserving reversed history
        $recreated = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->reversed()->count());
        $this->assertEquals(10000.00, (float) $recreated->sum('commission_amount'));

        // Recalculate reverses previous active rows and replaces them atomically
        $recalculated = $this->commissionService->recalculateForDeposit($deposit, 'Policy correction', $this->superAdmin);
        $this->assertEquals(12, CommissionRankAllocation::where('deposit_id', $deposit->id)->active()->count());
        $this->assertEquals(24, CommissionRankAllocation::where('deposit_id', $deposit->id)->reversed()->count());
        $this->assertEquals(10000.00, (float) $recalculated->sum('commission_amount'));
    }
}
