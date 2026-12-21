<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('pigmi_agent_settings')) {
            Schema::table('pigmi_agent_settings', function (Blueprint $table): void {
                $table->decimal('per_transaction_limit', 15, 2)->nullable()->default(null)->change();
                $table->decimal('daily_collection_limit', 15, 2)->nullable()->default(null)->change();
                $table->decimal('monthly_collection_limit', 15, 2)->nullable()->default(null)->change();
                $table->unsignedInteger('daily_transaction_limit')->nullable()->default(null)->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('pigmi_agent_settings')) {
            Schema::table('pigmi_agent_settings', function (Blueprint $table): void {
                $table->decimal('per_transaction_limit', 15, 2)->nullable(false)->default(5000.00)->change();
                $table->decimal('daily_collection_limit', 15, 2)->nullable(false)->default(50000.00)->change();
                $table->decimal('monthly_collection_limit', 15, 2)->nullable(false)->default(1000000.00)->change();
                $table->unsignedInteger('daily_transaction_limit')->nullable(false)->default(50)->change();
            });
        }
    }
};
