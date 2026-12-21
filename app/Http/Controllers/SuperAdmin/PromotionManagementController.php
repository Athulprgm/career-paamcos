<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentPromotionHistory;
use App\Models\AgentPromotionProgress;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\DepositScheme;
use App\Models\FinancialYear;
use App\Models\PromotionAdjustment;
use App\Models\PromotionContribution;
use App\Models\PromotionRankTarget;
use App\Models\PromotionRequest;
use App\Models\PromotionRule;
use App\Models\PromotionSchemeWeightage;
use App\Services\CareerPerformanceService;
use App\Services\PromotionTargetService;
use App\Services\SimplePdfGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PromotionManagementController extends Controller
{
    public function __construct(
        protected PromotionTargetService $promotionService,
        protected CareerPerformanceService $careerService,
    ) {}

    /**
     * Agent-wise Promotion Monitoring Overview (KPIs, filters, eligible list).
     */
    public function index(Request $request): View
    {
        $branches = Branch::active()->orderBy('name')->get();
        $ranks = CareerLevel::active()->ordered()->get();
        $policy = $this->promotionService->getPolicySettings();

        $agentQuery = Agent::normalAgents()
            ->with(['branch:id,name,code', 'careerLevel'])
            ->orderBy('name');

        if ($request->filled('branch_id')) {
            $agentQuery->where('branch_id', (int) $request->input('branch_id'));
        }
        if ($request->filled('rank_id')) {
            $agentQuery->where('rank_id', (int) $request->input('rank_id'));
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $agentQuery->where(function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('agent_id', 'like', "%{$term}%")
                    ->orWhere('member_code', 'like', "%{$term}%");
            });
        }

        // Sync snapshots for agents visible in current query filter when explicitly requested
        if ($request->boolean('recalculate_all')) {
            (clone $agentQuery)->active()->chunkById(50, function ($chunk): void {
                foreach ($chunk as $ag) {
                    $this->promotionService->recalculateAgentProgress($ag, null, false, true);
                }
            });
        }

        $progressQuery = AgentPromotionProgress::query()
            ->with(['agent:id,name,agent_id,member_code,branch_id,rank_id,status', 'branch:id,name,code', 'currentRank', 'targetRank']);

        if ($request->filled('branch_id')) {
            $progressQuery->where('branch_id', (int) $request->input('branch_id'));
        }
        if ($request->filled('rank_id')) {
            $progressQuery->where('current_rank_id', (int) $request->input('rank_id'));
        }
        if ($request->filled('status')) {
            $progressQuery->where('eligibility_status', (string) $request->input('status'));
        }
        if ($request->boolean('eligible_only')) {
            $progressQuery->where('is_eligible', true);
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $progressQuery->whereHas('agent', function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('agent_id', 'like', "%{$term}%")
                    ->orWhere('member_code', 'like', "%{$term}%");
            });
        }

        $progressRows = $progressQuery->orderByDesc('is_eligible')
            ->orderByDesc('progress_percentage')
            ->paginate(20)
            ->withQueryString();

        // Populate snapshots automatically when table is initially empty
        if ($progressRows->total() === 0 && ! $request->filled('status') && ! $request->boolean('eligible_only')) {
            $sampleAgents = (clone $agentQuery)->active()->limit(25)->get();
            foreach ($sampleAgents as $ag) {
                $this->promotionService->recalculateAgentProgress($ag, null, false, true);
            }
            $progressRows = $progressQuery->orderByDesc('is_eligible')
                ->orderByDesc('progress_percentage')
                ->paginate(20)
                ->withQueryString();
        }

        $stats = [
            'monitored_agents' => AgentPromotionProgress::count(),
            'eligible_agents' => AgentPromotionProgress::where('is_eligible', true)->count(),
            'pending_approvals' => PromotionRequest::where('status', PromotionRequest::STATUS_PENDING_REVIEW)->count(),
            'reversal_reviews' => PromotionContribution::pendingPostPromotionReview()->count(),
            'total_credited' => (string) PromotionContribution::credited()->sum('credited_amount'),
        ];

        $pendingRequests = PromotionRequest::with(['agent.branch', 'currentLevel', 'proposedLevel'])
            ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
            ->latest()
            ->limit(10)
            ->get();

        return view('superadmin.promotion-management.index', compact(
            'progressRows',
            'stats',
            'branches',
            'ranks',
            'policy',
            'pendingRequests'
        ));
    }

    /**
     * Scheme-wise weightages and rank-specific override management (e.g., Deputy Director Rank 12).
     */
    public function weightages(): View
    {
        $ranks = CareerLevel::active()->ordered()->get();
        $schemes = DepositScheme::active()
            ->orderBy('scheme_type')
            ->orderBy('tenure')
            ->orderBy('code')
            ->get();

        $standardWeightages = PromotionSchemeWeightage::query()
            ->standard()
            ->with(['depositScheme:id,name,code,scheme_type,tenure,tenure_unit', 'creator:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('scheme_type')
            ->orderBy('tenure_years')
            ->orderByDesc('rule_version')
            ->get();

        $rankOverrides = PromotionSchemeWeightage::query()
            ->rankOverrides()
            ->with(['targetRank:id,name,code,level', 'depositScheme:id,name,code,scheme_type,tenure,tenure_unit', 'creator:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('target_rank_id')
            ->orderBy('scheme_type')
            ->orderBy('tenure_years')
            ->orderByDesc('rule_version')
            ->get();

        $activeStandardByScheme = $standardWeightages->where('is_active', true)->whereNotNull('deposit_scheme_id')->keyBy('deposit_scheme_id');
        $activeStandardByTypeYear = $standardWeightages->where('is_active', true)->whereNull('deposit_scheme_id')->keyBy(fn ($w) => "{$w->scheme_type}:{$w->tenure_years}");

        $schemeCoverage = $schemes->map(function (DepositScheme $scheme) use ($activeStandardByScheme, $activeStandardByTypeYear): array {
            $type = $this->promotionService->normalizeSchemeType($scheme->scheme_type);
            $years = $scheme->getTenureInYears();
            $matched = $activeStandardByScheme->get($scheme->id)
                ?? ($years >= 1 ? $activeStandardByTypeYear->get("{$type}:{$years}") : null);

            return [
                'scheme' => $scheme,
                'type' => $type,
                'tenure_years' => $years,
                'weightage' => $matched,
                'is_configured' => $matched !== null,
            ];
        });

        return view('superadmin.promotion-management.weightages', compact(
            'ranks',
            'schemes',
            'standardWeightages',
            'rankOverrides',
            'schemeCoverage'
        ));
    }

    /**
     * Store a new versioned scheme weightage or rank-specific override.
     */
    public function storeWeightage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'target_rank_id' => ['nullable', 'exists:ranks,id'],
            'deposit_scheme_id' => ['nullable', 'exists:deposit_schemes,id'],
            'scheme_type' => ['required', 'string', 'max:30'],
            'tenure_years' => ['nullable', 'integer', 'min:0', 'max:50'],
            'weightage_percentage' => ['required', 'numeric', 'min:0', 'max:200'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $newWeightage = $this->promotionService->createNewWeightageVersion($validated, $request->user());

        return redirect()->route('superadmin.promotion-management.weightages')
            ->with('success', "Saved weightage v{$newWeightage->rule_version} ({$newWeightage->scope_label}: {$newWeightage->scheme_type}".($newWeightage->tenure_years ? " {$newWeightage->tenure_years}Y" : '')." = {$newWeightage->weightage_percentage}%). Historical finalized credits remain unchanged.");
    }

    /**
     * Rank-wise promotion target configuration & global FD/RD composition policy settings.
     */
    public function targets(): View
    {
        $ranks = CareerLevel::active()->ordered()->get();
        $financialYears = FinancialYear::ordered()->get();
        $policy = $this->promotionService->getPolicySettings();

        $rankTargets = PromotionRankTarget::query()
            ->with(['fromRank', 'toRank', 'financialYear', 'promotionRule'])
            ->where('is_active', true)
            ->orderBy('from_rank_id')
            ->get();

        $versionHistory = PromotionRankTarget::query()
            ->with(['fromRank', 'toRank', 'financialYear', 'creator'])
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('superadmin.promotion-management.targets', compact(
            'ranks',
            'financialYears',
            'policy',
            'rankTargets',
            'versionHistory'
        ));
    }

    /**
     * Create a new versioned rank target rule.
     */
    public function storeRankTarget(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'from_rank_id' => ['required', 'exists:ranks,id'],
            'to_rank_id' => ['required', 'exists:ranks,id', 'different:from_rank_id'],
            'financial_year_id' => ['nullable', 'exists:financial_years,id'],
            'required_promotion_target' => ['required', 'numeric', 'min:0'],
            'min_personal_target' => ['nullable', 'numeric', 'min:0'],
            'mandatory_fd_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'mandatory_rd_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'composition_enabled' => ['nullable', 'boolean'],
            'composition_basis' => ['required', Rule::in([PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED, PromotionRankTarget::COMPOSITION_BASIS_ACTUAL])],
            'composition_mode' => ['required', Rule::in([PromotionRankTarget::COMPOSITION_MODE_MINIMUM, PromotionRankTarget::COMPOSITION_MODE_EXACT])],
            'rd_calculation_basis' => ['required', Rule::in([PromotionRankTarget::RD_BASIS_CONTRACTED, PromotionRankTarget::RD_BASIS_VERIFIED_INSTALLMENTS, PromotionRankTarget::RD_BASIS_INSTALLMENT_SCHEDULE])],
            'contribution_scope' => ['required', Rule::in([PromotionRankTarget::SCOPE_PERSONAL, PromotionRankTarget::SCOPE_DOWNLINE, PromotionRankTarget::SCOPE_BOTH])],
            'downline_max_depth' => ['nullable', 'integer', 'min:1', 'max:20'],
            'downline_levels' => ['nullable', 'string', 'max:100'],
            'eligible_source_rank_ids' => ['nullable', 'array'],
            'eligible_source_rank_ids.*' => ['integer', 'exists:ranks,id'],
            'target_period' => ['required', Rule::in([
                PromotionRule::PERIOD_ALL_TIME,
                PromotionRule::PERIOD_FINANCIAL_YEAR,
                PromotionRule::PERIOD_CURRENT_MONTH,
                PromotionRule::PERIOD_CALENDAR_YEAR,
                PromotionRule::PERIOD_LAST_30_DAYS,
                PromotionRule::PERIOD_LAST_90_DAYS,
                PromotionRule::PERIOD_LAST_365_DAYS,
            ])],
            'carry_forward_mode' => ['required', Rule::in([PromotionRankTarget::CARRY_NONE, PromotionRankTarget::CARRY_EXCESS, PromotionRankTarget::CARRY_FULL])],
            'require_payment_verification' => ['nullable', 'boolean'],
            'require_converted_lead' => ['nullable', 'boolean'],
            'auto_promote' => ['nullable', 'boolean'],
            'post_promotion_reversal_policy' => ['required', Rule::in([PromotionRankTarget::REVERSAL_MANUAL_REVIEW, PromotionRankTarget::REVERSAL_FLAG_ONLY, PromotionRankTarget::REVERSAL_DEDUCT_NEXT])],
            'effective_from' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $fdPct = (float) $validated['mandatory_fd_percentage'];
        $rdPct = (float) $validated['mandatory_rd_percentage'];
        if ($request->boolean('composition_enabled') && abs(($fdPct + $rdPct) - 100.0) > 0.01) {
            return back()->withInput()->withErrors([
                'mandatory_fd_percentage' => 'Mandatory FD % and RD % must sum to exactly 100%.',
            ]);
        }

        $levels = null;
        if (! empty($validated['downline_levels'])) {
            $levels = array_values(array_filter(array_map('intval', explode(',', $validated['downline_levels'])), fn (int $lvl) => $lvl > 0));
        }

        $payload = array_merge($validated, [
            'composition_enabled' => $request->boolean('composition_enabled'),
            'require_payment_verification' => $request->boolean('require_payment_verification'),
            'require_converted_lead' => $request->boolean('require_converted_lead'),
            'auto_promote' => $request->boolean('auto_promote'),
            'downline_levels' => $levels,
        ]);

        $created = $this->promotionService->createNewRankTargetVersion($payload, $request->user());

        return redirect()->route('superadmin.promotion-management.targets')
            ->with('success', "Created rank target v{$created->rule_version} (Target ₹".number_format((float) $created->required_promotion_target, 2).').');
    }

    /**
     * Save global composition & policy settings.
     */
    public function updatePolicy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mandatory_fd_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'mandatory_rd_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'composition_enabled' => ['nullable', 'boolean'],
            'composition_basis' => ['required', Rule::in([PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED, PromotionRankTarget::COMPOSITION_BASIS_ACTUAL])],
            'composition_mode' => ['required', Rule::in([PromotionRankTarget::COMPOSITION_MODE_MINIMUM, PromotionRankTarget::COMPOSITION_MODE_EXACT])],
            'rd_calculation_basis' => ['required', Rule::in([PromotionRankTarget::RD_BASIS_CONTRACTED, PromotionRankTarget::RD_BASIS_VERIFIED_INSTALLMENTS, PromotionRankTarget::RD_BASIS_INSTALLMENT_SCHEDULE])],
            'contribution_scope' => ['required', Rule::in([PromotionRankTarget::SCOPE_PERSONAL, PromotionRankTarget::SCOPE_DOWNLINE, PromotionRankTarget::SCOPE_BOTH])],
            'downline_max_depth' => ['nullable', 'integer', 'min:1', 'max:20'],
            'carry_forward_mode' => ['required', Rule::in([PromotionRankTarget::CARRY_NONE, PromotionRankTarget::CARRY_EXCESS, PromotionRankTarget::CARRY_FULL])],
            'require_payment_verification' => ['nullable', 'boolean'],
            'require_converted_lead' => ['nullable', 'boolean'],
            'auto_promotion_enabled' => ['nullable', 'boolean'],
            'post_promotion_reversal_policy' => ['required', Rule::in([PromotionRankTarget::REVERSAL_MANUAL_REVIEW, PromotionRankTarget::REVERSAL_FLAG_ONLY, PromotionRankTarget::REVERSAL_DEDUCT_NEXT])],
        ]);

        if ($request->boolean('composition_enabled') && abs(((float) $validated['mandatory_fd_percentage'] + (float) $validated['mandatory_rd_percentage']) - 100.0) > 0.01) {
            return back()->withInput()->withErrors([
                'mandatory_fd_percentage' => 'Mandatory FD % and RD % must sum to exactly 100%.',
            ]);
        }

        $settingsMap = [
            'career.composition_enabled' => [$request->boolean('composition_enabled') ? '1' : '0', 'boolean'],
            'career.composition_basis' => [$validated['composition_basis'], 'string'],
            'career.composition_mode' => [$validated['composition_mode'], 'string'],
            'career.fd_composition_percentage' => [(string) $validated['mandatory_fd_percentage'], 'float'],
            'career.rd_composition_percentage' => [(string) $validated['mandatory_rd_percentage'], 'float'],
            'career.rd_calculation_basis' => [$validated['rd_calculation_basis'], 'string'],
            'career.contribution_scope' => [$validated['contribution_scope'], 'string'],
            'career.downline_max_depth' => [(string) ($validated['downline_max_depth'] ?? ''), 'string'],
            'career.carry_forward_mode' => [$validated['carry_forward_mode'], 'string'],
            'career.require_payment_verification' => [$request->boolean('require_payment_verification') ? '1' : '0', 'boolean'],
            'career.require_converted_lead' => [$request->boolean('require_converted_lead') ? '1' : '0', 'boolean'],
            'career.auto_promotion_enabled' => [$request->boolean('auto_promotion_enabled') ? '1' : '0', 'boolean'],
            'career.post_promotion_reversal_policy' => [$validated['post_promotion_reversal_policy'], 'string'],
        ];

        foreach ($settingsMap as $key => [$val, $type]) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $val, 'type' => $type, 'group' => 'career', 'updated_at' => now()]
            );
        }

        AuditLog::record(
            event: 'promotion_policy_updated',
            description: "Updated global promotion policy settings (FD/RD: {$validated['mandatory_fd_percentage']}%/{$validated['mandatory_rd_percentage']}%, basis: {$validated['composition_basis']}, mode: {$validated['composition_mode']}, RD basis: {$validated['rd_calculation_basis']}).",
            newValues: $validated,
            user: $request->user()
        );

        return redirect()->route('superadmin.promotion-management.targets')
            ->with('success', 'Promotion policy configuration updated successfully.');
    }

    /**
     * Deep-dive agent promotion breakdown, lead-wise statement, and manual adjustments.
     */
    public function agentBreakdown(Request $request, Agent $agent): View
    {
        if ($request->boolean('recalculate')) {
            $this->promotionService->recalculateAgentProgress($agent, null, false, true);
        }

        $agent->loadMissing(['branch', 'careerLevel']);
        $progressPayload = $this->promotionService->getAgentProgressPayload($agent);

        $filters = $request->only(['contribution_type', 'scheme_type', 'status', 'from_date', 'to_date']);
        $contributions = $this->promotionService->getStatementQuery($agent, $filters)
            ->paginate(25)
            ->withQueryString();

        $adjustments = PromotionAdjustment::with(['creator:id,name', 'reverser:id,name'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->get();

        $history = AgentPromotionHistory::with(['fromRank', 'toRank', 'approver'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->get();

        $pendingRequest = PromotionRequest::where('agent_id', $agent->id)
            ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
            ->first();

        return view('superadmin.promotion-management.agent-breakdown', compact(
            'agent',
            'progressPayload',
            'contributions',
            'adjustments',
            'history',
            'pendingRequest'
        ));
    }

    /**
     * Apply manual promotion adjustment with mandatory reason.
     */
    public function storeAdjustment(Request $request, Agent $agent): RedirectResponse
    {
        $validated = $request->validate([
            'bucket' => ['required', Rule::in([PromotionAdjustment::BUCKET_GENERAL, PromotionAdjustment::BUCKET_FD, PromotionAdjustment::BUCKET_RD, PromotionAdjustment::BUCKET_DD])],
            'adjustment_type' => ['required', Rule::in([PromotionAdjustment::TYPE_CREDIT, PromotionAdjustment::TYPE_DEBIT])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'period_key' => ['nullable', 'string', 'max:30'],
        ]);

        $adj = $this->promotionService->applyManualAdjustment(
            agent: $agent,
            bucket: $validated['bucket'],
            adjustmentType: $validated['adjustment_type'],
            amount: $validated['amount'],
            reason: $validated['reason'],
            admin: $request->user(),
            periodKey: $validated['period_key'] ?? null
        );

        return redirect()->route('superadmin.promotion-management.agents.show', $agent)
            ->with('success', "Manual adjustment [{$adj->adjustment_number}] recorded successfully.");
    }

    /**
     * Reverse an active manual adjustment.
     */
    public function reverseAdjustment(Request $request, PromotionAdjustment $adjustment): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->promotionService->reverseManualAdjustment($adjustment, $validated['reason'], $request->user());

        return back()->with('success', "Manual adjustment [{$adjustment->adjustment_number}] reversed.");
    }

    /**
     * Post-promotion reversal review queue & resolution workflow.
     */
    public function reversals(): View
    {
        $pendingReviews = PromotionContribution::with(['agent.branch', 'sourceAgent', 'deposit', 'scheme', 'targetRank', 'reversedBy'])
            ->pendingPostPromotionReview()
            ->latest('reversed_at')
            ->paginate(20);

        $resolvedReviews = PromotionContribution::with(['agent.branch', 'deposit', 'scheme', 'reviewedBy'])
            ->where('requires_post_promotion_review', true)
            ->whereNotNull('post_promotion_review_status')
            ->where('post_promotion_review_status', '!=', PromotionContribution::REVIEW_PENDING)
            ->latest('reviewed_at')
            ->limit(25)
            ->get();

        return view('superadmin.promotion-management.reversals', compact('pendingReviews', 'resolvedReviews'));
    }

    public function resolveReversal(Request $request, PromotionContribution $contribution): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([
                PromotionContribution::REVIEW_KEPT_RANK,
                PromotionContribution::REVIEW_DEDUCTED,
                PromotionContribution::REVIEW_DOWNGRADED,
            ])],
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $this->promotionService->resolvePostPromotionReview(
                $contribution,
                $validated['decision'],
                $validated['notes'],
                $request->user()
            );

            return back()->with('success', "Post-promotion reversal review [{$contribution->contribution_number}] resolved.");
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
    }

    /**
     * Versioned promotion history & audit logs.
     */
    public function history(Request $request): View
    {
        $branches = Branch::active()->orderBy('name')->get();

        $historyQuery = AgentPromotionHistory::with(['agent.branch', 'fromRank', 'toRank', 'approver', 'promotionRequest'])
            ->latest('id');

        if ($request->filled('branch_id')) {
            $historyQuery->where('branch_id', (int) $request->input('branch_id'));
        }
        if ($request->filled('action')) {
            $historyQuery->where('action', (string) $request->input('action'));
        }

        $histories = $historyQuery->paginate(25)->withQueryString();

        $auditLogs = AuditLog::with(['user:id,name', 'branch:id,name'])
            ->where('event', 'like', 'promotion_%')
            ->latest('id')
            ->limit(50)
            ->get();

        return view('superadmin.promotion-management.history', compact('histories', 'auditLogs', 'branches'));
    }

    /**
     * Export promotion monitoring report as CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $query = AgentPromotionProgress::query()
            ->with(['agent:id,name,agent_id,member_code', 'branch:id,name', 'currentRank:id,name', 'targetRank:id,name']);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }
        if ($request->filled('rank_id')) {
            $query->where('current_rank_id', (int) $request->input('rank_id'));
        }
        if ($request->boolean('eligible_only')) {
            $query->where('is_eligible', true);
        }

        $rows = $query->orderByDesc('progress_percentage')->get();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Agent Code', 'Agent Name', 'Branch', 'Current Rank', 'Next Rank',
                'Period', 'Rule Version', 'Required Target (INR)', 'Actual Deposits (INR)',
                'Weighted Achieved (INR)', 'Remaining (INR)', 'Progress (%)',
                'FD Weighted (INR)', 'RD Weighted (INR)', 'Personal (INR)', 'Downline (INR)',
                'Adjustments (INR)', 'Eligible Leads', 'Composition Met', 'Eligibility Status',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->agent?->member_code ?? $row->agent?->agent_id ?? '',
                    $row->agent?->name ?? '',
                    $row->branch?->name ?? 'Free Field',
                    $row->currentRank?->name ?? '',
                    $row->targetRank?->name ?? 'Max Rank',
                    $row->period_key,
                    'v'.$row->rule_version,
                    $row->required_target_amount,
                    $row->total_actual_deposit_amount,
                    $row->total_achieved_amount,
                    $row->remaining_target_amount,
                    $row->progress_percentage,
                    $row->fd_weighted_amount,
                    $row->rd_weighted_amount,
                    $row->personal_weighted_amount,
                    $row->downline_weighted_amount,
                    $row->manual_adjustment_amount,
                    $row->eligible_lead_count,
                    $row->composition_met ? 'Yes' : 'No',
                    strtoupper($row->eligibility_status),
                ]);
            }
            fclose($handle);
        }, 'promotion-targets-report-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Export promotion monitoring report as PDF using SimplePdfGenerator.
     */
    public function exportPdf(Request $request, SimplePdfGenerator $pdfGenerator): Response
    {
        $query = AgentPromotionProgress::query()
            ->with(['agent:id,name,agent_id,member_code', 'branch:id,name', 'currentRank:id,name', 'targetRank:id,name']);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }
        if ($request->filled('rank_id')) {
            $query->where('current_rank_id', (int) $request->input('rank_id'));
        }
        if ($request->boolean('eligible_only')) {
            $query->where('is_eligible', true);
        }

        $items = $query->orderByDesc('progress_percentage')->get();

        $headers = ['Agent', 'Branch', 'Current -> Next', 'Target', 'Achieved', 'Remaining', 'Progress', 'FD / RD', 'Status'];
        $rows = $items->map(fn (AgentPromotionProgress $r): array => [
            ($r->agent?->name ?? 'N/A').' ('.($r->agent?->member_code ?? $r->agent?->agent_id ?? '').')',
            $r->branch?->name ?? 'Free Field',
            ($r->currentRank?->name ?? '-').' -> '.($r->targetRank?->name ?? 'Max'),
            'Rs. '.number_format((float) $r->required_target_amount, 2),
            'Rs. '.number_format((float) $r->total_achieved_amount, 2),
            'Rs. '.number_format((float) $r->remaining_target_amount, 2),
            number_format((float) $r->progress_percentage, 2).'%',
            number_format((float) $r->fd_weighted_amount, 0).' / '.number_format((float) $r->rd_weighted_amount, 0),
            strtoupper($r->eligibility_status),
        ])->all();

        $pdf = $pdfGenerator->generateTablePdf(
            title: 'Pristine Agro - Agent Promotion Target Report',
            subtitle: 'Weighted Promotion Eligibility, FD/RD Composition & Progress Summary',
            headers: $headers,
            rows: $rows,
            meta: [
                'Total Agents' => (string) count($rows),
                'Eligible' => (string) $items->where('is_eligible', true)->count(),
            ]
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="promotion-targets-report-'.now()->format('Ymd-His').'.pdf"',
        ]);
    }
}
