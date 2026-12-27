<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeInterestRate;
use App\Models\DepositSchemeRankCommission;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DepositAndCommissionAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected AgentRank $rank;

    protected Agent $agentOne;

    protected Agent $agentTwo;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(
            ['slug' => 'super_admin'],
            ['name' => 'Super Admin', 'status' => 'active']
        );

        $this->superAdmin = User::create([
            'name' => 'Audit Fix SuperAdmin',
            'email' => 'sa_audit_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::create([
            'code' => 'BR_AUD_'.rand(100, 999),
            'name' => 'Audit Fix Branch',
            'is_active' => true,
        ]);

        $this->rank = AgentRank::orderBy('sort_order')->first()
            ?? AgentRank::create([
                'name' => 'Advisor',
                'code' => 'ADV_AUD',
                'level' => 1,
                'sort_order' => 1,
                'is_active' => true,
            ]);

        $this->agentOne = $this->createAgent('Audit Agent One');
        $this->agentTwo = $this->createAgent('Audit Agent Two');

        $this->customer = Customer::create([
            'customer_number' => 'CUST_AUD_'.uniqid(),
            'name' => 'Audit Customer Holder',
            'customer_type' => 'individual',
            'mobile' => '9876543'.rand(100, 999),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentOne->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    protected function createAgent(string $name): Agent
    {
        $user = User::create([
            'name' => $name,
            'email' => 'agent_aud_'.uniqid().'@multicred.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);

        $code = 'AG_'.strtoupper(substr(md5(uniqid('', true)), 0, 8));

        return Agent::create([
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $this->rank->id,
            'name' => $name,
            'email' => $user->email,
            'phone' => '98'.rand(10000000, 99999999),
            'member_code' => $code,
            'agent_id' => $code,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    public function test_estimated_interest_and_formatted_tenure_handle_dd_and_rd_units_accurately(): void
    {
        // DD in YEARS: 100/day * 365 days = 36,500 total principal
        $ddMaturity = Deposit::calculateMaturityAmount(100.00, 7.00, 1, 'YEARS', 'DD', 'DAILY');
        $ddDeposit = new Deposit([
            'deposit_type' => 'DD',
            'collection_frequency' => DepositScheme::FREQ_DAILY,
            'amount' => 100.00,
            'interest_rate' => 7.00,
            'tenure' => 1,
            'tenure_unit' => 'YEARS',
            'maturity_amount' => $ddMaturity,
        ]);
        $this->assertEquals(round($ddMaturity - 36500.00, 2), $ddDeposit->estimated_interest);

        // DD in WEEKS: 100/day * 70 days = 7,000 total principal
        $ddWeekMaturity = Deposit::calculateMaturityAmount(100.00, 7.00, 10, 'WEEKS', 'DD', 'DAILY');
        $ddWeekDeposit = new Deposit([
            'deposit_type' => 'DD',
            'collection_frequency' => DepositScheme::FREQ_DAILY,
            'amount' => 100.00,
            'interest_rate' => 7.00,
            'tenure' => 10,
            'tenure_unit' => 'WEEKS',
            'maturity_amount' => $ddWeekMaturity,
        ]);
        $this->assertEquals(round($ddWeekMaturity - 7000.00, 2), $ddWeekDeposit->estimated_interest);
        $this->assertSame('10 Weeks', $ddWeekDeposit->getFormattedTenure());

        // RD in DAYS (90 days -> ~3 months principal = 3 * 1000 = 3000)
        $rdDaysMaturity = Deposit::calculateMaturityAmount(1000.00, 8.00, 90, 'DAYS', 'RD', 'MONTHLY');
        $rdDaysDeposit = new Deposit([
            'deposit_type' => 'RD',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'amount' => 1000.00,
            'interest_rate' => 8.00,
            'tenure' => 90,
            'tenure_unit' => 'DAYS',
            'maturity_amount' => $rdDaysMaturity,
        ]);
        $this->assertEquals(round($rdDaysMaturity - 3000.00, 2), $rdDaysDeposit->estimated_interest);
        $this->assertSame('90 Days', $rdDaysDeposit->getFormattedTenure());

        $subYearFd = new Deposit(['tenure' => 6, 'tenure_unit' => 'MONTHS']);
        $this->assertSame('6 Months', $subYearFd->getFormattedTenure());
    }

    public function test_deposits_index_filters_by_agent_update_validates_tiers_and_show_renders_lifecycle_and_clean_commissions(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Tiered Fixed Plan',
            'code' => 'TFP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'tenure' => 12,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 7.50,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeInterestRate::create([
            'deposit_scheme_id' => $scheme->id,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'status' => DepositSchemeInterestRate::STATUS_ACTIVE,
        ]);
        DepositSchemeInterestRate::create([
            'deposit_scheme_id' => $scheme->id,
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.50,
            'status' => DepositSchemeInterestRate::STATUS_ACTIVE,
        ]);

        $lead = Lead::create([
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentOne->id,
            'name' => 'Audit Lead Name',
            'mobile' => '9123456780',
            'status' => Lead::STATUS_CONVERTED,
            'converted_customer_id' => $this->customer->id,
            'created_by' => $this->superAdmin->id,
        ]);

        $dep1 = Deposit::create([
            'deposit_number' => 'DEP_AUD1_'.uniqid(),
            'customer_id' => $this->customer->id,
            'lead_id' => $lead->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentOne->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'FD',
            'amount' => 10000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 6,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'maturity_date' => now()->addMonths(6)->toDateString(),
            'maturity_amount' => 10375.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $dep2 = Deposit::create([
            'deposit_number' => 'DEP_AUD2_'.uniqid(),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentTwo->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'FD',
            'amount' => 20000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.50,
            'maturity_date' => now()->addMonths(12)->toDateString(),
            'maturity_amount' => 21500.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_PENDING_APPROVAL,
            'created_by' => $this->superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $dep1->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentOne->id,
            'collection_number' => 'COL_AUD_'.uniqid(),
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 10000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        // Valid vs rejected commissions on dep1
        Commission::create([
            'commission_number' => 'COM_ACT_'.uniqid(),
            'agent_id' => $this->agentOne->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $dep1->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => 'spot',
            'base_amount' => 10000.00,
            'rate' => 2.00,
            'commission_rate' => 2.00,
            'calculated_amount' => 200.00,
            'commission_amount' => 200.00,
            'payout_year' => 1,
            'status' => Commission::STATUS_PENDING,
            'period' => now()->format('Y-m'),
            'created_by' => $this->superAdmin->id,
        ]);

        Commission::create([
            'commission_number' => 'COM_REJ_'.uniqid(),
            'agent_id' => $this->agentOne->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $dep1->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => 'spot',
            'base_amount' => 10000.00,
            'rate' => 5.00,
            'commission_rate' => 5.00,
            'calculated_amount' => 500.00,
            'commission_amount' => 500.00,
            'payout_year' => 1,
            'status' => Commission::STATUS_REJECTED,
            'period' => now()->format('Y-m'),
            'created_by' => $this->superAdmin->id,
        ]);

        // 1. Index filters by agent_id
        $indexRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.index', ['agent_id' => $this->agentOne->id, 'scheme_id' => $scheme->id]));
        $indexRes->assertOk();
        $indexRes->assertSee($dep1->deposit_number);
        $indexRes->assertDontSee($dep2->deposit_number);

        // 2. Show displays BOTH customer & lead, formatted sub-year tenure, and excludes REJECTED commission from summary total (₹200.00 not ₹700.00)
        $showRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.show', $dep1));
        $showRes->assertOk();
        $showRes->assertSee('Audit Customer Holder');
        $showRes->assertSee('Audit Lead Name');
        $showRes->assertSee('6 Months');
        $showRes->assertDontSee('0 Year(s)');
        $showRes->assertSee('₹200.00');
        $showRes->assertDontSee('Total Mobilization Commissions:</span>
                            <span class="fw-bold text-primary fs-6 num-tabular">₹700.00');

        // 3. Edit rejects unconfigured changed tenure tier (e.g. 36 MONTHS)
        $invalidUpdate = $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $dep2), [
                'deposit_scheme_id' => $scheme->id,
                'amount' => 20000.00,
                'tenure' => 36,
                'tenure_unit' => 'MONTHS',
                'start_date' => now()->toDateString(),
                'agent_id' => $this->agentTwo->id,
            ]);
        $invalidUpdate->assertSessionHasErrors('tenure');

        // 4. Edit accepts configured tier (24 MONTHS @ 8.50%) on editable PENDING_APPROVAL deposit and blocks ACTIVE deposit edit (BUG-0068)
        $blockedActive = $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $dep1), [
                'deposit_scheme_id' => $scheme->id,
                'amount' => 15000.00,
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'start_date' => now()->toDateString(),
                'agent_id' => $this->agentTwo->id,
            ]);
        $blockedActive->assertSessionHas('error');

        $validUpdate = $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $dep2), [
                'deposit_scheme_id' => $scheme->id,
                'amount' => 15000.00,
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'start_date' => now()->toDateString(),
                'agent_id' => $this->agentTwo->id,
            ]);
        $validUpdate->assertSessionHasNoErrors();
        $dep2->refresh();
        $this->assertEquals(8.50, (float) $dep2->interest_rate);
        $this->assertEquals($this->agentTwo->id, $dep2->agent_id);
    }

    public function test_commissions_index_and_overview_exclude_rejected_from_period_kpis_and_keep_spot_regular_cards(): void
    {
        $period = now()->format('Y-m');
        $scheme = DepositScheme::create([
            'name' => 'Comm Filter Audit Plan',
            'code' => 'CFAP_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'tenure' => 6,
            'tenure_unit' => DepositScheme::TENURE_MONTHS,
            'interest_rate' => 7.00,
            'min_amount' => 1000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $deposit = Deposit::create([
            'deposit_number' => 'DEP_CM_'.uniqid(),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agentOne->id,
            'deposit_scheme_id' => $scheme->id,
            'deposit_type' => 'FD',
            'amount' => 50000.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 6,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 7.00,
            'maturity_date' => now()->addMonths(6)->toDateString(),
            'maturity_amount' => 51750.00,
            'payment_mode' => 'CASH',
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $spotComm = Commission::create([
            'commission_number' => 'COM_SP_'.uniqid(),
            'agent_id' => $this->agentOne->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => 'spot',
            'base_amount' => 50000.00,
            'rate' => 2.00,
            'commission_rate' => 2.00,
            'calculated_amount' => 1000.00,
            'commission_amount' => 1000.00,
            'payout_year' => 1,
            'status' => Commission::STATUS_APPROVED,
            'period' => $period,
            'created_by' => $this->superAdmin->id,
        ]);

        Commission::create([
            'commission_number' => 'COM_RG_'.uniqid(),
            'agent_id' => $this->agentOne->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => 'regular',
            'base_amount' => 50000.00,
            'rate' => 1.00,
            'commission_rate' => 1.00,
            'calculated_amount' => 500.00,
            'commission_amount' => 500.00,
            'payout_year' => 1,
            'status' => Commission::STATUS_PAID,
            'period' => $period,
            'created_by' => $this->superAdmin->id,
        ]);

        Commission::create([
            'commission_number' => 'COM_RJ_'.uniqid(),
            'agent_id' => $this->agentOne->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $scheme->id,
            'commission_type' => 'spot',
            'base_amount' => 50000.00,
            'rate' => 4.00,
            'commission_rate' => 4.00,
            'calculated_amount' => 2000.00,
            'commission_amount' => 2000.00,
            'payout_year' => 1,
            'status' => Commission::STATUS_REJECTED,
            'period' => $period,
            'created_by' => $this->superAdmin->id,
        ]);

        // Overview scoped by scheme excludes rejected from current period total (1500, count 2)
        $overviewRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.overview', ['scheme_id' => $scheme->id]));
        $overviewRes->assertOk();
        $overviewRes->assertViewHas('currentPeriodAmount', 1500.0);
        $overviewRes->assertViewHas('currentPeriodCount', 2);

        // Index with commission_type=spot preserves Regular card (₹500.00) while scoping Top KPI pool to ₹1,000.00
        $indexRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.index', ['scheme_id' => $scheme->id, 'commission_type' => 'spot']));
        $indexRes->assertOk();
        $indexRes->assertViewHas('kpis', function (array $kpis): bool {
            return (float) $kpis['spot_amount'] === 1000.0
                && (float) $kpis['regular_amount'] === 500.0
                && (float) $kpis['total_amount'] === 1000.0;
        });
        $indexRes->assertSee('6 Months Tenure');
        $indexRes->assertDontSee('0 Yr(s) Tenure');

        // Show renders customer mobile and DEPOSIT PRINCIPAL basis cleanly
        $showRes = $this->actingAs($this->superAdmin)
            ->get(route('admin.commissions.show', $spotComm));
        $showRes->assertOk();
        $showRes->assertSee($this->customer->mobile);
        $showRes->assertSee('DEPOSIT PRINCIPAL');
        $showRes->assertSee('6 Months Tenure');
    }

    public function test_fd_commission_update_preserves_double_flag_and_saves_year1_spot_rate_when_single_payout_year_exceeds_one(): void
    {
        $scheme = DepositScheme::create([
            'name' => 'Audit FD 2Y Single Row',
            'code' => 'AFD2Y_'.uniqid(),
            'scheme_type' => DepositScheme::TYPE_FD,
            'payment_frequency' => PaymentFrequency::OneTime->value,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'commission_payout_frequency' => PaymentFrequency::OneTime->value,
            'tenure' => 2,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0.00,
            'is_double' => true,
            'min_amount' => 5000,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        DepositSchemeRankCommission::create([
            'deposit_scheme_id' => $scheme->id,
            'rank_id' => $this->rank->id,
            'payout_year' => 2,
            'commission_percentage' => 3.50,
            'is_eligible' => true,
        ]);

        $updateRes = $this->actingAs($this->superAdmin)
            ->put(route('superadmin.fd-commissions.update', $scheme), [
                'name' => $scheme->name,
                'code' => $scheme->code,
                'scheme_type' => DepositScheme::TYPE_FD,
                'is_double' => '1',
                'interest_rate' => '8.50', // Should be forced to 0.00 when is_double=1
                'senior_citizen_extra_rate' => '0.00',
                'tenure' => 2,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'payment_frequency' => PaymentFrequency::OneTime->value,
                'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
                'commission_payout_frequency' => PaymentFrequency::OneTime->value,
                'status' => DepositScheme::STATUS_ACTIVE,
                'payout_year' => 2,
                'ranks' => [
                    [
                        'rank_id' => $this->rank->id,
                        'is_eligible' => '1',
                        'spot_commission_rate' => '2.25',
                        'commission_percentage' => '4.00',
                    ],
                ],
            ]);

        $updateRes->assertSessionHasNoErrors();
        $scheme->refresh();

        $this->assertTrue($scheme->isDouble());
        $this->assertEquals(0.00, (float) $scheme->interest_rate);

        // Year 1 Spot rule must exist in scheme_commission_rules while Year 2 holds Regular rate
        $yr1Rule = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $this->rank->id)
            ->where('year_number', 1)
            ->first();
        $yr2Rule = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
            ->where('rank_id', $this->rank->id)
            ->where('year_number', 2)
            ->first();

        $this->assertNotNull($yr1Rule);
        $this->assertEquals(2.25, (float) $yr1Rule->spot_commission_rate);
        $this->assertNotNull($yr2Rule);
        $this->assertEquals(0.00, (float) $yr2Rule->spot_commission_rate);
        $this->assertEquals(4.00, (float) $yr2Rule->regular_commission_rate);
    }
}
