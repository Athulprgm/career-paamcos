<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CollectionCustomerAssignment;
use App\Models\Customer;
use App\Models\CustomerKyc;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\PigmiAgentSetting;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Services\CurrencyFormatter;
use App\Services\DepositSchemeCollectionService;
use App\Services\NumberingService;
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use App\Services\PigmiReportService;
use App\Services\SimplePdfGenerator;
use App\Services\UpiPaymentValidationService;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PigmiController extends Controller
{
    public function __construct(
        protected PigmiCollectionService $pigmiService,
        protected PigmiQrService $qrService,
        protected PigmiReportService $reportService,
        protected SimplePdfGenerator $pdfGenerator,
        protected DepositSchemeCollectionService $depositCollectionService
    ) {}

    protected function getRestrictedBranchId(): ?int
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

    protected function authorizeSuperAdminForPigmiConfig(string $permission = 'manage-pigmi-agents'): void
    {
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->hasPermission($permission))) {
            abort(403, 'Access denied: Super Admin privileges required.');
        }
    }

    protected function authorizeBranchScope(?int $branchId): void
    {
        $restricted = $this->getRestrictedBranchId();
        if ($restricted !== null && ($branchId === null || (int) $branchId !== $restricted)) {
            abort(403, 'Unauthorized access: You are restricted to your assigned branch.');
        }
    }

    /**
     * 1. Pigmi Dashboard
     */
    public function dashboard(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();

        $customerQuery = PigmiCustomerAccount::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        $collectionBase = PigmiCollection::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        $agentBase = PigmiAgentSetting::query()
            ->where('is_pigmi_enabled', true)
            ->whereHas('agent', function ($q) use ($restrictedBranchId): void {
                $q->whereNull('deleted_at');
                if ($restrictedBranchId !== null) {
                    $q->where(function ($sub) use ($restrictedBranchId): void {
                        $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                    });
                }
            });

        $collectedTodayIds = (clone $collectionBase)
            ->whereDate('collection_date', $today)
            ->where('status', '!=', PigmiCollection::STATUS_REJECTED)
            ->distinct()
            ->pluck('pigmi_customer_account_id');

        $activeCustomersCount = (clone $customerQuery)->where('status', PigmiCustomerAccount::STATUS_ACTIVE)->count();
        $collectedTodayCustomers = (clone $customerQuery)
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->whereIn('id', $collectedTodayIds)
            ->count();

        $todayByMethod = (clone $collectionBase)
            ->whereDate('collection_date', $today)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $monthByMethod = (clone $collectionBase)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $stats = [
            'total_pigmi_customers' => (clone $customerQuery)->count(),
            'active_pigmi_customers' => $activeCustomersCount,
            'collected_today_customers' => $collectedTodayCustomers,
            'missed_today_customers' => max(0, $activeCustomersCount - $collectedTodayCustomers),
            'total_collection_agents' => (clone $agentBase)->count(),
            'today_verified_amount' => (float) (clone $collectionBase)
                ->whereDate('collection_date', $today)
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->sum('amount'),
            'today_cash_amount' => (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0),
            'today_upi_amount' => (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0),
            'today_verified_count' => (clone $collectionBase)
                ->whereDate('collection_date', $today)
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->count(),
            'monthly_verified_amount' => (float) (clone $collectionBase)
                ->whereBetween('collection_date', [$monthStart, $monthEnd])
                ->where('status', PigmiCollection::STATUS_VERIFIED)
                ->sum('amount'),
            'monthly_cash_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0),
            'monthly_upi_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0),
            'pending_count' => (clone $collectionBase)
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->count(),
            'pending_amount' => (float) (clone $collectionBase)
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->sum('amount'),
            'rejected_count' => (clone $collectionBase)
                ->where('status', PigmiCollection::STATUS_REJECTED)
                ->count(),
            'rejected_amount' => (float) (clone $collectionBase)
                ->where('status', PigmiCollection::STATUS_REJECTED)
                ->sum('amount'),
            'total_outstanding_balance' => (float) (clone $customerQuery)->sum('outstanding_balance'),
            'total_verified_ledger' => (float) (clone $customerQuery)->sum('total_verified_deposits'),
        ];

        $agentWiseCollections = PigmiCollection::with(['agent:id,name,agent_id,member_code,branch_id', 'agent.branch:id,name'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->selectRaw('agent_id,
                SUM(CASE WHEN status = ? AND collection_date = ? THEN amount ELSE 0 END) as today_verified,
                SUM(CASE WHEN status = ? AND collection_date BETWEEN ? AND ? THEN amount ELSE 0 END) as month_verified,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as total_verified,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_count', [
                PigmiCollection::STATUS_VERIFIED,
                $today,
                PigmiCollection::STATUS_VERIFIED,
                $monthStart,
                $monthEnd,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->groupBy('agent_id')
            ->orderByDesc('total_verified')
            ->limit(15)
            ->get();

        $recentPending = PigmiCollection::with(['customer', 'agent', 'pigmiCustomerAccount'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->latest('id')
            ->limit(8)
            ->get();

        $qrConfig = $this->qrService->getBankQrConfig();

        return view('admin.pigmi.dashboard', compact(
            'stats',
            'agentWiseCollections',
            'recentPending',
            'qrConfig'
        ));
    }

    /**
     * 2. Customer Management (separate Daily Pigmi Collection and Deposits Collection)
     */
    public function customers(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $activeTab = $request->input('tab') === 'deposits' ? 'deposits' : 'daily';

        // 1. Daily Collection (Pigmi Customer Accounts — exclude customers who have scheme Deposits)
        $depositStatuses = [
            Deposit::STATUS_ACTIVE,
            Deposit::STATUS_MATURED,
            Deposit::STATUS_CLOSED,
            Deposit::STATUS_APPROVED,
        ];

        $depositCustomerIds = Deposit::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->whereIn('status', $depositStatuses)
            ->pluck('customer_id')
            ->filter()
            ->unique()
            ->all();

        $dailyBaseQuery = PigmiCustomerAccount::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->whereNull('deposit_id')
            ->when(! empty($depositCustomerIds), fn ($q) => $q->whereNotIn('customer_id', $depositCustomerIds));

        $dailyCount = (clone $dailyBaseQuery)->count();

        $query = (clone $dailyBaseQuery)
            ->with(['customer', 'assignedAgent', 'branch', 'ledgers:id,pigmi_customer_account_id,pigmi_collection_id,entry_type,amount,collection_date']);

        if ($activeTab === 'daily') {
            if ($request->filled('search')) {
                $query->search((string) $request->input('search'));
            }
            if ($request->filled('agent_id')) {
                $query->where('assigned_agent_id', (int) $request->input('agent_id'));
            }
            if ($request->filled('status')) {
                $query->where('status', strtoupper((string) $request->input('status')));
            }
        }

        $accounts = $query->latest('id')->paginate(20, ['*'], 'daily_page')->withQueryString();

        $pendingByAccount = $accounts->isNotEmpty()
            ? PigmiCollection::whereIn('pigmi_customer_account_id', $accounts->pluck('id'))
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as pending_sum, COUNT(*) as pending_cnt')
                ->groupBy('pigmi_customer_account_id')
                ->get()
                ->keyBy('pigmi_customer_account_id')
            : collect();

        // 2. Deposits Collection (Scheme Deposits)
        $depositBaseQuery = Deposit::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->whereIn('status', $depositStatuses);

        $depositsCount = (clone $depositBaseQuery)->count();

        $depositQuery = (clone $depositBaseQuery)
            ->with(['customer', 'scheme.schemeType', 'agent', 'branch', 'collections']);

        if ($activeTab === 'deposits') {
            if ($request->filled('search')) {
                $term = trim((string) $request->input('search'));
                $depositQuery->where(function ($dq) use ($term): void {
                    $dq->where('deposit_number', 'like', "%{$term}%")
                        ->orWhereHas('customer', function ($cq) use ($term): void {
                            $cq->where('name', 'like', "%{$term}%")
                                ->orWhere('customer_number', 'like', "%{$term}%")
                                ->orWhere('mobile', 'like', "%{$term}%");
                        });
                });
            }
            if ($request->filled('scheme_id')) {
                $depositQuery->where('deposit_scheme_id', (int) $request->input('scheme_id'));
            }
            if ($request->filled('agent_id')) {
                $agentId = (int) $request->input('agent_id');
                $assignedDepositIds = CollectionCustomerAssignment::where('agent_id', $agentId)
                    ->where('is_active', true)
                    ->whereNotNull('deposit_id')
                    ->pluck('deposit_id');
                $assignedCustomerIds = CollectionCustomerAssignment::where('agent_id', $agentId)
                    ->where('is_active', true)
                    ->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
                    ->pluck('customer_id');

                $depositQuery->where(function ($dq) use ($agentId, $assignedDepositIds, $assignedCustomerIds): void {
                    $dq->where('agent_id', $agentId)
                        ->orWhereIn('id', $assignedDepositIds)
                        ->orWhereIn('customer_id', $assignedCustomerIds);
                });
            }
            if ($request->filled('status')) {
                $depositQuery->where('status', strtoupper((string) $request->input('status')));
            }
        }

        $depositAccounts = $depositQuery->latest('id')->paginate(20, ['*'], 'deposits_page')->withQueryString();

        $depositIds = $depositAccounts->pluck('id');
        $depositCustomerIds = $depositAccounts->pluck('customer_id')->filter()->unique();

        $depositSubmissionStats = $depositIds->isNotEmpty()
            ? DepositCollectionSubmission::whereIn('deposit_id', $depositIds)
                ->selectRaw('
                    deposit_id,
                    COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as pending_sum,
                    COUNT(CASE WHEN status = ? THEN 1 END) as pending_cnt,
                    COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as verified_sum,
                    MAX(CASE WHEN status != ? THEN collection_date END) as last_submission_date
                ', [
                    DepositCollectionSubmission::STATUS_PENDING,
                    DepositCollectionSubmission::STATUS_PENDING,
                    DepositCollectionSubmission::STATUS_VERIFIED,
                    DepositCollectionSubmission::STATUS_REJECTED,
                ])
                ->groupBy('deposit_id')
                ->get()
                ->keyBy('deposit_id')
            : collect();

        $depositPaidStats = $depositIds->isNotEmpty()
            ? DepositCollection::whereIn('deposit_id', $depositIds)
                ->selectRaw('deposit_id, COALESCE(SUM(paid_amount), 0) as paid_sum, MAX(collection_date) as last_paid_date')
                ->groupBy('deposit_id')
                ->get()
                ->keyBy('deposit_id')
            : collect();

        $depositSummaries = $depositAccounts->getCollection()->mapWithKeys(function (Deposit $deposit) use ($depositSubmissionStats): array {
            $pendingSum = (float) ($depositSubmissionStats->get($deposit->id)?->pending_sum ?? 0);

            return [
                $deposit->id => $this->depositCollectionService->formatDepositAccountSummary($deposit, false, $pendingSum),
            ];
        });

        $depositAssignments = $depositCustomerIds->isNotEmpty()
            ? CollectionCustomerAssignment::with('agent:id,name,agent_id')
                ->whereIn('customer_id', $depositCustomerIds)
                ->where('is_active', true)
                ->whereIn('account_type', [
                    CollectionCustomerAssignment::TYPE_DEPOSIT,
                    CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS,
                ])
                ->get()
            : collect();

        $depositSchemes = DepositScheme::where('status', DepositScheme::STATUS_ACTIVE)->orderBy('name')->get();

        // Existing customers not yet enrolled in Pigmi
        $availableCustomers = Customer::with(['branch', 'agent'])
            ->where('status', Customer::STATUS_ACTIVE)
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->whereDoesntHave('pigmiAccount')
            ->orderBy('name')
            ->get();

        $pigmiAgents = Agent::active()
            ->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_enabled', true))
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $branches = Branch::when($restrictedBranchId, fn ($q) => $q->where('id', $restrictedBranchId))
            ->orderBy('name')
            ->get();

        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('admin.pigmi.customers', compact(
            'activeTab',
            'accounts',
            'dailyCount',
            'pendingByAccount',
            'depositAccounts',
            'depositsCount',
            'depositSubmissionStats',
            'depositPaidStats',
            'depositSummaries',
            'depositAssignments',
            'depositSchemes',
            'availableCustomers',
            'pigmiAgents',
            'branches',
            'restrictedBranchId',
            'defaultInterestRate'
        ));
    }

    /**
     * Detailed Customer View (separated Daily Pigmi Collection & Deposits Collection).
     */
    public function showCustomer(Request $request, Customer $customer): View
    {
        $this->authorizeBranchScope($customer->branch_id);

        $customer->load([
            'branch',
            'agent',
            'pigmiAccount.assignedAgent',
            'pigmiAccount.branch',
            'pigmiAccount.ledgers:id,pigmi_customer_account_id,pigmi_collection_id,entry_type,amount,collection_date',
        ]);

        $pigmiAccount = $customer->pigmiAccount;
        $pigmiLedgerEntries = collect();
        $pigmiCollections = collect();
        $pigmiPendingSum = 0.0;
        $pigmiAccruedInterest = 0.0;
        $pigmiTotalWithInterest = 0.0;

        if ($pigmiAccount) {
            $pigmiLedgerEntries = PigmiCustomerLedger::with(['agent', 'verifier', 'collection'])
                ->where('pigmi_customer_account_id', $pigmiAccount->id)
                ->latest('id')
                ->get();

            $pigmiCollections = PigmiCollection::with(['agent', 'verifier', 'rejector'])
                ->where('pigmi_customer_account_id', $pigmiAccount->id)
                ->latest('id')
                ->get();

            $pigmiPendingSum = (float) $pigmiCollections
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->sum('amount');

            $pigmiAccruedInterest = $pigmiAccount->calculateAccruedInterest();
            $pigmiTotalWithInterest = $pigmiAccount->getTotalWithInterest();
        }

        // Deposits Collection (Scheme Deposits)
        $deposits = Deposit::with(['scheme.schemeType', 'agent', 'branch', 'collections'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->get();

        $depositSummaries = $deposits->map(function (Deposit $deposit): array {
            $summary = $this->depositCollectionService->formatDepositAccountSummary($deposit);
            $summary['model'] = $deposit;

            return $summary;
        });

        $depositSubmissions = DepositCollectionSubmission::with(['deposit', 'scheme', 'agent', 'verifiedBy', 'rejectedBy'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->get();

        $depositAssignments = CollectionCustomerAssignment::with(['agent', 'deposit'])
            ->where('customer_id', $customer->id)
            ->where('is_active', true)
            ->get();

        $depositsTotalCollected = (float) $depositSummaries->sum('total_paid_amount');
        $depositsPendingSum = (float) $depositSubmissions
            ->where('status', DepositCollectionSubmission::STATUS_PENDING)
            ->sum('amount');

        $defaultTab = $pigmiAccount ? 'daily' : ($deposits->isNotEmpty() ? 'deposits' : 'daily');
        $activeTab = in_array($request->input('tab'), ['daily', 'deposits'], true)
            ? (string) $request->input('tab')
            : $defaultTab;

        $restrictedBranchId = $this->getRestrictedBranchId();
        $pigmiAgents = Agent::active()
            ->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_enabled', true))
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('admin.pigmi.customer-show', compact(
            'customer',
            'activeTab',
            'pigmiAccount',
            'pigmiLedgerEntries',
            'pigmiCollections',
            'pigmiPendingSum',
            'pigmiAccruedInterest',
            'pigmiTotalWithInterest',
            'deposits',
            'depositSummaries',
            'depositSubmissions',
            'depositAssignments',
            'depositsTotalCollected',
            'depositsPendingSum',
            'pigmiAgents',
            'defaultInterestRate'
        ));
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        if ($request->input('creation_mode') === 'new' || (! $request->filled('customer_id') && $request->filled('name'))) {
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'mobile' => ['required', 'string', 'min:10', 'max:20'],
                'email' => ['nullable', 'email', 'max:255'],
                'address' => ['nullable', 'string', 'max:500'],
                'pin_code' => ['nullable', 'string', 'max:20'],
                'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
                'assigned_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
                'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
                'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);

            $restrictedBranchId = $this->getRestrictedBranchId();
            if ($restrictedBranchId !== null) {
                $validated['branch_id'] = $restrictedBranchId;
            }

            if (! empty($validated['assigned_agent_id'])) {
                $agent = Agent::with('pigmiSetting')->findOrFail((int) $validated['assigned_agent_id']);
                $this->authorizeBranchScope($agent->branch_id);
                if (! $agent->isPigmiEnabled()) {
                    return back()->with('error', "Agent '{$agent->name}' is not enabled for Pigmi Collection.");
                }
            }

            if ($request->has('enable_target') && ! $request->boolean('enable_target')) {
                $validated['target_amount'] = 0;
            }

            $account = $this->pigmiService->createSeparateCustomer($validated, $request->user());

            return redirect()->route('admin.pigmi.customers')
                ->with('success', "Pigmi customer '{$account->customer->name}' created ({$account->pigmi_account_number}).");
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'assigned_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (
            ($request->has('enable_target') && ! $request->boolean('enable_target'))
            || ! array_key_exists('target_amount', $validated)
            || $validated['target_amount'] === null
            || $validated['target_amount'] === ''
        ) {
            $validated['target_amount'] = 0;
        }

        $customer = Customer::findOrFail((int) $validated['customer_id']);
        $this->authorizeBranchScope($customer->branch_id);

        if (! empty($validated['assigned_agent_id'])) {
            $agent = Agent::with('pigmiSetting')->findOrFail((int) $validated['assigned_agent_id']);
            $this->authorizeBranchScope($agent->branch_id);
            if (! $agent->isPigmiEnabled()) {
                return back()->with('error', "Agent '{$agent->name}' is not enabled for Pigmi Collection.");
            }
        }

        $account = $this->pigmiService->enrollOrUpdateCustomerAccount($customer, $validated, $request->user());

        return redirect()->route('admin.pigmi.customers')
            ->with('success', "Customer '{$customer->name}' enrolled into Pigmi Collection ({$account->pigmi_account_number}).");
    }

    public function updateCustomer(Request $request, PigmiCustomerAccount $pigmiCustomerAccount): RedirectResponse
    {
        $this->authorizeBranchScope($pigmiCustomerAccount->branch_id);

        $validated = $request->validate([
            'assigned_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['required', Rule::in([
                PigmiCustomerAccount::STATUS_ACTIVE,
                PigmiCustomerAccount::STATUS_COMPLETED,
                PigmiCustomerAccount::STATUS_INACTIVE,
            ])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (
            ($request->has('enable_target') && ! $request->boolean('enable_target'))
            || ! array_key_exists('target_amount', $validated)
            || $validated['target_amount'] === null
            || $validated['target_amount'] === ''
        ) {
            $validated['target_amount'] = 0;
        }

        if (! empty($validated['assigned_agent_id'])) {
            $agent = Agent::with('pigmiSetting')->findOrFail((int) $validated['assigned_agent_id']);
            $this->authorizeBranchScope($agent->branch_id);
            if (! $agent->isPigmiEnabled()) {
                return back()->with('error', "Agent '{$agent->name}' does not have Pigmi Collection enabled.");
            }
        }

        $this->pigmiService->enrollOrUpdateCustomerAccount($pigmiCustomerAccount->customer, $validated, $request->user());

        return redirect()->route('admin.pigmi.customers')
            ->with('success', "Pigmi account '{$pigmiCustomerAccount->pigmi_account_number}' updated successfully.");
    }

    /**
     * 3. Agent Management (Unified Registry)
     */
    public function agents(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = Agent::with(['branch', 'rank', 'pigmiSetting', 'user.roles'])
            ->withCount(['pigmiCustomerAccounts as assigned_customers_count'])
            ->whereHas('pigmiSetting')
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            });

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }
        if ($request->filled('mode')) {
            $mode = $request->input('mode');
            $query->whereHas('pigmiSetting', function ($q) use ($mode): void {
                if ($mode === 'pigmi_only') {
                    $q->where('is_pigmi_only', true);
                } elseif ($mode === 'existing') {
                    $q->where('is_pigmi_only', false);
                }
            });
        }
        if ($request->filled('enabled')) {
            $enabled = $request->input('enabled') === '1';
            $query->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_enabled', $enabled));
        }

        $agents = $query->orderBy('name')->paginate(20)->withQueryString();

        $verifiedTotals = PigmiCollection::where('status', PigmiCollection::STATUS_VERIFIED)
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->selectRaw('agent_id, SUM(amount) as verified_total, COUNT(*) as verified_count')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        $pendingCounts = PigmiCollection::where('status', PigmiCollection::STATUS_PENDING)
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->selectRaw('agent_id, COUNT(*) as pending_count')
            ->groupBy('agent_id')
            ->pluck('pending_count', 'agent_id');

        $statsBase = Agent::pigmiConfigured()
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            });

        $stats = [
            'total_collection_agents' => (clone $statsBase)->count(),
            'dedicated_count' => (clone $statsBase)->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_only', true))->count(),
            'dual_role_count' => (clone $statsBase)->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_only', false))->count(),
            'enabled_count' => (clone $statsBase)->whereHas('pigmiSetting', fn ($q) => $q->where('is_pigmi_enabled', true))->count(),
        ];

        return view('admin.pigmi.agents', compact('agents', 'verifiedTotals', 'pendingCounts', 'stats'));
    }

    /**
     * 3b. Dedicated Collection Agent Profile & Performance Show Page
     */
    public function showAgent(Agent $agent): View|RedirectResponse
    {
        $this->authorizeBranchScope($agent->branch_id);

        $agent->load(['branch', 'rank', 'pigmiSetting.configuredBy', 'user.roles']);

        if (! $agent->pigmiSetting) {
            return redirect()->route('admin.pigmi.agents')
                ->with('error', "Agent '{$agent->name}' is not configured as a Pigmi Collection Agent.");
        }

        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();

        $summaryRow = PigmiCollection::where('agent_id', $agent->id)
            ->selectRaw('
                COALESCE(SUM(CASE WHEN status = ? AND collection_date = ? THEN amount ELSE 0 END), 0) as today_verified_amount,
                SUM(CASE WHEN status = ? AND collection_date = ? THEN 1 ELSE 0 END) as today_verified_count,
                COALESCE(SUM(CASE WHEN status = ? AND collection_date = ? AND payment_method = ? THEN amount ELSE 0 END), 0) as today_cash_amount,
                COALESCE(SUM(CASE WHEN status = ? AND collection_date = ? AND payment_method = ? THEN amount ELSE 0 END), 0) as today_upi_amount,
                COALESCE(SUM(CASE WHEN status = ? AND collection_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as month_verified_amount,
                SUM(CASE WHEN status = ? AND collection_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as month_verified_count,
                COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as total_verified_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_verified_count,
                COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as pending_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count,
                COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as rejected_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_count
            ', [
                PigmiCollection::STATUS_VERIFIED, $today,
                PigmiCollection::STATUS_VERIFIED, $today,
                PigmiCollection::STATUS_VERIFIED, $today, PigmiCollection::PAYMENT_METHOD_CASH,
                PigmiCollection::STATUS_VERIFIED, $today, PigmiCollection::PAYMENT_METHOD_UPI_QR,
                PigmiCollection::STATUS_VERIFIED, $monthStart, $monthEnd,
                PigmiCollection::STATUS_VERIFIED, $monthStart, $monthEnd,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->first();

        $collectionStats = [
            'today_verified_amount' => (float) ($summaryRow?->today_verified_amount ?? 0),
            'today_verified_count' => (int) ($summaryRow?->today_verified_count ?? 0),
            'today_cash_amount' => (float) ($summaryRow?->today_cash_amount ?? 0),
            'today_upi_amount' => (float) ($summaryRow?->today_upi_amount ?? 0),
            'month_verified_amount' => (float) ($summaryRow?->month_verified_amount ?? 0),
            'month_verified_count' => (int) ($summaryRow?->month_verified_count ?? 0),
            'total_verified_amount' => (float) ($summaryRow?->total_verified_amount ?? 0),
            'total_verified_count' => (int) ($summaryRow?->total_verified_count ?? 0),
            'pending_amount' => (float) ($summaryRow?->pending_amount ?? 0),
            'pending_count' => (int) ($summaryRow?->pending_count ?? 0),
            'rejected_amount' => (float) ($summaryRow?->rejected_amount ?? 0),
            'rejected_count' => (int) ($summaryRow?->rejected_count ?? 0),
        ];

        $limitUsage = $this->pigmiService->getAgentLimitUsage($agent);

        $assignedAccounts = PigmiCustomerAccount::with(['customer', 'branch'])
            ->where('assigned_agent_id', $agent->id)
            ->orderByDesc('id')
            ->get();

        $recentCollections = PigmiCollection::with(['customer', 'pigmiCustomerAccount', 'verifier'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(25)
            ->get();

        $branches = Branch::active()->orderBy('name')->get();
        $agentLoginLink = route('agent.login');
        $schemes = DepositScheme::where('status', DepositScheme::STATUS_ACTIVE)->orderBy('name')->get();
        $enabledSchemeIds = $agent->schemePermissions()->where('is_enabled', true)->pluck('deposit_scheme_id')->all();

        return view('admin.pigmi.agent-show', compact(
            'agent',
            'collectionStats',
            'limitUsage',
            'assignedAccounts',
            'recentCollections',
            'branches',
            'agentLoginLink',
            'schemes',
            'enabledSchemeIds'
        ));
    }

    /**
     * 3c. Update Collection Agent basic profile details (Super Admin only).
     */
    public function updateAgent(Request $request, Agent $agent): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can update collection agent profiles.');
        }

        if (! $agent->pigmiSetting) {
            return redirect()->route('admin.pigmi.agents')
                ->with('error', "Agent '{$agent->name}' is not configured as a Pigmi Collection Agent.");
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Agent::uniqueEmailValidationRule($agent->id),
                Rule::unique('users', 'email')->ignore($agent->user_id),
            ],
            'phone' => ['required', 'string', 'max:20'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'joining_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in([Agent::STATUS_ACTIVE, Agent::STATUS_INACTIVE])],
            'password' => ['nullable', 'string', 'min:6', 'max:64'],
        ]);

        $oldValues = $agent->only(['name', 'email', 'phone', 'branch_id', 'place', 'address', 'joining_date', 'status']);
        $branchId = ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        DB::transaction(function () use ($agent, $validated, $branchId, $oldValues, $request): void {
            $agentUpdate = [
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'phone' => trim($validated['phone']),
                'branch_id' => $branchId,
                'place' => isset($validated['place']) ? trim((string) $validated['place']) : null,
                'address' => isset($validated['address']) ? trim((string) $validated['address']) : null,
                'status' => $validated['status'],
            ];

            if (! empty($validated['joining_date'])) {
                $agentUpdate['joining_date'] = $validated['joining_date'];
            }

            if (! empty($validated['password'])) {
                $agentUpdate['password'] = Hash::make($validated['password']);
            }

            Agent::releaseTrashedUniqueConflicts($agent->agent_id, $validated['email'], $agent->id);
            $agent->update($agentUpdate);

            if (! empty($validated['password'])) {
                $agent->saveViewablePassword((string) $validated['password']);
            }

            if ($agent->user) {
                $userUpdate = [
                    'name' => $agent->name,
                    'email' => $agent->email,
                    'branch_id' => $branchId,
                ];
                if (! empty($validated['password'])) {
                    $userUpdate['password'] = Hash::make($validated['password']);
                }
                $agent->user->update($userUpdate);
            }

            AuditLog::record(
                event: 'pigmi_collection_agent_updated',
                description: "Updated Pigmi Collection Agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $agent,
                oldValues: $oldValues,
                newValues: $agent->only(['name', 'email', 'phone', 'branch_id', 'place', 'address', 'status']),
                branchId: $agent->branch_id,
                user: $request->user()
            );
        });

        return redirect()->route('admin.pigmi.agents.show', $agent)
            ->with('success', "Collection Agent '{$agent->name}' updated successfully.");
    }

    /**
     * 4. Option A — Existing Agent Activation
     */
    public function activateExistingForm(Request $request): View
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can activate existing agents for Pigmi Collection.');
        }

        $existingAgents = Agent::active()
            ->with(['branch', 'rank', 'pigmiSetting'])
            ->where(function ($q): void {
                $q->whereDoesntHave('pigmiSetting')
                    ->orWhereHas('pigmiSetting', fn ($sq) => $sq->where('is_pigmi_only', false));
            })
            ->orderBy('name')
            ->get();

        $customers = Customer::with(['branch', 'pigmiAccount'])
            ->where('status', Customer::STATUS_ACTIVE)
            ->orderBy('name')
            ->get();

        $selectedAgent = $request->filled('agent_id')
            ? Agent::with('pigmiSetting')->find((int) $request->input('agent_id'))
            : null;

        return view('admin.pigmi.activate-existing', compact('existingAgents', 'customers', 'selectedAgent'));
    }

    public function activateExistingStore(Request $request): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can activate existing agents for Pigmi Collection.');
        }

        $validated = $request->validate([
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'is_pigmi_enabled' => ['nullable', 'boolean'],
            'per_transaction_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'daily_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'monthly_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'daily_transaction_limit' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'customer_ids' => ['nullable', 'array'],
            'customer_ids.*' => ['integer', 'exists:customers,id'],
            'default_target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $agent = Agent::findOrFail((int) $validated['agent_id']);

        $limitsDisabled = $request->has('enable_limits') && ! $request->boolean('enable_limits');
        $targetDisabled = $request->has('enable_target') && ! $request->boolean('enable_target');

        $existingAccounts = ! empty($validated['customer_ids'])
            ? PigmiCustomerAccount::whereIn('customer_id', $validated['customer_ids'])->pluck('id', 'customer_id')
            : collect();

        $assignments = collect($validated['customer_ids'] ?? [])
            ->map(fn (int $customerId): array => [
                'customer_id' => $customerId,
                'target_amount' => ($existingAccounts->has($customerId) || $targetDisabled) ? null : ($validated['default_target_amount'] ?? null),
            ])
            ->all();

        $this->pigmiService->activateExistingAgent($agent, [
            'is_pigmi_enabled' => $request->boolean('is_pigmi_enabled'),
            'per_transaction_limit' => $limitsDisabled ? null : ($validated['per_transaction_limit'] ?? null),
            'daily_collection_limit' => $limitsDisabled ? null : ($validated['daily_collection_limit'] ?? null),
            'monthly_collection_limit' => $limitsDisabled ? null : ($validated['monthly_collection_limit'] ?? null),
            'daily_transaction_limit' => $limitsDisabled ? null : ($validated['daily_transaction_limit'] ?? null),
            'notes' => $validated['notes'] ?? null,
        ], $assignments, $request->user());

        return redirect()->route('admin.pigmi.agents')
            ->with('success', "Existing agent '{$agent->name}' ({$agent->agent_id}) updated for Pigmi Collection using their existing login credentials.");
    }

    /**
     * 5. Option B — Create New Collection Agent
     */
    public function createCollectionAgentForm(): View
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can create new Pigmi Collection agents.');
        }

        $branches = Branch::active()->orderBy('name')->get();
        $customers = Customer::with('pigmiAccount.assignedAgent')
            ->where('status', Customer::STATUS_ACTIVE)
            ->orderBy('name')
            ->get();
        $nextAgentId = app(NumberingService::class)->previewNext('agent');

        return view('admin.pigmi.create-agent', compact('branches', 'customers', 'nextAgentId'));
    }

    public function createCollectionAgentStore(Request $request): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can create new Pigmi Collection agents.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => array_merge(['nullable', 'string', 'max:50'], Agent::uniqueCodeValidationRules()),
            'email' => ['required', 'email', 'max:255', Agent::uniqueEmailValidationRule(), Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 \-]{6,18}$/', $this->phoneNotUsedByAnotherAgent()],
            'password' => ['nullable', 'string', 'min:6', 'max:64'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'rank_id' => ['nullable', 'integer', 'exists:ranks,id'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'joining_date' => ['nullable', 'date'],
            'per_transaction_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'daily_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'monthly_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'daily_transaction_limit' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'customer_ids' => ['nullable', 'array'],
            'customer_ids.*' => ['integer', 'exists:customers,id'],
            'default_target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'send_welcome_email' => ['nullable', 'boolean'],
        ], [
            'email.unique' => 'This email already has an account. For an existing agent, use “Activate Existing”.',
            'phone.regex' => 'Enter a valid phone number (digits only, at least 7).',
        ]);

        $this->ensureCollectionLimitsAreConsistent($validated);

        $existingAccounts = ! empty($validated['customer_ids'])
            ? PigmiCustomerAccount::whereIn('customer_id', $validated['customer_ids'])->pluck('id', 'customer_id')
            : collect();

        $assignments = collect($validated['customer_ids'] ?? [])
            ->map(fn (int $customerId): array => [
                'customer_id' => $customerId,
                'target_amount' => $existingAccounts->has($customerId) ? null : ($validated['default_target_amount'] ?? null),
            ])
            ->all();

        $result = $this->pigmiService->createDedicatedCollectionAgent(
            agentData: $validated,
            limits: Arr::only($validated, ['per_transaction_limit', 'daily_collection_limit', 'monthly_collection_limit', 'daily_transaction_limit']),
            customerAssignments: $assignments,
            sendWelcomeEmail: $request->boolean('send_welcome_email'),
            actor: $request->user()
        );

        /** @var Agent $agent */
        $agent = $result['agent'];

        return redirect()->route('admin.pigmi.agents')
            ->with('success', "Pigmi Collection Agent '{$agent->name}' created successfully.")
            ->with('generated_pigmi_credentials', [
                'name' => $agent->name,
                'agent_id' => $agent->agent_id,
                'email' => $agent->email,
                'password' => $result['raw_password'],
                'email_dispatched' => $result['email_dispatched'],
            ]);
    }

    private function phoneNotUsedByAnotherAgent(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $owner = Agent::where('phone', trim((string) $value))->first();

            if ($owner) {
                $fail("This phone number belongs to {$owner->name} ({$owner->agent_id}). For an existing agent, use “Activate Existing”.");
            }
        };
    }

    /**
     * A smaller period can never usefully allow more than a larger one. Blank or zero means no limit.
     *
     * @param  array<string, mixed>  $limits
     */
    private function ensureCollectionLimitsAreConsistent(array $limits): void
    {
        $perTransaction = (float) ($limits['per_transaction_limit'] ?? 0);
        $daily = (float) ($limits['daily_collection_limit'] ?? 0);
        $monthly = (float) ($limits['monthly_collection_limit'] ?? 0);
        $errors = [];

        if ($daily > 0 && $perTransaction > $daily) {
            $errors['per_transaction_limit'] = 'The per transaction limit cannot be more than the daily limit.';
        }

        if ($monthly > 0 && $daily > $monthly) {
            $errors['daily_collection_limit'] = 'The daily limit cannot be more than the monthly limit.';
        }

        if ($monthly > 0 && $perTransaction > $monthly) {
            $errors['per_transaction_limit'] = 'The per transaction limit cannot be more than the monthly limit.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * 6. Agent Collection Limits
     */
    public function limits(Request $request): View
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can configure agent collection limits.');
        }

        $agents = Agent::with(['branch', 'rank', 'pigmiSetting'])
            ->whereHas('pigmiSetting')
            ->orderBy('name')
            ->get()
            ->map(function (Agent $agent): array {
                return [
                    'agent' => $agent,
                    'setting' => $agent->pigmiSetting,
                    'usage' => $this->pigmiService->getAgentLimitUsage($agent),
                ];
            });

        $selectedAgentId = $request->filled('agent_id') ? (int) $request->input('agent_id') : null;

        return view('admin.pigmi.limits', compact('agents', 'selectedAgentId'));
    }

    public function updateLimits(Request $request, Agent $agent): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can configure agent collection limits.');
        }

        $validated = $request->validate([
            'is_pigmi_enabled' => ['nullable', 'boolean'],
            'allow_cash' => ['nullable', 'boolean'],
            'allow_upi' => ['nullable', 'boolean'],
            'allow_new_customer_registration' => ['nullable', 'boolean'],
            'auto_assign_registered_customers' => ['nullable', 'boolean'],
            'pigmi_daily_enabled' => ['nullable', 'boolean'],
            'allow_all_schemes' => ['nullable', 'boolean'],
            'scheme_ids' => ['nullable', 'array'],
            'scheme_ids.*' => ['integer', 'exists:deposit_schemes,id'],
            'per_transaction_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'daily_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'monthly_collection_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'daily_transaction_limit' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $limitsDisabled = $request->has('enable_limits') && ! $request->boolean('enable_limits');

        $payload = [
            'is_pigmi_enabled' => $request->boolean('is_pigmi_enabled', false),
            'per_transaction_limit' => $limitsDisabled ? null : ($validated['per_transaction_limit'] ?? null),
            'daily_collection_limit' => $limitsDisabled ? null : ($validated['daily_collection_limit'] ?? null),
            'monthly_collection_limit' => $limitsDisabled ? null : ($validated['monthly_collection_limit'] ?? null),
            'daily_transaction_limit' => $limitsDisabled ? null : ($validated['daily_transaction_limit'] ?? null),
            'notes' => $validated['notes'] ?? null,
        ];

        foreach (['allow_cash', 'allow_upi', 'allow_new_customer_registration', 'auto_assign_registered_customers', 'pigmi_daily_enabled', 'allow_all_schemes'] as $permKey) {
            if ($request->has($permKey)) {
                $payload[$permKey] = $request->boolean($permKey);
            }
        }
        if ($request->has('permissions_form_submitted')) {
            $payload['allow_cash'] = $request->boolean('allow_cash', false);
            $payload['allow_upi'] = $request->boolean('allow_upi', false);
            $payload['allow_new_customer_registration'] = $request->boolean('allow_new_customer_registration', false);
            $payload['auto_assign_registered_customers'] = $request->boolean('auto_assign_registered_customers', false);
            $payload['pigmi_daily_enabled'] = $request->boolean('pigmi_daily_enabled', false);
            $payload['allow_all_schemes'] = $request->boolean('allow_all_schemes', false);
            $payload['scheme_ids'] = $validated['scheme_ids'] ?? [];
        }

        $this->pigmiService->updateAgentLimits($agent, $payload, $request->user());

        return back()->with('success', "Updated collection permissions & limits for '{$agent->name}'.");
    }

    public function toggleAgentStatus(Request $request, Agent $agent): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can toggle Pigmi agent permission.');
        }

        $setting = PigmiAgentSetting::where('agent_id', $agent->id)->firstOrFail();
        $newEnabled = ! $setting->is_pigmi_enabled;

        $this->pigmiService->updateAgentLimits($agent, [
            'is_pigmi_enabled' => $newEnabled,
            'per_transaction_limit' => $setting->per_transaction_limit,
            'daily_collection_limit' => $setting->daily_collection_limit,
            'monthly_collection_limit' => $setting->monthly_collection_limit,
            'daily_transaction_limit' => $setting->daily_transaction_limit,
        ], $request->user());

        return back()->with('success', "Pigmi permission for '{$agent->name}' is now ".($newEnabled ? 'Enabled' : 'Disabled').'.');
    }

    /**
     * 7. Bank QR Management
     */
    public function bankQr(Request $request): View
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can manage the global Bank QR settings.');
        }

        $previewAmount = $request->filled('preview_amount') ? (float) $request->input('preview_amount') : 500.00;
        $qrConfig = $this->qrService->getBankQrConfig($previewAmount, 'Pigmi Collection');

        return view('admin.pigmi.bank-qr', compact('qrConfig', 'previewAmount'));
    }

    public function updateBankQr(Request $request): RedirectResponse
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can manage the global Bank QR settings.');
        }

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:150'],
            'payee_name' => ['required', 'string', 'max:150'],
            'upi_id' => ['nullable', 'string', 'max:150', 'regex:/^$|^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+$/'],
            'qr_enabled' => ['nullable', 'boolean'],
            'auto_verify_upi' => ['nullable', 'boolean'],
            'remove_qr_image' => ['nullable', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'qr_raw_payload' => ['nullable', 'string', 'max:2000'],
        ], [
            'upi_id.regex' => 'Please enter a valid UPI ID format (e.g., multicred@sbi).',
        ]);

        $this->qrService->updateSettings([
            'bank_name' => $validated['bank_name'],
            'payee_name' => $validated['payee_name'],
            'upi_id' => $validated['upi_id'] ?? '',
            'qr_enabled' => $request->boolean('qr_enabled', false),
            'auto_verify_upi' => $request->boolean('auto_verify_upi', false),
            'remove_qr_image' => $request->boolean('remove_qr_image', false),
            'qr_raw_payload' => $validated['qr_raw_payload'] ?? '',
        ], $request->file('qr_image'), $request->user());

        return redirect()->route('admin.pigmi.bank-qr')
            ->with('success', 'Bank UPI QR settings updated successfully.');
    }

    public function previewDynamicQr(Request $request): JsonResponse
    {
        $amount = max(1, (float) $request->input('amount', 500));
        $qrConfig = $this->qrService->getBankQrConfig($amount, 'Pigmi Collection');

        return response()->json([
            'upi_uri' => $qrConfig['prefilled_upi_uri'],
            'qr_svg' => $qrConfig['qr_svg'],
            'qr_svg_data_uri' => $qrConfig['qr_svg_data_uri'],
        ]);
    }

    /**
     * 8. Payment Verification
     */
    public function verifications(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = PigmiCollection::with([
            'customer',
            'agent',
            'branch',
            'pigmiCustomerAccount',
            'verifier',
            'rejector',
        ])->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        $countsBase = PigmiCollection::query()
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        $counts = [
            'pending' => (clone $countsBase)->where('status', PigmiCollection::STATUS_PENDING)->count(),
            'verified' => (clone $countsBase)->where('status', PigmiCollection::STATUS_VERIFIED)->count(),
            'rejected' => (clone $countsBase)->where('status', PigmiCollection::STATUS_REJECTED)->count(),
        ];

        $defaultStatus = $counts['pending'] > 0 ? 'PENDING' : 'ALL';
        $statusFilter = strtoupper((string) $request->input('status', $defaultStatus));
        if ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', PigmiCollection::normalizePaymentMethod((string) $request->input('payment_method')));
        }
        if ($request->filled('agent_id')) {
            $query->where('agent_id', (int) $request->input('agent_id'));
        }
        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('collection_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('collection_date', '<=', $request->input('date_to'));
        }

        $collections = $query->latest('id')->paginate(20)->withQueryString();

        $agents = Agent::whereHas('pigmiSetting')
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $depositQuery = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer', 'agent', 'verifiedBy', 'rejectedBy'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->when($statusFilter !== '' && $statusFilter !== 'ALL', fn ($q) => $q->where('status', $statusFilter));

        if ($request->filled('payment_method')) {
            $depositQuery->where('payment_method', PigmiCollection::normalizePaymentMethod((string) $request->input('payment_method')));
        }
        if ($request->filled('agent_id')) {
            $depositQuery->where('agent_id', (int) $request->input('agent_id'));
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $depositQuery->where(function ($q) use ($term): void {
                $q->where('collection_number', 'like', "%{$term}%")
                    ->orWhere('utr_number', 'like', "%{$term}%")
                    ->orWhereHas('deposit', fn ($dq) => $dq->where('deposit_number', 'like', "%{$term}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$term}%")->orWhere('customer_number', 'like', "%{$term}%"));
            });
        }
        if ($request->filled('date_from')) {
            $depositQuery->whereDate('collection_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $depositQuery->whereDate('collection_date', '<=', $request->input('date_to'));
        }

        $depositSubmissions = $depositQuery->latest('id')->limit(30)->get();

        $upiValidator = app(UpiPaymentValidationService::class);
        $pigmiWarnings = [];
        foreach ($collections as $col) {
            $pigmiWarnings[$col->id] = $upiValidator->analyzeWarningsForRecord(
                moduleType: 'pigmi',
                recordId: (int) $col->id,
                utr: $col->utr_number,
                paymentMethod: (string) $col->payment_method,
                screenshotPath: $col->screenshot_path,
                transactionDate: $col->transaction_date?->toDateString(),
                transactionTime: $col->transaction_time,
                transactionAt: $col->transaction_at,
                ocrCaptureUsed: (bool) $col->ocr_capture_used,
                ocrCorrected: (bool) $col->ocr_corrected,
                ocrRawUtr: $col->ocr_raw_utr,
                ocrRawDate: $col->ocr_raw_date,
                ocrRawTime: $col->ocr_raw_time,
                collectionDate: $col->collection_date,
            );
        }

        $depositWarnings = [];
        foreach ($depositSubmissions as $sub) {
            $depositWarnings[$sub->id] = $upiValidator->analyzeWarningsForRecord(
                moduleType: 'deposit',
                recordId: (int) $sub->id,
                utr: $sub->utr_number,
                paymentMethod: (string) $sub->payment_method,
                screenshotPath: $sub->screenshot_path,
                transactionDate: $sub->transaction_date?->toDateString(),
                transactionTime: $sub->transaction_time,
                transactionAt: $sub->transaction_at,
                ocrCaptureUsed: (bool) $sub->ocr_capture_used,
                ocrCorrected: (bool) $sub->ocr_corrected,
                ocrRawUtr: $sub->ocr_raw_utr,
                ocrRawDate: $sub->ocr_raw_date,
                ocrRawTime: $sub->ocr_raw_time,
                collectionDate: $sub->collection_date,
            );
        }

        return view('admin.pigmi.verifications', compact(
            'collections',
            'counts',
            'statusFilter',
            'agents',
            'depositSubmissions',
            'pigmiWarnings',
            'depositWarnings'
        ));
    }

    public function verify(Request $request, PigmiCollection $pigmiCollection): RedirectResponse
    {
        $this->authorizeBranchScope($pigmiCollection->branch_id);

        $validated = $request->validate([
            'verification_remarks' => ['nullable', 'string', 'max:1000'],
            'allow_advance' => ['nullable', 'boolean'],
        ]);

        $verified = $this->pigmiService->verifyCollection(
            $pigmiCollection,
            $request->user(),
            $validated['verification_remarks'] ?? null,
            false,
            $request->boolean('allow_advance')
        );

        return back()->with('success', "Payment {$verified->collection_number} verified! Receipt {$verified->receipt_number} generated and customer ledger updated.");
    }

    public function reject(Request $request, PigmiCollection $pigmiCollection): RedirectResponse
    {
        $this->authorizeBranchScope($pigmiCollection->branch_id);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $rejected = $this->pigmiService->rejectCollection(
            $pigmiCollection,
            $request->user(),
            $validated['rejection_reason']
        );

        return back()->with('success', "Payment {$rejected->collection_number} rejected with reason recorded.");
    }

    public function sendReceiptEmail(Request $request, PigmiCollection $pigmiCollection): RedirectResponse
    {
        $this->authorizeBranchScope($pigmiCollection->branch_id);

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $sentTo = $this->pigmiService->sendCollectionInvoiceEmail(
            collection: $pigmiCollection,
            email: $validated['email'] ?? null,
            actor: $request->user()
        );

        return back()->with('success', "Pigmi collection invoice sent to {$sentTo}.");
    }

    public function receipt(PigmiCollection $pigmiCollection): View
    {
        $this->authorizeBranchScope($pigmiCollection->branch_id);

        if ($pigmiCollection->isRejected() || strtoupper((string) $pigmiCollection->status) === PigmiCollection::STATUS_REVERSED) {
            abort(403, 'Receipt is not available for rejected or reversed collections.');
        }

        $pigmiCollection->load(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);

        return view('admin.pigmi.receipt', compact('pigmiCollection'));
    }

    /**
     * Public cryptographically signed receipt for Flutter mobile WebView/browser access.
     */
    public function signedReceipt(PigmiCollection $pigmiCollection): View
    {
        if ($pigmiCollection->isRejected() || strtoupper((string) $pigmiCollection->status) === PigmiCollection::STATUS_REVERSED) {
            abort(403, 'Receipt is not available for rejected or reversed collections.');
        }

        $pigmiCollection->load(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);

        return view('admin.pigmi.receipt', compact('pigmiCollection'));
    }

    /**
     * Public cryptographically signed deposit collection receipt for Flutter mobile WebView/browser access.
     */
    public function signedDepositReceipt(DepositCollectionSubmission $submission): View
    {
        if ($submission->isRejected() || $submission->isReversed()) {
            abort(403, 'Receipt is not available for rejected or reversed submissions.');
        }

        $submission->load(['deposit', 'scheme', 'customer', 'agent', 'branch', 'verifiedBy']);
        $isPending = $submission->isPending();
        $receiptNumber = $isPending
            ? $submission->collection_number.'-ACK'
            : (trim((string) $submission->receipt_number) !== '' ? (string) $submission->receipt_number : ($submission->collection_number ?: 'deposit-receipt-'.$submission->id));

        return view('agent.pigmi.receipt', [
            'isDeposit' => true,
            'isPending' => $isPending,
            'receiptNumber' => $receiptNumber,
            'collectionNumber' => (string) $submission->collection_number,
            'accountLabel' => 'Deposit A/C',
            'accountNumber' => (string) ($submission->deposit?->deposit_number ?? ''),
            'schemeName' => (string) ($submission->scheme?->name ?? 'Deposit'),
            'customerName' => (string) ($submission->customer?->name ?? ''),
            'customerNumber' => (string) ($submission->customer?->customer_number ?? ''),
            'customerMobile' => (string) ($submission->customer?->mobile ?? ''),
            'customerEmail' => $submission->customer?->email,
            'branchName' => $submission->branch?->name,
            'branchCode' => $submission->branch?->code,
            'agentName' => (string) ($submission->agent?->name ?? ''),
            'agentCode' => (string) ($submission->agent?->agent_id ?? ''),
            'amount' => (float) $submission->amount,
            'amountInWords' => CurrencyFormatter::toWords((float) $submission->amount, true),
            'collectionDate' => $submission->collection_date?->format('d M Y'),
            'paymentMethod' => (string) $submission->payment_method,
            'utrNumber' => (string) ($submission->utr_number ?? ''),
            'bankName' => $submission->qr_bank_name,
            'upiId' => $submission->qr_upi_id,
            'ledgerBeforeBalance' => (float) ($submission->ledger_before_balance ?? 0),
            'ledgerAfterBalance' => (float) ($submission->ledger_after_balance ?? 0),
            'verifiedBy' => $submission->verifiedBy?->name,
            'verifiedAt' => $submission->verified_at?->format('d M Y, h:i A'),
            'status' => (string) $submission->status,
            'backUrl' => null,
            'pdfUrl' => null,
            'emailActionUrl' => null,
            'whatsappMessage' => null,
        ]);
    }

    /**
     * Authenticated Admin view/download of Pigmi UPI payment screenshot evidence.
     */
    public function collectionEvidence(PigmiCollection $pigmiCollection): StreamedResponse
    {
        $this->authorizeBranchScope($pigmiCollection->branch_id);

        return $this->streamEvidenceFile($pigmiCollection->screenshot_path);
    }

    /**
     * Authenticated Admin view/download of Deposit Scheme UPI payment screenshot evidence.
     */
    public function depositSubmissionEvidence(DepositCollectionSubmission $submission): StreamedResponse
    {
        $submission->loadMissing('deposit');
        $this->authorizeBranchScope($submission->branch_id ?? $submission->deposit?->branch_id);

        return $this->streamEvidenceFile($submission->screenshot_path);
    }

    /**
     * Signed temporary payment evidence endpoint for Flutter mobile client image rendering.
     */
    public function signedEvidence(string $type, int $id): StreamedResponse
    {
        $path = match ($type) {
            'deposit' => DepositCollectionSubmission::findOrFail($id)->screenshot_path,
            'kyc' => CustomerKyc::findOrFail($id)->id_document_path,
            default => PigmiCollection::findOrFail($id)->screenshot_path,
        };

        return $this->streamEvidenceFile($path);
    }

    protected function streamEvidenceFile(?string $path): StreamedResponse
    {
        if (empty($path) || str_contains($path, '..')) {
            abort(404, 'Payment evidence image not found.');
        }

        $clean = ltrim((string) preg_replace('#^/?storage/#', '', $path), '/');
        $disk = null;

        if (Storage::disk('local')->exists($clean)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($clean)) {
            $disk = 'public';
        }

        if ($disk === null) {
            abort(404, 'Payment evidence image not found.');
        }

        return Storage::disk($disk)->response($clean, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * 9. Customer Ledger
     */
    public function ledgerIndex(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $query = PigmiCustomerAccount::with(['customer', 'assignedAgent', 'branch', 'ledgers:id,pigmi_customer_account_id,pigmi_collection_id,entry_type,amount,collection_date'])
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }
        if ($request->filled('agent_id')) {
            $query->where('assigned_agent_id', (int) $request->input('agent_id'));
        }

        $accounts = $query->orderByDesc('total_verified_deposits')->paginate(20)->withQueryString();
        $agents = Agent::whereHas('pigmiSetting')
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $totals = [
            'verified' => (float) PigmiCustomerAccount::when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))->sum('total_verified_deposits'),
            'outstanding' => (float) PigmiCustomerAccount::when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))->sum('outstanding_balance'),
            'target' => (float) PigmiCustomerAccount::when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))->sum('target_amount'),
        ];

        return view('admin.pigmi.ledger-index', compact('accounts', 'agents', 'totals'));
    }

    public function ledgerShow(PigmiCustomerAccount $pigmiCustomerAccount): View
    {
        $this->authorizeBranchScope($pigmiCustomerAccount->branch_id);

        $pigmiCustomerAccount->load(['customer', 'assignedAgent', 'branch', 'ledgers:id,pigmi_customer_account_id,pigmi_collection_id,entry_type,amount,collection_date']);

        $ledgerEntries = PigmiCustomerLedger::with(['agent', 'verifier', 'collection'])
            ->where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->latest('id')
            ->get();

        $allSubmissions = PigmiCollection::with(['agent', 'verifier', 'rejector'])
            ->where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->latest('id')
            ->get();

        $accruedInterest = $pigmiCustomerAccount->calculateAccruedInterest();
        $totalWithInterest = $pigmiCustomerAccount->getTotalWithInterest();

        return view('admin.pigmi.ledger-show', compact(
            'pigmiCustomerAccount',
            'ledgerEntries',
            'allSubmissions',
            'accruedInterest',
            'totalWithInterest'
        ));
    }

    /**
     * Pigmi Interest Rate Management
     */
    public function interestRates(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        $query = PigmiCustomerAccount::with([
            'customer',
            'assignedAgent',
            'branch',
            'ledgers:id,pigmi_customer_account_id,pigmi_collection_id,entry_type,amount,collection_date',
        ])->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId));

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        $accounts = $query->latest('id')->paginate(20)->withQueryString();

        return view('admin.pigmi.interest-rates', compact(
            'accounts',
            'defaultInterestRate',
            'restrictedBranchId'
        ));
    }

    public function updateDefaultInterestRate(Request $request): RedirectResponse
    {
        // Rewrites the rate for every branch, so a grantable permission is not enough.
        abort_unless((bool) $request->user()?->isSuperAdmin(), 403, 'Access denied: Super Admin privileges required.');

        $validated = $request->validate([
            'default_interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'apply_to_active' => ['nullable', 'boolean'],
        ]);

        $result = $this->pigmiService->updateDefaultInterestRate(
            rate: (float) $validated['default_interest_rate'],
            applyToActive: (bool) ($validated['apply_to_active'] ?? false),
            actor: $request->user()
        );

        $message = 'Default Pigmi interest rate updated to '.number_format($result['rate'], 2).'% p.a.';
        if ($result['updated_accounts'] > 0) {
            $message .= " Applied to {$result['updated_accounts']} active Pigmi account(s).";
        }

        return back()->with('success', $message);
    }

    public function updateCustomerInterestRate(Request $request, PigmiCustomerAccount $pigmiCustomerAccount): RedirectResponse
    {
        $this->authorizeBranchScope($pigmiCustomerAccount->branch_id);

        $validated = $request->validate([
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $updated = $this->pigmiService->updateCustomerInterestRate(
            account: $pigmiCustomerAccount,
            rate: (float) $validated['interest_rate'],
            actor: $request->user()
        );

        return back()->with(
            'success',
            "Interest rate for {$updated->pigmi_account_number} updated to ".number_format((float) $updated->interest_rate, 2).'% p.a.'
        );
    }

    /**
     * 10. Collection Reports
     */
    public function reports(Request $request): View
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $reportType = (string) $request->input('report_type', 'daily');
        $filters = $request->only(['branch_id', 'agent_id', 'customer_id', 'date_from', 'date_to', 'search', 'status', 'payment_method']);

        $isPrint = $request->boolean('print');
        $report = $this->reportService->getReportData($reportType, $filters, $restrictedBranchId, $isPrint);
        $branches = $restrictedBranchId ? Branch::where('id', $restrictedBranchId)->get() : Branch::active()->orderBy('name')->get();
        $agents = Agent::whereHas('pigmiSetting')
            ->when($restrictedBranchId, function ($q) use ($restrictedBranchId): void {
                $q->where(function ($sub) use ($restrictedBranchId): void {
                    $sub->where('branch_id', $restrictedBranchId)->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();
        $customers = Customer::whereHas('pigmiAccount')
            ->when($restrictedBranchId, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->orderBy('name')
            ->get();

        return view('admin.pigmi.reports', compact('report', 'reportType', 'filters', 'branches', 'agents', 'customers', 'restrictedBranchId'));
    }

    public function exportReport(Request $request): StreamedResponse|Response
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $reportType = (string) $request->input('report_type', 'daily');
        $format = strtolower((string) $request->input('format', 'csv'));
        $filters = $request->only(['branch_id', 'agent_id', 'customer_id', 'date_from', 'date_to', 'search', 'status', 'payment_method']);

        $report = $this->reportService->getReportData($reportType, $filters, $restrictedBranchId, true);
        $slug = 'pigmi-'.$reportType.'-report-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            $meta = [
                'Report' => $report['title'],
                'Records' => (string) ($report['summary']['total_count'] ?? count($report['rows'])),
                'Verified Total' => 'Rs. '.number_format((float) ($report['summary']['verified_amount'] ?? 0), 2),
            ];
            if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
                $meta['Period'] = ($filters['date_from'] ?: 'Start').' to '.($filters['date_to'] ?: 'Now');
            }

            $pdfBinary = $this->pdfGenerator->generateTablePdf(
                title: $report['title'],
                subtitle: 'Pristine Agro and Allied Multistate Co-operative Society Ltd. - Pigmi Collection Module',
                headers: $report['headers'],
                rows: $report['rows'],
                meta: $meta
            );

            return response($pdfBinary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$slug.'.pdf"',
            ]);
        }

        if ($format === 'excel' || $format === 'xls') {
            return response()->streamDownload(function () use ($report): void {
                echo "\xEF\xBB\xBF";
                echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body>';
                echo '<h3>'.e($report['title']).'</h3>';
                echo '<table border="1"><thead><tr>';
                foreach ($report['headers'] as $h) {
                    echo '<th style="background:#14532D;color:#ffffff;font-weight:bold;">'.e($h).'</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ($report['rows'] as $row) {
                    echo '<tr>';
                    foreach ($row as $cell) {
                        echo '<td>'.e((string) $cell).'</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table></body></html>';
            }, $slug.'.xls', [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            ]);
        }

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $report['headers']);
            foreach ($report['rows'] as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $slug.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
