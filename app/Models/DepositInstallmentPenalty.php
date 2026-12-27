<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepositInstallmentPenalty extends Model
{
    use HasFactory;

    protected $table = 'deposit_installment_penalties';

    public const STATUS_ASSESSED = 'ASSESSED';

    public const STATUS_PARTIALLY_PAID = 'PARTIALLY_PAID';

    public const STATUS_PAID = 'PAID';

    public const STATUS_WAIVED = 'WAIVED';

    public const STATUS_REVERSED = 'REVERSED';

    protected $fillable = [
        'penalty_number',
        'deposit_id',
        'deposit_collection_id',
        'customer_id',
        'branch_id',
        'policy_id',
        'policy_version',
        'installment_number',
        'due_date',
        'grace_end_date',
        'assessed_date',
        'days_overdue',
        'base_shortfall_amount',
        'penalty_percent',
        'penalty_amount',
        'paid_penalty_amount',
        'waived_amount',
        'status',
        'active_collection_key',
        'waived_by',
        'waived_at',
        'waiver_reason',
        'paid_at',
        'payment_reference',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'policy_version' => 'integer',
            'installment_number' => 'integer',
            'due_date' => 'date',
            'grace_end_date' => 'date',
            'assessed_date' => 'date',
            'days_overdue' => 'integer',
            'base_shortfall_amount' => 'decimal:2',
            'penalty_percent' => 'decimal:2',
            'penalty_amount' => 'decimal:2',
            'paid_penalty_amount' => 'decimal:2',
            'waived_amount' => 'decimal:2',
            'waived_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DepositCollection::class, 'deposit_collection_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(DepositPenaltyPolicy::class, 'policy_id');
    }

    public function waiverOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getOutstandingPenaltyAttribute(): string
    {
        if (in_array($this->status, [self::STATUS_WAIVED, self::STATUS_REVERSED, self::STATUS_PAID], true)) {
            return '0.00';
        }

        $settled = bcadd((string) $this->paid_penalty_amount, (string) $this->waived_amount, 2);
        $remaining = bcsub((string) $this->penalty_amount, $settled, 2);

        return bccomp($remaining, '0.00', 2) === -1 ? '0.00' : $remaining;
    }

    public function isWaivable(): bool
    {
        return in_array($this->status, [self::STATUS_ASSESSED, self::STATUS_PARTIALLY_PAID], true)
            && bccomp($this->outstanding_penalty, '0.00', 2) === 1;
    }

    public static function activeKeyForCollection(int $collectionId): string
    {
        return 'COL-'.$collectionId;
    }
}
