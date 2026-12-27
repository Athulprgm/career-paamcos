<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DepositPenaltyPolicy extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'deposit_penalty_policies';

    public const CATEGORY_RD = 'RD';

    public const FREQUENCY_ONE_TIME_FLAT = 'ONE_TIME_FLAT';

    public const BASE_UNPAID_SHORTFALL = 'UNPAID_SHORTFALL';

    public const BASE_INSTALLMENT_DUE = 'INSTALLMENT_DUE';

    protected $fillable = [
        'policy_key',
        'policy_version',
        'scheme_category',
        'deposit_scheme_id',
        'grace_period_days',
        'penalty_percent',
        'penalty_frequency',
        'calculation_base',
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
            'grace_period_days' => 'integer',
            'penalty_percent' => 'decimal:2',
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

    public static function resolveFor(
        CarbonInterface|string $effectiveDate,
        ?int $depositSchemeId = null,
        string $schemeCategory = self::CATEGORY_RD
    ): ?self {
        $category = strtoupper(trim($schemeCategory));
        $dateStr = Carbon::parse($effectiveDate)->toDateString();

        if ($depositSchemeId !== null) {
            $schemePolicy = static::query()
                ->active()
                ->where('deposit_scheme_id', $depositSchemeId)
                ->effectiveOn($dateStr)
                ->orderByDesc('effective_from')
                ->orderByDesc('policy_version')
                ->orderByDesc('id')
                ->first();

            if ($schemePolicy !== null) {
                return $schemePolicy;
            }
        }

        return static::query()
            ->active()
            ->whereNull('deposit_scheme_id')
            ->where('scheme_category', $category)
            ->effectiveOn($dateStr)
            ->orderByDesc('effective_from')
            ->orderByDesc('policy_version')
            ->orderByDesc('id')
            ->first();
    }
}
