<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record how much of a commission payout was withheld to recover earlier clawbacks.
     */
    public function up(): void
    {
        Schema::table('commission_ledgers', function (Blueprint $table): void {
            $table->decimal('clawback_deducted_amount', 15, 2)->default(0)->after('commission_amount');
        });
    }

    public function down(): void
    {
        Schema::table('commission_ledgers', function (Blueprint $table): void {
            $table->dropColumn('clawback_deducted_amount');
        });
    }
};
