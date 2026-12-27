<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DepositPreclosurePolicy extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'deposit_preclosure_policies';

    public const CATEGORY_FD = 'FD';

    public const CATEGORY_RD = 'RD';

    public const CATEGORY_DD = 'DD';

    public const PAYOUT_SIMPLE_INTEREST = 'SIMPLE_INTEREST';

    public const PAYOUT_PRINCIPAL_ONLY = 'PRINCIPAL_ONLY';

    public const METHOD_ACTUAL_365_SIMPLE = 'ACTUAL_365_SIMPLE';

    public const METHOD_RD_SIMPLE_PRODUCT = 'RD_SIMPLE_PRODUCT';

    public const METHOD_DD_PRINCIPAL_ONLY = 'DD_PRINCIPAL_ONLY';

    protected $fillable = [
        'policy_key',
        'policy_version',
        'scheme_category',
        'deposit_scheme_id',
        'tenure_years',
        'holding_period_months',
        'pre_eligibility_deduction_percent',
        'eligible_interest_rate',
        'eligible_payout_mode',
        'interest_calculation_method',
        'allow_before_holding_period',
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
            'policy_version' => 'integer',
            'tenure_years' => 'integer',
            'holding_period_months' => 'integer',
            'pre_eligibility_deduction_percent' => 'decimal:2',
            'eligible_interest_rate' => 'decimal:2',
            'allow_before_holding_period' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function scheme(): BelongsTo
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeEffectiveOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateStr = Carbon::parse($date)->toDateString();

        return $query->whereDate('effective_from', '<=', $dateStr)
            ->where(function (Builder $q) use ($dateStr): void {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $dateStr);
            });
    }

    /**
     * Resolve the highest-priority active policy effective on the reference date
     * (scheme-specific override takes precedence over category-level policy).
     */
    public static function resolveFor(
        string $schemeCategory,
        int $tenureYears,
        CarbonInterface|string $effectiveDate,
        ?int $depositSchemeId = null
    ): ?self {
        $category = strtoupper(trim($schemeCategory));
        $dateStr = Carbon::parse($effectiveDate)->toDateString();

        if ($depositSchemeId !== null) {
            $schemeSpecific = static::query()
                ->active()
                ->where('deposit_scheme_id', $depositSchemeId)
                ->where('tenure_years', $tenureYears)
                ->effectiveOn($dateStr)
                ->orderByDesc('effective_from')
                ->orderByDesc('policy_version')
                ->orderByDesc('id')
                ->first();

            if ($schemeSpecific !== null) {
                return $schemeSpecific;
            }
        }

        return static::query()
            ->active()
            ->whereNull('deposit_scheme_id')
            ->where('scheme_category', $category)
            ->where('tenure_years', $tenureYears)
            ->effectiveOn($dateStr)
            ->orderByDesc('effective_from')
            ->orderByDesc('policy_version')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Produce an immutable policy snapshot array for audit and settlement persistence.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'id' => (int) $this->id,
            'policy_key' => (string) $this->policy_key,
            'policy_version' => (int) $this->policy_version,
            'scheme_category' => (string) $this->scheme_category,
            'deposit_scheme_id' => $this->deposit_scheme_id ? (int) $this->deposit_scheme_id : null,
            'tenure_years' => (int) $this->tenure_years,
            'holding_period_months' => (int) $this->holding_period_months,
            'pre_eligibility_deduction_percent' => (string) $this->pre_eligibility_deduction_percent,
            'eligible_interest_rate' => (string) $this->eligible_interest_rate,
            'eligible_payout_mode' => (string) $this->eligible_payout_mode,
            'interest_calculation_method' => (string) $this->interest_calculation_method,
            'allow_before_holding_period' => (bool) $this->allow_before_holding_period,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
        ];
    }
}
