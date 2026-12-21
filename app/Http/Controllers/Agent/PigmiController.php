<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PigmiController extends Controller
{
    public function __construct(
        protected PigmiCollectionService $pigmiService,
        protected PigmiQrService $qrService
    ) {}

    protected function resolveAuthorizedAgent(): Agent
    {
        $agent = auth()->user()?->agentProfile;
        if (! $agent || ! $agent->isActive() || ! $agent->isPigmiEnabled()) {
            abort(403, 'Pigmi Collection is not enabled for your agent account.');
        }

        return $agent;
    }

    public function dashboard(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $qrConfig = $this->qrService->getBankQrConfig();
        $today = Carbon::today()->toDateString();

        $customerQuery = PigmiCustomerAccount::with(['customer', 'branch', 'ledgers:id,pigmi_customer_account_id,entry_type,amount,collection_date'])
            ->where('assigned_agent_id', $agent->id)
            ->whereNull('deposit_id')
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'));

        if ($request->filled('search')) {
            $customerQuery->search((string) $request->input('search'));
        }

        $filter = strtolower(trim((string) $request->input('filter', '')));
        if ($filter === 'missed_today') {
            $customerQuery->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
                ->whereDoesntHave('collections', function ($q) use ($today): void {
                    $q->whereDate('collection_date', $today)
                        ->where('status', '!=', PigmiCollection::STATUS_REJECTED);
                });
        } elseif ($filter === 'collected_today') {
            $customerQuery->whereHas('collections', function ($q) use ($today): void {
                $q->whereDate('collection_date', $today)
                    ->where('status', '!=', PigmiCollection::STATUS_REJECTED);
            });
        } elseif ($filter === 'completed') {
            $customerQuery->where('status', PigmiCustomerAccount::STATUS_COMPLETED);
        }

        $customers = $customerQuery->orderBy('status')->orderByDesc('id')->get();

        $allAssignedCustomers = PigmiCustomerAccount::with('customer')
            ->where('assigned_agent_id', $agent->id)
            ->whereNull('deposit_id')
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'))
            ->orderByDesc('id')
            ->get();

        $todayCollectedByAccount = $customers->isNotEmpty()
            ? PigmiCollection::whereIn('pigmi_customer_account_id', $customers->pluck('id'))
                ->whereDate('collection_date', $today)
                ->where('status', '!=', PigmiCollection::STATUS_REJECTED)
                ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as today_sum')
                ->groupBy('pigmi_customer_account_id')
                ->pluck('today_sum', 'pigmi_customer_account_id')
            : collect();

        $pendingByAccount = $allAssignedCustomers->isNotEmpty()
            ? PigmiCollection::whereIn('pigmi_customer_account_id', $allAssignedCustomers->pluck('id'))
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as pending_sum')
                ->groupBy('pigmi_customer_account_id')
                ->pluck('pending_sum', 'pigmi_customer_account_id')
            : collect();

        $todayByMethod = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->where('status', '!=', PigmiCollection::STATUS_REJECTED)
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $todayCashAmount = (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0);
        $todayUpiAmount = (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0);

        $historyStatus = strtoupper(trim((string) $request->input('history_status', '')));
        $historyMethod = trim((string) $request->input('history_method', ''));
        $historySearch = trim((string) $request->input('history_search', ''));

        $collectionsQuery = PigmiCollection::with(['customer', 'pigmiCustomerAccount'])
            ->where('agent_id', $agent->id);

        if ($historyStatus !== '') {
            $collectionsQuery->where('status', $historyStatus);
        }
        if ($historyMethod !== '') {
            $collectionsQuery->where('payment_method', PigmiCollection::normalizePaymentMethod($historyMethod));
        }
        if ($historySearch !== '') {
            $collectionsQuery->search($historySearch);
        }

        $recentCollections = $collectionsQuery->latest('id')->limit(25)->get();
        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('agent.pigmi.dashboard', compact(
            'agent',
            'usage',
            'qrConfig',
            'customers',
            'allAssignedCustomers',
            'todayCollectedByAccount',
            'pendingByAccount',
            'todayCashAmount',
            'todayUpiAmount',
            'recentCollections',
            'filter',
            'historyStatus',
            'historyMethod',
            'historySearch',
            'defaultInterestRate'
        ));
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $account = $this->pigmiService->createCustomerByAgent($agent, $validated, $request->user());

        return redirect()->route('agent.pigmi.dashboard')
            ->with('success', "Customer '{$account->customer->name}' registered ({$account->pigmi_account_number}).");
    }

    public function showCustomer(PigmiCustomerAccount $pigmiCustomerAccount): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCustomerAccount->assigned_agent_id !== (int) $agent->id) {
            abort(403, 'This customer is not assigned to your Pigmi profile.');
        }

        $pigmiCustomerAccount->load(['customer', 'branch', 'assignedAgent', 'ledgers:id,pigmi_customer_account_id,entry_type,amount,collection_date']);

        $ledgerEntries = PigmiCustomerLedger::with(['verifier'])
            ->where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->latest('id')
            ->limit(50)
            ->get();

        $submissions = PigmiCollection::where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return view('agent.pigmi.customer-show', compact(
            'agent',
            'pigmiCustomerAccount',
            'ledgerEntries',
            'submissions'
        ));
    }

    public function updateCustomer(Request $request, PigmiCustomerAccount $pigmiCustomerAccount): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCustomerAccount->assigned_agent_id !== (int) $agent->id) {
            abort(403, 'This customer is not assigned to your Pigmi profile.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->pigmiService->updateCustomerByAgent($agent, $pigmiCustomerAccount, $validated, $request->user());

        return back()->with('success', "Updated customer '{$updated->customer?->name}' ({$updated->pigmi_account_number}).");
    }

    public function previewDynamicQr(Request $request): JsonResponse
    {
        $this->resolveAuthorizedAgent();

        $amount = max(1, (float) $request->input('amount', 100));
        $note = $request->filled('note') ? (string) $request->input('note') : 'Pigmi Collection';
        $qrConfig = $this->qrService->getBankQrConfig($amount, $note);

        return response()->json([
            'qr_enabled' => $qrConfig['qr_enabled'],
            'upi_uri' => $qrConfig['prefilled_upi_uri'],
            'qr_svg' => $qrConfig['qr_svg'],
            'qr_svg_data_uri' => $qrConfig['qr_svg_data_uri'],
        ]);
    }

    public function storeCollection(Request $request): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();

        $validated = $request->validate([
            'pigmi_customer_account_id' => ['required', 'integer', 'exists:pigmi_customer_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payment_method' => ['required', 'string', 'in:CASH,UPI,UPI_QR'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'allow_advance' => ['nullable', 'boolean'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $collection = $this->pigmiService->submitCollection(
            agent: $agent,
            data: $validated,
            screenshot: $request->file('screenshot'),
            actor: $request->user()
        );

        return redirect()->route('agent.pigmi.dashboard')
            ->with('success', "Collection {$collection->collection_number} recorded (₹".number_format((float) $collection->amount, 2).').');
    }

    public function sendReceiptEmail(Request $request, PigmiCollection $pigmiCollection): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this collection.');
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $sentTo = $this->pigmiService->sendCollectionInvoiceEmail(
            collection: $pigmiCollection,
            email: $validated['email'] ?? null,
            actor: $request->user()
        );

        return back()->with('success', "Invoice sent to {$sentTo}.");
    }

    public function receipt(PigmiCollection $pigmiCollection): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this collection receipt.');
        }
        if (! $pigmiCollection->isVerified()) {
            abort(403, 'Official receipt is available only after verification.');
        }

        $pigmiCollection->load(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);

        return view('admin.pigmi.receipt', compact('pigmiCollection'));
    }
}
