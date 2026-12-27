<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinancialPolicySeeder extends Seeder
{
    /**
     * Seed baseline Version 1 effective-date-based financial policies for FD, RD, and DD/Pigmy
     * without altering existing deposit accounts or historical contractual rates.
     */
    public function run(): void
    {
        $now = now();
        $baselineEffectiveFrom = '2020-01-01';

        if (Schema::hasTable('deposit_preclosure_policies')) {
            $policies = [
                // ── FD Pre-Closure Policies (1Y–6Y): 5% eligible simple interest; 2% principal deduction before eligibility
                ['policy_key' => 'FD_1Y', 'scheme_category' => 'FD', 'tenure_years' => 1, 'holding_period_months' => 6, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 1Y: 6 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],
                ['policy_key' => 'FD_2Y', 'scheme_category' => 'FD', 'tenure_years' => 2, 'holding_period_months' => 12, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 2Y: 12 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],
                ['policy_key' => 'FD_3Y', 'scheme_category' => 'FD', 'tenure_years' => 3, 'holding_period_months' => 18, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 3Y: 18 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],
                ['policy_key' => 'FD_4Y', 'scheme_category' => 'FD', 'tenure_years' => 4, 'holding_period_months' => 24, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 4Y: 24 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],
                ['policy_key' => 'FD_5Y', 'scheme_category' => 'FD', 'tenure_years' => 5, 'holding_period_months' => 36, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 5Y: 36 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],
                ['policy_key' => 'FD_6Y', 'scheme_category' => 'FD', 'tenure_years' => 6, 'holding_period_months' => 48, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'ACTUAL_365_SIMPLE', 'notes' => 'FD 6Y: 48 months holding period; 5% simple interest on/after eligibility; 2% principal deduction before eligibility.'],

                // ── RD Pre-Closure Policies (1Y–7Y): tiered 2%–5% eligible interest; 2% deduction on collected principal before eligibility
                ['policy_key' => 'RD_1Y', 'scheme_category' => 'RD', 'tenure_years' => 1, 'holding_period_months' => 6, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '2.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 1Y: 6 months holding period; 2% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_2Y', 'scheme_category' => 'RD', 'tenure_years' => 2, 'holding_period_months' => 12, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '3.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 2Y: 12 months holding period; 3% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_3Y', 'scheme_category' => 'RD', 'tenure_years' => 3, 'holding_period_months' => 18, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '4.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 3Y: 18 months holding period; 4% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_4Y', 'scheme_category' => 'RD', 'tenure_years' => 4, 'holding_period_months' => 24, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 4Y: 24 months holding period; 5% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_5Y', 'scheme_category' => 'RD', 'tenure_years' => 5, 'holding_period_months' => 36, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 5Y: 36 months holding period; 5% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_6Y', 'scheme_category' => 'RD', 'tenure_years' => 6, 'holding_period_months' => 48, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 6Y: 48 months holding period; 5% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],
                ['policy_key' => 'RD_7Y', 'scheme_category' => 'RD', 'tenure_years' => 7, 'holding_period_months' => 60, 'pre_eligibility_deduction_percent' => '2.00', 'eligible_interest_rate' => '5.00', 'eligible_payout_mode' => 'SIMPLE_INTEREST', 'interest_calculation_method' => 'RD_SIMPLE_PRODUCT', 'notes' => 'RD 7Y: 60 months holding period; 5% interest on/after eligibility; 2% deduction from collected principal before eligibility.'],

                // ── DD / Pigmy Unified Category Pre-Closure Policies (1Y–3Y): Principal only after holding period; 4%/5% deduction before holding period
                ['policy_key' => 'DD_1Y', 'scheme_category' => 'DD', 'tenure_years' => 1, 'holding_period_months' => 7, 'pre_eligibility_deduction_percent' => '4.00', 'eligible_interest_rate' => '0.00', 'eligible_payout_mode' => 'PRINCIPAL_ONLY', 'interest_calculation_method' => 'DD_PRINCIPAL_ONLY', 'notes' => 'DD/Pigmy 1Y (6% maturity): Before 7 months deduct 4%; on/after 7 months before maturity return principal only.'],
                ['policy_key' => 'DD_2Y', 'scheme_category' => 'DD', 'tenure_years' => 2, 'holding_period_months' => 18, 'pre_eligibility_deduction_percent' => '5.00', 'eligible_interest_rate' => '0.00', 'eligible_payout_mode' => 'PRINCIPAL_ONLY', 'interest_calculation_method' => 'DD_PRINCIPAL_ONLY', 'notes' => 'DD/Pigmy 2Y (6.5% maturity): Before 18 months deduct 5%; on/after 18 months before maturity return principal only.'],
                ['policy_key' => 'DD_3Y', 'scheme_category' => 'DD', 'tenure_years' => 3, 'holding_period_months' => 24, 'pre_eligibility_deduction_percent' => '5.00', 'eligible_interest_rate' => '0.00', 'eligible_payout_mode' => 'PRINCIPAL_ONLY', 'interest_calculation_method' => 'DD_PRINCIPAL_ONLY', 'notes' => 'DD/Pigmy 3Y (7% maturity): Before 24 months deduct 5%; on/after 24 months before maturity return principal only.'],
            ];

            foreach ($policies as $policy) {
                $exists = DB::table('deposit_preclosure_policies')
                    ->where('policy_key', $policy['policy_key'])
                    ->where('policy_version', 1)
                    ->exists();

                if (! $exists) {
                    DB::table('deposit_preclosure_policies')->insert(array_merge($policy, [
                        'policy_version' => 1,
                        'deposit_scheme_id' => null,
                        'allow_before_holding_period' => true,
                        'effective_from' => $baselineEffectiveFrom,
                        'effective_to' => null,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }
        }

        if (Schema::hasTable('deposit_penalty_policies')) {
            $exists = DB::table('deposit_penalty_policies')
                ->where('policy_key', 'RD_INSTALLMENT_LATE_PENALTY')
                ->where('policy_version', 1)
                ->exists();

            if (! $exists) {
                DB::table('deposit_penalty_policies')->insert([
                    'policy_key' => 'RD_INSTALLMENT_LATE_PENALTY',
                    'policy_version' => 1,
                    'scheme_category' => 'RD',
                    'deposit_scheme_id' => null,
                    'grace_period_days' => 15,
                    'penalty_percent' => '2.00',
                    'penalty_frequency' => 'ONE_TIME_FLAT',
                    'calculation_base' => 'UNPAID_SHORTFALL',
                    'effective_from' => $baselineEffectiveFrom,
                    'effective_to' => null,
                    'is_active' => true,
                    'notes' => 'RD installment late penalty: 15-day grace period (Days 1-15 penalty-free; Day 16+ one-time 2% flat penalty on unpaid installment shortfall).',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Align scheme master metadata for DD/Pigmy (6%, 6.5%, 7%) and RD grace period (15 days)
        // WITHOUT modifying any existing Deposit accounts or historical contractual rates.
        if (Schema::hasTable('scheme_types')) {
            DB::table('scheme_types')
                ->where('code', 'DD')
                ->update([
                    'name' => 'Daily Deposit / Pigmy (DD)',
                    'description' => 'Unified Daily Deposit / Pigmy micro-savings category (1Y 6%, 2Y 6.5%, 3Y 7% simple interest).',
                    'updated_at' => $now,
                ]);
        }

        if (Schema::hasTable('deposit_schemes')) {
            $ddRates = [
                'DD1Y' => ['rate' => '6.00', 'name' => 'DD / Pigmy 1 Year (365 Days)'],
                'DD2Y' => ['rate' => '6.50', 'name' => 'DD / Pigmy 2 Year (730 Days)'],
                'DD3Y' => ['rate' => '7.00', 'name' => 'DD / Pigmy 3 Year (1095 Days)'],
            ];

            foreach ($ddRates as $code => $cfg) {
                $scheme = DB::table('deposit_schemes')->where('code', $code)->first();
                if ($scheme) {
                    DB::table('deposit_schemes')
                        ->where('id', $scheme->id)
                        ->update([
                            'interest_rate' => $cfg['rate'],
                            'allow_premature_withdrawal' => true,
                            'updated_at' => $now,
                        ]);

                    if (Schema::hasTable('deposit_scheme_interest_rates')) {
                        DB::table('deposit_scheme_interest_rates')
                            ->where('deposit_scheme_id', $scheme->id)
                            ->where('tenure', $scheme->tenure)
                            ->where('tenure_unit', $scheme->tenure_unit)
                            ->where('status', 'ACTIVE')
                            ->update([
                                'interest_rate' => $cfg['rate'],
                                'updated_at' => $now,
                            ]);
                    }
                }
            }

            // Update RD schemes grace_period_days to 15 days where still at legacy default 7
            DB::table('deposit_schemes')
                ->where('scheme_type', 'RD')
                ->whereIn('grace_period_days', [0, 7])
                ->update([
                    'grace_period_days' => 15,
                    'updated_at' => $now,
                ]);
        }
    }
}
