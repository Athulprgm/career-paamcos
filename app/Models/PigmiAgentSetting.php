<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PigmiAgentSetting extends Model
{
    use HasFactory;

    protected $table = 'pigmi_agent_settings';

    public const DEFAULT_PER_TRANSACTION_LIMIT = 5000.00;

    public const DEFAULT_DAILY_COLLECTION_LIMIT = 50000.00;

    public const DEFAULT_MONTHLY_COLLECTION_LIMIT = 1000000.00;

    public const DEFAULT_DAILY_TRANSACTION_LIMIT = 50;

    protected $fillable = [
        'agent_id',
        'is_pigmi_enabled',
        'is_pigmi_only',
        'allow_cash',
        'allow_upi',
        'allow_new_customer_registration',
        'auto_assign_registered_customers',
        'pigmi_daily_enabled',
        'allow_all_schemes',
        'per_transaction_limit',
        'daily_collection_limit',
        'monthly_collection_limit',
        'daily_transaction_limit',
        'configured_by',
        'activated_at',
        'notes',
    ];

    protected $casts = [
        'is_pigmi_enabled' => 'boolean',
        'is_pigmi_only' => 'boolean',
        'allow_cash' => 'boolean',
        'allow_upi' => 'boolean',
        'allow_new_customer_registration' => 'boolean',
        'auto_assign_registered_customers' => 'boolean',
        'pigmi_daily_enabled' => 'boolean',
        'allow_all_schemes' => 'boolean',
        'per_transaction_limit' => 'decimal:2',
        'daily_collection_limit' => 'decimal:2',
        'monthly_collection_limit' => 'decimal:2',
        'daily_transaction_limit' => 'integer',
        'activated_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function configuredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'configured_by');
    }

    public function allowsCash(): bool
    {
        return (bool) ($this->allow_cash ?? true);
    }

    public function allowsUpi(): bool
    {
        return (bool) ($this->allow_upi ?? true);
    }

    public function allowsCustomerRegistration(): bool
    {
        return (bool) ($this->allow_new_customer_registration ?? true);
    }

    public function allowsAutoAssign(): bool
    {
        return (bool) ($this->auto_assign_registered_customers ?? true);
    }

    public function allowsPigmiDaily(): bool
    {
        return (bool) ($this->pigmi_daily_enabled ?? true);
    }

    public function allowsAllSchemes(): bool
    {
        return (bool) ($this->allow_all_schemes ?? true);
    }
}
