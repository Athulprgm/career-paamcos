<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentPromotionHistory extends Model
{
    use HasFactory;

    protected $table = 'agent_promotion_history';

    public const ACTION_PROMOTED = 'promoted';

    public const ACTION_AUTO_PROMOTED = 'auto_promoted';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_REVERSAL_REVIEW = 'reversal_review';

    public const ACTION_REVERSAL_RESOLVED = 'reversal_resolved';

    public const ACTION_DOWNGRADED = 'downgraded';

    public const APPROVAL_MANUAL = 'manual';

    public const APPROVAL_AUTOMATIC = 'automatic';

    protected $fillable = [
        'agent_id',
        'branch_id',
        'promotion_request_id',
        'career_history_id',
        'from_rank_id',
        'to_rank_id',
        'promotion_rule_id',
        'rule_version',
        'period_key',
        'action',
        'approval_mode',
        'required_target_amount',
        'achieved_weighted_amount',
        'fd_achieved_amount',
        'rd_achieved_amount',
        'personal_contribution_amount',
        'downline_contribution_amount',
        'manual_adjustment_amount',
        'carry_forward_amount',
        'approved_by',
        'reviewed_at',
        'reason',
        'rule_snapshot',
        'calculation_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'branch_id' => 'integer',
            'promotion_request_id' => 'integer',
            'career_history_id' => 'integer',
            'from_rank_id' => 'integer',
            'to_rank_id' => 'integer',
            'promotion_rule_id' => 'integer',
            'rule_version' => 'integer',
            'required_target_amount' => 'decimal:2',
            'achieved_weighted_amount' => 'decimal:2',
            'fd_achieved_amount' => 'decimal:2',
            'rd_achieved_amount' => 'decimal:2',
            'personal_contribution_amount' => 'decimal:2',
            'downline_contribution_amount' => 'decimal:2',
            'manual_adjustment_amount' => 'decimal:2',
            'carry_forward_amount' => 'decimal:2',
            'approved_by' => 'integer',
            'reviewed_at' => 'datetime',
            'rule_snapshot' => 'array',
            'calculation_snapshot' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function promotionRequest(): BelongsTo
    {
        return $this->belongsTo(PromotionRequest::class, 'promotion_request_id');
    }

    public function careerHistory(): BelongsTo
    {
        return $this->belongsTo(CareerHistory::class, 'career_history_id');
    }

    public function fromRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'from_rank_id');
    }

    public function toRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'to_rank_id');
    }

    public function promotionRule(): BelongsTo
    {
        return $this->belongsTo(PromotionRule::class, 'promotion_rule_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
