<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\ShareManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShareController extends Controller
{
    public function __construct(
        protected ShareManagementService $shareService
    ) {}

    protected function getRestrictedBranchId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return null;
        }
        if ($user && $user->isBranchAdmin()) {
            return $user->branch_id;
        }

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id) : null;
    }

    protected function authorizeShareScope(?int $branchId, ?string $holderType = null): void
    {
        $restricted = $this->getRestrictedBranchId();
        if ($restricted === null) {
            return;
        }

        if ($branchId === null && $holderType === ShareAccount::HOLDER_AGENT) {
            return;
        }

        if ((int) $branchId !== (int) $restricted) {
            abort(403, 'Unauthorized access: You are restricted to your assigned branch.');
        }
    }

    protected function authorizePermission(string ...$slugs): void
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

        abort(403, 'Access denied: Required share management privileges are missing.');
    }

    /**
     * Shareholder directory & individual balances.
     */
    public function index(Request $request): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');

        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = ShareAccount::with(['agent:id,name,agent_id,member_code,phone,branch_id', 'customer:id,name,customer_number,mobile,branch_id', 'branch:id,name,code', 'introducedByAgent:id,name,agent_id'])
            ->withCount('transactions');

        if ($restrictedBranchId !== null) {
            $query->where(function ($q) use ($restrictedBranchId): void {
                $q->where('branch_id', $restrictedBranchId)
                    ->orWhere(function ($sub): void {
                        $sub->where('holder_type', ShareAccount::HOLDER_AGENT)
                            ->whereNull('branch_id');
                    });
            });
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('holder_type')) {
            $query->ofType((string) $request->input('holder_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        $accounts = $query->orderByDesc('total_shares')->orderByDesc('id')->paginate(15)->withQueryString();

        // Summary KPIs scoped by branch
        $kpiAccountBase = ShareAccount::query()
            ->when($restrictedBranchId !== null, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)
                        ->orWhere(fn ($s) => $s->where('holder_type', ShareAccount::HOLDER_AGENT)->whereNull('branch_id'));
                });
            })
            ->where('total_shares', '>', 0);

        $pendingTxBase = ShareTransaction::query()
            ->when($restrictedBranchId !== null, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)
                        ->orWhere(fn ($s) => $s->where('holder_type', ShareAccount::HOLDER_AGENT)->whereNull('branch_id'));
                });
            })
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED]);

        $summary = [
            'total_shareholders' => (clone $kpiAccountBase)->count(),
            'agent_shareholders' => (clone $kpiAccountBase)->where('holder_type', ShareAccount::HOLDER_AGENT)->count(),
            'customer_shareholders' => (clone $kpiAccountBase)->where('holder_type', ShareAccount::HOLDER_CUSTOMER)->count(),
            'total_approved_shares' => (int) (clone $kpiAccountBase)->sum('total_shares'),
            'total_share_capital' => (float) (clone $kpiAccountBase)->sum('total_amount'),
            'pending_purchases_count' => (clone $pendingTxBase)->count(),
            'pending_purchases_amount' => (float) (clone $pendingTxBase)->sum('amount'),
        ];

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        return view('admin.shares.index', compact('accounts', 'summary', 'branches', 'restrictedBranchId'));
    }

    /**
     * All share purchase transactions & verification/approval queue.
     */
    public function transactions(Request $request): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');

        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = ShareTransaction::with([
            'shareAccount',
            'agent:id,name,agent_id,member_code,phone',
            'customer:id,name,customer_number,mobile',
            'branch:id,name,code',
            'creator:id,name',
            'verifier:id,name',
            'approver:id,name',
        ]);

        if ($restrictedBranchId !== null) {
            $query->where(function ($q) use ($restrictedBranchId): void {
                $q->where('branch_id', $restrictedBranchId)
                    ->orWhere(fn ($sub) => $sub->where('holder_type', ShareAccount::HOLDER_AGENT)->whereNull('branch_id'));
            });
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('holder_type')) {
            $query->where('holder_type', strtoupper((string) $request->input('holder_type')));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        if ($request->filled('payment_mode')) {
            $query->where('payment_mode', strtoupper((string) $request->input('payment_mode')));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('payment_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('payment_date', '<=', $request->input('to_date'));
        }

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        $transactions = $query->orderByDesc('id')->paginate(15)->withQueryString();

        $statusQuery = ShareTransaction::query()
            ->when($restrictedBranchId !== null, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)
                        ->orWhere(fn ($s) => $s->where('holder_type', ShareAccount::HOLDER_AGENT)->whereNull('branch_id'));
                });
            });

        $counts = [
            'pending_verification' => (clone $statusQuery)->where('status', ShareTransaction::STATUS_PENDING_VERIFICATION)->count(),
            'verified' => (clone $statusQuery)->where('status', ShareTransaction::STATUS_VERIFIED)->count(),
            'approved' => (clone $statusQuery)->where('status', ShareTransaction::STATUS_APPROVED)->count(),
            'rejected' => (clone $statusQuery)->where('status', ShareTransaction::STATUS_REJECTED)->count(),
        ];

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        return view('admin.shares.transactions', compact('transactions', 'counts', 'branches', 'restrictedBranchId'));
    }

    /**
     * Share purchase & allocation form.
     */
    public function create(Request $request): View
    {
        $this->authorizePermission('create-shares', 'manage-shares');

        $restrictedBranchId = $this->getRestrictedBranchId();

        $agentQuery = Agent::normalAgents()->active()
            ->with(['branch:id,name,code', 'rank:id,name', 'shareAccount'])
            ->withCount([
                'shareTransactions as pending_initial_count' => fn ($q) => $q
                    ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
                    ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED]),
            ])
            ->orderBy('name');
        if ($restrictedBranchId !== null) {
            $agentQuery->where(function ($q) use ($restrictedBranchId): void {
                $q->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
            });
        }
        $agents = $agentQuery->get();

        $customerQuery = Customer::where('status', Customer::STATUS_ACTIVE)
            ->with(['branch:id,name,code', 'agent:id,name,agent_id', 'shareAccount'])
            ->withCount([
                'shareTransactions as pending_initial_count' => fn ($q) => $q
                    ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
                    ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED]),
            ])
            ->orderBy('name');
        if ($restrictedBranchId !== null) {
            $customerQuery->where('branch_id', $restrictedBranchId);
        }
        $customers = $customerQuery->get();

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $preselectedType = strtoupper((string) $request->query('holder_type', ShareAccount::HOLDER_AGENT));
        if (! in_array($preselectedType, [ShareAccount::HOLDER_AGENT, ShareAccount::HOLDER_CUSTOMER], true)) {
            $preselectedType = ShareAccount::HOLDER_AGENT;
        }
        $preselectedId = $request->query('holder_id');

        if ($request->filled('share_account_id')) {
            $preAccount = ShareAccount::find((int) $request->query('share_account_id'));
            if ($preAccount) {
                $preselectedType = $preAccount->holder_type;
                $preselectedId = $preAccount->holder_type === ShareAccount::HOLDER_AGENT
                    ? $preAccount->agent_id
                    : $preAccount->customer_id;
            }
        }

        return view('admin.shares.create', compact(
            'agents',
            'customers',
            'branches',
            'restrictedBranchId',
            'preselectedType',
            'preselectedId'
        ));
    }

    /**
     * AJAX lookup for holder current share balance & minimum requirement.
     */
    public function holderSummary(Request $request): JsonResponse
    {
        $this->authorizePermission('view-shares', 'create-shares', 'manage-shares');

        $holderType = strtoupper(trim((string) $request->query('holder_type', '')));
        $holderId = (int) $request->query('holder_id', 0);

        if (! in_array($holderType, [ShareAccount::HOLDER_AGENT, ShareAccount::HOLDER_CUSTOMER], true) || $holderId <= 0) {
            return response()->json(['found' => false]);
        }

        if ($holderType === ShareAccount::HOLDER_AGENT) {
            $holder = Agent::find($holderId);
            if (! $holder) {
                return response()->json(['found' => false]);
            }
            $this->authorizeShareScope($holder->branch_id, ShareAccount::HOLDER_AGENT);
        } else {
            $holder = Customer::find($holderId);
            if (! $holder) {
                return response()->json(['found' => false]);
            }
            $this->authorizeShareScope($holder->branch_id, ShareAccount::HOLDER_CUSTOMER);
        }

        $account = ShareAccount::when(
            $holderType === ShareAccount::HOLDER_AGENT,
            fn ($q) => $q->where('agent_id', $holderId),
            fn ($q) => $q->where('customer_id', $holderId)
        )->first();

        $totalShares = (int) ($account?->total_shares ?? 0);
        $hasApproved = $totalShares > 0;
        $minShares = $hasApproved ? 1 : ShareAccount::minimumInitialSharesFor($holderType);
        $hasPendingInitial = ! $hasApproved && $account !== null && ShareTransaction::where('share_account_id', $account->id)
            ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->exists();

        return response()->json([
            'found' => true,
            'holder_type' => $holderType,
            'share_account_number' => $account?->share_account_number,
            'account_status' => $account?->status ?? ShareAccount::STATUS_PENDING,
            'total_shares' => $totalShares,
            'total_amount' => (float) ($account?->total_amount ?? 0),
            'purchase_type' => $hasApproved ? ShareTransaction::PURCHASE_ADDITIONAL : ShareTransaction::PURCHASE_INITIAL,
            'minimum_shares' => $minShares,
            'minimum_amount' => $minShares * ShareAccount::SHARE_VALUE,
            'share_price' => ShareAccount::SHARE_VALUE,
            'has_pending_initial' => $hasPendingInitial,
        ]);
    }

    /**
     * Store a new share purchase and payment.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizePermission('create-shares', 'manage-shares');

        $restrictedBranchId = $this->getRestrictedBranchId();

        $request->merge([
            'holder_type' => strtoupper(trim((string) $request->input('holder_type', ''))),
            'payment_mode' => strtoupper(trim((string) $request->input('payment_mode', ''))),
        ]);

        $validated = $request->validate([
            'holder_type' => ['required', Rule::in([ShareAccount::HOLDER_AGENT, ShareAccount::HOLDER_CUSTOMER])],
            'holder_id' => ['required', 'integer', 'min:1'],
            'shares_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'payment_mode' => ['required', Rule::in(ShareTransaction::PAYMENT_MODES)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_date' => ['required', 'date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        // Enforce branch restriction on target shareholder before creating
        if ($restrictedBranchId !== null) {
            if ($validated['holder_type'] === ShareAccount::HOLDER_CUSTOMER) {
                $customer = Customer::find((int) $validated['holder_id']);
                if ($customer) {
                    $this->authorizeShareScope($customer->branch_id, ShareAccount::HOLDER_CUSTOMER);
                }
            } else {
                $agent = Agent::find((int) $validated['holder_id']);
                if ($agent) {
                    $this->authorizeShareScope($agent->branch_id, ShareAccount::HOLDER_AGENT);
                }
            }
            $validated['branch_id'] = $restrictedBranchId;
        }

        try {
            $transaction = $this->shareService->recordSharePurchase($validated, $request->user());
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('admin.shares.transactions.show', $transaction)
            ->with('success', "Share purchase '{$transaction->transaction_number}' ({$transaction->shares_count} shares, ₹".number_format((float) $transaction->amount, 2).") recorded. Receipt: {$transaction->receipt_number}.");
    }

    /**
     * Show individual shareholding ledger and full history.
     */
    public function show(ShareAccount $shareAccount): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');
        $this->authorizeShareScope($shareAccount->branch_id, $shareAccount->holder_type);

        $shareAccount->load([
            'agent.rank',
            'agent.branch',
            'customer.branch',
            'customer.agent',
            'branch',
            'introducedByAgent',
            'creator',
            'transactions.creator',
            'transactions.verifier',
            'transactions.approver',
            'transactions.rejecter',
        ]);

        return view('admin.shares.show', compact('shareAccount'));
    }

    /**
     * Show share transaction detail & verification/approval actions.
     */
    public function showTransaction(ShareTransaction $shareTransaction): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        $shareTransaction->load([
            'shareAccount',
            'agent.rank',
            'customer',
            'branch',
            'creator',
            'verifier',
            'approver',
            'rejecter',
            'auditLogs.user',
        ]);

        return view('admin.shares.transaction-show', compact('shareTransaction'));
    }

    /**
     * Verify share payment (Level 1).
     */
    public function verify(Request $request, ShareTransaction $shareTransaction): RedirectResponse
    {
        $this->authorizePermission('verify-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        $validated = $request->validate([
            'verification_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $tx = $this->shareService->verifyTransaction(
                $shareTransaction,
                $request->user(),
                $validated['verification_remarks'] ?? null
            );
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->back()->with('success', "Share payment '{$tx->transaction_number}' verified successfully and ready for approval.");
    }

    /**
     * Approve share purchase, allot shares, and issue digital certificate.
     */
    public function approve(Request $request, ShareTransaction $shareTransaction): RedirectResponse
    {
        $this->authorizePermission('approve-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        $validated = $request->validate([
            'verification_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $tx = $this->shareService->approveTransaction(
                $shareTransaction,
                $request->user(),
                $validated['verification_remarks'] ?? null
            );
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->back()->with('success', "Share allotment '{$tx->transaction_number}' approved! Digital Certificate '{$tx->certificate_number}' issued.");
    }

    /**
     * Reject share purchase request.
     */
    public function reject(Request $request, ShareTransaction $shareTransaction): RedirectResponse
    {
        $this->authorizePermission('approve-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        try {
            $tx = $this->shareService->rejectTransaction(
                $shareTransaction,
                $request->user(),
                $validated['rejection_reason']
            );
        } catch (ValidationException $e) {
            return redirect()->back()->withErrors($e->errors());
        }

        return redirect()->back()->with('success', "Share transaction '{$tx->transaction_number}' has been rejected.");
    }

    /**
     * Printable Official Payment Receipt.
     */
    public function receipt(ShareTransaction $shareTransaction): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        $shareTransaction->load(['shareAccount', 'agent', 'customer', 'branch', 'creator', 'verifier', 'approver']);

        return view('admin.shares.receipt', compact('shareTransaction'));
    }

    /**
     * Printable Official Digital Share Certificate.
     */
    public function certificate(ShareTransaction $shareTransaction): View
    {
        $this->authorizePermission('view-shares', 'manage-shares');
        $this->authorizeShareScope($shareTransaction->branch_id, $shareTransaction->holder_type);

        if (! $shareTransaction->isApproved() || empty($shareTransaction->certificate_number)) {
            abort(403, 'Digital Share Certificate is only available after the share allotment is approved.');
        }

        $shareTransaction->load(['shareAccount', 'agent.rank', 'customer', 'branch', 'approver']);

        return view('admin.shares.certificate', compact('shareTransaction'));
    }
}
