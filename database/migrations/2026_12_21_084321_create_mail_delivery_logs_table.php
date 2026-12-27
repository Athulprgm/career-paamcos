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
        Schema::create('mail_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mail_type', 64)->index();
            $table->string('trigger_type', 16)->default('AUTO')->index();
            $table->string('recipient_email', 191)->index();
            $table->string('recipient_name', 191)->nullable();
            $table->string('recipient_type', 32)->nullable();
            $table->json('cc_emails')->nullable();
            $table->string('subject', 255);
            $table->string('mailable_class', 191)->nullable();
            $table->nullableMorphs('related');
            $table->string('dedupe_key', 191)->nullable()->index();
            $table->string('status', 16)->default('SENT')->index();
            $table->text('error_message')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['mail_type', 'trigger_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mail_delivery_logs');
    }
};
