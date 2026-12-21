<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentPromotionProgress extends Model
{
    use HasFactory;

    protected $table = 'agent_promotion_progress';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_ELIGIBLE = 'eligible';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PROMOTED = 'promoted';

    public const STATUS_REVIEW_REQUIRED = 'review_required';

    public const STATUS_MAX_RANK = 'max_rank';

    protected $fillable = [
        'agent_id',
        'branch_id',
        'current_rank_id',
        'target_rank_id',
        'promotion_rule_id',
        'rule_version',
        'period_key',
        'required_target_amount',
        'total_actual_deposit_amount',
        'total_achieved_amount',
        'remaining_target_amount',
        'progress_percentage',
        'fd_actual_amount',
        'fd_weighted_amount',
        'rd_actual_amount',
        'rd_weighted_amount',
        'dd_actual_amount',
        'dd_weighted_amount',
        'other_actual_amount',
        'other_weighted_amount',
        'personal_weighted_amount',
        'downline_weighted_amount',
        'manual_adjustment_amount',
        'carry_forward_amount',
        'eligible_lead_count',
        'eligible_deposit_count',
        'composition_enabled',
        'composition_basis',
        'composition_mode',
        'mandatory_fd_percentage',
        'mandatory_rd_percentage',
        'fd_met',
        'rd_met',
        'composition_met',
        'downline_criteria_met',
        'is_eligible',
        'eligibility_status',
        'last_milestone_notified',
        'pending_review_count',
        'unmet_conditions',
        'scheme_breakdown',
        'metadata',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'branch_id' => 'integer',
            'current_rank_id' => 'integer',
            'target_rank_id' => 'integer',
            'promotion_rule_id' => 'integer',
            'rule_version' => 'integer',
            'required_target_amount' => 'decimal:2',
            'total_actual_deposit_amount' => 'decimal:2',
            'total_achieved_amount' => 'decimal:2',
            'remaining_target_amount' => 'decimal:2',
            'progress_percentage' => 'decimal:4',
            'fd_actual_amount' => 'decimal:2',
            'fd_weighted_amount' => 'decimal:2',
            'rd_actual_amount' => 'decimal:2',
            'rd_weighted_amount' => 'decimal:2',
            'dd_actual_amount' => 'decimal:2',
            'dd_weighted_amount' => 'decimal:2',
            'other_actual_amount' => 'decimal:2',
            'other_weighted_amount' => 'decimal:2',
            'personal_weighted_amount' => 'decimal:2',
            'downline_weighted_amount' => 'decimal:2',
            'manual_adjustment_amount' => 'decimal:2',
            'carry_forward_amount' => 'decimal:2',
            'eligible_lead_count' => 'integer',
            'eligible_deposit_count' => 'integer',
            'composition_enabled' => 'boolean',
            'mandatory_fd_percentage' => 'decimal:2',
            'mandatory_rd_percentage' => 'decimal:2',
            'fd_met' => 'boolean',
            'rd_met' => 'boolean',
            'composition_met' => 'boolean',
            'downline_criteria_met' => 'boolean',
            'is_eligible' => 'boolean',
            'last_milestone_notified' => 'integer',
            'pending_review_count' => 'integer',
            'unmet_conditions' => 'array',
            'scheme_breakdown' => 'array',
            'metadata' => 'array',
            'calculated_at' => 'datetime',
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

    public function currentRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'current_rank_id');
    }

    public function targetRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'target_rank_id');
    }

    public function promotionRule(): BelongsTo
    {
        return $this->belongsTo(PromotionRule::class, 'promotion_rule_id');
    }
}
