<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class DepositCollectionSubmission extends Model
{
    use SoftDeletes;

    protected $table = 'deposit_collection_submissions';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_VERIFIED = 'VERIFIED';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_REVERSED = 'REVERSED';

    public const METHOD_UPI_QR = 'UPI_QR';

    public const METHOD_CASH = 'CASH';

    public const MODE_CURRENT = 'CURRENT';

    public const MODE_OVERDUE = 'OVERDUE';

    public const MODE_ADVANCE = 'ADVANCE';

    public const MODE_PARTIAL = 'PARTIAL';

    public const MODE_MULTIPLE = 'MULTIPLE';

    public const MODE_ONE_TIME = 'ONE_TIME';

    protected $fillable = [
        'collection_number',
        'receipt_number',
        'deposit_id',
        'deposit_scheme_id',
        'customer_id',
        'agent_id',
        'branch_id',
        'amount',
        'penalty_amount',
        'collection_date',
        'transaction_date',
        'transaction_time',
        'transaction_at',
        'payment_method',
        'utr_number',
        'active_utr_key',
        'screenshot_path',
        'ocr_capture_used',
        'ocr_raw_utr',
        'ocr_raw_date',
        'ocr_raw_time',
        'ocr_corrected',
        'ocr_correction_fields',
        'ocr_warnings',
        'qr_upi_id',
        'qr_bank_name',
        'collection_mode',
        'installment_count',
        'status',
        'remarks',
        'verification_remarks',
        'rejection_reason',
        'reversal_reason',
        'verified_by',
        'verified_at',
        'rejected_by',
        'rejected_at',
        'reversed_by',
        'reversed_at',
        'ledger_before_balance',
        'ledger_after_balance',
        'allocation_summary',
        'idempotency_key',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'penalty_amount' => 'decimal:2',
        'collection_date' => 'date',
        'transaction_date' => 'date',
        'transaction_at' => 'datetime',
        'ocr_capture_used' => 'boolean',
        'ocr_corrected' => 'boolean',
        'ocr_correction_fields' => 'array',
        'ocr_warnings' => 'array',
        'installment_count' => 'integer',
        'verified_at' => 'datetime',
        'rejected_at' => 'datetime',
        'reversed_at' => 'datetime',
        'ledger_before_balance' => 'decimal:2',
        'ledger_after_balance' => 'decimal:2',
        'allocation_summary' => 'array',
    ];

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isReversed(): bool
    {
        return $this->status === self::STATUS_REVERSED;
    }

    public function getScreenshotUrlAttribute(): ?string
    {
        if (empty($this->screenshot_path)) {
            return null;
        }

        if (Storage::disk('local')->exists($this->screenshot_path)) {
            return route('admin.pigmi.deposit-submissions.evidence', $this);
        }

        $relative = ltrim((string) preg_replace('#^/?storage/#', '', $this->screenshot_path), '/');

        return asset('storage/'.$relative);
    }

    public function getSignedEvidenceUrlAttribute(): ?string
    {
        if (empty($this->screenshot_path)) {
            return null;
        }

        if (Storage::disk('local')->exists($this->screenshot_path)) {
            return URL::temporarySignedRoute('pigmi.signed.evidence', now()->addMinutes(60), [
                'type' => 'deposit',
                'id' => $this->id,
            ]);
        }

        $relative = ltrim((string) preg_replace('#^/?storage/#', '', $this->screenshot_path), '/');

        return asset('storage/'.$relative);
    }
}
