<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\ShareManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShareController extends Controller
{
    public function __construct(
        protected ShareManagementService $shareService
    ) {}

    protected function getAuthenticatedAgent(): Agent
    {
        $agent = auth()->user()?->agentProfile;
        if (! $agent) {
            abort(403, 'Unauthorized access: No agent profile linked to this account.');
        }

        return $agent;
    }

    protected function authorizeAgentTransaction(ShareTransaction $shareTransaction, Agent $agent): void
    {
        $shareTransaction->loadMissing(['shareAccount', 'customer']);
        $ownsAgentAccount = $shareTransaction->holder_type === ShareAccount::HOLDER_AGENT
            && (int) $shareTransaction->agent_id === (int) $agent->id;
        $introducedCustomer = $shareTransaction->holder_type === ShareAccount::HOLDER_CUSTOMER
            && (
                (int) $shareTransaction->shareAccount?->introduced_by_agent_id === (int) $agent->id
                || (int) $shareTransaction->customer?->agent_id === (int) $agent->id
            );

        if (! $ownsAgentAccount && ! $introducedCustomer) {
            abort(403, 'Unauthorized access: This share transaction does not belong to you or your introduced customers.');
        }
    }

    /**
     * Agent's Shareholding & Introduced Customer Share Overview.
     */
    public function index(Request $request): View
    {
        $agent = $this->getAuthenticatedAgent();

        $myAccount = ShareAccount::where('agent_id', $agent->id)->first();

        $transactionsQuery = ShareTransaction::with(['shareAccount', 'agent:id,name,agent_id,member_code', 'customer:id,name,customer_number', 'branch:id,name,code'])
            ->where(function ($q) use ($agent): void {
                $q->where('agent_id', $agent->id)
                    ->orWhereHas('shareAccount', fn ($sa) => $sa->where('introduced_by_agent_id', $agent->id))
                    ->orWhereHas('customer', fn ($c) => $c->where('agent_id', $agent->id));
            });

        if ($request->filled('holder_type')) {
            $transactionsQuery->where('holder_type', strtoupper((string) $request->input('holder_type')));
        }
        if ($request->filled('status')) {
            $transactionsQuery->where('status', strtoupper((string) $request->input('status')));
        }
        if ($request->filled('search')) {
            $transactionsQuery->search((string) $request->input('search'));
        }

        $transactions = $transactionsQuery->latest('id')->paginate(15)->withQueryString();

        $introducedCustomers = Customer::where('agent_id', $agent->id)
            ->where('status', Customer::STATUS_ACTIVE)
            ->with('shareAccount')
            ->withCount([
                'shareTransactions as pending_initial_count' => fn ($q) => $q
                    ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
                    ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED]),
            ])
            ->orderBy('name')
            ->get();

        $hasApprovedShares = (int) ($myAccount?->total_shares ?? 0) > 0;
        $minAgentShares = $hasApprovedShares ? 1 : ShareAccount::MIN_AGENT_INITIAL_SHARES;
        $hasPendingAgentInitial = ! $hasApprovedShares && ShareTransaction::where('agent_id', $agent->id)
            ->where('purchase_type', ShareTransaction::PURCHASE_INITIAL)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->exists();

        return view('agent.shares.index', compact(
            'agent',
            'myAccount',
            'transactions',
            'introducedCustomers',
            'hasApprovedShares',
            'minAgentShares',
            'hasPendingAgentInitial'
        ));
    }

    /**
     * Submit a share purchase request (for self or an introduced customer).
     */
    public function store(Request $request): RedirectResponse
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
            'payment_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $holderType = $validated['holder_type'];
        if ($holderType === ShareAccount::HOLDER_AGENT) {
            $holderId = (int) $agent->id;
        } else {
            if (empty($validated['customer_id'])) {
                return redirect()->back()->withInput()->withErrors(['customer_id' => 'Please select a customer.']);
            }
            $customer = Customer::where('id', (int) $validated['customer_id'])
                ->where('agent_id', $agent->id)
                ->first();
            if (! $customer) {
                abort(403, 'You may only submit share purchases for customers introduced by you.');
            }
            $holderId = (int) $customer->id;
        }

        try {
            $tx = $this->shareService->recordSharePurchase([
                'holder_type' => $holderType,
                'holder_id' => $holderId,
                'shares_count' => (int) $validated['shares_count'],
                'payment_mode' => $validated['payment_mode'],
                'payment_reference' => $validated['payment_reference'] ?? null,
                'payment_date' => $validated['payment_date'],
                'remarks' => $validated['remarks'] ?? null,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ], $request->user());
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('agent.shares.index')
            ->with('success', "Share purchase request '{$tx->transaction_number}' submitted for verification and approval. Receipt: {$tx->receipt_number}.");
    }

    /**
     * Printable Payment Receipt (Agent portal).
     */
    public function receipt(ShareTransaction $shareTransaction): View
    {
        $agent = $this->getAuthenticatedAgent();
        $this->authorizeAgentTransaction($shareTransaction, $agent);

        $shareTransaction->load(['shareAccount', 'agent', 'customer', 'branch', 'creator', 'verifier', 'approver']);

        return view('admin.shares.receipt', compact('shareTransaction'));
    }

    /**
     * Printable Digital Share Certificate (Agent portal).
     */
    public function certificate(ShareTransaction $shareTransaction): View
    {
        $agent = $this->getAuthenticatedAgent();
        $this->authorizeAgentTransaction($shareTransaction, $agent);

        if (! $shareTransaction->isApproved() || empty($shareTransaction->certificate_number)) {
            abort(403, 'Digital Share Certificate is available after approval.');
        }

        $shareTransaction->load(['shareAccount', 'agent.rank', 'customer', 'branch', 'approver']);

        return view('admin.shares.certificate', compact('shareTransaction'));
    }

    /**
     * Signed Printable Payment Receipt for Mobile App access without web session cookies.
     */
    public function signedReceipt(Request $request, ShareTransaction $shareTransaction): View
    {
        $agentId = (int) $request->query('agent_id', 0);
        $agent = Agent::findOrFail($agentId);
        $this->authorizeAgentTransaction($shareTransaction, $agent);

        $shareTransaction->load(['shareAccount', 'agent', 'customer', 'branch', 'creator', 'verifier', 'approver']);

        return view('admin.shares.receipt', compact('shareTransaction'));
    }

    /**
     * Signed Printable Digital Share Certificate for Mobile App access without web session cookies.
     */
    public function signedCertificate(Request $request, ShareTransaction $shareTransaction): View
    {
        $agentId = (int) $request->query('agent_id', 0);
        $agent = Agent::findOrFail($agentId);
        $this->authorizeAgentTransaction($shareTransaction, $agent);

        if (! $shareTransaction->isApproved() || empty($shareTransaction->certificate_number)) {
            abort(403, 'Digital Share Certificate is available after approval.');
        }

        $shareTransaction->load(['shareAccount', 'agent.rank', 'customer', 'branch', 'approver']);

        return view('admin.shares.certificate', compact('shareTransaction'));
    }

    /**
     * Agent Printable Digital Share Card (Web session).
     */
    public function card(): View
    {
        $agent = $this->getAuthenticatedAgent();

        return $this->renderAgentShareCard($agent, useSignedLinks: false);
    }

    /**
     * Signed Printable Digital Share Card (Mobile App WebView/Browser).
     */
    public function signedCard(Agent $agent): View
    {
        return $this->renderAgentShareCard($agent, useSignedLinks: true);
    }

    protected function renderAgentShareCard(Agent $agent, bool $useSignedLinks): View
    {
        $shareAccount = ShareAccount::where('agent_id', $agent->id)->first();
        $approvedShareInvoices = ShareTransaction::with(['shareAccount', 'branch', 'approver'])
            ->where('agent_id', $agent->id)
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->latest('approved_at')
            ->latest('id')
            ->get();
        $pendingShareCount = ShareTransaction::where('agent_id', $agent->id)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->count();

        $signedUrls = [];
        if ($useSignedLinks) {
            foreach ($approvedShareInvoices as $inv) {
                $signedUrls[$inv->id] = [
                    'invoice' => URL::temporarySignedRoute('shares.signed.receipt', now()->addMinutes(30), [
                        'shareTransaction' => $inv->id,
                        'agent_id' => $agent->id,
                    ]),
                    'certificate' => URL::temporarySignedRoute('shares.signed.certificate', now()->addMinutes(30), [
                        'shareTransaction' => $inv->id,
                        'agent_id' => $agent->id,
                    ]),
                ];
            }
        }

        return view('agent.shares.card', compact(
            'agent',
            'shareAccount',
            'approvedShareInvoices',
            'pendingShareCount',
            'signedUrls'
        ));
    }
}
