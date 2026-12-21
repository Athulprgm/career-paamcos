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
        Schema::create('agent_profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 40)->unique();
            $table->foreignId('agent_id')->constrained('agents')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Requested profile adjustments
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('place')->nullable();
            $table->string('agent_code', 50)->nullable();
            $table->string('profile_image', 2048)->nullable();
            $table->string('email_action', 20)->nullable(); // e.g. 'update', 'delete'

            // Snapshot and audit details
            $table->json('requested_changes')->nullable();
            $table->text('reason')->nullable();
            $table->string('supporting_link', 1024)->nullable(); // Urgent verification link / document URL
            $table->boolean('is_urgent')->default(false);

            // Review status
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_remarks')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['agent_id', 'status']);
            $table->index(['is_urgent', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_profile_change_requests');
    }
};
