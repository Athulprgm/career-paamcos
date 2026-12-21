<?php

namespace App\Models;

use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class PigmiCollection extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pigmi_collections';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_VERIFIED = 'VERIFIED';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_REVERSED = 'REVERSED';

    public const PAYMENT_METHOD_UPI_QR = 'UPI_QR';

    public const PAYMENT_METHOD_CASH = 'CASH';

    public static function normalizePaymentMethod(?string $method): string
    {
        $upper = strtoupper(trim((string) $method));
        if ($upper === self::PAYMENT_METHOD_CASH) {
            return self::PAYMENT_METHOD_CASH;
        }

        return self::PAYMENT_METHOD_UPI_QR;
    }

    protected $fillable = [
        'collection_number',
        'receipt_number',
        'pigmi_customer_account_id',
        'customer_id',
        'agent_id',
        'branch_id',
        'amount',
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
        'status',
        'remarks',
        'verification_remarks',
        'rejection_reason',
        'verified_by',
        'verified_at',
        'rejected_by',
        'rejected_at',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
        'ledger_before_balance',
        'ledger_after_balance',
        'idempotency_key',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'collection_date' => 'date',
        'transaction_date' => 'date',
        'transaction_at' => 'datetime',
        'ocr_capture_used' => 'boolean',
        'ocr_corrected' => 'boolean',
        'ocr_correction_fields' => 'array',
        'ocr_warnings' => 'array',
        'verified_at' => 'datetime',
        'rejected_at' => 'datetime',
        'reversed_at' => 'datetime',
        'ledger_before_balance' => 'decimal:2',
        'ledger_after_balance' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (PigmiCollection $collection): void {
            if (empty($collection->collection_number)) {
                $collection->collection_number = app(NumberingService::class)->generateNext('pigmi_collection');
            }
            if (! empty($collection->utr_number)) {
                $normalizedUtr = strtoupper(trim((string) $collection->utr_number));
                $collection->utr_number = $normalizedUtr;
                $isCash = strtoupper((string) ($collection->payment_method ?? '')) === self::PAYMENT_METHOD_CASH;
                if (! $isCash && ($collection->status ?? self::STATUS_PENDING) !== self::STATUS_REJECTED && empty($collection->active_utr_key)) {
                    $collection->active_utr_key = $normalizedUtr;
                }
            }
        });
    }

    public function pigmiCustomerAccount(): BelongsTo
    {
        return $this->belongsTo(PigmiCustomerAccount::class, 'pigmi_customer_account_id');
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

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(PigmiCustomerLedger::class, 'pigmi_collection_id');
    }

    public function isPending(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_PENDING;
    }

    public function isVerified(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_VERIFIED;
    }

    public function isRejected(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_REJECTED;
    }

    public function getScreenshotUrlAttribute(): ?string
    {
        if (empty($this->screenshot_path)) {
            return null;
        }

        if (Storage::disk('local')->exists($this->screenshot_path)) {
            return route('admin.pigmi.collections.evidence', $this);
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
                'type' => 'pigmi',
                'id' => $this->id,
            ]);
        }

        $relative = ltrim((string) preg_replace('#^/?storage/#', '', $this->screenshot_path), '/');

        return asset('storage/'.$relative);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function (Builder $q) use ($term): void {
            $q->where('collection_number', 'like', "%{$term}%")
                ->orWhere('receipt_number', 'like', "%{$term}%")
                ->orWhere('utr_number', 'like', "%{$term}%")
                ->orWhereHas('customer', function (Builder $cq) use ($term): void {
                    $cq->where('name', 'like', "%{$term}%")
                        ->orWhere('customer_number', 'like', "%{$term}%")
                        ->orWhere('mobile', 'like', "%{$term}%");
                })
                ->orWhereHas('agent', function (Builder $aq) use ($term): void {
                    $aq->where('name', 'like', "%{$term}%")
                        ->orWhere('agent_id', 'like', "%{$term}%");
                });
        });
    }
}
