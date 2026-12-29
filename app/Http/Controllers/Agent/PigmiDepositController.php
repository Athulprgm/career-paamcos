<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Deposit;
use App\Models\DepositCollectionSubmission;
use App\Models\MailDeliveryLog;
use App\Models\PigmiCollection;
use App\Services\CollectionAssignmentService;
use App\Services\CurrencyFormatter;
use App\Services\DepositSchemeCollectionService;
use App\Services\MailDeliveryService;
use App\Services\PigmiCollectionService;
use App\Services\PigmiQrService;
use App\Services\SimplePdfGenerator;
use App\Services\UpiPaymentValidationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PigmiDepositController extends Controller
{
    public function __construct(
        protected DepositSchemeCollectionService $depositCollectionService,
        protected CollectionAssignmentService $assignmentService,
        protected PigmiCollectionService $pigmiService,
        protected PigmiQrService $qrService,
        protected SimplePdfGenerator $pdfGenerator,
        protected MailDeliveryService $mailDeliveryService,
    ) {}

    protected function resolveAuthorizedAgent(): Agent
    {
        $agent = auth()->user()?->agentProfile;
        if (! $agent || ! $agent->isActive() || ! $agent->isPigmiEnabled()) {
            abort(403, 'Pigmi Collection is not enabled for your agent account.');
        }

        return $agent;
    }

    /**
     * Authorized Deposit Scheme Accounts list (feature parity with DepositAccountsScreen).
     */
    public function index(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $schemes = $this->depositCollectionService->getAuthorizedSchemesForAgent($agent);

        $filters = [
            'scheme_id' => $request->input('scheme_id'),
            'search' => $request->input('search'),
            'status' => $request->input('status'),
            'due_status' => $request->input('due_status'),
        ];

        $deposits = $this->depositCollectionService->getAuthorizedDepositsForAgent($agent, $filters);
        $allDeposits = $this->depositCollectionService->getAuthorizedDepositsForAgent($agent);

        $counts = [
            'all' => $allDeposits->count(),
            'due_today' => $allDeposits->where('is_due_today', true)->count(),
            'overdue' => $allDeposits->filter(fn (array $d): bool => $d['overdue_amount'] > 0)->count(),
            'upcoming' => $allDeposits->filter(fn (array $d): bool => $d['pending_installments_count'] > 0 && $d['overdue_amount'] <= 0)->count(),
        ];

        return view('agent.pigmi.deposits.index', [
            'agent' => $agent,
            'usage' => $usage,
            'schemes' => $schemes,
            'deposits' => $deposits,
            'counts' => $counts,
            'selectedSchemeId' => $request->integer('scheme_id') ?: null,
            'selectedDueStatus' => (string) $request->input('due_status', ''),
            'search' => (string) $request->input('search', ''),
        ]);
    }

    /**
     * Unified Deposit Amount Collection hub (feature parity with DepositAmountCollectionScreen).
     */
    public function collect(Request $request): View
    {
        $depositId = $request->integer('deposit_id') ?: $request->integer('depositId') ?: null;

        return $this->renderCollectView($request, $depositId);
    }

    /**
     * Preselected deposit account collection screen.
     */
    public function collectDeposit(Request $request, Deposit $deposit): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if (! $this->assignmentService->isAgentAuthorizedForDeposit($agent, $deposit)) {
            abort(403, 'You are not authorized to access this deposit account.');
        }

        return $this->renderCollectView($request, (int) $deposit->id);
    }

    protected function renderCollectView(Request $request, ?int $selectedDepositId): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $usage = $this->pigmiService->getAgentLimitUsage($agent);
        $schemes = $this->depositCollectionService->getAuthorizedSchemesForAgent($agent);
        $allDeposits = $this->depositCollectionService->getAuthorizedDepositsForAgent($agent);

        $prioritizedDeposits = $allDeposits->sort(function (array $a, array $b): int {
            if ($a['overdue_amount'] > 0 && $b['overdue_amount'] <= 0) {
                return -1;
            }
            if ($b['overdue_amount'] > 0 && $a['overdue_amount'] <= 0) {
                return 1;
            }
            if ($a['is_due_today'] && ! $b['is_due_today']) {
                return -1;
            }
            if ($b['is_due_today'] && ! $a['is_due_today']) {
                return 1;
            }

            return strcmp((string) $a['customer']['name'], (string) $b['customer']['name']);
        })->values();

        $selectedDetail = null;
        $customerDeposits = collect();
        $defaultMode = DepositCollectionSubmission::MODE_CURRENT;
        $defaultAmount = null;

        if ($selectedDepositId !== null) {
            $deposit = Deposit::with(['customer', 'scheme.schemeType', 'collections'])->find($selectedDepositId);
            if (! $deposit) {
                abort(404, 'Deposit account not found.');
            }
            if (! $this->assignmentService->isAgentAuthorizedForDeposit($agent, $deposit)) {
                abort(403, 'You are not authorized to access this deposit account.');
            }

            $selectedDetail = $this->depositCollectionService->formatDepositAccountSummary($deposit, true);
            $customerId = (int) ($selectedDetail['customer']['id'] ?? 0);
            $customerDeposits = $prioritizedDeposits->filter(
                fn (array $d): bool => (int) ($d['customer']['id'] ?? 0) === $customerId
            )->values();

            $defaultAmount = $selectedDetail['outstanding_balance'] <= 0
                ? 0.0
                : ($selectedDetail['next_due_amount'] > 0 ? $selectedDetail['next_due_amount'] : $selectedDetail['installment_amount']);

            if ($selectedDetail['overdue_amount'] > 0) {
                $defaultMode = DepositCollectionSubmission::MODE_OVERDUE;
            } elseif ($selectedDetail['is_one_time']) {
                $defaultMode = DepositCollectionSubmission::MODE_ONE_TIME;
            }
        }

        $qrAmount = ($defaultAmount !== null && $defaultAmount > 0) ? $defaultAmount : null;
        $qrNote = $selectedDetail ? 'Deposit '.$selectedDetail['deposit_number'] : 'Deposit Collection';
        $qrConfig = $this->qrService->getBankQrConfig($qrAmount, $qrNote);
        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $activeTab = in_array($request->input('tab'), ['collect', 'details', 'history'], true)
            ? (string) $request->input('tab')
            : 'collect';

        return view('agent.pigmi.deposits.collect', [
            'agent' => $agent,
            'usage' => $usage,
            'schemes' => $schemes,
            'allDeposits' => $prioritizedDeposits,
            'selectedDepositId' => $selectedDepositId,
            'selectedDetail' => $selectedDetail,
            'customerDeposits' => $customerDeposits,
            'defaultMode' => $defaultMode,
            'defaultAmount' => $defaultAmount,
            'qrConfig' => $qrConfig,
            'overview' => [
                'accounts' => $allDeposits->count(),
                'schemes' => $schemes->count(),
                'due_today' => $allDeposits->where('is_due_today', true)->count(),
                'overdue' => $allDeposits->filter(fn (array $d): bool => $d['overdue_amount'] > 0)->count(),
            ],
            'idempotencyKey' => 'web-dep-'.($selectedDepositId ?? 0).'-'.Str::uuid()->toString(),
            'activeTab' => $activeTab,
            'nowIst' => $nowIst,
        ]);
    }

    /**
     * Submit a collection for an authorized deposit account.
     */
    public function store(Request $request, Deposit $deposit): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payment_method' => ['required', 'string', 'in:CASH,UPI,UPI_QR'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'collection_date' => ['nullable', 'date'],
            'transaction_date' => ['nullable', 'string', 'max:30'],
            'transaction_time' => ['nullable', 'string', 'max:30'],
            'collection_mode' => ['nullable', 'string', 'max:30'],
            'installment_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $submission = $this->depositCollectionService->submitDepositCollection(
            $agent,
            $deposit,
            $validated,
            $request->file('screenshot'),
            $request->user()
        );

        $statusMsg = $submission->isVerified()
            ? 'verified and recorded'
            : 'submitted and pending admin verification';

        return redirect()->route('agent.pigmi.deposit-collections.show', $submission)
            ->with('success', "Deposit collection {$submission->collection_number} {$statusMsg} (₹".number_format((float) $submission->amount, 2).').');
    }

    /**
     * Paginated Deposit Scheme collection history for this agent.
     */
    public function history(Request $request): View
    {
        $agent = $this->resolveAuthorizedAgent();
        $schemes = $this->depositCollectionService->getAuthorizedSchemesForAgent($agent);
        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $today = $nowIst->toDateString();
        $monthStart = $nowIst->copy()->startOfMonth()->toDateString();
        $monthEnd = $nowIst->copy()->endOfMonth()->toDateString();

        $query = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer'])
            ->where('agent_id', $agent->id);

        $status = strtoupper(trim((string) $request->input('status', '')));
        $paymentMethod = trim((string) $request->input('payment_method', ''));
        $schemeId = $request->integer('scheme_id') ?: null;
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));
        $search = trim((string) $request->input('search', ''));

        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($paymentMethod !== '') {
            $query->where('payment_method', PigmiCollection::normalizePaymentMethod($paymentMethod));
        }
        if ($schemeId !== null) {
            $query->where('deposit_scheme_id', $schemeId);
        }
        if ($fromDate !== '') {
            $query->whereDate('collection_date', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('collection_date', '<=', $toDate);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('collection_number', 'like', "%{$search}%")
                    ->orWhere('receipt_number', 'like', "%{$search}%")
                    ->orWhere('utr_number', 'like', "%{$search}%")
                    ->orWhereHas('deposit', fn ($dq) => $dq->where('deposit_number', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%"));
            });
        }

        $summaryBase = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED]);

        $summary = [
            'today_amount' => round((float) (clone $summaryBase)->whereDate('collection_date', $today)->sum('amount'), 2),
            'month_amount' => round((float) (clone $summaryBase)->whereBetween('collection_date', [$monthStart, $monthEnd])->sum('amount'), 2),
            'cash_amount' => round((float) (clone $summaryBase)->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount'), 2),
            'upi_amount' => round((float) (clone $summaryBase)->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount'), 2),
            'pending_count' => DepositCollectionSubmission::where('agent_id', $agent->id)->where('status', DepositCollectionSubmission::STATUS_PENDING)->count(),
            'verified_count' => DepositCollectionSubmission::where('agent_id', $agent->id)->where('status', DepositCollectionSubmission::STATUS_VERIFIED)->count(),
        ];

        $submissions = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('agent.pigmi.deposits.history', compact(
            'agent',
            'schemes',
            'submissions',
            'summary',
            'status',
            'paymentMethod',
            'schemeId',
            'fromDate',
            'toDate',
            'search',
        ));
    }

    /**
     * Deposit collection submission detail view (feature parity with DepositCollectionDetailScreen).
     */
    public function show(DepositCollectionSubmission $submission): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $submission->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this deposit collection.');
        }

        $submission->load(['deposit', 'scheme', 'customer', 'branch', 'verifiedBy', 'rejectedBy', 'reversedBy']);

        return view('agent.pigmi.deposits.show', compact('agent', 'submission'));
    }

    /**
     * Stream private deposit collection UPI payment evidence screenshot strictly to the owning agent.
     */
    public function evidence(DepositCollectionSubmission $submission): StreamedResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $submission->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this payment evidence.');
        }

        $path = $submission->screenshot_path;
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

    /**
     * Digital receipt or pending payment acknowledgment for a deposit scheme collection.
     */
    public function receipt(DepositCollectionSubmission $submission): View
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $submission->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this deposit receipt.');
        }
        if ($submission->isRejected() || $submission->isReversed()) {
            abort(403, 'Receipt is not available for rejected or reversed submissions.');
        }

        $submission->load(['deposit', 'scheme', 'customer', 'branch', 'verifiedBy']);
        $isPending = $submission->isPending();
        $receiptNumber = $isPending
            ? $submission->collection_number.'-ACK'
            : (string) $submission->receipt_number;

        $amountInWords = CurrencyFormatter::toWords((float) $submission->amount, true);
        $whatsappMessage = implode("\n", array_filter([
            'Pristine Agro Co-Op Society - Deposit '.($isPending ? 'Payment Acknowledgment' : 'Receipt'),
            "Receipt #: {$receiptNumber}",
            "Collection #: {$submission->collection_number}",
            "Scheme: {$submission->scheme?->name}",
            "Customer: {$submission->customer?->name} ({$submission->customer?->customer_number})",
            "Deposit A/C: {$submission->deposit?->deposit_number}",
            'Amount Paid: ₹'.number_format((float) $submission->amount, 2),
            'Mode: '.($submission->payment_method === DepositCollectionSubmission::METHOD_CASH ? 'Cash' : 'UPI'),
            $submission->utr_number ? "Ref: {$submission->utr_number}" : null,
            'Date: '.($submission->collection_date?->format('d M Y') ?? 'N/A'),
            $isPending ? 'Status: Pending Verification' : 'Total Paid After: ₹'.number_format((float) ($submission->ledger_after_balance ?? 0), 2),
        ]));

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
            'agentName' => (string) $agent->name,
            'agentCode' => (string) $agent->agent_id,
            'amount' => (float) $submission->amount,
            'amountInWords' => $amountInWords,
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
            'backUrl' => route('agent.pigmi.deposit-collections.show', $submission),
            'pdfUrl' => route('agent.pigmi.deposit-collections.receipt.pdf', $submission),
            'emailActionUrl' => route('agent.pigmi.deposit-collections.send-email', $submission),
            'whatsappMessage' => $whatsappMessage,
        ]);
    }

    /**
     * Download PDF receipt / acknowledgment for a deposit scheme collection.
     */
    public function receiptPdf(DepositCollectionSubmission $submission): Response
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $submission->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this deposit receipt.');
        }
        if ($submission->isRejected() || $submission->isReversed()) {
            abort(403, 'Receipt is not available for rejected or reversed submissions.');
        }

        $submission->load(['deposit', 'scheme', 'customer', 'verifiedBy']);

        $isPending = $submission->isPending();
        $title = $isPending ? 'DEPOSIT PAYMENT ACKNOWLEDGMENT (PENDING)' : 'OFFICIAL DEPOSIT COLLECTION RECEIPT';
        $receiptNo = $isPending ? $submission->collection_number.'-ACK' : (string) $submission->receipt_number;

        $rows = [
            ['Receipt / Ack No', $receiptNo],
            ['Collection No', (string) $submission->collection_number],
            ['Status', (string) $submission->status],
            ['Scheme', (string) ($submission->scheme?->name ?? 'Deposit')],
            ['Deposit Account No', (string) ($submission->deposit?->deposit_number ?? '')],
            ['Customer Name', (string) ($submission->customer?->name ?? '')],
            ['Customer ID', (string) ($submission->customer?->customer_number ?? '')],
            ['Collection Date', (string) ($submission->collection_date?->toDateString() ?? '')],
            ['Amount', 'INR '.number_format((float) $submission->amount, 2)],
            ['Payment Method', (string) $submission->payment_method],
            ['Reference / UTR', (string) ($submission->utr_number ?? '')],
            ['Collected By', (string) ($agent->name.' ('.$agent->agent_id.')')],
            ['Verified By', (string) ($submission->verifiedBy?->name ?? ($isPending ? 'Pending Verification' : 'Auto-Verified'))],
        ];

        $pdf = $this->pdfGenerator->generateTablePdf(
            $title,
            'Pristine Agro and Allied Multistate Co-operative Society Ltd.',
            ['Field', 'Details'],
            $rows,
            ['Receipt' => $receiptNo, 'Status' => (string) $submission->status]
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$receiptNo.'.pdf"',
        ]);
    }

    /**
     * Send or resend deposit collection receipt email to the customer.
     */
    public function sendReceiptEmail(Request $request, DepositCollectionSubmission $submission): RedirectResponse
    {
        $agent = $this->resolveAuthorizedAgent();
        if ((int) $submission->agent_id !== (int) $agent->id) {
            abort(403, 'Unauthorized access to this deposit collection.');
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $recipientEmail = trim((string) ($validated['email'] ?? $submission->customer?->email ?? ''));
        if ($recipientEmail === '') {
            return back()->withErrors(['email' => 'Customer email address is required to send the receipt.']);
        }

        if ($submission->customer && empty($submission->customer->email)) {
            $submission->customer->updateQuietly(['email' => $recipientEmail]);
        }

        $this->mailDeliveryService->sendDepositCollectionReceipt(
            submission: $submission,
            recipientEmail: $recipientEmail,
            triggerType: MailDeliveryLog::TRIGGER_MANUAL,
            actor: $request->user(),
            throwOnFailure: true,
            respectToggle: false,
        );

        return back()->with('success', "Deposit receipt email sent to {$recipientEmail}.");
    }
}
