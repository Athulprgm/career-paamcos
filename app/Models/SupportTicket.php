<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_CLOSED = 'closed';

    public const PRIORITY_LOW = 'low';

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_URGENT = 'urgent';

    public const SENDER_AGENT = 'agent';

    public const SENDER_SUPERADMIN = 'superadmin';

    /**
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'general' => 'General Inquiry',
        'commission' => 'Commission & Payouts',
        'leads' => 'Leads & Deposits',
        'pigmi' => 'Pigmi Collection',
        'shares' => 'Shares & Certificates',
        'account' => 'Account & Profile',
        'technical' => 'App / Technical Issue',
    ];

    /**
     * @var array<string, string>
     */
    public const PRIORITIES = [
        self::PRIORITY_LOW => 'Low',
        self::PRIORITY_NORMAL => 'Normal',
        self::PRIORITY_HIGH => 'High',
        self::PRIORITY_URGENT => 'Urgent',
    ];

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_IN_PROGRESS => 'In Progress',
        self::STATUS_RESOLVED => 'Resolved',
        self::STATUS_CLOSED => 'Closed',
    ];

    protected $fillable = [
        'ticket_number',
        'agent_id',
        'user_id',
        'subject',
        'category',
        'priority',
        'status',
        'last_reply_at',
        'last_reply_by_type',
        'agent_unread_count',
        'admin_unread_count',
        'resolved_at',
        'closed_at',
        'resolved_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_reply_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'agent_unread_count' => 'integer',
            'admin_unread_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SupportTicket $ticket): void {
            if (empty($ticket->ticket_number)) {
                $ticket->ticket_number = static::generateTicketNumber();
            }
            if (empty($ticket->last_reply_at)) {
                $ticket->last_reply_at = now();
            }
            if (empty($ticket->last_reply_by_type)) {
                $ticket->last_reply_by_type = self::SENDER_AGENT;
            }
        });
    }

    public static function generateTicketNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "SUP-{$year}-";

        $latest = static::query()
            ->where('ticket_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('ticket_number');

        $nextSeq = 1;
        if (is_string($latest)) {
            $suffix = Str::after($latest, $prefix);
            if (ctype_digit($suffix)) {
                $nextSeq = ((int) $suffix) + 1;
            }
        }

        $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        while (static::query()->where('ticket_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'support_ticket_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(SupportTicketMessage::class, 'support_ticket_id')->latestOfMany('id');
    }

    public function scopeForAgent(Builder $query, int $agentId): Builder
    {
        return $query->where('agent_id', $agentId);
    }

    public function scopeNeedsAttention(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_OPEN, self::STATUS_IN_PROGRESS]);
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst($this->priority);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function markReadByAgent(): void
    {
        $this->messages()
            ->where('sender_type', self::SENDER_SUPERADMIN)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($this->agent_unread_count > 0) {
            $this->update(['agent_unread_count' => 0]);
        }
    }

    public function markReadByAdmin(): void
    {
        $this->messages()
            ->where('sender_type', self::SENDER_AGENT)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($this->admin_unread_count > 0) {
            $this->update(['admin_unread_count' => 0]);
        }
    }
}
