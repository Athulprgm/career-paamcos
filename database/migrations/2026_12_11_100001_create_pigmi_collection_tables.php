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
        if (! Schema::hasTable('pigmi_agent_settings')) {
            Schema::create('pigmi_agent_settings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->unique()->constrained('agents')->cascadeOnDelete();
                $table->boolean('is_pigmi_enabled')->default(false)->index();
                $table->boolean('is_pigmi_only')->default(false)->index();
                $table->decimal('per_transaction_limit', 15, 2)->default(5000.00);
                $table->decimal('daily_collection_limit', 15, 2)->default(50000.00);
                $table->decimal('monthly_collection_limit', 15, 2)->default(1000000.00);
                $table->unsignedInteger('daily_transaction_limit')->default(50);
                $table->foreignId('configured_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('activated_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pigmi_customer_accounts')) {
            Schema::create('pigmi_customer_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('pigmi_account_number', 30)->unique();
                $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
                $table->foreignId('assigned_agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
                $table->decimal('target_amount', 15, 2)->default(0.00);
                $table->decimal('total_verified_deposits', 15, 2)->default(0.00);
                $table->decimal('outstanding_balance', 15, 2)->default(0.00);
                $table->decimal('daily_expected_amount', 15, 2)->nullable();
                $table->string('status', 20)->default('ACTIVE')->index();
                $table->date('last_collection_date')->nullable();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['assigned_agent_id', 'status'], 'idx_pigmi_cust_agent_status');
                $table->index(['branch_id', 'status'], 'idx_pigmi_cust_branch_status');
            });
        }

        if (! Schema::hasTable('pigmi_collections')) {
            Schema::create('pigmi_collections', function (Blueprint $table): void {
                $table->id();
                $table->string('collection_number', 30)->unique();
                $table->string('receipt_number', 40)->nullable()->unique();
                $table->foreignId('pigmi_customer_account_id')->constrained('pigmi_customer_accounts')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
                $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->decimal('amount', 15, 2);
                $table->date('collection_date')->index();
                $table->string('payment_method', 30)->default('UPI_QR');
                $table->string('utr_number', 100)->index();
                // Nullable unique column populated with uppercase UTR while status != REJECTED to prevent race-condition duplicates
                $table->string('active_utr_key', 100)->nullable()->unique();
                $table->string('screenshot_path', 500)->nullable();
                $table->string('qr_upi_id', 150)->nullable();
                $table->string('qr_bank_name', 150)->nullable();
                $table->string('status', 20)->default('PENDING')->index();
                $table->text('remarks')->nullable();
                $table->text('verification_remarks')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->decimal('ledger_before_balance', 15, 2)->nullable();
                $table->decimal('ledger_after_balance', 15, 2)->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['agent_id', 'collection_date', 'status'], 'idx_pigmi_col_agent_date_status');
                $table->index(['customer_id', 'status'], 'idx_pigmi_col_cust_status');
                $table->index(['branch_id', 'status'], 'idx_pigmi_col_branch_status');
            });
        }

        if (! Schema::hasTable('pigmi_customer_ledgers')) {
            Schema::create('pigmi_customer_ledgers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pigmi_customer_account_id')->constrained('pigmi_customer_accounts')->restrictOnDelete();
                $table->foreignId('pigmi_collection_id')->unique()->constrained('pigmi_collections')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
                $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('entry_type', 20)->default('CREDIT');
                $table->decimal('amount', 15, 2);
                $table->decimal('verified_deposits_before', 15, 2);
                $table->decimal('verified_deposits_after', 15, 2);
                $table->decimal('outstanding_before', 15, 2);
                $table->decimal('outstanding_after', 15, 2);
                $table->date('collection_date')->index();
                $table->string('payment_method', 30)->default('UPI_QR');
                $table->string('utr_number', 100)->index();
                $table->string('receipt_number', 40)->index();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'collection_date'], 'idx_pigmi_ledger_cust_date');
                $table->index(['agent_id', 'collection_date'], 'idx_pigmi_ledger_agent_date');
            });
        }

        if (Schema::hasTable('settings')) {
            $defaults = [
                'pigmi.qr_enabled' => ['value' => '1', 'type' => 'boolean', 'description' => 'Enable or disable Bank UPI QR payments for Pigmi Collection'],
                'pigmi.bank_name' => ['value' => 'MultiCred Co-operative Society Bank', 'type' => 'string', 'description' => 'Bank name displayed on Pigmi QR payment screen'],
                'pigmi.payee_name' => ['value' => 'Pristine Agro Co-operative Society', 'type' => 'string', 'description' => 'Payee / Merchant name used in UPI QR URI'],
                'pigmi.upi_id' => ['value' => '', 'type' => 'string', 'description' => 'Configured Society UPI ID for Pigmi Collection'],
                'pigmi.qr_image_path' => ['value' => '', 'type' => 'string', 'description' => 'Uploaded default static Bank QR image path'],
            ];

            foreach ($defaults as $key => $meta) {
                if (! Setting::where('key', $key)->exists()) {
                    Setting::create([
                        'key' => $key,
                        'value' => $meta['value'],
                        'type' => $meta['type'],
                        'group' => 'pigmi',
                        'description' => $meta['description'],
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pigmi_customer_ledgers');
        Schema::dropIfExists('pigmi_collections');
        Schema::dropIfExists('pigmi_customer_accounts');
        Schema::dropIfExists('pigmi_agent_settings');
    }
};
