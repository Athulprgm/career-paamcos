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
        if (Schema::hasTable('deposits')) {
            Schema::table('deposits', function (Blueprint $table): void {
                if (! Schema::hasColumn('deposits', 'nominee_gender')) {
                    $table->string('nominee_gender', 20)->nullable()->after('nominee_relation');
                }
                if (! Schema::hasColumn('deposits', 'nominee_dob')) {
                    $table->date('nominee_dob')->nullable()->after('nominee_gender');
                }
            });
        }

        if (Schema::hasTable('customer_kyc')) {
            Schema::table('customer_kyc', function (Blueprint $table): void {
                if (! Schema::hasColumn('customer_kyc', 'id_expiry_date')) {
                    $table->date('id_expiry_date')->nullable()->after('id_number');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('deposits')) {
            Schema::table('deposits', function (Blueprint $table): void {
                $cols = array_values(array_filter(
                    ['nominee_dob', 'nominee_gender'],
                    fn (string $col): bool => Schema::hasColumn('deposits', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('customer_kyc') && Schema::hasColumn('customer_kyc', 'id_expiry_date')) {
            Schema::table('customer_kyc', function (Blueprint $table): void {
                $table->dropColumn('id_expiry_date');
            });
        }
    }
};
