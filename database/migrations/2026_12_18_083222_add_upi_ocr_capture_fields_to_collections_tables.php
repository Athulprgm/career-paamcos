<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pigmi_collections', 'deposit_collection_submissions'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'transaction_date')) {
                    $table->date('transaction_date')->nullable()->index()->after('collection_date');
                }
                if (! Schema::hasColumn($tableName, 'transaction_time')) {
                    $table->string('transaction_time', 20)->nullable()->after('transaction_date');
                }
                if (! Schema::hasColumn($tableName, 'transaction_at')) {
                    $table->dateTime('transaction_at')->nullable()->index()->after('transaction_time');
                }
                if (! Schema::hasColumn($tableName, 'ocr_capture_used')) {
                    $table->boolean('ocr_capture_used')->default(false)->after('screenshot_path');
                }
                if (! Schema::hasColumn($tableName, 'ocr_raw_utr')) {
                    $table->string('ocr_raw_utr', 100)->nullable()->after('ocr_capture_used');
                }
                if (! Schema::hasColumn($tableName, 'ocr_raw_date')) {
                    $table->string('ocr_raw_date', 50)->nullable()->after('ocr_raw_utr');
                }
                if (! Schema::hasColumn($tableName, 'ocr_raw_time')) {
                    $table->string('ocr_raw_time', 50)->nullable()->after('ocr_raw_date');
                }
                if (! Schema::hasColumn($tableName, 'ocr_corrected')) {
                    $table->boolean('ocr_corrected')->default(false)->after('ocr_raw_time');
                }
                if (! Schema::hasColumn($tableName, 'ocr_correction_fields')) {
                    $table->json('ocr_correction_fields')->nullable()->after('ocr_corrected');
                }
                if (! Schema::hasColumn($tableName, 'ocr_warnings')) {
                    $table->json('ocr_warnings')->nullable()->after('ocr_correction_fields');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['pigmi_collections', 'deposit_collection_submissions'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $columns = [
                    'transaction_date',
                    'transaction_time',
                    'transaction_at',
                    'ocr_capture_used',
                    'ocr_raw_utr',
                    'ocr_raw_date',
                    'ocr_raw_time',
                    'ocr_corrected',
                    'ocr_correction_fields',
                    'ocr_warnings',
                ];

                foreach ($columns as $col) {
                    if (Schema::hasColumn($tableName, $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
