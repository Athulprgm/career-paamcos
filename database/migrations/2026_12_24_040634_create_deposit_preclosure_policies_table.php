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
        if (! Schema::hasTable('deposit_preclosure_policies')) {
            Schema::create('deposit_preclosure_policies', function (Blueprint $table): void {
                $table->id();
                $table->string('policy_key', 60)->index();
                $table->unsignedInteger('policy_version')->default(1);
                $table->string('scheme_category', 20); // FD, RD, DD
                $table->foreignId('deposit_scheme_id')->nullable()->constrained('deposit_schemes')->nullOnDelete();
                $table->unsignedSmallInteger('tenure_years');
                $table->unsignedSmallInteger('holding_period_months');
                $table->decimal('pre_eligibility_deduction_percent', 5, 2)->default(0.00);
                $table->decimal('eligible_interest_rate', 5, 2)->default(0.00);
                $table->string('eligible_payout_mode', 30)->default('SIMPLE_INTEREST'); // SIMPLE_INTEREST, PRINCIPAL_ONLY
                $table->string('interest_calculation_method', 40)->default('ACTUAL_365_SIMPLE'); // ACTUAL_365_SIMPLE, RD_SIMPLE_PRODUCT, DD_PRINCIPAL_ONLY
                $table->boolean('allow_before_holding_period')->default(true);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['policy_key', 'policy_version'], 'dpp_policy_key_version_unique');
                $table->index(['scheme_category', 'tenure_years', 'is_active', 'effective_from'], 'dpp_cat_tenure_active_eff_idx');
                $table->index(['deposit_scheme_id', 'is_active', 'effective_from'], 'dpp_scheme_active_eff_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deposit_preclosure_policies');
    }
};
