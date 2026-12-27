<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositPreclosurePolicy;
use App\Models\DepositScheme;
use App\Models\DepositSettlement;
use App\Models\FinancialLedgerEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\DepositSettlementService;
use App\Support\DecimalMath;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PreclosurePolicyAndSettlementTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin1;

    protected User $branchAdmin1Checker;

    protected User $branchAdmin2;

    protected Branch $branch1;

    protected Branch $branch2;

    protected Agent $agent1;

    protected Customer $customer1;

    protected DepositSettlementService $settlementService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settlementService = app(DepositSettlementService::class);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 'active']);

        $this->branch1 = Branch::create([
            'name' => 'Settlement Branch One',
            'code' => 'STLBR1'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);
        $this->branch2 = Branch::create([
            'name' => 'Settlement Branch Two',
            'code' => 'STLBR2'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'SA Settlement',
            'email' => 'sa_stl_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin1 = User::create([
            'name' => 'BA1 Maker',
            'email' => 'ba1_stl_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1->roles()->attach($adminRole->id);

        $this->branchAdmin1Checker = User::create([
            'name' => 'BA1 Checker',
            'email' => 'ba1_chk_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch1->id,
        ]);
        $this->branchAdmin1Checker->roles()->attach($adminRole->id);

        $this->branchAdmin2 = User::create([
            'name' => 'BA2 Other Branch',
            'email' => 'ba2_stl_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch2->id,
        ]);
        $this->branchAdmin2->roles()->attach($adminRole->id);

        $rank = AgentRank::first();

        $this->agent1 = Agent::create([
            'agent_id' => 'AGSTL'.random_int(10000, 99999),
            'member_code' => 'MSTL'.random_int(10000, 99999),
            'name' => 'Settlement Advisor',
            'email' => 'ag_stl_'.uniqid().'@example.com',
            'phone' => '98'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'rank_id' => $rank?->id,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->customer1 = Customer::create([
            'customer_number' => 'CUSTSTL'.random_int(10000, 99999),
            'name' => 'Settlement Depositor',
            'mobile' => '97'.random_int(10000000, 99999999),
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    protected function createScheme(string $type, int $tenureYears, float $rate, string $frequency = DepositScheme::FREQ_ONE_TIME): DepositScheme
    {
        return DepositScheme::create([
            'name' => "Test {$type} {$tenureYears}Y",
            'code' => 'TST'.$type.$tenureYears.'Y'.Str::upper(Str::random(4)),
            'scheme_type' => $type,
            'tenure' => $tenureYears,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => $rate,
            'min_amount' => 100,
            'max_amount' => 10000000,
            'collection_frequency' => $frequency,
            'allow_premature_withdrawal' => true,
            'lock_in_months' => 0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);
    }

    protected function createDeposit(DepositScheme $scheme, float $amount, string $startDate, ?float $overrideRate = null): Deposit
    {
        $start = Carbon::parse($startDate);
        $rate = $overrideRate ?? (float) $scheme->interest_rate;
        $maturityDate = Deposit::calculateMaturityDate($start, (int) $scheme->tenure, (string) $scheme->tenure_unit);
        $maturityAmount = Deposit::calculateMaturityAmount(
            $amount,
            $rate,
            (int) $scheme->tenure,
            (string) $scheme->tenure_unit,
            (string) $scheme->scheme_type,
            (string) $scheme->collection_frequency
        );

        return Deposit::create([
            'deposit_number' => 'DEPSTL'.random_int(100000, 999999),
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => $scheme->scheme_type,
            'amount' => $amount,
            'start_date' => $start->toDateString(),
            'deposit_date' => $start->toDateString(),
            'tenure' => $scheme->tenure,
            'tenure_unit' => $scheme->tenure_unit,
            'collection_frequency' => $scheme->collection_frequency,
            'interest_rate' => $rate,
            'maturity_date' => $maturityDate->toDateString(),
            'maturity_amount' => $maturityAmount,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->branchAdmin1->id,
        ]);
    }

    public function test_fd_preclosure_policy_boundaries_across_all_1_to_6_year_tenures(): void
    {
        $expectedHoldings = [
            1 => 6,
            2 => 12,
            3 => 18,
            4 => 24,
            5 => 36,
            6 => 48,
        ];

        $startDate = '2025-01-15';

        foreach ($expectedHoldings as $years => $holdingMonths) {
            $scheme = $this->createScheme(DepositScheme::TYPE_FD, $years, 9.00);
            $deposit = $this->createDeposit($scheme, 100000.00, $startDate);
            $eligibilityDate = Carbon::parse($startDate)->addMonthsNoOverflow($holdingMonths);
            $maturityDate = Carbon::parse($startDate)->addYearsNoOverflow($years);

            // 1. Exact day BEFORE holding-period eligibility -> 2% principal deduction, 0% interest
            $beforeEligibility = $this->settlementService->previewSettlement($deposit, $eligibilityDate->copy()->subDay());
            $this->assertTrue($beforeEligibility['allowed']);
            $this->assertSame(DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY, $beforeEligibility['settlement_type']);
            $this->assertSame($holdingMonths, $beforeEligibility['holding_period_months']);
            $this->assertSame('0.00', $beforeEligibility['effective_rate_decimal']);
            $this->assertSame('0.00', $beforeEligibility['gross_interest_decimal']);
            $this->assertSame('2.00', $beforeEligibility['deduction_percent']);
            $this->assertSame('2000.00', $beforeEligibility['deduction_amount']);
            $this->assertSame('98000.00', $beforeEligibility['net_payout_decimal']);

            // 2. Exact eligibility day -> 5% simple interest on actual elapsed days, 0% deduction
            $onEligibility = $this->settlementService->previewSettlement($deposit, $eligibilityDate);
            $expectedDays = (int) Carbon::parse($startDate)->diffInDays($eligibilityDate);
            $expectedInterest = DecimalMath::round(
                DecimalMath::div(DecimalMath::mul(DecimalMath::mul('100000.00', '5.00'), (string) $expectedDays), '36500'),
                2
            );
            $expectedPayout = DecimalMath::add('100000.00', $expectedInterest, 2);

            $this->assertTrue($onEligibility['allowed']);
            $this->assertSame(DepositSettlement::TYPE_PREMATURE_ELIGIBLE, $onEligibility['settlement_type']);
            $this->assertSame('5.00', $onEligibility['effective_rate_decimal']);
            $this->assertSame('0.00', $onEligibility['deduction_amount']);
            $this->assertSame($expectedInterest, $onEligibility['gross_interest_decimal']);
            $this->assertSame($expectedPayout, $onEligibility['net_payout_decimal']);

            // 3. Exact maturity date -> MATURITY settlement
            $onMaturity = $this->settlementService->previewSettlement($deposit, $maturityDate);
            $this->assertFalse($onMaturity['is_premature']);
            $this->assertSame(DepositSettlement::TYPE_MATURITY, $onMaturity['settlement_type']);
            $this->assertSame('0.00', $onMaturity['deduction_amount']);
        }
    }

    public function test_rd_preclosure_policy_boundaries_and_partial_collections_across_1_to_7_years(): void
    {
        $rdMatrix = [
            1 => ['holding' => 6, 'rate' => '2.00'],
            2 => ['holding' => 12, 'rate' => '3.00'],
            3 => ['holding' => 18, 'rate' => '4.00'],
            4 => ['holding' => 24, 'rate' => '5.00'],
            5 => ['holding' => 36, 'rate' => '5.00'],
            6 => ['holding' => 48, 'rate' => '5.00'],
            7 => ['holding' => 60, 'rate' => '5.00'],
        ];

        $startDate = '2025-01-01';

        foreach ($rdMatrix as $years => $expected) {
            $scheme = $this->createScheme(DepositScheme::TYPE_RD, $years, 8.50, DepositScheme::FREQ_MONTHLY);
            $deposit = $this->createDeposit($scheme, 1000.00, $startDate);

            // Seed 4 paid installments: 3 full (1000) + 1 partial (500) = 3500.00 collected principal
            $paidAmounts = [1 => 1000.00, 2 => 1000.00, 3 => 1000.00, 4 => 500.00];
            foreach ($paidAmounts as $instNo => $paidAmt) {
                DepositCollection::create([
                    'deposit_id' => $deposit->id,
                    'customer_id' => $this->customer1->id,
                    'branch_id' => $this->branch1->id,
                    'agent_id' => $this->agent1->id,
                    'installment_number' => $instNo,
                    'due_date' => Carbon::parse($startDate)->addMonthsNoOverflow($instNo - 1)->toDateString(),
                    'collection_date' => Carbon::parse($startDate)->addMonthsNoOverflow($instNo - 1)->toDateString(),
                    'due_amount' => 1000.00,
                    'paid_amount' => $paidAmt,
                    'status' => $paidAmt >= 1000.00 ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_PARTIAL,
                ]);
            }

            $eligibilityDate = Carbon::parse($startDate)->addMonthsNoOverflow($expected['holding']);

            // Before eligibility: 2% deduction on collected principal (3500.00 -> 70.00 deduction -> 3430.00 net)
            $before = $this->settlementService->previewSettlement($deposit->fresh(), $eligibilityDate->copy()->subDay());
            $this->assertSame(DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY, $before['settlement_type']);
            $this->assertSame('3500.00', $before['principal_decimal']);
            $this->assertSame('0.00', $before['gross_interest_decimal']);
            $this->assertSame('2.00', $before['deduction_percent']);
            $this->assertSame('70.00', $before['deduction_amount']);
            $this->assertSame('3430.00', $before['net_payout_decimal']);

            // On eligibility date: simple product method on actual paid installments at configured RD pre-closure rate
            $eligible = $this->settlementService->previewSettlement($deposit->fresh(), $eligibilityDate);
            $this->assertSame(DepositSettlement::TYPE_PREMATURE_ELIGIBLE, $eligible['settlement_type']);
            $this->assertSame($expected['rate'], $eligible['effective_rate_decimal']);
            $this->assertSame('3500.00', $eligible['principal_decimal']);
            $this->assertSame('0.00', $eligible['deduction_amount']);

            // Manual independent calculation: sum_{i=0..k-1}(paid_i * (k - i)) * rate / 1200 for k = 4 funded installments
            $productSum = (1000 * 4) + (1000 * 3) + (1000 * 2) + (500 * 1);
            $expectedInterest = DecimalMath::round(
                DecimalMath::div(DecimalMath::mul((string) $productSum, $expected['rate']), '1200'),
                2
            );
            $this->assertSame($expectedInterest, $eligible['gross_interest_decimal']);
            $this->assertSame(DecimalMath::add('3500.00', $expectedInterest, 2), $eligible['net_payout_decimal']);
        }
    }

    public function test_dd_pigmy_preclosure_deductions_principal_only_window_and_maturity_rates(): void
    {
        $ddMatrix = [
            1 => ['rate' => 6.00, 'holding' => 7, 'deduction' => '4.00'],
            2 => ['rate' => 6.50, 'holding' => 18, 'deduction' => '5.00'],
            3 => ['rate' => 7.00, 'holding' => 24, 'deduction' => '5.00'],
        ];

        $startDate = '2025-01-01';

        foreach ($ddMatrix as $years => $rule) {
            $scheme = $this->createScheme(DepositScheme::TYPE_DD, $years, $rule['rate'], DepositScheme::FREQ_DAILY);
            $deposit = $this->createDeposit($scheme, 100.00, $startDate, $rule['rate']);

            // Seed 100 daily collections of ₹100 = ₹10,000 collected principal
            DepositCollection::create([
                'deposit_id' => $deposit->id,
                'customer_id' => $this->customer1->id,
                'branch_id' => $this->branch1->id,
                'agent_id' => $this->agent1->id,
                'installment_number' => 1,
                'due_date' => $startDate,
                'collection_date' => $startDate,
                'due_amount' => 10000.00,
                'paid_amount' => 10000.00,
                'status' => DepositCollection::STATUS_PAID,
            ]);

            $eligibilityDate = Carbon::parse($startDate)->addMonthsNoOverflow($rule['holding']);
            $maturityDate = Carbon::parse($startDate)->addYearsNoOverflow($years);

            // 1. Before holding period (day prior): deduct 4% (1Y) or 5% (2Y/3Y), 0% interest
            $before = $this->settlementService->previewSettlement($deposit->fresh(), $eligibilityDate->copy()->subDay());
            $expectedDeduction = DecimalMath::percent('10000.00', $rule['deduction']);
            $this->assertSame(DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY, $before['settlement_type']);
            $this->assertSame($rule['deduction'], $before['deduction_percent']);
            $this->assertSame($expectedDeduction, $before['deduction_amount']);
            $this->assertSame('0.00', $before['gross_interest_decimal']);
            $this->assertSame(DecimalMath::sub('10000.00', $expectedDeduction, 2), $before['net_payout_decimal']);

            // 2. On eligibility date (and day before maturity): PRINCIPAL ONLY (0% interest, 0% deduction)
            foreach ([$eligibilityDate, $maturityDate->copy()->subDay()] as $windowDate) {
                $inWindow = $this->settlementService->previewSettlement($deposit->fresh(), $windowDate);
                $this->assertSame(DepositSettlement::TYPE_PREMATURE_ELIGIBLE, $inWindow['settlement_type']);
                $this->assertSame('0.00', $inWindow['effective_rate_decimal']);
                $this->assertSame('0.00', $inWindow['gross_interest_decimal']);
                $this->assertSame('0.00', $inWindow['deduction_amount']);
                $this->assertSame('10000.00', $inWindow['net_payout_decimal']);
            }

            // 3. On maturity date: contractual DD simple interest rate (6%, 6.5%, 7%) preserved
            $matured = $this->settlementService->previewSettlement($deposit->fresh(), $maturityDate);
            $this->assertFalse($matured['is_premature']);
            $this->assertSame(DepositSettlement::TYPE_MATURITY, $matured['settlement_type']);
            $this->assertSame(number_format($rule['rate'], 2, '.', ''), $matured['effective_rate_decimal']);
        }
    }

    public function test_effective_date_policy_versioning_preserves_existing_deposits(): void
    {
        $scheme = $this->createScheme(DepositScheme::TYPE_FD, 1, 9.00);
        $historicalDeposit = $this->createDeposit($scheme, 50000.00, '2025-01-01');

        // Publish v2 FD_1Y policy effective from 2026-06-01 with 8 months holding and 6.00% eligible interest
        $response = $this->actingAs($this->superAdmin)->post(route('superadmin.financial-policies.preclosure.store'), [
            'scheme_category' => DepositPreclosurePolicy::CATEGORY_FD,
            'tenure_years' => 1,
            'holding_period_months' => 8,
            'pre_eligibility_deduction_percent' => 3.00,
            'eligible_interest_rate' => 6.00,
            'eligible_payout_mode' => DepositPreclosurePolicy::PAYOUT_SIMPLE_INTEREST,
            'allow_before_holding_period' => true,
            'effective_from' => '2026-06-01',
            'notes' => 'Revision v2 for future deposits only',
        ]);
        $response->assertRedirect();

        // Historical deposit (opened 2025-01-01) STILL resolves v1 (6 months, 5.00%, 2.00% deduction)
        $historicalPreview = $this->settlementService->previewSettlement($historicalDeposit, Carbon::parse('2025-07-01'));
        $this->assertSame(1, $historicalPreview['policy_version']);
        $this->assertSame(6, $historicalPreview['holding_period_months']);
        $this->assertSame('5.00', $historicalPreview['effective_rate_decimal']);

        // New deposit opened on 2026-06-15 resolves v2 (8 months, 6.00%, 3.00% deduction)
        $newDeposit = $this->createDeposit($scheme, 50000.00, '2026-06-15');
        $newPreviewBefore = $this->settlementService->previewSettlement($newDeposit, Carbon::parse('2027-01-15'));
        $this->assertSame(2, $newPreviewBefore['policy_version']);
        $this->assertSame(8, $newPreviewBefore['holding_period_months']);
        $this->assertSame(DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY, $newPreviewBefore['settlement_type']);
        $this->assertSame('3.00', $newPreviewBefore['deduction_percent']);
        $this->assertSame('1500.00', $newPreviewBefore['deduction_amount']);
    }

    public function test_maker_checker_settlement_enforces_segregation_branch_isolation_idempotency_ledger_balance_and_commission_clawback(): void
    {
        $scheme = $this->createScheme(DepositScheme::TYPE_FD, 1, 9.00);
        $deposit = $this->createDeposit($scheme, 100000.00, '2025-01-01');

        // Seed 1 unpaid PENDING commission and 1 already-PAID commission on this deposit
        $unpaidCommission = Commission::create([
            'commission_number' => 'COMUNP'.random_int(10000, 99999),
            'deposit_id' => $deposit->id,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'base_amount' => 100000.00,
            'commission_rate' => 2.00,
            'commission_amount' => 2000.00,
            'status' => Commission::STATUS_PENDING,
        ]);

        $paidCommission = Commission::create([
            'commission_number' => 'COMPAID'.random_int(10000, 99999),
            'deposit_id' => $deposit->id,
            'agent_id' => $this->agent1->id,
            'branch_id' => $this->branch1->id,
            'base_amount' => 100000.00,
            'commission_rate' => 1.50,
            'commission_amount' => 1500.00,
            'status' => Commission::STATUS_PAID,
            'paid_at' => now()->subDays(10),
        ]);

        // Cross-branch admin is forbidden from previewing or requesting settlement
        $this->actingAs($this->branchAdmin2)
            ->getJson(route('admin.deposits.settlement-preview', ['deposit' => $deposit, 'closure_date' => '2025-04-01']))
            ->assertForbidden();

        // Same-branch admin gets accurate preview JSON (before 6m -> 2% deduction = ₹2,000, net ₹98,000)
        $this->actingAs($this->branchAdmin1)
            ->getJson(route('admin.deposits.settlement-preview', ['deposit' => $deposit, 'closure_date' => '2025-04-01']))
            ->assertOk()
            ->assertJsonPath('preview.settlement_type', DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY)
            ->assertJsonPath('preview.deduction_amount', '2000.00')
            ->assertJsonPath('preview.net_payout_decimal', '98000.00')
            ->assertJsonPath('preview.commission_impact.unpaid_count', 1)
            ->assertJsonPath('preview.commission_impact.paid_clawback_count', 1);

        // Maker submits settlement request with explicit idempotency key
        $idempotencyKey = 'STL-IDEMP-'.Str::random(12);
        $settlement1 = $this->settlementService->requestSettlement($deposit, [
            'closure_date' => '2025-04-01',
            'payment_mode' => 'BANK_TRANSFER',
            'payment_reference' => 'UTR123456',
            'idempotency_key' => $idempotencyKey,
        ], $this->branchAdmin1);

        $this->assertSame(DepositSettlement::STATUS_PENDING_APPROVAL, $settlement1->status);

        // Replaying the exact same idempotency_key returns the same record (no duplicate)
        $replayed = $this->settlementService->requestSettlement($deposit, [
            'closure_date' => '2025-04-01',
            'payment_mode' => 'BANK_TRANSFER',
            'idempotency_key' => $idempotencyKey,
        ], $this->branchAdmin1);
        $this->assertSame($settlement1->id, $replayed->id);

        // A second DIFFERENT request while pending is rejected (duplicate/concurrent guard)
        try {
            $this->settlementService->requestSettlement($deposit, [
                'closure_date' => '2025-04-02',
                'payment_mode' => 'CASH',
                'idempotency_key' => 'STL-SECOND-'.Str::random(12),
            ], $this->branchAdmin1);
            $this->fail('Expected ValidationException for duplicate pending settlement.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('settlement', $e->errors());
        }

        // Segregation of duties: maker (Branch Admin 1) cannot approve own settlement request
        try {
            $this->settlementService->approveAndExecuteSettlement($settlement1, $this->branchAdmin1);
            $this->fail('Expected ValidationException for maker self-approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('authorization', $e->errors());
        }

        // Reject releases active_deposit_lock_key so a fresh request can be submitted
        $this->actingAs($this->branchAdmin1Checker)
            ->post(route('admin.deposits.settlements.reject', [$deposit, $settlement1]), [
                'rejection_reason' => 'Confirm customer bank account number first',
            ])
            ->assertRedirect();

        $settlement1->refresh();
        $this->assertSame(DepositSettlement::STATUS_REJECTED, $settlement1->status);
        $this->assertNull($settlement1->active_deposit_lock_key);

        // Submit new request and approve by Checker (Branch Admin 1 Checker)
        $settlement2 = $this->settlementService->requestSettlement($deposit->fresh(), [
            'closure_date' => '2025-04-01',
            'payment_mode' => 'BANK_TRANSFER',
            'payment_reference' => 'UTR999888',
            'idempotency_key' => 'STL-APPROVED-'.Str::random(12),
        ], $this->branchAdmin1);

        $this->actingAs($this->branchAdmin1Checker)
            ->post(route('admin.deposits.settlements.approve', [$deposit, $settlement2]), [
                'approval_remarks' => 'Verified and authorized',
            ])
            ->assertRedirect();

        $settlement2->refresh();
        $deposit->refresh();
        $unpaidCommission->refresh();
        $paidCommission->refresh();

        $this->assertSame(DepositSettlement::STATUS_COMPLETED, $settlement2->status);
        $this->assertSame(Deposit::STATUS_CLOSED, $deposit->status);
        $this->assertNotNull($settlement2->voucher_number);
        $this->assertSame('98000.00', (string) $settlement2->net_payout_amount);

        // Accounting sub-ledger must be strictly double-entry balanced (Debits === Credits)
        $ledgerEntries = FinancialLedgerEntry::where('deposit_settlement_id', $settlement2->id)->get();
        $this->assertNotEmpty($ledgerEntries);
        $debits = $ledgerEntries->where('direction', FinancialLedgerEntry::DIRECTION_DEBIT)->reduce(
            fn (string $carry, FinancialLedgerEntry $e) => DecimalMath::add($carry, (string) $e->amount, 2),
            '0.00'
        );
        $credits = $ledgerEntries->where('direction', FinancialLedgerEntry::DIRECTION_CREDIT)->reduce(
            fn (string $carry, FinancialLedgerEntry $e) => DecimalMath::add($carry, (string) $e->amount, 2),
            '0.00'
        );
        $this->assertSame($debits, $credits);
        $this->assertSame(1, $ledgerEntries->where('account_head', FinancialLedgerEntry::HEAD_PRECLOSURE_DEDUCTION_INCOME)->count());

        // Commission integration: unpaid commission reversed (REJECTED); historical PAID commission preserved & clawback logged
        $this->assertSame(Commission::STATUS_REJECTED, $unpaidCommission->status);
        $this->assertSame(Commission::STATUS_PAID, $paidCommission->status);

        $clawbacks = CommissionClawback::where('deposit_id', $deposit->id)->get();
        $this->assertCount(1, $clawbacks);
        $this->assertSame($paidCommission->id, $clawbacks->first()->commission_id);
        $this->assertSame('1500.00', (string) $clawbacks->first()->clawback_amount);

        // Attempting a second direct close on already CLOSED deposit is blocked cleanly
        $secondClose = $this->settlementService->executeDirectClose($deposit, $this->superAdmin);
        $this->assertNotNull($secondClose['error']);
        $this->assertCount(1, CommissionClawback::where('deposit_id', $deposit->id)->get());
    }

    public function test_closure_cannot_be_dated_in_the_future_or_before_the_deposit_started(): void
    {
        $scheme = $this->createScheme(DepositScheme::TYPE_FD, 1, 9.00);
        $startDate = Carbon::today()->subMonths(2);
        $deposit = $this->createDeposit($scheme, 100000.00, $startDate->toDateString());

        foreach ([Carbon::today()->addYears(2), $startDate->copy()->subDay()] as $closureDate) {
            $this->actingAs($this->superAdmin)
                ->post(route('admin.deposits.close', $deposit), ['closure_date' => $closureDate->toDateString()])
                ->assertSessionHas('error');

            try {
                $this->settlementService->requestSettlement($deposit, [
                    'closure_date' => $closureDate->toDateString(),
                    'payment_mode' => 'CASH',
                ], $this->branchAdmin1);
                $this->fail('Expected the closure date to be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('closure_date', $e->errors());
            }
        }

        $this->assertSame(Deposit::STATUS_ACTIVE, $deposit->fresh()->status);
        $this->assertSame(0, DepositSettlement::where('deposit_id', $deposit->id)->count());
    }

    public function test_recurring_maturity_payout_follows_the_installments_actually_collected(): void
    {
        $scheme = $this->createScheme(DepositScheme::TYPE_RD, 1, 9.00, DepositScheme::FREQ_MONTHLY);
        $deposit = $this->createDeposit($scheme, 1000.00, '2025-01-01');
        $unpaid = null;

        foreach ([1 => 1000.00, 2 => 1000.00, 3 => 0.00] as $instNo => $paidAmount) {
            $unpaid = DepositCollection::create([
                'deposit_id' => $deposit->id,
                'customer_id' => $this->customer1->id,
                'branch_id' => $this->branch1->id,
                'agent_id' => $this->agent1->id,
                'installment_number' => $instNo,
                'due_date' => Carbon::parse('2025-01-01')->addMonthsNoOverflow($instNo - 1)->toDateString(),
                'due_amount' => 1000.00,
                'paid_amount' => $paidAmount,
                'status' => $paidAmount > 0 ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_DUE,
            ]);
        }

        $contractualInterest = DecimalMath::sub((string) $deposit->maturity_amount, '12000.00', 2);
        $expectedInterest = DecimalMath::round(DecimalMath::div(DecimalMath::mul($contractualInterest, '2000.00'), '12000.00'), 2);

        $preview = $this->settlementService->previewSettlement($deposit->fresh(), Carbon::parse('2026-01-01'));

        $this->assertSame('2000.00', $preview['principal_decimal']);
        $this->assertSame($expectedInterest, $preview['gross_interest_decimal']);
        $this->assertSame(DecimalMath::add('2000.00', $expectedInterest, 2), $preview['net_payout_decimal']);

        DepositCollection::where('deposit_id', $deposit->id)->whereKeyNot($unpaid->id)->delete();

        $nothingPaid = $this->settlementService->previewSettlement($deposit->fresh(), Carbon::parse('2026-01-01'));

        $this->assertSame('0.00', $nothingPaid['principal_decimal']);
        $this->assertSame('0.00', $nothingPaid['net_payout_decimal']);
    }

    public function test_disabling_the_newest_rule_brings_the_previous_version_back(): void
    {
        $this->publishFdRule(['effective_from' => '2025-01-01', 'holding_period_months' => 8]);
        $this->publishFdRule(['effective_from' => '2025-06-01', 'holding_period_months' => 10]);

        $newest = DepositPreclosurePolicy::where('policy_key', 'FD_1Y')->where('policy_version', 3)->firstOrFail();
        $this->actingAs($this->superAdmin)->post(route('superadmin.financial-policies.preclosure.toggle', $newest));

        $scheme = $this->createScheme(DepositScheme::TYPE_FD, 1, 9.00);
        $deposit = $this->createDeposit($scheme, 50000.00, '2025-07-01');

        $this->assertSame(2, $this->settlementService->resolvePolicy($deposit)->policy_version);
    }

    public function test_a_rule_with_an_end_date_does_not_end_the_rule_it_temporarily_overrides(): void
    {
        $this->publishFdRule(['effective_from' => '2025-01-01', 'holding_period_months' => 8]);
        $this->publishFdRule(['effective_from' => '2025-03-01', 'effective_to' => '2025-03-31', 'holding_period_months' => 3]);

        $scheme = $this->createScheme(DepositScheme::TYPE_FD, 1, 9.00);

        $during = $this->createDeposit($scheme, 50000.00, '2025-03-15');
        $after = $this->createDeposit($scheme, 50000.00, '2025-05-01');

        $this->assertSame(3, $this->settlementService->resolvePolicy($during)->policy_version);
        $this->assertSame(2, $this->settlementService->resolvePolicy($after)->policy_version);
    }

    public function test_scheme_specific_rule_must_belong_to_the_chosen_deposit_type_and_errors_are_shown(): void
    {
        $rdScheme = $this->createScheme(DepositScheme::TYPE_RD, 1, 8.00, DepositScheme::FREQ_MONTHLY);

        $this->from(route('superadmin.financial-policies.index'))
            ->publishFdRule(['effective_from' => '2025-01-01', 'deposit_scheme_id' => $rdScheme->id])
            ->assertSessionHasErrors('deposit_scheme_id');

        $this->assertSame(0, DepositPreclosurePolicy::where('deposit_scheme_id', $rdScheme->id)->count());

        $this->followingRedirects()
            ->from(route('superadmin.financial-policies.index'))
            ->publishFdRule(['effective_from' => '2025-01-01', 'deposit_scheme_id' => $rdScheme->id])
            ->assertSee('The chosen scheme is not a Fixed Deposit (FD) scheme.');
    }

    public function test_daily_deposit_early_closure_interest_is_paid_on_the_average_days_held(): void
    {
        $this->actingAs($this->superAdmin)->post(route('superadmin.financial-policies.preclosure.store'), [
            'scheme_category' => DepositPreclosurePolicy::CATEGORY_DD,
            'tenure_years' => 1,
            'holding_period_months' => 1,
            'pre_eligibility_deduction_percent' => 4,
            'eligible_interest_rate' => 4,
            'eligible_payout_mode' => DepositPreclosurePolicy::PAYOUT_SIMPLE_INTEREST,
            'effective_from' => '2025-01-01',
        ])->assertRedirect();

        $scheme = $this->createScheme(DepositScheme::TYPE_DD, 1, 6.00, DepositScheme::FREQ_DAILY);
        $deposit = $this->createDeposit($scheme, 100.00, '2025-01-02');
        DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer1->id,
            'branch_id' => $this->branch1->id,
            'agent_id' => $this->agent1->id,
            'installment_number' => 1,
            'due_date' => '2025-01-02',
            'due_amount' => 9000.00,
            'paid_amount' => 9000.00,
            'status' => DepositCollection::STATUS_PAID,
        ]);

        // 90 days held: ₹9,000 × 4% × (90 + 1) / 2 / 365
        $preview = $this->settlementService->previewSettlement($deposit->fresh(), Carbon::parse('2025-04-02'));

        $this->assertSame('44.88', $preview['gross_interest_decimal']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function publishFdRule(array $overrides): TestResponse
    {
        return $this->actingAs($this->superAdmin)->post(route('superadmin.financial-policies.preclosure.store'), array_merge([
            'scheme_category' => DepositPreclosurePolicy::CATEGORY_FD,
            'tenure_years' => 1,
            'holding_period_months' => 6,
            'pre_eligibility_deduction_percent' => 2,
            'eligible_interest_rate' => 5,
            'eligible_payout_mode' => DepositPreclosurePolicy::PAYOUT_SIMPLE_INTEREST,
        ], $overrides));
    }
}
