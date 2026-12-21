<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PigmiCustomerLedger extends Model
{
    use HasFactory;

    protected $table = 'pigmi_customer_ledgers';

    public const ENTRY_CREDIT = 'CREDIT';

    public const ENTRY_REVERSAL = 'REVERSAL';

    protected $fillable = [
        'pigmi_customer_account_id',
        'pigmi_collection_id',
        'customer_id',
        'agent_id',
        'branch_id',
        'entry_type',
        'amount',
        'verified_deposits_before',
        'verified_deposits_after',
        'outstanding_before',
        'outstanding_after',
        'collection_date',
        'payment_method',
        'utr_number',
        'receipt_number',
        'verified_by',
        'verified_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'verified_deposits_before' => 'decimal:2',
        'verified_deposits_after' => 'decimal:2',
        'outstanding_before' => 'decimal:2',
        'outstanding_after' => 'decimal:2',
        'collection_date' => 'date',
        'verified_at' => 'datetime',
    ];

    public function pigmiCustomerAccount(): BelongsTo
    {
        return $this->belongsTo(PigmiCustomerAccount::class, 'pigmi_customer_account_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(PigmiCollection::class, 'pigmi_collection_id');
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
}
