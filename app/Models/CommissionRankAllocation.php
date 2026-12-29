<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommissionRankAllocation extends Model
{
    use HasFactory;

    protected $table = 'commission_rank_allocations';

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_REVERSED = 'REVERSED';

    public const SOURCE_DEPOSIT = 'deposit';

    public const SOURCE_LEAD = 'lead';

    public const SOURCE_COLLECTION = 'collection';

    public const SOURCE_COLLECTION_PAYMENT = 'collection_payment';

    public const SOURCE_PIGMI_COLLECTION = 'pigmi_collection';

    protected $fillable = [
        'commission_ledger_id',
        'source_type',
        'source_id',
        'allocation_slot',
        'deposit_id',
        'lead_id',
        'deposit_collection_id',
        'collection_payment_id',
        'originating_agent_id',
        'recipient_agent_id',
        'original_rank_id',
        'original_rank_level',
        'original_rank_name',
        'recipient_rank_id',
        'recipient_rank_level',
        'recipient_rank_name',
        'is_gap',
        'commission_type',
        'payout_year',
        'period',
        'base_amount',
        'rate',
        'allocated_amount',
        'allocation_reason',
        'status',
        'active_unique_key',
    ];

    protected function casts(): array
    {
        return [
            'is_gap' => 'boolean',
            'original_rank_level' => 'integer',
            'recipient_rank_level' => 'integer',
            'payout_year' => 'integer',
            'base_amount' => 'decimal:2',
            'rate' => 'decimal:3',
            'allocated_amount' => 'decimal:2',
        ];
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class, 'commission_ledger_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DepositCollection::class, 'deposit_collection_id');
    }

    public function collectionPayment(): BelongsTo
    {
        return $this->belongsTo(CollectionPayment::class, 'collection_payment_id');
    }

    public function originatingAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'originating_agent_id');
    }

    public function recipientAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'recipient_agent_id');
    }

    public function originalRank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'original_rank_id');
    }

    public function recipientRank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'recipient_rank_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeReversed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_REVERSED);
    }

    public function scopeGapOnly(Builder $query): Builder
    {
        return $query->where('is_gap', true);
    }

    public function scopeRegularOnly(Builder $query): Builder
    {
        return $query->where('is_gap', false);
    }

    /**
     * Build the unique key protecting a rank from duplicate active allocations within a slot.
     */
    public static function buildActiveUniqueKey(string $allocationSlot, int $originalRankLevel): string
    {
        return "{$allocationSlot}:r{$originalRankLevel}";
    }

    /**
     * Mark this allocation as reversed and release its active uniqueness slot.
     */
    public function markReversed(): void
    {
        $this->update([
            'status' => self::STATUS_REVERSED,
            'active_unique_key' => null,
        ]);
    }
}
