<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentCashSettlement;
use App\Models\AuditLog;
use App\Models\CollectionAssignmentHistory;
use App\Models\CollectionCustomerAssignment;
use App\Models\Customer;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\PigmiCollection;
use App\Services\CollectionAssignmentService;
use App\Services\DepositSchemeCollectionService;
use App\Services\PigmiCollectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id) : null;
    }

    private function authorizeBranchScope(?int $branchId): void
    {
        $restricted = $this->getRestrictedBranchId();
        if ($restricted !== null && $branchId !== null && (int) $branchId !== $restricted) {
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
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $this->depositCollectionService->verifySubmission($submission, $request->user(), $request->input('verification_remarks'));

        return back()->with('success', "Deposit collection [{$submission->collection_number}] verified and posted to deposit ledger.");
    }

    public function rejectDepositSubmission(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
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
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->depositCollectionService->reverseSubmission($submission, $request->user(), $validated['reversal_reason']);

        return back()->with('success', "Deposit collection [{$submission->collection_number}] reversed cleanly.");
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

        $agentSummaries = $agents->map(function (Agent $agent): array {
            $pigmiCash = (float) PigmiCollection::where('agent_id', $agent->id)
                ->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->sum('amount');

            $depositCash = (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->where('payment_method', DepositCollectionSubmission::METHOD_CASH)
                ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
                ->sum('amount');

            $totalCollected = round($pigmiCash + $depositCash, 2);
            $totalSettled = round((float) AgentCashSettlement::where('agent_id', $agent->id)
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
        $validated = $request->validate([
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'settled_amount' => ['required', 'numeric', 'min:1'],
            'settlement_date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $agent = Agent::findOrFail((int) $validated['agent_id']);
        $this->authorizeBranchScope($agent->branch_id);

        DB::transaction(function () use ($agent, $validated, $request): void {
            $settlement = AgentCashSettlement::create([
                'settlement_number' => 'STL-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'agent_id' => $agent->id,
                'branch_id' => $agent->branch_id,
                'settlement_date' => $validated['settlement_date'],
                'cash_collected_amount' => $validated['settled_amount'],
                'settled_amount' => $validated['settled_amount'],
                'status' => AgentCashSettlement::STATUS_SETTLED,
                'reference_number' => $validated['reference_number'] ?? null,
                'received_by' => $request->user()?->id,
                'settled_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]);

            AuditLog::record(
                event: 'agent_cash_settled',
                description: 'Settled ₹'.number_format((float) $validated['settled_amount'], 2)." cash for agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $settlement,
                newValues: $settlement->only(['settlement_number', 'agent_id', 'settled_amount', 'settlement_date']),
                amount: (float) $validated['settled_amount'],
                branchId: $agent->branch_id,
                user: $request->user()
            );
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
