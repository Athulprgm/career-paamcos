<?php

use Database\Seeders\DailyDepositSchemeSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        (new DailyDepositSchemeSeeder)->run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentional non-destructive seed migration.
    }
};
