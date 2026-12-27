<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\Role;
use App\Models\SchemeCommissionRule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AgentOwnDepositTest extends TestCase
{
    use DatabaseTransactions;

    private User $superAdmin;

    private Branch $branch;

    private AgentRank $facilitator;

    private AgentRank $officer;

    private AgentRank $manager;

    private Agent $upline;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $role = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::factory()->create();
        $this->superAdmin->roles()->attach($role->id);

        $this->branch = Branch::firstOrCreate(['code' => 'BR_OWN_DEP'], ['name' => 'Own Deposit Branch', 'status' => 'active']);

        $this->facilitator = AgentRank::firstOrCreate(['level' => 1], ['code' => 'FACILITATOR', 'name' => 'Facilitator']);
        $this->officer = AgentRank::firstOrCreate(['level' => 3], ['code' => 'DEVELOPMENT_OFFICER', 'name' => 'Development Officer']);
        $this->manager = AgentRank::firstOrCreate(['level' => 5], ['code' => 'BDM', 'name' => 'Business Development Manager']);

        $this->upline = $this->createAgent($this->manager, 'Upline Manager');
        $this->agent = $this->createAgent($this->officer, 'George Officer', $this->upline);
    }

    /**
     * @return array<string, array{PaymentFrequency, bool, float, array<int, float>, array<int, float>}>
     */
    public static function schemeShapes(): array
    {
        return [
            'one-time FD' => [PaymentFrequency::OneTime, false, 100000, [1 => 12000.0, 2 => 1000.0], [1 => 2000.0, 2 => 1000.0]],
            'one-time FD with rank table only' => [PaymentFrequency::OneTime, true, 100000, [1 => 12000.0, 2 => 1000.0], [1 => 2000.0, 2 => 1000.0]],
            'yearly plan' => [PaymentFrequency::Yearly, false, 100000, [1 => 12000.0, 2 => 1000.0], [1 => 2000.0, 2 => 1000.0]],
            'monthly RD' => [PaymentFrequency::Monthly, false, 1000, [1 => 1440.0, 2 => 120.0], [1 => 240.0, 2 => 120.0]],
        ];
    }

    /**
     * @param  array<int, float>  $expectedOwn
     * @param  array<int, float>  $expectedUpline
     */
    #[DataProvider('schemeShapes')]
    public function test_joining_deposit_pays_year_one_at_facilitator_rate_and_later_years_at_own_rank(
        PaymentFrequency $frequency,
        bool $rankTableOnly,
        float $amount,
        array $expectedOwn,
        array $expectedUpline
    ): void {
        $scheme = $this->createScheme($frequency, $rankTableOnly);

        $deposit = $this->openOwnDeposit($scheme, $amount);

        $this->assertSame($expectedOwn, $this->commissionByYear($deposit, $this->agent));
        $this->assertSame($expectedUpline, $this->commissionByYear($deposit, $this->upline));

        $customers = $this->openDeposit($scheme, $amount, [
            'manual_customer_name' => 'Walk-in Customer',
            'manual_customer_mobile' => '9111111111',
        ]);
        $this->assertSame($this->overrideRows($customers), $this->overrideRows($deposit));
    }

    public function test_account_holder_is_taken_from_the_agent_and_submitted_customer_details_are_ignored(): void
    {
        $deposit = $this->openOwnDeposit($this->createScheme(), 100000, [
            'manual_customer_name' => 'Someone Else',
            'manual_customer_mobile' => '9000000000',
        ]);

        $this->assertSame($this->agent->id, $deposit->self_agent_id);
        $this->assertSame($this->agent->id, $deposit->agent_id);
        $this->assertSame($this->agent->name, $deposit->customer->name);
        $this->assertSame($this->agent->phone, $deposit->customer->mobile);
        $this->assertSame($this->agent->email, $deposit->customer->email);
    }

    public function test_later_own_deposits_and_customer_deposits_pay_the_agents_own_rank(): void
    {
        $scheme = $this->createScheme();
        $this->openOwnDeposit($scheme, 100000);

        $second = $this->openOwnDeposit($scheme, 100000);
        $customers = $this->openDeposit($scheme, 100000, [
            'manual_customer_name' => 'Walk-in Customer',
            'manual_customer_mobile' => '9111111111',
        ]);

        $this->assertNull($customers->self_agent_id);
        $this->assertSame([1 => 3000.0, 2 => 1000.0], $this->commissionByYear($second, $this->agent));
        $this->assertSame([1 => 3000.0, 2 => 1000.0], $this->commissionByYear($customers, $this->agent));
    }

    public function test_own_deposit_submitted_for_approval_gets_the_facilitator_rate_when_approved(): void
    {
        $deposit = $this->openOwnDeposit($this->createScheme(), 100000, ['status_action' => 'pending']);
        $this->assertSame([], $this->commissionByYear($deposit, $this->agent));

        $this->actingAs($this->superAdmin)->post(route('admin.deposits.approve', $deposit))->assertSessionHas('success');

        $this->assertSame([1 => 12000.0, 2 => 1000.0], $this->commissionByYear($deposit, $this->agent));
    }

    public function test_agent_of_an_own_deposit_cannot_be_changed(): void
    {
        $scheme = $this->createScheme();
        $deposit = $this->openOwnDeposit($scheme, 100000, ['status_action' => 'pending']);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.deposits.update', $deposit), [
                'deposit_scheme_id' => $scheme->id,
                'amount' => 100000,
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'start_date' => now()->toDateString(),
                'agent_id' => $this->upline->id,
            ])
            ->assertSessionHasErrors('agent_id');

        $this->assertSame($this->agent->id, $deposit->fresh()->agent_id);
    }

    public function test_create_page_opens_with_the_agent_selected_and_checkbox_ticked(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.create', ['agent_id' => $this->agent->id, 'self' => 1]));

        $response->assertOk();
        $this->assertMatchesRegularExpression('/id="is_agent_self_deposit"\s+checked/', $response->getContent());
        $this->assertMatchesRegularExpression(
            '/<option value="'.$this->agent->id.'"[^>]*data-phone="'.$this->agent->phone.'"[^>]*selected>/',
            $response->getContent()
        );
    }

    public function test_agent_list_offers_add_deposit_only_to_agents_without_their_own_deposit(): void
    {
        $this->openOwnDeposit($this->createScheme(), 100000);

        foreach (['tree', 'table'] as $view) {
            $this->actingAs($this->superAdmin)
                ->get(route('admin.agents.index', ['view' => $view, 'branch_id' => $this->branch->id]))
                ->assertOk()
                ->assertSee(route('admin.deposits.create', ['agent_id' => $this->upline->id, 'self' => 1]))
                ->assertDontSee(route('admin.deposits.create', ['agent_id' => $this->agent->id, 'self' => 1]));
        }
    }

    private function createAgent(AgentRank $rank, string $name, ?Agent $parent = null): Agent
    {
        $code = 'OWN'.strtoupper(uniqid());

        return Agent::create([
            'name' => $name,
            'agent_id' => $code,
            'member_code' => $code,
            'email' => strtolower($code).'@example.com',
            'phone' => (string) random_int(9200000000, 9299999999),
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'parent_agent_id' => $parent?->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);
    }

    private function createScheme(PaymentFrequency $frequency = PaymentFrequency::OneTime, bool $rankTableOnly = false): DepositScheme
    {
        $scheme = DepositScheme::create([
            'code' => 'OWN_'.uniqid(),
            'name' => 'Own Deposit Plan '.uniqid(),
            'scheme_type' => 'FD',
            'payment_frequency' => $frequency->value,
            'collection_frequency' => $frequency === PaymentFrequency::Monthly ? 'MONTHLY' : 'ONE_TIME',
            'tenure' => 24,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 10,
            'min_amount' => 100,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        $rates = [
            [$this->facilitator, 12, 6],
            [$this->officer, 3, 1],
            [$this->manager, 2, 1],
        ];

        foreach ($rates as [$rank, $yearOne, $yearTwo]) {
            foreach ([1 => $yearOne, 2 => $yearTwo] as $year => $rate) {
                if ($rankTableOnly) {
                    DepositSchemeRankCommission::create([
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rank->id,
                        'payout_year' => $year,
                        'commission_percentage' => $rate,
                        'is_eligible' => true,
                    ]);

                    continue;
                }

                SchemeCommissionRule::create([
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $rank->id,
                    'year_number' => $year,
                    'tenure_months' => 24,
                    'spot_commission_rate' => $year === 1 ? $rate : 0,
                    'regular_commission_rate' => $year === 1 ? 0 : $rate,
                    'is_active' => true,
                ]);
            }
        }

        return $scheme;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function openOwnDeposit(DepositScheme $scheme, float $amount, array $overrides = []): Deposit
    {
        return $this->openDeposit($scheme, $amount, ['is_agent_self_deposit' => 1, ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function openDeposit(DepositScheme $scheme, float $amount, array $overrides): Deposit
    {
        $lastId = (int) Deposit::max('id');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.store'), [
                'agent_id' => $this->agent->id,
                'branch_id' => $this->branch->id,
                'deposit_scheme_id' => $scheme->id,
                'amount' => $amount,
                'start_date' => now()->toDateString(),
                'status_action' => 'active',
                ...$overrides,
            ])
            ->assertSessionHasNoErrors();

        return Deposit::where('id', '>', $lastId)->sole();
    }

    /**
     * Every commission paid to someone other than the depositing agent.
     *
     * @return array<int, string>
     */
    private function overrideRows(Deposit $deposit): array
    {
        return Commission::where('deposit_id', $deposit->id)
            ->where('agent_id', '!=', $this->agent->id)
            ->get()
            ->map(fn (Commission $row): string => "{$row->agent_id}|{$row->payout_year}|{$row->period}|{$row->commission_type}|{$row->rate}|{$row->commission_amount}")
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<int, float>
     */
    private function commissionByYear(Deposit $deposit, Agent $agent): array
    {
        return Commission::where('deposit_id', $deposit->id)
            ->where('agent_id', $agent->id)
            ->get()
            ->groupBy(fn (Commission $commission): int => (int) $commission->payout_year)
            ->sortKeys()
            ->map(fn ($rows): float => round((float) $rows->sum('commission_amount'), 2))
            ->all();
    }
}
