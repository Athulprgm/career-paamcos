<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PigmiCustomersDepositsTabTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deposits_tab_displays_balance_amount_and_next_collection_date(): void
    {
        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $branch = Branch::create([
            'name' => 'Pigmi Tab Test Branch',
            'code' => 'PTT'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $superAdmin = User::create([
            'name' => 'Pigmi Tab SA',
            'email' => 'pigmi_tab_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $superAdmin->roles()->attach($saRole->id);

        $agentUser = User::create([
            'name' => 'Pigmi Tab Agent',
            'email' => 'pigmi_tab_ag_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $branch->id,
        ]);
        $agentUser->roles()->attach($agentRole->id);

        $agent = Agent::create([
            'user_id' => $agentUser->id,
            'name' => 'Pigmi Tab Agent',
            'email' => $agentUser->email,
            'phone' => '9876543219',
            'branch_id' => $branch->id,
            'rank_id' => $rank->id,
            'joining_date' => now()->toDateString(),
            'status' => Agent::STATUS_ACTIVE,
        ]);

        $customer = Customer::create([
            'customer_number' => Customer::generateCustomerNumber(),
            'customer_type' => Customer::TYPE_PIGMI,
            'name' => 'Sita Devi',
            'mobile' => '9876501234',
            'branch_id' => $branch->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $superAdmin->id,
        ]);

        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit', 'calculation_type' => 'RECURRING', 'is_active' => true]
        );

        $rdScheme = DepositScheme::create([
            'scheme_type_id' => $rdType->id,
            'name' => 'Monthly RD Test '.uniqid(),
            'code' => 'MRD'.Str::upper(Str::random(4)),
            'interest_rate' => 8.5,
            'min_amount' => 500,
            'max_amount' => 50000,
            'min_tenure' => 6,
            'max_tenure' => 60,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // 1. Active RD with 1 paid installment and no pre-generated next DUE row
        $paidDeposit = Deposit::create([
            'deposit_number' => Deposit::generateDepositNumber(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $rdScheme->id,
            'deposit_type' => 'RD',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'amount' => 1000.00,
            'start_date' => '2026-01-10',
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.5,
            'maturity_date' => '2027-06-10',
            'maturity_amount' => 12500.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $paidDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'installment_number' => 1,
            'due_date' => '2026-01-10',
            'due_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'collection_date' => '2026-12-16',
            'status' => DepositCollection::STATUS_PAID,
            'verification_status' => DepositCollection::VERIFY_VERIFIED,
        ]);

        // 2. Active RD with a pending DUE installment
        $dueDeposit = Deposit::create([
            'deposit_number' => Deposit::generateDepositNumber(),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'agent_id' => $agent->id,
            'deposit_scheme_id' => $rdScheme->id,
            'deposit_type' => 'RD',
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'amount' => 2000.00,
            'start_date' => '2026-03-15',
            'tenure' => 6,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.5,
            'maturity_date' => '2026-09-15',
            'maturity_amount' => 12300.00,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $dueDeposit->id,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'installment_number' => 1,
            'due_date' => '2026-03-15',
            'due_amount' => 2000.00,
            'paid_amount' => 0.00,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $response = $this->actingAs($superAdmin)
            ->get(route('admin.pigmi.customers', ['tab' => 'deposits', 'search' => $customer->customer_number]));

        $response->assertOk()
            ->assertSee('Balance Amount (₹)')
            ->assertSee('Next Collection')
            ->assertSee('₹11,000.00')
            ->assertSee('16 Jan 2027')
            ->assertSee('₹12,000.00')
            ->assertSee('15 Mar 2026');
    }
}
