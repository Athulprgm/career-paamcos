<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('scheme_types')) {
            return;
        }

        Schema::table('scheme_types', function (Blueprint $table): void {
            if (! Schema::hasColumn('scheme_types', 'commission_duration')) {
                $table->string('commission_duration', 50)->default('one_time')->after('default_frequency');
            }
            if (! Schema::hasColumn('scheme_types', 'payment_frequency')) {
                $table->string('payment_frequency', 50)->default('one_time')->after('commission_duration');
            }
            if (! Schema::hasColumn('scheme_types', 'payout_frequency')) {
                $table->string('payout_frequency', 50)->default('AT_MATURITY')->after('payment_frequency');
            }
            if (! Schema::hasColumn('scheme_types', 'default_tenure_unit')) {
                $table->string('default_tenure_unit', 20)->default('YEARS')->after('payout_frequency');
            }
        });

        $now = now();
        $defaultTypes = [
            [
                'code' => 'FD',
                'name' => 'Fixed Deposit (FD)',
                'description' => 'Lump-sum fixed deposit with compounding maturity payout.',
                'calculation_type' => 'LUMP_SUM',
                'default_frequency' => 'ONE_TIME',
                'commission_duration' => 'one_time',
                'payment_frequency' => 'one_time',
                'payout_frequency' => 'AT_MATURITY',
                'default_tenure_unit' => 'YEARS',
                'is_active' => true,
            ],
            [
                'code' => 'RD',
                'name' => 'Recurring Deposit (RD)',
                'description' => 'Regular monthly installment deposit with maturity return.',
                'calculation_type' => 'RECURRING',
                'default_frequency' => 'MONTHLY',
                'commission_duration' => 'monthly',
                'payment_frequency' => 'monthly',
                'payout_frequency' => 'AT_MATURITY',
                'default_tenure_unit' => 'MONTHS',
                'is_active' => true,
            ],
            [
                'code' => 'DD',
                'name' => 'Daily Deposit (DD)',
                'description' => 'Daily pigmy collection deposit paid out at maturity.',
                'calculation_type' => 'DAILY',
                'default_frequency' => 'DAILY',
                'commission_duration' => 'daily',
                'payment_frequency' => 'daily',
                'payout_frequency' => 'AT_MATURITY',
                'default_tenure_unit' => 'DAYS',
                'is_active' => true,
            ],
            [
                'code' => 'KISAN',
                'name' => 'Kisan Suraksha Plan (KISAN)',
                'description' => 'Yearly contribution deposit plan with annual payout and yearly commission.',
                'calculation_type' => 'LUMP_SUM',
                'default_frequency' => 'YEARLY',
                'commission_duration' => 'yearly',
                'payment_frequency' => 'yearly',
                'payout_frequency' => 'ANNUALLY',
                'default_tenure_unit' => 'YEARS',
                'is_active' => true,
            ],
            [
                'code' => 'MIS',
                'name' => 'Monthly Income Scheme (MIS)',
                'description' => 'One-time lump sum deposit with regular monthly payout.',
                'calculation_type' => 'LUMP_SUM',
                'default_frequency' => 'ONE_TIME',
                'commission_duration' => 'one_time',
                'payment_frequency' => 'one_time',
                'payout_frequency' => 'MONTHLY',
                'default_tenure_unit' => 'YEARS',
                'is_active' => true,
            ],
            [
                'code' => 'DOUBLE',
                'name' => 'Double / Doubling Scheme',
                'description' => 'One-time deposit scheme maturing at double principal.',
                'calculation_type' => 'DOUBLE',
                'default_frequency' => 'ONE_TIME',
                'commission_duration' => 'one_time',
                'payment_frequency' => 'one_time',
                'payout_frequency' => 'AT_MATURITY',
                'default_tenure_unit' => 'YEARS',
                'is_active' => true,
            ],
        ];

        $typeIdsByCode = [];
        foreach ($defaultTypes as $typeData) {
            $existing = DB::table('scheme_types')
                ->where('code', $typeData['code'])
                ->first();

            if ($existing) {
                DB::table('scheme_types')
                    ->where('id', $existing->id)
                    ->update([
                        'commission_duration' => $typeData['commission_duration'],
                        'payment_frequency' => $typeData['payment_frequency'],
                        'payout_frequency' => $typeData['payout_frequency'],
                        'default_tenure_unit' => $typeData['default_tenure_unit'],
                        'updated_at' => $now,
                    ]);
                $typeIdsByCode[$typeData['code']] = (int) $existing->id;
            } else {
                $typeIdsByCode[$typeData['code']] = (int) DB::table('scheme_types')->insertGetId(array_merge($typeData, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        if (! Schema::hasTable('deposit_schemes') || ! Schema::hasColumn('deposit_schemes', 'scheme_type_id')) {
            return;
        }

        // Link existing KSP* schemes to the KISAN Deposit Type while keeping legacy attributes intact.
        if (isset($typeIdsByCode['KISAN'])) {
            DB::table('deposit_schemes')
                ->whereNull('scheme_type_id')
                ->where('code', 'like', 'KSP%')
                ->update(['scheme_type_id' => $typeIdsByCode['KISAN']]);
        }

        // Link existing doubling schemes to DOUBLE Deposit Type.
        if (isset($typeIdsByCode['DOUBLE'])) {
            DB::table('deposit_schemes')
                ->whereNull('scheme_type_id')
                ->where(function ($query): void {
                    $query->where('is_double', true)
                        ->orWhereRaw('UPPER(scheme_type) = ?', ['DOUBLE']);
                })
                ->update(['scheme_type_id' => $typeIdsByCode['DOUBLE']]);
        }

        // Link remaining schemes by matching scheme_type code.
        $allTypes = DB::table('scheme_types')->whereNull('deleted_at')->get(['id', 'code']);
        foreach ($allTypes as $typeRow) {
            DB::table('deposit_schemes')
                ->whereNull('scheme_type_id')
                ->whereRaw('UPPER(scheme_type) = ?', [strtoupper((string) $typeRow->code)])
                ->update(['scheme_type_id' => $typeRow->id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('scheme_types')) {
            return;
        }

        Schema::table('scheme_types', function (Blueprint $table): void {
            foreach (['default_tenure_unit', 'payout_frequency', 'payment_frequency', 'commission_duration'] as $column) {
                if (Schema::hasColumn('scheme_types', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
