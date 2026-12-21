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
        Schema::table('commission_ledgers', function (Blueprint $table) {
            if (! Schema::hasColumn('commission_ledgers', 'lead_id')) {
                $table->foreignId('lead_id')->nullable()->after('customer_id')->constrained('leads')->nullOnDelete();
            }

            if (! Schema::hasColumn('commission_ledgers', 'source_agent_id')) {
                $table->foreignId('source_agent_id')->nullable()->after('agent_id')->constrained('agents')->nullOnDelete();
            }

            if (! Schema::hasColumn('commission_ledgers', 'allocation_type')) {
                $table->string('allocation_type', 20)->default('direct')->after('is_override')->index('idx_comm_allocation_type');
            }

            if (! Schema::hasColumn('commission_ledgers', 'is_gap')) {
                $table->boolean('is_gap')->default(false)->after('allocation_type')->index('idx_comm_is_gap');
            }

            if (! Schema::hasColumn('commission_ledgers', 'original_rank_id')) {
                $table->foreignId('original_rank_id')->nullable()->after('rank_id')->constrained('ranks')->nullOnDelete();
            }

            if (! Schema::hasColumn('commission_ledgers', 'original_rank_level')) {
                $table->unsignedTinyInteger('original_rank_level')->nullable()->after('original_rank_id');
            }

            if (! Schema::hasColumn('commission_ledgers', 'original_rank_name')) {
                $table->string('original_rank_name', 100)->nullable()->after('original_rank_level');
            }

            if (! Schema::hasColumn('commission_ledgers', 'recipient_rank_level')) {
                $table->unsignedTinyInteger('recipient_rank_level')->nullable()->after('original_rank_name');
            }

            if (! Schema::hasColumn('commission_ledgers', 'recipient_rank_name')) {
                $table->string('recipient_rank_name', 100)->nullable()->after('recipient_rank_level');
            }

            if (! Schema::hasColumn('commission_ledgers', 'missing_ranks')) {
                $table->json('missing_ranks')->nullable()->after('recipient_rank_name');
            }

            if (! Schema::hasColumn('commission_ledgers', 'allocation_reason')) {
                $table->text('allocation_reason')->nullable()->after('missing_ranks');
            }

            if (! Schema::hasColumn('commission_ledgers', 'transaction_date')) {
                $table->date('transaction_date')->nullable()->after('period');
            }
        });

        // Backfill legacy rows safely for immediate filter & display consistency
        DB::table('commission_ledgers')
            ->where('is_override', true)
            ->where('allocation_type', 'direct')
            ->update(['allocation_type' => 'override']);

        DB::table('commission_ledgers')
            ->whereNull('source_agent_id')
            ->where('is_override', false)
            ->update(['source_agent_id' => DB::raw('agent_id')]);

        DB::table('commission_ledgers')
            ->whereNull('transaction_date')
            ->whereNotNull('created_at')
            ->update(['transaction_date' => DB::raw('DATE(created_at)')]);

        // Create the replacement unique index BEFORE dropping the old one so MySQL keeps
        // an index leading with collection_payment_id to satisfy its foreign key constraint.
        $driver = DB::getDriverName();
        $indexNames = $this->getIndexNames($driver);

        if (! in_array('uk_comm_payment_agent_type_gap', $indexNames, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->unique(
                    ['collection_payment_id', 'agent_id', 'commission_type', 'is_gap'],
                    'uk_comm_payment_agent_type_gap'
                );
            });
        }

        if (in_array('uk_comm_payment_agent_type', $indexNames, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->dropUnique('uk_comm_payment_agent_type');
            });
        }

        if (! in_array('idx_comm_deposit_gap_status', $indexNames, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->index(['deposit_id', 'is_gap', 'status'], 'idx_comm_deposit_gap_status');
            });
        }

        if (! in_array('idx_comm_agent_gap_status', $indexNames, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->index(['agent_id', 'is_gap', 'status'], 'idx_comm_agent_gap_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();
        $indexNames = $this->getIndexNames($driver);

        if (! in_array('uk_comm_payment_agent_type', $indexNames, true)) {
            Schema::table('commission_ledgers', function (Blueprint $table) {
                $table->unique(['collection_payment_id', 'agent_id', 'commission_type'], 'uk_comm_payment_agent_type');
            });
        }

        Schema::table('commission_ledgers', function (Blueprint $table) use ($indexNames) {
            if (in_array('idx_comm_agent_gap_status', $indexNames, true)) {
                $table->dropIndex('idx_comm_agent_gap_status');
            }
            if (in_array('idx_comm_deposit_gap_status', $indexNames, true)) {
                $table->dropIndex('idx_comm_deposit_gap_status');
            }
            if (in_array('uk_comm_payment_agent_type_gap', $indexNames, true)) {
                $table->dropUnique('uk_comm_payment_agent_type_gap');
            }
            if (in_array('idx_comm_allocation_type', $indexNames, true)) {
                $table->dropIndex('idx_comm_allocation_type');
            }
            if (in_array('idx_comm_is_gap', $indexNames, true)) {
                $table->dropIndex('idx_comm_is_gap');
            }
        });

        Schema::table('commission_ledgers', function (Blueprint $table) {
            foreach (['lead_id', 'source_agent_id', 'original_rank_id'] as $fkColumn) {
                if (Schema::hasColumn('commission_ledgers', $fkColumn)) {
                    $table->dropForeign([$fkColumn]);
                }
            }

            $columnsToDrop = array_values(array_filter([
                'lead_id',
                'source_agent_id',
                'allocation_type',
                'is_gap',
                'original_rank_id',
                'original_rank_level',
                'original_rank_name',
                'recipient_rank_level',
                'recipient_rank_name',
                'missing_ranks',
                'allocation_reason',
                'transaction_date',
            ], fn (string $col): bool => Schema::hasColumn('commission_ledgers', $col)));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Retrieve existing index names on commission_ledgers across MySQL and SQLite drivers.
     *
     * @return list<string>
     */
    private function getIndexNames(string $driver): array
    {
        if ($driver === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('commission_ledgers')"))
                ->pluck('name')
                ->all();
        }

        return collect(DB::select('SHOW INDEX FROM commission_ledgers'))
            ->pluck('Key_name')
            ->unique()
            ->values()
            ->all();
    }
};
