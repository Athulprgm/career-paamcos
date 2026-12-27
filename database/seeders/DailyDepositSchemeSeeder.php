<?php

namespace Database\Seeders;

use App\Models\AgentRank;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\SchemeCommissionRule;
use App\Models\SchemeType;
use App\Services\FdCommissionSchemeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DailyDepositSchemeSeeder extends Seeder
{
    /**
     * Run the database seeds to create/update official Daily Deposit (DD1Y–DD3Y) schemes and rank commission rules.
     */
    public function run(): void
    {
        if (
            ! Schema::hasTable('deposit_schemes')
            || ! Schema::hasTable('ranks')
            || ! Schema::hasTable('deposit_scheme_rank_commissions')
            || ! Schema::hasTable('scheme_commission_rules')
        ) {
            return;
        }

        if (AgentRank::count() === 0) {
            (new AgentRankSeeder)->run();
        }

        $ranks = AgentRank::orderBy('level')->orderBy('sort_order')->get();
        if ($ranks->isEmpty()) {
            return;
        }

        $ddType = Schema::hasTable('scheme_types')
            ? SchemeType::firstOrCreate(
                ['code' => 'DD'],
                [
                    'name' => 'Daily Deposit (DD)',
                    'description' => 'Daily pigmy collection deposit paid out at maturity.',
                    'calculation_type' => SchemeType::CALC_DAILY,
                    'default_frequency' => 'DAILY',
                    'commission_duration' => 'daily',
                    'payment_frequency' => 'daily',
                    'payout_frequency' => DepositScheme::PAYOUT_AT_MATURITY,
                    'default_tenure_unit' => DepositScheme::TENURE_DAYS,
                    'is_active' => true,
                ]
            )
            : null;

        $definitions = [
            1 => [
                'code' => 'DD1Y',
                'name' => 'DD 1 Year (365 Days)',
                'interest_rate' => 6.00,
                'promotion_target_percentage' => 20.00,
            ],
            2 => [
                'code' => 'DD2Y',
                'name' => 'DD 2 Year (730 Days)',
                'interest_rate' => 6.50,
                'promotion_target_percentage' => 40.00,
            ],
            3 => [
                'code' => 'DD3Y',
                'name' => 'DD 3 Year (1095 Days)',
                'interest_rate' => 7.00,
                'promotion_target_percentage' => 50.00,
            ],
        ];

        $matrix = DepositScheme::getOfficialDdBenefitMatrix();
        $schemeService = app(FdCommissionSchemeService::class);

        DB::transaction(function () use ($definitions, $ddType, $ranks, $matrix, $schemeService): void {
            foreach ($definitions as $tenureYears => $cfg) {
                $existing = DepositScheme::withTrashed()->where('code', $cfg['code'])->first();
                if ($existing && $existing->trashed()) {
                    $existing->restore();
                }

                $attrs = [
                    'name' => $cfg['name'],
                    'scheme_type_id' => $ddType?->id,
                    'scheme_type' => DepositScheme::TYPE_DD,
                    'description' => "Daily Deposit (DD) {$tenureYears} ".($tenureYears === 1 ? 'Year' : 'Years').' pigmy collection scheme paid out at maturity.',
                    'min_amount' => 100.00,
                    'max_amount' => null,
                    'tenure' => $tenureYears,
                    'tenure_unit' => DepositScheme::TENURE_YEARS,
                    'interest_rate' => $cfg['interest_rate'],
                    'is_double' => false,
                    'interest_payout_frequency' => DepositScheme::PAYOUT_AT_MATURITY,
                    'senior_citizen_extra_rate' => 0.00,
                    'lock_in_months' => 0,
                    'allow_premature_withdrawal' => true,
                    'premature_penalty_percent' => 1.00,
                    'allow_loan_against_deposit' => true,
                    'max_loan_percentage' => 80.00,
                    'deposit_frequency' => 'daily',
                    'collection_frequency' => DepositScheme::FREQ_DAILY,
                    'payment_frequency' => 'daily',
                    'commission_payout_frequency' => 'daily',
                    'grace_period_days' => 7,
                    'promotion_target_percentage' => $cfg['promotion_target_percentage'],
                    'status' => DepositScheme::STATUS_ACTIVE,
                ];

                $scheme = DepositScheme::updateOrCreate(
                    ['code' => $cfg['code']],
                    $attrs
                );

                $scheme->syncPrimaryInterestRate();

                $tenureMonths = $tenureYears * 12;
                $rankSnapshot = [];
                $totalPool = 0.00;

                for ($yr = 1; $yr <= $tenureYears; $yr++) {
                    $yearRates = $matrix[$yr] ?? [];

                    foreach ($ranks as $rank) {
                        $level = (int) ($rank->level ?? $rank->sort_order ?? 0);
                        $rate = (float) ($yearRates[$level] ?? 0.00);
                        $isEligible = $rate > 0;
                        $spotRate = ($yr === 1 && $isEligible) ? $rate : 0.000;
                        $regularRate = ($yr > 1 && $isEligible) ? $rate : 0.000;

                        DepositSchemeRankCommission::updateOrCreate(
                            [
                                'deposit_scheme_id' => $scheme->id,
                                'rank_id' => $rank->id,
                                'payout_year' => $yr,
                            ],
                            [
                                'commission_percentage' => $rate,
                                'is_eligible' => $isEligible,
                            ]
                        );

                        SchemeCommissionRule::updateOrCreate(
                            [
                                'deposit_scheme_id' => $scheme->id,
                                'rank_id' => $rank->id,
                                'year_number' => $yr,
                            ],
                            [
                                'tenure_months' => $tenureMonths,
                                'spot_commission_rate' => $spotRate,
                                'regular_commission_rate' => $regularRate,
                                'is_active' => $isEligible,
                            ]
                        );

                        if ($isEligible) {
                            $totalPool += $rate;
                        }

                        $rankSnapshot[] = [
                            'rank_id' => $rank->id,
                            'is_eligible' => $isEligible,
                            'commission_percentage' => $rate,
                            'regular_commission_rate' => $regularRate,
                            'spot_commission_rate' => $spotRate,
                            'payout_year' => $yr,
                        ];
                    }
                }

                DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                    ->where('payout_year', '>', $tenureYears)
                    ->delete();

                SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
                    ->where('year_number', '>', $tenureYears)
                    ->delete();

                $scheme->update([
                    'total_commission_percentage' => round($totalPool, 2),
                ]);

                $schemeService->syncCommissionRules($scheme, $rankSnapshot);
            }
        });
    }
}
