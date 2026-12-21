<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PigmiAgentSchemePermission extends Model
{
    protected $table = 'pigmi_agent_scheme_permissions';

    protected $fillable = [
        'agent_id',
        'deposit_scheme_id',
        'is_enabled',
        'configured_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function depositScheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    public function configuredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'configured_by');
    }
}
