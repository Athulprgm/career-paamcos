<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DepositShowCommissionDesignTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::factory()->create([
            'name' => 'Commission Design Admin',
            'email' => 'comm_design_'.uniqid().'@multicred.com',
        ]);
        $this->superAdmin->roles()->attach($saRole->id);
    }

    public function test_deposit_20556_or_active_deposit_renders_commission_schedule_inside_content_wrapper(): void
    {
        $deposit = Deposit::with('commissions')->find(20556);

        if (! $deposit) {
            $branch = Branch::create([
                'name' => 'Design Test Branch',
                'code' => 'DTB_'.uniqid(),
                'status' => 'active',
            ]);

            $rank = AgentRank::first() ?? AgentRank::create([
                'name' => 'Advisor',
                'level' => 1,
            ]);

            $agentUser = User::factory()->create();
            $agent = Agent::create([
                'user_id' => $agentUser->id,
                'branch_id' => $branch->id,
                'rank_id' => $rank->id,
                'name' => 'Test Sourcing Agent',
                'agent_id' => 'AG_'.uniqid(),
                'member_code' => 'MEM_'.uniqid(),
                'phone' => '9876543210',
                'email' => 'agent_'.uniqid().'@multicred.com',
                'joining_date' => now()->toDateString(),
                'status' => 'active',
                'is_active' => true,
            ]);

            $customer = Customer::create([
                'customer_number' => 'CUST_'.uniqid(),
                'branch_id' => $branch->id,
                'agent_id' => $agent->id,
                'name' => 'Test Customer',
                'mobile' => '9876543210',
                'status' => 'active',
            ]);

            $scheme = DepositScheme::first() ?? DepositScheme::create([
                'name' => 'Test RD Scheme',
                'code' => 'TRD_'.uniqid(),
                'scheme_type' => 'RD',
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'collection_frequency' => 'MONTHLY',
                'interest_rate' => 8.5,
                'status' => 'ACTIVE',
            ]);

            $deposit = Deposit::create([
                'deposit_number' => 'DEP_'.uniqid(),
                'deposit_id' => 'DEPID_'.uniqid(),
                'customer_id' => $customer->id,
                'branch_id' => $branch->id,
                'agent_id' => $agent->id,
                'deposit_scheme_id' => $scheme->id,
                'amount' => 5000,
                'tenure' => 24,
                'tenure_unit' => 'MONTHS',
                'collection_frequency' => 'MONTHLY',
                'start_date' => now()->startOfMonth(),
                'deposit_date' => now()->startOfMonth(),
                'status' => 'ACTIVE',
            ]);

            Commission::create([
                'commission_id' => 'COMM_'.uniqid(),
                'commission_number' => 'COM'.rand(100000, 999999),
                'deposit_id' => $deposit->id,
                'agent_id' => $agent->id,
                'member_code' => 'M'.rand(1000, 9999),
                'branch_id' => $branch->id,
                'rank_id' => $rank->id,
                'payout_year' => 1,
                'commission_type' => 'regular',
                'is_override' => 0,
                'base_amount' => 5000,
                'commission_rate' => 12.00,
                'commission_amount' => 600,
                'status' => 'PENDING',
                'period' => now()->format('Y-m'),
            ]);
        }

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.show', $deposit));

        $response->assertOk();

        $content = $response->getContent();

        // 1. Verify Commission Schedule Card is present
        $this->assertStringContainsString('id="depositCommissionScheduleCard"', $content);
        $this->assertStringContainsString('Deposit Mobilization Commission Schedule', $content);

        // 2. CRITICAL LAYOUT CHECK: Verify the commission schedule card appears INSIDE <main class="content-wrapper">
        $cardPos = strpos($content, 'id="depositCommissionScheduleCard"');
        $mainClosePos = strpos($content, '</main>');

        $this->assertNotFalse($cardPos, 'Card id="depositCommissionScheduleCard" must exist in HTML');
        $this->assertNotFalse($mainClosePos, '</main> must exist in HTML');
        $this->assertLessThan(
            $mainClosePos,
            $cardPos,
            'The depositCommissionScheduleCard must be rendered BEFORE </main> (inside content-wrapper), not pushed outside under the fixed sidebar!'
        );

        // 3. Verify table contents render properly
        $this->assertStringContainsString('Period', $content);
        $this->assertStringContainsString('Base Amount', $content);
        $this->assertStringContainsString('Commission', $content);
        $this->assertStringContainsString('Ledger #', $content);

        // 4. Verify Audit History is also properly nested inside content-wrapper
        $this->assertStringContainsString('Account Activity &amp; Audit History', $content);
        $auditPos = strpos($content, 'Account Activity &amp; Audit History');
        $this->assertLessThan(
            $mainClosePos,
            $auditPos,
            'The Audit History card must also be rendered inside content-wrapper before </main>'
        );

        // 5. For deposit 20556, verify specific commission ledger records
        if ($deposit->id === 20556) {
            $this->assertStringContainsString('COM000184', $content);
            $this->assertStringContainsString('₹600.00', $content);
            $this->assertStringContainsString('₹25.00', $content);
            $this->assertStringContainsString('Month 1', $content);
        }
    }
}
