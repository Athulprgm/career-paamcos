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
        // 1. Align Kisan (KSP) schemes to Yearly payment & commission frequency
        if (Schema::hasTable('deposit_schemes')) {
            $kspUpdates = [
                'collection_frequency' => 'YEARLY',
                'payment_frequency' => 'yearly',
            ];
            if (Schema::hasColumn('deposit_schemes', 'commission_payout_frequency')) {
                $kspUpdates['commission_payout_frequency'] = 'yearly';
            }
            if (Schema::hasColumn('deposit_schemes', 'deposit_frequency')) {
                $kspUpdates['deposit_frequency'] = 'yearly';
            }

            DB::table('deposit_schemes')
                ->where(function ($q) {
                    $q->where('code', 'like', 'KSP%')
                        ->orWhere('name', 'like', '%Kissan%')
                        ->orWhere('name', 'like', '%Kisan%');
                })
                ->update($kspUpdates);

            // Ensure RD schemes have monthly payment & commission frequency
            $rdUpdates = [
                'collection_frequency' => 'MONTHLY',
                'payment_frequency' => 'monthly',
            ];
            if (Schema::hasColumn('deposit_schemes', 'commission_payout_frequency')) {
                $rdUpdates['commission_payout_frequency'] = 'monthly';
            }

            DB::table('deposit_schemes')
                ->where('scheme_type', 'RD')
                ->update($rdUpdates);
        }

        // 2. Align Year 1 rules in scheme_commission_rules to Spot Commission
        if (Schema::hasTable('scheme_commission_rules')) {
            DB::table('scheme_commission_rules')
                ->where('year_number', 1)
                ->where('spot_commission_rate', '<=', 0)
                ->where('regular_commission_rate', '>', 0)
                ->update([
                    'spot_commission_rate' => DB::raw('regular_commission_rate'),
                    'regular_commission_rate' => 0.000,
                ]);
        }

        // 3. Align existing Year 1 commission ledger entries (e.g. RD 1 Year 12 Months) to Spot Commission,
        //    while keeping Year 2+ entries as Regular Commission.
        if (Schema::hasTable('commission_ledgers') && Schema::hasColumn('commission_ledgers', 'commission_type')) {
            DB::table('commission_ledgers')
                ->where(function ($q) {
                    $q->where('payout_year', 1)
                        ->orWhereNull('payout_year');
                })
                ->update(['commission_type' => 'spot']);

            DB::table('commission_ledgers')
                ->where('payout_year', '>=', 2)
                ->where('commission_type', '!=', 'spot')
                ->update(['commission_type' => 'regular']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive data alignment
    }
};
