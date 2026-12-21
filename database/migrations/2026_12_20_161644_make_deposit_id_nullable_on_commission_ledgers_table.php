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
        if (! Schema::hasTable('commission_ledgers') || ! Schema::hasColumn('commission_ledgers', 'deposit_id')) {
            return;
        }

        Schema::table('commission_ledgers', function (Blueprint $table) {
            $table->unsignedBigInteger('deposit_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('commission_ledgers') || ! Schema::hasColumn('commission_ledgers', 'deposit_id')) {
            return;
        }

        if (DB::table('commission_ledgers')->whereNull('deposit_id')->exists()) {
            throw new RuntimeException('Cannot revert commission_ledgers.deposit_id to NOT NULL while lead-only commission rows exist.');
        }

        Schema::table('commission_ledgers', function (Blueprint $table) {
            $table->unsignedBigInteger('deposit_id')->nullable(false)->change();
        });
    }
};
