<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionContribution extends Model
{
    use HasFactory;

    protected $table = 'promotion_contributions';

    public const TYPE_PERSONAL = 'personal';

    public const TYPE_DOWNLINE = 'downline';

    public const STATUS_CREDITED = 'credited';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_EXCLUDED = 'excluded';

    public const REVIEW_PENDING = 'pending';

    public const REVIEW_KEPT_RANK = 'kept_rank';

    public const REVIEW_DEDUCTED = 'deducted_next_cycle';

    public const REVIEW_DOWNGRADED = 'downgraded';

    protected $fillable = [
        'contribution_number',
        'agent_id',
        'source_agent_id',
        'downline_depth',
        'contribution_type',
        'lead_id',
        'deposit_id',
        'collection_payment_id',
        'customer_id',
        'branch_id',
        'deposit_scheme_id',
        'scheme_type',
        'tenure_years',
        'tenure_months',
        'current_rank_id',
        'target_rank_id',
        'promotion_rule_id',
        'promotion_weightage_id',
        'rule_version',
        'calculation_basis',
        'original_deposit_amount',
        'eligible_deposit_amount',
        'weightage_percentage',
        'credited_amount',
        'transaction_date',
        'period_key',
        'verification_status',
        'status',
        'is_finalized',
        'finalized_promotion_request_id',
        'requires_post_promotion_review',
        'post_promotion_review_status',
        'post_promotion_review_notes',
        'reviewed_by',
        'reviewed_at',
        'reversal_reason',
        'reversed_at',
        'reversed_by',
        'idempotency_key',
        'active_lead_agent_key',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'source_agent_id' => 'integer',
            'downline_depth' => 'integer',
            'lead_id' => 'integer',
            'deposit_id' => 'integer',
            'collection_payment_id' => 'integer',
            'customer_id' => 'integer',
            'branch_id' => 'integer',
            'deposit_scheme_id' => 'integer',
            'tenure_years' => 'integer',
            'tenure_months' => 'integer',
            'current_rank_id' => 'integer',
            'target_rank_id' => 'integer',
            'promotion_rule_id' => 'integer',
            'promotion_weightage_id' => 'integer',
            'rule_version' => 'integer',
            'original_deposit_amount' => 'decimal:2',
            'eligible_deposit_amount' => 'decimal:2',
            'weightage_percentage' => 'decimal:4',
            'credited_amount' => 'decimal:2',
            'transaction_date' => 'date',
            'is_finalized' => 'boolean',
            'finalized_promotion_request_id' => 'integer',
            'requires_post_promotion_review' => 'boolean',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
            'reversed_at' => 'datetime',
            'reversed_by' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function sourceAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'source_agent_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function collectionPayment(): BelongsTo
    {
        return $this->belongsTo(CollectionPayment::class, 'collection_payment_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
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

    public function weightageRule(): BelongsTo
    {
        return $this->belongsTo(PromotionSchemeWeightage::class, 'promotion_weightage_id');
    }

    public function finalizedPromotionRequest(): BelongsTo
    {
        return $this->belongsTo(PromotionRequest::class, 'finalized_promotion_request_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeCredited(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CREDITED);
    }

    public function scopePendingPostPromotionReview(Builder $query): Builder
    {
        return $query->where('requires_post_promotion_review', true)
            ->where(function (Builder $q): void {
                $q->whereNull('post_promotion_review_status')
                    ->orWhere('post_promotion_review_status', self::REVIEW_PENDING);
            });
    }
}
