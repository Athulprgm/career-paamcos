<?php

namespace App\Models;

use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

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
     * Approve and apply requested changes to the agent and user records.
     */
    public function applyChanges(User $reviewedBy, ?string $adminRemarks = null): void
    {
        $agent = $this->agent;
        if (! $agent) {
            throw new \RuntimeException('Agent profile not found for this change request.');
        }

        $user = $agent->user ?? $this->user;

        // Apply Name
        if (! empty($this->name)) {
            $agent->name = $this->name;
            if ($user) {
                $user->name = $this->name;
            }
        }

        // Apply Phone / Mobile
        if (! empty($this->phone)) {
            $agent->phone = $this->phone;
        }

        // Apply Operating Locality / Place
        if (! empty($this->place)) {
            $agent->place = $this->place;
        }

        // Apply Email (update or delete)
        if ($this->email_action === 'delete') {
            // Note: If email removal is requested
            $agent->email = null;
            if ($user) {
                // If user email cannot be empty, set a placeholder or keep synced
                $agentEmailFallback = 'agent_'.$agent->id.'_deleted@multicred.internal';
                $user->email = $agentEmailFallback;
            }
        } elseif (! empty($this->email)) {
            $agent->email = $this->email;
            if ($user) {
                $user->email = $this->email;
            }
        }

        // Apply Agent ID / Member Code
        if (! empty($this->agent_code)) {
            $agent->agent_id = $this->agent_code;
            $agent->member_code = $this->agent_code;
        }

        // Apply Profile Image
        if (! empty($this->profile_image)) {
            $agent->profile_image = $this->profile_image;
            if ($user) {
                $user->profile_image = $this->profile_image;
            }
        }

        $agent->save();
        if ($user) {
            $user->save();
        }

        $this->update([
            'status' => self::STATUS_APPROVED,
            'reviewed_by' => $reviewedBy->id,
            'reviewed_at' => now(),
            'admin_remarks' => $adminRemarks,
        ]);
    }

    /**
     * Reject the change request.
     */
    public function reject(User $reviewedBy, ?string $adminRemarks = null): void
    {
        $this->update([
            'status' => self::STATUS_REJECTED,
            'reviewed_by' => $reviewedBy->id,
            'reviewed_at' => now(),
            'admin_remarks' => $adminRemarks,
        ]);
    }
}
