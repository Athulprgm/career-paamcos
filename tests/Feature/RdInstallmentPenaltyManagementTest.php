<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositInstallmentPenalty;
use App\Models\DepositPenaltyPolicy;
use App\Models\DepositScheme;
use App\Models\FinancialLedgerEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\DepositSettlementService;
use App\Services\RdInstallmentPenaltyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class RdInstallmentPenaltyManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected User $branchAdmin1;

    protected User $branchAdmin2;

    protected User $agentUser;

    protected Branch $branch1;

    protected Branch $branch2;

    protected Agent $agent1;

    protected Customer $customer1;

    protected DepositScheme $rdScheme;

    protected RdInstallmentPenaltyService $penaltyService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penaltyService = app(RdInstallmentPenaltyService::class);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);

        $this->branch1 = Branch::create(['name' => 'RD Penalty Branch 1', 'code' => 'RDP1'.Str::upper(Str::random(4)), 'is_active' => true]);
        $this->branch2 = Branch::create(['name' => 'RD Penalty Branch 2', 'code' => 'RDP2'.Str::upper(Str::random(4)), 'is_active' => true]);

        $this->branchAdmin1 = User::create([
            'name' => 'BA1 Penalty',
            'email' => 'ba1_pen_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1->roles()->attach($adminRole->id);

        $this->branchAdmin2 = User::create([
            'name' => 'BA2 Penalty',
            'email' => 'ba2_pen_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->branchAdmin2->roles()->attach($adminRole->id);

        $this->agentUser = User::create([
            'name' => 'Agent Penalty',
            'email' => 'ag_pen_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->agentUser->roles()->attach($agentRole->id);

        $rank = AgentRank::first();

        $this->agent1 = Agent::create([
            'agent_id' => 'AGPEN'.random_int(10000, 99999),
            'member_code' => 'MPEN'.random_int(10000, 99999),
            'user_id' => $this->agentUser->id,
            'name' => 'RD Penalty Agent',
            'email' => 'ag_pen_'.uniqid().'@example.com',
            'phone' => '96'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'rank_id' => $rank?->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->customer1 = Customer::create([
            'customer_number' => 'CUSTPEN'.random_int(10000, 99999),
            'name' => 'RD Saver',
            'mobile' => '95'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $this->rdScheme = DepositScheme::create([
            'name' => 'RD 1Y Penalty Test',
            'code' => 'RDTST'.Str::upper(Str::random(4)),
            'scheme_type' => DepositScheme::TYPE_RD,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.00,
            'min_amount' => 100,
            'max_amount' => 500000,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'grace_period_days' => 15,
            'allow_premature_withdrawal' => true,
            'lock_in_months' => 0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
    }

    protected function createRdDepositWithCollections(string $startDate = '2026-01-01'): Deposit
    {
        return Deposit::create([
            'deposit_number' => 'DEPRDP'.random_int(100000, 999999),
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $this->rdScheme->id,
            'deposit_type' => DepositScheme::TYPE_RD,
            'amount' => 1000.00,
            'start_date' => $startDate,
            'deposit_date' => $startDate,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'interest_rate' => 8.00,
            'maturity_date' => Carbon::parse($startDate)->addYear()->toDateString(),
            'maturity_amount' => 12500.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->branchAdmin1->id,
        ]);
    }

    public function test_15_day_grace_period_boundary_and_partial_installment_shortfall_penalty(): void
    {
        $deposit = $this->createRdDepositWithCollections('2026-01-01');

        $unpaidInstallment = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 1,
            'due_date' => '2026-01-01',
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $partialInstallment = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 2,
            'due_date' => '2026-02-01',
            'due_amount' => 1000.00,
            'paid_amount' => 400.00,
            'status' => DepositCollection::STATUS_PARTIAL,
        ]);

        // Day 15 after due_date (2026-01-16) is INCLUSIVE grace period -> penalty-free!
        $day15Preview = $this->penaltyService->previewForCollection($unpaidInstallment, Carbon::parse('2026-01-16'));
        $this->assertFalse($day15Preview['applicable']);
        $this->assertTrue($day15Preview['in_grace_period']);
        $this->assertSame('0.00', $day15Preview['penalty_amount']);
        $this->assertNull($this->penaltyService->assessForCollection($unpaidInstallment, Carbon::parse('2026-01-16')));

        // Day 16 after due_date (2026-01-17) -> 2% flat penalty on ₹1,000.00 shortfall = ₹20.00
        $day16Preview = $this->penaltyService->previewForCollection($unpaidInstallment, Carbon::parse('2026-01-17'));
        $this->assertTrue($day16Preview['applicable']);
        $this->assertSame('1000.00', $day16Preview['shortfall_amount']);
        $this->assertSame('2.00', $day16Preview['penalty_percent']);
        $this->assertSame('20.00', $day16Preview['penalty_amount']);

        $penalty1 = $this->penaltyService->assessForCollection($unpaidInstallment, Carbon::parse('2026-01-17'), $this->branchAdmin1);
        $this->assertNotNull($penalty1);
        $this->assertSame('20.00', (string) $penalty1->penalty_amount);

        // Partial installment (₹400 paid of ₹1000 due -> ₹600 shortfall -> 2% = ₹12.00) on Day 16 (2026-02-17)
        $penalty2 = $this->penaltyService->assessForCollection($partialInstallment, Carbon::parse('2026-02-17'), $this->branchAdmin1);
        $this->assertNotNull($penalty2);
        $this->assertSame('600.00', (string) $penalty2->base_shortfall_amount);
        $this->assertSame('12.00', (string) $penalty2->penalty_amount);

        // Re-running assessment & Artisan command does NOT create duplicate penalties
        $reassessed = $this->penaltyService->assessForCollection($unpaidInstallment->fresh(), Carbon::parse('2026-03-01'), $this->branchAdmin1);
        $this->assertSame($penalty1->id, $reassessed->id);

        $this->artisan('deposits:assess-rd-penalties', ['--date' => '2026-03-10'])->assertExitCode(0);
        $this->assertSame(2, DepositInstallmentPenalty::where('deposit_id', $deposit->id)->count());
    }

    public function test_manager_waiver_authorization_penalty_payment_and_settlement_deduction(): void
    {
        $deposit = $this->createRdDepositWithCollections('2025-10-01');

        $inst1 = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 1,
            'due_date' => '2025-10-01',
            'collection_date' => '2025-10-01',
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $inst2 = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 2,
            'due_date' => '2025-11-01',
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $inst3 = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 3,
            'due_date' => '2025-12-01',
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $pen2 = $this->penaltyService->assessForCollection($inst2, Carbon::parse('2025-12-20'), $this->branchAdmin1);
        $pen3 = $this->penaltyService->assessForCollection($inst3, Carbon::parse('2025-12-20'), $this->branchAdmin1);
        $this->assertNotNull($pen2);
        $this->assertNotNull($pen3);

        // Cross-branch manager & Agent cannot waive penalty
        $this->actingAs($this->branchAdmin2)
            ->post(route('admin.deposits.penalties.waive', [$deposit, $pen2]), ['waiver_reason' => 'Unauthorized cross-branch attempt'])
            ->assertForbidden();

        $this->actingAs($this->agentUser)
            ->post(route('admin.deposits.penalties.waive', [$deposit, $pen2]), ['waiver_reason' => 'Agent cannot waive'])
            ->assertForbidden();

        // Same-branch manager waives penalty #2 with mandatory reason
        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.deposits.penalties.waive', [$deposit, $pen2]), [
                'waiver_reason' => 'Customer hospitalized during grace window',
            ])
            ->assertRedirect();

        $pen2->refresh();
        $this->assertSame(DepositInstallmentPenalty::STATUS_WAIVED, $pen2->status);
        $this->assertSame('0.00', $pen2->outstanding_penalty);
        $this->assertDatabaseHas('financial_ledger_entries', [
            'deposit_id' => $deposit->id,
            'account_head' => FinancialLedgerEntry::HEAD_PENALTY_WAIVER,
            'amount' => '20.00',
        ]);

        // Unpaid penalty #3 (₹20.00) is automatically factored into premature closure preview!
        // Collected principal = ₹1,000.00; before 6m -> 2% deduction = ₹20.00; unpaid RD penalty = ₹20.00 -> net = ₹960.00
        $preview = app(DepositSettlementService::class)->previewSettlement($deposit->fresh(), Carbon::parse('2026-01-10'));
        $this->assertSame('1000.00', $preview['principal_decimal']);
        $this->assertSame('20.00', $preview['deduction_amount']);
        $this->assertSame('20.00', $preview['unpaid_penalty_deduction']);
        $this->assertSame('960.00', $preview['net_payout_decimal']);

        // Paying penalty #3 records LATE_PENALTY_INCOME and clears outstanding penalty
        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.deposits.penalties.pay', [$deposit, $pen3]), [
                'amount' => 20.00,
                'payment_reference' => 'PEN-CASH-001',
            ])
            ->assertRedirect();

        $pen3->refresh();
        $this->assertSame(DepositInstallmentPenalty::STATUS_PAID, $pen3->status);
        $this->assertSame('0.00', $pen3->outstanding_penalty);
        $this->assertDatabaseHas('financial_ledger_entries', [
            'deposit_id' => $deposit->id,
            'account_head' => FinancialLedgerEntry::HEAD_LATE_PENALTY_INCOME,
            'amount' => '20.00',
        ]);
    }

    public function test_premature_closure_deducts_unpaid_rd_penalty_marks_it_paid_and_balances_sub_ledger(): void
    {
        $deposit = $this->createRdDepositWithCollections('2025-10-01');

        DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 1,
            'due_date' => '2025-10-01',
            'collection_date' => '2025-10-01',
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        $overdueInst = DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 2,
            'due_date' => '2025-11-01',
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $penalty = $this->penaltyService->assessForCollection($overdueInst, Carbon::parse('2025-12-20'), $this->branchAdmin1);
        $this->assertNotNull($penalty);

        $result = app(DepositSettlementService::class)->executeDirectClose($deposit->fresh(), $this->branchAdmin1, [
            'closure_date' => '2026-01-10',
            'payment_mode' => 'CASH',
        ]);

        $this->assertNull($result['error']);
        $settlement = $result['settlement'];
        $this->assertNotNull($settlement);
        $this->assertSame('20.00', (string) $settlement->deduction_amount);
        $this->assertSame('20.00', (string) $settlement->unpaid_penalty_deduction);
        $this->assertSame('960.00', (string) $settlement->net_payout_amount);

        // Penalty marked PAID automatically upon settlement recovery
        $penalty->refresh();
        $this->assertSame(DepositInstallmentPenalty::STATUS_PAID, $penalty->status);

        // Sub-ledger entries strictly double-entry balanced (DR 1000.00 === CR 20.00 + 20.00 + 960.00)
        $entries = FinancialLedgerEntry::where('deposit_settlement_id', $settlement->id)->get();
        $debits = $entries->where('direction', FinancialLedgerEntry::DIRECTION_DEBIT)->sum('amount');
        $credits = $entries->where('direction', FinancialLedgerEntry::DIRECTION_CREDIT)->sum('amount');
        $this->assertSame('1000.00', number_format((float) $debits, 2, '.', ''));
        $this->assertSame('1000.00', number_format((float) $credits, 2, '.', ''));
    }

    public function test_disabling_the_late_fee_rule_stops_new_fees_even_if_another_scheme_has_its_own_rule(): void
    {
        $deposit = $this->createRdDepositWithCollections('2026-01-01');
        $installment = $this->createUnpaidInstallment($deposit);
        $otherScheme = $this->rdScheme->replicate()->fill(['name' => 'Other RD', 'code' => 'RDOTH'.Str::upper(Str::random(4))]);
        $otherScheme->save();

        DepositPenaltyPolicy::create([
            'policy_key' => "RD_INSTALLMENT_LATE_PENALTY_SCH{$otherScheme->id}",
            'policy_version' => 1,
            'scheme_category' => DepositPenaltyPolicy::CATEGORY_RD,
            'deposit_scheme_id' => $otherScheme->id,
            'grace_period_days' => 0,
            'penalty_percent' => '9.00',
            'penalty_frequency' => DepositPenaltyPolicy::FREQUENCY_ONE_TIME_FLAT,
            'calculation_base' => DepositPenaltyPolicy::BASE_UNPAID_SHORTFALL,
            'effective_from' => '2019-01-01',
            'is_active' => true,
        ]);
        DepositPenaltyPolicy::whereNull('deposit_scheme_id')->update(['is_active' => false]);

        $preview = $this->penaltyService->previewForCollection($installment, Carbon::parse('2026-03-01'));

        $this->assertFalse($preview['applicable']);
        $this->assertSame('0.00', $preview['penalty_amount']);
        $this->assertNull($this->penaltyService->assessForCollection($installment, Carbon::parse('2026-03-01')));
    }

    public function test_late_fees_cannot_be_assessed_as_of_a_future_date(): void
    {
        $deposit = $this->createRdDepositWithCollections(Carbon::today()->toDateString());
        $this->createUnpaidInstallment($deposit);

        $this->actingAs($this->branchAdmin1)
            ->post(route('admin.deposits.penalties.assess', $deposit), [
                'as_of_date' => Carbon::today()->addMonths(6)->toDateString(),
            ])
            ->assertSessionHasErrors('as_of_date');

        $this->assertSame(0, DepositInstallmentPenalty::where('deposit_id', $deposit->id)->count());
    }

    protected function createUnpaidInstallment(Deposit $deposit): DepositCollection
    {
        return DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 1,
            'due_date' => $deposit->start_date->toDateString(),
            'due_amount' => 1000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);
    }
}
