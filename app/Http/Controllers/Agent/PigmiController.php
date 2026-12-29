<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\DepositCollectionSubmission;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Services\CollectionAssignmentService;
use App\Services\CurrencyFormatter;
use App\Services\DepositSchemeCollectionService;
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use App\Services\SimplePdfGenerator;
use App\Services\UpiPaymentValidationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PigmiController extends Controller
{
    public const ID_TYPES = [
        'AADHAAR' => 'Aadhaar Card',
        'PAN' => 'PAN Card',
        'VOTER_ID' => 'Voter ID',
        'DRIVING_LICENCE' => 'Driving Licence',
        'PASSPORT' => 'Passport',
        'OTHER' => 'Other Government ID',
    ];

    public function __construct(
        protected PigmiCollectionService $pigmiService,
        protected PigmiQrService $qrService,
        protected CollectionAssignmentService $assignmentService,
        protected DepositSchemeCollectionService $depositCollectionService,
        protected SimplePdfGenerator $pdfGenerator,
    ) {}

    protected function resolveAuthorizedAgent(): Agent
    {
        $agent = auth()->user()?->agentProfile;
        if (! $agent || ! $agent->isActive() || ! $agent->isPigmiEnabled()) {
            abort(403, 'Pigmi Collection is not enabled for your agent account.');
        }

        return $agent;
    }

    protected function authorizePigmiAccount(Agent $agent, PigmiCustomerAccount $account): void
    {
        if (! $this->assignmentService->isAgentAuthorizedForPigmiAccount($agent, $account)) {
            abort(403, 'This customer is not assigned to your Pigmi profile.');
        }
    }

    /**
     * @return array<int, int>
     */
    protected function authorizedAccountIds(Agent $agent): array
    {
        $ids = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);

        return empty($ids) ? [0] : $ids;
    }

    /**
     * @param  Collection<int, PigmiCustomerAccount>  $accounts
     * @return array{pendingByAccount: Collection<int, mixed>, todayCollectedByAccount: Collection<int, mixed>}
     */
    protected function loadAccountRollups(Collection $accounts, string $today): array
    {
        if ($accounts->isEmpty()) {
            return [
                'pendingByAccount' => collect(),
                'todayCollectedByAccount' => collect(),
            ];
        }

        $ids = $accounts->pluck('id');

        $pendingByAccount = PigmiCollection::whereIn('pigmi_customer_account_id', $ids)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as pending_sum, COUNT(*) as pending_cnt')
            ->groupBy('pigmi_customer_account_id')
            ->get()
            ->keyBy('pigmi_customer_account_id');

        $todayCollectedByAccount = PigmiCollection::whereIn('pigmi_customer_account_id', $ids)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as today_sum')
            ->groupBy('pigmi_customer_account_id')
            ->pluck('today_sum', 'pigmi_customer_account_id');

        return [
            'pendingByAccount' => $pendingByAccount,
            'todayCollectedByAccount' => $todayCollectedByAccount,
        ];
    }

    /**
     * Pigmi Hub / Dashboard (feature parity with Flutter PigmiDashboardScreen & API).
     */
    public function dashboard(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $qrConfig = $this->qrService->getBankQrConfig();

        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $today = $nowIst->toDateString();
        $monthStart = $nowIst->copy()->startOfMonth()->toDateString();
        $monthEnd = $nowIst->copy()->endOfMonth()->toDateString();

        $authorizedIds = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);
        $authorizedIdsFilter = empty($authorizedIds) ? [0] : $authorizedIds;

        $pigmiAccountBase = PigmiCustomerAccount::query()
            ->whereIn('id', $authorizedIdsFilter)
            ->whereNull('deposit_id')
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'));

        $customerStats = (clone $pigmiAccountBase)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(outstanding_balance), 0) as outstanding_sum, COALESCE(SUM(total_verified_deposits), 0) as verified_sum')
            ->first();

        $customerQuery = (clone $pigmiAccountBase)
            ->with(['customer', 'branch', 'ledgers:id,pigmi_customer_account_id,entry_type,amount,collection_date']);

        if ($request->filled('search')) {
            $customerQuery->search((string) $request->input('search'));
        }

        $filter = strtolower(trim((string) $request->input('filter', '')));
        if ($filter === 'missed_today') {
            $customerQuery->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
                ->whereDoesntHave('collections', function ($q) use ($today): void {
                    $q->whereDate('collection_date', $today)
                        ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
                });
        } elseif ($filter === 'collected_today') {
            $customerQuery->whereHas('collections', function ($q) use ($today): void {
                $q->whereDate('collection_date', $today)
                    ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
            });
        } elseif ($filter === 'completed') {
            $customerQuery->where('status', PigmiCustomerAccount::STATUS_COMPLETED);
        }

        $customers = $customerQuery->orderBy('status')->orderByDesc('outstanding_balance')->orderByDesc('id')->get();

        $allAssignedCustomers = (clone $pigmiAccountBase)
            ->with(['customer', 'branch'])
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->orderByDesc('outstanding_balance')
            ->orderByDesc('id')
            ->get();

        $rollups = $this->loadAccountRollups($allAssignedCustomers->merge($customers)->unique('id'), $today);
        $todayCollectedByAccount = $rollups['todayCollectedByAccount'];
        $pendingByAccount = $rollups['pendingByAccount']->map(fn ($row) => (float) $row->pending_sum);

        $collectedTodayIds = PigmiCollection::whereIn('pigmi_customer_account_id', $authorizedIdsFilter)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->distinct()
            ->pluck('pigmi_customer_account_id');

        $activeCustomersCount = $allAssignedCustomers->count();
        $collectedTodayCount = $allAssignedCustomers
            ->filter(fn (PigmiCustomerAccount $acc): bool => $collectedTodayIds->contains($acc->id) || ($acc->last_collection_date?->isToday() ?? false))
            ->count();
        $missedTodayCount = max(0, $activeCustomersCount - $collectedTodayCount);

        // Next Stop: prioritize waiting customers with longest gap since last collection
        $waitingCustomers = $allAssignedCustomers
            ->filter(function (PigmiCustomerAccount $acc) use ($todayCollectedByAccount, $pendingByAccount): bool {
                $paidToday = (float) ($todayCollectedByAccount[$acc->id] ?? 0) > 0 || ($acc->last_collection_date?->isToday() ?? false);
                $available = max(0.0, (float) $acc->outstanding_balance - (float) ($pendingByAccount[$acc->id] ?? 0));
                $canCollect = $available > 0 || (float) $acc->target_amount <= 0;

                return ! $paidToday && $canCollect;
            })
            ->sortByDesc(fn (PigmiCustomerAccount $acc): int => $acc->last_collection_date
                ? (int) $acc->last_collection_date->diffInDays(Carbon::today())
                : 999999)
            ->values();

        $nextStopCustomer = $waitingCustomers->first();
        $otherWaitingCount = max(0, $waitingCustomers->count() - 1);

        $pendingStats = PigmiCollection::where('agent_id', $agent->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as amt')
            ->first();

        $verifiedStats = PigmiCollection::where('agent_id', $agent->id)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as amt')
            ->first();

        $rejectedCount = PigmiCollection::where('agent_id', $agent->id)
            ->where('status', PigmiCollection::STATUS_REJECTED)
            ->count();

        $todayVerifiedCount = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->count();

        $todayByMethod = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $monthByMethod = PigmiCollection::where('agent_id', $agent->id)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        // Unified Deposit Scheme stats & monthly scheme summary
        $authorizedDeposits = $this->depositCollectionService->getAuthorizedDepositsForAgent($agent);
        $depositSubmissionsToday = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
            ->get();
        $depositSubmissionsMonth = DepositCollectionSubmission::with('scheme')
            ->where('agent_id', $agent->id)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
            ->get();

        $depositSchemeSummary = $depositSubmissionsMonth
            ->groupBy('deposit_scheme_id')
            ->map(function (Collection $rows): array {
                $first = $rows->first();

                return [
                    'scheme_id' => (int) $first->deposit_scheme_id,
                    'scheme_name' => (string) ($first->scheme?->name ?? 'Deposit Scheme'),
                    'count' => $rows->count(),
                    'total_amount' => round((float) $rows->sum('amount'), 2),
                    'verified_amount' => round((float) $rows->where('status', DepositCollectionSubmission::STATUS_VERIFIED)->sum('amount'), 2),
                    'pending_amount' => round((float) $rows->where('status', DepositCollectionSubmission::STATUS_PENDING)->sum('amount'), 2),
                ];
            })
            ->values();

        $depositPendingStats = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->where('status', DepositCollectionSubmission::STATUS_PENDING)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as amt')
            ->first();

        $todayCashAmount = (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0)
            + (float) $depositSubmissionsToday->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount');
        $todayUpiAmount = (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0)
            + (float) $depositSubmissionsToday->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount');

        $pigmiCustomerIds = (clone $pigmiAccountBase)->pluck('customer_id')->all();
        $depositCustomerIds = $authorizedDeposits->pluck('customer.id')->filter()->all();
        $totalAssignedCustomers = count(array_unique(array_merge($pigmiCustomerIds, $depositCustomerIds)));

        $kpis = [
            'today_verified_amount' => (float) $usage['today_verified_amount'],
            'today_verified_count' => $todayVerifiedCount + $depositSubmissionsToday->where('status', DepositCollectionSubmission::STATUS_VERIFIED)->count(),
            'today_pending_amount' => (float) $usage['today_pending_amount'],
            'today_submitted_amount' => (float) $usage['today_used_amount'],
            'today_collections_count' => (int) $usage['today_used_count'],
            'monthly_verified_amount' => (float) $usage['month_verified_amount'],
            'monthly_submitted_amount' => (float) $usage['month_used_amount'],
            'monthly_cash_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0)
                + (float) $depositSubmissionsMonth->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount'),
            'monthly_upi_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0)
                + (float) $depositSubmissionsMonth->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount'),
            'pending_count' => (int) ($pendingStats?->cnt ?? 0) + (int) ($depositPendingStats?->cnt ?? 0),
            'pending_amount' => (float) ($pendingStats?->amt ?? 0) + (float) ($depositPendingStats?->amt ?? 0),
            'verified_count' => (int) ($verifiedStats?->cnt ?? 0),
            'verified_amount' => (float) ($verifiedStats?->amt ?? 0),
            'rejected_count' => $rejectedCount,
            'assigned_customers_count' => $totalAssignedCustomers,
            'assigned_pigmi_accounts_count' => count($authorizedIds),
            'assigned_deposit_accounts_count' => $authorizedDeposits->count(),
            'active_pigmi_count' => $activeCustomersCount,
            'collected_today_count' => $collectedTodayCount,
            'missed_today_count' => $missedTodayCount,
            'today_due_collections_count' => $authorizedDeposits->where('is_due_today', true)->count(),
            'upcoming_installments_count' => $authorizedDeposits->filter(fn (array $d): bool => $d['pending_installments_count'] > 0 && $d['overdue_amount'] <= 0)->count(),
            'overdue_payments_count' => $authorizedDeposits->filter(fn (array $d): bool => $d['overdue_amount'] > 0)->count(),
            'overdue_amount_total' => round((float) $authorizedDeposits->sum('overdue_amount'), 2),
            'total_customer_outstanding' => (float) ($customerStats?->outstanding_sum ?? 0),
            'total_customer_verified' => (float) ($customerStats?->verified_sum ?? 0),
        ];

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

        $recentCollections = $collectionsQuery->latest('id')->limit(15)->get();
        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();
        $permissions = [
            'allow_cash' => (bool) ($usage['allow_cash'] ?? true),
            'allow_upi' => (bool) ($usage['allow_upi'] ?? true),
            'allow_new_customer_registration' => (bool) ($usage['allow_new_customer_registration'] ?? true),
            'auto_assign_registered_customers' => (bool) ($usage['auto_assign_registered_customers'] ?? true),
            'pigmi_daily_enabled' => (bool) ($usage['pigmi_daily_enabled'] ?? true),
            'allow_all_schemes' => (bool) ($usage['allow_all_schemes'] ?? true),
        ];
        $hasAnyLimit = $usage['per_transaction_limit'] !== null
            || $usage['daily_collection_limit'] !== null
            || $usage['monthly_collection_limit'] !== null
            || $usage['daily_transaction_limit'] !== null;

        return view('agent.pigmi.dashboard', compact(
            'agent',
            'usage',
            'kpis',
            'permissions',
            'hasAnyLimit',
            'qrConfig',
            'customers',
            'allAssignedCustomers',
            'todayCollectedByAccount',
            'pendingByAccount',
            'todayCashAmount',
            'todayUpiAmount',
            'nextStopCustomer',
            'otherWaitingCount',
            'depositSchemeSummary',
            'recentCollections',
            'filter',
            'historyStatus',
            'historyMethod',
            'historySearch',
            'defaultInterestRate',
            'nowIst',
        ));
    }

    /**
     * Dedicated Daily Pigmi Collection screen (feature parity with PigmiCollectScreen).
     */
    public function collect(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $today = $nowIst->toDateString();

        $allAssignedCustomers = PigmiCustomerAccount::with(['customer', 'branch'])
            ->whereIn('id', $this->authorizedAccountIds($agent))
            ->whereNull('deposit_id')
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'))
            ->orderByDesc('outstanding_balance')
            ->orderByDesc('id')
            ->get();

        $rollups = $this->loadAccountRollups($allAssignedCustomers, $today);
        $todayCollectedByAccount = $rollups['todayCollectedByAccount'];
        $pendingByAccount = $rollups['pendingByAccount']->map(fn ($row) => (float) $row->pending_sum);

        $selectedAccountId = $request->integer('accountId') ?: $request->integer('pigmi_customer_account_id') ?: null;
        $selectedAccount = $selectedAccountId
            ? $allAssignedCustomers->firstWhere('id', $selectedAccountId)
            : null;
        $initialAmount = ($selectedAccount && (float) ($selectedAccount->daily_expected_amount ?? 0) > 0)
            ? (float) $selectedAccount->daily_expected_amount
            : 100.0;

        $qrConfig = $this->qrService->getBankQrConfig($initialAmount, $selectedAccount ? "Pigmi {$selectedAccount->pigmi_account_number}" : 'Pigmi Collection');
        $idempotencyKey = 'web-pigmi-'.Str::uuid()->toString();

        return view('agent.pigmi.collect', compact(
            'agent',
            'usage',
            'qrConfig',
            'allAssignedCustomers',
            'todayCollectedByAccount',
            'pendingByAccount',
            'selectedAccountId',
            'idempotencyKey',
            'nowIst',
        ));
    }

    /**
     * Searchable directory of assigned Pigmi customers.
     */
    public function customers(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $today = Carbon::now(UpiPaymentValidationService::TIMEZONE)->toDateString();

        $baseQuery = PigmiCustomerAccount::query()
            ->whereIn('id', $this->authorizedAccountIds($agent))
            ->whereNull('deposit_id')
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'));

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('status', PigmiCustomerAccount::STATUS_ACTIVE)->count(),
            'collected_today' => (clone $baseQuery)->whereHas('collections', function ($q) use ($today): void {
                $q->whereDate('collection_date', $today)
                    ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
            })->count(),
            'missed_today' => (clone $baseQuery)->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
                ->whereDoesntHave('collections', function ($q) use ($today): void {
                    $q->whereDate('collection_date', $today)
                        ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
                })->count(),
            'completed' => (clone $baseQuery)->where('status', PigmiCustomerAccount::STATUS_COMPLETED)->count(),
        ];

        $query = (clone $baseQuery)->with(['customer', 'branch', 'ledgers:id,pigmi_customer_account_id,entry_type,amount,collection_date']);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        $filter = strtolower(trim((string) $request->input('filter', '')));
        if ($filter === 'missed_today') {
            $query->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
                ->whereDoesntHave('collections', function ($q) use ($today): void {
                    $q->whereDate('collection_date', $today)
                        ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
                });
        } elseif ($filter === 'collected_today') {
            $query->whereHas('collections', function ($q) use ($today): void {
                $q->whereDate('collection_date', $today)
                    ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);
            });
        } elseif ($filter === 'completed') {
            $query->where('status', PigmiCustomerAccount::STATUS_COMPLETED);
        } elseif ($filter === 'active') {
            $query->where('status', PigmiCustomerAccount::STATUS_ACTIVE);
        }

        $customers = $query->orderBy('status')->orderByDesc('outstanding_balance')->orderByDesc('id')->paginate(20)->withQueryString();
        $rollups = $this->loadAccountRollups($customers->getCollection(), $today);
        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('agent.pigmi.customers', [
            'agent' => $agent,
            'usage' => $usage,
            'customers' => $customers,
            'counts' => $counts,
            'filter' => $filter,
            'search' => (string) $request->input('search', ''),
            'todayCollectedByAccount' => $rollups['todayCollectedByAccount'],
            'pendingByAccount' => $rollups['pendingByAccount'],
            'defaultInterestRate' => $defaultInterestRate,
        ]);
    }

    /**
     * Dedicated Add Pigmi Customer form screen (feature parity with PigmiCustomerFormScreen).
     */
    public function createCustomer(): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);

        if (! ($usage['allow_new_customer_registration'] ?? true)) {
            abort(403, 'New customer registration is disabled for your account by Super Admin.');
        }

        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('agent.pigmi.customer-form', [
            'agent' => $agent,
            'usage' => $usage,
            'pigmiCustomerAccount' => null,
            'defaultInterestRate' => $defaultInterestRate,
            'idTypes' => self::ID_TYPES,
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'id_type' => ['nullable', 'string', Rule::in(array_keys(self::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $account = $this->pigmiService->createCustomerByAgent($agent, $validated, $request->user());
        $autoAssigned = (int) $account->assigned_agent_id === (int) $agent->id;

        if ($request->input('submit_action') === 'collect' && $autoAssigned) {
            return redirect()->route('agent.pigmi.collect', ['accountId' => $account->id])
                ->with('success', "Welcome {$account->customer->name}! Account {$account->pigmi_account_number} is ready for first collection.");
        }

        $message = $autoAssigned
            ? "Customer '{$account->customer->name}' registered ({$account->pigmi_account_number})."
            : "Customer '{$account->customer->name}' registered and queued for Super Admin assignment.";

        return redirect()->route('agent.pigmi.dashboard')
            ->with('success', $message);
    }

    public function showCustomer(PigmiCustomerAccount $pigmiCustomerAccount): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $this->authorizePigmiAccount($agent, $pigmiCustomerAccount);

        $pigmiCustomerAccount->load([
            'customer.kyc',
            'branch',
            'assignedAgent',
            'ledgers:id,pigmi_customer_account_id,entry_type,amount,collection_date',
        ]);

        $today = Carbon::now(UpiPaymentValidationService::TIMEZONE)->toDateString();

        $pendingRow = PigmiCollection::where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->selectRaw('COALESCE(SUM(amount), 0) as pending_sum, COUNT(*) as pending_cnt')
            ->first();

        $todayCollected = (float) PigmiCollection::where('pigmi_customer_account_id', $pigmiCustomerAccount->id)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->sum('amount');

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

        $pendingAmount = (float) ($pendingRow?->pending_sum ?? 0);
        $pendingCount = (int) ($pendingRow?->pending_cnt ?? 0);
        $collectedToday = $todayCollected > 0 || ($pigmiCustomerAccount->last_collection_date?->isToday() ?? false);
        $daysSinceLast = $pigmiCustomerAccount->last_collection_date
            ? (int) $pigmiCustomerAccount->last_collection_date->diffInDays(Carbon::today())
            : null;
        $accruedInterest = $pigmiCustomerAccount->calculateAccruedInterest();
        $totalWithInterest = $pigmiCustomerAccount->getTotalWithInterest();

        return view('agent.pigmi.customer-show', [
            'agent' => $agent,
            'pigmiCustomerAccount' => $pigmiCustomerAccount,
            'ledgerEntries' => $ledgerEntries,
            'submissions' => $submissions,
            'pendingAmount' => $pendingAmount,
            'pendingCount' => $pendingCount,
            'todayCollected' => $todayCollected,
            'collectedToday' => $collectedToday,
            'daysSinceLast' => $daysSinceLast,
            'accruedInterest' => $accruedInterest,
            'totalWithInterest' => $totalWithInterest,
            'idTypes' => self::ID_TYPES,
        ]);
    }

    /**
     * Dedicated Edit Pigmi Customer screen (feature parity with PigmiCustomerFormScreen edit mode).
     */
    public function editCustomer(PigmiCustomerAccount $pigmiCustomerAccount): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $this->authorizePigmiAccount($agent, $pigmiCustomerAccount);

        $pigmiCustomerAccount->load(['customer.kyc', 'branch']);
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $defaultInterestRate = $this->pigmiService->getDefaultInterestRate();

        return view('agent.pigmi.customer-form', [
            'agent' => $agent,
            'usage' => $usage,
            'pigmiCustomerAccount' => $pigmiCustomerAccount,
            'defaultInterestRate' => $defaultInterestRate,
            'idTypes' => self::ID_TYPES,
        ]);
    }

    public function updateCustomer(Request $request, PigmiCustomerAccount $pigmiCustomerAccount): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        $this->authorizePigmiAccount($agent, $pigmiCustomerAccount);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'id_type' => ['nullable', 'string', Rule::in(array_keys(self::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', 'string', Rule::in([
                PigmiCustomerAccount::STATUS_ACTIVE,
                PigmiCustomerAccount::STATUS_INACTIVE,
                PigmiCustomerAccount::STATUS_COMPLETED,
            ])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->pigmiService->updateCustomerByAgent($agent, $pigmiCustomerAccount, $validated, $request->user());

        if ($request->input('redirect_to') === 'show') {
            return redirect()->route('agent.pigmi.customers.show', $updated)
                ->with('success', "Updated customer '{$updated->customer?->name}' ({$updated->pigmi_account_number}).");
        }

        return back()->with('success', "Updated customer '{$updated->customer?->name}' ({$updated->pigmi_account_number}).");
    }

    public function previewDynamicQr(Request $request): JsonResponse
    {
        $this->resolveAuthorizedAgent();

        $amount = $request->filled('amount') ? max(1, (float) $request->input('amount')) : null;
        $note = $request->filled('note') ? (string) $request->input('note') : 'Pigmi Collection';
        $qrConfig = $this->qrService->getBankQrConfig($amount, $note);

        return response()->json([
            'qr_enabled' => $qrConfig['qr_enabled'],
            'bank_name' => $qrConfig['bank_name'],
            'payee_name' => $qrConfig['payee_name'],
            'upi_id' => $qrConfig['upi_id'],
            'qr_image_url' => $qrConfig['qr_image_url'],
            'upi_uri' => $qrConfig['upi_uri'],
            'prefilled_upi_uri' => $qrConfig['prefilled_upi_uri'],
            'prefilled_amount' => $qrConfig['prefilled_amount'],
            'qr_svg' => $qrConfig['qr_svg'],
            'qr_svg_data_uri' => $qrConfig['qr_svg_data_uri'],
            'is_configured' => $qrConfig['is_configured'],
        ]);
    }

    /**
     * Paginated Pigmi collection history with summary totals (feature parity with PigmiHistoryScreen).
     */
    public function history(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $today = $nowIst->toDateString();
        $monthStart = $nowIst->copy()->startOfMonth()->toDateString();
        $monthEnd = $nowIst->copy()->endOfMonth()->toDateString();

        $query = PigmiCollection::with([
            'customer:id,name,customer_number,mobile,email',
            'pigmiCustomerAccount:id,pigmi_account_number,outstanding_balance',
            'verifier:id,name',
        ])->where('agent_id', $agent->id);

        $status = strtoupper(trim((string) $request->input('status', '')));
        $paymentMethod = trim((string) $request->input('payment_method', ''));
        $search = trim((string) $request->input('search', ''));
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));
        $customerId = $request->integer('customer_id') ?: null;

        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($paymentMethod !== '') {
            $query->where('payment_method', PigmiCollection::normalizePaymentMethod($paymentMethod));
        }
        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        }
        if ($fromDate !== '') {
            $query->whereDate('collection_date', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('collection_date', '<=', $toDate);
        }
        if ($search !== '') {
            $query->search($search);
        }

        $summaryBase = PigmiCollection::where('agent_id', $agent->id)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);

        $summary = [
            'today_amount' => round((float) (clone $summaryBase)->whereDate('collection_date', $today)->sum('amount'), 2),
            'month_amount' => round((float) (clone $summaryBase)->whereBetween('collection_date', [$monthStart, $monthEnd])->sum('amount'), 2),
            'cash_amount' => round((float) (clone $summaryBase)->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)->sum('amount'), 2),
            'upi_amount' => round((float) (clone $summaryBase)->where('payment_method', PigmiCollection::PAYMENT_METHOD_UPI_QR)->sum('amount'), 2),
            'pending_count' => PigmiCollection::where('agent_id', $agent->id)->where('status', PigmiCollection::STATUS_PENDING)->count(),
            'verified_count' => PigmiCollection::where('agent_id', $agent->id)->where('status', PigmiCollection::STATUS_VERIFIED)->count(),
            'rejected_count' => PigmiCollection::where('agent_id', $agent->id)->where('status', PigmiCollection::STATUS_REJECTED)->count(),
        ];

        $collections = $query->latest('id')->paginate(20)->withQueryString();

        return view('agent.pigmi.history', compact(
            'agent',
            'collections',
            'summary',
            'status',
            'paymentMethod',
            'search',
            'fromDate',
            'toDate',
        ));
    }

    public function storeCollection(Request $request): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();

        $validated = $request->validate([
            'pigmi_customer_account_id' => ['required', 'integer', 'exists:pigmi_customer_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payment_method' => ['required', 'string', 'in:CASH,UPI,UPI_QR'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'collection_date' => ['nullable', 'date'],
            'transaction_date' => ['nullable', 'string', 'max:30'],
            'transaction_time' => ['nullable', 'string', 'max:30'],
            'allow_advance' => ['nullable', 'boolean'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (! $request->has('send_email')) {
            $validated['send_email'] = true;
        }

        $collection = $this->pigmiService->submitCollection(
            agent: $agent,
            data: $validated,
            screenshot: $request->file('screenshot'),
            actor: $request->user()
        );

        $statusMsg = $collection->isVerified()
            ? 'verified and recorded'
            : 'submitted (pending admin verification)';

        $flashMsg = "Collection {$collection->collection_number} {$statusMsg} (₹".number_format((float) $collection->amount, 2).').';

        if ($request->input('redirect_to') === 'detail') {
            return redirect()->route('agent.pigmi.collections.show', $collection)
                ->with('success', $flashMsg);
        }

        return redirect()->route('agent.pigmi.dashboard')
            ->with('success', $flashMsg)
            ->with('last_collection_id', $collection->id);
    }

    /**
     * Single collection detail view with evidence, timestamps & actions (PigmiCollectionDetailScreen).
     */
    public function showCollection(PigmiCollection $pigmiCollection): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this collection.');
        }

        $pigmiCollection->load([
            'customer:id,name,customer_number,mobile,email,address',
            'pigmiCustomerAccount:id,pigmi_account_number,target_amount,total_verified_deposits,outstanding_balance',
            'branch:id,name,code',
            'verifier:id,name',
            'rejector:id,name',
        ]);

        return view('agent.pigmi.collection-show', [
            'agent' => $agent,
            'collection' => $pigmiCollection,
        ]);
    }

    /**
     * Stream private UPI payment evidence screenshot strictly to the owning agent.
     */
    public function collectionEvidence(PigmiCollection $pigmiCollection): StreamedResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this payment evidence.');
        }

        $path = $pigmiCollection->screenshot_path;
        if (empty($path) || str_contains($path, '..')) {
            abort(404, 'Payment evidence image not found.');
        }

        $clean = ltrim((string) preg_replace('#^/?storage/#', '', $path), '/');
        $disk = Storage::disk('local')->exists($clean)
            ? 'local'
            : (Storage::disk('public')->exists($clean) ? 'public' : null);

        if ($disk === null) {
            abort(404, 'Payment evidence image not found.');
        }

        return Storage::disk($disk)->response($clean, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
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

    /**
     * Official receipt OR pending payment acknowledgment (feature parity with PigmiReceiptScreen).
     */
    public function receipt(PigmiCollection $pigmiCollection): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this collection receipt.');
        }
        if ($pigmiCollection->isRejected() || $pigmiCollection->status === PigmiCollection::STATUS_REVERSED) {
            abort(403, 'Receipt is not available for rejected or reversed collections.');
        }

        $pigmiCollection->load(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);
        $isPending = $pigmiCollection->isPending();
        $receiptNumber = $isPending
            ? $pigmiCollection->collection_number.'-ACK'
            : (string) $pigmiCollection->receipt_number;

        $amountInWords = CurrencyFormatter::toWords((float) $pigmiCollection->amount, true);
        $whatsappMessage = implode("\n", array_filter([
            'Pristine Agro Co-Op Society - Pigmi '.($isPending ? 'Payment Acknowledgment' : 'Receipt'),
            "Receipt #: {$receiptNumber}",
            "Collection #: {$pigmiCollection->collection_number}",
            "Customer: {$pigmiCollection->customer?->name} ({$pigmiCollection->customer?->customer_number})",
            "Pigmi A/C: {$pigmiCollection->pigmiCustomerAccount?->pigmi_account_number}",
            'Amount Paid: ₹'.number_format((float) $pigmiCollection->amount, 2),
            'Mode: '.($pigmiCollection->payment_method === PigmiCollection::PAYMENT_METHOD_CASH ? 'Cash' : 'UPI'),
            $pigmiCollection->utr_number ? "Ref: {$pigmiCollection->utr_number}" : null,
            'Date: '.($pigmiCollection->collection_date?->format('d M Y') ?? 'N/A'),
            $isPending ? 'Status: Pending Verification' : 'Outstanding After: ₹'.number_format((float) ($pigmiCollection->ledger_after_balance ?? 0), 2),
        ]));

        return view('agent.pigmi.receipt', [
            'isDeposit' => false,
            'isPending' => $isPending,
            'receiptNumber' => $receiptNumber,
            'collectionNumber' => (string) $pigmiCollection->collection_number,
            'accountLabel' => 'Pigmi A/C',
            'accountNumber' => (string) ($pigmiCollection->pigmiCustomerAccount?->pigmi_account_number ?? ''),
            'schemeName' => null,
            'customerName' => (string) ($pigmiCollection->customer?->name ?? ''),
            'customerNumber' => (string) ($pigmiCollection->customer?->customer_number ?? ''),
            'customerMobile' => (string) ($pigmiCollection->customer?->mobile ?? ''),
            'customerEmail' => $pigmiCollection->customer?->email,
            'branchName' => $pigmiCollection->branch?->name,
            'branchCode' => $pigmiCollection->branch?->code,
            'agentName' => (string) $agent->name,
            'agentCode' => (string) $agent->agent_id,
            'amount' => (float) $pigmiCollection->amount,
            'amountInWords' => $amountInWords,
            'collectionDate' => $pigmiCollection->collection_date?->format('d M Y'),
            'paymentMethod' => (string) $pigmiCollection->payment_method,
            'utrNumber' => (string) $pigmiCollection->utr_number,
            'bankName' => $pigmiCollection->qr_bank_name,
            'upiId' => $pigmiCollection->qr_upi_id,
            'ledgerBeforeBalance' => (float) ($pigmiCollection->ledger_before_balance ?? 0),
            'ledgerAfterBalance' => (float) ($pigmiCollection->ledger_after_balance ?? 0),
            'verifiedBy' => $pigmiCollection->verifier?->name,
            'verifiedAt' => $pigmiCollection->verified_at?->format('d M Y, h:i A'),
            'status' => (string) $pigmiCollection->status,
            'backUrl' => route('agent.pigmi.collections.show', $pigmiCollection),
            'pdfUrl' => route('agent.pigmi.collections.receipt.pdf', $pigmiCollection),
            'emailActionUrl' => route('agent.pigmi.collections.send-email', $pigmiCollection),
            'whatsappMessage' => $whatsappMessage,
        ]);
    }

    /**
     * Download PDF receipt / pending acknowledgment (feature parity with API receiptPdf).
     */
    public function receiptPdf(PigmiCollection $pigmiCollection): Response
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $pigmiCollection->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this collection receipt.');
        }
        if ($pigmiCollection->isRejected() || $pigmiCollection->status === PigmiCollection::STATUS_REVERSED) {
            abort(403, 'Receipt is not available for rejected or reversed collections.');
        }

        $pigmiCollection->load(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);

        $isPending = $pigmiCollection->isPending();
        $title = $isPending ? 'PIGMI PAYMENT ACKNOWLEDGMENT (PENDING)' : 'OFFICIAL PIGMI COLLECTION RECEIPT';
        $receiptNo = $isPending ? $pigmiCollection->collection_number.'-ACK' : (string) $pigmiCollection->receipt_number;

        $rows = [
            ['Receipt / Ack No', $receiptNo],
            ['Collection No', (string) $pigmiCollection->collection_number],
            ['Status', (string) $pigmiCollection->status],
            ['Customer Name', (string) ($pigmiCollection->customer?->name ?? '')],
            ['Customer ID', (string) ($pigmiCollection->customer?->customer_number ?? '')],
            ['Pigmi Account No', (string) ($pigmiCollection->pigmiCustomerAccount?->pigmi_account_number ?? '')],
            ['Collection Date', (string) ($pigmiCollection->collection_date?->toDateString() ?? '')],
            ['Amount', 'INR '.number_format((float) $pigmiCollection->amount, 2)],
            ['Payment Method', (string) $pigmiCollection->payment_method],
            ['Reference / UTR', (string) $pigmiCollection->utr_number],
            ['Collected By', (string) ($agent->name.' ('.$agent->agent_id.')')],
            ['Verified By', (string) ($pigmiCollection->verifier?->name ?? ($isPending ? 'Pending Verification' : 'Auto-Verified'))],
        ];

        $pdf = $this->pdfGenerator->generateTablePdf(
            $title,
            'Pristine Agro and Allied Multistate Co-operative Society Ltd.',
            ['Field', 'Details'],
            $rows,
            ['Receipt' => $receiptNo, 'Status' => (string) $pigmiCollection->status]
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$receiptNo.'.pdf"',
        ]);
    }
}
