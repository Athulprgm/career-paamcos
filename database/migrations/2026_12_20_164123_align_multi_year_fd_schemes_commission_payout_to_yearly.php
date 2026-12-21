<?php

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
        if (! Schema::hasTable('deposit_schemes') || ! Schema::hasColumn('deposit_schemes', 'commission_payout_frequency')) {
            return;
        }

        $schemes = DB::table('deposit_schemes')
            ->whereNull('deleted_at')
            ->where('payment_frequency', 'one_time')
            ->where(function ($q) {
                $q->where('commission_payout_frequency', 'one_time')
                    ->orWhereNull('commission_payout_frequency');
            })
            ->get(['id', 'tenure', 'tenure_unit']);

        foreach ($schemes as $scheme) {
            $unit = strtoupper((string) ($scheme->tenure_unit ?? 'MONTHS'));
            $tenure = (int) ($scheme->tenure ?? 0);
            $tenureYears = match ($unit) {
                'YEARS' => $tenure,
                'MONTHS' => (int) floor($tenure / 12),
                'DAYS' => (int) floor($tenure / 365),
                default => 0,
            };

            if ($tenureYears < 2) {
                continue;
            }

            $dynamicYears = Schema::hasTable('scheme_commission_rules')
                ? DB::table('scheme_commission_rules')
                    ->where('deposit_scheme_id', $scheme->id)
                    ->where('is_active', true)
                    ->whereBetween('year_number', [1, $tenureYears])
                    ->distinct()
                    ->count('year_number')
                : 0;

            $legacyYears = Schema::hasTable('deposit_scheme_rank_commissions')
                ? DB::table('deposit_scheme_rank_commissions')
                    ->where('deposit_scheme_id', $scheme->id)
                    ->where('is_eligible', true)
                    ->whereBetween('payout_year', [1, $tenureYears])
                    ->distinct()
                    ->count('payout_year')
                : 0;

            if ($dynamicYears > 1 || $legacyYears > 1) {
                DB::table('deposit_schemes')
                    ->where('id', $scheme->id)
                    ->update(['commission_payout_frequency' => 'yearly']);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentional non-destructive migration; do not revert multi-year yearly payout alignment.
    }
};
