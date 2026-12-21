<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DepositScheme;
use App\Models\Role;
use App\Models\SchemeType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DepositTypeManagementAndSyncTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeUserWithRole(string $slug, string $roleName, ?Branch $branch = null): User
    {
        $role = Role::firstOrCreate(
            ['slug' => $slug],
            ['name' => $roleName, 'status' => 'active']
        );

        $user = User::factory()->create([
            'branch_id' => $branch?->id,
        ]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    protected function makeSuperAdmin(): User
    {
        return $this->makeUserWithRole('super_admin', 'Super Admin');
    }

    protected function makeBranchAdmin(): User
    {
        $uniq = uniqid();
        $branch = Branch::create([
            'code' => 'BR_'.substr($uniq, -6),
            'name' => 'Branch '.$uniq,
            'address' => '123 Main Rd',
            'phone' => '9876543210',
            'email' => "branch_{$uniq}@example.com",
            'is_active' => true,
        ]);

        return $this->makeUserWithRole('admin', 'Branch Admin', $branch);
    }

    public function test_unauthenticated_request_redirects_to_login(): void
    {
        $this->get(route('admin.deposit-types.index'))
            ->assertRedirect(route('superadmin.login'));
    }

    public function test_branch_admin_cannot_access_deposit_types_and_receives_403(): void
    {
        $branchAdmin = $this->makeBranchAdmin();

        $this->actingAs($branchAdmin)
            ->get(route('admin.deposit-types.index'))
            ->assertStatus(403);

        $this->actingAs($branchAdmin)
            ->get(route('admin.deposit-types.create'))
            ->assertStatus(403);

        $this->actingAs($branchAdmin)
            ->post(route('admin.deposit-types.store'), [
                'name' => 'Unauthorized Type',
                'commission_duration' => 'yearly',
                'payment_frequency' => 'yearly',
                'payout_frequency' => 'ANNUALLY',
            ])
            ->assertStatus(403);
    }

    public function test_super_admin_can_view_deposit_types_index_and_create_form(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $this->actingAs($superAdmin)
            ->get(route('admin.deposit-types.index'))
            ->assertOk()
            ->assertSee('Deposit Types Master')
            ->assertSee('Fixed Deposit (FD)')
            ->assertSee('Kisan Suraksha Plan (KISAN)');

        $this->actingAs($superAdmin)
            ->get(route('admin.deposit-types.create'))
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="commission_duration"', false)
            ->assertSee('name="payment_frequency"', false)
            ->assertSee('name="payout_frequency"', false);
    }

    public function test_super_admin_can_create_deposit_type_with_text_name_and_auto_generated_code(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $response = $this->actingAs($superAdmin)->post(route('admin.deposit-types.store'), [
            'name' => 'Golden Kisan',
            'code' => '',
            'commission_duration' => 'yearly',
            'payment_frequency' => 'yearly',
            'payout_frequency' => 'ANNUALLY',
            'default_tenure_unit' => 'YEARS',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.deposit-types.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('scheme_types', [
            'name' => 'Golden Kisan',
            'code' => 'GOLDEN_KISAN',
            'commission_duration' => 'yearly',
            'payment_frequency' => 'yearly',
            'payout_frequency' => 'ANNUALLY',
            'default_frequency' => 'YEARLY',
            'calculation_type' => SchemeType::CALC_LUMP_SUM,
            'is_active' => 1,
        ]);
    }

    public function test_create_deposit_type_validates_required_fields(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $this->actingAs($superAdmin)
            ->post(route('admin.deposit-types.store'), [])
            ->assertSessionHasErrors([
                'name',
                'commission_duration',
                'payment_frequency',
                'payout_frequency',
            ]);
    }

    public function test_updating_deposit_type_syncs_commission_payment_and_payout_to_linked_schemes(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $type = SchemeType::create([
            'name' => 'Kisan Gramin',
            'code' => 'KGRAMIN',
            'commission_duration' => 'monthly',
            'payment_frequency' => 'monthly',
            'payout_frequency' => 'AT_MATURITY',
            'calculation_type' => SchemeType::CALC_LUMP_SUM,
            'default_tenure_unit' => 'YEARS',
            'is_active' => true,
        ]);

        $scheme = DepositScheme::create([
            'name' => 'Gramin 5Y',
            'code' => 'KG5Y_SYNC',
            'scheme_type_id' => $type->id,
            'scheme_type' => $type->code,
            'min_amount' => 1000,
            'tenure' => 5,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 8.50,
            'senior_citizen_extra_rate' => 0.50,
            'payment_frequency' => 'monthly',
            'collection_frequency' => 'MONTHLY',
            'commission_payout_frequency' => 'monthly',
            'interest_payout_frequency' => 'AT_MATURITY',
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.deposit-types.update', $type), [
                'name' => 'Kisan Gramin Plus',
                'code' => 'KGRAMIN',
                'commission_duration' => 'yearly',
                'payment_frequency' => 'quarterly',
                'payout_frequency' => 'ANNUALLY',
                'calculation_type' => SchemeType::CALC_LUMP_SUM,
                'default_tenure_unit' => 'YEARS',
                'is_active' => '1',
                'sync_schemes' => '1',
            ])
            ->assertRedirect(route('admin.deposit-types.index'))
            ->assertSessionHas('success');

        $scheme->refresh();
        $this->assertSame('yearly', $scheme->commission_payout_frequency);
        $this->assertSame('quarterly', $scheme->payment_frequency);
        $this->assertSame('QUARTERLY', $scheme->collection_frequency);
        $this->assertSame('ANNUALLY', $scheme->interest_payout_frequency);
    }

    public function test_deposit_type_cannot_be_deleted_while_schemes_are_linked(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $type = SchemeType::create([
            'name' => 'Locked Type',
            'code' => 'LOCKT',
            'commission_duration' => 'one_time',
            'payment_frequency' => 'one_time',
            'payout_frequency' => 'AT_MATURITY',
            'calculation_type' => SchemeType::CALC_LUMP_SUM,
            'default_tenure_unit' => 'YEARS',
            'is_active' => true,
        ]);

        $scheme = DepositScheme::create([
            'name' => 'Locked Scheme',
            'code' => 'LOCKSCH1',
            'scheme_type_id' => $type->id,
            'scheme_type' => $type->code,
            'min_amount' => 1000,
            'tenure' => 1,
            'tenure_unit' => DepositScheme::TENURE_YEARS,
            'interest_rate' => 7.00,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('admin.deposit-types.destroy', $type))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($type->fresh()->deleted_at);

        $scheme->forceDelete();

        $this->actingAs($superAdmin)
            ->delete(route('admin.deposit-types.destroy', $type))
            ->assertRedirect(route('admin.deposit-types.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('scheme_types', ['id' => $type->id]);
    }

    public function test_deposit_scheme_inherits_deposit_type_rules_and_remade_index_renders_sync_controls(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        $kisanCustom = SchemeType::create([
            'name' => 'Agri Kisan Bond',
            'code' => 'AGRIKISAN',
            'commission_duration' => 'yearly',
            'payment_frequency' => 'yearly',
            'payout_frequency' => 'HALF_YEARLY',
            'calculation_type' => SchemeType::CALC_LUMP_SUM,
            'default_tenure_unit' => 'YEARS',
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.deposit-schemes.index'))
            ->assertOk()
            ->assertSee('Manage Schemes')
            ->assertSee('Deposit Types')
            ->assertSee('Sync with Deposit Types')
            ->assertSee('Commission / Pay / Out');

        $this->actingAs($superAdmin)
            ->post(route('admin.deposit-schemes.store'), [
                'scheme_type_id' => $kisanCustom->id,
                'name' => 'Agri Kisan 3 Year',
                'code' => 'AGRI3Y',
                'min_amount' => 5000,
                'tenure' => 3,
                'tenure_unit' => DepositScheme::TENURE_YEARS,
                'interest_rate' => 9.25,
                'senior_citizen_extra_rate' => 0.50,
            ])
            ->assertRedirect();

        $createdScheme = DepositScheme::where('code', 'AGRI3Y')->firstOrFail();
        $this->assertSame($kisanCustom->id, $createdScheme->scheme_type_id);
        $this->assertSame('AGRIKISAN', $createdScheme->scheme_type);
        $this->assertSame('yearly', $createdScheme->commission_payout_frequency);
        $this->assertSame('yearly', $createdScheme->payment_frequency);
        $this->assertSame('YEARLY', $createdScheme->collection_frequency);
        $this->assertSame('HALF_YEARLY', $createdScheme->interest_payout_frequency);

        // Update Deposit Type and run global Sync action from Deposit Schemes page
        $kisanCustom->update([
            'commission_duration' => 'quarterly',
            'payment_frequency' => 'quarterly',
            'payout_frequency' => 'QUARTERLY',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.deposit-schemes.sync-types'))
            ->assertRedirect(route('admin.deposit-schemes.index'))
            ->assertSessionHas('success');

        $createdScheme->refresh();
        $this->assertSame('quarterly', $createdScheme->commission_payout_frequency);
        $this->assertSame('quarterly', $createdScheme->payment_frequency);
        $this->assertSame('QUARTERLY', $createdScheme->collection_frequency);
        $this->assertSame('QUARTERLY', $createdScheme->interest_payout_frequency);
    }

    public function test_custom_deposit_type_appears_dynamically_in_deposit_schemes_and_fd_commissions(): void
    {
        $superAdmin = $this->makeSuperAdmin();

        SchemeType::create([
            'name' => 'Mahila Samriddhi Deposit',
            'code' => 'MAHILA',
            'commission_duration' => 'monthly',
            'payment_frequency' => 'monthly',
            'payout_frequency' => 'MONTHLY',
            'calculation_type' => SchemeType::CALC_RECURRING,
            'default_tenure_unit' => 'MONTHS',
            'is_active' => true,
        ]);

        $this->assertArrayHasKey('MAHILA', DepositScheme::getSchemeTypes());

        $this->actingAs($superAdmin)
            ->get(route('admin.deposit-schemes.create'))
            ->assertOk()
            ->assertSee('Mahila Samriddhi Deposit')
            ->assertSee('Deposit Type Synchronized Schedule');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.fd-commissions.index'))
            ->assertOk()
            ->assertSee('Mahila Samriddhi Deposit');
    }

    public function test_sidebar_shows_deposit_types_only_to_super_admin(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $branchAdmin = $this->makeBranchAdmin();

        $this->actingAs($superAdmin)
            ->get(route('admin.deposits.index'))
            ->assertOk()
            ->assertSee(route('admin.deposit-types.index'), false)
            ->assertSee('Deposit Types');

        $this->actingAs($branchAdmin)
            ->get(route('admin.deposits.index'))
            ->assertOk()
            ->assertDontSee(route('admin.deposit-types.index'), false);
    }
}
