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
        if (! Schema::hasColumn('deposit_schemes', 'commission_payout_frequency')) {
            Schema::table('deposit_schemes', function (Blueprint $table) {
                $table->string('commission_payout_frequency', 30)
                    ->nullable()
                    ->after('payment_frequency');
            });

            DB::statement("UPDATE deposit_schemes SET commission_payout_frequency = LOWER(COALESCE(NULLIF(payment_frequency, ''), NULLIF(collection_frequency, ''), 'one_time')) WHERE commission_payout_frequency IS NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('deposit_schemes', 'commission_payout_frequency')) {
            Schema::table('deposit_schemes', function (Blueprint $table) {
                $table->dropColumn('commission_payout_frequency');
            });
        }
    }
};
