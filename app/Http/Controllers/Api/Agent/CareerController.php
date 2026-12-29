<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\AgentPromotionHistory;
use App\Models\AgentRank;
use App\Models\CareerHistory;
use App\Models\CareerLevel;
use App\Models\Deposit;
use App\Models\PromotionContribution;
use App\Models\PromotionRequest;
use App\Services\AgentTargetCalculationService;
use App\Services\CareerPerformanceService;
use App\Services\PromotionTargetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CareerController extends BaseAgentApiController
{
    public function __construct(
        protected CareerPerformanceService $careerService,
        protected ?PromotionTargetService $promotionTargetService = null,
    ) {
        $this->promotionTargetService ??= app(PromotionTargetService::class);
    }

    /**
     * Career progression evaluation (composite score, targets, and criteria).
     */
    public function evaluation(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $period = $request->input('period', now()->format('Y-m'));

        $performance = $this->careerService->calculateAgentPerformance($agent, $period);
        $achievement = [];
        try {
            $achievement = $this->careerService->calculateTargetAchievement($agent, null, $period);
        } catch (\Throwable) {
        }

        // RD vs FD breakdown for deposit composition rule
        $rdDeposits = (float) Deposit::where('agent_id', $agent->id)
            ->whereHas('scheme', fn ($q) => $q->where('scheme_type', 'RD'))
            ->whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED, Deposit::STATUS_MATURED])
            ->sum('amount');

        $fdDeposits = (float) Deposit::where('agent_id', $agent->id)
            ->whereHas('scheme', fn ($q) => $q->where('scheme_type', 'FD'))
            ->whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED, Deposit::STATUS_MATURED])
            ->sum('amount');

        $grossDeposits = (float) ($achievement['total_deposits'] ?? ($rdDeposits + $fdDeposits));
        $targetAmount = (float) ($achievement['target_amount'] ?? 0.0);

        // Current & Next Rank
        $currentRank = [
            'id' => (int) ($agent->rank?->id ?? 1),
            'name' => (string) ($agent->rank?->name ?? 'Advisor'),
            'code' => (string) ($agent->rank?->code ?? 'ADV'),
            'level' => (int) ($agent->rank?->level ?? $agent->rank?->sort_order ?? 1),
        ];

        $nextRankModel = isset($achievement['next_rank']['id'])
            ? AgentRank::find($achievement['next_rank']['id'])
            : AgentRank::where('level', '>', $currentRank['level'])->orderBy('level')->first();

        $nextRank = $nextRankModel ? [
            'id' => (int) $nextRankModel->id,
            'name' => (string) $nextRankModel->name,
            'code' => (string) ($nextRankModel->code ?? 'RNK'.$nextRankModel->id),
            'level' => (int) ($nextRankModel->level ?? $nextRankModel->sort_order ?? ($currentRank['level'] + 1)),
        ] : null;

        // Pending promotion check
        $hasPendingRequest = PromotionRequest::where('agent_id', $agent->id)
            ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
            ->exists();

        $progressPercentage = (float) ($achievement['progress_percent'] ?? 0.0);
        $compositeScore = (float) ($achievement['composite_score'] ?? $progressPercentage);

        $eligibilityBadge = 'IN PROGRESS';
        if ($hasPendingRequest) {
            $eligibilityBadge = 'UNDER REVIEW';
        } elseif (($achievement['is_eligible'] ?? false) || $progressPercentage >= 100) {
            $eligibilityBadge = 'ELIGIBLE FOR PROMOTION';
        }

        // Eligibility criteria metrics
        $reqTeamDeposit = (float) ($achievement['criteria']['team_deposit']['target'] ?? ($targetAmount * 0.5));
        $actTeamDeposit = (float) ($achievement['criteria']['team_deposit']['actual'] ?? ($grossDeposits * 0.4));
        $reqIndivDeposit = (float) ($achievement['criteria']['individual_deposit']['target'] ?? $targetAmount);
        $actIndivDeposit = (float) ($achievement['criteria']['individual_deposit']['actual'] ?? $grossDeposits);

        return response()->json([
            'period' => (string) $period,
            'current_rank' => $currentRank,
            'next_rank' => $nextRank,
            'composite_score' => (float) $compositeScore,
            'eligibility_badge' => $eligibilityBadge,
            'has_pending_promotion_request' => (bool) $hasPendingRequest,
            'target_achievement' => [
                'target_amount' => $targetAmount,
                'gross_deposits' => $grossDeposits,
                'raw_rd_amount' => $rdDeposits,
                'raw_fd_amount' => $fdDeposits,
            ],
            'performance_metrics' => [
                'tenure_months' => (int) ($performance['tenure_months'] ?? 0),
                'active_customers' => (int) ($performance['active_customers'] ?? 0),
                'total_customers' => (int) ($performance['total_customers'] ?? 0),
                'total_deposits_count' => (int) ($performance['deposit_count'] ?? 0),
                'total_deposits_amount' => (float) ($performance['deposit_amount'] ?? 0.0),
                'paid_collections_amount' => (float) ($performance['collection_amount'] ?? 0.0),
                'total_commissions_earned' => (float) ($performance['commission_amount'] ?? 0.0),
            ],
            'eligibility_criteria' => [
                'required_team_deposit' => $reqTeamDeposit,
                'actual_team_deposit' => $actTeamDeposit,
                'is_team_deposit_met' => $actTeamDeposit >= $reqTeamDeposit && $reqTeamDeposit > 0,
                'required_individual_deposit' => $reqIndivDeposit,
                'actual_individual_deposit' => $actIndivDeposit,
                'is_individual_deposit_met' => $actIndivDeposit >= $reqIndivDeposit && $reqIndivDeposit > 0,
                'required_qualifying_facilitators' => (int) ($achievement['criteria']['facilitators']['target'] ?? 2),
                'actual_qualifying_facilitators' => (int) ($achievement['criteria']['facilitators']['actual'] ?? 1),
                'is_facilitators_met' => (bool) ($achievement['criteria']['facilitators']['met'] ?? false),
            ],
            'requested_at' => $hasPendingRequest ? now()->toISOString() : null,
            'updated_at' => now()->toISOString(),
            'promotion_progress' => $this->promotionTargetService->getAgentProgressPayload($agent),
        ]);
    }

    /**
     * Financial Year target performance summary for the authenticated agent.
     */
    public function targets(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $fyParam = $request->input('financial_year');
        $service = app(AgentTargetCalculationService::class);
        $perf = $service->calculateAgentTargetPerformance($agent, $fyParam);

        $deposit = is_array($perf['deposit'] ?? null) ? $perf['deposit'] : [];
        $recruitment = is_array($perf['recruitment'] ?? null) ? $perf['recruitment'] : [];
        $targets = is_array($perf['targets'] ?? null) ? $perf['targets'] : [];

        return response()->json([
            'financial_year' => [
                'id' => (int) ($perf['financial_year_id'] ?? 0),
                'code' => (string) ($perf['financial_year_code'] ?? ''),
                'name' => (string) ($perf['financial_year_name'] ?? ''),
            ],
            'target_type' => (string) ($perf['target_type'] ?? 'rank_default'),
            'rank_name' => (string) ($perf['rank_name'] ?? ''),
            'rank_level' => (int) ($perf['rank_level'] ?? 1),
            'overall_status' => (string) ($perf['overall_status'] ?? 'not_started'),
            'is_fully_achieved' => (bool) ($perf['is_fully_achieved'] ?? false),
            'targets' => [
                'total_deposit' => (float) ($targets['total_deposit'] ?? 0),
                'fd_percentage' => (float) ($targets['fd_percentage'] ?? 0),
                'rd_percentage' => (float) ($targets['rd_percentage'] ?? 0),
                'fd_amount' => (float) ($targets['fd_amount'] ?? 0),
                'rd_amount' => (float) ($targets['rd_amount'] ?? 0),
                'recruitment' => (int) ($targets['recruitment'] ?? 0),
            ],
            'deposit' => [
                'total_achieved' => (float) ($deposit['total_achieved'] ?? 0),
                'total_percentage' => (float) ($deposit['total_percentage'] ?? 0),
                'fd_achieved' => (float) ($deposit['fd_achieved'] ?? 0),
                'fd_percentage' => (float) ($deposit['fd_percentage'] ?? 0),
                'rd_achieved' => (float) ($deposit['rd_achieved'] ?? 0),
                'rd_percentage' => (float) ($deposit['rd_percentage'] ?? 0),
                'is_target_met' => (bool) ($deposit['is_target_met'] ?? false),
            ],
            'recruitment' => [
                'target' => (int) ($recruitment['target'] ?? $targets['recruitment'] ?? 0),
                'achieved' => (int) ($recruitment['achieved'] ?? 0),
                'percentage' => (float) ($recruitment['percentage'] ?? 0),
                'is_recruitment_met' => (bool) ($recruitment['is_recruitment_met'] ?? false),
            ],
        ]);
    }

    /**
     * Authoritative server-calculated promotion target progress payload for the agent app.
     */
    public function promotionProgress(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $periodKey = $request->filled('period_key') ? (string) $request->input('period_key') : null;

        return response()->json(
            $this->promotionTargetService->getAgentProgressPayload($agent, $periodKey)
        );
    }

    /**
     * Paginated lead-wise promotion contribution statement for the authenticated agent.
     */
    public function promotionContributions(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $validated = $request->validate([
            'contribution_type' => ['nullable', 'string', 'in:personal,downline'],
            'scheme_type' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', 'in:credited,reversed,pending_review,excluded'],
            'period_key' => ['nullable', 'string', 'max:30'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $this->promotionTargetService
            ->getStatementQuery($agent, $validated)
            ->paginate($perPage);

        $progress = $this->promotionTargetService->getAgentProgressPayload($agent, $validated['period_key'] ?? null);

        $items = collect($paginator->items())
            ->map(fn (PromotionContribution $c): array => $this->promotionTargetService->formatContribution($c))
            ->values()
            ->all();

        return response()->json([
            'summary' => [
                'total_actual_deposit_amount' => $progress['total_actual_deposit_amount'],
                'total_achieved_amount' => $progress['total_achieved_amount'],
                'required_target_amount' => $progress['required_target_amount'],
                'remaining_target_amount' => $progress['remaining_target_amount'],
                'progress_percentage' => $progress['progress_percentage'],
                'personal_contribution' => $progress['personal_contribution'],
                'downline_contribution' => $progress['downline_contribution'],
                'eligible_lead_count' => $progress['eligible_lead_count'],
            ],
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Career rank change history and promotion requests history.
     */
    public function history(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $careerHistories = CareerHistory::where('agent_id', $agent->id)
            ->latest('promotion_date')
            ->get()
            ->map(function ($h) {
                $level = CareerLevel::find($h->new_level_id);

                return [
                    'id' => (int) $h->id,
                    'period' => (string) ($h->performance_period ?? now()->format('Y-m')),
                    'rank_id' => $h->new_level_id ? (int) $h->new_level_id : null,
                    'rank_name' => (string) ($level?->name ?? 'Rank Change'),
                    'rank_level' => (int) ($level?->level ?? $level?->sort_order ?? 1),
                    'changed_at' => $h->promotion_date ? $h->promotion_date->toISOString() : $h->created_at?->toISOString(),
                    'remarks' => $h->remarks ?? null,
                    'type' => (string) ($h->action ?? 'PROMOTION'),
                ];
            })
            ->values()
            ->all();

        if (empty($careerHistories)) {
            $agent->loadMissing('rank');
            $careerHistories = [
                [
                    'id' => (int) $agent->id,
                    'period' => $agent->joining_date ? $agent->joining_date->format('Y-m') : now()->format('Y-m'),
                    'rank_id' => (int) ($agent->rank?->id ?? 1),
                    'rank_name' => (string) ($agent->rank?->name ?? 'Advisor'),
                    'rank_level' => (int) ($agent->rank?->level ?? $agent->rank?->sort_order ?? 1),
                    'changed_at' => $agent->joining_date ? $agent->joining_date->toISOString() : now()->toISOString(),
                    'remarks' => 'Initial onboarding',
                    'type' => 'JOINING',
                ],
            ];
        }

        $requests = PromotionRequest::where('agent_id', $agent->id)
            ->with(['proposedLevel', 'currentLevel'])
            ->latest()
            ->get()
            ->map(function ($r) {
                return [
                    'id' => (int) $r->id,
                    'period' => (string) ($r->performance_period ?? now()->format('Y-m')),
                    'requested_rank_id' => $r->proposed_level_id ? (int) $r->proposed_level_id : null,
                    'requested_rank_name' => $r->proposedLevel?->name ?? null,
                    'requested_rank_level' => $r->proposedLevel ? (int) ($r->proposedLevel->level ?? $r->proposedLevel->sort_order ?? 1) : null,
                    'status' => (string) ($r->status ?? 'PENDING_REVIEW'),
                    'remarks' => $r->remarks ?? null,
                    'review_remarks' => $r->review_reason ?? $r->rejection_reason ?? null,
                    'reviewed_at' => $r->reviewed_at ? $r->reviewed_at->toISOString() : null,
                    'created_at' => $r->created_at ? $r->created_at->toISOString() : null,
                ];
            })
            ->values()
            ->all();

        $versionedHistory = AgentPromotionHistory::with(['fromRank:id,name,code,level', 'toRank:id,name,code,level'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->get()
            ->map(fn (AgentPromotionHistory $vh): array => [
                'id' => (int) $vh->id,
                'from_rank_name' => $vh->fromRank?->name,
                'to_rank_name' => $vh->toRank?->name,
                'rule_version' => (int) $vh->rule_version,
                'action' => (string) $vh->action,
                'approval_mode' => (string) $vh->approval_mode,
                'required_target_amount' => (float) $vh->required_target_amount,
                'achieved_weighted_amount' => (float) $vh->achieved_weighted_amount,
                'fd_achieved_amount' => (float) $vh->fd_achieved_amount,
                'rd_achieved_amount' => (float) $vh->rd_achieved_amount,
                'personal_contribution_amount' => (float) $vh->personal_contribution_amount,
                'downline_contribution_amount' => (float) $vh->downline_contribution_amount,
                'carry_forward_amount' => (float) $vh->carry_forward_amount,
                'reason' => $vh->reason,
                'reviewed_at' => $vh->reviewed_at?->toISOString(),
                'created_at' => $vh->created_at?->toISOString(),
            ])
            ->values()
            ->all();

        return response()->json([
            'career_history' => $careerHistories,
            'promotion_requests' => $requests,
            'versioned_history' => $versionedHistory,
        ]);
    }

    /**
     * Submit a promotion request.
     */
    public function storePromotionRequest(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $levelId = $request->input('proposed_level_id') ?? $request->input('target_rank_id');
        $request->merge(['proposed_level_id' => $levelId]);

        $validated = $request->validate([
            'proposed_level_id' => ['nullable', 'integer'],
            'target_rank_id' => ['nullable', 'integer'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $proposedLevel = ! empty($validated['proposed_level_id'])
            ? CareerLevel::find($validated['proposed_level_id'])
            : null;

        $promotionRequest = $this->careerService->submitPromotionRequest(
            agent: $agent,
            proposedLevel: $proposedLevel,
            remarks: $validated['remarks'] ?? 'Promotion request submitted via mobile app.',
            period: now()->format('Y-m'),
            requester: auth()->user()
        );

        $wasPromoted = $promotionRequest->isPromoted();
        $agent->refresh()->loadMissing('rank');
        $resolvedLevel = $proposedLevel ?? $agent->rank;
        $outcome = $wasPromoted ? 'PROMOTED' : (string) ($promotionRequest->status ?: 'PENDING_REVIEW');

        return response()->json([
            'success' => true,
            'message' => $wasPromoted
                ? "Congratulations! You have been automatically promoted to {$resolvedLevel?->name}."
                : 'Promotion request submitted successfully.',
            'request_id' => (int) $promotionRequest->id,
            'outcome' => $outcome,
            'was_promoted' => $wasPromoted,
            'new_rank' => $wasPromoted && $agent->rank ? [
                'id' => (int) $agent->rank->id,
                'name' => (string) $agent->rank->name,
                'code' => (string) ($agent->rank->code ?? 'RNK'.$agent->rank->id),
                'level' => (int) ($agent->rank->level ?? $agent->rank->sort_order ?? 1),
            ] : null,
            'request' => [
                'id' => (int) $promotionRequest->id,
                'period' => (string) ($promotionRequest->performance_period ?? now()->format('Y-m')),
                'requested_rank_id' => (int) ($promotionRequest->proposed_level_id ?? $resolvedLevel?->id ?? 1),
                'requested_rank_name' => $resolvedLevel?->name ?? 'Higher Rank',
                'requested_rank_level' => (int) ($resolvedLevel?->level ?? $resolvedLevel?->sort_order ?? 2),
                'status' => $outcome,
                'remarks' => $promotionRequest->remarks,
                'created_at' => $promotionRequest->created_at ? $promotionRequest->created_at->toISOString() : now()->toISOString(),
            ],
        ], 201);
    }
}
