<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeCommissionRule extends Model
{
    use HasFactory;

    protected $table = 'scheme_commission_rules';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'deposit_scheme_id',
        'rank_id',
        'tenure_months',
        'year_number',
        'spot_commission_rate',
        'regular_commission_rate',
        'is_active',
        'effective_from',
        'effective_to',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year_number' => 'integer',
            'tenure_months' => 'integer',
            'spot_commission_rate' => 'decimal:3',
            'regular_commission_rate' => 'decimal:3',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * Get effective commission rate (regular rate fallback to spot rate).
     */
    public function getRateAttribute(): float
    {
        return (float) ($this->regular_commission_rate > 0 ? $this->regular_commission_rate : $this->spot_commission_rate);
    }

    /**
     * Determine if this rule is currently active.
     */
    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * Get the scheme that owns the commission rule.
     */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    /**
     * Get the agent rank that this rule applies to (if rank-specific).
     */
    public function rank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'rank_id');
    }

    /**
     * Scope a query to only include active rules.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to rules that are effective on a given date.
     */
    public function scopeEffectiveOn(Builder $query, ?string $date = null): Builder
    {
        $targetDate = $date ?? now()->toDateString();

        return $query->where(function (Builder $q) use ($targetDate) {
            $q->whereNull('effective_from')
                ->orWhere('effective_from', '<=', $targetDate);
        })->where(function (Builder $q) use ($targetDate) {
            $q->whereNull('effective_to')
                ->orWhere('effective_to', '>=', $targetDate);
        });
    }
}
