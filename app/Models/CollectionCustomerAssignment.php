<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionCustomerAssignment extends Model
{
    protected $table = 'collection_customer_assignments';

    public const TYPE_ALL_ACCOUNTS = 'ALL_ACCOUNTS';

    public const TYPE_PIGMI = 'PIGMI';

    public const TYPE_DEPOSIT = 'DEPOSIT';

    protected $fillable = [
        'agent_id',
        'customer_id',
        'account_type',
        'pigmi_customer_account_id',
        'deposit_id',
        'is_active',
        'assigned_by',
        'assigned_at',
        'unassigned_by',
        'unassigned_at',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'assigned_at' => 'datetime',
        'unassigned_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function pigmiAccount(): BelongsTo
    {
        return $this->belongsTo(PigmiCustomerAccount::class, 'pigmi_customer_account_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function unassignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unassigned_by');
    }
}
