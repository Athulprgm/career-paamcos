<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Commission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommissionController extends BaseAgentApiController
{
    /**
     * Commission monthly summary overview (counts & totals per status).
     */
    public function overview(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $period = $request->input('period', now()->format('Y-m'));

        $query = Commission::where('agent_id', $agent->id);
        if ($period) {
            $query->where('period', $period);
        }

        $all = (clone $query)->get();

        $byStatus = fn ($status) => $all->filter(fn ($c) => strtoupper((string) $c->status) === $status);

        $pending = $byStatus(Commission::STATUS_PENDING);
        $approved = $byStatus(Commission::STATUS_APPROVED);
        $payable = $byStatus(Commission::STATUS_PAYABLE);
        $paid = $byStatus(Commission::STATUS_PAID);
        $rejected = $byStatus(Commission::STATUS_REJECTED);

        $active = $all->filter(fn ($c) => strtoupper((string) $c->status) !== Commission::STATUS_REJECTED);
        $direct = $active->filter(fn ($c) => $c->isDirect());
        $override = $active->filter(fn ($c) => $c->isOccupiedOverride());
        $gap = $active->filter(fn ($c) => $c->isGap());
        $earnedTotal = (float) $approved->sum('commission_amount')
            + (float) $payable->sum('commission_amount')
            + (float) $paid->sum('commission_amount');

        return response()->json([
            'period' => (string) $period,
            'total_count' => (int) $all->count(),
            'total_amount' => (float) $all->sum('commission_amount'),
            'total_earnings' => (float) round($earnedTotal, 2),
            'direct_count' => (int) $direct->count(),
            'direct_amount' => (float) round((float) $direct->sum('commission_amount'), 2),
            'direct_commission_amount' => (float) round((float) $direct->sum('commission_amount'), 2),
            'override_count' => (int) $override->count(),
            'override_amount' => (float) round((float) $override->sum('commission_amount'), 2),
            'gap_count' => (int) $gap->count(),
            'gap_amount' => (float) round((float) $gap->sum('commission_amount'), 2),
            'gap_commission_amount' => (float) round((float) $gap->sum('commission_amount'), 2),
            'pending_count' => (int) $pending->count(),
            'pending_amount' => (float) $pending->sum('commission_amount'),
            'approved_count' => (int) $approved->count(),
            'approved_amount' => (float) $approved->sum('commission_amount'),
            'payable_count' => (int) $payable->count(),
            'payable_amount' => (float) $payable->sum('commission_amount'),
            'paid_count' => (int) $paid->count(),
            'paid_amount' => (float) $paid->sum('commission_amount'),
            'rejected_count' => (int) $rejected->count(),
            'rejected_amount' => (float) $rejected->sum('commission_amount'),
        ]);
    }

    /**
     * Paginated commission ledger.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $query = Commission::with([
            'deposit.scheme',
            'deposit.customer',
            'deposit.lead',
            'scheme',
            'customer',
            'lead',
            'sourceAgent.rank',
            'originalRank',
            'rankAllocations.originalRank',
        ])->where('agent_id', $agent->id);

        if ($request->filled('period')) {
            $query->where('period', $request->input('period'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper($request->input('status')));
        }

        if ($request->filled('commission_type')) {
            $query->byCommissionType($request->input('commission_type'));
        }

        if ($request->filled('allocation_type')) {
            $query->byAllocationType($request->input('allocation_type'));
        }

        if ($request->filled('is_gap')) {
            $request->boolean('is_gap') ? $query->gapOnly() : $query->nonGapOnly();
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('commission_number', 'like', "%{$search}%")
                    ->orWhere('commission_id', 'like', "%{$search}%")
                    ->orWhereHas('deposit', function ($d) use ($search) {
                        $d->where('deposit_number', 'like', "%{$search}%")
                            ->orWhere('deposit_id', 'like', "%{$search}%");
                    })
                    ->orWhereHas('customer', function ($c) use ($search) {
                        $c->where('name', 'like', "%{$search}%")
                            ->orWhere('mobile', 'like', "%{$search}%")
                            ->orWhere('customer_number', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = (int) $request->get('per_page', 20);
        $paginator = $query->latest()->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($c) => $this->formatCommission($c))->values()->all(),
            'meta' => $this->formatPaginationMeta($paginator),
        ]);
    }

    /**
     * Show single commission details including individual rank & gap allocation breakdown.
     */
    public function show($id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $commission = Commission::with([
            'deposit.scheme',
            'deposit.customer',
            'deposit.lead',
            'scheme',
            'customer',
            'lead',
            'sourceAgent.rank',
            'originalRank',
            'rankAllocations.originalRank',
            'rankAllocations.recipientAgent.rank',
        ])
            ->where('id', $id)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        return response()->json($this->formatCommission($commission, includeBreakdown: true));
    }
}
