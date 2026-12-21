<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('agents')) {
            return;
        }

        DB::table('agents')
            ->whereNotNull('deleted_at')
            ->orderBy('id')
            ->chunkById(200, function ($trashedAgents): void {
                foreach ($trashedAgents as $row) {
                    $deletedCode = 'DEL#'.$row->id;
                    $emailPrefix = 'deleted_'.$row->id.'_';
                    $currentEmail = (string) ($row->email ?? '');
                    $archivedEmail = str_starts_with($currentEmail, $emailPrefix)
                        ? substr($currentEmail, 0, 255)
                        : substr($emailPrefix.$currentEmail, 0, 255);

                    if ($row->agent_id !== null || $row->member_code !== $deletedCode || $currentEmail !== $archivedEmail) {
                        DB::table('agents')
                            ->where('id', $row->id)
                            ->update([
                                'agent_id' => null,
                                'member_code' => $deletedCode,
                                'email' => $archivedEmail,
                            ]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Released codes/emails on previously soft-deleted agents cannot be restored automatically.
    }
};
