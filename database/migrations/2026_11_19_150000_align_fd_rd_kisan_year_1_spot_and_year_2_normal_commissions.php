<?php

use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Models\SchemeCommissionRule;
use App\Services\CommissionService;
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
        if (! Schema::hasTable('deposit_schemes') || ! Schema::hasTable('scheme_commission_rules') || ! Schema::hasTable('ranks')) {
            return;
        }

        $now = now();
        $ranks = DB::table('ranks')->orderBy('level')->get();
        if ($ranks->isEmpty()) {
            return;
        }

        $ranksByLevel = $ranks->keyBy('level');

        // Fallback templates for RD, FD, and Kisan (KSP)
        $rdFallbackYear1 = [
            1 => 12.000, 2 => 5.000, 3 => 3.000, 4 => 2.000, 5 => 2.000,
            6 => 1.000, 7 => 1.000, 8 => 1.000, 9 => 1.000, 10 => 1.000,
            11 => 0.500, 12 => 0.500,
        ];
        $rdFallbackRegular = [
            2 => [1 => 6.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 0.500, 6 => 0.500, 7 => 0.500, 8 => 0.500, 9 => 0.500, 10 => 0.500, 11 => 0.500, 12 => 0.500],
            3 => [1 => 5.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 0.500, 6 => 0.500, 7 => 0.500, 8 => 0.500, 9 => 0.500, 10 => 0.500, 11 => 0.500, 12 => 0.500],
        ];

        // Standard Year 1 Spot for FD and Kisan (KSP):
        // Levels 1-6 = 1.000%, Levels 7-8 = 0.500%, Levels 9-12 = 0.250%
        $spotFallback = [
            1 => 1.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 1.000, 6 => 1.000,
            7 => 0.500, 8 => 0.500,
            9 => 0.250, 10 => 0.250, 11 => 0.250, 12 => 0.250,
        ];

        // Existing templates from single-year references
        $rdTemplateRates = [];
        for ($yr = 1; $yr <= 7; $yr++) {
            $tpl = DB::table('deposit_schemes')->where('code', "RD{$yr}Y")->first();
            if ($tpl) {
                $rdTemplateRates[$yr] = DB::table('scheme_commission_rules')
                    ->where('deposit_scheme_id', $tpl->id)
                    ->where('year_number', $yr)
                    ->get()
                    ->keyBy('rank_id');
            }
        }

        $schemes = DepositScheme::query()->get();
        $schemeService = app(FdCommissionSchemeService::class);
        $commissionService = app(CommissionService::class);

        foreach ($schemes as $scheme) {
            $tenureYears = max(1, (int) $scheme->getTenureInYears());
            $tenureMonths = max(12, (int) ($scheme->getTenureInMonths() ?: ($tenureYears * 12)));
            $isKsp = $scheme->isKsp() || $scheme->getPaymentFrequency()->value === 'yearly';
            $isRd = ! $isKsp && ($scheme->getPaymentFrequency()->value === 'monthly' || strtoupper((string) $scheme->scheme_type) === DepositScheme::TYPE_RD);
            $isFd = ! $isRd && ! $isKsp;

            $syncedRanksSnapshot = [];

            for ($yr = 1; $yr <= $tenureYears; $yr++) {
                foreach ($ranks as $rank) {
                    $rankId = (int) $rank->id;
                    $level = (int) $rank->level;

                    if ($yr === 1) {
                        // Year 1 is strictly SPOT Commission across FD, RD, and Kisan
                        if ($isRd) {
                            $tplRow = $rdTemplateRates[1][$rankId] ?? null;
                            $spotRate = $tplRow
                                ? ((float) $tplRow->spot_commission_rate > 0 ? (float) $tplRow->spot_commission_rate : (float) $tplRow->regular_commission_rate)
                                : ($rdFallbackYear1[$level] ?? 0.500);
                        } else {
                            $spotRate = $spotFallback[$level] ?? 0.250;
                        }
                        $regularRate = 0.000;
                        $displayPct = $spotRate;
                    } else {
                        // Year 2 to all is strictly NORMAL / REGULAR Commission
                        $spotRate = 0.000;
                        if ($isRd) {
                            $tplRow = $rdTemplateRates[$yr][$rankId] ?? ($rdTemplateRates[2][$rankId] ?? null);
                            $regularRate = $tplRow
                                ? (float) $tplRow->regular_commission_rate
                                : ($rdFallbackRegular[$yr][$level] ?? $rdFallbackRegular[2][$level] ?? 0.500);
                        } else {
                            // FD & Kisan: Level 1 scales with year (Year 2 = 2%, Year 3 = 3%, etc.), other levels steady
                            if ($level === 1) {
                                $regularRate = (float) ($yr * 1.000);
                            } elseif ($level <= 6) {
                                $regularRate = 1.000;
                            } elseif ($level <= 8) {
                                $regularRate = 0.500;
                            } else {
                                $regularRate = 0.250;
                            }
                        }
                        $displayPct = $regularRate;
                    }

                    // 1. Update or create in scheme_commission_rules
                    SchemeCommissionRule::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rankId,
                            'year_number' => $yr,
                        ],
                        [
                            'tenure_months' => $tenureMonths,
                            'spot_commission_rate' => $spotRate,
                            'regular_commission_rate' => $regularRate,
                            'is_active' => true,
                        ]
                    );

                    // 2. Update or create in deposit_scheme_rank_commissions
                    DepositSchemeRankCommission::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rankId,
                            'payout_year' => $yr,
                        ],
                        [
                            'commission_percentage' => $displayPct,
                            'is_eligible' => true,
                        ]
                    );

                    $syncedRanksSnapshot[] = [
                        'rank_id' => $rankId,
                        'is_eligible' => true,
                        'commission_percentage' => $displayPct,
                        'regular_commission_rate' => $regularRate,
                        'spot_commission_rate' => $spotRate,
                        'payout_year' => $yr,
                    ];
                }
            }

            // Remove any dangling rules beyond this scheme's tenure
            SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)
                ->where('year_number', '>', $tenureYears)
                ->delete();

            DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                ->where('payout_year', '>', $tenureYears)
                ->delete();

            // Recalculate scheme total commission percentage
            $totalComm = (float) DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                ->where('is_eligible', true)
                ->sum('commission_percentage');

            $scheme->update([
                'total_commission_percentage' => round($totalComm, 2),
                'updated_at' => $now,
            ]);

            // Sync CommissionRule table
            $schemeService->syncCommissionRules($scheme, $syncedRanksSnapshot);
        }

        // Backfill missing Year 1 Spot commissions for existing active FD deposits
        $activeFdDeposits = Deposit::where('status', Deposit::STATUS_ACTIVE)
            ->whereHas('scheme', function ($q) {
                $q->where(function ($sub) {
                    $sub->where('scheme_type', 'FD')
                        ->orWhere('code', 'like', 'FD%')
                        ->orWhere('code', 'like', 'MIS%');
                })->where('code', 'not like', 'KSP%');
            })
            ->get();

        foreach ($activeFdDeposits as $deposit) {
            $hasYear1Spot = Commission::where('deposit_id', $deposit->id)
                ->where('payout_year', 1)
                ->where('commission_type', Commission::TYPE_SPOT)
                ->exists();

            if (! $hasYear1Spot) {
                $agent = $deposit->agent;
                if (! $agent || ! $agent->isActive()) {
                    continue;
                }

                $effectiveRank = $commissionService->getEffectiveRankForAgent($agent, $deposit->deposit_date ?? $deposit->start_date);
                $tenureMonths = $deposit->getTenureInMonths();
                $exactTenureYears = max(1, $deposit->getTenureInYears());
                $ruleYear1 = $deposit->scheme
                    ? $commissionService->resolveDynamicRule($deposit->scheme, 1, $tenureMonths, $effectiveRank, $deposit->deposit_date ?? $deposit->start_date)
                    : null;

                $spotRate = (float) ($ruleYear1?->spot_commission_rate ?? 0);
                if ($spotRate > 0) {
                    $commissionService->calculateAndCreateForDepositYear(
                        deposit: $deposit,
                        year: 1,
                        creator: null,
                        totalTenureYears: $exactTenureYears,
                        targetAgent: $agent,
                        isOverride: false,
                        sourceAgent: null,
                        commissionType: Commission::TYPE_SPOT,
                        customRate: $spotRate
                    );

                    $commissionService->calculateAndCreateOverridesForDepositYear(
                        deposit: $deposit,
                        year: 1,
                        directAgent: $agent,
                        creator: null,
                        totalTenureYears: $exactTenureYears,
                        spotOnly: true
                    );
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Safe no-op reversal
    }
};
