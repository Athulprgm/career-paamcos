<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\AgentCashSettlement;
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
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

class PigmiController extends BaseAgentApiController
{
    public function __construct(
        protected PigmiCollectionService $pigmiService,
        protected PigmiQrService $qrService,
        protected CollectionAssignmentService $assignmentService,
        protected DepositSchemeCollectionService $depositCollectionService,
        protected SimplePdfGenerator $pdfGenerator,
    ) {}

    /**
     * Pigmi Dashboard KPIs, remaining limits, Bank QR state, and recent collections.
     */
    public function dashboard(): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $usage = $this->pigmiService->getAgentLimitUsage($agent);

        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();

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

        $reversedCount = PigmiCollection::where('agent_id', $agent->id)
            ->where('status', PigmiCollection::STATUS_REVERSED)
            ->count();

        $authorizedPigmiIds = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);
        $pigmiAccountIdsFilter = empty($authorizedPigmiIds) ? [0] : $authorizedPigmiIds;

        $pigmiAccountBase = PigmiCustomerAccount::query()
            ->whereIn('id', $pigmiAccountIdsFilter)
            ->whereNull('deposit_id')
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'));

        $customerStats = (clone $pigmiAccountBase)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(outstanding_balance), 0) as outstanding_sum, COALESCE(SUM(total_verified_deposits), 0) as verified_sum')
            ->first();

        $collectedTodayIds = PigmiCollection::whereIn('pigmi_customer_account_id', $pigmiAccountIdsFilter)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->distinct()
            ->pluck('pigmi_customer_account_id');

        $activeCustomersCount = (clone $pigmiAccountBase)
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->count();

        $collectedTodayCount = (clone $pigmiAccountBase)
            ->where('status', PigmiCustomerAccount::STATUS_ACTIVE)
            ->whereIn('id', $collectedTodayIds)
            ->count();

        $missedTodayCount = max(0, $activeCustomersCount - $collectedTodayCount);

        $todayByMethod = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $todayVerifiedCount = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $today)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->count();

        $monthByMethod = PigmiCollection::where('agent_id', $agent->id)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as amt')
            ->groupBy('payment_method')
            ->pluck('amt', 'payment_method');

        $recentCollections = PigmiCollection::with(['customer:id,name,customer_number,mobile,email', 'pigmiCustomerAccount:id,pigmi_account_number,outstanding_balance', 'branch:id,name,code'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (PigmiCollection $c): array => $this->formatCollection($c))
            ->values()
            ->all();

        $qrConfig = $this->qrService->getBankQrConfig();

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

        $schemeSummary = $depositSubmissionsMonth
            ->groupBy('deposit_scheme_id')
            ->map(function ($rows) {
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
            ->values()
            ->all();

        $todayDueCount = $authorizedDeposits->where('is_due_today', true)->count();
        $upcomingCount = $authorizedDeposits->filter(fn ($d) => $d['pending_installments_count'] > 0 && $d['overdue_amount'] <= 0)->count();
        $overdueCount = $authorizedDeposits->filter(fn ($d) => $d['overdue_amount'] > 0)->count();
        $overdueAmountTotal = round((float) $authorizedDeposits->sum('overdue_amount'), 2);

        $depositPendingCount = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->where('status', DepositCollectionSubmission::STATUS_PENDING)
            ->count();
        $depositPendingAmount = (float) DepositCollectionSubmission::where('agent_id', $agent->id)
            ->where('status', DepositCollectionSubmission::STATUS_PENDING)
            ->sum('amount');

        $verifiedPigmiCash = (float) PigmiCollection::where('agent_id', $agent->id)
            ->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->sum('amount');
        $verifiedDepositCash = (float) DepositCollectionSubmission::where('agent_id', $agent->id)
            ->where('payment_method', DepositCollectionSubmission::METHOD_CASH)
            ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
            ->sum('amount');
        $totalCashCollected = round($verifiedPigmiCash + $verifiedDepositCash, 2);
        $totalCashSettled = round((float) AgentCashSettlement::where('agent_id', $agent->id)
            ->where('status', AgentCashSettlement::STATUS_SETTLED)
            ->sum('settled_amount'), 2);
        $recentSettlements = AgentCashSettlement::where('agent_id', $agent->id)
            ->where('status', AgentCashSettlement::STATUS_SETTLED)
            ->latest('settlement_date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (AgentCashSettlement $s): array => [
                'id' => (int) $s->id,
                'settlement_number' => (string) $s->settlement_number,
                'settlement_date' => $s->settlement_date?->toDateString(),
                'settled_amount' => round((float) $s->settled_amount, 2),
                'reference_number' => $s->reference_number,
                'notes' => $s->notes,
                'settled_at' => $s->settled_at?->toISOString(),
            ])
            ->values()
            ->all();

        $pigmiCustomerIds = (clone $pigmiAccountBase)->pluck('customer_id')->all();
        $depositCustomerIds = $authorizedDeposits->pluck('customer.id')->filter()->all();
        $totalAssignedCustomers = count(array_unique(array_merge($pigmiCustomerIds, $depositCustomerIds)));

        return response()->json([
            'pigmi_enabled' => true,
            'is_pigmi_only' => $agent->isPigmiOnly(),
            'permissions' => [
                'allow_cash' => $usage['allow_cash'] ?? true,
                'allow_upi' => $usage['allow_upi'] ?? true,
                'allow_new_customer_registration' => $usage['allow_new_customer_registration'] ?? true,
                'auto_assign_registered_customers' => $usage['auto_assign_registered_customers'] ?? true,
                'pigmi_daily_enabled' => $usage['pigmi_daily_enabled'] ?? true,
                'allow_all_schemes' => $usage['allow_all_schemes'] ?? true,
                'allowed_scheme_ids' => $this->assignmentService->getAgentAuthorizedSchemeIds($agent),
            ],
            'kpis' => [
                'today_verified_amount' => (float) $usage['today_verified_amount'],
                'today_verified_count' => $todayVerifiedCount + $depositSubmissionsToday->where('status', DepositCollectionSubmission::STATUS_VERIFIED)->count(),
                'today_pending_amount' => (float) $usage['today_pending_amount'],
                'today_submitted_amount' => (float) $usage['today_used_amount'],
                'today_collections_count' => (int) $usage['today_used_count'],
                'monthly_verified_amount' => (float) $usage['month_verified_amount'],
                'monthly_submitted_amount' => (float) $usage['month_used_amount'],
                'monthly_cash_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0) + (float) $depositSubmissionsMonth->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount'),
                'monthly_upi_amount' => (float) ($monthByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0) + (float) $depositSubmissionsMonth->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount'),
                'pending_count' => (int) ($pendingStats?->cnt ?? 0) + $depositPendingCount,
                'pending_amount' => (float) ($pendingStats?->amt ?? 0) + $depositPendingAmount,
                'verified_count' => (int) ($verifiedStats?->cnt ?? 0),
                'verified_amount' => (float) ($verifiedStats?->amt ?? 0),
                'rejected_count' => (int) $rejectedCount,
                'reversed_count' => (int) $reversedCount,
                'assigned_customers_count' => $totalAssignedCustomers,
                'assigned_pigmi_accounts_count' => count($authorizedPigmiIds),
                'assigned_deposit_accounts_count' => $authorizedDeposits->count(),
                'collected_today_count' => $collectedTodayCount,
                'missed_today_count' => $missedTodayCount,
                'today_due_collections_count' => $todayDueCount,
                'upcoming_installments_count' => $upcomingCount,
                'overdue_payments_count' => $overdueCount,
                'overdue_amount_total' => $overdueAmountTotal,
                'today_cash_amount' => (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_CASH] ?? 0) + (float) $depositSubmissionsToday->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount'),
                'today_upi_amount' => (float) ($todayByMethod[PigmiCollection::PAYMENT_METHOD_UPI_QR] ?? 0) + (float) $depositSubmissionsToday->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount'),
                'total_customer_outstanding' => (float) ($customerStats?->outstanding_sum ?? 0),
                'total_customer_verified' => (float) ($customerStats?->verified_sum ?? 0),
                'today_date' => $today,
                'month_range' => [$monthStart, $monthEnd],
            ],
            'cash_settlement_summary' => [
                'total_cash_collected' => $totalCashCollected,
                'total_settled' => $totalCashSettled,
                'pending_settlement' => max(0.00, round($totalCashCollected - $totalCashSettled, 2)),
                'recent_settlements' => $recentSettlements,
            ],
            'deposit_scheme_summary' => $schemeSummary,
            'limits' => $usage,
            'bank_qr' => [
                'qr_enabled' => $qrConfig['qr_enabled'],
                'bank_name' => $qrConfig['bank_name'],
                'payee_name' => $qrConfig['payee_name'],
                'upi_id' => $qrConfig['upi_id'],
                'qr_image_url' => $qrConfig['qr_image_url'],
                'upi_uri' => $qrConfig['upi_uri'],
                'is_configured' => $qrConfig['is_configured'],
            ],
            'recent_collections' => $recentCollections,
        ]);
    }

    /**
     * Searchable list of Pigmi customers assigned to the authenticated agent.
     */
    public function customers(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $authorizedIds = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);

        $query = PigmiCustomerAccount::with(['customer.kyc', 'branch:id,name,code'])
            ->whereIn('id', empty($authorizedIds) ? [0] : $authorizedIds)
            ->whereNull('deposit_id')
            ->whereHas('customer', fn ($q) => $q->where('status', 'ACTIVE'));

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        $today = Carbon::today()->toDateString();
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
        } elseif ($filter === 'active') {
            $query->where('status', PigmiCustomerAccount::STATUS_ACTIVE);
        } elseif ($filter === 'completed') {
            $query->where('status', PigmiCustomerAccount::STATUS_COMPLETED);
        }

        $accounts = $query->orderBy('status')->orderByDesc('outstanding_balance')->orderByDesc('id')->get();

        $pendingByAccount = $accounts->isNotEmpty()
            ? PigmiCollection::whereIn('pigmi_customer_account_id', $accounts->pluck('id'))
                ->where('status', PigmiCollection::STATUS_PENDING)
                ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as pending_sum, COUNT(*) as pending_cnt')
                ->groupBy('pigmi_customer_account_id')
                ->get()
                ->keyBy('pigmi_customer_account_id')
            : collect();

        $todayByAccount = $accounts->isNotEmpty()
            ? PigmiCollection::whereIn('pigmi_customer_account_id', $accounts->pluck('id'))
                ->whereDate('collection_date', $today)
                ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
                ->selectRaw('pigmi_customer_account_id, COALESCE(SUM(amount), 0) as today_sum')
                ->groupBy('pigmi_customer_account_id')
                ->pluck('today_sum', 'pigmi_customer_account_id')
            : collect();

        $data = $accounts->map(function (PigmiCustomerAccount $acc) use ($pendingByAccount, $todayByAccount): array {
            $pendingRow = $pendingByAccount->get($acc->id);
            $pendingAmount = (float) ($pendingRow?->pending_sum ?? 0);
            $todayCollected = (float) ($todayByAccount->get($acc->id) ?? 0);

            return $this->formatCustomerAccount($acc, $pendingAmount, (int) ($pendingRow?->pending_cnt ?? 0), $todayCollected);
        })->values()->all();

        return response()->json([
            'data' => $data,
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ]);
    }

    /**
     * Register a new Pigmi customer directly from the Agent Mobile App.
     */
    public function storeCustomer(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tenure_years' => ['nullable', 'integer', 'in:1,2,3'],
            'deposit_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'start_date' => ['nullable', 'date'],
            'dob' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'string', 'max:30'],
            'id_type' => ['nullable', 'string', 'max:50'],
            'id_number' => ['nullable', 'string', 'max:100'],
            'id_expiry_date' => ['nullable', 'string', 'max:30'],
            'id_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($request->hasFile('id_photo')) {
            $validated['id_photo_file'] = $request->file('id_photo');
        }

        $account = $this->pigmiService->createCustomerByAgent($agent, $validated, $request->user());
        $autoAssigned = (int) $account->assigned_agent_id === (int) $agent->id;

        return response()->json([
            'message' => $autoAssigned
                ? 'Customer registered and enrolled into Pigmi Collection.'
                : 'Customer registered and queued for Super Admin assignment.',
            'auto_assigned' => $autoAssigned,
            'data' => $this->formatCustomerAccount($account),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ], 201);
    }

    /**
     * Update an assigned Pigmi customer's details and daily collection amount.
     */
    public function updateCustomer(Request $request, int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $authorizedIds = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);
        $account = PigmiCustomerAccount::with(['customer', 'branch:id,name,code'])
            ->whereIn('id', empty($authorizedIds) ? [0] : $authorizedIds)
            ->where(function ($q) use ($id): void {
                $q->where('id', $id)->orWhere('customer_id', $id);
            })
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'mobile' => ['sometimes', 'required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'daily_expected_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'interest_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'tenure_years' => ['sometimes', 'nullable', 'integer', 'in:1,2,3'],
            'deposit_scheme_id' => ['sometimes', 'nullable', 'integer', 'exists:deposit_schemes,id'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'string', 'in:ACTIVE,INACTIVE,COMPLETED'],
            'dob' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'string', 'max:30'],
            'id_type' => ['nullable', 'string', 'max:50'],
            'id_number' => ['nullable', 'string', 'max:100'],
            'id_expiry_date' => ['nullable', 'string', 'max:30'],
            'id_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($request->hasFile('id_photo')) {
            $validated['id_photo_file'] = $request->file('id_photo');
        }

        $updated = $this->pigmiService->updateCustomerByAgent($agent, $account, $validated, $request->user());

        $pendingAmount = (float) PigmiCollection::where('pigmi_customer_account_id', $updated->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->sum('amount');
        $pendingCount = PigmiCollection::where('pigmi_customer_account_id', $updated->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->count();
        $todayCollected = (float) PigmiCollection::where('pigmi_customer_account_id', $updated->id)
            ->whereDate('collection_date', Carbon::today()->toDateString())
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->sum('amount');

        $updated->loadMissing(['customer.kyc', 'branch:id,name,code']);

        return response()->json([
            'message' => 'Customer details updated successfully.',
            'data' => $this->formatCustomerAccount($updated, $pendingAmount, $pendingCount, $todayCollected),
        ]);
    }

    /**
     * Customer detail + confirmed ledger + submission history.
     */
    public function customerShow(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $authorizedIds = $this->assignmentService->getAgentAuthorizedPigmiAccountIds($agent);
        $account = PigmiCustomerAccount::with(['customer.kyc', 'branch:id,name,code'])
            ->whereIn('id', empty($authorizedIds) ? [0] : $authorizedIds)
            ->where(function ($q) use ($id): void {
                $q->where('id', $id)->orWhere('customer_id', $id);
            })
            ->firstOrFail();

        $pendingAmount = (float) PigmiCollection::where('pigmi_customer_account_id', $account->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->sum('amount');

        $pendingCount = PigmiCollection::where('pigmi_customer_account_id', $account->id)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->count();

        $ledger = PigmiCustomerLedger::with(['verifier:id,name'])
            ->where('pigmi_customer_account_id', $account->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (PigmiCustomerLedger $l): array => [
                'id' => (int) $l->id,
                'pigmi_collection_id' => (int) $l->pigmi_collection_id,
                'receipt_number' => (string) $l->receipt_number,
                'amount' => (float) $l->amount,
                'verified_deposits_after' => (float) $l->verified_deposits_after,
                'outstanding_after' => (float) $l->outstanding_after,
                'collection_date' => $l->collection_date?->toDateString(),
                'payment_method' => (string) $l->payment_method,
                'utr_number' => (string) $l->utr_number,
                'verified_by' => $l->verifier?->name,
                'verified_at' => $l->verified_at?->toISOString(),
            ])
            ->values()
            ->all();

        $collections = PigmiCollection::with(['customer:id,name,customer_number,mobile,email', 'pigmiCustomerAccount:id,pigmi_account_number,outstanding_balance', 'branch:id,name,code'])
            ->where('pigmi_customer_account_id', $account->id)
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (PigmiCollection $c): array => $this->formatCollection($c))
            ->values()
            ->all();

        $todayCollected = (float) PigmiCollection::where('pigmi_customer_account_id', $account->id)
            ->whereDate('collection_date', Carbon::today()->toDateString())
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->sum('amount');

        return response()->json([
            'customer' => $this->formatCustomerAccount($account, $pendingAmount, $pendingCount, $todayCollected),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
            'ledger' => $ledger,
            'collections' => $collections,
        ]);
    }

    /**
     * Common Bank QR configuration + optional amount-prefilled UPI QR matrix.
     */
    public function bankQr(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $amount = $request->filled('amount') ? (float) $request->input('amount') : null;
        $note = $request->filled('note') ? (string) $request->input('note') : 'Pigmi Collection';

        $config = $this->qrService->getBankQrConfig($amount, $note);

        return response()->json([
            'qr_enabled' => $config['qr_enabled'],
            'bank_name' => $config['bank_name'],
            'payee_name' => $config['payee_name'],
            'upi_id' => $config['upi_id'],
            'qr_image_url' => $config['qr_image_url'],
            'qr_raw_payload' => $config['qr_raw_payload'],
            'qr_decoded_data' => $config['qr_decoded_data'],
            'upi_uri' => $config['upi_uri'],
            'prefilled_upi_uri' => $config['prefilled_upi_uri'],
            'prefilled_amount' => $config['prefilled_amount'],
            'qr_matrix' => $config['qr_matrix'],
            'qr_svg_data_uri' => $config['qr_svg_data_uri'],
            'is_configured' => $config['is_configured'],
        ]);
    }

    /**
     * Submit a Pigmi UPI payment collection for admin verification.
     */
    public function storeCollection(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $this->normalizeMultipartInputs(
            $request,
            ['allow_advance', 'send_email', 'ocr_capture_used', 'ocr_corrected'],
            ['ocr_correction_fields', 'ocr_warnings']
        );

        $validated = $request->validate([
            'pigmi_customer_account_id' => ['nullable', 'integer', 'exists:pigmi_customer_accounts,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payment_method' => ['nullable', 'string', 'in:CASH,UPI,UPI_QR,cash,upi,upi_qr'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'allow_advance' => ['nullable', 'boolean'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
            'collection_date' => ['nullable', 'date'],
            'transaction_date' => ['nullable', 'string', 'max:30'],
            'transaction_time' => ['nullable', 'string', 'max:30'],
            'ocr_capture_used' => ['nullable', 'boolean'],
            'ocr_raw_utr' => ['nullable', 'string', 'max:100'],
            'ocr_raw_date' => ['nullable', 'string', 'max:50'],
            'ocr_raw_time' => ['nullable', 'string', 'max:50'],
            'ocr_corrected' => ['nullable', 'boolean'],
            'ocr_correction_fields' => ['nullable', 'array'],
            'ocr_correction_fields.*' => ['string', 'max:50'],
            'ocr_warnings' => ['nullable', 'array'],
            'ocr_warnings.*' => ['string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (empty($validated['pigmi_customer_account_id']) && empty($validated['customer_id'])) {
            return response()->json([
                'message' => 'Either pigmi_customer_account_id or customer_id is required.',
            ], 422);
        }

        $collection = $this->pigmiService->submitCollection(
            agent: $agent,
            data: $validated,
            screenshot: $request->file('screenshot'),
            actor: $request->user()
        );

        return response()->json([
            'message' => $collection->isVerified()
                ? 'Pigmi collection recorded and verified successfully.'
                : 'Pigmi collection submitted and is pending admin verification.',
            'data' => $this->formatCollection($collection),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ], 201);
    }

    /**
     * Agent's Pigmi collection history (paginated & filterable).
     */
    public function collections(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $query = PigmiCollection::with([
            'customer:id,name,customer_number,mobile,email',
            'pigmiCustomerAccount:id,pigmi_account_number,outstanding_balance',
            'branch:id,name,code',
            'verifier:id,name',
        ])->where('agent_id', $agent->id);

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', PigmiCollection::normalizePaymentMethod((string) $request->input('payment_method')));
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->input('customer_id'));
        }
        if ($request->filled('from_date')) {
            $query->whereDate('collection_date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('collection_date', '<=', $request->input('to_date'));
        }
        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();

        $summaryBase = PigmiCollection::where('agent_id', $agent->id)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED]);

        $todayAmount = (float) (clone $summaryBase)->whereDate('collection_date', $today)->sum('amount');
        $monthAmount = (float) (clone $summaryBase)->whereBetween('collection_date', [$monthStart, $monthEnd])->sum('amount');
        $cashAmount = (float) (clone $summaryBase)->where('payment_method', PigmiCollection::PAYMENT_METHOD_CASH)->sum('amount');
        $upiAmount = (float) (clone $summaryBase)->where('payment_method', PigmiCollection::PAYMENT_METHOD_UPI_QR)->sum('amount');

        $perPage = max(1, min(50, (int) $request->get('per_page', 20)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (PigmiCollection $c): array => $this->formatCollection($c))->values()->all(),
            'meta' => $this->formatPaginationMeta($paginator),
            'summary' => [
                'today_amount' => round($todayAmount, 2),
                'month_amount' => round($monthAmount, 2),
                'cash_amount' => round($cashAmount, 2),
                'upi_amount' => round($upiAmount, 2),
            ],
        ]);
    }

    /**
     * Show single collection detail.
     */
    public function showCollection(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $collection = PigmiCollection::with([
            'customer:id,name,customer_number,mobile,email,address',
            'pigmiCustomerAccount:id,pigmi_account_number,target_amount,total_verified_deposits,outstanding_balance',
            'branch:id,name,code',
            'verifier:id,name',
            'rejector:id,name',
        ])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        return response()->json($this->formatCollection($collection));
    }

    /**
     * Digital receipt JSON + printable signed URL for verified Pigmi collections.
     */
    public function receipt(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $collection = PigmiCollection::with(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($collection->isRejected() || $collection->status === PigmiCollection::STATUS_REVERSED) {
            return response()->json([
                'message' => 'Receipt is not available for rejected or reversed collections.',
            ], 403);
        }

        $isPending = $collection->isPending();
        $receiptNo = $isPending
            ? ($collection->collection_number.'-ACK')
            : (trim((string) $collection->receipt_number) !== '' ? (string) $collection->receipt_number : ($collection->collection_number ?: 'pigmi-receipt-'.$collection->id));

        return response()->json([
            'receipt_type' => $isPending ? 'PENDING_ACKNOWLEDGMENT' : 'VERIFIED_RECEIPT',
            'is_pending_acknowledgment' => $isPending,
            'receipt_number' => $receiptNo,
            'collection_number' => (string) $collection->collection_number,
            'pigmi_account_number' => (string) ($collection->pigmiCustomerAccount?->pigmi_account_number ?? ''),
            'customer_name' => (string) ($collection->customer?->name ?? ''),
            'customer_number' => (string) ($collection->customer?->customer_number ?? ''),
            'customer_mobile' => (string) ($collection->customer?->mobile ?? ''),
            'customer_email' => $collection->customer?->email,
            'agent_name' => (string) $agent->name,
            'agent_code' => (string) $agent->agent_id,
            'amount' => (float) $collection->amount,
            'amount_in_words' => CurrencyFormatter::toWords((float) $collection->amount, true),
            'collection_date' => $collection->collection_date?->toDateString(),
            'payment_method' => (string) $collection->payment_method,
            'utr_number' => (string) $collection->utr_number,
            'bank_name' => $collection->qr_bank_name,
            'upi_id' => $collection->qr_upi_id,
            'ledger_before_balance' => (float) ($collection->ledger_before_balance ?? 0),
            'ledger_after_balance' => (float) ($collection->ledger_after_balance ?? 0),
            'verified_by' => $collection->verifier?->name,
            'verified_at' => $collection->verified_at?->toISOString(),
            'status' => (string) $collection->status,
            'printable_url' => $isPending
                ? null
                : URL::temporarySignedRoute('pigmi.signed.receipt', now()->addMinutes(30), [
                    'pigmiCollection' => $collection->id,
                ]),
        ]);
    }

    /**
     * Download PDF receipt / acknowledgment for a Pigmi collection.
     */
    public function receiptPdf(int $id): Response|JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $collection = PigmiCollection::with(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($collection->isRejected() || strtoupper((string) $collection->status) === PigmiCollection::STATUS_REVERSED) {
            return response()->json([
                'message' => 'Receipt is not available for rejected or reversed collections.',
            ], 403);
        }

        $isPending = $collection->isPending();
        $title = $isPending ? 'PIGMI PAYMENT ACKNOWLEDGMENT (PENDING)' : 'OFFICIAL PIGMI COLLECTION RECEIPT';
        $receiptNo = $isPending
            ? ($collection->collection_number.'-ACK')
            : (trim((string) $collection->receipt_number) !== '' ? (string) $collection->receipt_number : ($collection->collection_number ?: 'pigmi-receipt-'.$collection->id));
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $receiptNo) ?: ('pigmi-receipt-'.$collection->id);

        $rows = [
            ['Receipt / Ack No', $receiptNo],
            ['Collection No', (string) $collection->collection_number],
            ['Status', (string) $collection->status],
            ['Customer Name', (string) ($collection->customer?->name ?? '')],
            ['Customer ID', (string) ($collection->customer?->customer_number ?? '')],
            ['Pigmi Account No', (string) ($collection->pigmiCustomerAccount?->pigmi_account_number ?? '')],
            ['Collection Date', (string) ($collection->collection_date?->toDateString() ?? '')],
            ['Amount', 'INR '.number_format((float) $collection->amount, 2)],
            ['Payment Method', (string) $collection->payment_method],
            ['Reference / UTR', (string) $collection->utr_number],
            ['Collected By', (string) ($agent->name.' ('.$agent->agent_id.')')],
            ['Verified By', (string) ($collection->verifier?->name ?? ($isPending ? 'Pending Verification' : 'Auto-Verified'))],
        ];

        $pdf = $this->pdfGenerator->generateTablePdf(
            $title,
            'Pristine Agro and Allied Multistate Co-operative Society Ltd.',
            ['Field', 'Details'],
            $rows,
            ['Receipt' => $receiptNo, 'Status' => (string) $collection->status]
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'.pdf"',
        ]);
    }

    /**
     * Send or resend a Pigmi collection receipt/invoice email to the customer.
     */
    public function sendReceiptEmail(Request $request, int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $collection = PigmiCollection::with(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $sentTo = $this->pigmiService->sendCollectionInvoiceEmail(
            collection: $collection,
            email: $validated['email'] ?? null,
            actor: $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => "Pigmi collection invoice sent to {$sentTo}.",
            'email' => $sentTo,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatCustomerAccount(PigmiCustomerAccount $acc, float $pendingAmount = 0.0, int $pendingCount = 0, float $todayCollectedAmount = 0.0): array
    {
        $outstanding = (float) $acc->outstanding_balance;
        $available = max(0.00, round($outstanding - $pendingAmount, 2));
        $collectedToday = $todayCollectedAmount > 0 || ($acc->last_collection_date?->isToday() ?? false);
        $missedToday = $acc->isActive() && ! $collectedToday;
        $daysSinceLast = $acc->last_collection_date
            ? (int) $acc->last_collection_date->diffInDays(Carbon::today())
            : null;

        $acc->loadMissing(['deposit:id,deposit_number', 'depositScheme:id,code,name']);

        return [
            'pigmi_customer_account_id' => (int) $acc->id,
            'pigmi_account_number' => (string) $acc->pigmi_account_number,
            'deposit_category' => 'DD_PIGMY',
            'deposit_id' => $acc->deposit_id ? (int) $acc->deposit_id : null,
            'deposit_number' => $acc->deposit?->deposit_number,
            'deposit_scheme_id' => $acc->deposit_scheme_id ? (int) $acc->deposit_scheme_id : null,
            'deposit_scheme_code' => $acc->depositScheme?->code,
            'deposit_scheme_name' => $acc->depositScheme?->name,
            'tenure_years' => $acc->tenure_years ? (int) $acc->tenure_years : null,
            'start_date' => $acc->start_date?->toDateString(),
            'maturity_date' => $acc->maturity_date?->toDateString(),
            'customer_id' => (int) $acc->customer_id,
            'customer_number' => (string) ($acc->customer?->customer_number ?? ''),
            'name' => (string) ($acc->customer?->name ?? ''),
            'mobile' => (string) ($acc->customer?->mobile ?? ''),
            'email' => $acc->customer?->email,
            'dob' => $acc->customer?->date_of_birth?->toDateString(),
            'id_type' => $acc->customer?->kyc?->id_type,
            'id_number' => $acc->customer?->kyc?->id_number,
            'id_photo_url' => ($acc->customer?->kyc?->id_document_path && $acc->customer?->kyc?->id)
                ? URL::temporarySignedRoute('pigmi.signed.evidence', now()->addMinutes(30), [
                    'type' => 'kyc',
                    'id' => $acc->customer->kyc->id,
                ])
                : null,
            'address' => $acc->customer?->address,
            'pin_code' => $acc->customer?->pin_code,
            'target_amount' => (float) $acc->target_amount,
            'total_verified_deposits' => (float) $acc->total_verified_deposits,
            'outstanding_balance' => $outstanding,
            'pending_amount' => round($pendingAmount, 2),
            'pending_count' => $pendingCount,
            'available_collectable_balance' => $available,
            'daily_expected_amount' => $acc->daily_expected_amount !== null ? (float) $acc->daily_expected_amount : null,
            'interest_rate' => (float) ($acc->interest_rate ?? 0),
            'accrued_interest' => $acc->calculateAccruedInterest(),
            'total_with_interest' => $acc->getTotalWithInterest(),
            'preclosure_preview' => $acc->tenure_years || $acc->deposit_id ? $acc->previewPreclosure() : null,
            'today_collected_amount' => round($todayCollectedAmount, 2),
            'collected_today' => $collectedToday,
            'missed_today' => $missedToday,
            'days_since_last_collection' => $daysSinceLast,
            'last_collection_date' => $acc->last_collection_date?->toDateString(),
            'status' => (string) $acc->status,
            'branch' => $acc->relationLoaded('branch') && $acc->branch ? [
                'id' => (int) $acc->branch->id,
                'name' => (string) $acc->branch->name,
                'code' => (string) $acc->branch->code,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatCollection(PigmiCollection $c): array
    {
        return [
            'id' => (int) $c->id,
            'collection_number' => (string) $c->collection_number,
            'receipt_number' => $c->receipt_number,
            'pigmi_customer_account_id' => (int) $c->pigmi_customer_account_id,
            'pigmi_account_number' => (string) ($c->pigmiCustomerAccount?->pigmi_account_number ?? ''),
            'customer_id' => (int) $c->customer_id,
            'customer_name' => (string) ($c->customer?->name ?? ''),
            'customer_number' => (string) ($c->customer?->customer_number ?? ''),
            'customer_mobile' => (string) ($c->customer?->mobile ?? ''),
            'customer_email' => $c->customer?->email,
            'amount' => (float) $c->amount,
            'collection_date' => $c->collection_date?->toDateString(),
            'transaction_date' => $c->transaction_date?->toDateString(),
            'transaction_time' => $c->transaction_time,
            'transaction_at' => $c->transaction_at?->copy()->timezone('Asia/Kolkata')->toIso8601String(),
            'payment_method' => (string) $c->payment_method,
            'utr_number' => (string) $c->utr_number,
            'screenshot_url' => $c->signed_evidence_url,
            'ocr_capture_used' => (bool) $c->ocr_capture_used,
            'ocr_corrected' => (bool) $c->ocr_corrected,
            'qr_upi_id' => $c->qr_upi_id,
            'qr_bank_name' => $c->qr_bank_name,
            'status' => (string) $c->status,
            'remarks' => $c->remarks,
            'verification_remarks' => $c->verification_remarks,
            'rejection_reason' => $c->rejection_reason,
            'reversal_reason' => $c->reversal_reason,
            'ledger_before_balance' => $c->ledger_before_balance !== null ? (float) $c->ledger_before_balance : null,
            'ledger_after_balance' => $c->ledger_after_balance !== null ? (float) $c->ledger_after_balance : null,
            'verified_by' => $c->relationLoaded('verifier') ? $c->verifier?->name : null,
            'verified_at' => $c->verified_at?->toISOString(),
            'rejected_at' => $c->rejected_at?->toISOString(),
            'reversed_at' => $c->reversed_at?->toISOString(),
            'created_at' => $c->created_at?->toISOString(),
            'receipt_url' => $c->isVerified()
                ? URL::temporarySignedRoute('pigmi.signed.receipt', now()->addMinutes(30), ['pigmiCollection' => $c->id])
                : null,
        ];
    }
}
