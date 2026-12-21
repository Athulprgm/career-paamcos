<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionRankTarget extends Model
{
    use HasFactory;

    protected $table = 'promotion_rank_targets';

    public const COMPOSITION_BASIS_WEIGHTED = 'weighted';

    public const COMPOSITION_BASIS_ACTUAL = 'actual';

    public const COMPOSITION_MODE_MINIMUM = 'minimum';

    public const COMPOSITION_MODE_EXACT = 'exact';

    public const RD_BASIS_CONTRACTED = 'contracted_amount';

    public const RD_BASIS_VERIFIED_INSTALLMENTS = 'verified_installments';

    public const RD_BASIS_INSTALLMENT_SCHEDULE = 'total_installment_schedule';

    public const SCOPE_PERSONAL = 'personal';

    public const SCOPE_DOWNLINE = 'downline';

    public const SCOPE_BOTH = 'both';

    public const CARRY_NONE = 'none';

    public const CARRY_EXCESS = 'excess_only';

    public const CARRY_FULL = 'full';

    public const REVERSAL_MANUAL_REVIEW = 'manual_review';

    public const REVERSAL_FLAG_ONLY = 'flag_only';

    public const REVERSAL_DEDUCT_NEXT = 'deduct_next_cycle';

    protected $fillable = [
        'promotion_rule_id',
        'from_rank_id',
        'to_rank_id',
        'financial_year_id',
        'rule_version',
        'required_promotion_target',
        'min_personal_target',
        'mandatory_fd_percentage',
        'mandatory_rd_percentage',
        'composition_enabled',
        'composition_basis',
        'composition_mode',
        'rd_calculation_basis',
        'contribution_scope',
        'downline_max_depth',
        'downline_levels',
        'eligible_source_rank_ids',
        'target_period',
        'carry_forward_mode',
        'require_payment_verification',
        'require_converted_lead',
        'auto_promote',
        'post_promotion_reversal_policy',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'promotion_rule_id' => 'integer',
            'from_rank_id' => 'integer',
            'to_rank_id' => 'integer',
            'financial_year_id' => 'integer',
            'rule_version' => 'integer',
            'required_promotion_target' => 'decimal:2',
            'min_personal_target' => 'decimal:2',
            'mandatory_fd_percentage' => 'decimal:2',
            'mandatory_rd_percentage' => 'decimal:2',
            'composition_enabled' => 'boolean',
            'downline_max_depth' => 'integer',
            'downline_levels' => 'array',
            'eligible_source_rank_ids' => 'array',
            'require_payment_verification' => 'boolean',
            'require_converted_lead' => 'boolean',
            'auto_promote' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function promotionRule(): BelongsTo
    {
        return $this->belongsTo(PromotionRule::class, 'promotion_rule_id');
    }

    public function fromRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'from_rank_id');
    }

    public function toRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'to_rank_id');
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class, 'financial_year_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeEffective(Builder $query, ?string $date = null): Builder
    {
        $checkDate = $date ? Carbon::parse($date)->toDateString() : Carbon::today()->toDateString();

        return $query->where(function (Builder $q) use ($checkDate): void {
            $q->whereNull('effective_from')
                ->orWhereDate('effective_from', '<=', $checkDate);
        })->where(function (Builder $q) use ($checkDate): void {
            $q->whereNull('effective_to')
                ->orWhereDate('effective_to', '>=', $checkDate);
        });
    }

    /**
     * Snapshot representation for audit logs and promotion history freezing.
     *
     * @return array<string, mixed>
     */
    public function toPolicySnapshot(): array
    {
        return [
            'promotion_rank_target_id' => $this->id,
            'promotion_rule_id' => $this->promotion_rule_id,
            'rule_version' => (int) $this->rule_version,
            'from_rank_id' => $this->from_rank_id,
            'from_rank_name' => $this->fromRank?->name,
            'to_rank_id' => $this->to_rank_id,
            'to_rank_name' => $this->toRank?->name,
            'financial_year_id' => $this->financial_year_id,
            'required_promotion_target' => (string) $this->required_promotion_target,
            'min_personal_target' => (string) $this->min_personal_target,
            'mandatory_fd_percentage' => (string) $this->mandatory_fd_percentage,
            'mandatory_rd_percentage' => (string) $this->mandatory_rd_percentage,
            'composition_enabled' => (bool) $this->composition_enabled,
            'composition_basis' => $this->composition_basis,
            'composition_mode' => $this->composition_mode,
            'rd_calculation_basis' => $this->rd_calculation_basis,
            'contribution_scope' => $this->contribution_scope,
            'downline_max_depth' => $this->downline_max_depth,
            'downline_levels' => $this->downline_levels,
            'eligible_source_rank_ids' => $this->eligible_source_rank_ids,
            'target_period' => $this->target_period,
            'carry_forward_mode' => $this->carry_forward_mode,
            'require_payment_verification' => (bool) $this->require_payment_verification,
            'require_converted_lead' => (bool) $this->require_converted_lead,
            'auto_promote' => (bool) $this->auto_promote,
            'post_promotion_reversal_policy' => $this->post_promotion_reversal_policy,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
        ];
    }
}
