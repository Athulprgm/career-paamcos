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
        Schema::create('agent_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('type', 64);
            $table->string('title', 255);
            $table->text('body');
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('link_route', 255)->nullable();
            $table->string('web_link', 255)->nullable();
            $table->string('meta', 64)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'read_at', 'created_at'], 'agent_notif_agent_read_created_idx');
            $table->index(['agent_id', 'category', 'created_at'], 'agent_notif_agent_cat_created_idx');
            $table->index(['entity_type', 'entity_id'], 'agent_notif_entity_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_notifications');
    }
};
