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
        // 1. Extend existing promotion_rules backward-compatibly with versioning & policy columns
        Schema::table('promotion_rules', function (Blueprint $table): void {
            if (! Schema::hasColumn('promotion_rules', 'rule_version')) {
                $table->unsignedInteger('rule_version')->default(1)->after('name');
            }
            if (! Schema::hasColumn('promotion_rules', 'rule_key')) {
                $table->string('rule_key', 100)->nullable()->after('rule_version');
                $table->index('rule_key', 'idx_pr_rule_key');
            }
            if (! Schema::hasColumn('promotion_rules', 'parent_rule_id')) {
                $table->foreignId('parent_rule_id')->nullable()->after('rule_key')
                    ->constrained('promotion_rules')->nullOnDelete();
            }
            if (! Schema::hasColumn('promotion_rules', 'is_latest_version')) {
                $table->boolean('is_latest_version')->default(true)->after('parent_rule_id');
            }
            if (! Schema::hasColumn('promotion_rules', 'composition_enabled')) {
                $table->boolean('composition_enabled')->default(true)->after('fd_composition_percentage');
            }
            if (! Schema::hasColumn('promotion_rules', 'composition_basis')) {
                $table->string('composition_basis', 20)->default('weighted')->after('composition_enabled');
            }
            if (! Schema::hasColumn('promotion_rules', 'composition_mode')) {
                $table->string('composition_mode', 20)->default('minimum')->after('composition_basis');
            }
            if (! Schema::hasColumn('promotion_rules', 'rd_calculation_basis')) {
                $table->string('rd_calculation_basis', 35)->default('contracted_amount')->after('composition_mode');
            }
            if (! Schema::hasColumn('promotion_rules', 'contribution_scope')) {
                $table->string('contribution_scope', 20)->default('both')->after('rd_calculation_basis');
            }
            if (! Schema::hasColumn('promotion_rules', 'downline_max_depth')) {
                $table->unsignedSmallInteger('downline_max_depth')->nullable()->after('contribution_scope');
            }
            if (! Schema::hasColumn('promotion_rules', 'downline_levels')) {
                $table->json('downline_levels')->nullable()->after('downline_max_depth');
            }
            if (! Schema::hasColumn('promotion_rules', 'eligible_source_rank_ids')) {
                $table->json('eligible_source_rank_ids')->nullable()->after('downline_levels');
            }
            if (! Schema::hasColumn('promotion_rules', 'carry_forward_mode')) {
                $table->string('carry_forward_mode', 20)->default('full')->after('eligible_source_rank_ids');
            }
            if (! Schema::hasColumn('promotion_rules', 'require_payment_verification')) {
                $table->boolean('require_payment_verification')->default(true)->after('carry_forward_mode');
            }
            if (! Schema::hasColumn('promotion_rules', 'require_converted_lead')) {
                $table->boolean('require_converted_lead')->default(false)->after('require_payment_verification');
            }
            if (! Schema::hasColumn('promotion_rules', 'post_promotion_reversal_policy')) {
                $table->string('post_promotion_reversal_policy', 30)->default('manual_review')->after('require_converted_lead');
            }
        });

        // 2. Add idempotency_key to agent_notifications for DB-enforced zero duplicate milestone pushes
        if (Schema::hasTable('agent_notifications') && ! Schema::hasColumn('agent_notifications', 'idempotency_key')) {
            Schema::table('agent_notifications', function (Blueprint $table): void {
                $table->string('idempotency_key', 191)->nullable()->unique('uq_agent_notif_idempotency')->after('type');
            });
        }

        // 3. Versioned deposit scheme & tenure promotion weightages (with rank-specific overrides e.g. Rank 12 DD)
        if (! Schema::hasTable('promotion_scheme_weightages')) {
            Schema::create('promotion_scheme_weightages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('promotion_rule_id')->nullable()->constrained('promotion_rules')->nullOnDelete();
                $table->foreignId('target_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('deposit_scheme_id')->nullable()->constrained('deposit_schemes')->nullOnDelete();
                $table->string('scheme_type', 30);
                $table->unsignedSmallInteger('tenure_years')->nullable();
                $table->unsignedSmallInteger('tenure_months')->nullable();
                $table->decimal('weightage_percentage', 8, 4);
                $table->unsignedInteger('rule_version')->default(1);
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_standard_default')->default(false);
                $table->string('calculation_basis', 40)->nullable();
                $table->text('notes')->nullable();
                $table->string('unique_key', 191)->nullable()->unique('uq_psw_unique_key');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['target_rank_id', 'deposit_scheme_id', 'is_active'], 'idx_psw_rank_scheme_act');
                $table->index(['target_rank_id', 'scheme_type', 'tenure_years', 'is_active'], 'idx_psw_rank_type_yr');
                $table->index(['effective_from', 'effective_to', 'is_active'], 'idx_psw_effective');
            });
        }

        // 4. Versioned rank-wise promotion targets integrated with ranks, financial_years, and promotion_rules
        if (! Schema::hasTable('promotion_rank_targets')) {
            Schema::create('promotion_rank_targets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('promotion_rule_id')->nullable()->constrained('promotion_rules')->nullOnDelete();
                $table->foreignId('from_rank_id')->constrained('ranks')->cascadeOnDelete();
                $table->foreignId('to_rank_id')->constrained('ranks')->cascadeOnDelete();
                $table->foreignId('financial_year_id')->nullable()->constrained('financial_years')->nullOnDelete();
                $table->unsignedInteger('rule_version')->default(1);
                $table->decimal('required_promotion_target', 18, 2)->default(0.00);
                $table->decimal('min_personal_target', 18, 2)->default(0.00);
                $table->decimal('mandatory_fd_percentage', 6, 2)->default(90.00);
                $table->decimal('mandatory_rd_percentage', 6, 2)->default(10.00);
                $table->boolean('composition_enabled')->default(true);
                $table->string('composition_basis', 20)->default('weighted');
                $table->string('composition_mode', 20)->default('minimum');
                $table->string('rd_calculation_basis', 35)->default('contracted_amount');
                $table->string('contribution_scope', 20)->default('both');
                $table->unsignedSmallInteger('downline_max_depth')->nullable();
                $table->json('downline_levels')->nullable();
                $table->json('eligible_source_rank_ids')->nullable();
                $table->string('target_period', 30)->default('all_time');
                $table->string('carry_forward_mode', 20)->default('full');
                $table->boolean('require_payment_verification')->default(true);
                $table->boolean('require_converted_lead')->default(false);
                $table->boolean('auto_promote')->default(false);
                $table->string('post_promotion_reversal_policy', 30)->default('manual_review');
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['from_rank_id', 'to_rank_id', 'is_active'], 'idx_prt_ranks_active');
                $table->index(['financial_year_id', 'is_active'], 'idx_prt_fy_active');
                $table->index(['effective_from', 'effective_to'], 'idx_prt_effective');
            });
        }

        // 5. Immutable, auditable, idempotent promotion contributions ledger
        if (! Schema::hasTable('promotion_contributions')) {
            Schema::create('promotion_contributions', function (Blueprint $table): void {
                $table->id();
                $table->string('contribution_number', 40)->unique('uq_pc_number');
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('source_agent_id')->constrained('agents')->cascadeOnDelete();
                $table->unsignedSmallInteger('downline_depth')->default(0);
                $table->string('contribution_type', 20)->default('personal');
                $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->foreignId('deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
                $table->foreignId('collection_payment_id')->nullable()->constrained('collection_payments')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('deposit_scheme_id')->nullable()->constrained('deposit_schemes')->nullOnDelete();
                $table->string('scheme_type', 30);
                $table->unsignedSmallInteger('tenure_years')->nullable();
                $table->unsignedSmallInteger('tenure_months')->nullable();
                $table->foreignId('current_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('target_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('promotion_rule_id')->nullable()->constrained('promotion_rules')->nullOnDelete();
                $table->foreignId('promotion_weightage_id')->nullable()->constrained('promotion_scheme_weightages')->nullOnDelete();
                $table->unsignedInteger('rule_version')->default(1);
                $table->string('calculation_basis', 40)->default('contracted_amount');
                $table->decimal('original_deposit_amount', 18, 2)->default(0.00);
                $table->decimal('eligible_deposit_amount', 18, 2)->default(0.00);
                $table->decimal('weightage_percentage', 8, 4)->default(0.0000);
                $table->decimal('credited_amount', 18, 2)->default(0.00);
                $table->date('transaction_date')->nullable();
                $table->string('period_key', 30)->default('ALL');
                $table->string('verification_status', 30)->default('verified');
                $table->string('status', 30)->default('credited');
                $table->boolean('is_finalized')->default(false);
                $table->foreignId('finalized_promotion_request_id')->nullable()->constrained('promotion_requests')->nullOnDelete();
                $table->boolean('requires_post_promotion_review')->default(false);
                $table->string('post_promotion_review_status', 30)->nullable();
                $table->text('post_promotion_review_notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('reversal_reason')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('idempotency_key', 191)->unique('uq_pc_idempotency');
                $table->string('active_lead_agent_key', 191)->nullable()->unique('uq_pc_active_lead_agent');
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'period_key', 'status'], 'idx_pc_agent_period_status');
                $table->index(['agent_id', 'target_rank_id', 'status'], 'idx_pc_agent_rank_status');
                $table->index(['deposit_id', 'status'], 'idx_pc_deposit_status');
                $table->index(['lead_id', 'status'], 'idx_pc_lead_status');
                $table->index(['branch_id', 'status'], 'idx_pc_branch_status');
                $table->index(['requires_post_promotion_review', 'post_promotion_review_status'], 'idx_pc_pp_review');
                $table->index(['transaction_date', 'scheme_type'], 'idx_pc_date_scheme');
            });
        }

        // 6. Materialized agent promotion progress snapshot
        if (! Schema::hasTable('agent_promotion_progress')) {
            Schema::create('agent_promotion_progress', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('current_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('target_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('promotion_rule_id')->nullable()->constrained('promotion_rules')->nullOnDelete();
                $table->unsignedInteger('rule_version')->default(1);
                $table->string('period_key', 30)->default('ALL');
                $table->decimal('required_target_amount', 18, 2)->default(0.00);
                $table->decimal('total_actual_deposit_amount', 18, 2)->default(0.00);
                $table->decimal('total_achieved_amount', 18, 2)->default(0.00);
                $table->decimal('remaining_target_amount', 18, 2)->default(0.00);
                $table->decimal('progress_percentage', 8, 4)->default(0.0000);
                $table->decimal('fd_actual_amount', 18, 2)->default(0.00);
                $table->decimal('fd_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('rd_actual_amount', 18, 2)->default(0.00);
                $table->decimal('rd_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('dd_actual_amount', 18, 2)->default(0.00);
                $table->decimal('dd_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('other_actual_amount', 18, 2)->default(0.00);
                $table->decimal('other_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('personal_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('downline_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('manual_adjustment_amount', 18, 2)->default(0.00);
                $table->decimal('carry_forward_amount', 18, 2)->default(0.00);
                $table->unsignedInteger('eligible_lead_count')->default(0);
                $table->unsignedInteger('eligible_deposit_count')->default(0);
                $table->boolean('composition_enabled')->default(true);
                $table->string('composition_basis', 20)->default('weighted');
                $table->string('composition_mode', 20)->default('minimum');
                $table->decimal('mandatory_fd_percentage', 6, 2)->default(90.00);
                $table->decimal('mandatory_rd_percentage', 6, 2)->default(10.00);
                $table->boolean('fd_met')->default(false);
                $table->boolean('rd_met')->default(false);
                $table->boolean('composition_met')->default(false);
                $table->boolean('downline_criteria_met')->default(true);
                $table->boolean('is_eligible')->default(false);
                $table->string('eligibility_status', 30)->default('in_progress');
                $table->unsignedSmallInteger('last_milestone_notified')->default(0);
                $table->unsignedInteger('pending_review_count')->default(0);
                $table->json('unmet_conditions')->nullable();
                $table->json('scheme_breakdown')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('calculated_at')->nullable();
                $table->timestamps();

                $table->unique(['agent_id', 'period_key'], 'uq_app_agent_period');
                $table->index(['branch_id', 'eligibility_status'], 'idx_app_branch_status');
                $table->index(['current_rank_id', 'is_eligible'], 'idx_app_rank_eligible');
            });
        }

        // 7. Immutable versioned promotion history snapshots (complements career_histories)
        if (! Schema::hasTable('agent_promotion_history')) {
            Schema::create('agent_promotion_history', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('promotion_request_id')->nullable()->constrained('promotion_requests')->nullOnDelete();
                $table->foreignId('career_history_id')->nullable()->constrained('career_histories')->nullOnDelete();
                $table->foreignId('from_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('to_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->foreignId('promotion_rule_id')->nullable()->constrained('promotion_rules')->nullOnDelete();
                $table->unsignedInteger('rule_version')->default(1);
                $table->string('period_key', 30)->default('ALL');
                $table->string('action', 40);
                $table->string('approval_mode', 20)->default('manual');
                $table->decimal('required_target_amount', 18, 2)->default(0.00);
                $table->decimal('achieved_weighted_amount', 18, 2)->default(0.00);
                $table->decimal('fd_achieved_amount', 18, 2)->default(0.00);
                $table->decimal('rd_achieved_amount', 18, 2)->default(0.00);
                $table->decimal('personal_contribution_amount', 18, 2)->default(0.00);
                $table->decimal('downline_contribution_amount', 18, 2)->default(0.00);
                $table->decimal('manual_adjustment_amount', 18, 2)->default(0.00);
                $table->decimal('carry_forward_amount', 18, 2)->default(0.00);
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('reason')->nullable();
                $table->json('rule_snapshot')->nullable();
                $table->json('calculation_snapshot')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'action'], 'idx_aph_agent_action');
                $table->index(['branch_id', 'created_at'], 'idx_aph_branch_created');
            });
        }

        // 8. Manual promotion adjustments with mandatory reasons
        if (! Schema::hasTable('promotion_adjustments')) {
            Schema::create('promotion_adjustments', function (Blueprint $table): void {
                $table->id();
                $table->string('adjustment_number', 40)->unique('uq_pa_number');
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('target_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
                $table->string('period_key', 30)->default('ALL');
                $table->string('bucket', 20)->default('general');
                $table->string('adjustment_type', 20)->default('credit');
                $table->decimal('amount', 18, 2);
                $table->text('reason');
                $table->string('status', 20)->default('active');
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable();
                $table->text('reversal_reason')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'period_key', 'status'], 'idx_pa_agent_period_status');
                $table->index(['branch_id', 'status'], 'idx_pa_branch_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_adjustments');
        Schema::dropIfExists('agent_promotion_history');
        Schema::dropIfExists('agent_promotion_progress');
        Schema::dropIfExists('promotion_contributions');
        Schema::dropIfExists('promotion_rank_targets');
        Schema::dropIfExists('promotion_scheme_weightages');

        if (Schema::hasTable('agent_notifications') && Schema::hasColumn('agent_notifications', 'idempotency_key')) {
            Schema::table('agent_notifications', function (Blueprint $table): void {
                $table->dropUnique('uq_agent_notif_idempotency');
                $table->dropColumn('idempotency_key');
            });
        }

        Schema::table('promotion_rules', function (Blueprint $table): void {
            if (Schema::hasColumn('promotion_rules', 'parent_rule_id')) {
                $table->dropConstrainedForeignId('parent_rule_id');
            }
            if (Schema::hasColumn('promotion_rules', 'rule_key')) {
                $table->dropIndex('idx_pr_rule_key');
            }
            $columns = [
                'rule_version',
                'rule_key',
                'is_latest_version',
                'composition_enabled',
                'composition_basis',
                'composition_mode',
                'rd_calculation_basis',
                'contribution_scope',
                'downline_max_depth',
                'downline_levels',
                'eligible_source_rank_ids',
                'carry_forward_mode',
                'require_payment_verification',
                'require_converted_lead',
                'post_promotion_reversal_policy',
            ];
            foreach ($columns as $col) {
                if (Schema::hasColumn('promotion_rules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
