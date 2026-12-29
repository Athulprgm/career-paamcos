<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Commission;
use App\Models\Lead;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\CareerPerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected CareerPerformanceService $careerService
    ) {}

    public function index(Request $request)
    {
        $user = auth()->user();
        $agent = $user->agentProfile;

        if (! $agent) {
            abort(403, 'No agent profile linked to this account.');
        }

        $agentId = (int) $agent->id;
        $branchId = (int) ($agent->branch_id ?? $user->branch_id);
        $today = Carbon::today()->toDateString();
        $startOfMonth = Carbon::today()->startOfMonth();

        // 1. Leads Metrics
        $myLeadsCount = Lead::where('agent_id', $agentId)->count();
        $newLeadsCount = Lead::where('agent_id', $agentId)->where('status', Lead::STATUS_NEW)->count();
        $convertedLeadsCount = Lead::where('agent_id', $agentId)->where('status', Lead::STATUS_CONVERTED)->count();

        // 2. Recent Leads (latest 5 added by this agent)
        $recentLeads = Lead::where('agent_id', $agentId)
            ->with(['branch', 'interestedScheme', 'convertedCustomer', 'deposits'])
            ->latest()
            ->limit(5)
            ->get();

        // 3. Commission Metrics (Spot vs Regular & Paid vs Pending)
        $pendingCommissions = Commission::where('agent_id', $agentId)
            ->where('status', Commission::STATUS_PENDING);
        $pendingCommissionCount = (clone $pendingCommissions)->count();
        $pendingCommissionAmount = (float) (clone $pendingCommissions)->sum('commission_amount');

        $approvedCommissions = Commission::where('agent_id', $agentId)
            ->whereIn('status', [Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE, Commission::STATUS_PAID]);
        $approvedCommissionCount = (clone $approvedCommissions)->count();
        $totalEarnedCommission = (float) (clone $approvedCommissions)->sum('commission_amount');

        $approvedOnlyCommissionAmount = (float) Commission::where('agent_id', $agentId)
            ->where('status', Commission::STATUS_APPROVED)
            ->sum('commission_amount');

        $nonRejectedCommQuery = Commission::where('agent_id', $agentId)
            ->where('status', '!=', Commission::STATUS_REJECTED);
        $directCommissionAmount = (float) (clone $nonRejectedCommQuery)->directOnly()->sum('commission_amount');
        $directCommissionCount = (int) (clone $nonRejectedCommQuery)->directOnly()->count();
        $overrideCommissionAmount = (float) (clone $nonRejectedCommQuery)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->sum('commission_amount');
        $overrideCommissionCount = (int) (clone $nonRejectedCommQuery)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->count();
        $gapCommissionAmount = (float) (clone $nonRejectedCommQuery)->gapOnly()->sum('commission_amount');
        $gapCommissionCount = (int) (clone $nonRejectedCommQuery)->gapOnly()->count();
        $totalCommissionEarnings = (float) (clone $nonRejectedCommQuery)->sum('commission_amount');

        $spotCommissions = Commission::where('agent_id', $agentId)->spot();
        $spotPaidAmount = (float) (clone $spotCommissions)->where('status', Commission::STATUS_PAID)->sum('commission_amount');
        $spotPendingAmount = (float) (clone $spotCommissions)->where('status', Commission::STATUS_PENDING)->sum('commission_amount');
        $spotPaidCount = (int) (clone $spotCommissions)->where('status', Commission::STATUS_PAID)->count();
        $spotPendingCount = (int) (clone $spotCommissions)->where('status', Commission::STATUS_PENDING)->count();

        $regularCommissions = Commission::where('agent_id', $agentId)->regular();
        $regularPaidAmount = (float) (clone $regularCommissions)->where('status', Commission::STATUS_PAID)->sum('commission_amount');
        $regularPendingAmount = (float) (clone $regularCommissions)->where('status', Commission::STATUS_PENDING)->sum('commission_amount');
        $regularPaidCount = (int) (clone $regularCommissions)->where('status', Commission::STATUS_PAID)->count();
        $regularPendingCount = (int) (clone $regularCommissions)->where('status', Commission::STATUS_PENDING)->count();

        // 4. Recent Commissions with Deposit & Lead info and optional filters
        $recentCommissionsQuery = Commission::where('agent_id', $agentId)
            ->with(['deposit.lead', 'deposit.scheme', 'lead', 'sourceAgent.rank', 'originalRank', 'rankAllocations.originalRank', 'rule', 'customer']);

        if ($request->filled('commission_type')) {
            $recentCommissionsQuery->byCommissionType($request->commission_type);
        }

        if ($request->filled('allocation_type')) {
            $recentCommissionsQuery->byAllocationType($request->allocation_type);
        }

        $recentCommissions = $recentCommissionsQuery
            ->orderByDesc('deposit_id')
            ->orderBy('payout_year')
            ->orderBy('period')
            ->orderBy('is_gap')
            ->orderBy('id')
            ->limit(24)
            ->get();

        // 5. Current Career Level
        $currentPeriod = now()->format('Y-m');
        $performance = $this->careerService->calculateAgentPerformance($agent, $currentPeriod);
        $eligibility = $this->careerService->checkEligibility($agent, null, $currentPeriod);
        $currentLevelName = $agent->rank?->name ?? $agent->careerLevel?->name ?? 'Standard Agent';

        // 6. Leads requiring follow-up
        $pendingLeads = Lead::where('agent_id', $agentId)
            ->whereIn('status', [Lead::STATUS_NEW, Lead::STATUS_CONTACTED, Lead::STATUS_INTERESTED])
            ->orderBy('follow_up_date')
            ->limit(5)
            ->get();

        $myDownlinesCount = Agent::where('parent_agent_id', $agentId)->count();

        $shareAccount = ShareAccount::where('agent_id', $agentId)->first();
        $pendingSharesCount = ShareTransaction::where('agent_id', $agentId)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->count();

        return view('agent.dashboard', compact(
            'agent',
            'myLeadsCount',
            'newLeadsCount',
            'convertedLeadsCount',
            'recentLeads',
            'pendingCommissionCount',
            'pendingCommissionAmount',
            'approvedCommissionCount',
            'approvedOnlyCommissionAmount',
            'totalEarnedCommission',
            'directCommissionAmount',
            'directCommissionCount',
            'overrideCommissionAmount',
            'overrideCommissionCount',
            'gapCommissionAmount',
            'gapCommissionCount',
            'totalCommissionEarnings',
            'spotPaidAmount',
            'spotPendingAmount',
            'spotPaidCount',
            'spotPendingCount',
            'regularPaidAmount',
            'regularPendingAmount',
            'regularPaidCount',
            'regularPendingCount',
            'recentCommissions',
            'currentLevelName',
            'performance',
            'eligibility',
            'pendingLeads',
            'myDownlinesCount',
            'shareAccount',
            'pendingSharesCount'
        ));
    }
}
