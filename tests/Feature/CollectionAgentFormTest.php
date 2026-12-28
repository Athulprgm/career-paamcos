<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\PigmiCustomerAccount;
use App\Models\Role;
use App\Models\User;
use App\Services\PigmiCollectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CollectionAgentFormTest extends TestCase
{
    use DatabaseTransactions;

    private User $superAdmin;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->roles()->attach(Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active'])->id);

        $this->customer = Customer::create([
            'customer_number' => 'CUSTCF'.random_int(1000, 9999),
            'name' => 'Form Customer',
            'mobile' => '9700012345',
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function createAgent(array $overrides = [])
    {
        return $this->actingAs($this->superAdmin)
            ->from(route('admin.pigmi.agents.create-collection-agent'))
            ->post(route('admin.pigmi.agents.create-collection-agent.store'), $overrides + [
                'name' => 'Form Collector',
                'email' => 'form_'.uniqid().'@example.com',
                'phone' => '91'.random_int(10000000, 99999999),
                'send_welcome_email' => '0',
            ]);
    }

    public function test_moving_a_customer_keeps_their_account_status_and_daily_amount(): void
    {
        $account = app(PigmiCollectionService::class)->enrollOrUpdateCustomerAccount($this->customer, [
            'daily_expected_amount' => 150,
            'target_amount' => 9000,
            'status' => PigmiCustomerAccount::STATUS_INACTIVE,
        ], $this->superAdmin);

        $this->createAgent(['customer_ids' => [$this->customer->id], 'default_target_amount' => '500'])
            ->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertNotNull($account->assigned_agent_id);
        $this->assertSame(PigmiCustomerAccount::STATUS_INACTIVE, $account->status);
        $this->assertEquals(150.0, (float) $account->daily_expected_amount);
        $this->assertEquals(9000.0, (float) $account->target_amount);
    }

    public function test_new_account_gets_the_target_and_starts_active(): void
    {
        $this->createAgent(['customer_ids' => [$this->customer->id], 'default_target_amount' => '2500'])
            ->assertSessionHasNoErrors();

        $account = PigmiCustomerAccount::where('customer_id', $this->customer->id)->firstOrFail();
        $this->assertSame(PigmiCustomerAccount::STATUS_ACTIVE, $account->status);
        $this->assertEquals(2500.0, (float) $account->target_amount);
    }

    public function test_phone_of_another_agent_and_invalid_phone_are_refused(): void
    {
        $this->createAgent(['phone' => '9123400000'])->assertSessionHasNoErrors();
        $agentsBefore = Agent::count();

        $this->createAgent(['phone' => '9123400000'])->assertSessionHasErrors('phone');
        $this->createAgent(['phone' => 'call me'])->assertSessionHasErrors('phone');

        $this->assertSame($agentsBefore, Agent::count());
    }

    public function test_limits_that_contradict_each_other_are_refused(): void
    {
        $this->createAgent(['per_transaction_limit' => '6000', 'daily_collection_limit' => '5000'])
            ->assertSessionHasErrors('per_transaction_limit');
        $this->createAgent(['daily_collection_limit' => '5000', 'monthly_collection_limit' => '4000'])
            ->assertSessionHasErrors('daily_collection_limit');
        $this->createAgent(['per_transaction_limit' => '6000', 'daily_collection_limit' => '0', 'monthly_collection_limit' => ''])
            ->assertSessionHasNoErrors();
    }

    public function test_form_shows_who_a_customer_currently_belongs_to(): void
    {
        $this->createAgent(['name' => 'Current Holder', 'customer_ids' => [$this->customer->id]])->assertSessionHasNoErrors();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.pigmi.agents.create-collection-agent'))
            ->assertOk()
            ->assertSee('With Current Holder')
            ->assertSee('Only customers without an agent')
            ->assertSee('Collection limits');
    }
}
