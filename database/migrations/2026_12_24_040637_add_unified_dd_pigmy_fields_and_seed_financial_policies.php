<?php

use Database\Seeders\FinancialPolicySeeder;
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
        if (Schema::hasTable('pigmi_customer_accounts')) {
            Schema::table('pigmi_customer_accounts', function (Blueprint $table): void {
                if (! Schema::hasColumn('pigmi_customer_accounts', 'deposit_scheme_id')) {
                    $table->foreignId('deposit_scheme_id')->nullable()->after('deposit_id')->constrained('deposit_schemes')->nullOnDelete();
                }
                if (! Schema::hasColumn('pigmi_customer_accounts', 'tenure_years')) {
                    $table->unsignedTinyInteger('tenure_years')->nullable()->after('deposit_scheme_id');
                }
                if (! Schema::hasColumn('pigmi_customer_accounts', 'start_date')) {
                    $table->date('start_date')->nullable()->after('tenure_years');
                }
                if (! Schema::hasColumn('pigmi_customer_accounts', 'maturity_date')) {
                    $table->date('maturity_date')->nullable()->after('start_date');
                }
            });
        }

        (new FinancialPolicySeeder)->run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('pigmi_customer_accounts')) {
            Schema::table('pigmi_customer_accounts', function (Blueprint $table): void {
                if (Schema::hasColumn('pigmi_customer_accounts', 'deposit_scheme_id')) {
                    $table->dropConstrainedForeignId('deposit_scheme_id');
                }
                $cols = array_values(array_filter(
                    ['maturity_date', 'start_date', 'tenure_years'],
                    fn (string $col): bool => Schema::hasColumn('pigmi_customer_accounts', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
