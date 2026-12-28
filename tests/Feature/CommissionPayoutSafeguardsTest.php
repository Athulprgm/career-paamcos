<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\FinancialLedgerEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\CommissionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommissionPayoutSafeguardsTest extends TestCase
{
    use DatabaseTransactions;

    private User $superAdmin;

    private Branch $branch;

    private Agent $agent;

    private Deposit $deposit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->roles()->attach(Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active'])->id);

        $this->branch = Branch::firstOrCreate(['code' => 'BR_PAYOUT'], ['name' => 'Payout Branch', 'status' => 'active']);
        $rank = AgentRank::firstOrCreate(['level' => 1], ['code' => 'ADV_PAYOUT', 'name' => 'Advisor']);

        $this->agent = Agent::create([
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'agent_id' => 'AGPO'.random_int(1000, 9999),
            'agent_code' => 'AGPO'.random_int(1000, 9999),
            'name' => 'Payout Agent',
            'email' => 'payout_agent_'.uniqid().'@example.com',
            'phone' => '98'.random_int(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'customer_number' => 'CUSTPO'.random_int(1000, 9999),
            'name' => 'Payout Customer',
            'phone' => '97'.random_int(10000000, 99999999),
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $scheme = DepositScheme::create([
            'name' => 'Payout Safeguard FD',
            'code' => 'FD_PO_'.random_int(100, 999),
            'scheme_type' => DepositScheme::TYPE_FD,
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'min_amount' => 1000,
            'max_amount' => 1000000,
            'interest_rate' => 7.0,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->deposit = Deposit::create([
            'deposit_number' => 'DEP_PO_'.random_int(1000, 9999),
            'customer_id' => $customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => DepositScheme::TYPE_FD,
            'amount' => 50000,
            'start_date' => Carbon::today(),
            'maturity_date' => Carbon::today()->addYears(3),
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.0,
            'status' => Deposit::STATUS_ACTIVE,
        ]);
    }

    private function commission(
        string $amount,
        string $status,
        int $payoutYear = 1,
        ?string $period = null,
        string $commissionType = Commission::TYPE_REGULAR
    ): Commission {
        return Commission::create([
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'deposit_id' => $this->deposit->id,
            'commission_type' => $commissionType,
            'base_amount' => 50000,
            'rate' => 1,
            'commission_amount' => $amount,
            'status' => $status,
            'payout_year' => $payoutYear,
            'period' => $period ?? now()->format('Y-m'),
        ]);
    }

    private function clawback(string $amount): CommissionClawback
    {
        $paid = $this->commission($amount, Commission::STATUS_PAID);

        return CommissionClawback::create([
            'clawback_number' => 'CLW-'.uniqid(),
            'commission_id' => $paid->id,
            'deposit_id' => $this->deposit->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'original_paid_amount' => $amount,
            'clawback_amount' => $amount,
            'recovered_amount' => 0,
            'status' => CommissionClawback::STATUS_PENDING_RECOVERY,
            'reason' => 'Premature closure',
        ]);
    }

    private function pay(Commission $commission, array $data = []): Commission
    {
        return app(CommissionService::class)->pay($commission, ['payment_method' => 'CASH'] + $data, $this->superAdmin);
    }

    public function test_future_commission_cannot_be_approved_marked_payable_or_paid(): void
    {
        $service = app(CommissionService::class);
        $attempts = [
            fn () => $service->approve($this->commission('500.00', Commission::STATUS_PENDING, 2), $this->superAdmin),
            fn () => $service->markPayable($this->commission('500.00', Commission::STATUS_APPROVED, 1, now()->addMonthsNoOverflow(2)->format('Y-m')), $this->superAdmin),
            fn () => $this->pay($this->commission('500.00', Commission::STATUS_PAYABLE, 3)),
        ];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
                $this->fail('A future commission was processed.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('not due until', $e->getMessage());
            }
        }
    }

    public function test_commission_becomes_due_when_its_policy_year_starts(): void
    {
        $commission = $this->commission('500.00', Commission::STATUS_PENDING, 2);

        $this->travel(1)->years();

        $approved = app(CommissionService::class)->approve($commission, $this->superAdmin);
        $this->assertSame(Commission::STATUS_APPROVED, $approved->status);
    }

    public function test_outstanding_clawback_is_recovered_from_following_payouts(): void
    {
        $clawback = $this->clawback('800.00');

        $first = $this->pay($this->commission('500.00', Commission::STATUS_PAYABLE));

        $this->assertSame('500.00', $first->clawback_deducted_amount);
        $this->assertSame(0.0, $first->net_payable_amount);
        $this->assertSame(CommissionClawback::STATUS_PARTIALLY_RECOVERED, $clawback->refresh()->status);

        $second = $this->pay($this->commission('1000.00', Commission::STATUS_PAYABLE));

        $this->assertSame('300.00', $second->clawback_deducted_amount);
        $this->assertSame(700.0, $second->net_payable_amount);
        $this->assertSame(CommissionClawback::STATUS_RECOVERED, $clawback->refresh()->status);
        $this->assertSame('800.00', $clawback->recovered_amount);
        $this->assertEquals(800.0, (float) FinancialLedgerEntry::where('deposit_id', $this->deposit->id)
            ->where('account_head', FinancialLedgerEntry::HEAD_COMMISSION_CLAWBACK_RECEIVABLE)
            ->where('direction', FinancialLedgerEntry::DIRECTION_CREDIT)
            ->sum('amount'));
    }

    public function test_payment_is_refused_when_the_deduction_shown_to_the_payer_is_stale(): void
    {
        $clawback = $this->clawback('200.00');
        $commission = $this->commission('500.00', Commission::STATUS_PAYABLE);

        try {
            $this->pay($commission, ['expected_clawback_deduction' => '0.00']);
            $this->fail('Payment with a stale deduction was accepted.');
        } catch (ValidationException) {
            $this->assertSame(Commission::STATUS_PAYABLE, $commission->refresh()->status);
            $this->assertSame('0.00', $clawback->refresh()->recovered_amount);
        }
    }

    public function test_payment_form_and_voucher_show_the_net_amount(): void
    {
        $this->clawback('200.00');
        $commission = $this->commission('500.00', Commission::STATUS_PAYABLE);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.pay', $commission))
            ->assertOk()
            ->assertSee('Clawback recovery')
            ->assertSee('Confirm disbursement of ₹300.00', false);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.commissions.process-payment', $commission), [
                'payment_date' => now()->toDateString(),
                'payment_method' => 'CASH',
                'expected_clawback_deduction' => '200.00',
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->superAdmin)->get(route('admin.commissions.show', $commission))->assertOk()->assertSee('Clawback Recovered');
        $this->actingAs($this->superAdmin)->get(route('admin.commissions.voucher', $commission))->assertOk()->assertSee('Commission Clawback Recovery');
    }

    public function test_future_commission_shows_due_date_instead_of_approve_button(): void
    {
        $commission = $this->commission('500.00', Commission::STATUS_PENDING, 2);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.show', $commission))
            ->assertOk()
            ->assertSee('Due from')
            ->assertDontSee(route('admin.commissions.approve', $commission), false);
    }

    public function test_spot_commissions_show_approve_tick_button_and_can_be_processed_immediately(): void
    {
        $futureMonthPeriod = now()->addMonthsNoOverflow(2)->format('Y-m');
        $spotCommission = $this->commission('120.00', Commission::STATUS_PENDING, 1, $futureMonthPeriod, Commission::TYPE_SPOT);
        $futureRegularCommission = $this->commission('25.00', Commission::STATUS_PENDING, 2, now()->addYear()->format('Y-m'), Commission::TYPE_REGULAR);

        $indexResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['search' => $this->deposit->deposit_number]));

        $indexResponse->assertSee(route('admin.commissions.approve', $spotCommission), false);
        $indexResponse->assertDontSee(route('admin.commissions.approve', $futureRegularCommission), false);

        $showResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.show', $spotCommission));

        $showResponse->assertSee(route('admin.commissions.approve', $spotCommission), false);
        $showResponse->assertDontSee('Due from');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.commissions.approve', $spotCommission))
            ->assertSessionHas('success');

        $this->assertSame(Commission::STATUS_APPROVED, $spotCommission->refresh()->status);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.commissions.mark-payable', $spotCommission))
            ->assertSessionHas('success');

        $this->assertSame(Commission::STATUS_PAYABLE, $spotCommission->refresh()->status);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.commissions.process-payment', $spotCommission), [
                'payment_date' => now()->toDateString(),
                'payment_method' => 'CASH',
            ])
            ->assertSessionHas('success');

        $this->assertSame(Commission::STATUS_PAID, $spotCommission->refresh()->status);
    }

    public function test_maturity_cannot_be_forced_before_the_maturity_date(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.mature', $this->deposit), ['force_early_maturity' => 1])
            ->assertSessionHas('error');

        $this->assertSame(Deposit::STATUS_ACTIVE, $this->deposit->refresh()->status);
    }
}
