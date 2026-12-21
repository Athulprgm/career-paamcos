<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend pigmi_agent_settings with granular permissions
        if (Schema::hasTable('pigmi_agent_settings')) {
            Schema::table('pigmi_agent_settings', function (Blueprint $table): void {
                if (! Schema::hasColumn('pigmi_agent_settings', 'allow_cash')) {
                    $table->boolean('allow_cash')->default(true)->after('is_pigmi_only');
                }
                if (! Schema::hasColumn('pigmi_agent_settings', 'allow_upi')) {
                    $table->boolean('allow_upi')->default(true)->after('allow_cash');
                }
                if (! Schema::hasColumn('pigmi_agent_settings', 'allow_new_customer_registration')) {
                    $table->boolean('allow_new_customer_registration')->default(true)->after('allow_upi');
                }
                if (! Schema::hasColumn('pigmi_agent_settings', 'auto_assign_registered_customers')) {
                    $table->boolean('auto_assign_registered_customers')->default(true)->after('allow_new_customer_registration');
                }
                if (! Schema::hasColumn('pigmi_agent_settings', 'pigmi_daily_enabled')) {
                    $table->boolean('pigmi_daily_enabled')->default(true)->after('auto_assign_registered_customers');
                }
                if (! Schema::hasColumn('pigmi_agent_settings', 'allow_all_schemes')) {
                    $table->boolean('allow_all_schemes')->default(true)->after('pigmi_daily_enabled');
                }
            });
        }

        // 2. Per-agent deposit scheme permissions
        if (! Schema::hasTable('pigmi_agent_scheme_permissions')) {
            Schema::create('pigmi_agent_scheme_permissions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('deposit_scheme_id')->constrained('deposit_schemes')->cascadeOnDelete();
                $table->boolean('is_enabled')->default(true);
                $table->foreignId('configured_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['agent_id', 'deposit_scheme_id'], 'uq_pigmi_agent_scheme');
            });
        }

        // 3. Granular customer & deposit account assignments
        if (! Schema::hasTable('collection_customer_assignments')) {
            Schema::create('collection_customer_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('account_type', 20)->default('ALL_ACCOUNTS'); // ALL_ACCOUNTS, PIGMI, DEPOSIT
                $table->unsignedBigInteger('pigmi_customer_account_id')->nullable();
                $table->foreign('pigmi_customer_account_id', 'fk_cca_pigmi_acc')->references('id')->on('pigmi_customer_accounts')->cascadeOnDelete();
                $table->foreignId('deposit_id')->nullable()->constrained('deposits')->cascadeOnDelete();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at')->nullable();
                $table->foreignId('unassigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('unassigned_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'is_active'], 'idx_cca_agent_active');
                $table->index(['customer_id', 'is_active'], 'idx_cca_customer_active');
                $table->index(['deposit_id', 'is_active'], 'idx_cca_deposit_active');
            });
        }

        // 4. Immutable assignment history
        if (! Schema::hasTable('collection_assignment_histories')) {
            Schema::create('collection_assignment_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('account_type', 20)->default('CUSTOMER'); // CUSTOMER, PIGMI, DEPOSIT
                $table->unsignedBigInteger('pigmi_customer_account_id')->nullable();
                $table->foreign('pigmi_customer_account_id', 'fk_cah_pigmi_acc')->references('id')->on('pigmi_customer_accounts')->nullOnDelete();
                $table->foreignId('deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
                $table->foreignId('previous_agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->foreignId('new_agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->string('action', 30)->index(); // ASSIGNED, REASSIGNED, REMOVED, AUTO_ASSIGNED
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('reason')->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'created_at'], 'idx_cah_cust_created');
            });
        }

        // 5. Deposit scheme collection submissions (Pending/Verified/Rejected/Reversed)
        if (! Schema::hasTable('deposit_collection_submissions')) {
            Schema::create('deposit_collection_submissions', function (Blueprint $table): void {
                $table->id();
                $table->string('collection_number', 30)->unique();
                $table->string('receipt_number', 40)->nullable()->unique();
                $table->foreignId('deposit_id')->constrained('deposits')->restrictOnDelete();
                $table->foreignId('deposit_scheme_id')->constrained('deposit_schemes')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
                $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->decimal('amount', 15, 2);
                $table->date('collection_date')->index();
                $table->string('payment_method', 30)->default('UPI_QR'); // CASH, UPI_QR
                $table->string('utr_number', 100)->nullable()->index();
                $table->string('active_utr_key', 100)->nullable()->unique();
                $table->string('screenshot_path', 500)->nullable();
                $table->string('qr_upi_id', 150)->nullable();
                $table->string('qr_bank_name', 150)->nullable();
                $table->string('collection_mode', 30)->default('CURRENT'); // CURRENT, OVERDUE, ADVANCE, PARTIAL, MULTIPLE, ONE_TIME
                $table->unsignedInteger('installment_count')->default(1);
                $table->string('status', 20)->default('PENDING')->index(); // PENDING, VERIFIED, REJECTED, REVERSED
                $table->text('remarks')->nullable();
                $table->text('verification_remarks')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->text('reversal_reason')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable();
                $table->decimal('ledger_before_balance', 15, 2)->nullable();
                $table->decimal('ledger_after_balance', 15, 2)->nullable();
                $table->json('allocation_summary')->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['agent_id', 'collection_date', 'status'], 'idx_dcs_agent_date_status');
                $table->index(['deposit_id', 'status'], 'idx_dcs_deposit_status');
                $table->index(['branch_id', 'status'], 'idx_dcs_branch_status');
            });
        }

        // 6. Reversal support on pigmi_collections & pigmi_customer_ledgers
        if (Schema::hasTable('pigmi_collections')) {
            Schema::table('pigmi_collections', function (Blueprint $table): void {
                if (! Schema::hasColumn('pigmi_collections', 'reversed_by')) {
                    $table->foreignId('reversed_by')->nullable()->after('rejected_at')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('pigmi_collections', 'reversed_at')) {
                    $table->timestamp('reversed_at')->nullable()->after('reversed_by');
                }
                if (! Schema::hasColumn('pigmi_collections', 'reversal_reason')) {
                    $table->text('reversal_reason')->nullable()->after('reversed_at');
                }
            });
        }

        if (Schema::hasTable('pigmi_customer_ledgers')) {
            // Allow both CREDIT and REVERSAL entries for the same pigmi_collection_id
            $indexes = collect(DB::select('SHOW INDEX FROM pigmi_customer_ledgers'))->pluck('Key_name')->unique();
            if (! $indexes->contains('uq_pigmi_ledger_col_type')) {
                Schema::table('pigmi_customer_ledgers', function (Blueprint $table): void {
                    $table->unique(['pigmi_collection_id', 'entry_type'], 'uq_pigmi_ledger_col_type');
                });
            }
            if ($indexes->contains('pigmi_customer_ledgers_pigmi_collection_id_unique')) {
                Schema::table('pigmi_customer_ledgers', function (Blueprint $table): void {
                    $table->dropUnique('pigmi_customer_ledgers_pigmi_collection_id_unique');
                });
            }
        }

        // 7. Agent Cash Settlements
        if (! Schema::hasTable('agent_cash_settlements')) {
            Schema::create('agent_cash_settlements', function (Blueprint $table): void {
                $table->id();
                $table->string('settlement_number', 30)->unique();
                $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->date('settlement_date')->index();
                $table->date('period_from')->nullable();
                $table->date('period_to')->nullable();
                $table->decimal('cash_collected_amount', 15, 2)->default(0.00);
                $table->decimal('settled_amount', 15, 2)->default(0.00);
                $table->string('status', 20)->default('SETTLED')->index(); // PENDING, SETTLED
                $table->string('reference_number', 100)->nullable();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('settled_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['agent_id', 'settlement_date'], 'idx_acs_agent_date');
            });
        }

        // 8. Additional Pigmi/Collection settings
        if (Schema::hasTable('settings')) {
            $defaults = [
                'pigmi.auto_assign_registered_customers' => [
                    'value' => '1',
                    'type' => 'boolean',
                    'description' => 'Allow newly registered Pigmi customers to be auto-assigned to the registering agent when agent permission allows',
                ],
                'pigmi.auto_verify_cash' => [
                    'value' => '1',
                    'type' => 'boolean',
                    'description' => 'Automatically verify CASH collections submitted by authorized agents',
                ],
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

    public function down(): void
    {
        Schema::dropIfExists('agent_cash_settlements');
        Schema::dropIfExists('deposit_collection_submissions');
        Schema::dropIfExists('collection_assignment_histories');
        Schema::dropIfExists('collection_customer_assignments');
        Schema::dropIfExists('pigmi_agent_scheme_permissions');

        if (Schema::hasTable('pigmi_collections')) {
            Schema::table('pigmi_collections', function (Blueprint $table): void {
                if (Schema::hasColumn('pigmi_collections', 'reversed_by')) {
                    $table->dropConstrainedForeignId('reversed_by');
                }
                if (Schema::hasColumn('pigmi_collections', 'reversed_at')) {
                    $table->dropColumn('reversed_at');
                }
                if (Schema::hasColumn('pigmi_collections', 'reversal_reason')) {
                    $table->dropColumn('reversal_reason');
                }
            });
        }

        if (Schema::hasTable('pigmi_agent_settings')) {
            Schema::table('pigmi_agent_settings', function (Blueprint $table): void {
                $cols = [
                    'allow_cash',
                    'allow_upi',
                    'allow_new_customer_registration',
                    'auto_assign_registered_customers',
                    'pigmi_daily_enabled',
                    'allow_all_schemes',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('pigmi_agent_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
