<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('deposit_collections')) {
            return;
        }

        if (Schema::hasIndex('deposit_collections', 'uq_dep_coll_deposit_installment')) {
            return;
        }

        $hasDuplicates = DB::table('deposit_collections')
            ->select('deposit_id', 'installment_number')
            ->whereNotNull('installment_number')
            ->groupBy('deposit_id', 'installment_number')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            Log::warning('Skipped adding uq_dep_coll_deposit_installment unique index on deposit_collections because duplicate (deposit_id, installment_number) rows already exist.');

            return;
        }

        Schema::table('deposit_collections', function (Blueprint $table): void {
            $table->unique(['deposit_id', 'installment_number'], 'uq_dep_coll_deposit_installment');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('deposit_collections')) {
            return;
        }

        if (Schema::hasIndex('deposit_collections', 'uq_dep_coll_deposit_installment')) {
            Schema::table('deposit_collections', function (Blueprint $table): void {
                $table->dropUnique('uq_dep_coll_deposit_installment');
            });
        }
    }
};
