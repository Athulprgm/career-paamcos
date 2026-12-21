<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionAssignmentHistory extends Model
{
    protected $table = 'collection_assignment_histories';

    public const ACTION_ASSIGNED = 'ASSIGNED';

    public const ACTION_REASSIGNED = 'REASSIGNED';

    public const ACTION_REMOVED = 'REMOVED';

    public const ACTION_AUTO_ASSIGNED = 'AUTO_ASSIGNED';

    protected $fillable = [
        'customer_id',
        'account_type',
        'pigmi_customer_account_id',
        'deposit_id',
        'previous_agent_id',
        'new_agent_id',
        'action',
        'performed_by',
        'reason',
    ];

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

    public function previousAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'previous_agent_id');
    }

    public function newAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'new_agent_id');
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
