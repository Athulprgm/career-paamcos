<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\DepositScheme;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DepositCreateDepositTypeFilterTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected Branch $branch;

    protected Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $this->superAdmin = User::factory()->create([
            'name' => 'Deposit Type Filter Tester',
            'email' => 'dt_filter_'.uniqid().'@multicred.com',
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branch = Branch::create([
            'name' => 'Filter Test Branch '.uniqid(),
            'code' => 'FTB_'.uniqid(),
            'status' => 'active',
        ]);

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $agentUser = User::factory()->create([
            'name' => 'Filter Test Agent User',
            'email' => 'agent_dtf_'.uniqid().'@multicred.com',
            'branch_id' => $this->branch->id,
        ]);
        $agentUser->roles()->attach($agentRole->id);

        $rank = AgentRank::first() ?? AgentRank::create([
            'name' => 'Advisor',
            'level' => 1,
            'min_business' => 0,
        ]);

        $this->agent = Agent::create([
            'user_id' => $agentUser->id,
            'member_code' => 'AGF_'.rand(1000, 9999),
            'agent_id' => 'AGF_'.rand(1000, 9999),
            'name' => 'Filter Test Agent',
            'email' => $agentUser->email,
            'phone' => '9876540011',
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'status' => 'active',
            'joining_date' => now()->toDateString(),
        ]);
    }

    public function test_deposit_create_page_renders_deposit_type_dropdown_and_tags_schemes_by_type(): void
    {
        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit (RD)', 'payment_frequency' => 'monthly', 'is_active' => true]
        );
        $fdType = SchemeType::firstOrCreate(
            ['code' => 'FD'],
            ['name' => 'Fixed Deposit (FD)', 'payment_frequency' => 'one_time', 'is_active' => true]
        );
        $kisanType = SchemeType::firstOrCreate(
            ['code' => 'KISAN'],
            ['name' => 'Kisan Suraksha Plan (KISAN)', 'payment_frequency' => 'yearly', 'is_active' => true]
        );

        $rd4 = DepositScheme::create([
            'name' => 'RD Test Filter 4 Year',
            'code' => 'RDTF4'.rand(10, 99),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => 'RD',
            'min_amount' => 500,
            'tenure' => 4,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 9.5,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $rd5 = DepositScheme::create([
            'name' => 'RD Test Filter 5 Year',
            'code' => 'RDTF5'.rand(10, 99),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => 'RD',
            'min_amount' => 500,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 10.0,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $fd3 = DepositScheme::create([
            'name' => 'FD Test Filter 3 Year',
            'code' => 'FDTF3'.rand(10, 99),
            'scheme_type_id' => $fdType->id,
            'scheme_type' => 'FD',
            'min_amount' => 5000,
            'tenure' => 3,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 10.0,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $ksp = DepositScheme::create([
            'name' => 'KSP Test Filter 5 Year',
            'code' => 'KSPTF'.rand(10, 99),
            'scheme_type_id' => $kisanType->id,
            'scheme_type' => 'FD',
            'min_amount' => 15000,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0,
            'ksp_configuration' => DepositScheme::getKspConfigForPeriod(5),
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('admin.deposits.create'));
        $response->assertOk();
        $response->assertSee('id="deposit_type_filter"', false);
        $response->assertSee('filterSchemesByDepositType', false);
        $response->assertSee('onDepositTypeFilterChange', false);

        $dom = new DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new DOMXPath($dom);

        $rdTypeOpt = $xpath->query("//*[@id='deposit_type_filter']/option[@value='RD']")->item(0);
        $this->assertNotNull($rdTypeOpt);
        $this->assertStringContainsString('Recurring Deposit', $rdTypeOpt->textContent);

        $this->assertNotNull($xpath->query("//*[@id='deposit_type_filter']/option[@value='FD']")->item(0));
        $this->assertNotNull($xpath->query("//*[@id='deposit_type_filter']/option[@value='KISAN']")->item(0));

        $this->assertSame('RD', $xpath->query("//*[@id='deposit_scheme_id']/option[@value='{$rd4->id}']")->item(0)?->getAttribute('data-deposit-type'));
        $this->assertSame('RD', $xpath->query("//*[@id='deposit_scheme_id']/option[@value='{$rd5->id}']")->item(0)?->getAttribute('data-deposit-type'));
        $this->assertSame('FD', $xpath->query("//*[@id='deposit_scheme_id']/option[@value='{$fd3->id}']")->item(0)?->getAttribute('data-deposit-type'));
        $this->assertSame('KISAN', $xpath->query("//*[@id='deposit_scheme_id']/option[@value='{$ksp->id}']")->item(0)?->getAttribute('data-deposit-type'));
    }

    public function test_deposit_type_preselects_from_query_param_and_lead_interested_scheme(): void
    {
        $rdType = SchemeType::firstOrCreate(
            ['code' => 'RD'],
            ['name' => 'Recurring Deposit (RD)', 'payment_frequency' => 'monthly', 'is_active' => true]
        );

        $rd5 = DepositScheme::create([
            'name' => 'RD Lead Preselect 5 Year',
            'code' => 'RDLP5'.rand(10, 99),
            'scheme_type_id' => $rdType->id,
            'scheme_type' => 'RD',
            'min_amount' => 1000,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 10.0,
            'collection_frequency' => DepositScheme::FREQ_MONTHLY,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        // Query param pre-selection
        $queryResp = $this->actingAs($this->superAdmin)->get(route('admin.deposits.create', ['deposit_type' => 'rd']));
        $queryResp->assertOk();

        $dom1 = new DOMDocument;
        @$dom1->loadHTML($queryResp->getContent());
        $xpath1 = new DOMXPath($dom1);
        $this->assertTrue(
            $xpath1->query("//*[@id='deposit_type_filter']/option[@value='RD']")->item(0)?->hasAttribute('selected') ?? false
        );

        // Lead interested scheme pre-selection
        $lead = Lead::create([
            'name' => 'RD Prospect',
            'mobile' => '9876543999',
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'interested_scheme_id' => $rd5->id,
            'expected_amount' => 2000,
            'status' => Lead::STATUS_NEW,
        ]);

        $leadResp = $this->actingAs($this->superAdmin)->get(route('admin.deposits.create', ['lead_id' => $lead->id]));
        $leadResp->assertOk();

        $dom2 = new DOMDocument;
        @$dom2->loadHTML($leadResp->getContent());
        $xpath2 = new DOMXPath($dom2);
        $this->assertTrue(
            $xpath2->query("//*[@id='deposit_type_filter']/option[@value='RD']")->item(0)?->hasAttribute('selected') ?? false
        );
        $this->assertTrue(
            $xpath2->query("//*[@id='deposit_scheme_id']/option[@value='{$rd5->id}']")->item(0)?->hasAttribute('selected') ?? false
        );
    }

    public function test_double_scheme_is_grouped_under_fd_and_double_type_is_excluded_from_dropdown(): void
    {
        $doubleType = SchemeType::firstOrCreate(
            ['code' => 'DOUBLE'],
            ['name' => 'Double / Doubling Scheme', 'payment_frequency' => 'one_time', 'is_active' => true]
        );

        $doubleScheme = DepositScheme::create([
            'name' => 'FD Double Grouping Test 6 Year',
            'code' => 'FDDBL'.rand(10, 99),
            'scheme_type_id' => $doubleType->id,
            'scheme_type' => 'FD',
            'min_amount' => 5000,
            'tenure' => 6,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 0,
            'is_double' => true,
            'collection_frequency' => DepositScheme::FREQ_ONE_TIME,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('admin.deposits.create', ['deposit_type' => 'DOUBLE']));
        $response->assertOk();

        $dom = new DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new DOMXPath($dom);

        $this->assertNull($xpath->query("//*[@id='deposit_type_filter']/option[@value='DOUBLE']")->item(0));
        $fdOpt = $xpath->query("//*[@id='deposit_type_filter']/option[@value='FD']")->item(0);
        $this->assertNotNull($fdOpt);
        $this->assertTrue($fdOpt->hasAttribute('selected'));
        $this->assertStringContainsString('Fixed Deposit', $fdOpt->textContent);

        $schemeOpt = $xpath->query("//*[@id='deposit_scheme_id']/option[@value='{$doubleScheme->id}']")->item(0);
        $this->assertNotNull($schemeOpt);
        $this->assertSame('FD', $schemeOpt->getAttribute('data-deposit-type'));
        $this->assertSame('1', $schemeOpt->getAttribute('data-is-double'));
    }
}
