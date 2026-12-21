<?php

use App\Enums\PaymentFrequency;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Services\CommissionService;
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

        // 1. Ensure product frequencies are strictly aligned:
        //    RD = Monthly, Kisan (KSP) = Yearly (never monthly), FD = One-Time.
        DB::table('deposit_schemes')
            ->where(function ($q) {
                $q->where('scheme_type', 'RD')
                    ->orWhere('code', 'like', 'RD%');
            })
            ->where('code', 'not like', 'KSP%')
            ->update([
                'collection_frequency' => 'MONTHLY',
                'payment_frequency' => 'monthly',
                'commission_payout_frequency' => 'monthly',
                'updated_at' => $now,
            ]);

        $kspFrequencyUpdate = [
            'collection_frequency' => 'YEARLY',
            'payment_frequency' => 'yearly',
            'commission_payout_frequency' => 'yearly',
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('deposit_schemes', 'deposit_frequency')) {
            $kspFrequencyUpdate['deposit_frequency'] = 'yearly';
        }
        DB::table('deposit_schemes')
            ->where(function ($q) {
                $q->where('code', 'like', 'KSP%')
                    ->orWhere('name', 'like', '%Kissan%')
                    ->orWhere('name', 'like', '%Kisan%');
            })
            ->update($kspFrequencyUpdate);

        // 2. Load Ranks and Year-1 Spot / Year-N Regular templates
        $ranks = DB::table('ranks')->orderBy('level')->get();
        if ($ranks->isEmpty()) {
            return;
        }

        $rdFallbackYear1 = [
            1 => 12.000,
            2 => 5.000,
            3 => 3.000,
            4 => 2.000,
            5 => 2.000,
            6 => 1.000,
            7 => 1.000,
            8 => 1.000,
            9 => 1.000,
            10 => 1.000,
            11 => 0.500,
            12 => 0.500,
        ];
        $rdFallbackRegular = [
            2 => [1 => 6.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 0.500, 6 => 0.500, 7 => 0.500, 8 => 0.500, 9 => 0.500, 10 => 0.500, 11 => 0.500, 12 => 0.500],
            3 => [1 => 5.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 0.500, 6 => 0.500, 7 => 0.500, 8 => 0.500, 9 => 0.500, 10 => 0.500, 11 => 0.500, 12 => 0.500],
        ];
        $kspFallbackYear1 = [
            1 => 1.000, 2 => 1.000, 3 => 1.000, 4 => 1.000, 5 => 1.000, 6 => 1.000,
            7 => 0.500, 8 => 0.500,
            9 => 0.250, 10 => 0.250, 11 => 0.250, 12 => 0.250,
        ];

        $rdTemplateRatesByYear = [];
        for ($yr = 1; $yr <= 7; $yr++) {
            $tpl = DB::table('deposit_schemes')->where('code', "RD{$yr}Y")->first();
            if ($tpl) {
                $rows = DB::table('scheme_commission_rules')
                    ->where('deposit_scheme_id', $tpl->id)
                    ->where('year_number', $yr)
                    ->get()
                    ->keyBy('rank_id');
                if ($rows->isNotEmpty()) {
                    $rdTemplateRatesByYear[$yr] = $rows;
                }
            }
        }

        $kspTemplateRatesByYear = [];
        for ($yr = 1; $yr <= 10; $yr++) {
            $tpl = DB::table('deposit_schemes')->where('code', "KSP{$yr}Y")->first();
            if ($tpl) {
                $rows = DB::table('scheme_commission_rules')
                    ->where('deposit_scheme_id', $tpl->id)
                    ->where('year_number', $yr)
                    ->get()
                    ->keyBy('rank_id');
                if ($rows->isNotEmpty()) {
                    $kspTemplateRatesByYear[$yr] = $rows;
                }
            }
        }

        $schemes = DepositScheme::query()->get();
        $hasRankCommissionsTable = Schema::hasTable('deposit_scheme_rank_commissions');

        foreach ($schemes as $scheme) {
            $tenureYears = max(1, (int) $scheme->getTenureInYears());
            $tenureMonths = max(12, (int) ($scheme->getTenureInMonths() ?: ($tenureYears * 12)));
            $isKsp = $scheme->isKsp() || $scheme->getPaymentFrequency() === PaymentFrequency::Yearly;
            $isRd = ! $isKsp && ($scheme->getPaymentFrequency() === PaymentFrequency::Monthly || strtoupper((string) $scheme->scheme_type) === DepositScheme::TYPE_RD);

            if (! $isRd && ! $isKsp) {
                continue;
            }

            // Highest configured regular rate for this scheme as ultimate fallback for intermediate regular years
            $schemeRegularFallbackByRank = DB::table('scheme_commission_rules')
                ->where('deposit_scheme_id', $scheme->id)
                ->where('year_number', '>', 1)
                ->orderBy('year_number')
                ->get()
                ->keyBy('rank_id');

            for ($yr = 1; $yr <= $tenureYears; $yr++) {
                $existingRulesForYear = DB::table('scheme_commission_rules')
                    ->where('deposit_scheme_id', $scheme->id)
                    ->where('year_number', $yr)
                    ->pluck('rank_id')
                    ->all();

                $existingRankCommYears = $hasRankCommissionsTable
                    ? DB::table('deposit_scheme_rank_commissions')
                        ->where('deposit_scheme_id', $scheme->id)
                        ->where('payout_year', $yr)
                        ->pluck('rank_id')
                        ->all()
                    : [];

                foreach ($ranks as $rank) {
                    $rankId = (int) $rank->id;
                    $level = (int) $rank->level;

                    if ($yr === 1) {
                        if ($isRd) {
                            $tplRow = $rdTemplateRatesByYear[1][$rankId] ?? null;
                            $spotRate = $tplRow
                                ? ((float) $tplRow->spot_commission_rate > 0 ? (float) $tplRow->spot_commission_rate : (float) $tplRow->regular_commission_rate)
                                : ($rdFallbackYear1[$level] ?? 0.500);
                        } else {
                            $tplRow = $kspTemplateRatesByYear[1][$rankId] ?? null;
                            $spotRate = $tplRow
                                ? ((float) $tplRow->spot_commission_rate > 0 ? (float) $tplRow->spot_commission_rate : (float) $tplRow->regular_commission_rate)
                                : ($kspFallbackYear1[$level] ?? 0.250);
                        }
                        $regularRate = 0.000;
                    } else {
                        $spotRate = 0.000;
                        if ($isRd) {
                            $tplRow = $rdTemplateRatesByYear[$yr][$rankId]
                                ?? ($schemeRegularFallbackByRank[$rankId] ?? ($rdTemplateRatesByYear[2][$rankId] ?? null));
                            $regularRate = $tplRow
                                ? (float) $tplRow->regular_commission_rate
                                : ($rdFallbackRegular[$yr][$level] ?? $rdFallbackRegular[2][$level] ?? 0.500);
                        } else {
                            $tplRow = $kspTemplateRatesByYear[$yr][$rankId]
                                ?? ($schemeRegularFallbackByRank[$rankId] ?? ($kspTemplateRatesByYear[2][$rankId] ?? null));
                            $regularRate = $tplRow
                                ? (float) $tplRow->regular_commission_rate
                                : (($kspFallbackYear1[$level] ?? 0.250) * ($level === 1 ? $yr : 1));
                        }
                    }

                    if (! in_array($rankId, $existingRulesForYear, true)) {
                        DB::table('scheme_commission_rules')->insert([
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rankId,
                            'tenure_months' => $tenureMonths,
                            'year_number' => $yr,
                            'spot_commission_rate' => $spotRate,
                            'regular_commission_rate' => $regularRate,
                            'is_active' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    if ($hasRankCommissionsTable && ! in_array($rankId, $existingRankCommYears, true)) {
                        DB::table('deposit_scheme_rank_commissions')->insert([
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rankId,
                            'payout_year' => $yr,
                            'commission_percentage' => $yr === 1 ? $spotRate : $regularRate,
                            'is_eligible' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            // Refresh total_commission_percentage from Year 1 sum cleanly if Year 1 is active
            $year1Sum = (float) DB::table('scheme_commission_rules')
                ->where('deposit_scheme_id', $scheme->id)
                ->where('year_number', 1)
                ->where('is_active', true)
                ->sum(DB::raw('spot_commission_rate + regular_commission_rate'));
            if ($year1Sum > 0) {
                DB::table('deposit_schemes')
                    ->where('id', $scheme->id)
                    ->update(['total_commission_percentage' => round($year1Sum, 2)]);
            }
        }

        // 3. Safely recalculate incomplete PENDING-only commissions on active/approved RD or KSP deposits
        if (Schema::hasTable('deposits') && Schema::hasTable('commission_ledgers')) {
            $commissionService = app(CommissionService::class);
            $deposits = Deposit::with('scheme')
                ->whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED])
                ->get();

            foreach ($deposits as $deposit) {
                $scheme = $deposit->scheme;
                if (! $scheme) {
                    continue;
                }

                $isRecurringProduct = $scheme->isKsp()
                    || $scheme->getPaymentFrequency() === PaymentFrequency::Monthly
                    || $scheme->getPaymentFrequency() === PaymentFrequency::Yearly;

                if (! $isRecurringProduct) {
                    continue;
                }

                // Never modify deposits that already have APPROVED / PAYABLE / PAID commissions
                $hasProtectedCommissions = Commission::where('deposit_id', $deposit->id)
                    ->whereNotIn('status', [Commission::STATUS_PENDING, Commission::STATUS_REJECTED])
                    ->exists();

                if ($hasProtectedCommissions) {
                    continue;
                }

                $pendingCount = Commission::where('deposit_id', $deposit->id)
                    ->where('status', Commission::STATUS_PENDING)
                    ->count();

                $expectedDirectCount = $scheme->getPaymentFrequency() === PaymentFrequency::Monthly
                    ? max(1, (int) ($deposit->getTenureInMonths() ?: ($deposit->getTenureInYears() * 12)))
                    : max(1, (int) $deposit->getTenureInYears());

                // Only regenerate when existing PENDING rows are incomplete (fewer than expected schedule slots)
                $directPendingCount = Commission::where('deposit_id', $deposit->id)
                    ->where('status', Commission::STATUS_PENDING)
                    ->where('is_override', false)
                    ->count();

                if ($pendingCount > 0 && $directPendingCount >= $expectedDirectCount) {
                    continue;
                }

                Commission::withTrashed()
                    ->where('deposit_id', $deposit->id)
                    ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_REJECTED])
                    ->forceDelete();

                $commissionService->calculateAndCreateForDeposit($deposit);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive data backfill & schedule alignment
    }
};
