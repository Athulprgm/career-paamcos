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
        if (! Schema::hasTable('deposit_penalty_policies')) {
            Schema::create('deposit_penalty_policies', function (Blueprint $table): void {
                $table->id();
                $table->string('policy_key', 60)->index();
                $table->unsignedInteger('policy_version')->default(1);
                $table->string('scheme_category', 20)->default('RD');
                $table->foreignId('deposit_scheme_id')->nullable()->constrained('deposit_schemes')->nullOnDelete();
                $table->unsignedSmallInteger('grace_period_days')->default(15);
                $table->decimal('penalty_percent', 5, 2)->default(2.00);
                $table->string('penalty_frequency', 30)->default('ONE_TIME_FLAT');
                $table->string('calculation_base', 30)->default('UNPAID_SHORTFALL'); // UNPAID_SHORTFALL, INSTALLMENT_DUE
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['policy_key', 'policy_version'], 'dpenp_key_version_unique');
                $table->index(['scheme_category', 'is_active', 'effective_from'], 'dpenp_cat_active_eff_idx');
            });
        }

        if (! Schema::hasTable('deposit_installment_penalties')) {
            Schema::create('deposit_installment_penalties', function (Blueprint $table): void {
                $table->id();
                $table->string('penalty_number', 40)->unique();
                $table->foreignId('deposit_id')->constrained('deposits')->cascadeOnDelete();
                $table->foreignId('deposit_collection_id')->constrained('deposit_collections')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('policy_id')->nullable()->constrained('deposit_penalty_policies')->nullOnDelete();
                $table->unsignedInteger('policy_version')->nullable();
                $table->unsignedInteger('installment_number');
                $table->date('due_date');
                $table->date('grace_end_date');
                $table->date('assessed_date');
                $table->unsignedInteger('days_overdue');
                $table->decimal('base_shortfall_amount', 15, 2);
                $table->decimal('penalty_percent', 5, 2);
                $table->decimal('penalty_amount', 15, 2);
                $table->decimal('paid_penalty_amount', 15, 2)->default(0.00);
                $table->decimal('waived_amount', 15, 2)->default(0.00);
                $table->string('status', 30)->default('ASSESSED'); // ASSESSED, PARTIALLY_PAID, PAID, WAIVED, REVERSED
                $table->string('active_collection_key', 60)->nullable()->unique();
                $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('waived_at')->nullable();
                $table->text('waiver_reason')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('payment_reference', 100)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['deposit_id', 'status'], 'dip_deposit_status_idx');
                $table->index(['branch_id', 'status', 'due_date'], 'dip_branch_status_due_idx');
            });
        }

        if (Schema::hasTable('deposit_collections')) {
            Schema::table('deposit_collections', function (Blueprint $table): void {
                if (! Schema::hasColumn('deposit_collections', 'penalty_amount')) {
                    $table->decimal('penalty_amount', 14, 2)->default(0.00)->after('paid_amount');
                }
                if (! Schema::hasColumn('deposit_collections', 'penalty_paid_amount')) {
                    $table->decimal('penalty_paid_amount', 14, 2)->default(0.00)->after('penalty_amount');
                }
                if (! Schema::hasColumn('deposit_collections', 'penalty_waived_amount')) {
                    $table->decimal('penalty_waived_amount', 14, 2)->default(0.00)->after('penalty_paid_amount');
                }
                if (! Schema::hasColumn('deposit_collections', 'penalty_status')) {
                    $table->string('penalty_status', 30)->nullable()->after('penalty_waived_amount');
                }
            });
        }

        if (Schema::hasTable('deposit_collection_submissions')) {
            Schema::table('deposit_collection_submissions', function (Blueprint $table): void {
                if (! Schema::hasColumn('deposit_collection_submissions', 'penalty_amount')) {
                    $table->decimal('penalty_amount', 15, 2)->default(0.00)->after('amount');
                }
            });
        }

        if (Schema::hasTable('collection_payments')) {
            Schema::table('collection_payments', function (Blueprint $table): void {
                if (! Schema::hasColumn('collection_payments', 'penalty_amount')) {
                    $table->decimal('penalty_amount', 14, 2)->default(0.00)->after('amount');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('collection_payments') && Schema::hasColumn('collection_payments', 'penalty_amount')) {
            Schema::table('collection_payments', function (Blueprint $table): void {
                $table->dropColumn('penalty_amount');
            });
        }

        if (Schema::hasTable('deposit_collection_submissions') && Schema::hasColumn('deposit_collection_submissions', 'penalty_amount')) {
            Schema::table('deposit_collection_submissions', function (Blueprint $table): void {
                $table->dropColumn('penalty_amount');
            });
        }

        if (Schema::hasTable('deposit_collections')) {
            Schema::table('deposit_collections', function (Blueprint $table): void {
                $cols = array_values(array_filter(
                    ['penalty_status', 'penalty_waived_amount', 'penalty_paid_amount', 'penalty_amount'],
                    fn (string $col): bool => Schema::hasColumn('deposit_collections', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('deposit_installment_penalties');
        Schema::dropIfExists('deposit_penalty_policies');
    }
};
