<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Services\CommissionService;
use App\Services\PrideVoucherService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class CommissionController extends Controller
{
    public function __construct(
        protected CommissionService $commissionService
    ) {}

    /**
     * Get branch restriction for current user.
     * Null means user is Super Admin (unrestricted).
     */
    protected function getRestrictedBranchId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return null;
        }
        if ($user && $user->isBranchAdmin()) {
            if (! $user->branch_id) {
                abort(403, 'Access denied: No branch assigned to your account.');
            }

            return $user->branch_id;
        }
        if ($user && $user->isAgent()) {
            return $user->agentProfile?->branch_id ?? $user->branch_id;
        }

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id) : null;
    }

    /**
     * Get agent restriction for current user (null for non-agent, -1 when agent has no linked profile).
     */
    protected function getRestrictedAgentId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isAgent() && ! $user->isAdmin() && ! $user->isSuperAdmin()) {
            return $user->agentProfile?->id ?? -1;
        }

        return null;
    }

    /**
     * Authorize commission view access based on branch and agent scope.
     */
    protected function authorizeCommissionAccess(Commission $commission): void
    {
        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! ($user->hasPermission('view-commissions') || $user->hasPermission('approve-commissions'))) {
            abort(403, 'Access denied: View commissions privileges required.');
        }

        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        // Cross-branch access is strictly forbidden
        if ($restrictedBranchId !== null && (int) $commission->branch_id !== (int) $restrictedBranchId) {
            abort(403, 'Unauthorized access: Cross-branch commission access is strictly prohibited.');
        }

        // Agent restriction: agents can only view their own commissions
        if ($restrictedAgentId !== null && (int) $commission->agent_id !== (int) $restrictedAgentId) {
            abort(403, 'Unauthorized access: You are only permitted to view your own commission records.');
        }
    }

    /**
     * Commission Dashboard Overview showing real database metrics and filtered data.
     */
    public function overview(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! ($user->hasPermission('view-commissions') || $user->hasPermission('approve-commissions'))) {
            abort(403, 'Access denied: View commissions privileges required.');
        }

        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $query = Commission::query();

        // Branch scope
        if ($restrictedBranchId !== null) {
            $query->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        // Agent scope
        if ($restrictedAgentId !== null) {
            $query->where('agent_id', $restrictedAgentId);
        } elseif ($request->filled('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        // Scheme filter
        if ($request->filled('scheme_id')) {
            $query->byScheme($request->scheme_id);
        }

        // Period filter
        if ($request->filled('period')) {
            $query->byPeriod($request->period);
        }

        // Allocation type filter (direct / override / gap)
        if ($request->filled('allocation_type')) {
            $query->byAllocationType($request->allocation_type);
        }

        if ($request->filled('commission_type')) {
            $query->byCommissionType($request->commission_type);
        }

        // Real Database Values
        $pendingQuery = (clone $query)->where('status', Commission::STATUS_PENDING);
        $pendingCount = (clone $pendingQuery)->count();
        $pendingAmount = (float) (clone $pendingQuery)->sum('commission_amount');

        $approvedQuery = (clone $query)->where('status', Commission::STATUS_APPROVED);
        $approvedCount = (clone $approvedQuery)->count();
        $approvedAmount = (float) (clone $approvedQuery)->sum('commission_amount');

        $payableQuery = (clone $query)->where('status', Commission::STATUS_PAYABLE);
        $payableCount = (clone $payableQuery)->count();
        $payableAmount = (float) (clone $payableQuery)->sum('commission_amount');

        $paidQuery = (clone $query)->where('status', Commission::STATUS_PAID);
        $paidCount = (clone $paidQuery)->count();
        $paidAmount = (float) (clone $paidQuery)->sum('commission_amount');

        $currentPeriod = now()->format('Y-m');
        $currentPeriodQuery = (clone $query)
            ->where('period', $currentPeriod)
            ->where('status', '!=', Commission::STATUS_REJECTED);
        $currentPeriodAmount = (float) (clone $currentPeriodQuery)->sum('commission_amount');
        $currentPeriodCount = (clone $currentPeriodQuery)->count();

        $totalCommissionAmount = (float) (clone $query)->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');

        $nonRejectedQuery = (clone $query)->where('status', '!=', Commission::STATUS_REJECTED);
        $directCommissionAmount = (float) (clone $nonRejectedQuery)->directOnly()->sum('commission_amount');
        $directCommissionCount = (int) (clone $nonRejectedQuery)->directOnly()->count();
        $overrideCommissionAmount = (float) (clone $nonRejectedQuery)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->sum('commission_amount');
        $overrideCommissionCount = (int) (clone $nonRejectedQuery)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->count();
        $gapCommissionAmount = (float) (clone $nonRejectedQuery)->gapOnly()->sum('commission_amount');
        $gapCommissionCount = (int) (clone $nonRejectedQuery)->gapOnly()->count();

        // Recent Commissions
        $recentCommissions = (clone $query)->with([
            'agent' => fn ($q) => $q->withTrashed()->with('rank'),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'rankAllocations.originalRank',
            'customer',
            'lead',
            'deposit',
            'collection',
            'rule',
        ])
            ->latest()
            ->limit(10)
            ->get();

        // Branches, Agents, Schemes for filter
        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $agentQuery = Agent::normalAgents()->active()->orderBy('name');
        if ($restrictedBranchId !== null) {
            $agentQuery->where('branch_id', $restrictedBranchId);
        }
        $agents = $agentQuery->get();

        $schemes = DepositScheme::orderBy('name')->get();

        // Distinct periods from database
        $periods = Commission::select('period')->distinct()->orderBy('period', 'desc')->pluck('period');

        return view('admin.commissions.overview', compact(
            'pendingCount',
            'pendingAmount',
            'approvedCount',
            'approvedAmount',
            'payableCount',
            'payableAmount',
            'paidCount',
            'paidAmount',
            'currentPeriod',
            'currentPeriodAmount',
            'currentPeriodCount',
            'totalCommissionAmount',
            'directCommissionAmount',
            'directCommissionCount',
            'overrideCommissionAmount',
            'overrideCommissionCount',
            'gapCommissionAmount',
            'gapCommissionCount',
            'recentCommissions',
            'branches',
            'agents',
            'schemes',
            'periods',
            'restrictedBranchId',
            'restrictedAgentId'
        ));
    }

    /**
     * All Commissions list.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! ($user->hasPermission('view-commissions') || $user->hasPermission('approve-commissions'))) {
            abort(403, 'Access denied: View commissions privileges required.');
        }

        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $query = Commission::with([
            'agent' => fn ($q) => $q->withTrashed()->with(['careerLevel', 'rank']),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'rankAllocations.originalRank',
            'lead',
            'branch',
            'customer',
            'deposit.scheme',
            'deposit.lead',
            'deposit.agent' => fn ($q) => $q->withTrashed()->with(['careerLevel', 'rank']),
            'deposit.customer',
            'deposit.branch',
            'collection',
            'rule',
        ]);

        if ($restrictedBranchId !== null) {
            $query->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($restrictedAgentId !== null) {
            $query->where('agent_id', $restrictedAgentId);
        } elseif ($request->filled('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        if ($request->filled('status')) {
            $query->byStatus($request->status);
        }

        if ($request->filled('period')) {
            $query->byPeriod($request->period);
        }

        if ($request->filled('scheme_id')) {
            $query->byScheme($request->scheme_id);
        }

        if ($request->filled('commission_type')) {
            $query->byCommissionType($request->commission_type);
        }

        if ($request->filled('allocation_type')) {
            $query->byAllocationType($request->allocation_type);
        }

        if ($request->filled('is_gap')) {
            $request->boolean('is_gap') ? $query->gapOnly() : $query->nonGapOnly();
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $totalMatchingCommissions = (clone $query)->count();
        $depositPaginator = (clone $query)
            ->selectRaw('COALESCE(deposit_id, 0) as group_deposit_id, MAX(id) as latest_comm_id')
            ->groupByRaw('COALESCE(deposit_id, 0)')
            ->orderByDesc('latest_comm_id')
            ->paginate(10)
            ->withQueryString();

        $pageGroupIds = $depositPaginator->pluck('group_deposit_id')->map(fn ($id) => (int) $id)->all();
        $pageCommissionItems = $pageGroupIds !== []
            ? (clone $query)
                ->where(function ($q) use ($pageGroupIds) {
                    $nonZeroIds = array_values(array_filter($pageGroupIds, fn (int $id) => $id > 0));
                    if ($nonZeroIds !== []) {
                        $q->whereIn('deposit_id', $nonZeroIds);
                    }
                    if (in_array(0, $pageGroupIds, true)) {
                        $q->orWhereNull('deposit_id');
                    }
                })
                ->orderByRaw('COALESCE(deposit_id, 0) DESC, payout_year ASC, period ASC, is_override ASC, id ASC')
                ->get()
            : collect();

        $commissions = new LengthAwarePaginator(
            $pageCommissionItems,
            $totalMatchingCommissions,
            max(1, $totalMatchingCommissions),
            1,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $depositIds = $commissions->pluck('deposit_id')->filter()->unique()->values();
        $depositTotalsMap = collect();
        if ($depositIds->isNotEmpty()) {
            $depositTotalsQuery = Commission::whereIn('deposit_id', $depositIds)
                ->where('status', '!=', Commission::STATUS_REJECTED);

            if ($restrictedBranchId !== null) {
                $depositTotalsQuery->whereHas('agent', function ($q) use ($restrictedBranchId): void {
                    $q->withTrashed()->where('branch_id', $restrictedBranchId);
                });
            }
            if ($restrictedAgentId !== null) {
                $depositTotalsQuery->where('agent_id', $restrictedAgentId);
            }

            $depositTotalsMap = $depositTotalsQuery
                ->selectRaw('deposit_id, COUNT(*) as valid_count, SUM(COALESCE(commission_amount, 0)) as valid_sum')
                ->groupBy('deposit_id')
                ->get()
                ->keyBy('deposit_id');
        }

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $agentQuery = Agent::normalAgents()->active()->orderBy('name');
        if ($restrictedBranchId !== null) {
            $agentQuery->where('branch_id', $restrictedBranchId);
        }
        $agents = $agentQuery->get();

        $schemes = DepositScheme::orderBy('name')->get();
        $periods = Commission::select('period')->distinct()->orderBy('period', 'desc')->pluck('period');

        // Calculate KPI Metrics and Status Counts scoped by active non-status filters
        $nonTypeStatsBase = Commission::query();
        if ($restrictedBranchId !== null) {
            $nonTypeStatsBase->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            $nonTypeStatsBase->where('branch_id', $request->branch_id);
        }
        if ($restrictedAgentId !== null) {
            $nonTypeStatsBase->where('agent_id', $restrictedAgentId);
        } elseif ($request->filled('agent_id')) {
            $nonTypeStatsBase->where('agent_id', $request->agent_id);
        }
        if ($request->filled('period')) {
            $nonTypeStatsBase->byPeriod($request->period);
        }
        if ($request->filled('scheme_id')) {
            $nonTypeStatsBase->byScheme($request->scheme_id);
        }
        if ($request->filled('search')) {
            $nonTypeStatsBase->search($request->search);
        }

        $statsBase = (clone $nonTypeStatsBase);
        if ($request->filled('commission_type')) {
            $statsBase->byCommissionType($request->commission_type);
        }
        if ($request->filled('allocation_type')) {
            $statsBase->byAllocationType($request->allocation_type);
        }
        if ($request->filled('is_gap')) {
            $request->boolean('is_gap') ? $statsBase->gapOnly() : $statsBase->nonGapOnly();
        }

        $statusRows = (clone $statsBase)
            ->selectRaw('status, COUNT(*) as cnt, SUM(COALESCE(commission_amount, 0)) as total_sum')
            ->groupBy('status')
            ->get();

        $statusCounts = $statusRows->pluck('cnt', 'status')->map(fn ($v) => (int) $v)->toArray();
        $statusAmounts = $statusRows->pluck('total_sum', 'status')->map(fn ($v) => (float) $v)->toArray();

        $spotAmount = (float) (clone $nonTypeStatsBase)->spot()->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');
        $regularAmount = (float) (clone $nonTypeStatsBase)->regular()->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');
        $spotCount = (int) (clone $nonTypeStatsBase)->spot()->where('status', '!=', Commission::STATUS_REJECTED)->count();
        $regularCount = (int) (clone $nonTypeStatsBase)->regular()->where('status', '!=', Commission::STATUS_REJECTED)->count();

        $directAmount = (float) (clone $nonTypeStatsBase)->directOnly()->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');
        $directCount = (int) (clone $nonTypeStatsBase)->directOnly()->where('status', '!=', Commission::STATUS_REJECTED)->count();
        $overrideAmount = (float) (clone $nonTypeStatsBase)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');
        $overrideCount = (int) (clone $nonTypeStatsBase)->byAllocationType(Commission::ALLOCATION_OVERRIDE)->where('status', '!=', Commission::STATUS_REJECTED)->count();
        $gapAmount = (float) (clone $nonTypeStatsBase)->gapOnly()->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount');
        $gapCount = (int) (clone $nonTypeStatsBase)->gapOnly()->where('status', '!=', Commission::STATUS_REJECTED)->count();

        $kpis = [
            'total_count' => array_sum($statusCounts),
            'total_amount' => (float) (clone $statsBase)->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount'),
            'pending_count' => (int) ($statusCounts[Commission::STATUS_PENDING] ?? 0),
            'pending_amount' => (float) ($statusAmounts[Commission::STATUS_PENDING] ?? 0),
            'approved_count' => (int) ($statusCounts[Commission::STATUS_APPROVED] ?? 0),
            'approved_amount' => (float) ($statusAmounts[Commission::STATUS_APPROVED] ?? 0),
            'payable_count' => (int) ($statusCounts[Commission::STATUS_PAYABLE] ?? 0),
            'payable_amount' => (float) ($statusAmounts[Commission::STATUS_PAYABLE] ?? 0),
            'paid_count' => (int) ($statusCounts[Commission::STATUS_PAID] ?? 0),
            'paid_amount' => (float) ($statusAmounts[Commission::STATUS_PAID] ?? 0),
            'rejected_count' => (int) ($statusCounts[Commission::STATUS_REJECTED] ?? 0),
            'rejected_amount' => (float) ($statusAmounts[Commission::STATUS_REJECTED] ?? 0),
            'spot_amount' => $spotAmount,
            'regular_amount' => $regularAmount,
            'spot_count' => $spotCount,
            'regular_count' => $regularCount,
            'direct_amount' => $directAmount,
            'direct_count' => $directCount,
            'override_amount' => $overrideAmount,
            'override_count' => $overrideCount,
            'gap_amount' => $gapAmount,
            'gap_count' => $gapCount,
        ];

        return view('admin.commissions.index', compact(
            'commissions',
            'branches',
            'agents',
            'schemes',
            'periods',
            'restrictedBranchId',
            'restrictedAgentId',
            'kpis',
            'statusCounts',
            'depositTotalsMap',
            'depositPaginator'
        ));
    }

    /**
     * Pending commissions view.
     */
    public function pending(Request $request)
    {
        $request->merge(['status' => Commission::STATUS_PENDING]);

        return $this->filteredListView($request, Commission::STATUS_PENDING, 'Pending Commissions');
    }

    /**
     * Approved commissions view.
     */
    public function approved(Request $request)
    {
        $request->merge(['status' => Commission::STATUS_APPROVED]);

        return $this->filteredListView($request, Commission::STATUS_APPROVED, 'Approved Commissions');
    }

    /**
     * Payable commissions view.
     */
    public function payable(Request $request)
    {
        $request->merge(['status' => Commission::STATUS_PAYABLE]);

        return $this->filteredListView($request, Commission::STATUS_PAYABLE, 'Payable Commissions');
    }

    /**
     * Paid commissions view.
     */
    public function paid(Request $request)
    {
        $request->merge(['status' => Commission::STATUS_PAID]);

        return $this->filteredListView($request, Commission::STATUS_PAID, 'Paid Commissions');
    }

    /**
     * Commission History view.
     */
    public function history(Request $request)
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $query = Commission::with([
            'agent' => fn ($q) => $q->withTrashed()->with('rank'),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'rankAllocations.originalRank',
            'lead',
            'branch',
            'customer',
            'deposit',
            'collection',
            'rule',
            'payer',
            'approver',
        ]);

        if ($restrictedBranchId !== null) {
            $query->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($restrictedAgentId !== null) {
            $query->where('agent_id', $restrictedAgentId);
        } elseif ($request->filled('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        if ($request->filled('status')) {
            $query->byStatus($request->status);
        }

        if ($request->filled('period')) {
            $query->byPeriod($request->period);
        }

        if ($request->filled('commission_type')) {
            $query->byCommissionType($request->commission_type);
        }

        if ($request->filled('allocation_type')) {
            $query->byAllocationType($request->allocation_type);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $commissions = $query->latest('updated_at')->paginate(20)->withQueryString();

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $agentQuery = Agent::normalAgents()->active()->orderBy('name');
        if ($restrictedBranchId !== null) {
            $agentQuery->where('branch_id', $restrictedBranchId);
        }
        $agents = $agentQuery->get();

        $periods = Commission::select('period')->distinct()->orderBy('period', 'desc')->pluck('period');

        return view('admin.commissions.history', compact(
            'commissions',
            'branches',
            'agents',
            'periods',
            'restrictedBranchId',
            'restrictedAgentId'
        ));
    }

    /**
     * Helper for status-filtered list views.
     */
    protected function filteredListView(Request $request, string $status, string $pageTitle)
    {
        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! ($user->hasPermission('view-commissions') || $user->hasPermission('approve-commissions'))) {
            abort(403, 'Access denied: View commissions privileges required.');
        }

        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $query = Commission::with([
            'agent' => fn ($q) => $q->withTrashed()->with(['careerLevel', 'rank']),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'rankAllocations.originalRank',
            'lead',
            'branch',
            'customer',
            'deposit.scheme',
            'deposit.lead',
            'deposit.agent' => fn ($q) => $q->withTrashed()->with(['careerLevel', 'rank']),
            'deposit.customer',
            'deposit.branch',
            'collection',
            'rule',
        ])->where('status', $status);

        if ($restrictedBranchId !== null) {
            $query->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($restrictedAgentId !== null) {
            $query->where('agent_id', $restrictedAgentId);
        } elseif ($request->filled('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        if ($request->filled('period')) {
            $query->byPeriod($request->period);
        }

        if ($request->filled('commission_type')) {
            $query->byCommissionType($request->commission_type);
        }

        if ($request->filled('allocation_type')) {
            $query->byAllocationType($request->allocation_type);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $commissions = $query->orderByRaw('COALESCE(deposit_id, 0) DESC, payout_year ASC, period ASC, is_gap ASC, is_override ASC, id ASC')
            ->paginate(30)
            ->withQueryString();

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $agentQuery = Agent::normalAgents()->active()->orderBy('name');
        if ($restrictedBranchId !== null) {
            $agentQuery->where('branch_id', $restrictedBranchId);
        }
        $agents = $agentQuery->get();

        $periods = Commission::select('period')->distinct()->orderBy('period', 'desc')->pluck('period');

        return view('admin.commissions.status-list', compact(
            'commissions',
            'branches',
            'agents',
            'periods',
            'status',
            'pageTitle',
            'restrictedBranchId',
            'restrictedAgentId'
        ));
    }

    /**
     * Show commission details.
     */
    public function show(Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $commission->load([
            'agent' => fn ($q) => $q->withTrashed()->with(['rank', 'branch']),
            'sourceAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'originalRank',
            'lead',
            'branch',
            'customer',
            'deposit.scheme',
            'deposit.lead',
            'collection',
            'rule',
            'rankAllocations.originalRank',
            'rankAllocations.recipientAgent' => fn ($q) => $q->withTrashed()->with('rank'),
            'creator',
            'approver',
            'payer',
            'rejecter',
            'auditLogs.user',
        ]);

        $transactionBreakdown = $this->commissionService->getTransactionBreakdown($commission);

        // Enforce branch and agent isolation on transaction distribution breakdown
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        if ($restrictedBranchId !== null || $restrictedAgentId !== null) {
            $scopedComms = $transactionBreakdown['commissions'];
            if ($restrictedBranchId !== null) {
                $scopedComms = $scopedComms
                    ->filter(function (Commission $c) use ($restrictedBranchId): bool {
                        $agentBranchId = $c->agent !== null ? $c->agent->branch_id : $c->branch_id;

                        return $agentBranchId !== null && (int) $agentBranchId === (int) $restrictedBranchId;
                    })
                    ->values();
            }
            if ($restrictedAgentId !== null) {
                $scopedComms = $scopedComms
                    ->filter(fn (Commission $c): bool => (int) $c->agent_id === (int) $restrictedAgentId)
                    ->values();
            }

            $allowedCommIds = $scopedComms->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $scopedAllocs = $transactionBreakdown['rank_allocations']
                ->filter(function ($alloc) use ($restrictedBranchId, $restrictedAgentId, $allowedCommIds): bool {
                    if ($restrictedBranchId !== null && ! in_array((int) $alloc->commission_ledger_id, $allowedCommIds, true)) {
                        return false;
                    }
                    if ($restrictedAgentId !== null && (int) $alloc->recipient_agent_id !== (int) $restrictedAgentId) {
                        return false;
                    }

                    return true;
                })
                ->values();

            $activeScoped = $scopedComms->reject(fn (Commission $c): bool => $c->isRejected());
            $directSum = '0.00';
            $overrideSum = '0.00';
            $gapSum = '0.00';

            foreach ($activeScoped as $row) {
                $amt = number_format((float) $row->calculated_amount, 2, '.', '');
                if ($row->isGap()) {
                    $gapParts = $row->getGapComponentSummary();
                    if ($gapParts['has_own']) {
                        $gapSum = $this->commissionService->decimalAdd($gapSum, number_format($gapParts['gap_amount'], 2, '.', ''), 2);
                        $overrideSum = $this->commissionService->decimalAdd($overrideSum, number_format($gapParts['own_amount'], 2, '.', ''), 2);
                    } else {
                        $gapSum = $this->commissionService->decimalAdd($gapSum, $amt, 2);
                    }
                } elseif ($row->isOccupiedOverride()) {
                    $overrideSum = $this->commissionService->decimalAdd($overrideSum, $amt, 2);
                } else {
                    $directSum = $this->commissionService->decimalAdd($directSum, $amt, 2);
                }
            }
            $grandSum = $this->commissionService->decimalAdd($this->commissionService->decimalAdd($directSum, $overrideSum, 2), $gapSum, 2);

            $transactionBreakdown = [
                'commissions' => $scopedComms,
                'rank_allocations' => $scopedAllocs,
                'direct_total' => (float) $directSum,
                'override_total' => (float) $overrideSum,
                'gap_total' => (float) $gapSum,
                'grand_total' => (float) $grandSum,
            ];
        }

        $mailLogs = MailDeliveryLog::with('sentBy:id,name')
            ->where('related_type', Commission::class)
            ->where('related_id', $commission->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.commissions.show', compact('commission', 'transactionBreakdown', 'mailLogs'));
    }

    /**
     * Approve commission: PENDING -> APPROVED.
     */
    public function approve(Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! $user->hasPermission('approve-commissions')) {
            abort(403, 'Access denied: Approve commissions privileges required.');
        }

        try {
            $this->commissionService->approve($commission, auth()->user());

            return redirect()->back()->with('success', "Commission [{$commission->commission_number}] has been APPROVED successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Reject commission: PENDING -> REJECTED.
     */
    public function reject(Request $request, Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! $user->hasPermission('approve-commissions')) {
            abort(403, 'Access denied: Approve commissions privileges required.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->commissionService->reject($commission, $validated['rejection_reason'], auth()->user());

            return redirect()->back()->with('success', "Commission [{$commission->commission_number}] has been REJECTED.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Mark commission payable: APPROVED -> PAYABLE.
     */
    public function markPayable(Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! $user->hasPermission('approve-commissions')) {
            abort(403, 'Access denied: Approve commissions privileges required.');
        }

        try {
            $this->commissionService->markPayable($commission, auth()->user());

            return redirect()->back()->with('success', "Commission [{$commission->commission_number}] is now marked as PAYABLE.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Show payout / payment form.
     */
    public function showPaymentForm(Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! $user->hasPermission('approve-commissions')) {
            abort(403, 'Access denied: Commission payment privileges required.');
        }

        // Agents cannot pay commissions!
        if (auth()->user()->isAgent() && ! auth()->user()->isAdmin()) {
            abort(403, 'Unauthorized: Agents cannot process commission payments.');
        }

        if (! $commission->canBePaid()) {
            return redirect()->route('admin.commissions.show', $commission)
                ->with('error', "Only commissions in PAYABLE status can be paid. Current status: {$commission->status}.");
        }

        if ($dueFrom = $commission->dueFrom()) {
            return redirect()->route('admin.commissions.show', $commission)
                ->with('error', "This commission is not due until {$dueFrom->format('d M Y')}.");
        }

        $commission->load([
            'agent' => fn ($q) => $q->withTrashed(),
            'branch',
        ]);

        $outstanding = CommissionClawback::outstandingTotalForAgent((int) $commission->agent_id);
        $gross = number_format($commission->calculated_amount, 2, '.', '');
        $clawbackDeduction = bccomp($outstanding, $gross, 2) > 0 ? $gross : $outstanding;
        $netPayable = bcsub($gross, $clawbackDeduction, 2);

        return view('admin.commissions.pay', compact('commission', 'outstanding', 'clawbackDeduction', 'netPayable'));
    }

    /**
     * Process commission payment: PAYABLE -> PAID.
     */
    public function processPayment(Request $request, Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $user = auth()->user();
        if ($user && $user->isStaff() && ! $user->isAdmin() && ! $user->hasPermission('approve-commissions')) {
            abort(403, 'Access denied: Commission payment privileges required.');
        }

        $validated = $request->validate([
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:50'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'expected_clawback_deduction' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $paid = $this->commissionService->pay($commission, $validated, auth()->user());

            $deductionNote = (float) $paid->clawback_deducted_amount > 0
                ? ' ₹'.number_format((float) $paid->clawback_deducted_amount, 2).' was withheld to recover earlier clawbacks.'
                : '';

            return redirect()->route('admin.commissions.show', $commission)
                ->with('success', 'Payment of ₹'.number_format($paid->net_payable_amount, 2)." recorded successfully for commission [{$paid->commission_number}].{$deductionNote}");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * On-demand calculation/generation of commission for an eligible collection.
     */
    public function generateForCollection(Request $request, DepositCollection $collection)
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        if ($restrictedBranchId !== null && (int) $collection->branch_id !== (int) $restrictedBranchId) {
            abort(403, 'Unauthorized cross-branch action.');
        }

        try {
            $commission = $this->commissionService->generateForCollection($collection, null, auth()->user());

            return redirect()->route('admin.commissions.show', $commission)
                ->with('success', "Commission [{$commission->commission_number}] generated successfully for collection [{$collection->collection_number}].");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Printable Authorized Pride Voucher for Commission Disbursement.
     */
    public function voucher(Commission $commission)
    {
        $this->authorizeCommissionAccess($commission);

        $voucher = app(PrideVoucherService::class)->forCommission($commission);

        return view('admin.vouchers.pride-voucher', compact('voucher'));
    }
}
