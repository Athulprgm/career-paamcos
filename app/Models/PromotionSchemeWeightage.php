<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionSchemeWeightage extends Model
{
    use HasFactory;

    protected $table = 'promotion_scheme_weightages';

    protected $fillable = [
        'promotion_rule_id',
        'target_rank_id',
        'deposit_scheme_id',
        'scheme_type',
        'tenure_years',
        'tenure_months',
        'weightage_percentage',
        'rule_version',
        'effective_from',
        'effective_to',
        'is_active',
        'is_standard_default',
        'calculation_basis',
        'notes',
        'unique_key',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'promotion_rule_id' => 'integer',
            'target_rank_id' => 'integer',
            'deposit_scheme_id' => 'integer',
            'tenure_years' => 'integer',
            'tenure_months' => 'integer',
            'weightage_percentage' => 'decimal:4',
            'rule_version' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
            'is_standard_default' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function promotionRule(): BelongsTo
    {
        return $this->belongsTo(PromotionRule::class, 'promotion_rule_id');
    }

    public function targetRank(): BelongsTo
    {
        return $this->belongsTo(CareerLevel::class, 'target_rank_id');
    }

    public function depositScheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(PromotionContribution::class, 'promotion_weightage_id');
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

    public function scopeStandard(Builder $query): Builder
    {
        return $query->whereNull('target_rank_id');
    }

    public function scopeRankOverrides(Builder $query): Builder
    {
        return $query->whereNotNull('target_rank_id');
    }

    public function isRankOverride(): bool
    {
        return $this->target_rank_id !== null;
    }

    public function getScopeLabelAttribute(): string
    {
        if ($this->targetRank) {
            return 'Rank '.($this->targetRank->level ?? $this->targetRank->sort_order).' — '.$this->targetRank->name;
        }

        return 'Standard (All Ranks)';
    }
}
