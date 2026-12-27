<?php

namespace App\Models;

use App\Services\NumberingService;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class AgentProfileChangeRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'agent_profile_change_requests';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'request_number',
        'agent_id',
        'user_id',
        'name',
        'email',
        'phone',
        'place',
        'agent_code',
        'profile_image',
        'email_action',
        'requested_changes',
        'reason',
        'supporting_link',
        'is_urgent',
        'status',
        'reviewed_by',
        'reviewed_at',
        'admin_remarks',
    ];

    protected $casts = [
        'requested_changes' => 'array',
        'is_urgent' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (AgentProfileChangeRequest $request) {
            if (empty($request->request_number)) {
                $request->request_number = static::generateRequestNumber();
            }
            if (empty($request->user_id) && auth()->check()) {
                $request->user_id = auth()->id();
            }
        });
    }

    public static function generateRequestNumber(): string
    {
        return app(NumberingService::class)->generateNext('profile_request');
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeUrgent($query)
    {
        return $query->where('is_urgent', true);
    }

    /**
     * Approve and apply requested changes to the agent and user records atomically.
     *
     * @throws DomainException
     */
    public function applyChanges(User $reviewedBy, ?string $adminRemarks = null): void
    {
        DB::transaction(function () use ($reviewedBy, $adminRemarks): void {
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status !== self::STATUS_PENDING) {
                throw new DomainException('This profile change request has already been processed.');
            }

            $agent = Agent::query()->whereKey($locked->agent_id)->lockForUpdate()->first();
            if (! $agent) {
                throw new DomainException('Agent profile not found or has been archived for this change request.');
            }

            $userId = $agent->user_id ?: $locked->user_id;
            $user = $userId ? User::query()->whereKey($userId)->lockForUpdate()->first() : null;

            if ($locked->email_action !== 'delete' && ! empty($locked->email)) {
                $emailInUsers = User::query()
                    ->where('email', $locked->email)
                    ->when($user, fn ($q) => $q->where('id', '!=', $user->id))
                    ->exists();
                $emailInAgents = Agent::query()
                    ->where('email', $locked->email)
                    ->where('id', '!=', $agent->id)
                    ->exists();

                if ($emailInUsers || $emailInAgents) {
                    throw new DomainException('The requested email address is already registered to another account.');
                }
            }

            if (! empty($locked->name)) {
                $agent->name = $locked->name;
                if ($user) {
                    $user->name = $locked->name;
                }
            }

            if (! empty($locked->phone)) {
                $agent->phone = $locked->phone;
            }

            if (! empty($locked->place)) {
                $agent->place = $locked->place;
            }

            if ($locked->email_action === 'delete') {
                $agent->email = null;
                if ($user) {
                    $agentEmailFallback = 'agent_'.$agent->id.'_deleted@multicred.internal';
                    $user->email = $agentEmailFallback;
                }
            } elseif (! empty($locked->email)) {
                $agent->email = $locked->email;
                if ($user) {
                    $user->email = $locked->email;
                }
            }

            if (! empty($locked->agent_code)) {
                $agent->agent_id = $locked->agent_code;
                $agent->member_code = $locked->agent_code;
            }

            if (! empty($locked->profile_image)) {
                $agent->profile_image = $locked->profile_image;
                if ($user) {
                    $user->profile_image = $locked->profile_image;
                }
            }

            $agent->save();
            if ($user) {
                $user->save();
            }

            $locked->update([
                'status' => self::STATUS_APPROVED,
                'reviewed_by' => $reviewedBy->id,
                'reviewed_at' => now(),
                'admin_remarks' => $adminRemarks,
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Reject the change request atomically.
     *
     * @throws DomainException
     */
    public function reject(User $reviewedBy, ?string $adminRemarks = null): void
    {
        DB::transaction(function () use ($reviewedBy, $adminRemarks): void {
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status !== self::STATUS_PENDING) {
                throw new DomainException('This profile change request has already been processed.');
            }

            $locked->update([
                'status' => self::STATUS_REJECTED,
                'reviewed_by' => $reviewedBy->id,
                'reviewed_at' => now(),
                'admin_remarks' => $adminRemarks,
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
