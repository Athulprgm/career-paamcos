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
        // 1. Add payment_frequency to deposit_schemes
        if (! Schema::hasColumn('deposit_schemes', 'payment_frequency')) {
            Schema::table('deposit_schemes', function (Blueprint $table) {
                $table->string('payment_frequency', 30)->default('one_time')->after('collection_frequency');
            });

            // Backfill payment_frequency from collection_frequency or deposit_frequency
            DB::statement("UPDATE deposit_schemes SET payment_frequency = LOWER(COALESCE(NULLIF(collection_frequency, ''), NULLIF(deposit_frequency, ''), 'one_time'))");
        }

        // 2. Create scheme_commission_rules table
        if (! Schema::hasTable('scheme_commission_rules')) {
            Schema::create('scheme_commission_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('deposit_scheme_id')->constrained('deposit_schemes')->cascadeOnDelete();
                $table->foreignId('rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->unsignedSmallInteger('tenure_months')->nullable();
                $table->unsignedTinyInteger('year_number')->default(1);
                $table->decimal('spot_commission_rate', 8, 3)->default(0.000);
                $table->decimal('regular_commission_rate', 8, 3)->default(0.000);
                $table->boolean('is_active')->default(true);
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->timestamps();

                $table->index(['deposit_scheme_id', 'rank_id', 'year_number', 'is_active'], 'idx_scr_lookup');
                $table->index(['deposit_scheme_id', 'tenure_months'], 'idx_scr_tenure');
            });

            // Backfill from existing deposit_scheme_rank_commissions if present
            if (Schema::hasTable('deposit_scheme_rank_commissions')) {
                $existing = DB::table('deposit_scheme_rank_commissions')
                    ->join('deposit_schemes', 'deposit_scheme_rank_commissions.deposit_scheme_id', '=', 'deposit_schemes.id')
                    ->select(
                        'deposit_scheme_rank_commissions.*',
                        'deposit_schemes.tenure',
                        'deposit_schemes.tenure_unit'
                    )->get();

                $now = now();
                $records = [];
                foreach ($existing as $row) {
                    $tenureMonths = match (strtolower((string) $row->tenure_unit)) {
                        'days' => (int) round(($row->tenure ?? 0) / 30),
                        'weeks' => (int) round(($row->tenure ?? 0) / 4.33),
                        'years' => (int) (($row->tenure ?? 0) * 12),
                        default => (int) ($row->tenure ?? 12),
                    };

                    $records[] = [
                        'deposit_scheme_id' => $row->deposit_scheme_id,
                        'rank_id' => $row->rank_id,
                        'tenure_months' => $tenureMonths > 0 ? $tenureMonths : 12,
                        'year_number' => $row->payout_year > 0 ? $row->payout_year : 1,
                        'spot_commission_rate' => 0.000,
                        'regular_commission_rate' => (float) ($row->commission_percentage ?? 0),
                        'is_active' => (bool) ($row->is_eligible ?? true),
                        'effective_from' => null,
                        'effective_to' => null,
                        'created_at' => $row->created_at ?? $now,
                        'updated_at' => $row->updated_at ?? $now,
                    ];

                    if (count($records) >= 100) {
                        DB::table('scheme_commission_rules')->insert($records);
                        $records = [];
                    }
                }

                if (! empty($records)) {
                    DB::table('scheme_commission_rules')->insert($records);
                }
            }
        }

        // 3. Add commission_type and is_override to commission_ledgers
        Schema::table('commission_ledgers', function (Blueprint $table) {
            if (! Schema::hasColumn('commission_ledgers', 'commission_type')) {
                $table->string('commission_type', 20)->default('regular')->after('rule_id')->index();
            }

            if (! Schema::hasColumn('commission_ledgers', 'is_override')) {
                $table->boolean('is_override')->default(false)->after('commission_type')->index();
            }
        });

        // 4. Add unique index on [collection_payment_id, agent_id, commission_type]
        $indexes = collect(DB::select('SHOW INDEX FROM commission_ledgers'))->pluck('Key_name')->all();
        if (! in_array('uk_comm_payment_agent_type', $indexes, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->unique(['collection_payment_id', 'agent_id', 'commission_type'], 'uk_comm_payment_agent_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('commission_ledgers', function (Blueprint $table) {
            $indexes = collect(DB::select('SHOW INDEX FROM commission_ledgers'))->pluck('Key_name')->all();
            if (in_array('uk_comm_payment_agent_type', $indexes, true)) {
                $table->dropUnique('uk_comm_payment_agent_type');
            }

            if (Schema::hasColumn('commission_ledgers', 'is_override')) {
                $table->dropColumn('is_override');
            }

            if (Schema::hasColumn('commission_ledgers', 'commission_type')) {
                $table->dropColumn('commission_type');
            }
        });

        Schema::dropIfExists('scheme_commission_rules');

        if (Schema::hasColumn('deposit_schemes', 'payment_frequency')) {
            Schema::table('deposit_schemes', function (Blueprint $table) {
                $table->dropColumn('payment_frequency');
            });
        }
    }
};
