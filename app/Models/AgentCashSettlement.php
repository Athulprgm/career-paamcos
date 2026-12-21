<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentCashSettlement extends Model
{
    protected $table = 'agent_cash_settlements';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_SETTLED = 'SETTLED';

    protected $fillable = [
        'settlement_number',
        'agent_id',
        'branch_id',
        'settlement_date',
        'period_from',
        'period_to',
        'cash_collected_amount',
        'settled_amount',
        'status',
        'reference_number',
        'received_by',
        'settled_at',
        'notes',
    ];

    protected $casts = [
        'settlement_date' => 'date',
        'period_from' => 'date',
        'period_to' => 'date',
        'cash_collected_amount' => 'decimal:2',
        'settled_amount' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
