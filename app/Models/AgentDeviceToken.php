<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentDeviceToken extends Model
{
    use HasFactory;

    protected $table = 'agent_device_tokens';

    protected $fillable = [
        'agent_id',
        'user_id',
        'token_hash',
        'token',
        'platform',
        'device_name',
        'is_active',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AgentDeviceToken $deviceToken): void {
            if (! empty($deviceToken->token) && empty($deviceToken->token_hash)) {
                $deviceToken->token_hash = hash('sha256', (string) $deviceToken->token);
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
