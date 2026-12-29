<?php

namespace Tests\Feature;

use App\Enums\CommissionType;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\PigmiCollection;
use App\Models\Role;
use App\Models\User;
use App\Services\DepositSchemeCollectionService;
use App\Services\PigmiCollectionService;
use Database\Seeders\DailyDepositSchemeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PigmiDdSynchronizationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected Agent $ddAgent;

    protected Agent $agent;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->artisan('db:seed', ['--class' => DailyDepositSchemeSeeder::class, '--no-interaction' => true])
            ->assertSuccessful();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $this->branch = Branch::firstOrCreate(['code' => 'BR_PDD'], ['name' => 'Pigmi DD Branch', 'status' => 'active']);

        $r1 = AgentRank::firstOrCreate(['level' => 1], ['code' => 'FACILITATOR', 'name' => 'Facilitator']);
        $r12 = AgentRank::firstOrCreate(['level' => 12], ['code' => 'DEPUTY_DIRECTOR', 'name' => 'Deputy Director']);

        $existingDd = Agent::getDeputyDirectorAgent();
        if ($existingDd && $existingDd->isActive()) {
            $this->ddAgent = $existingDd;
            $this->superAdmin = $existingDd->user ?? User::factory()->create([
                'email' => 'sa_pdd_'.uniqid().'@example.com',
                'branch_id' => $this->branch->id,
            ]);
            $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);
        } else {
            $this->superAdmin = User::factory()->create([
                'email' => 'sa_pdd_'.uniqid().'@example.com',
                'branch_id' => $this->branch->id,
            ]);
            $this->superAdmin->roles()->attach($saRole->id);
            $this->ddAgent = Agent::create([
                'user_id' => $this->superAdmin->id,
                'branch_id' => $this->branch->id,
                'rank_id' => $r12->id,
                'agent_id' => 'DD_PDD_'.rand(100, 999),
                'member_code' => 'DD_PDD_'.rand(100, 999),
                'name' => 'Super Admin DD',
                'email' => $this->superAdmin->email,
                'phone' => '98'.rand(10000000, 99999999),
                'joining_date' => now()->toDateString(),
                'status' => 'active',
                'is_active' => true,
            ]);
        }

        $agentUser = User::factory()->create([
            'email' => 'ag_pdd_'.uniqid().'@example.com',
            'branch_id' => $this->branch->id,
        ]);
        $agentUser->roles()->attach($agentRole->id);
        $this->agent = Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $r1->id,
            'parent_agent_id' => $this->ddAgent->id,
            'agent_id' => 'FA_PDD_'.rand(100, 999),
            'member_code' => 'FA_PDD_'.rand(100, 999),
            'name' => 'Field Pigmi Agent',
            'email' => $agentUser->email,
            'phone' => '97'.rand(10000000, 99999999),
            'joining_date' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'name' => 'Pigmi DD Customer',
            'mobile' => '96'.rand(10000000, 99999999),
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    public function test_daily_deposit_type_helper_unifies_dd_and_pigmi_aliases(): void
    {
        foreach (['DD', 'dd', 'DAILY', 'Daily Deposit', 'PIGMI', 'pigmy', 'PIGMY DEPOSIT', 'DD_PIGMY'] as $alias) {
            $this->assertTrue(DepositScheme::isDailyDepositType($alias), "Expected [{$alias}] to match DD/Pigmi.");
        }

        foreach (['FD', 'RD', 'MIS', 'DOUBLE', 'KISAN', ''] as $other) {
            $this->assertFalse(DepositScheme::isDailyDepositType($other), "Expected [{$other}] not to match DD/Pigmi.");
        }

        $this->assertSame(DepositScheme::TYPE_DD, DepositScheme::detectSchemeType('Pigmi Savings Plan'));
        $this->assertSame(DepositScheme::TYPE_DD, DepositScheme::detectSchemeType('Pigmy 1 Year'));
    }

    public function test_verifying_pigmi_collection_on_linked_dd_deposit_syncs_installment_commission_and_reverses_cleanly(): void
    {
        $dd1y = DepositScheme::where('code', 'DD1Y')->firstOrFail();

        $deposit = Deposit::create([
            'deposit_number' => Deposit::generateDepositNumber(),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $dd1y->id,
            'deposit_type' => DepositScheme::TYPE_DD,
            'collection_frequency' => DepositScheme::FREQ_DAILY,
            'amount' => 100.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 6.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 100.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $pigmiService = app(PigmiCollectionService::class);
        $account = $pigmiService->syncAccountForDailyDeposit($deposit, $this->superAdmin);
        $this->assertNotNull($account);
        $this->assertSame($deposit->id, (int) $account->deposit_id);
        $this->assertSame($dd1y->id, (int) $account->deposit_scheme_id);

        // Collect 2 days at once (₹200) via PigmiCollection
        $pending = PigmiCollection::create([
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'amount' => 200.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CSH-TEST-'.uniqid(),
            'status' => PigmiCollection::STATUS_PENDING,
            'created_by' => $this->superAdmin->id,
        ]);

        $verified = $pigmiService->verifyCollection($pending, $this->superAdmin, 'Verified daily sync');
        $this->assertSame(PigmiCollection::STATUS_VERIFIED, $verified->status);

        // Deposit installments #1 and #2 are now PAID with synced CollectionPayments
        $this->assertSame(2, DepositCollection::where('deposit_id', $deposit->id)->where('status', DepositCollection::STATUS_PAID)->count());
        $this->assertSame(2, CollectionPayment::where('deposit_id', $deposit->id)->count());

        // Commissions were automatically generated (FA 4% = ₹4 per ₹100 + DD/Gap 1.5% = ₹1.50 per ₹100 => ₹11 total for ₹200)
        $comms = Commission::where('deposit_id', $deposit->id)->where('status', '!=', Commission::STATUS_REJECTED)->get();
        $this->assertNotEmpty($comms);
        $this->assertEquals(8.00, round((float) $comms->where('agent_id', $this->agent->id)->sum('commission_amount'), 2));
        $this->assertEquals(3.00, round((float) $comms->where('agent_id', $this->ddAgent->id)->sum('commission_amount'), 2));

        // Reversing the Pigmi collection reverses the synced deposit payments, advance installment, and commissions
        $pigmiService->reverseCollection($verified, $this->superAdmin, 'Entry error');

        $this->assertSame(0, CollectionPayment::where('deposit_id', $deposit->id)->count());
        $inst1 = DepositCollection::where('deposit_id', $deposit->id)->where('installment_number', 1)->firstOrFail();
        $this->assertSame(0.0, (float) $inst1->paid_amount);
        $this->assertNull(DepositCollection::where('deposit_id', $deposit->id)->where('installment_number', 2)->first());
        $this->assertSame(0, Commission::where('deposit_id', $deposit->id)->where('status', '!=', Commission::STATUS_REJECTED)->count());
    }

    public function test_standalone_pigmi_account_with_dd_scheme_generates_and_reverses_commissions(): void
    {
        $dd3y = DepositScheme::where('code', 'DD3Y')->firstOrFail();
        $pigmiService = app(PigmiCollectionService::class);

        $account = $pigmiService->enrollOrUpdateCustomerAccount($this->customer, [
            'assigned_agent_id' => $this->agent->id,
            'deposit_scheme_id' => $dd3y->id,
            'tenure_years' => 3,
            'start_date' => now()->toDateString(),
            'daily_expected_amount' => 1000.00,
        ], $this->superAdmin);

        $this->assertNull($account->deposit_id);
        $this->assertSame($dd3y->id, (int) $account->deposit_scheme_id);

        $pending = PigmiCollection::create([
            'pigmi_customer_account_id' => $account->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'amount' => 1000.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => PigmiCollection::PAYMENT_METHOD_CASH,
            'utr_number' => 'CSH-TEST-'.uniqid(),
            'status' => PigmiCollection::STATUS_PENDING,
            'created_by' => $this->superAdmin->id,
        ]);

        $verified = $pigmiService->verifyCollection($pending, $this->superAdmin, 'Standalone DD Pigmi verified');

        $allocations = CommissionRankAllocation::where('source_type', CommissionRankAllocation::SOURCE_PIGMI_COLLECTION)
            ->where('source_id', $verified->id)
            ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
            ->get();
        $this->assertNotEmpty($allocations);

        $comms = Commission::whereIn('id', $allocations->pluck('commission_ledger_id')->unique())->get();
        $faComm = $comms->firstWhere('agent_id', $this->agent->id);
        $ddComm = $comms->firstWhere('agent_id', $this->ddAgent->id);
        $this->assertNotNull($faComm);
        $this->assertNotNull($ddComm);
        $this->assertSame(CommissionType::Spot->value, $faComm->commission_type);
        $this->assertEquals(40.00, (float) $faComm->commission_amount);
        $this->assertEquals(15.00, (float) $ddComm->commission_amount);

        // Reversal marks commissions rejected and allocations reversed
        $pigmiService->reverseCollection($verified, $this->superAdmin, 'Reversing standalone');
        $this->assertSame(
            0,
            CommissionRankAllocation::where('source_type', CommissionRankAllocation::SOURCE_PIGMI_COLLECTION)
                ->where('source_id', $verified->id)
                ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                ->count()
        );
        $this->assertSame(Commission::STATUS_REJECTED, $faComm->fresh()->status);
        $this->assertSame(Commission::STATUS_REJECTED, $ddComm->fresh()->status);
    }

    public function test_verifying_and_reversing_dd_deposit_submission_updates_linked_pigmi_account_balance(): void
    {
        $dd1y = DepositScheme::where('code', 'DD1Y')->firstOrFail();

        $deposit = Deposit::create([
            'deposit_number' => Deposit::generateDepositNumber(),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $dd1y->id,
            'deposit_type' => DepositScheme::TYPE_DD,
            'collection_frequency' => DepositScheme::FREQ_DAILY,
            'amount' => 150.00,
            'start_date' => now()->toDateString(),
            'deposit_date' => now()->toDateString(),
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 6.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $deposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => now()->toDateString(),
            'due_amount' => 150.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $account = app(PigmiCollectionService::class)->syncAccountForDailyDeposit($deposit, $this->superAdmin);
        $this->assertEquals(0.00, (float) $account->total_verified_deposits);

        $submission = DepositCollectionSubmission::create([
            'collection_number' => 'DEPSUB_'.uniqid(),
            'deposit_id' => $deposit->id,
            'deposit_scheme_id' => $dd1y->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'amount' => 150.00,
            'collection_date' => now()->toDateString(),
            'payment_method' => DepositCollectionSubmission::METHOD_CASH,
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'status' => DepositCollectionSubmission::STATUS_PENDING,
            'created_by' => $this->superAdmin->id,
        ]);

        $service = app(DepositSchemeCollectionService::class);
        $verified = $service->verifySubmission($submission, $this->superAdmin, 'Verified DD sub');
        $this->assertEquals(150.00, (float) $account->fresh()->total_verified_deposits);

        $service->reverseSubmission($verified, $this->superAdmin, 'Reversed DD sub');
        $this->assertEquals(0.00, (float) $account->fresh()->total_verified_deposits);
    }
}
