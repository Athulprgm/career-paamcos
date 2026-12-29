<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Deposit;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Services\CollectionAssignmentService;
use App\Services\CurrencyFormatter;
use App\Services\DepositSchemeCollectionService;
use App\Services\DepositSettlementService;
use App\Services\MailDeliveryService;
use App\Services\PigmiCollectionService;
use App\Services\SimplePdfGenerator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

class DepositCollectionController extends BaseAgentApiController
{
    public function __construct(
        protected DepositSchemeCollectionService $depositCollectionService,
        protected CollectionAssignmentService $assignmentService,
        protected PigmiCollectionService $pigmiService,
        protected SimplePdfGenerator $pdfGenerator,
    ) {}

    /**
     * Dynamically list active deposit schemes authorized for this agent.
     */
    public function schemes(): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $schemes = $this->depositCollectionService->getAuthorizedSchemesForAgent($agent);

        $data = $schemes->map(fn (DepositScheme $s): array => [
            'id' => (int) $s->id,
            'name' => (string) $s->name,
            'code' => (string) ($s->code ?? ''),
            'scheme_type' => (string) ($s->schemeType?->name ?? $s->scheme_type ?? ''),
            'calculation_type' => (string) ($s->schemeType?->calculation_type ?? ''),
            'collection_frequency' => (string) ($s->collection_frequency ?? 'MONTHLY'),
            'min_amount' => (float) ($s->min_amount ?? 0),
            'max_amount' => (float) ($s->max_amount ?? 0),
            'tenure' => (int) ($s->tenure ?? 0),
            'tenure_unit' => (string) ($s->tenure_unit ?? 'MONTHS'),
            'interest_rate' => (float) ($s->interest_rate ?? 0),
        ])->values()->all();

