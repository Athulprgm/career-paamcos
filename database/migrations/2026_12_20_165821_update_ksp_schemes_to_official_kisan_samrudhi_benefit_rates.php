<?php

use App\Models\AgentRank;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\SchemeCommissionRule;
use App\Services\FdCommissionSchemeService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (
            ! Schema::hasTable('deposit_schemes')
            || ! Schema::hasTable('ranks')
            || ! Schema::hasTable('deposit_scheme_rank_commissions')
            || ! Schema::hasTable('scheme_commission_rules')
        ) {
            return;
        }

        $ranks = AgentRank::orderBy('level')->orderBy('sort_order')->get();
        if ($ranks->isEmpty()) {
            return;
        }

        $matrix = DepositScheme::getOfficialKspBenefitMatrix();
        $schemeService = app(FdCommissionSchemeService::class);
        $now = now();

        DB::transaction(function () use ($ranks, $matrix, $schemeService, $now): void {
            for ($tenureYears = 1; $tenureYears <= 10; $tenureYears++) {
                $scheme = DepositScheme::where('code', "KSP{$tenureYears}Y")->first();
                if (! $scheme) {
                    continue;
                }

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
                                'is_active' => $isEligible && ($scheme->status === DepositScheme::STATUS_ACTIVE),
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
                    'promotion_target_percentage' => 100.00,
                    'total_commission_percentage' => round($totalPool, 2),
                    'payment_frequency' => 'yearly',
                    'collection_frequency' => 'YEARLY',
                    'deposit_frequency' => 'yearly',
                    'commission_payout_frequency' => 'yearly',
                    'updated_at' => $now,
                ]);

                $schemeService->syncCommissionRules($scheme, $rankSnapshot);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive business rate update; do not revert official KSP benefit matrix.
    }
};
