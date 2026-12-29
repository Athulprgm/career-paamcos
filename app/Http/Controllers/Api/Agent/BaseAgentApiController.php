<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Lead;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\AgentNotificationService;
use App\Services\CollectionAssignmentService;
use App\Services\CurrencyFormatter;
use App\Services\PigmiCollectionService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\URL;

abstract class BaseAgentApiController extends Controller
{
    /**
     * Get the authenticated Agent model for the current Sanctum user.
     * Enforces active status by default according to Section 1 & 2 of the API contract.
     */
    protected function getAuthenticatedAgent(bool $requireActive = true): Agent
    {
        $user = auth()->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            abort(response()->json([
                'status' => 'inactive',
                'message' => 'Unauthorized access: No agent profile linked to this account.',
            ], 403));
        }

        $status = strtolower((string) ($agent->status ?? 'inactive'));
        if ($requireActive && $status !== Agent::STATUS_ACTIVE && $status !== 'active') {
            abort(response()->json([
                'status' => $status,
                'message' => "Your agent account status is currently '".ucfirst($status)."'.",
                'rejection_reason' => $agent->rejection_reason ?? null,
            ], 403));
        }

        return $agent;
    }

    /**
     * Enforce that a Pigmi-only Collection Agent cannot access unrelated full-agent modules.
     */
    protected function ensureFullAgentAccess(Agent $agent): void
    {
        if ($agent->isPigmiOnly()) {
            abort(response()->json([
                'message' => 'This collection agent account has Pigmi Collection permissions only.',
            ], 403));
        }
    }

    /**
     * Enforce that Pigmi Collection is enabled for this agent.
     */
    protected function ensurePigmiEnabled(Agent $agent): void
    {
        if (! $agent->isPigmiEnabled()) {
            abort(response()->json([
                'message' => 'Pigmi Collection permission is not enabled for your account.',
            ], 403));
        }
    }

    /**
     * Format Agent model to canonical AgentUser JSON structure expected by Flutter.
     */
    protected function formatAgentUser(Agent $agent): array
    {
        $agent->loadMissing(['branch', 'rank', 'parentAgent.rank', 'reportingStaff', 'pigmiSetting']);

        return [
            'id' => (int) $agent->id,
            'agent_id' => (string) ($agent->agent_id ?? $agent->member_code ?? ''),
            'member_code' => (string) ($agent->member_code ?? $agent->agent_id ?? ''),
            'name' => (string) $agent->name,
            'email' => (string) $agent->email,
            'phone' => (string) $agent->phone,
            'status' => strtolower((string) ($agent->status ?? 'inactive')),
            'pigmi_enabled' => $agent->isPigmiEnabled(),
            'is_pigmi_only' => $agent->isPigmiOnly(),
            'pigmi_permissions' => [
                'allow_cash' => $agent->pigmiSetting?->allowsCash() ?? true,
                'allow_upi' => $agent->pigmiSetting?->allowsUpi() ?? true,
                'allow_new_customer_registration' => $agent->pigmiSetting?->allowsCustomerRegistration() ?? true,
                'auto_assign_registered_customers' => $agent->pigmiSetting?->allowsAutoAssign() ?? true,
                'pigmi_daily_enabled' => $agent->pigmiSetting?->allowsPigmiDaily() ?? true,
                'allow_all_schemes' => $agent->pigmiSetting?->allowsAllSchemes() ?? true,
                'allowed_scheme_ids' => $agent->isPigmiEnabled()
                    ? app(CollectionAssignmentService::class)->getAgentAuthorizedSchemeIds($agent)
                    : [],
            ],
            'rejection_reason' => $agent->rejection_reason ?? null,
            'profile_image_url' => $agent->profile_image_url ?? null,
            'place' => $agent->place ?? null,
            'address' => $agent->address ?? null,
            'joining_date' => $agent->joining_date ? $agent->joining_date->toISOString() : now()->toISOString(),
            'rank' => [
                'id' => (int) ($agent->rank?->id ?? 1),
                'name' => (string) ($agent->rank?->name ?? 'Advisor'),
                'code' => (string) ($agent->rank?->code ?? 'ADV'),
                'level' => (int) ($agent->rank?->level ?? $agent->rank?->sort_order ?? 1),
            ],
            'branch' => $agent->branch ? [
                'id' => (int) $agent->branch->id,
                'name' => (string) $agent->branch->name,
                'code' => (string) ($agent->branch->code ?? 'BR'.$agent->branch->id),
                'phone' => $agent->branch->phone ?? null,
                'city' => $agent->branch->city ?? $agent->branch->place ?? null,
            ] : null,
            'parent_agent' => $agent->parentAgent ? [
                'id' => (int) $agent->parentAgent->id,
                'name' => (string) $agent->parentAgent->name,
                'agent_id' => (string) ($agent->parentAgent->agent_id ?? $agent->parentAgent->member_code ?? ''),
                'phone' => $agent->parentAgent->phone ?? null,
                'rank_name' => $agent->parentAgent->rank?->name ?? null,
            ] : null,
            'reporting_staff' => $agent->reportingStaff ? [
                'id' => (int) $agent->reportingStaff->id,
                'name' => (string) $agent->reportingStaff->name,
                'staff_id' => (string) ($agent->reportingStaff->staff_id ?? ''),
                'phone' => $agent->reportingStaff->phone ?? null,
            ] : null,
            'unread_notifications_count' => app(AgentNotificationService::class)->getUnreadCount($agent),
            'share_card' => $agent->isPigmiOnly() ? null : $this->buildShareCardPayload($agent),
            'pigmi_summary' => $this->buildPigmiSummaryPayload($agent),
        ];
    }

    /**
     * Build Pigmi Collection brief for dashboard & profile responses.
     *
     * @return array<string, mixed>
     */
    protected function buildPigmiSummaryPayload(Agent $agent): array
    {
        $usage = app(PigmiCollectionService::class)->getAgentLimitUsage($agent);
        $assignedCount = PigmiCustomerAccount::where('assigned_agent_id', $agent->id)
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->count();

        $pendingCount = PigmiCollection::where('agent_id', $agent->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->count();

        return [
            'pigmi_enabled' => (bool) $usage['is_pigmi_enabled'],
            'is_pigmi_only' => (bool) $usage['is_pigmi_only'],
            'today_verified_amount' => (float) $usage['today_verified_amount'],
            'today_pending_amount' => (float) $usage['today_pending_amount'],
            'month_verified_amount' => (float) $usage['month_verified_amount'],
            'remaining_daily_amount' => $usage['remaining_daily_amount'] !== null ? (float) $usage['remaining_daily_amount'] : null,
            'remaining_monthly_amount' => $usage['remaining_monthly_amount'] !== null ? (float) $usage['remaining_monthly_amount'] : null,
            'remaining_daily_transactions' => $usage['remaining_daily_transactions'] !== null ? (int) $usage['remaining_daily_transactions'] : null,
            'per_transaction_limit' => $usage['per_transaction_limit'] !== null ? (float) $usage['per_transaction_limit'] : null,
            'daily_collection_limit' => $usage['daily_collection_limit'] !== null ? (float) $usage['daily_collection_limit'] : null,
            'assigned_customers_count' => (int) $assignedCount,
            'pending_payments_count' => (int) $pendingCount,
        ];
    }

    /**
     * Build canonical Shareholding Card payload for the authenticated agent.
     *
     * @return array<string, mixed>
     */
    protected function buildShareCardPayload(Agent $agent): array
    {
        $shareAccount = ShareAccount::where('agent_id', $agent->id)->first();
        $approvedTxs = ShareTransaction::where('agent_id', $agent->id)
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->latest('approved_at')
            ->latest('id')
            ->get();
        $pendingCount = ShareTransaction::where('agent_id', $agent->id)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->count();

        $totalShares = (int) ($shareAccount?->total_shares ?? 0);
        $totalAmount = (float) ($shareAccount?->total_amount ?? 0);

        return [
            'has_share_account' => $shareAccount !== null,
            'share_account_number' => $shareAccount?->share_account_number,
            'holder_type' => ShareAccount::HOLDER_AGENT,
            'holder_name' => (string) $agent->name,
            'holder_code' => (string) ($agent->member_code ?? $agent->agent_id ?? ''),
            'status' => (string) ($shareAccount?->status ?? ShareAccount::STATUS_PENDING),
            'total_shares' => $totalShares,
            'share_price' => (float) ($shareAccount?->share_price ?? ShareAccount::SHARE_VALUE),
            'total_share_capital' => $totalAmount,
            'certificates_count' => $approvedTxs->count(),
            'distinctive_ranges' => $approvedTxs->map(fn (ShareTransaction $tx) => $tx->distinctive_range_label)->filter()->values()->all(),
            'latest_certificate_number' => $approvedTxs->first()?->certificate_number,
            'first_allotted_at' => $shareAccount?->first_allotted_at?->toISOString(),
            'last_purchase_at' => $shareAccount?->last_purchase_at?->toISOString(),
            'pending_purchases_count' => (int) $pendingCount,
            'card_url' => URL::temporarySignedRoute('shares.signed.card', now()->addMinutes(30), ['agent' => $agent->id]),
        ];
    }

    /**
     * Build list of approved Share Invoices & Certificates for the agent's profile.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildShareInvoicesPayload(Agent $agent): array
    {
        return ShareTransaction::with(['shareAccount', 'branch:id,name,code', 'approver:id,name'])
            ->where('agent_id', $agent->id)
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->latest('approved_at')
            ->latest('id')
            ->get()
            ->map(function (ShareTransaction $tx) use ($agent): array {
                return [
                    'transaction_id' => (int) $tx->id,
                    'invoice_number' => (string) ($tx->receipt_number ?: $tx->transaction_number),
                    'transaction_number' => (string) $tx->transaction_number,
                    'receipt_number' => $tx->receipt_number,
                    'certificate_number' => $tx->certificate_number,
                    'share_account_number' => (string) ($tx->shareAccount?->share_account_number ?? ''),
                    'purchase_type' => (string) $tx->purchase_type,
                    'shares_count' => (int) $tx->shares_count,
                    'share_price' => (float) $tx->share_price,
                    'amount' => (float) $tx->amount,
                    'amount_in_words' => CurrencyFormatter::toWords((float) $tx->amount, true),
                    'distinctive_range' => $tx->distinctive_range_label,
                    'share_range_from' => $tx->share_range_from,
                    'share_range_to' => $tx->share_range_to,
                    'payment_mode' => (string) $tx->payment_mode,
                    'payment_reference' => $tx->payment_reference,
                    'payment_date' => $tx->payment_date?->toDateString(),
                    'approved_at' => $tx->approved_at?->toISOString(),
                    'approved_by' => $tx->approver?->name,
                    'printable_invoice_url' => URL::temporarySignedRoute('shares.signed.receipt', now()->addMinutes(30), [
                        'shareTransaction' => $tx->id,
                        'agent_id' => $agent->id,
                    ]),
                    'printable_certificate_url' => $tx->certificate_number ? URL::temporarySignedRoute('shares.signed.certificate', now()->addMinutes(30), [
                        'shareTransaction' => $tx->id,
                        'agent_id' => $agent->id,
                    ]) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Format Downline Agent item.
     *
     * @param  array<int, array{id: int, name: string, agent_id: string}>|null  $sponsorMap
     */
    protected function formatDownline(Agent $downline, ?int $depth = null, ?array $sponsorMap = null): array
    {
        $downline->loadMissing(['branch', 'rank']);

        $totalLeads = array_key_exists('leads_count', $downline->getAttributes())
            ? (int) $downline->getAttribute('leads_count')
            : $downline->leads()->count();
        $convertedLeads = array_key_exists('converted_leads_count', $downline->getAttributes())
            ? (int) $downline->getAttribute('converted_leads_count')
            : $downline->leads()->where('status', Lead::STATUS_CONVERTED)->count();
        $totalCollection = array_key_exists('deposits_sum_amount', $downline->getAttributes())
            ? (float) ($downline->getAttribute('deposits_sum_amount') ?? 0)
            : (float) $downline->deposits()->sum('amount');

        $resolvedDepth = $depth ?? 1;
        $sponsor = $sponsorMap[$downline->parent_agent_id] ?? null;

        return [
            'id' => (int) $downline->id,
            'parent_agent_id' => (int) $downline->parent_agent_id,
            'depth' => $resolvedDepth,
            'is_direct' => $resolvedDepth === 1,
            'sponsor_name' => $sponsor['name'] ?? null,
            'sponsor_agent_id' => $sponsor['agent_id'] ?? null,
            'agent_id' => (string) ($downline->agent_id ?? $downline->member_code ?? ''),
            'member_code' => (string) ($downline->member_code ?? $downline->agent_id ?? ''),
            'name' => (string) $downline->name,
            'email' => (string) $downline->email,
            'phone' => (string) $downline->phone,
            'status' => strtolower((string) ($downline->status ?? 'inactive')),
            'rank' => [
                'id' => (int) ($downline->rank?->id ?? 1),
                'name' => (string) ($downline->rank?->name ?? 'Advisor'),
                'code' => (string) ($downline->rank?->code ?? 'ADV'),
                'level' => (int) ($downline->rank?->level ?? $downline->rank?->sort_order ?? 1),
            ],
            'branch' => $downline->branch ? [
                'id' => (int) $downline->branch->id,
                'name' => (string) $downline->branch->name,
                'code' => (string) ($downline->branch->code ?? 'BR'.$downline->branch->id),
            ] : null,
            'place' => $downline->place ?? null,
            'address' => $downline->address ?? null,
            'joining_date' => $downline->joining_date ? $downline->joining_date->toISOString() : now()->toISOString(),
            'profile_image_url' => $downline->profile_image_url ?? null,
            'total_leads_count' => $totalLeads,
            'converted_leads_count' => $convertedLeads,
            'total_collection_amount' => $totalCollection,
        ];
    }

    /**
     * Format Lead model.
     */
    protected function formatLead(Lead $lead): array
    {
        $lead->loadMissing(['branch', 'interestedScheme', 'convertedCustomer', 'deposits.scheme']);

        $deposits = $lead->deposits->map(function ($deposit) {
            $scheme = $deposit->scheme;
            $schemeType = (string) ($scheme?->scheme_type ?? $scheme?->type ?? 'RD');

            return [
                'deposit_id' => (int) $deposit->id,
                'deposit_number' => (string) ($deposit->account_number ?? $deposit->deposit_number ?? 'DEP'.$deposit->id),
                'scheme_name' => (string) ($scheme?->name ?? 'Deposit Scheme'),
                'scheme_type' => strtoupper($schemeType),
                'amount' => (float) ($deposit->amount ?? $deposit->opening_amount ?? 0),
                'status' => (string) ($deposit->status ?? 'ACTIVE'),
                'opened_at' => $deposit->opened_at ? $deposit->opened_at->toISOString() : $deposit->created_at?->toISOString(),
                'maturity_date' => $deposit->maturity_date ? $deposit->maturity_date->toISOString() : null,
            ];
        })->values()->all();

        $resolvedLocation = $lead->address ?? null;

        return [
            'id' => (int) $lead->id,
            'name' => (string) $lead->name,
            'mobile' => (string) ($lead->mobile ?? $lead->phone ?? ''),
            'email' => $lead->email ?? null,
            'address' => $resolvedLocation,
            'city' => $resolvedLocation,
            'location' => $resolvedLocation,
            'branch' => $lead->branch ? [
                'id' => (int) $lead->branch->id,
                'name' => (string) $lead->branch->name,
                'code' => (string) ($lead->branch->code ?? 'BR'.$lead->branch->id),
            ] : null,
            'interested_scheme' => $lead->interestedScheme ? [
                'id' => (int) $lead->interestedScheme->id,
                'name' => (string) $lead->interestedScheme->name,
                'code' => (string) ($lead->interestedScheme->code ?? 'SCH'.$lead->interestedScheme->id),
                'type' => (string) ($lead->interestedScheme->scheme_type ?? $lead->interestedScheme->type ?? 'RD'),
            ] : null,
            'expected_amount' => (float) ($lead->expected_amount ?? 0),
            'status' => (string) ($lead->status ?? 'NEW'),
            'follow_up_date' => $lead->follow_up_date ? $lead->follow_up_date->toISOString() : null,
            'notes' => $lead->notes ?? null,
            'converted_customer' => $lead->convertedCustomer ? [
                'customer_id' => (int) $lead->convertedCustomer->id,
                'customer_code' => (string) ($lead->convertedCustomer->customer_code ?? $lead->convertedCustomer->member_code ?? 'CUST'.$lead->convertedCustomer->id),
                'name' => (string) $lead->convertedCustomer->name,
                'mobile' => (string) ($lead->convertedCustomer->mobile ?? $lead->convertedCustomer->phone ?? ''),
                'kyc_verified_at' => $lead->convertedCustomer->kyc_verified_at ? $lead->convertedCustomer->kyc_verified_at->toISOString() : null,
            ] : null,
            'deposits' => $deposits,
            'created_at' => $lead->created_at ? $lead->created_at->toISOString() : now()->toISOString(),
        ];
    }

    /**
     * Format Commission model with full gap commission metadata and optional rank breakdown.
     */
    protected function formatCommission(Commission $commission, bool $includeBreakdown = false): array
    {
        $commission->loadMissing([
            'deposit.scheme',
            'deposit.customer',
            'scheme',
            'customer',
            'lead',
            'sourceAgent.rank',
            'originalRank',
        ]);

        if ($includeBreakdown) {
            $commission->loadMissing(['rankAllocations.originalRank', 'rankAllocations.recipientAgent.rank']);
        }

        $scheme = $commission->scheme ?? $commission->deposit?->scheme;
        $customerName = $commission->customer?->name ?? $commission->deposit?->customer?->name ?? 'Customer';
        $depositNumber = $commission->deposit
            ? (string) ($commission->deposit->account_number ?? $commission->deposit->deposit_number ?? 'DEP'.$commission->deposit_id)
            : ($commission->deposit_id ? 'DEP'.$commission->deposit_id : null);
        $sourceLead = $commission->lead ?? ($commission->deposit?->relationLoaded('lead') ? $commission->deposit->lead : null);

        $isGap = $commission->isGap();
        $allocationType = $isGap
            ? Commission::ALLOCATION_GAP
            : ($commission->is_override ? Commission::ALLOCATION_OVERRIDE : Commission::ALLOCATION_DIRECT);

        $referenceNumber = $depositNumber;
        if ($referenceNumber === null && ! $commission->lead_id) {
            $pigmiAlloc = CommissionRankAllocation::where('commission_ledger_id', $commission->id)
                ->where('source_type', CommissionRankAllocation::SOURCE_PIGMI_COLLECTION)
                ->first(['source_id']);
            if ($pigmiAlloc) {
                $pigmiCol = PigmiCollection::with('pigmiCustomerAccount:id,pigmi_account_number')
                    ->find($pigmiAlloc->source_id, ['id', 'collection_number', 'pigmi_customer_account_id']);
                $referenceNumber = $pigmiCol?->pigmiCustomerAccount?->pigmi_account_number
                    ?? $pigmiCol?->collection_number
                    ?? 'PIGMI-'.$pigmiAlloc->source_id;
            }
        }

        $payload = [
            'id' => (int) $commission->id,
            'commission_number' => (string) ($commission->commission_number ?? $commission->commission_id ?? 'COM'.$commission->id),
            'deposit_number' => $referenceNumber ?? 'LEAD-'.($commission->lead_id ?? $commission->id),
            'customer_or_lead_name' => (string) $customerName,
            'scheme' => [
                'id' => (int) ($scheme?->id ?? 1),
                'name' => (string) ($scheme?->name ?? 'Standard Scheme'),
                'code' => (string) ($scheme?->code ?? 'SCH1'),
                'type' => (string) ($scheme?->scheme_type ?? $scheme?->type ?? 'RD'),
            ],
            'commission_type' => (string) ($commission->commission_type ?? Commission::TYPE_REGULAR),
            'allocation_type' => $allocationType,
            'is_gap' => $isGap,
            'is_override' => (bool) ($commission->is_override ?? false),
            'payout_year' => (int) ($commission->payout_year ?? 1),
            'base_amount' => (float) ($commission->base_amount ?? 0),
            'rate_percentage' => (float) ($commission->rate ?? $commission->commission_rate ?? 0),
            'commission_amount' => (float) ($commission->commission_amount ?? $commission->calculated_amount ?? 0),
            'status' => strtoupper((string) ($commission->status ?? 'PENDING')),
            'period' => (string) ($commission->period ?? now()->format('Y-m')),
            'transaction_date' => $commission->transaction_date ? $commission->transaction_date->toDateString() : ($commission->created_at?->toDateString()),
            'originating_member' => $commission->sourceAgent ? [
                'id' => (int) $commission->sourceAgent->id,
                'name' => (string) $commission->sourceAgent->name,
                'member_code' => (string) ($commission->sourceAgent->member_code ?? $commission->sourceAgent->agent_id ?? ''),
                'rank_name' => $commission->sourceAgent->rank?->name,
            ] : null,
            'source_lead' => $sourceLead ? [
                'id' => (int) $sourceLead->id,
                'name' => (string) $sourceLead->name,
                'status' => (string) $sourceLead->status,
            ] : null,
            'original_rank' => ($commission->original_rank_level !== null || $commission->originalRank) ? [
                'id' => $commission->original_rank_id ? (int) $commission->original_rank_id : null,
                'level' => $commission->original_rank_level !== null ? (int) $commission->original_rank_level : (int) ($commission->originalRank?->level ?? 0),
                'name' => (string) ($commission->original_rank_name ?? $commission->originalRank?->name ?? ''),
            ] : null,
            'recipient_rank' => $commission->recipient_rank_level !== null ? [
                'level' => (int) $commission->recipient_rank_level,
                'name' => (string) ($commission->recipient_rank_name ?? ''),
            ] : null,
            'missing_ranks' => is_array($commission->missing_ranks) ? array_values($commission->missing_ranks) : [],
            'missing_ranks_summary' => $commission->getMissingRanksSummary(),
            'is_cumulative_direct' => ($directComponentSummary = $commission->getDirectComponentSummary())['is_cumulative'],
            'direct_components_summary' => $directComponentSummary['ranks_summary'],
            'direct_components' => $directComponentSummary['components'],
            'allocation_reason' => $commission->allocation_reason,
            'approved_at' => $commission->approved_at ? $commission->approved_at->toISOString() : null,
            'payment_date' => $commission->payment_date ? $commission->payment_date->toISOString() : null,
            'payment_method' => $commission->payment_method ?? null,
            'payment_reference' => $commission->payment_reference ?? null,
            'reference_number' => $commission->reference_number ?? $commission->payment_reference ?? null,
            'payment_notes' => $commission->payment_notes ?? $commission->payout_remarks ?? $commission->notes ?? null,
            'rejection_reason' => $commission->rejection_reason ?? null,
            'created_at' => $commission->created_at ? $commission->created_at->toISOString() : now()->toISOString(),
        ];

        if ($includeBreakdown) {
            $payload['rank_allocations'] = $commission->rankAllocations->map(function ($alloc): array {
                return [
                    'id' => (int) $alloc->id,
                    'original_rank_id' => $alloc->original_rank_id ? (int) $alloc->original_rank_id : null,
                    'original_rank_level' => (int) $alloc->original_rank_level,
                    'original_rank_name' => (string) $alloc->original_rank_name,
                    'recipient_rank_level' => (int) $alloc->recipient_rank_level,
                    'recipient_rank_name' => (string) $alloc->recipient_rank_name,
                    'is_gap' => (bool) $alloc->is_gap,
                    'base_amount' => (float) $alloc->base_amount,
                    'rate_percentage' => (float) $alloc->rate,
                    'allocated_amount' => (float) $alloc->allocated_amount,
                    'status' => (string) $alloc->status,
                    'allocation_reason' => $alloc->allocation_reason,
                ];
            })->values()->all();
        }

        return $payload;
    }

    /**
     * Format PaginationMeta structure.
     */
    protected function formatPaginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => (int) $paginator->currentPage(),
            'last_page' => (int) $paginator->lastPage(),
            'per_page' => (int) $paginator->perPage(),
            'total' => (int) $paginator->total(),
        ];
    }

    /**
     * Normalize string-encoded booleans and JSON arrays submitted via multipart/form-data.
     *
     * @param  array<int, string>  $booleanFields
     * @param  array<int, string>  $arrayFields
     */
    protected function normalizeMultipartInputs(
        Request $request,
        array $booleanFields = [],
        array $arrayFields = []
    ): void {
        foreach ($booleanFields as $boolField) {
            if ($request->has($boolField) && is_string($request->input($boolField))) {
                $parsed = filter_var($request->input($boolField), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $request->merge([$boolField => $parsed]);
                }
            }
        }

        foreach ($arrayFields as $arrayField) {
            if ($request->has($arrayField) && is_string($request->input($arrayField))) {
                $decoded = json_decode($request->input($arrayField), true);
                if (is_array($decoded)) {
                    $request->merge([$arrayField => $decoded]);
                }
            }
        }
    }
}
