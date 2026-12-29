<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AuditLog;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Models\PigmiAgentSetting;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepositSchemeCollectionService
{
    public function __construct(
        private readonly CollectionAssignmentService $assignmentService,
        private readonly NumberingService $numberingService,
        private readonly PigmiQrService $qrService,
        private readonly AgentNotificationService $notificationService,
        private readonly ?PigmiCollectionService $pigmiService = null,
        private readonly ?UpiPaymentValidationService $upiValidation = null,
    ) {}

    /**
     * Dynamically retrieve active DepositSchemes authorized for this agent.
     */
    public function getAuthorizedSchemesForAgent(Agent $agent): Collection
    {
        $schemeIds = $this->assignmentService->getAgentAuthorizedSchemeIds($agent);
        if (empty($schemeIds)) {
            return collect();
        }

        return DepositScheme::with('schemeType')
            ->whereIn('id', $schemeIds)
            ->where('status', DepositScheme::STATUS_ACTIVE)
            ->orderBy('name')
            ->get();
    }

    /**
     * Retrieve authorized Deposit accounts assigned to this agent.
     *
     * @param  array{scheme_id?: int|null, search?: string|null, status?: string|null, due_status?: string|null}  $filters
     */
    public function getAuthorizedDepositsForAgent(Agent $agent, array $filters = []): Collection
    {
        $depositIds = $this->assignmentService->getAgentAuthorizedDepositIds($agent);
        if (empty($depositIds)) {
            return collect();
        }

        $query = Deposit::with(['customer', 'scheme.schemeType', 'collections'])
            ->whereIn('id', $depositIds);

        if (! empty($filters['scheme_id'])) {
            $query->where('deposit_scheme_id', (int) $filters['scheme_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        } else {
            $query->whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_MATURED]);
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term): void {
                $q->where('deposit_number', 'like', "%{$term}%")
                    ->orWhereHas('customer', function ($cq) use ($term): void {
                        $cq->where('name', 'like', "%{$term}%")
                            ->orWhere('mobile', 'like', "%{$term}%")
                            ->orWhere('customer_number', 'like', "%{$term}%");
                    });
            });
        }

        $deposits = $query->orderByDesc('id')->get();
        $summaries = $deposits->map(fn (Deposit $d) => $this->formatDepositAccountSummary($d, false));

        if (! empty($filters['due_status'])) {
            $dueStatus = strtolower((string) $filters['due_status']);
            $summaries = $summaries->filter(function (array $item) use ($dueStatus): bool {
                return match ($dueStatus) {
                    'due_today' => $item['is_due_today'],
                    'overdue' => $item['overdue_amount'] > 0,
                    'upcoming' => $item['pending_installments_count'] > 0 && $item['overdue_amount'] <= 0,
                    default => true,
                };
            })->values();
        }

        return $summaries;
    }

    /**
     * Compute comprehensive deposit account summary for agent & admin views.
     */
    public function formatDepositAccountSummary(Deposit $deposit, bool $includeHistory = false, ?float $pendingSubmissionAmount = null): array
    {
        $deposit->loadMissing(['customer', 'scheme.schemeType', 'collections']);

        $scheme = $deposit->scheme;
        $schemeType = $scheme?->schemeType;
        $frequency = strtoupper((string) ($deposit->collection_frequency ?: $scheme?->collection_frequency ?: 'MONTHLY'));
        $isOneTime = in_array($frequency, ['ONE_TIME', 'LUMP_SUM', 'ONETIME', 'SINGLE'], true)
            || in_array(strtoupper((string) ($deposit->deposit_type ?? '')), ['FD', 'MIS', 'DOUBLE'], true) && $frequency === 'ONE_TIME';

        $totalInstallments = $this->estimateTotalInstallments($deposit, $frequency, $isOneTime);
        $installmentAmount = round((float) $deposit->amount, 2);

        $collections = $deposit->collections->sortBy('installment_number')->values();
        $paidCount = $collections->filter(fn (DepositCollection $c) => $c->isPaid())->count();
        $totalPaidAmount = round((float) $collections->sum('paid_amount'), 2);

        $today = Carbon::today();
        $overdueRows = $collections->filter(function (DepositCollection $c) use ($today): bool {
            if ($c->isPaid() || $c->isCancelled()) {
                return false;
            }

            return $c->due_date && $c->due_date->lt($today) && $c->outstanding_amount > 0;
        });

        $overdueAmount = round((float) $overdueRows->sum(fn (DepositCollection $c) => $c->outstanding_amount), 2);
        $overdueCount = $overdueRows->count();

        $nextPending = $collections->first(fn (DepositCollection $c) => ! $c->isPaid() && ! $c->isCancelled());
        $nextDueDate = $nextPending?->due_date?->toDateString();
        $nextDueAmount = $nextPending ? round($nextPending->outstanding_amount, 2) : ($isOneTime ? 0.00 : $installmentAmount);
        $isDueToday = $nextPending && $nextPending->due_date && $nextPending->due_date->isSameDay($today);

        $expectedTotalPrincipal = round($installmentAmount * $totalInstallments, 2);
        $outstandingBalance = max(0.00, round($expectedTotalPrincipal - $totalPaidAmount, 2));
        $pendingInstallmentsCount = max(0, $totalInstallments - $paidCount);

        $isActiveStatus = strtoupper((string) $deposit->status) === Deposit::STATUS_ACTIVE;

        if ($nextDueDate === null && $isActiveStatus && $outstandingBalance > 0) {
            if (! $isOneTime) {
                $lastCollection = $collections->last();
                $latestCollectionDate = $collections->whereNotNull('collection_date')->max('collection_date');
                $candidateDate = null;

                if ($latestCollectionDate) {
                    $candidateDate = $this->advanceDateByFrequency(Carbon::parse($latestCollectionDate), $frequency);
                } elseif ($lastCollection && $lastCollection->due_date) {
                    $candidateDate = $this->advanceDateByFrequency(Carbon::parse($lastCollection->due_date), $frequency);
                } elseif ($deposit->start_date) {
                    $candidateDate = Carbon::parse($deposit->start_date);
                }

                if ($candidateDate && (! $deposit->maturity_date || $candidateDate->lte(Carbon::parse($deposit->maturity_date)))) {
                    $nextDueDate = $candidateDate->toDateString();
                }
            } elseif ($collections->isEmpty() && $deposit->start_date) {
                $nextDueDate = Carbon::parse($deposit->start_date)->toDateString();
            }
        }

        $pendingSubmissionAmount = $pendingSubmissionAmount !== null
            ? round($pendingSubmissionAmount, 2)
            : round((float) DepositCollectionSubmission::where('deposit_id', $deposit->id)
                ->where('status', DepositCollectionSubmission::STATUS_PENDING)
                ->sum('amount'), 2);

        $allowsCollection = $isActiveStatus && $outstandingBalance > 0;

        $penaltyService = app(RdInstallmentPenaltyService::class);
        $isRd = $penaltyService->isRdDeposit($deposit);
        $unpaidPenaltyTotal = $isRd ? (float) $penaltyService->getOutstandingPenaltyTotalForDeposit($deposit) : 0.00;
        $rdPolicy = $isRd ? $penaltyService->resolvePolicyForDeposit($deposit) : null;
        $graceDays = $rdPolicy ? (int) $rdPolicy->grace_period_days : (int) ($scheme?->grace_period_days ?? 15);
        $penaltyPercent = $rdPolicy ? (float) $rdPolicy->penalty_percent : 0.00;

        $schemeTypeCode = strtoupper((string) ($deposit->deposit_type ?: $scheme?->scheme_type ?: 'FD'));
        $depositCategory = (DepositScheme::isDailyDepositType($schemeTypeCode) || $frequency === DepositScheme::FREQ_DAILY)
            ? 'DD_PIGMY'
            : $schemeTypeCode;

        $data = [
            'deposit_id' => (int) $deposit->id,
            'deposit_number' => (string) $deposit->deposit_number,
            'deposit_category' => $depositCategory,
            'status' => (string) $deposit->status,
            'customer' => [
                'id' => (int) ($deposit->customer?->id ?? 0),
                'customer_number' => (string) ($deposit->customer?->customer_number ?? ''),
                'name' => (string) ($deposit->customer?->name ?? 'Customer'),
                'mobile' => (string) ($deposit->customer?->mobile ?? ''),
                'email' => $deposit->customer?->email,
            ],
            'nominee' => [
                'name' => $deposit->nominee_name,
                'relation' => $deposit->nominee_relation,
                'gender' => $deposit->sanitized_nominee_gender,
                'gender_display' => $deposit->display_nominee_gender,
                'dob' => $deposit->sanitized_nominee_dob?->toDateString(),
                'dob_display' => $deposit->display_nominee_dob,
                'age' => $deposit->effective_nominee_age,
                'phone' => $deposit->nominee_phone,
            ],
            'scheme' => [
                'id' => (int) ($scheme?->id ?? 0),
                'name' => (string) ($scheme?->name ?? $deposit->deposit_type ?? 'Deposit'),
                'code' => (string) ($scheme?->code ?? ''),
                'scheme_type' => (string) ($schemeType?->name ?? $deposit->deposit_type ?? ''),
                'calculation_type' => (string) ($schemeType?->calculation_type ?? ''),
                'collection_frequency' => $frequency,
            ],
            'deposit_amount' => $installmentAmount,
            'installment_amount' => $installmentAmount,
            'frequency' => $frequency,
            'tenure' => (int) ($deposit->tenure ?? 0),
            'tenure_unit' => (string) ($deposit->tenure_unit ?? 'MONTHS'),
            'interest_rate' => (float) ($deposit->interest_rate ?? 0),
            'start_date' => $deposit->start_date?->toDateString(),
            'maturity_date' => $deposit->maturity_date?->toDateString(),
            'maturity_amount' => round((float) ($deposit->maturity_amount ?? 0), 2),
            'next_due_date' => $nextDueDate,
            'next_due_amount' => $nextDueAmount,
            'is_due_today' => (bool) $isDueToday,
            'paid_installments_count' => $paidCount,
            'pending_installments_count' => $pendingInstallmentsCount,
            'overdue_installments_count' => $overdueCount,
            'total_installments_count' => $totalInstallments,
            'total_paid_amount' => $totalPaidAmount,
            'overdue_amount' => $overdueAmount,
            'grace_period_days' => $graceDays,
            'penalty_percent' => $penaltyPercent,
            'unpaid_penalty_total' => round($unpaidPenaltyTotal, 2),
            'outstanding_balance' => $outstandingBalance,
            'pending_verification_amount' => $pendingSubmissionAmount,
            'is_one_time' => $isOneTime,
            'allows_collection' => $allowsCollection,
        ];

        if ($includeHistory) {
            $submissions = DepositCollectionSubmission::where('deposit_id', $deposit->id)
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (DepositCollectionSubmission $s) => $this->formatSubmission($s))
                ->values()
                ->all();

            $payments = CollectionPayment::where('deposit_id', $deposit->id)
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (CollectionPayment $p) => [
                    'id' => (int) $p->id,
                    'payment_number' => (string) $p->payment_number,
                    'amount' => round((float) $p->amount, 2),
                    'payment_date' => $p->payment_date?->toDateString(),
                    'payment_method' => (string) $p->payment_method,
                    'reference_number' => (string) ($p->reference_number ?? ''),
                ])
                ->values()
                ->all();

            $data['submissions'] = $submissions;
            $data['payment_history'] = $payments;
        }

        return $data;
    }

    /**
     * Submit a collection for an authorized Deposit account.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitDepositCollection(
        Agent $agent,
        Deposit $deposit,
        array $data,
        ?UploadedFile $screenshot = null,
        ?User $actor = null
    ): DepositCollectionSubmission {
        $actor = $actor ?? auth()->user() ?? $agent->user;
        $upiValidation = $this->upiValidation ?? app(UpiPaymentValidationService::class);

        $paymentMethod = PigmiCollection::normalizePaymentMethod($data['payment_method'] ?? null);
        $isCash = $paymentMethod === DepositCollectionSubmission::METHOD_CASH;

        if (! $isCash && ! (bool) Setting::get('pigmi.qr_enabled', true)) {
            throw ValidationException::withMessages([
                'qr' => 'Bank UPI QR payments are currently disabled by Super Admin.',
            ]);
        }

        if (! $agent->isActive()) {
            throw ValidationException::withMessages([
                'agent' => 'Your agent account is not active.',
            ]);
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Collection amount must be greater than zero.',
            ]);
        }

        $isOcrCapture = ! empty($data['ocr_capture_used']);
        $rawUtrInput = trim((string) ($data['utr_number'] ?? ''));

        if ($isCash) {
            $utr = strtoupper($rawUtrInput);
            if ($utr === '') {
                $utr = 'CSH-'.Carbon::now(UpiPaymentValidationService::TIMEZONE)->format('YmdHis').'-'.Str::upper(Str::random(4));
            }
            $txMeta = [
                'transaction_date' => null,
                'transaction_time' => null,
                'transaction_at' => null,
            ];
            $ocrMeta = [
                'ocr_capture_used' => false,
                'ocr_raw_utr' => null,
                'ocr_raw_date' => null,
                'ocr_raw_time' => null,
                'ocr_corrected' => false,
                'ocr_correction_fields' => [],
                'ocr_warnings' => [],
            ];
        } else {
            $utr = $upiValidation->resolveOptionalUpiUtr($rawUtrInput);

            $txMeta = $upiValidation->validateTransactionDateTime(
                $data['transaction_date'] ?? null,
                $data['transaction_time'] ?? null,
                false
            );
            $ocrMeta = $upiValidation->extractOcrAuditMetadata(
                $data,
                $utr,
                $txMeta['transaction_date'],
                $txMeta['transaction_time']
            );
        }

        $collectionDate = $upiValidation->validateCollectionDate($data['collection_date'] ?? null);

        $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        if ($idempotencyKey !== null) {
            $existing = DepositCollectionSubmission::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->agent_id !== (int) $agent->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key belongs to another agent.',
                    ]);
                }

                return $existing;
            }
        }

        $screenshotPath = $screenshot !== null
            ? $upiValidation->storeEvidencePhoto($screenshot, 'dep-ss')
            : null;

        $qrConfig = $isCash ? ['upi_id' => null, 'bank_name' => null] : $this->qrService->getBankQrConfig();
        $utrLockAcquired = false;
        $committed = false;
        $returnedExisting = false;

        try {
            if (! $isCash) {
                $utrLockAcquired = $upiValidation->acquireUtrLock($utr);
            }

            $submission = DB::transaction(function () use (
                $agent,
                $deposit,
                $data,
                $amount,
                $paymentMethod,
                $isCash,
                $utr,
                $collectionDate,
                $txMeta,
                $ocrMeta,
                $screenshotPath,
                $qrConfig,
                $idempotencyKey,
                $actor,
                $upiValidation,
                &$returnedExisting
            ): DepositCollectionSubmission {
                $setting = PigmiAgentSetting::where('agent_id', $agent->id)->lockForUpdate()->first();
                if (! $setting || ! $setting->is_pigmi_enabled) {
                    throw ValidationException::withMessages([
                        'agent' => 'Collection permission is not enabled for your account.',
                    ]);
                }

                if ($idempotencyKey !== null) {
                    $existing = DepositCollectionSubmission::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing) {
                        if ((int) $existing->agent_id !== (int) $agent->id) {
                            throw ValidationException::withMessages([
                                'idempotency_key' => 'Idempotency key belongs to another agent.',
                            ]);
                        }
                        $returnedExisting = true;

                        return $existing;
                    }
                }

                if ($isCash && ! $setting->allowsCash()) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Cash collection permission is disabled for your account by Super Admin.',
                    ]);
                }

                if (! $isCash && ! $setting->allowsUpi()) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'UPI collection permission is disabled for your account by Super Admin.',
                    ]);
                }

                $lockedDeposit = Deposit::with(['customer', 'scheme.schemeType', 'collections'])
                    ->where('id', $deposit->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $this->assignmentService->isAgentAuthorizedForDeposit($agent, $lockedDeposit)) {
                    throw ValidationException::withMessages([
                        'deposit_id' => 'You are not authorized to collect payments for this deposit account or scheme.',
                    ]);
                }

                $pendingAmount = round((float) DepositCollectionSubmission::where('deposit_id', $lockedDeposit->id)
                    ->where('status', DepositCollectionSubmission::STATUS_PENDING)
                    ->lockForUpdate()
                    ->sum('amount'), 2);
                $summary = $this->formatDepositAccountSummary($lockedDeposit, false, $pendingAmount);
                if (! $summary['allows_collection']) {
                    throw ValidationException::withMessages([
                        'deposit_id' => 'This deposit account does not allow further collections.',
                    ]);
                }

                if (($amount + $summary['pending_verification_amount']) > $summary['outstanding_balance']) {
                    $remainingAllowed = max(0.00, round($summary['outstanding_balance'] - $summary['pending_verification_amount'], 2));
                    $depositKind = $summary['is_one_time'] ? 'one-time' : 'recurring';
                    throw ValidationException::withMessages([
                        'amount' => 'Amount exceeds remaining scheduled balance (₹'.number_format($remainingAllowed, 2).") for this {$depositKind} deposit account.",
                    ]);
                }

                // Enforce unified agent limits across Pigmi & Deposit submissions
                ($this->pigmiService ?? app(PigmiCollectionService::class))
                    ->enforceAgentLimitsLocked($setting, (int) $agent->id, $amount, $collectionDate);

                // Cross-table duplicate UTR check across all collection modules
                if (! $isCash) {
                    $upiValidation->assertUniqueUtrAcrossModules($utr);
                }

                $mode = strtoupper(trim((string) ($data['collection_mode'] ?? DepositCollectionSubmission::MODE_CURRENT)));
                $allowedModes = [
                    DepositCollectionSubmission::MODE_CURRENT,
                    DepositCollectionSubmission::MODE_OVERDUE,
                    DepositCollectionSubmission::MODE_ADVANCE,
                    DepositCollectionSubmission::MODE_PARTIAL,
                    DepositCollectionSubmission::MODE_MULTIPLE,
                    DepositCollectionSubmission::MODE_ONE_TIME,
                ];
                if (! in_array($mode, $allowedModes, true)) {
                    $mode = DepositCollectionSubmission::MODE_CURRENT;
                }

                $submission = null;
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $collectionNumber = 'DCS-'.Carbon::now(UpiPaymentValidationService::TIMEZONE)->format('Ymd').'-'.Str::upper(Str::random(6));
                    try {
                        $submission = DB::transaction(fn () => DepositCollectionSubmission::create([
                            'collection_number' => $collectionNumber,
                            'deposit_id' => $lockedDeposit->id,
                            'deposit_scheme_id' => $lockedDeposit->deposit_scheme_id,
                            'customer_id' => $lockedDeposit->customer_id,
                            'agent_id' => $agent->id,
                            'branch_id' => $lockedDeposit->branch_id ?? $agent->branch_id,
                            'amount' => $amount,
                            'penalty_amount' => max(0.00, round((float) ($data['penalty_amount'] ?? 0), 2)),
                            'collection_date' => $collectionDate,
                            'transaction_date' => $txMeta['transaction_date'],
                            'transaction_time' => $txMeta['transaction_time'],
                            'transaction_at' => $txMeta['transaction_at'],
                            'payment_method' => $paymentMethod,
                            'utr_number' => $utr,
                            'active_utr_key' => $isCash ? null : $utr,
                            'screenshot_path' => $screenshotPath,
                            'ocr_capture_used' => $ocrMeta['ocr_capture_used'],
                            'ocr_raw_utr' => $ocrMeta['ocr_raw_utr'],
                            'ocr_raw_date' => $ocrMeta['ocr_raw_date'],
                            'ocr_raw_time' => $ocrMeta['ocr_raw_time'],
                            'ocr_corrected' => $ocrMeta['ocr_corrected'],
                            'ocr_correction_fields' => $ocrMeta['ocr_correction_fields'],
                            'ocr_warnings' => $ocrMeta['ocr_warnings'],
                            'qr_upi_id' => $qrConfig['upi_id'] ?: null,
                            'qr_bank_name' => $qrConfig['bank_name'] ?: null,
                            'collection_mode' => $mode,
                            'installment_count' => max(1, (int) ($data['installment_count'] ?? 1)),
                            'status' => DepositCollectionSubmission::STATUS_PENDING,
                            'remarks' => isset($data['remarks']) && trim((string) $data['remarks']) !== '' ? trim((string) $data['remarks']) : null,
                            'idempotency_key' => $idempotencyKey,
                            'created_by' => $actor?->id,
                        ]));
                        break;
                    } catch (QueryException $e) {
                        if ($this->isUniqueViolationFor($e, ['collection_number']) && $attempt < 4) {
                            continue;
                        }
                        throw $e;
                    }
                }

                AuditLog::record(
                    event: 'deposit_collection_submitted',
                    description: "Agent [{$agent->name}] submitted {$paymentMethod} collection [{$submission->collection_number}] for Deposit [{$lockedDeposit->deposit_number}] of ₹".number_format($amount, 2).'.',
                    auditable: $submission,
                    newValues: $submission->only([
                        'collection_number', 'deposit_id', 'deposit_scheme_id', 'customer_id', 'agent_id',
                        'amount', 'payment_method', 'utr_number', 'transaction_date', 'transaction_time',
                        'ocr_capture_used', 'ocr_corrected', 'status',
                    ]),
                    amount: $amount,
                    branchId: $submission->branch_id,
                    user: $actor
                );

                if ($ocrMeta['ocr_corrected']) {
                    AuditLog::record(
                        event: 'deposit_collection_ocr_corrected',
                        description: "Agent [{$agent->name}] manually corrected OCR fields (".implode(', ', $ocrMeta['ocr_correction_fields']).") on deposit collection [{$submission->collection_number}].",
                        auditable: $submission,
                        oldValues: [
                            'utr_number' => $ocrMeta['ocr_raw_utr'],
                            'transaction_date' => $ocrMeta['ocr_raw_date'],
                            'transaction_time' => $ocrMeta['ocr_raw_time'],
                        ],
                        newValues: [
                            'utr_number' => $utr,
                            'transaction_date' => $txMeta['transaction_date'],
                            'transaction_time' => $txMeta['transaction_time'],
                            'corrected_fields' => $ocrMeta['ocr_correction_fields'],
                        ],
                        amount: $amount,
                        branchId: $submission->branch_id,
                        user: $actor
                    );
                }

                return $submission;
            });

            $committed = true;

            if ($returnedExisting) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);

                return $submission->fresh(['deposit', 'scheme', 'customer', 'agent']);
            }

            // Only auto-verify UPI payments when complete, unedited OCR capture proof metadata is present.
            $hasCompleteUpiProof = $isOcrCapture
                && $txMeta['transaction_date'] !== null
                && $txMeta['transaction_time'] !== null
                && preg_match('/^\d{12}$/', $utr) === 1
                && ! $ocrMeta['ocr_corrected']
                && empty($ocrMeta['ocr_warnings']);
            $autoVerify = $isCash
                ? (bool) Setting::get('pigmi.auto_verify_cash', true)
                : ($hasCompleteUpiProof && (bool) Setting::get('pigmi.auto_verify_upi', false));

            if ($autoVerify) {
                return $this->verifySubmission(
                    $submission,
                    $actor ?? $agent->user,
                    "Auto-verified {$paymentMethod} deposit collection.",
                    true
                );
            }

            return $submission->fresh(['deposit', 'scheme', 'customer', 'agent']);
        } catch (QueryException $e) {
            if (! $committed) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);
            }
            if ($idempotencyKey !== null && $this->isUniqueViolation($e)) {
                $existing = DepositCollectionSubmission::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if ((int) $existing->agent_id !== (int) $agent->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Idempotency key belongs to another agent.',
                        ]);
                    }

                    return $existing;
                }
            }
            if (! $isCash && $this->isUniqueViolationFor($e, ['active_utr_key', 'utr_number'])) {
                throw ValidationException::withMessages([
                    'utr_number' => "Duplicate UTR '{$utr}': this UPI transaction reference has already been submitted.",
                ]);
            }
            throw $e;
        } catch (\Throwable $e) {
            if (! $committed) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);
            }
            throw $e;
        } finally {
            if ($utrLockAcquired) {
                $upiValidation->releaseUtrLock($utr);
            }
        }
    }

    /**
     * Verify a pending deposit collection submission and post to DepositCollection & CollectionPayment ledgers.
     */
    public function verifySubmission(
        DepositCollectionSubmission $submission,
        User $actor,
        ?string $remarks = null,
        bool $allowAgentSelfVerify = false
    ): DepositCollectionSubmission {
        if (! $allowAgentSelfVerify && ! ($actor->isSuperAdmin() || $actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'You are not authorized to verify deposit collections.',
            ]);
        }

        $verified = DB::transaction(function () use ($submission, $actor, $remarks): DepositCollectionSubmission {
            $locked = DepositCollectionSubmission::where('id', $submission->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVerified()) {
                return $locked->fresh(['deposit', 'scheme', 'customer', 'agent']);
            }

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'status' => "Submission '{$locked->collection_number}' is '{$locked->status}' and cannot be verified.",
                ]);
            }

            $deposit = Deposit::with(['collections', 'scheme'])->where('id', $locked->deposit_id)->lockForUpdate()->firstOrFail();
            if (! $deposit->isActive() && ! $deposit->isMatured()) {
                throw ValidationException::withMessages([
                    'status' => "Deposit '{$deposit->deposit_number}' is '{$deposit->status}', so this collection cannot be verified. Reject it instead.",
                ]);
            }
            $beforePaid = round((float) $deposit->collections()->sum('paid_amount'), 2);
            $remaining = round((float) $locked->amount, 2);
            $allocations = [];

            $paymentMethod = $locked->payment_method === DepositCollectionSubmission::METHOD_CASH
                ? DepositCollection::METHOD_CASH
                : DepositCollection::METHOD_UPI;

            // Allocate across existing unpaid DepositCollection rows in installment order
            $openInstallments = DepositCollection::where('deposit_id', $deposit->id)
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->orderBy('installment_number')
                ->lockForUpdate()
                ->get();

            $penaltyService = app(RdInstallmentPenaltyService::class);
            $isRdDeposit = $penaltyService->isRdDeposit($deposit);
            $remainingPenaltyPayment = max(0.00, round((float) ($locked->penalty_amount ?? 0), 2));

            foreach ($openInstallments as $inst) {
                if ($remaining <= 0) {
                    break;
                }

                $dueLeft = $inst->outstanding_amount;
                if ($dueLeft <= 0) {
                    continue;
                }

                // Evaluate & idempotently assess RD late penalty BEFORE marking installment paid
                $assessedPenalty = null;
                if ($isRdDeposit) {
                    $assessedPenalty = $penaltyService->assessForCollection($inst, $locked->collection_date, $actor);
                }

                $apply = min($remaining, $dueLeft);
                $newPaid = round((float) $inst->paid_amount + $apply, 2);
                $isFullyPaid = $newPaid >= round((float) $inst->due_amount, 2);

                $penaltyAppliedHere = 0.00;
                if ($assessedPenalty !== null && $remainingPenaltyPayment > 0) {
                    $outstandingPen = (float) $assessedPenalty->outstanding_penalty;
                    if ($outstandingPen > 0) {
                        $penaltyAppliedHere = min($remainingPenaltyPayment, $outstandingPen);
                        $penaltyService->recordPenaltyPayment(
                            penalty: $assessedPenalty,
                            amount: $penaltyAppliedHere,
                            actor: $actor,
                            paymentReference: $locked->utr_number ?: $locked->collection_number,
                            voucherNumber: $locked->receipt_number ?: $locked->collection_number,
                            paymentDate: $locked->collection_date
                        );
                        $remainingPenaltyPayment = round($remainingPenaltyPayment - $penaltyAppliedHere, 2);
                    }
                }

                $payment = CollectionPayment::create([
                    'deposit_collection_id' => $inst->id,
                    'deposit_id' => $deposit->id,
                    'customer_id' => $deposit->customer_id,
                    'branch_id' => $deposit->branch_id,
                    'agent_id' => $locked->agent_id,
                    'amount' => $apply,
                    'penalty_amount' => $penaltyAppliedHere,
                    'payment_date' => $locked->collection_date->toDateString(),
                    'payment_method' => $paymentMethod,
                    'reference_number' => $locked->utr_number,
                    'collected_by' => $actor->id,
                    'notes' => "Verified submission {$locked->collection_number}",
                ]);

                $inst->update([
                    'paid_amount' => $newPaid,
                    'collection_date' => $locked->collection_date->toDateString(),
                    'payment_method' => $paymentMethod,
                    'reference_number' => $locked->utr_number,
                    'collected_by' => $actor->id,
                    'status' => $isFullyPaid ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_PARTIAL,
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                    'verification_status' => DepositCollection::VERIFY_VERIFIED,
                    'verification_remarks' => $remarks,
                ]);

                $allocations[] = [
                    'deposit_collection_id' => $inst->id,
                    'collection_payment_id' => $payment->id,
                    'amount' => $apply,
                    'created_installment' => false,
                ];

                $remaining = round($remaining - $apply, 2);
            }

            // If advance / multiple amount remains, create subsequent DepositCollection installment(s)
            $lastInstNum = (int) DepositCollection::where('deposit_id', $deposit->id)->max('installment_number');
            $lastDueDate = DepositCollection::where('deposit_id', $deposit->id)->max('due_date');
            $cursorDate = $lastDueDate ? Carbon::parse($lastDueDate) : ($deposit->start_date ? Carbon::parse($deposit->start_date) : Carbon::today());
            $installmentDueAmount = max(1.00, round((float) $deposit->amount, 2));
            $frequency = strtoupper((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: 'MONTHLY'));
            $isOneTime = in_array($frequency, ['ONE_TIME', 'LUMP_SUM', 'ONETIME', 'SINGLE'], true)
                || (in_array(strtoupper((string) ($deposit->deposit_type ?? '')), ['FD', 'MIS', 'DOUBLE'], true) && $frequency === 'ONE_TIME');
            $totalInstallments = $this->estimateTotalInstallments($deposit, $frequency, $isOneTime);
            $existingInstallmentCount = (int) DepositCollection::where('deposit_id', $deposit->id)->count();
            $maxNewInstallments = max(0, $totalInstallments - $existingInstallmentCount);
            $sourcingAgentId = $deposit->agent_id ?? $locked->agent_id;
            $createdIterations = 0;

            while ($remaining > 0) {
                if ($createdIterations >= $maxNewInstallments || $createdIterations >= 1200) {
                    throw ValidationException::withMessages([
                        'amount' => 'Amount exceeds remaining scheduled installments through maturity for this deposit account.',
                    ]);
                }

                $createdIterations++;
                $lastInstNum++;
                $cursorDate = $this->advanceDateByFrequency($cursorDate, $frequency);
                $apply = min($remaining, $installmentDueAmount);
                $isFullyPaid = $apply >= $installmentDueAmount;

                // Create as DUE first so updating to PAID triggers DepositCollection::updated commission logic
                $attributes = [
                    'deposit_id' => $deposit->id,
                    'customer_id' => $deposit->customer_id,
                    'branch_id' => $deposit->branch_id,
                    'agent_id' => $sourcingAgentId,
                    'installment_number' => $lastInstNum,
                    'due_date' => $cursorDate->toDateString(),
                    'due_amount' => $installmentDueAmount,
                    'paid_amount' => 0.00,
                    'status' => DepositCollection::STATUS_DUE,
                    'verification_status' => DepositCollection::VERIFY_UNVERIFIED,
                    'notes' => "Advance installment via submission {$locked->collection_number} (collected by agent #{$locked->agent_id})",
                ];

                // A reversed advance leaves a soft-deleted row still holding this installment number.
                $newInst = DepositCollection::onlyTrashed()
                    ->where('deposit_id', $deposit->id)
                    ->where('installment_number', $lastInstNum)
                    ->lockForUpdate()
                    ->first();

                if ($newInst) {
                    $newInst->restore();
                    $newInst->update($attributes);
                } else {
                    $newInst = DepositCollection::create($attributes);
                }

                $payment = CollectionPayment::create([
                    'deposit_collection_id' => $newInst->id,
                    'deposit_id' => $deposit->id,
                    'customer_id' => $deposit->customer_id,
                    'branch_id' => $deposit->branch_id,
                    'agent_id' => $locked->agent_id,
                    'amount' => $apply,
                    'payment_date' => $locked->collection_date->toDateString(),
                    'payment_method' => $paymentMethod,
                    'reference_number' => $locked->utr_number,
                    'collected_by' => $actor->id,
                    'notes' => "Advance/Verified submission {$locked->collection_number}",
                ]);

                $newInst->update([
                    'paid_amount' => $apply,
                    'collection_date' => $locked->collection_date->toDateString(),
                    'payment_method' => $paymentMethod,
                    'reference_number' => $locked->utr_number,
                    'collected_by' => $actor->id,
                    'status' => $isFullyPaid ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_PARTIAL,
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                    'verification_status' => DepositCollection::VERIFY_VERIFIED,
                    'verification_remarks' => $remarks,
                ]);

                $allocations[] = [
                    'deposit_collection_id' => $newInst->id,
                    'collection_payment_id' => $payment->id,
                    'amount' => $apply,
                    'created_installment' => true,
                ];

                $remaining = round($remaining - $apply, 2);
            }

            $afterPaid = round($beforePaid + (float) $locked->amount, 2);
            $receiptNumber = $locked->receipt_number ?: ('RCPT-DEP-'.now()->format('Ymd').'-'.str_pad((string) $locked->id, 5, '0', STR_PAD_LEFT));

            $locked->update([
                'status' => DepositCollectionSubmission::STATUS_VERIFIED,
                'receipt_number' => $receiptNumber,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_remarks' => $remarks,
                'ledger_before_balance' => $beforePaid,
                'ledger_after_balance' => $afterPaid,
                'allocation_summary' => $allocations,
            ]);

            $this->syncLinkedPigmiAccountBalance($deposit, $locked->collection_date?->toDateString());

            AuditLog::record(
                event: 'deposit_collection_verified',
                description: "Verified deposit collection [{$locked->collection_number}] for Deposit [{$deposit->deposit_number}] of ₹".number_format((float) $locked->amount, 2).". Receipt: {$receiptNumber}.",
                auditable: $locked,
                oldValues: ['status' => DepositCollectionSubmission::STATUS_PENDING],
                newValues: [
                    'status' => DepositCollectionSubmission::STATUS_VERIFIED,
                    'receipt_number' => $receiptNumber,
                    'utr_number' => $locked->utr_number,
                    'transaction_date' => $locked->transaction_date?->toDateString(),
                    'transaction_time' => $locked->transaction_time,
                    'ocr_corrected' => (bool) $locked->ocr_corrected,
                    'verification_remarks' => $remarks ? trim($remarks) : null,
                ],
                amount: (float) $locked->amount,
                branchId: $locked->branch_id,
                user: $actor
            );

            return $locked->fresh(['deposit', 'scheme', 'customer', 'agent', 'verifiedBy']);
        });

        $this->notifyAgentOutcome($verified, 'verified', $actor);

        try {
            app(MailDeliveryService::class)->sendDepositCollectionReceipt(
                submission: $verified,
                triggerType: MailDeliveryLog::TRIGGER_AUTO,
                actor: $actor,
                respectToggle: true,
            );
        } catch (\Throwable $e) {
            Log::warning("Deposit collection receipt email error [{$verified->collection_number}]: {$e->getMessage()}");
        }

        if ($verified->deposit) {
            try {
                app(PromotionTargetService::class)->recordContributionForDeposit($verified->deposit->fresh(), $actor);
            } catch (\Throwable $e) {
                Log::warning("Promotion contribution sync error on collection verify [{$verified->collection_number}]: {$e->getMessage()}");
            }
        }

        return $verified;
    }

    public function rejectSubmission(DepositCollectionSubmission $submission, User $actor, string $reason): DepositCollectionSubmission
    {
        if (! ($actor->isSuperAdmin() || $actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'Only authorized administrators can reject deposit collections.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'A rejection reason is required.',
            ]);
        }

        $rejected = DB::transaction(function () use ($submission, $actor, $cleanReason): DepositCollectionSubmission {
            $locked = DepositCollectionSubmission::where('id', $submission->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'status' => "Submission '{$locked->collection_number}' is '{$locked->status}' and cannot be rejected.",
                ]);
            }

            $locked->update([
                'status' => DepositCollectionSubmission::STATUS_REJECTED,
                'rejection_reason' => $cleanReason,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'active_utr_key' => null,
            ]);

            AuditLog::record(
                event: 'deposit_collection_rejected',
                description: "Rejected deposit collection [{$locked->collection_number}] for ₹".number_format((float) $locked->amount, 2).". Reason: {$cleanReason}.",
                auditable: $locked,
                oldValues: ['status' => DepositCollectionSubmission::STATUS_PENDING],
                newValues: ['status' => DepositCollectionSubmission::STATUS_REJECTED, 'rejection_reason' => $cleanReason],
                amount: (float) $locked->amount,
                branchId: $locked->branch_id,
                user: $actor
            );

            return $locked->fresh(['deposit', 'scheme', 'customer', 'agent', 'rejectedBy']);
        });

        $this->notifyAgentOutcome($rejected, 'rejected', $actor);

        return $rejected;
    }

    public function reverseSubmission(DepositCollectionSubmission $submission, User $actor, string $reason): DepositCollectionSubmission
    {
        if (! ($actor->isSuperAdmin() || $actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'Only authorized administrators can reverse verified deposit collections.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reversal_reason' => 'A reversal reason is required.',
            ]);
        }

        $reversed = DB::transaction(function () use ($submission, $actor, $cleanReason): DepositCollectionSubmission {
            $locked = DepositCollectionSubmission::where('id', $submission->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isVerified()) {
                throw ValidationException::withMessages([
                    'status' => "Only VERIFIED submissions can be reversed. Current status: '{$locked->status}'.",
                ]);
            }

            $deposit = Deposit::whereKey($locked->deposit_id)->lockForUpdate()->firstOrFail();
            if ($deposit->status === Deposit::STATUS_CLOSED) {
                throw ValidationException::withMessages([
                    'status' => "Deposit '{$deposit->deposit_number}' is CLOSED and already settled, so its collections cannot be reversed.",
                ]);
            }

            $allocations = is_array($locked->allocation_summary) ? $locked->allocation_summary : [];
            $affectedCollectionIds = [];
            $affectedPaymentIds = [];
            foreach ($allocations as $alloc) {
                if (! empty($alloc['deposit_collection_id'])) {
                    $affectedCollectionIds[] = (int) $alloc['deposit_collection_id'];
                }
                if (! empty($alloc['collection_payment_id'])) {
                    $affectedPaymentIds[] = (int) $alloc['collection_payment_id'];
                }
            }
            $affectedCollectionIds = array_values(array_unique($affectedCollectionIds));
            $affectedPaymentIds = array_values(array_unique($affectedPaymentIds));

            // Identify installments that will lose PAID status (or be deleted) so their commissions are reversed.
            $revertedPaidCollectionIds = [];
            $lockedInstallments = collect();
            if ($affectedCollectionIds !== []) {
                $lockedInstallments = DepositCollection::whereIn('id', $affectedCollectionIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($allocations as $alloc) {
                    $instId = (int) ($alloc['deposit_collection_id'] ?? 0);
                    $inst = $lockedInstallments->get($instId);
                    if (! $inst) {
                        continue;
                    }
                    $newPaid = max(0.00, round((float) $inst->paid_amount - (float) ($alloc['amount'] ?? 0), 2));
                    $willLosePaid = $newPaid <= 0 || $newPaid < round((float) $inst->due_amount, 2) || ! empty($alloc['created_installment']);
                    if ($willLosePaid) {
                        $revertedPaidCollectionIds[] = $instId;
                    }
                }
                $revertedPaidCollectionIds = array_values(array_unique($revertedPaidCollectionIds));
            }

            if ($revertedPaidCollectionIds !== [] || $affectedPaymentIds !== []) {
                $commissions = Commission::where('status', '!=', Commission::STATUS_REJECTED)
                    ->where(function ($q) use ($revertedPaidCollectionIds, $affectedPaymentIds): void {
                        if ($revertedPaidCollectionIds !== []) {
                            $q->whereIn('deposit_collection_id', $revertedPaidCollectionIds);
                        }
                        if ($affectedPaymentIds !== []) {
                            $q->orWhereIn('collection_payment_id', $affectedPaymentIds);
                        }
                    })
                    ->lockForUpdate()
                    ->get();

                $hasPaidCommission = $commissions->contains(fn (Commission $c): bool => $c->isPaid());
                if ($hasPaidCommission) {
                    throw ValidationException::withMessages([
                        'status' => 'Cannot reverse this submission because one or more generated commissions have already been PAID.',
                    ]);
                }

                // Rows scheduled when the deposit was opened were only linked to the installment by this
                // payment. Unlink them so they stay scheduled instead of being generated a second time.
                $scheduledIds = CommissionRankAllocation::whereIn('commission_ledger_id', $commissions->pluck('id'))
                    ->where('source_type', CommissionRankAllocation::SOURCE_DEPOSIT)
                    ->pluck('commission_ledger_id');
                Commission::whereKey($scheduledIds)->update(['deposit_collection_id' => null]);
                $commissions = $commissions->reject(fn (Commission $c): bool => $scheduledIds->contains($c->id));

                $reversedAt = now();
                foreach ($commissions as $comm) {
                    if (! in_array($comm->status, [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE], true)) {
                        continue;
                    }

                    $oldStatus = $comm->status;
                    $rejectionReason = "Collection [{$locked->collection_number}] reversed: {$cleanReason}";

                    $comm->update([
                        'status' => Commission::STATUS_REJECTED,
                        'rejected_by' => $actor->id,
                        'rejected_at' => $reversedAt,
                        'rejection_reason' => $rejectionReason,
                    ]);

                    CommissionRankAllocation::where('commission_ledger_id', $comm->id)
                        ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                        ->update([
                            'status' => CommissionRankAllocation::STATUS_REVERSED,
                            'active_unique_key' => null,
                        ]);

                    AuditLog::record(
                        event: 'deposit_collection_commission_reversed',
                        description: ($comm->isGap() ? 'Gap commission' : 'Commission')." [{$comm->commission_number}] reversed due to reversal of deposit collection [{$locked->collection_number}]. Reason: {$cleanReason}.",
                        auditable: $comm,
                        oldValues: ['status' => $oldStatus],
                        newValues: [
                            'status' => Commission::STATUS_REJECTED,
                            'is_gap' => (bool) $comm->is_gap,
                            'allocation_type' => $comm->allocation_type,
                            'rejection_reason' => $rejectionReason,
                            'rejected_by' => $actor->id,
                            'rejected_at' => $reversedAt->toDateTimeString(),
                        ],
                        amount: (float) $comm->commission_amount,
                        branchId: $locked->branch_id,
                        user: $actor
                    );
                }
            }

            $today = Carbon::today();
            foreach ($allocations as $alloc) {
                if (! empty($alloc['collection_payment_id'])) {
                    $payment = CollectionPayment::find((int) $alloc['collection_payment_id']);
                    if ($payment && (float) $payment->penalty_amount > 0) {
                        app(RdInstallmentPenaltyService::class)->reversePenaltyPayment(
                            (int) $payment->deposit_collection_id,
                            (string) $payment->penalty_amount,
                            $actor,
                            "Collection [{$locked->collection_number}] reversed: {$cleanReason}"
                        );
                    }
                    $payment?->delete();
                }

                if (! empty($alloc['deposit_collection_id'])) {
                    $inst = $lockedInstallments->get((int) $alloc['deposit_collection_id'])
                        ?? DepositCollection::where('id', (int) $alloc['deposit_collection_id'])->lockForUpdate()->first();
                    if (! $inst) {
                        continue;
                    }

                    $newPaid = max(0.00, round((float) $inst->paid_amount - (float) ($alloc['amount'] ?? 0), 2));
                    $hasRemainingPayments = CollectionPayment::where('deposit_collection_id', $inst->id)->exists();

                    if ($newPaid <= 0 && ! $hasRemainingPayments) {
                        if (! empty($alloc['created_installment'])) {
                            $inst->update([
                                'paid_amount' => 0.00,
                                'status' => DepositCollection::STATUS_CANCELLED,
                                'collection_date' => null,
                                'payment_method' => null,
                                'reference_number' => null,
                                'collected_by' => null,
                                'verified_by' => null,
                                'verified_at' => null,
                                'verification_status' => DepositCollection::VERIFY_UNVERIFIED,
                                'verification_remarks' => null,
                            ]);
                            $inst->delete();
                        } else {
                            $revertedStatus = ($inst->due_date && $inst->due_date->lt($today))
                                ? DepositCollection::STATUS_OVERDUE
                                : DepositCollection::STATUS_DUE;
                            $inst->update([
                                'paid_amount' => 0.00,
                                'status' => $revertedStatus,
                                'collection_date' => null,
                                'payment_method' => null,
                                'reference_number' => null,
                                'collected_by' => null,
                                'verified_by' => null,
                                'verified_at' => null,
                                'verification_status' => DepositCollection::VERIFY_UNVERIFIED,
                                'verification_remarks' => null,
                            ]);
                        }
                    } else {
                        $latestRemaining = CollectionPayment::where('deposit_collection_id', $inst->id)->latest('id')->first();
                        $updates = [
                            'paid_amount' => $newPaid,
                            'status' => $newPaid <= 0
                                ? (($inst->due_date && $inst->due_date->lt($today)) ? DepositCollection::STATUS_OVERDUE : DepositCollection::STATUS_DUE)
                                : DepositCollection::STATUS_PARTIAL,
                        ];
                        if ($locked->utr_number && strtoupper((string) $inst->reference_number) === strtoupper((string) $locked->utr_number)) {
                            $updates['reference_number'] = $latestRemaining?->reference_number;
                            $updates['collection_date'] = $latestRemaining?->payment_date?->toDateString();
                            $updates['payment_method'] = $latestRemaining?->payment_method;
                        }
                        $inst->update($updates);
                    }
                }
            }

            $locked->update([
                'status' => DepositCollectionSubmission::STATUS_REVERSED,
                'reversal_reason' => $cleanReason,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'active_utr_key' => null,
            ]);

            $this->syncLinkedPigmiAccountBalance($deposit);

            AuditLog::record(
                event: 'deposit_collection_reversed',
                description: "Reversed deposit collection [{$locked->collection_number}] for ₹".number_format((float) $locked->amount, 2).". Reason: {$cleanReason}.",
                auditable: $locked,
                oldValues: ['status' => DepositCollectionSubmission::STATUS_VERIFIED],
                newValues: ['status' => DepositCollectionSubmission::STATUS_REVERSED, 'reversal_reason' => $cleanReason],
                amount: (float) $locked->amount,
                branchId: $locked->branch_id,
                user: $actor
            );

            return $locked->fresh(['deposit', 'scheme', 'customer', 'agent', 'reversedBy']);
        });

        if ($reversed->deposit) {
            try {
                app(PromotionTargetService::class)->recordContributionForDeposit($reversed->deposit->fresh(), $actor, false);
            } catch (\Throwable $e) {
                Log::warning("Promotion contribution refresh error on collection reverse [{$reversed->collection_number}]: {$e->getMessage()}");
            }
        }

        $this->notifyAgentOutcome($reversed, 'reversed', $actor);

        return $reversed;
    }

    public function formatSubmission(DepositCollectionSubmission $s): array
    {
        $s->loadMissing(['deposit', 'scheme', 'customer', 'agent']);

        return [
            'id' => (int) $s->id,
            'collection_number' => (string) $s->collection_number,
            'receipt_number' => $s->receipt_number,
            'deposit_id' => (int) $s->deposit_id,
            'deposit_number' => (string) ($s->deposit?->deposit_number ?? ''),
            'deposit_scheme_id' => (int) $s->deposit_scheme_id,
            'scheme_name' => (string) ($s->scheme?->name ?? 'Deposit'),
            'customer_id' => (int) $s->customer_id,
            'customer_name' => (string) ($s->customer?->name ?? 'Customer'),
            'customer_number' => (string) ($s->customer?->customer_number ?? ''),
            'agent_id' => (int) $s->agent_id,
            'agent_name' => (string) ($s->agent?->name ?? ''),
            'amount' => round((float) $s->amount, 2),
            'penalty_amount' => round((float) ($s->penalty_amount ?? 0), 2),
            'collection_date' => $s->collection_date?->toDateString(),
            'transaction_date' => $s->transaction_date?->toDateString(),
            'transaction_time' => $s->transaction_time,
            'transaction_at' => $s->transaction_at?->copy()->timezone(UpiPaymentValidationService::TIMEZONE)->toIso8601String(),
            'payment_method' => (string) $s->payment_method,
            'utr_number' => (string) ($s->utr_number ?? ''),
            'screenshot_url' => $s->signed_evidence_url,
            'ocr_capture_used' => (bool) $s->ocr_capture_used,
            'ocr_corrected' => (bool) $s->ocr_corrected,
            'collection_mode' => (string) $s->collection_mode,
            'status' => (string) $s->status,
            'remarks' => $s->remarks,
            'rejection_reason' => $s->rejection_reason,
            'reversal_reason' => $s->reversal_reason,
            'verified_at' => $s->verified_at?->toISOString(),
            'created_at' => $s->created_at?->toISOString(),
        ];
    }

    public function estimateTotalInstallments(Deposit $deposit, string $frequency, bool $isOneTime): int
    {
        if ($isOneTime) {
            return 1;
        }

        $tenure = max(1, (int) ($deposit->tenure ?? 12));
        $unit = strtoupper(trim((string) ($deposit->tenure_unit ?? 'MONTHS')));
        $freq = strtoupper(trim($frequency));

        $months = match ($unit) {
            'YEARS', 'YEAR' => $tenure * 12,
            'WEEKS', 'WEEK' => max(1, (int) round(($tenure * 7) / 30.4167)),
            'DAYS', 'DAY' => max(1, (int) ceil($tenure / 30)),
            default => $tenure,
        };

        return match ($freq) {
            'DAILY' => match ($unit) {
                'DAYS', 'DAY' => $tenure,
                'WEEKS', 'WEEK' => $tenure * 7,
                'YEARS', 'YEAR' => $tenure * 365,
                default => max(1, (int) round($tenure * (365.0 / 12.0))),
            },
            'WEEKLY' => match ($unit) {
                'WEEKS', 'WEEK' => $tenure,
                'DAYS', 'DAY' => max(1, (int) ceil($tenure / 7)),
                'YEARS', 'YEAR' => $tenure * 52,
                default => (int) ceil($months * 4.33),
            },
            'QUARTERLY' => max(1, (int) ceil($months / 3)),
            'HALF_YEARLY', 'HALF-YEARLY' => max(1, (int) ceil($months / 6)),
            'YEARLY', 'ANNUAL' => match ($unit) {
                'YEARS', 'YEAR' => $tenure,
                default => max(1, (int) ceil($months / 12)),
            },
            default => $months,
        };
    }

    /**
     * Keep linked PigmiCustomerAccount totals synchronized when a DD deposit
     * collection submission is verified or reversed via the Deposit module.
     */
    private function syncLinkedPigmiAccountBalance(Deposit $deposit, ?string $collectionDate = null): void
    {
        $deposit->loadMissing('scheme');
        $type = strtoupper((string) ($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: ''));
        $freq = strtoupper((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: ''));
        if (! DepositScheme::isDailyDepositType($type) && $freq !== DepositScheme::FREQ_DAILY) {
            return;
        }

        $account = PigmiCustomerAccount::where('deposit_id', $deposit->id)->lockForUpdate()->first();
        if (! $account) {
            return;
        }

        $totalPaid = round((float) DepositCollection::where('deposit_id', $deposit->id)->sum('paid_amount'), 2);
        $targetAmount = (float) $account->target_amount;
        $outstanding = $targetAmount > 0 ? max(0.00, round($targetAmount - $totalPaid, 2)) : 0.00;
        $updates = [
            'total_verified_deposits' => $totalPaid,
            'outstanding_balance' => $outstanding,
        ];
        if ($collectionDate !== null && $collectionDate !== '') {
            $updates['last_collection_date'] = $collectionDate;
        }
        $account->update($updates);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    /**
     * @param  string[]  $columns
     */
    private function isUniqueViolationFor(QueryException $e, array $columns): bool
    {
        if (! $this->isUniqueViolation($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());
        foreach ($columns as $column) {
            if (str_contains($message, strtolower($column))) {
                return true;
            }
        }

        return false;
    }

    private function advanceDateByFrequency(Carbon $date, string $frequency): Carbon
    {
        return match ($frequency) {
            'DAILY' => $date->copy()->addDay(),
            'WEEKLY' => $date->copy()->addWeek(),
            'QUARTERLY' => $date->copy()->addMonthsNoOverflow(3),
            'HALF_YEARLY', 'HALF-YEARLY' => $date->copy()->addMonthsNoOverflow(6),
            'YEARLY', 'ANNUAL' => $date->copy()->addYearsNoOverflow(1),
            default => $date->copy()->addMonthsNoOverflow(1),
        };
    }

    private function notifyAgentOutcome(DepositCollectionSubmission $submission, string $outcome, ?User $actor = null): void
    {
        try {
            $agent = $submission->agent;
            if (! $agent) {
                return;
            }
            $amt = number_format((float) $submission->amount, 2);
            $custName = $submission->customer?->name ?? 'Customer';
            $schemeName = $submission->scheme?->name ?? 'Deposit';

            $depositLinkRoute = "/pigmi/deposits/{$submission->deposit_id}";
            $notificationData = [
                'deposit_id' => (int) $submission->deposit_id,
                'submission_id' => (int) $submission->id,
            ];

            if ($outcome === 'verified') {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'deposit_collection_verified',
                    title: "{$schemeName} Payment Verified (₹{$amt})",
                    body: "Collection #{$submission->collection_number} for {$custName} has been verified. Receipt #{$submission->receipt_number}.",
                    entityType: DepositCollectionSubmission::class,
                    entityId: $submission->id,
                    linkRoute: $depositLinkRoute,
                    meta: DepositCollectionSubmission::STATUS_VERIFIED,
                    data: $notificationData,
                    performedBy: $actor
                );
            } elseif ($outcome === 'reversed') {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'deposit_collection_reversed',
                    title: "{$schemeName} Payment Reversed (₹{$amt})",
                    body: "Collection #{$submission->collection_number} for {$custName} was reversed: {$submission->reversal_reason}",
                    entityType: DepositCollectionSubmission::class,
                    entityId: $submission->id,
                    linkRoute: $depositLinkRoute,
                    meta: DepositCollectionSubmission::STATUS_REVERSED,
                    data: $notificationData,
                    performedBy: $actor
                );
            } else {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'deposit_collection_rejected',
                    title: "{$schemeName} Payment Rejected (₹{$amt})",
                    body: "Collection #{$submission->collection_number} for {$custName} was rejected: {$submission->rejection_reason}",
                    entityType: DepositCollectionSubmission::class,
                    entityId: $submission->id,
                    linkRoute: $depositLinkRoute,
                    meta: DepositCollectionSubmission::STATUS_REJECTED,
                    data: $notificationData,
                    performedBy: $actor
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Deposit submission notification error [{$submission->collection_number}]: ".$e->getMessage());
        }
    }
}
