<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentNotification extends Model
{
    use HasFactory;

    public const CATEGORY_COMMISSIONS = 'commissions';

    public const CATEGORY_LEADS = 'leads';

    public const CATEGORY_DEPOSITS = 'deposits';

    public const CATEGORY_CAREER = 'career';

    public const CATEGORY_SHARES = 'shares';

    public const CATEGORY_PIGMI = 'pigmi';

    public const CATEGORY_BRANCH_NOTICES = 'branch_notices';

    protected $table = 'agent_notifications';

    protected $fillable = [
        'agent_id',
        'category',
        'type',
        'idempotency_key',
        'title',
        'body',
        'entity_type',
        'entity_id',
        'link_route',
        'web_link',
        'meta',
        'data',
        'read_at',
        'pushed_at',
    ];

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
            'data' => 'array',
            'read_at' => 'datetime',
            'pushed_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
