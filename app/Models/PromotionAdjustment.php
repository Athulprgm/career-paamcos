<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionAdjustment extends Model
{
    use HasFactory;

    protected $table = 'promotion_adjustments';

    public const BUCKET_GENERAL = 'general';

    public const BUCKET_FD = 'fd';

    public const BUCKET_RD = 'rd';

    public const BUCKET_DD = 'dd';

    public const TYPE_CREDIT = 'credit';

    public const TYPE_DEBIT = 'debit';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'adjustment_number',
        'agent_id',
        'branch_id',
        'target_rank_id',
        'period_key',
        'bucket',
        'adjustment_type',
        'amount',
        'reason',
        'status',
        'created_by',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'branch_id' => 'integer',
            'target_rank_id' => 'integer',
            'amount' => 'decimal:2',
            'created_by' => 'integer',
            'reversed_by' => 'integer',
            'reversed_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function targetRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'target_rank_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function signedAmount(): string
    {
        $raw = number_format((float) $this->amount, 2, '.', '');

        return $this->adjustment_type === self::TYPE_DEBIT
            ? bcmul($raw, '-1', 2)
            : $raw;
    }
}
