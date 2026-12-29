<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentCashSettlement;
use App\Models\AgentNotification;
use App\Models\AuditLog;
use App\Models\CollectionAssignmentHistory;
use App\Models\CollectionCustomerAssignment;
use App\Models\Customer;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Models\PigmiCollection;
use App\Services\AgentNotificationService;
use App\Services\CollectionAssignmentService;
use App\Services\DepositSchemeCollectionService;
use App\Services\MailDeliveryService;
use App\Services\PigmiCollectionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PigmiOperationsController extends Controller
{
    public function __construct(
        private readonly CollectionAssignmentService $assignmentService,
        private readonly DepositSchemeCollectionService $depositCollectionService,
        private readonly PigmiCollectionService $pigmiService,
    ) {}

    private function getRestrictedBranchId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return null;
        }
        if ($user && $user->isBranchAdmin() && ! $user->branch_id) {
            abort(403, 'Access denied: No branch assigned to your account.');
        }

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id) : null;
    }

    private function authorizeStaffPermission(string ...$slugs): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }
        if ($user->isAdmin()) {
            return;
        }
        foreach ($slugs as $slug) {
            if ($user->hasPermission($slug)) {
                return;
            }
        }

        abort(403, 'Access denied: Required Pigmi collection privileges are missing.');
    }

    private function authorizeBranchScope(?int $branchId): void
    {
        $restricted = $this->getRestrictedBranchId();
        if ($restricted !== null && ($branchId === null || (int) $branchId !== $restricted)) {
            abort(403, 'Unauthorized access: You are restricted to your assigned branch.');
        }
    }

    private function ensureSuperAdmin(): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Access denied. Only Super Admin can manage customer assignments.');
        }
    }

    /**
     * Super Admin — Customer & Deposit Account Assignment Workbench.
     */
    public function assignments(Request $request): View
    {
        $this->ensureSuperAdmin();

        $agents = Agent::with('pigmiSetting')
            ->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_enabled', true))
            ->active()
            ->orderBy('name')
            ->get();

        $schemes = DepositScheme::where('status', DepositScheme::STATUS_ACTIVE)->orderBy('name')->get();

        $query = Customer::with([
            'branch:id,name',
            'pigmiAccount.assignedAgent:id,name,agent_id',
            'deposits.scheme:id,name,code',
        ])->where('status', Customer::STATUS_ACTIVE);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('customer_number', 'like', "%{$term}%")
                    ->orWhere('mobile', 'like', "%{$term}%");
            });
        }

        if ($request->filled('scheme_id')) {
            $schemeId = (int) $request->input('scheme_id');
            $query->whereHas('deposits', fn ($dq) => $dq->where('deposit_scheme_id', $schemeId));
        }

        if ($request->filled('agent_id')) {
            $agentId = (int) $request->input('agent_id');
            $query->where(function ($q) use ($agentId): void {
                $q->whereHas('pigmiAccount', fn ($pq) => $pq->where('assigned_agent_id', $agentId))
                    ->orWhereIn('id', CollectionCustomerAssignment::where('agent_id', $agentId)->where('is_active', true)->pluck('customer_id'));
            });
        }

        if ($request->filled('assignment_status')) {
            $status = (string) $request->input('assignment_status');
            $assignedCustomerIds = CollectionCustomerAssignment::where('is_active', true)->pluck('customer_id')->unique()->all();
            if ($status === 'assigned') {
                $query->where(function ($q) use ($assignedCustomerIds): void {
                    $q->whereIn('id', $assignedCustomerIds)
                        ->orWhereHas('pigmiAccount', fn ($pq) => $pq->whereNotNull('assigned_agent_id'));
                });
            } elseif ($status === 'unassigned') {
                $query->whereNotIn('id', $assignedCustomerIds)
                    ->whereDoesntHave('pigmiAccount', fn ($pq) => $pq->whereNotNull('assigned_agent_id'));
            }
        }

        $customers = $query->orderByDesc('id')->paginate(20)->withQueryString();

        $activeAssignments = CollectionCustomerAssignment::with('agent:id,name,agent_id')
            ->whereIn('customer_id', $customers->pluck('id'))
            ->where('is_active', true)
            ->get()
            ->groupBy('customer_id');

        $histories = CollectionAssignmentHistory::with(['customer:id,name,customer_number', 'previousAgent:id,name,agent_id', 'newAgent:id,name,agent_id', 'performedBy:id,name'])
            ->latest('id')
            ->limit(25)
            ->get();

        return view('admin.pigmi.assignments', compact('customers', 'agents', 'schemes', 'activeAssignments', 'histories'));
    }

    public function assignCustomer(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'assign_all' => ['nullable', 'boolean'],
            'assign_pigmi' => ['nullable', 'boolean'],
            'deposit_ids' => ['nullable', 'array'],
            'deposit_ids.*' => ['integer', 'exists:deposits,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $customer = Customer::findOrFail((int) $validated['customer_id']);
        $agent = Agent::findOrFail((int) $validated['agent_id']);

        $this->assignmentService->assignCustomerToAgent($customer, $agent, [
            'assign_all' => $request->boolean('assign_all', true),
            'assign_pigmi' => $request->boolean('assign_pigmi', false),
            'deposit_ids' => $validated['deposit_ids'] ?? [],
            'reason' => $validated['reason'] ?? null,
        ], $request->user());

        return back()->with('success', "Customer '{$customer->name}' assigned to agent '{$agent->name}'.");
    }

    public function bulkAssignCustomers(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $validated = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['integer', 'exists:customers,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $agent = Agent::findOrFail((int) $validated['agent_id']);
        $count = $this->assignmentService->bulkAssignCustomers(
            $validated['customer_ids'],
            $agent,
            $validated['reason'] ?? 'Bulk assignment by Super Admin',
            $request->user()
        );

        return back()->with('success', "Assigned {$count} customer(s) to agent '{$agent->name}'.");
    }

    public function removeAssignment(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'deposit_id' => ['nullable', 'integer', 'exists:deposits,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $customer = Customer::findOrFail((int) $validated['customer_id']);
        $this->assignmentService->removeCustomerAssignment(
            $customer,
            $validated['agent_id'] ?? null,
            $validated['deposit_id'] ?? null,
            $validated['reason'] ?? 'Removed by Super Admin',
            $request->user()
        );

        return back()->with('success', "Assignment removed for '{$customer->name}'. Agent access revoked immediately.");
    }

    /**
     * Deposit Scheme Submission Verification, Rejection & Reversal.
     */
    public function verifyDepositSubmission(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $this->authorizeStaffPermission('verify-pigmi-payments');
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $this->depositCollectionService->verifySubmission($submission, $request->user(), $request->input('verification_remarks'));

        return back()->with('success', "Deposit collection [{$submission->collection_number}] verified and posted to deposit ledger.");
    }

    public function rejectDepositSubmission(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $this->authorizeStaffPermission('verify-pigmi-payments');
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->depositCollectionService->rejectSubmission($submission, $request->user(), $validated['rejection_reason']);

        return back()->with('success', "Deposit collection [{$submission->collection_number}] rejected.");
    }

    public function reversePigmiCollection(Request $request, PigmiCollection $pigmiCollection): RedirectResponse
    {
        $this->authorizeStaffPermission('verify-pigmi-payments');
        $pigmiCollection->loadMissing('pigmiCustomerAccount');
        $this->authorizeBranchScope($pigmiCollection->branch_id ?? $pigmiCollection->pigmiCustomerAccount?->branch_id);

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->pigmiService->reverseCollection($pigmiCollection, $request->user(), $validated['reversal_reason']);

        return back()->with('success', "Pigmi collection [{$pigmiCollection->collection_number}] reversed cleanly.");
    }

    public function reverseDepositSubmission(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $this->authorizeStaffPermission('verify-pigmi-payments');
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->depositCollectionService->reverseSubmission($submission, $request->user(), $validated['reversal_reason']);

        return back()->with('success', "Deposit collection [{$submission->collection_number}] reversed cleanly.");
    }

    public function sendDepositSubmissionEmail(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $this->authorizeStaffPermission('verify-pigmi-payments');
        $submission->loadMissing(['deposit', 'customer']);
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $log = app(MailDeliveryService::class)->sendDepositCollectionReceipt(
            submission: $submission,
            recipientEmail: $validated['email'] ?? null,
            customMessage: $validated['custom_message'] ?? null,
            triggerType: MailDeliveryLog::TRIGGER_MANUAL,
            actor: $request->user(),
            throwOnFailure: true,
        );

        return back()->with('success', "Deposit collection receipt sent to {$log?->recipient_email}.");
    }

    /**
     * Agent Cash Collection & Settlement Management.
     */
    public function settlements(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $agents = Agent::with('pigmiSetting')
            ->whereHas('pigmiSetting')
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $agentSummaries = $agents->map(function (Agent $agent) use ($restrictedBranchId): array {
            $pigmiCash = (float) PigmiCollection::where('agent_id', $agent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->sum('amount');

            $depositCash = (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('payment_method', DepositCollectionSubmission::METHOD_CASH)
                ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
                ->sum('amount');

            $totalCollected = round($pigmiCash + $depositCash, 2);
            $totalSettled = round((float) AgentCashSettlement::where('agent_id', $agent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('status', AgentCashSettlement::STATUS_SETTLED)
                ->sum('settled_amount'), 2);

            return [
                'agent' => $agent,
                'total_cash_collected' => $totalCollected,
                'total_settled' => $totalSettled,
                'pending_settlement' => max(0.00, round($totalCollected - $totalSettled, 2)),
            ];
        });

        $settlements = AgentCashSettlement::with(['agent:id,name,agent_id', 'receivedBy:id,name'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->latest('id')
            ->paginate(20);

        return view('admin.pigmi.settlements', compact('agentSummaries', 'settlements', 'agents'));
    }

    public function storeSettlement(Request $request): RedirectResponse
    {
        $this->authorizeStaffPermission('create-settlements', 'verify-pigmi-payments');

        $validated = $request->validate([
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'settled_amount' => ['required', 'numeric', 'min:0.01'],
            'settlement_date' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $restrictedBranchId = $this->getRestrictedBranchId();
        $agent = Agent::findOrFail((int) $validated['agent_id']);
        $this->authorizeBranchScope($agent->branch_id);

        DB::transaction(function () use ($agent, $validated, $request, $restrictedBranchId): void {
            // Lock the agent row first to serialize concurrent settlements even when 0 settlement rows exist.
            $lockedAgent = Agent::where('id', $agent->id)->lockForUpdate()->firstOrFail();
            $this->authorizeBranchScope($lockedAgent->branch_id);

            $pigmiCash = (float) PigmiCollection::where('agent_id', $lockedAgent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->sum('amount');

            $depositCash = (float) DepositCollectionSubmission::where('agent_id', $lockedAgent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('payment_method', DepositCollectionSubmission::METHOD_CASH)
                ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
                ->sum('amount');

            $totalCollected = round($pigmiCash + $depositCash, 2);
            $totalSettled = round((float) AgentCashSettlement::where('agent_id', $lockedAgent->id)
                ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
                ->where('status', AgentCashSettlement::STATUS_SETTLED)
                ->lockForUpdate()
                ->sum('settled_amount'), 2);
            $pendingSettlement = round($totalCollected - $totalSettled, 2);
            $settledAmount = round((float) $validated['settled_amount'], 2);

            if ($pendingSettlement <= 0) {
                throw ValidationException::withMessages([
                    'settled_amount' => 'No pending unsettled cash balance is available for this agent'
                        .($pendingSettlement < 0 ? ' (net balance is negative after reversal: ₹'.number_format($pendingSettlement, 2).').' : '.'),
                ]);
            }

            if ($settledAmount > $pendingSettlement) {
                throw ValidationException::withMessages([
                    'settled_amount' => 'Settlement amount (₹'.number_format($settledAmount, 2).') exceeds pending unsettled cash balance (₹'.number_format($pendingSettlement, 2).').',
                ]);
            }

            $settlement = null;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $candidateNumber = 'STL-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));
                try {
                    $settlement = DB::transaction(fn () => AgentCashSettlement::create([
                        'settlement_number' => $candidateNumber,
                        'agent_id' => $lockedAgent->id,
                        'branch_id' => $lockedAgent->branch_id ?? $restrictedBranchId,
                        'settlement_date' => $validated['settlement_date'],
                        'cash_collected_amount' => $totalCollected,
                        'settled_amount' => $settledAmount,
                        'status' => AgentCashSettlement::STATUS_SETTLED,
                        'reference_number' => $validated['reference_number'] ?? null,
                        'received_by' => $request->user()?->id,
                        'settled_at' => now(),
                        'notes' => $validated['notes'] ?? null,
                    ]));
                    break;
                } catch (QueryException $e) {
                    $msg = strtolower($e->getMessage());
                    $isUnique = ($e->errorInfo[0] ?? '') === '23000'
                        || ($e->errorInfo[0] ?? '') === '23505'
                        || (int) ($e->errorInfo[1] ?? 0) === 1062
                        || (int) ($e->errorInfo[1] ?? 0) === 19
                        || str_contains($msg, 'unique constraint')
                        || str_contains($msg, 'duplicate entry');
                    if (! $isUnique || ! str_contains($msg, 'settlement_number') || $attempt === 4) {
                        throw $e;
                    }
                }
            }

            AuditLog::record(
                event: 'agent_cash_settled',
                description: 'Settled ₹'.number_format($settledAmount, 2)." cash for agent [{$lockedAgent->name}] ({$lockedAgent->agent_id}).",
                auditable: $settlement,
                newValues: $settlement->only(['settlement_number', 'agent_id', 'cash_collected_amount', 'settled_amount', 'settlement_date']),
                amount: $settledAmount,
                branchId: $settlement->branch_id,
                user: $request->user()
            );

            try {
                app(AgentNotificationService::class)->notify(
                    agent: $lockedAgent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'agent_cash_settled',
                    title: 'Cash Handover Settled (₹'.number_format($settledAmount, 2).')',
                    body: "Settlement #{$settlement->settlement_number} recorded on {$settlement->settlement_date?->toDateString()}."
                        .($settlement->reference_number ? " Ref: {$settlement->reference_number}." : ''),
                    entityType: AgentCashSettlement::class,
                    entityId: $settlement->id,
                    linkRoute: '/pigmi',
                    webLink: route('agent.pigmi.dashboard'),
                    meta: AgentCashSettlement::STATUS_SETTLED,
                    performedBy: $request->user()
                );
            } catch (\Throwable $e) {
                Log::warning("Cash settlement notification error for agent {$lockedAgent->id}: {$e->getMessage()}");
            }
        });

        return back()->with('success', "Cash settlement recorded for agent '{$agent->name}'.");
    }

    /**
     * Financial Audit Logs for Pigmi & Deposit Collections.
     */
    public function auditLogs(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = AuditLog::with(['user:id,name', 'branch:id,name'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->where(function ($q): void {
                $q->where('event', 'like', 'pigmi%')
                    ->orWhere('event', 'like', 'deposit_collection%')
                    ->orWhere('event', 'like', 'collection_customer%')
                    ->orWhere('event', 'agent_cash_settled');
            });

        if ($request->filled('event')) {
            $query->where('event', (string) $request->input('event'));
        }

        $logs = $query->latest('id')->paginate(30)->withQueryString();

        return view('admin.pigmi.audit-logs', compact('logs'));
    }
}
