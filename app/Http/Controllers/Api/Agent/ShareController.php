<?php

namespace App\Http\Controllers\Api\Agent;

use App\Mail\SharePurchaseInvoiceMail;
use App\Models\Customer;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\CurrencyFormatter;
use App\Services\ShareManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class ShareController extends BaseAgentApiController
{
    public function __construct(
        protected ShareManagementService $shareService
    ) {}

    /**
     * Summary of authenticated agent's shareholding and pending/approved stats.
     */
    public function summary(): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $account = ShareAccount::with(['approvedTransactions:id,share_account_id,certificate_number,approved_at'])
            ->where('agent_id', $agent->id)
            ->first();

        $totalShares = (int) ($account?->total_shares ?? 0);
        $totalAmount = (float) ($account?->total_amount ?? 0);
        $hasApprovedShares = $totalShares > 0;

        $pendingQuery = ShareTransaction::where('agent_id', $agent->id)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED]);

        $introducedCustomerIds = Customer::where('agent_id', $agent->id)->pluck('id');

        $pendingCustomerPurchasesCount = ShareTransaction::where('holder_type', ShareAccount::HOLDER_CUSTOMER)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->where(function ($q) use ($agent, $introducedCustomerIds): void {
                $q->whereHas('shareAccount', fn ($sa) => $sa->where('introduced_by_agent_id', $agent->id));
                if ($introducedCustomerIds->isNotEmpty()) {
                    $q->orWhereIn('customer_id', $introducedCustomerIds);
                }
            })
            ->count();

        $hasPendingInitialPurchase = ! $hasApprovedShares && ShareTransaction::where('agent_id', $agent->id)
            ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->exists();

        $certificatesCount = ShareTransaction::where('agent_id', $agent->id)
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->whereNotNull('certificate_number')
            ->count();

        $customerShareholdersCount = ShareAccount::where('holder_type', ShareAccount::HOLDER_CUSTOMER)
            ->where('total_shares', '>', 0)
            ->where(function ($q) use ($agent, $introducedCustomerIds): void {
                $q->where('introduced_by_agent_id', $agent->id);
                if ($introducedCustomerIds->isNotEmpty()) {
                    $q->orWhereIn('customer_id', $introducedCustomerIds);
                }
            })
            ->count();

        $recentTransactions = ShareTransaction::with(['shareAccount', 'agent:id,name,agent_id,member_code', 'customer:id,name,customer_number,agent_id', 'branch:id,name,code'])
            ->where(function ($q) use ($agent): void {
                $q->where('agent_id', $agent->id)
                    ->orWhereHas('shareAccount', fn ($sa) => $sa->where('introduced_by_agent_id', $agent->id))
                    ->orWhereHas('customer', fn ($c) => $c->where('agent_id', $agent->id));
            })
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (ShareTransaction $tx): array => $this->formatShareTransaction($tx))
            ->values()
            ->all();

        return response()->json([
            'share_config' => [
                'share_value' => ShareAccount::SHARE_VALUE,
                'min_agent_initial_shares' => ShareAccount::MIN_AGENT_INITIAL_SHARES,
                'min_customer_initial_shares' => ShareAccount::MIN_CUSTOMER_INITIAL_SHARES,
                'min_next_agent_shares' => $hasApprovedShares ? 1 : ShareAccount::MIN_AGENT_INITIAL_SHARES,
                'has_pending_initial_purchase' => $hasPendingInitialPurchase,
                'payment_modes' => ShareTransaction::PAYMENT_MODES,
            ],
            'account' => $account ? [
                'id' => (int) $account->id,
                'share_account_number' => (string) $account->share_account_number,
                'holder_type' => (string) $account->holder_type,
                'total_shares' => $totalShares,
                'total_amount' => $totalAmount,
                'status' => (string) $account->status,
                'latest_certificate_number' => $account->latest_certificate_number,
                'certificate_numbers' => $account->certificate_numbers,
                'first_allotted_at' => $account->first_allotted_at?->toISOString(),
                'last_purchase_at' => $account->last_purchase_at?->toISOString(),
            ] : null,
            'share_card' => $this->buildShareCardPayload($agent),
            'invoices' => $this->buildShareInvoicesPayload($agent),
            'kpis' => [
                'total_shares' => $totalShares,
                'total_share_capital' => $totalAmount,
                'pending_purchases_count' => (clone $pendingQuery)->count(),
                'pending_purchases_amount' => (float) (clone $pendingQuery)->sum('amount'),
                'pending_customer_purchases_count' => (int) $pendingCustomerPurchasesCount,
                'has_pending_initial_purchase' => $hasPendingInitialPurchase,
                'certificates_count' => (int) $certificatesCount,
                'introduced_customer_shareholders' => (int) $customerShareholdersCount,
            ],
            'recent_transactions' => $recentTransactions,
        ]);
    }

    /**
     * Paginated list of share transactions for the agent and their introduced customers.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $query = ShareTransaction::with(['shareAccount', 'agent:id,name,agent_id,member_code', 'customer:id,name,customer_number,agent_id', 'branch:id,name,code'])
            ->where(function ($q) use ($agent): void {
                $q->where('agent_id', $agent->id)
                    ->orWhereHas('shareAccount', fn ($sa) => $sa->where('introduced_by_agent_id', $agent->id))
                    ->orWhereHas('customer', fn ($c) => $c->where('agent_id', $agent->id));
            });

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

        $perPage = max(1, min(50, (int) $request->get('per_page', 20)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (ShareTransaction $tx): array => $this->formatShareTransaction($tx))->values()->all(),
            'meta' => $this->formatPaginationMeta($paginator),
        ]);
    }

    /**
     * Record a share purchase request from the Flutter app.
     */
    public function purchase(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $request->merge([
            'holder_type' => strtoupper(trim((string) $request->input('holder_type', ''))),
            'payment_mode' => strtoupper(trim((string) $request->input('payment_mode', ''))),
        ]);

        $validated = $request->validate([
            'holder_type' => ['required', Rule::in([ShareAccount::HOLDER_AGENT, ShareAccount::HOLDER_CUSTOMER])],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'shares_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'payment_mode' => ['required', Rule::in(ShareTransaction::PAYMENT_MODES)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $holderType = $validated['holder_type'];
        if ($holderType === ShareAccount::HOLDER_AGENT) {
            $holderId = (int) $agent->id;
        } else {
            if (empty($validated['customer_id'])) {
                return response()->json([
                    'message' => 'customer_id is required when purchasing shares for a customer.',
                ], 422);
            }
            $customer = Customer::where('id', (int) $validated['customer_id'])
                ->where('agent_id', $agent->id)
                ->first();
            if (! $customer) {
                return response()->json([
                    'message' => 'You are only permitted to submit share purchases for customers introduced by you.',
                ], 403);
            }
            $holderId = (int) $customer->id;
        }

        $transaction = $this->shareService->recordSharePurchase([
            'holder_type' => $holderType,
            'holder_id' => $holderId,
            'shares_count' => (int) $validated['shares_count'],
            'payment_mode' => $validated['payment_mode'],
            'payment_reference' => $validated['payment_reference'] ?? null,
            'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
            'remarks' => $validated['remarks'] ?? null,
            'idempotency_key' => $validated['idempotency_key'] ?? null,
        ], $request->user());

        $transaction->load(['shareAccount', 'agent', 'customer', 'branch']);

        return response()->json([
            'message' => 'Share purchase recorded and submitted for verification.',
            'data' => $this->formatShareTransaction($transaction),
        ], 201);
    }

    /**
     * Show single share transaction details.
     */
    public function show(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $transaction = $this->findAuthorizedTransaction($id, $agent->id);

        return response()->json($this->formatShareTransaction($transaction));
    }

    /**
     * Digital share certificate JSON payload for approved share transactions.
     */
    public function certificate(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $transaction = $this->findAuthorizedTransaction($id, $agent->id);

        if (! $transaction->isApproved() || empty($transaction->certificate_number)) {
            return response()->json([
                'message' => 'Digital share certificate is only available once approved.',
            ], 403);
        }

        return response()->json([
            'certificate_number' => (string) $transaction->certificate_number,
            'share_account_number' => (string) ($transaction->shareAccount?->share_account_number ?? ''),
            'holder_type' => (string) $transaction->holder_type,
            'holder_name' => $transaction->holder_name,
            'holder_code' => $transaction->holder_code,
            'shares_count' => (int) $transaction->shares_count,
            'share_price' => (float) $transaction->share_price,
            'total_amount' => (float) $transaction->amount,
            'amount_in_words' => CurrencyFormatter::toWords((float) $transaction->amount, true),
            'distinctive_range' => $transaction->distinctive_range_label,
            'share_range_from' => $transaction->share_range_from,
            'share_range_to' => $transaction->share_range_to,
            'issued_at' => $transaction->approved_at?->toISOString(),
            'branch' => $transaction->branch ? [
                'id' => (int) $transaction->branch->id,
                'name' => (string) $transaction->branch->name,
                'code' => (string) $transaction->branch->code,
            ] : null,
            'printable_url' => URL::temporarySignedRoute(
                'shares.signed.certificate',
                now()->addMinutes(30),
                ['shareTransaction' => $transaction->id, 'agent_id' => $agent->id]
            ),
        ]);
    }

    /**
     * Payment receipt JSON payload.
     */
    public function receipt(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $transaction = $this->findAuthorizedTransaction($id, $agent->id);

        return response()->json([
            'receipt_number' => (string) $transaction->receipt_number,
            'transaction_number' => (string) $transaction->transaction_number,
            'share_account_number' => (string) ($transaction->shareAccount?->share_account_number ?? ''),
            'holder_type' => (string) $transaction->holder_type,
            'holder_name' => $transaction->holder_name,
            'holder_code' => $transaction->holder_code,
            'purchase_type' => (string) $transaction->purchase_type,
            'shares_count' => (int) $transaction->shares_count,
            'share_price' => (float) $transaction->share_price,
            'amount' => (float) $transaction->amount,
            'amount_in_words' => CurrencyFormatter::toWords((float) $transaction->amount, true),
            'payment_mode' => (string) $transaction->payment_mode,
            'payment_reference' => $transaction->payment_reference,
            'payment_date' => $transaction->payment_date?->toDateString(),
            'status' => (string) $transaction->status,
            'printable_url' => URL::temporarySignedRoute(
                'shares.signed.receipt',
                now()->addMinutes(30),
                ['shareTransaction' => $transaction->id, 'agent_id' => $agent->id]
            ),
        ]);
    }

    /**
     * Official Share Purchase Invoice JSON payload (available once approved).
     */
    public function invoice(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $transaction = $this->findAuthorizedTransaction($id, $agent->id);

        if (! $transaction->isApproved()) {
            return response()->json([
                'message' => 'Official share purchase invoice is available once the allotment is approved.',
            ], 403);
        }

        return response()->json([
            'invoice_number' => (string) ($transaction->receipt_number ?: $transaction->transaction_number),
            'receipt_number' => (string) $transaction->receipt_number,
            'transaction_number' => (string) $transaction->transaction_number,
            'certificate_number' => (string) ($transaction->certificate_number ?? ''),
            'share_account_number' => (string) ($transaction->shareAccount?->share_account_number ?? ''),
            'holder_type' => (string) $transaction->holder_type,
            'holder_name' => $transaction->holder_name,
            'holder_code' => $transaction->holder_code,
            'purchase_type' => (string) $transaction->purchase_type,
            'shares_count' => (int) $transaction->shares_count,
            'share_price' => (float) $transaction->share_price,
            'amount' => (float) $transaction->amount,
            'amount_in_words' => CurrencyFormatter::toWords((float) $transaction->amount, true),
            'balance_after_shares' => (int) $transaction->balance_after_shares,
            'distinctive_range' => $transaction->distinctive_range_label,
            'share_range_from' => $transaction->share_range_from,
            'share_range_to' => $transaction->share_range_to,
            'payment_mode' => (string) $transaction->payment_mode,
            'payment_reference' => $transaction->payment_reference,
            'payment_date' => $transaction->payment_date?->toDateString(),
            'approved_at' => $transaction->approved_at?->toISOString(),
            'approved_by' => $transaction->approver?->name,
            'status' => (string) $transaction->status,
            'branch' => $transaction->branch ? [
                'id' => (int) $transaction->branch->id,
                'name' => (string) $transaction->branch->name,
                'code' => (string) $transaction->branch->code,
            ] : null,
            'printable_url' => URL::temporarySignedRoute(
                'shares.signed.receipt',
                now()->addMinutes(30),
                ['shareTransaction' => $transaction->id, 'agent_id' => $agent->id]
            ),
            'certificate_url' => $transaction->certificate_number ? URL::temporarySignedRoute(
                'shares.signed.certificate',
                now()->addMinutes(30),
                ['shareTransaction' => $transaction->id, 'agent_id' => $agent->id]
            ) : null,
        ]);
    }

    /**
     * Email an approved share purchase invoice and certificate link.
     */
    public function sendInvoiceEmail(Request $request, int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $transaction = $this->findAuthorizedTransaction($id, $agent->id);

        if (! $transaction->isApproved()) {
            return response()->json([
                'message' => 'Official share purchase invoice email is available only after allotment approval.',
            ], 403);
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $recipientEmail = trim((string) (
            $validated['email']
            ?? ($transaction->holder_type === ShareAccount::HOLDER_AGENT ? $agent->email : $transaction->customer?->email)
            ?? ''
        ));

        if ($recipientEmail === '') {
            return response()->json([
                'message' => 'A valid recipient email address is required to send the invoice.',
            ], 422);
        }

        Mail::to($recipientEmail)->send(new SharePurchaseInvoiceMail($transaction));

        return response()->json([
            'success' => true,
            'message' => "Share purchase invoice sent to {$recipientEmail}.",
            'email' => $recipientEmail,
        ]);
    }

    /**
     * Active customers introduced by this agent with their current shareholding status.
     */
    public function customers(): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $customerModels = Customer::where('agent_id', $agent->id)
            ->where('status', Customer::STATUS_ACTIVE)
            ->with('shareAccount')
            ->orderBy('name')
            ->get();

        $customerIds = $customerModels->pluck('id');
        $pendingStats = $customerIds->isNotEmpty()
            ? ShareTransaction::whereIn('customer_id', $customerIds)
                ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
                ->selectRaw('customer_id, COUNT(*) as total_pending, SUM(CASE WHEN purchase_type = ? THEN 1 ELSE 0 END) as initial_pending', [ShareTransaction::PURCHASE_INITIAL])
                ->groupBy('customer_id')
                ->get()
                ->keyBy('customer_id')
            : collect();

        $customers = $customerModels
            ->map(function (Customer $customer) use ($pendingStats): array {
                $totalShares = (int) ($customer->shareAccount?->total_shares ?? 0);
                $pending = $pendingStats->get($customer->id);

                return [
                    'id' => (int) $customer->id,
                    'customer_number' => (string) $customer->customer_number,
                    'name' => (string) $customer->name,
                    'mobile' => $customer->mobile,
                    'share_account_number' => $customer->shareAccount?->share_account_number,
                    'total_shares' => $totalShares,
                    'total_share_capital' => (float) ($customer->shareAccount?->total_amount ?? 0),
                    'min_next_shares' => $totalShares > 0 ? 1 : ShareAccount::MIN_CUSTOMER_INITIAL_SHARES,
                    'pending_purchases_count' => (int) ($pending?->total_pending ?? 0),
                    'has_pending_initial_purchase' => ((int) ($pending?->initial_pending ?? 0)) > 0,
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => $customers]);
    }

    protected function findAuthorizedTransaction(int $id, int $agentId): ShareTransaction
    {
        return ShareTransaction::with(['shareAccount', 'agent', 'customer', 'branch', 'verifier', 'approver'])
            ->where('id', $id)
            ->where(function ($q) use ($agentId): void {
                $q->where('agent_id', $agentId)
                    ->orWhereHas('shareAccount', fn ($sa) => $sa->where('introduced_by_agent_id', $agentId))
                    ->orWhereHas('customer', fn ($c) => $c->where('agent_id', $agentId));
            })
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatShareTransaction(ShareTransaction $tx): array
    {
        return [
            'id' => (int) $tx->id,
            'transaction_number' => (string) $tx->transaction_number,
            'share_account_id' => (int) $tx->share_account_id,
            'share_account_number' => (string) ($tx->shareAccount?->share_account_number ?? ''),
            'holder_type' => (string) $tx->holder_type,
            'holder_name' => $tx->holder_name,
            'holder_code' => $tx->holder_code,
            'purchase_type' => (string) $tx->purchase_type,
            'shares_count' => (int) $tx->shares_count,
            'share_price' => (float) $tx->share_price,
            'amount' => (float) $tx->amount,
            'balance_before_shares' => (int) $tx->balance_before_shares,
            'balance_after_shares' => (int) $tx->balance_after_shares,
            'payment_mode' => (string) $tx->payment_mode,
            'payment_reference' => $tx->payment_reference,
            'payment_date' => $tx->payment_date?->toDateString(),
            'receipt_number' => $tx->receipt_number,
            'invoice_number' => $tx->receipt_number ?: $tx->transaction_number,
            'certificate_number' => $tx->certificate_number,
            'distinctive_range' => $tx->distinctive_range_label,
            'share_range_from' => $tx->share_range_from,
            'share_range_to' => $tx->share_range_to,
            'status' => (string) $tx->status,
            'remarks' => $tx->remarks,
            'verification_remarks' => $tx->verification_remarks,
            'rejection_reason' => $tx->rejection_reason,
            'invoice_url' => ($tx->holder_type === ShareAccount::HOLDER_AGENT ? $tx->agent_id : ($tx->customer?->agent_id ?? $tx->shareAccount?->introduced_by_agent_id))
                ? URL::temporarySignedRoute('shares.signed.receipt', now()->addMinutes(30), [
                    'shareTransaction' => $tx->id,
                    'agent_id' => (int) ($tx->holder_type === ShareAccount::HOLDER_AGENT ? $tx->agent_id : ($tx->customer?->agent_id ?? $tx->shareAccount?->introduced_by_agent_id)),
                ])
                : null,
            'certificate_url' => ($tx->isApproved() && $tx->certificate_number && ($tx->holder_type === ShareAccount::HOLDER_AGENT ? $tx->agent_id : ($tx->customer?->agent_id ?? $tx->shareAccount?->introduced_by_agent_id)))
                ? URL::temporarySignedRoute('shares.signed.certificate', now()->addMinutes(30), [
                    'shareTransaction' => $tx->id,
                    'agent_id' => (int) ($tx->holder_type === ShareAccount::HOLDER_AGENT ? $tx->agent_id : ($tx->customer?->agent_id ?? $tx->shareAccount?->introduced_by_agent_id)),
                ])
                : null,
            'branch' => $tx->relationLoaded('branch') && $tx->branch ? [
                'id' => (int) $tx->branch->id,
                'name' => (string) $tx->branch->name,
                'code' => (string) $tx->branch->code,
            ] : null,
            'verified_at' => $tx->verified_at?->toISOString(),
            'approved_at' => $tx->approved_at?->toISOString(),
            'rejected_at' => $tx->rejected_at?->toISOString(),
            'created_at' => $tx->created_at?->toISOString(),
        ];
    }
}
