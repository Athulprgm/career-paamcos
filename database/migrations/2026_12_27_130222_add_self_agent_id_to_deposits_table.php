<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mark deposits that an agent holds in their own name.
     */
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table): void {
            $table->foreignId('self_agent_id')->nullable()->after('agent_id')->constrained('agents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('self_agent_id');
        });
    }
};
