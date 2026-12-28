<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommissionClawback extends Model
{
    use HasFactory;

    protected $table = 'commission_clawbacks';

    public const STATUS_PENDING_RECOVERY = 'PENDING_RECOVERY';

    public const STATUS_PARTIALLY_RECOVERED = 'PARTIALLY_RECOVERED';

    public const STATUS_RECOVERED = 'RECOVERED';

    public const STATUS_WAIVED = 'WAIVED';

    protected $fillable = [
        'clawback_number',
        'commission_id',
        'deposit_id',
        'deposit_settlement_id',
        'agent_id',
        'branch_id',
        'original_paid_amount',
        'clawback_amount',
        'recovered_amount',
        'status',
        'reason',
        'active_unique_key',
        'created_by',
        'resolved_by',
        'resolved_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'original_paid_amount' => 'decimal:2',
            'clawback_amount' => 'decimal:2',
            'recovered_amount' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    public function scopeOutstandingForAgent(Builder $query, int $agentId): Builder
    {
        return $query->where('agent_id', $agentId)
            ->whereIn('status', [self::STATUS_PENDING_RECOVERY, self::STATUS_PARTIALLY_RECOVERED])
            ->orderBy('id');
    }

    /**
     * Amount still to be recovered from the agent's future commission payouts.
     */
    public static function outstandingTotalForAgent(int $agentId): string
    {
        return static::outstandingForAgent($agentId)->get()
            ->reduce(fn (string $total, self $clawback): string => bcadd($total, $clawback->remaining_amount, 2), '0.00');
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class, 'commission_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DepositSettlement::class, 'deposit_settlement_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function getRemainingAmountAttribute(): string
    {
        $remaining = bcsub((string) $this->clawback_amount, (string) $this->recovered_amount, 2);

        return bccomp($remaining, '0.00', 2) === -1 ? '0.00' : $remaining;
    }

    public static function uniqueKeyForCommission(int $commissionId): string
    {
        return 'COMM-'.$commissionId;
    }
}
