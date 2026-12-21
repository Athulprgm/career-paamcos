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
        if (Schema::hasTable('commission_rank_allocations')) {
            return;
        }

        Schema::create('commission_rank_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_ledger_id')->constrained('commission_ledgers')->cascadeOnDelete();
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('allocation_slot', 120);
            $table->foreignId('deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('deposit_collection_id')->nullable()->constrained('deposit_collections')->nullOnDelete();
            $table->foreignId('collection_payment_id')->nullable()->constrained('collection_payments')->nullOnDelete();
            $table->foreignId('originating_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('recipient_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('original_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
            $table->unsignedTinyInteger('original_rank_level');
            $table->string('original_rank_name', 100);
            $table->foreignId('recipient_rank_id')->nullable()->constrained('ranks')->nullOnDelete();
            $table->unsignedTinyInteger('recipient_rank_level');
            $table->string('recipient_rank_name', 100);
            $table->boolean('is_gap')->default(false);
            $table->string('commission_type', 20)->default('regular');
            $table->unsignedTinyInteger('payout_year')->default(1);
            $table->string('period', 20)->nullable();
            $table->decimal('base_amount', 15, 2)->default(0.00);
            $table->decimal('rate', 8, 3)->default(0.000);
            $table->decimal('allocated_amount', 15, 2)->default(0.00);
            $table->text('allocation_reason')->nullable();
            $table->string('status', 20)->default('ACTIVE');
            // Non-null only while status = ACTIVE, guaranteeing each eligible rank in a slot is allocated at most once.
            $table->string('active_unique_key', 191)->nullable()->unique('uk_cra_active_slot_rank');
            $table->timestamps();

            $table->index(['deposit_id', 'status'], 'idx_cra_deposit_status');
            $table->index(['lead_id', 'status'], 'idx_cra_lead_status');
            $table->index(['recipient_agent_id', 'is_gap'], 'idx_cra_recipient_gap');
            $table->index(['allocation_slot', 'status'], 'idx_cra_slot_status');
            $table->index(['source_type', 'source_id'], 'idx_cra_source');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commission_rank_allocations');
    }
};
