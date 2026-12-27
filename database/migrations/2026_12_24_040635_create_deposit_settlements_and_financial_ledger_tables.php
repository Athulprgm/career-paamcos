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
        if (! Schema::hasTable('deposit_settlements')) {
            Schema::create('deposit_settlements', function (Blueprint $table): void {
                $table->id();
                $table->string('settlement_number', 40)->unique();
                $table->string('voucher_number', 40)->unique();
                $table->foreignId('deposit_id')->constrained('deposits')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('policy_id')->nullable()->constrained('deposit_preclosure_policies')->nullOnDelete();
                $table->unsignedInteger('policy_version')->nullable();
                $table->json('policy_snapshot')->nullable();
                $table->string('settlement_type', 40); // MATURITY, PREMATURE_BEFORE_ELIGIBILITY, PREMATURE_ELIGIBLE
                $table->string('status', 30)->default('PENDING_APPROVAL'); // PENDING_APPROVAL, APPROVED, COMPLETED, REJECTED, CANCELLED
                $table->date('closure_date');
                $table->date('eligibility_date')->nullable();
                $table->unsignedInteger('elapsed_days')->default(0);
                $table->unsignedInteger('elapsed_months')->default(0);
                $table->decimal('principal_amount', 15, 2)->default(0.00);
                $table->decimal('gross_interest_amount', 15, 2)->default(0.00);
                $table->decimal('effective_interest_rate', 6, 2)->default(0.00);
                $table->decimal('deduction_percent', 5, 2)->default(0.00);
                $table->decimal('deduction_amount', 15, 2)->default(0.00);
                $table->decimal('unpaid_penalty_deduction', 15, 2)->default(0.00);
                $table->decimal('already_paid_returns_deduction', 15, 2)->default(0.00);
                $table->decimal('net_payout_amount', 15, 2)->default(0.00);
                $table->string('payment_mode', 40)->default('CASH');
                $table->string('payment_reference', 100)->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->string('active_deposit_lock_key', 60)->nullable()->unique();
                $table->text('remarks')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('requested_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->unsignedInteger('commissions_cancelled_count')->default(0);
                $table->decimal('commissions_cancelled_amount', 15, 2)->default(0.00);
                $table->unsignedInteger('commissions_clawback_count')->default(0);
                $table->decimal('commissions_clawback_amount', 15, 2)->default(0.00);
                $table->json('calculation_breakdown')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['deposit_id', 'status'], 'ds_deposit_status_idx');
                $table->index(['branch_id', 'status', 'closure_date'], 'ds_branch_status_date_idx');
            });
        }

        if (! Schema::hasTable('financial_ledger_entries')) {
            Schema::create('financial_ledger_entries', function (Blueprint $table): void {
                $table->id();
                $table->string('entry_number', 40)->unique();
                $table->string('voucher_number', 40)->index();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
                $table->foreignId('deposit_settlement_id')->nullable()->constrained('deposit_settlements')->nullOnDelete();
                $table->foreignId('deposit_collection_id')->nullable()->constrained('deposit_collections')->nullOnDelete();
                $table->foreignId('commission_id')->nullable()->constrained('commission_ledgers')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->date('entry_date');
                $table->string('account_head', 60);
                $table->string('direction', 10); // DEBIT, CREDIT
                $table->decimal('amount', 15, 2);
                $table->text('narration');
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->json('metadata')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['deposit_id', 'account_head'], 'fle_deposit_head_idx');
                $table->index(['branch_id', 'entry_date', 'account_head'], 'fle_branch_date_head_idx');
            });
        }

        if (! Schema::hasTable('commission_clawbacks')) {
            Schema::create('commission_clawbacks', function (Blueprint $table): void {
                $table->id();
                $table->string('clawback_number', 40)->unique();
                $table->foreignId('commission_id')->constrained('commission_ledgers')->cascadeOnDelete();
                $table->foreignId('deposit_id')->constrained('deposits')->cascadeOnDelete();
                $table->foreignId('deposit_settlement_id')->nullable()->constrained('deposit_settlements')->nullOnDelete();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->decimal('original_paid_amount', 15, 2);
                $table->decimal('clawback_amount', 15, 2);
                $table->decimal('recovered_amount', 15, 2)->default(0.00);
                $table->string('status', 30)->default('PENDING_RECOVERY'); // PENDING_RECOVERY, PARTIALLY_RECOVERED, RECOVERED, WAIVED
                $table->text('reason');
                $table->string('active_unique_key', 120)->nullable()->unique();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->text('resolution_notes')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'status'], 'cc_agent_status_idx');
                $table->index(['deposit_id', 'status'], 'cc_deposit_status_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commission_clawbacks');
        Schema::dropIfExists('financial_ledger_entries');
        Schema::dropIfExists('deposit_settlements');
    }
};
