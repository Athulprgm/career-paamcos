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
        if (! Schema::hasTable('share_accounts')) {
            Schema::create('share_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('share_account_number', 30)->unique();
                $table->string('holder_type', 20)->index(); // AGENT, CUSTOMER
                $table->foreignId('agent_id')->nullable()->constrained('agents')->restrictOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('introduced_by_agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->decimal('share_price', 10, 2)->default(100.00);
                $table->unsignedInteger('total_shares')->default(0);
                $table->decimal('total_amount', 15, 2)->default(0.00);
                $table->string('status', 20)->default('PENDING')->index(); // PENDING, ACTIVE, SUSPENDED
                $table->timestamp('first_allotted_at')->nullable();
                $table->timestamp('last_purchase_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                // Guarantee one shareholding ledger per unique Agent or Customer
                $table->unique(['agent_id'], 'uq_share_accounts_agent');
                $table->unique(['customer_id'], 'uq_share_accounts_customer');
                $table->index(['holder_type', 'status'], 'idx_share_acc_type_status');
                $table->index(['branch_id', 'status'], 'idx_share_acc_branch_status');
                $table->index(['introduced_by_agent_id', 'status'], 'idx_share_acc_intro_agent_status');
            });
        }

        if (! Schema::hasTable('share_transactions')) {
            Schema::create('share_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_number', 30)->unique();
                $table->foreignId('share_account_id')->constrained('share_accounts')->restrictOnDelete();
                $table->string('holder_type', 20)->index(); // AGENT, CUSTOMER
                $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('purchase_type', 20)->default('INITIAL'); // INITIAL, ADDITIONAL
                $table->unsignedInteger('shares_count');
                $table->decimal('share_price', 10, 2)->default(100.00);
                $table->decimal('amount', 15, 2);
                $table->unsignedInteger('balance_before_shares')->default(0);
                $table->unsignedInteger('balance_after_shares')->default(0);
                $table->string('payment_mode', 40)->default('CASH');
                $table->string('payment_reference', 100)->nullable();
                $table->date('payment_date')->index();
                $table->string('receipt_number', 40)->nullable()->unique();
                $table->string('certificate_number', 40)->nullable()->unique();
                $table->unsignedBigInteger('share_range_from')->nullable();
                $table->unsignedBigInteger('share_range_to')->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->string('status', 30)->default('PENDING_VERIFICATION')->index(); // PENDING_VERIFICATION, VERIFIED, APPROVED, REJECTED
                $table->text('remarks')->nullable();
                $table->text('verification_remarks')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['share_account_id', 'status'], 'idx_share_tx_account_status');
                $table->index(['branch_id', 'status'], 'idx_share_tx_branch_status');
                $table->index(['holder_type', 'status'], 'idx_share_tx_holder_status');
                $table->index(['payment_date', 'status'], 'idx_share_tx_paydate_status');
                $table->index(['payment_mode', 'payment_reference'], 'idx_share_tx_pay_ref');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('share_transactions');
        Schema::dropIfExists('share_accounts');
    }
};
