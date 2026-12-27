<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Regression tests for Domain E (Commissions Engine, Controllers, Mobile API & Views) fixes.
 */
class QaCommissionsRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Agent $ddAgent;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $branchAdminA;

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

        Mail::fake();

        $this->commissionService = app(CommissionService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);

        $this->superAdmin = User::where('email', 'superadmin@multicred.com')->first()
            ?? User::factory()->create([
                'name' => 'QA Comm Super Admin',
                'email' => 'superadmin@multicred.com',
            ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $this->branchA = Branch::create([
            'code' => 'BR_QAC_A_'.uniqid(),
            'name' => 'QA Comm Branch A',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'code' => 'BR_QAC_B_'.uniqid(),
            'name' => 'QA Comm Branch B',
            'is_active' => true,
        ]);

        $this->branchAdminA = User::factory()->create([
            'name' => 'Branch Admin A',
            'email' => 'ba_qac_a_'.uniqid().'@test.com',
            'branch_id' => $this->branchA->id,
        ]);
        $this->branchAdminA->roles()->syncWithoutDetaching([$adminRole->id]);

        for ($i = 1; $i <= 12; $i++) {
            $rank = AgentRank::where('level', $i)->first();
            if (! $rank) {
                $rank = AgentRank::create([
                    'code' => 'QAC_L'.$i.'_'.uniqid(),
                    'name' => $i === 1 ? 'Facilitator' : ($i === 12 ? 'Deputy Director' : "Rank Level {$i}"),
                    'level' => $i,
                    'sort_order' => $i,
                    'status' => 'active',
                ]);
            }
            $this->ranks[$i] = $rank;
        }

        $this->ddAgent = $this->superAdmin->ensureSuperAdminAgentProfile();
    }

    protected function createAgent(int $level, Branch $branch, ?Agent $parent = null, string $status = 'active'): Agent
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::factory()->create([
            'email' => 'qac_ag_'.uniqid().'@test.com',
            'branch_id' => $branch->id,
        ]);
        $user->roles()->attach($agentRole->id);

        $code = 'QAC'.strtoupper(substr(md5(uniqid('', true)), 0, 7));

        return Agent::create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'parent_agent_id' => $parent?->id,
            'rank_id' => $this->ranks[$level]->id,
            'agent_id' => $code,
            'member_code' => $code,
            'name' => "QA Agent R{$level} {$code}",
            'email' => $user->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->subMonths(6)->toDateString(),
            'status' => $status,
        ]);
    }

    protected function createCustomer(Agent $agent, Branch $branch, string $mobile = '9612345678'): Customer
    {
        return Customer::create([
            'customer_number' => 'CQAC_'.uniqid(),
            'name' => 'QA Customer '.uniqid(),
            'customer_type' => 'individual',
            'mobile' => $mobile,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    protected function createSchemeWithAllRankRates(
        string $payoutFrequency = 'one_time',
        string $paymentFrequency = 'one_time',
        int $tenure = 12,
        string $tenureUnit = DepositScheme::TENURE_MONTHS,
        string $schemeType = DepositScheme::TYPE_FD
    ): DepositScheme {
        $scheme = DepositScheme::create([
            'code' => 'SCH_QAC_'.uniqid(),
            'name' => 'QA Comm Scheme '.uniqid(),
            'scheme_type' => $schemeType,
            'tenure' => $tenure,
            'tenure_unit' => $tenureUnit,
            'interest_rate' => 8.00,
            'min_amount' => 1000,
            'max_amount' => 10000000,
            'collection_frequency' => $paymentFrequency === 'one_time' ? DepositScheme::FREQ_ONE_TIME : strtoupper($paymentFrequency),
            'payment_frequency' => $paymentFrequency,
            'commission_payout_frequency' => $payoutFrequency,
            'total_commission_percentage' => 10.00,
            'status' => DepositScheme::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        foreach ($this->rates as $level => $rate) {
            DepositSchemeRankCommission::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->ranks[$level]->id,
                'payout_year' => 1,
                'commission_percentage' => $rate,
                'is_eligible' => true,
            ]);
            SchemeCommissionRule::create([
                'deposit_scheme_id' => $scheme->id,
                'rank_id' => $this->ranks[$level]->id,
                'year_number' => 1,
                'tenure_months' => $tenureUnit === DepositScheme::TENURE_YEARS ? $tenure * 12 : $tenure,
                'spot_commission_rate' => $paymentFrequency === 'monthly' ? $rate : 0.00,
                'regular_commission_rate' => $rate,
                'is_active' => true,
            ]);
        }

        return $scheme;
    }

    protected function createDeposit(
        Agent $agent,
        Customer $customer,
        DepositScheme $scheme,
        Branch $branch,
        float $amount = 100000.00,
        string $status = Deposit::STATUS_ACTIVE,
        ?string $startDate = null
    ): Deposit {
        $date = $startDate ?? now()->toDateString();

        return Deposit::create([
            'deposit_number' => 'DQAC_'.uniqid(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'amount' => $amount,
            'start_date' => $date,
            'deposit_date' => $date,
            'tenure' => $scheme->tenure,
            'tenure_unit' => $scheme->tenure_unit,
            'collection_frequency' => $scheme->collection_frequency,
            'interest_rate' => 8.00,
            'maturity_date' => Carbon::parse($date)->addMonthsNoOverflow(12)->toDateString(),
            'maturity_amount' => $amount * 1.08,
            'payment_mode' => Deposit::PAYMENT_MODE_CASH,
            'status' => $status,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    /**
     * BUG-0038 / BUG-0040 / BUG-0072: approve() blocks non-approved/active/matured deposits and cancelled/reversed collections,
     * and reverseForCollection() reverses active commissions and releases allocation slots.
     */
    public function test_approve_guards_deposit_and_collection_state_and_reverse_for_collection_works(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates();

        $pendingDeposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 50000, Deposit::STATUS_PENDING_APPROVAL);
        $pendingDepComm = Commission::create([
            'commission_number' => 'COM_PDEP_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $customer->id,
            'deposit_id' => $pendingDeposit->id,
            'deposit_scheme_id' => $scheme->id,
            'base_amount' => 50000,
            'rate' => 4.00,
            'commission_rate' => 4.00,
            'calculated_amount' => 2000,
            'commission_amount' => 2000,
            'status' => Commission::STATUS_PENDING,
            'period' => now()->format('Y-m'),
        ]);

        try {
            $this->commissionService->approve($pendingDepComm, $this->superAdmin);
            $this->fail('Expected ValidationException when approving commission for a PENDING_APPROVAL deposit.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('PENDING_APPROVAL', $e->getMessage());
        }

        // Now test active deposit with reversed/cancelled collection and reverseForCollection()
        $activeDeposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 10000, Deposit::STATUS_ACTIVE);
        $collection = DepositCollection::create([
            'collection_number' => 'COL_QAC_'.uniqid(),
            'deposit_id' => $activeDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $agent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 10000,
            'paid_amount' => 10000,
            'collection_date' => now()->toDateString(),
            'payment_method' => DepositCollection::METHOD_CASH,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $generated = $this->commissionService->generateForCollection($collection, null, $this->superAdmin);
        $this->assertNotNull($generated);

        $collection->update(['status' => 'REVERSED']);
        try {
            $this->commissionService->approve($generated->fresh(), $this->superAdmin);
            $this->fail('Expected ValidationException when approving commission for a REVERSED collection.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('REVERSED', $e->getMessage());
        }

        $reversedCount = $this->commissionService->reverseForCollection($collection, $this->superAdmin, 'Duplicate receipt');
        $this->assertGreaterThanOrEqual(2, $reversedCount);
        $this->assertSame(Commission::STATUS_REJECTED, $generated->fresh()->status);
        $this->assertStringContainsString('reversed: Duplicate receipt', (string) $generated->fresh()->rejection_reason);
        $this->assertSame(
            0,
            CommissionRankAllocation::where('deposit_collection_id', $collection->id)->active()->count()
        );
    }

    /**
     * BUG-0042: Agent user without an agentProfile fails closed (returns 0 records / 403) instead of unrestricted access.
     */
    public function test_agent_without_profile_cannot_access_other_commissions(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates();
        $deposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 50000);

        $commission = Commission::create([
            'commission_number' => 'COM_AUTH_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'base_amount' => 50000,
            'rate' => 4.00,
            'commission_rate' => 4.00,
            'calculated_amount' => 2000,
            'commission_amount' => 2000,
            'status' => Commission::STATUS_PENDING,
            'period' => now()->format('Y-m'),
        ]);

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $orphanAgentUser = User::factory()->create([
            'name' => 'Orphan Agent User',
            'email' => 'orphan_ag_'.uniqid().'@test.com',
            'branch_id' => null,
        ]);
        $orphanAgentUser->roles()->attach($agentRole->id);

        $this->actingAs($orphanAgentUser)
            ->get(route('admin.commissions.index'))
            ->assertForbidden();

        $this->actingAs($orphanAgentUser)
            ->get(route('admin.commissions.show', $commission))
            ->assertForbidden();
    }

    /**
     * BUG-0085: Mobile Agent Commission API search matches deposit_number, deposit_id, and customer mobile without SQL 500.
     */
    public function test_mobile_api_commission_search_uses_valid_columns(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA, '9898765432');
        $scheme = $this->createSchemeWithAllRankRates();
        $deposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 25000);

        $commission = Commission::create([
            'commission_number' => 'COM_API_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'base_amount' => 25000,
            'rate' => 4.00,
            'commission_rate' => 4.00,
            'calculated_amount' => 1000,
            'commission_amount' => 1000,
            'status' => Commission::STATUS_PENDING,
            'period' => now()->format('Y-m'),
        ]);

        $token = $agent->user->createToken('qac-api')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $this->getJson('/api/v1/agent/commissions?search='.$deposit->deposit_number, $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $commission->id);

        $this->getJson('/api/v1/agent/commissions?search=9898765432', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $commission->id);
    }

    /**
     * BUG-0086: depositTotalsMap and show() transactionBreakdown are scoped to the caller's branch for Branch Admins.
     */
    public function test_branch_admin_cannot_see_cross_branch_totals_or_breakdown_rows(): void
    {
        $branchBUpline = $this->createAgent(5, $this->branchB, $this->ddAgent);
        $branchAAgent = $this->createAgent(1, $this->branchA, $branchBUpline);
        $customer = $this->createCustomer($branchAAgent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates();
        $deposit = $this->createDeposit($branchAAgent, $customer, $scheme, $this->branchA, 100000);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $branchAComm = $commissions->where('agent_id', $branchAAgent->id)->firstOrFail();

        $indexRes = $this->actingAs($this->branchAdminA)->get(route('admin.commissions.index'));
        $indexRes->assertOk();
        $depositTotalsMap = $indexRes->viewData('depositTotalsMap');
        $this->assertEquals(4000.00, (float) $depositTotalsMap->get($deposit->id)->valid_sum);

        $showRes = $this->actingAs($this->branchAdminA)->get(route('admin.commissions.show', $branchAComm));
        $showRes->assertOk();
        $breakdown = $showRes->viewData('transactionBreakdown');
        $this->assertCount(1, $breakdown['commissions']);
        $this->assertSame((int) $branchAAgent->id, (int) $breakdown['commissions']->first()->agent_id);
        $this->assertSame(4000.00, (float) $breakdown['grand_total']);
        $showRes->assertDontSee($branchBUpline->name);
    }

    /**
     * BUG-0087: generateForCollection persists Super Admin own_allocation row and sets original_rank_* fields.
     */
    public function test_generate_for_collection_persists_combined_super_admin_own_allocation(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates(
            payoutFrequency: PaymentFrequency::Monthly->value,
            paymentFrequency: PaymentFrequency::Monthly->value,
            tenure: 12,
            tenureUnit: DepositScheme::TENURE_MONTHS,
            schemeType: DepositScheme::TYPE_RD
        );
        $deposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 10000);
        $collection = DepositCollection::create([
            'collection_number' => 'COL_OWN_'.uniqid(),
            'deposit_id' => $deposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $this->branchA->id,
            'agent_id' => $agent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 10000,
            'paid_amount' => 10000,
            'collection_date' => now()->toDateString(),
            'payment_method' => DepositCollection::METHOD_CASH,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $this->commissionService->generateForCollection($collection, null, $this->superAdmin);

        $ddComm = Commission::where('deposit_collection_id', $collection->id)
            ->where('agent_id', $this->ddAgent->id)
            ->where('is_gap', true)
            ->firstOrFail();

        $this->assertSame(12, (int) $ddComm->original_rank_level);
        $this->assertSame($this->ranks[12]->id, (int) $ddComm->original_rank_id);
        $this->assertNotEmpty($ddComm->original_rank_name);

        $allocSum = round((float) CommissionRankAllocation::where('commission_ledger_id', $ddComm->id)->sum('allocated_amount'), 2);
        $this->assertSame(round((float) $ddComm->commission_amount, 2), $allocSum);
        $this->assertTrue(
            CommissionRankAllocation::where('commission_ledger_id', $ddComm->id)
                ->where('original_rank_level', 12)
                ->where('is_gap', false)
                ->exists()
        );
    }

    /**
     * BUG-0088: Monthly scheduled payouts starting 2026-01-31 generate 12 distinct periods (2026-01..2026-12).
     */
    public function test_monthly_scheduled_payouts_from_jan_31_have_no_overflow_and_exact_sum(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates(
            payoutFrequency: PaymentFrequency::Monthly->value,
            paymentFrequency: PaymentFrequency::OneTime->value,
            tenure: 1,
            tenureUnit: DepositScheme::TENURE_YEARS,
            schemeType: DepositScheme::TYPE_FD
        );
        $deposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 100000, Deposit::STATUS_ACTIVE, '2026-01-31');

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $directSlices = $commissions->where('agent_id', $agent->id)->sortBy('period')->values();

        $this->assertCount(12, $directSlices);
        $this->assertSame(
            [
                '2026-01', '2026-02', '2026-03', '2026-04',
                '2026-05', '2026-06', '2026-07', '2026-08',
                '2026-09', '2026-10', '2026-11', '2026-12',
            ],
            $directSlices->pluck('period')->all()
        );
        $this->assertSame(4000.00, round((float) $directSlices->sum('commission_amount'), 2));

        // Combined Super Admin gap slices reconcile each slice's rank allocations to the exact paisa
        $ddSlices = $commissions->where('agent_id', $this->ddAgent->id)->where('is_gap', true);
        $this->assertCount(12, $ddSlices);
        $this->assertSame(6000.00, round((float) $ddSlices->sum('commission_amount'), 2));
        foreach ($ddSlices as $slice) {
            $sliceAllocSum = round((float) CommissionRankAllocation::where('commission_ledger_id', $slice->id)->sum('allocated_amount'), 2);
            $this->assertSame(round((float) $slice->commission_amount, 2), $sliceAllocSum);
        }
    }

    /**
     * BUG-0089: Soft-deleted intermediate upline does not halt hierarchy traversal or get awarded commissions.
     */
    public function test_soft_deleted_intermediate_upline_passes_gap_to_higher_active_ancestor(): void
    {
        $r5 = $this->createAgent(5, $this->branchA, $this->ddAgent);
        $deletedR3 = $this->createAgent(3, $this->branchA, $r5);
        $r1 = $this->createAgent(1, $this->branchA, $deletedR3);
        $deletedR3->delete();

        $customer = $this->createCustomer($r1, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates();
        $deposit = $this->createDeposit($r1, $customer, $scheme, $this->branchA, 100000);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);

        $this->assertSame(0, $commissions->where('agent_id', $deletedR3->id)->count());
        // R5 receives own Rank 5 (0.70% = 700) + gap Ranks 2–4 (1.50+1.00+0.80 = 3.30% = 3300) = 4000
        $this->assertEquals(4000.00, (float) $commissions->where('agent_id', $r5->id)->sum('commission_amount'));
        $this->assertEquals(10000.00, (float) $commissions->sum('commission_amount'));
    }

    /**
     * BUG-0116: Manual rejection prevents recreation; pay() preserves schedule remarks/notes;
     * views render safely when an agent is soft-deleted.
     */
    public function test_manual_rejection_preserved_pay_keeps_schedule_remarks_and_soft_deleted_agent_views_render(): void
    {
        $agent = $this->createAgent(1, $this->branchA, $this->ddAgent);
        $customer = $this->createCustomer($agent, $this->branchA);
        $scheme = $this->createSchemeWithAllRankRates();
        $deposit = $this->createDeposit($agent, $customer, $scheme, $this->branchA, 50000);

        $commissions = $this->commissionService->calculateAndCreateForDeposit($deposit, $this->superAdmin);
        $direct = $commissions->where('agent_id', $agent->id)->firstOrFail();

        $this->commissionService->reject($direct, 'Manual audit rejection', $this->superAdmin);
        $this->assertSame(Commission::STATUS_REJECTED, $direct->fresh()->status);

        // Re-running calculateAndCreateForDeposit must NOT recreate the manually rejected record
        $this->commissionService->calculateAndCreateForDeposit($deposit->fresh(), $this->superAdmin);
        $this->assertSame(
            1,
            Commission::where('deposit_id', $deposit->id)->where('agent_id', $agent->id)->count()
        );
        $this->assertSame(
            0,
            Commission::where('deposit_id', $deposit->id)
                ->where('agent_id', $agent->id)
                ->where('status', '!=', Commission::STATUS_REJECTED)
                ->count()
        );

        // Create a monthly payable commission to verify pay() preserves schedule remarks/Month regex
        $payable = Commission::create([
            'commission_number' => 'COM_PAY_'.uniqid(),
            'agent_id' => $agent->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'base_amount' => 50000,
            'rate' => 1.00,
            'commission_rate' => 1.00,
            'calculated_amount' => 500,
            'commission_amount' => 500,
            'status' => Commission::STATUS_PAYABLE,
            'period' => '2026-03',
            'notes' => 'Year 1 - Month 3/12 (Mar 2026) Spot Commission',
            'payout_remarks' => 'Month 3 of 12 (Mar 2026) - Spot Commission',
        ]);

        // Soft-delete agent and verify pay view, show view, and pay() service handle it cleanly
        $agent->delete();

        $this->actingAs($this->superAdmin)->get(route('admin.commissions.pay', $payable))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.commissions.show', $payable))->assertOk()->assertSee('DELETED');
        $this->actingAs($this->superAdmin)->get(route('admin.commissions.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.commissions.overview'))->assertOk();

        $paid = $this->commissionService->pay($payable, [
            'payment_date' => '2026-03-31',
            'payment_method' => 'BANK_TRANSFER',
            'reference_number' => 'UTR_QAC_999',
            'notes' => 'Disbursed in March batch',
        ], $this->superAdmin);

        $this->assertSame('Month 3 of 12 (Mar 2026) - Spot Commission', $paid->payout_remarks);
        $this->assertStringContainsString('Month 3/12', (string) $paid->notes);
        $this->assertStringContainsString('Disbursed in March batch', (string) $paid->notes);
    }
}