        return response()->json([
            'data' => $data,
        ]);
    }

    /**
     * List authorized deposit accounts assigned to this agent.
     */
    public function deposits(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $filters = [
            'scheme_id' => $request->input('scheme_id'),
            'search' => $request->input('search'),
            'status' => $request->input('status'),
            'due_status' => $request->input('due_status'),
        ];

        $deposits = $this->depositCollectionService->getAuthorizedDepositsForAgent($agent, $filters);

        return response()->json([
            'data' => $deposits->values()->all(),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ]);
    }

    /**
     * Show detailed deposit account summary, installment breakdown & payment history.
     */
    public function showDeposit(int $depositId): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $deposit = Deposit::with(['customer', 'scheme.schemeType', 'collections'])->findOrFail($depositId);

        if (! $this->assignmentService->isAgentAuthorizedForDeposit($agent, $deposit)) {
            return response()->json([
                'message' => 'You are not authorized to access this deposit account.',
            ], 403);
        }

        return response()->json([
            'data' => $this->depositCollectionService->formatDepositAccountSummary($deposit, true),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ]);
    }

    /**
     * Read-only settlement / premature closure preview for an authorized deposit account (Flutter integration).
     */
    public function settlementPreview(Request $request, int $depositId): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $deposit = Deposit::with(['customer', 'scheme.schemeType', 'collections'])->findOrFail($depositId);

        if (! $this->assignmentService->isAgentAuthorizedForDeposit($agent, $deposit)) {
            return response()->json([
                'message' => 'You are not authorized to access this deposit account.',
            ], 403);
        }

        $closureDate = $request->filled('closure_date')
            ? Carbon::parse((string) $request->input('closure_date'))
            : Carbon::today();

        return response()->json([
            'deposit_id' => (int) $deposit->id,
            'deposit_number' => (string) $deposit->deposit_number,
            'preview' => app(DepositSettlementService::class)->previewSettlement($deposit, $closureDate),
        ]);
    }

    /**
     * Submit a collection for an authorized deposit account.
     */
    public function collect(Request $request, int $depositId): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $deposit = Deposit::findOrFail($depositId);

        $this->normalizeMultipartInputs(
            $request,
            ['ocr_capture_used', 'ocr_corrected'],
            ['ocr_correction_fields', 'ocr_warnings']
        );

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'penalty_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'payment_method' => ['required', 'string', 'in:CASH,UPI_QR,cash,upi_qr'],
            'utr_number' => ['nullable', 'string', 'max:100'],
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

        return response()->json([
            'message' => $submission->isVerified()
                ? 'Deposit collection submitted and verified.'
                : 'Deposit collection submitted and pending verification.',
            'data' => $this->depositCollectionService->formatSubmission($submission),
            'limits' => $this->pigmiService->getAgentLimitUsage($agent),
        ], 201);
    }

    /**
     * Paginated deposit scheme collection history for this agent.
     */
    public function history(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $query = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer'])
            ->where('agent_id', $agent->id);

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', strtoupper((string) $request->input('payment_method')));
        }
        if ($request->filled('scheme_id')) {
            $query->where('deposit_scheme_id', (int) $request->input('scheme_id'));
        }
        if ($request->filled('from_date')) {
            $query->whereDate('collection_date', '>=', (string) $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('collection_date', '<=', (string) $request->input('to_date'));
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term): void {
                $q->where('collection_number', 'like', "%{$term}%")
                    ->orWhere('utr_number', 'like', "%{$term}%")
                    ->orWhereHas('deposit', fn ($dq) => $dq->where('deposit_number', 'like', "%{$term}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$term}%")->orWhere('mobile', 'like', "%{$term}%"));
            });
        }

        $perPage = min(50, max(10, (int) $request->input('per_page', 20)));
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();

        $summaryBase = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED]);

        $items = $paginator->getCollection()
            ->map(fn (DepositCollectionSubmission $s) => $this->depositCollectionService->formatSubmission($s))
            ->values()
            ->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => [
                'today_amount' => round((float) (clone $summaryBase)->whereDate('collection_date', $today)->sum('amount'), 2),
                'month_amount' => round((float) (clone $summaryBase)->whereBetween('collection_date', [$monthStart, $monthEnd])->sum('amount'), 2),
                'cash_amount' => round((float) (clone $summaryBase)->where('payment_method', DepositCollectionSubmission::METHOD_CASH)->sum('amount'), 2),
                'upi_amount' => round((float) (clone $summaryBase)->where('payment_method', DepositCollectionSubmission::METHOD_UPI_QR)->sum('amount'), 2),
                'pending_count' => DepositCollectionSubmission::where('agent_id', $agent->id)->where('status', DepositCollectionSubmission::STATUS_PENDING)->count(),
                'verified_count' => DepositCollectionSubmission::where('agent_id', $agent->id)->where('status', DepositCollectionSubmission::STATUS_VERIFIED)->count(),
            ],
        ]);
    }

    /**
     * Show single deposit collection submission detail.
     */
    public function show(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $submission = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer', 'agent', 'verifiedBy', 'rejectedBy', 'reversedBy'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        return response()->json($this->depositCollectionService->formatSubmission($submission));
    }

    /**
     * Digital receipt or pending payment acknowledgment for a deposit collection submission.
     */
    public function receipt(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $submission = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer', 'verifiedBy'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($submission->isRejected() || $submission->isReversed()) {
            return response()->json([
                'message' => 'Receipt is not available for rejected or reversed submissions.',
            ], 403);
        }

        $isPending = $submission->isPending();
        $receiptNo = $isPending
            ? ($submission->collection_number.'-ACK')
            : (trim((string) $submission->receipt_number) !== '' ? (string) $submission->receipt_number : ($submission->collection_number ?: 'deposit-receipt-'.$submission->id));

        return response()->json([
            'receipt_type' => $isPending ? 'PENDING_ACKNOWLEDGMENT' : 'VERIFIED_RECEIPT',
            'is_pending_acknowledgment' => $isPending,
            'receipt_number' => $receiptNo,
            'collection_number' => (string) $submission->collection_number,
            'deposit_number' => (string) ($submission->deposit?->deposit_number ?? ''),
            'scheme_name' => (string) ($submission->scheme?->name ?? 'Deposit'),
            'customer_name' => (string) ($submission->customer?->name ?? ''),
            'customer_number' => (string) ($submission->customer?->customer_number ?? ''),
            'customer_mobile' => (string) ($submission->customer?->mobile ?? ''),
            'customer_email' => $submission->customer?->email,
            'agent_name' => (string) $agent->name,
            'agent_code' => (string) $agent->agent_id,
            'amount' => (float) $submission->amount,
            'amount_in_words' => CurrencyFormatter::toWords((float) $submission->amount, true),
            'collection_date' => $submission->collection_date?->toDateString(),
            'payment_method' => (string) $submission->payment_method,
            'utr_number' => (string) ($submission->utr_number ?? ''),
            'collection_mode' => (string) $submission->collection_mode,
            'ledger_before_balance' => (float) ($submission->ledger_before_balance ?? 0),
            'ledger_after_balance' => (float) ($submission->ledger_after_balance ?? 0),
            'verified_by' => $submission->verifiedBy?->name,
            'verified_at' => $submission->verified_at?->toISOString(),
            'status' => (string) $submission->status,
            'printable_url' => URL::temporarySignedRoute('pigmi.signed.deposit-receipt', now()->addMinutes(30), [
                'submission' => $submission->id,
            ]),
        ]);
    }

    /**
     * Send or resend deposit collection receipt email to the customer.
     */
    public function sendReceiptEmail(Request $request, int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $submission = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer', 'agent'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($submission->isRejected() || $submission->isReversed()) {
            return response()->json([
                'message' => 'Receipt email is not available for rejected or reversed submissions.',
            ], 403);
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $recipientEmail = trim((string) ($validated['email'] ?? $submission->customer?->email ?? ''));
        if ($recipientEmail === '') {
            return response()->json([
                'message' => 'Customer email address is required to send the receipt.',
            ], 422);
        }

        if ($submission->customer && empty($submission->customer->email)) {
            $submission->customer->updateQuietly(['email' => $recipientEmail]);
        }

        app(MailDeliveryService::class)->sendDepositCollectionReceipt(
            submission: $submission,
            recipientEmail: $recipientEmail,
            triggerType: MailDeliveryLog::TRIGGER_MANUAL,
            actor: $request->user(),
            throwOnFailure: true,
            respectToggle: false,
        );

        return response()->json([
            'success' => true,
            'message' => "Deposit collection receipt sent to {$recipientEmail}.",
            'email' => $recipientEmail,
        ]);
    }

    /**
     * Download PDF receipt / acknowledgment for a deposit scheme collection.
     */
    public function receiptPdf(int $id): Response|JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensurePigmiEnabled($agent);

        $submission = DepositCollectionSubmission::with(['deposit', 'scheme', 'customer', 'verifiedBy'])
            ->where('agent_id', $agent->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($submission->isRejected() || $submission->isReversed()) {
            return response()->json([
                'message' => 'Receipt is not available for rejected or reversed submissions.',
            ], 403);
        }

        $isPending = $submission->isPending();
        $title = $isPending ? 'DEPOSIT PAYMENT ACKNOWLEDGMENT (PENDING)' : 'OFFICIAL DEPOSIT COLLECTION RECEIPT';
        $receiptNo = $isPending
            ? ($submission->collection_number.'-ACK')
            : (trim((string) $submission->receipt_number) !== '' ? (string) $submission->receipt_number : ($submission->collection_number ?: 'deposit-receipt-'.$submission->id));
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $receiptNo) ?: ('deposit-receipt-'.$submission->id);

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
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'.pdf"',
        ]);
    }
}
