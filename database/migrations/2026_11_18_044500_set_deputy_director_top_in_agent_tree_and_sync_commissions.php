<?php

use App\Models\Agent;
use App\Models\Deposit;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Ensure Super Admin Deputy Director agent exists
        $ddAgent = Agent::getDeputyDirectorAgent();

        if (! $ddAgent) {
            $superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first()
                ?? User::where('email', 'superadmin@multicred.com')->first();
            $ddAgent = $superAdmin?->ensureSuperAdminAgentProfile();
        }

        if (! $ddAgent) {
            return;
        }

        // 2. Set Deputy Director as top in agent tree for all root agents
        Agent::whereNull('parent_agent_id')
            ->where('id', '!=', $ddAgent->id)
            ->update(['parent_agent_id' => $ddAgent->id]);

        // 3. For any active deposits with existing agent commissions, ensure DD receives allotted override percentage
        $activeDeposits = Deposit::whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED])
            ->whereNotNull('agent_id')
            ->where('agent_id', '!=', $ddAgent->id)
            ->get();

        $commissionService = app(CommissionService::class);

        foreach ($activeDeposits as $deposit) {
            try {
                $commissionService->calculateAndCreateForDeposit($deposit);
            } catch (Throwable $e) {
                // Non-blocking for historical records
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep hierarchy intact
    }
};
