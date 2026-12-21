<?php

use App\Models\Setting;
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
        if (Schema::hasTable('pigmi_customer_accounts') && ! Schema::hasColumn('pigmi_customer_accounts', 'interest_rate')) {
            Schema::table('pigmi_customer_accounts', function (Blueprint $table): void {
                $table->decimal('interest_rate', 5, 2)->default(0.00)->after('daily_expected_amount');
            });
        }

        if (Schema::hasTable('settings') && ! Setting::where('key', 'pigmi.default_interest_rate')->exists()) {
            Setting::create([
                'key' => 'pigmi.default_interest_rate',
                'value' => '0.00',
                'type' => 'string',
                'group' => 'pigmi',
                'description' => 'Default annual interest rate (% p.a.) for Pigmi Collection accounts',
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('pigmi_customer_accounts') && Schema::hasColumn('pigmi_customer_accounts', 'interest_rate')) {
            Schema::table('pigmi_customer_accounts', function (Blueprint $table): void {
                $table->dropColumn('interest_rate');
            });
        }
    }
};
