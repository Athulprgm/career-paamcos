<?php

namespace App\Models;

use App\Services\DepositSettlementService;
use App\Services\NumberingService;
use App\Support\DecimalMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PigmiCustomerAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pigmi_customer_accounts';

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_INACTIVE = 'INACTIVE';

    protected $fillable = [
        'pigmi_account_number',
        'customer_id',
        'assigned_agent_id',
        'branch_id',
        'deposit_id',
        'deposit_scheme_id',
        'tenure_years',
        'start_date',
        'maturity_date',
        'target_amount',
        'total_verified_deposits',
        'outstanding_balance',
        'daily_expected_amount',
        'interest_rate',
        'status',
        'last_collection_date',
        'assigned_by',
        'assigned_at',
        'notes',
    ];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'total_verified_deposits' => 'decimal:2',
        'outstanding_balance' => 'decimal:2',
        'daily_expected_amount' => 'decimal:2',
        'interest_rate' => 'decimal:2',
        'tenure_years' => 'integer',
        'start_date' => 'date',
        'maturity_date' => 'date',
        'last_collection_date' => 'date',
        'assigned_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (PigmiCustomerAccount $account): void {
            if (empty($account->pigmi_account_number)) {
                $account->pigmi_account_number = app(NumberingService::class)->generateNext('pigmi_account');
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'assigned_agent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function depositScheme(): BelongsTo
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    public function getDepositCategoryAttribute(): string
    {
        return 'DD_PIGMY';
    }

    /**
     * Resolve the unified DD/Pigmy maturity interest rate based on tenure (1Y=6%, 2Y=6.5%, 3Y=7%).
     */
    public static function standardRateForTenureYears(int $tenureYears): string
    {
        return match ($tenureYears) {
            1 => '6.00',
            2 => '6.50',
            3 => '7.00',
            default => '6.00',
        };
    }

    /**
     * Preview DD/Pigmy pre-closure payout using unified DD pre-closure policies
     * (before 7m/18m/24m deduct 4%/5%; after holding period before maturity return principal only).
     *
     * @return array<string, mixed>
     */
    public function previewPreclosure(?CarbonInterface $closureDate = null): array
    {
        if ($this->deposit !== null) {
            return app(DepositSettlementService::class)->previewSettlement($this->deposit, $closureDate);
        }

        $closure = ($closureDate ? Carbon::parse($closureDate) : Carbon::today())->startOfDay();
        $tenureYears = max(1, min(3, (int) ($this->tenure_years ?: $this->depositScheme?->tenure ?: 1)));
        $startDate = Carbon::parse($this->start_date ?? $this->created_at ?? Carbon::today())->startOfDay();
        $maturityDate = $this->maturity_date
            ? Carbon::parse($this->maturity_date)->startOfDay()
            : $startDate->copy()->addYearsNoOverflow($tenureYears)->startOfDay();

        $policy = DepositPreclosurePolicy::resolveFor(
            DepositPreclosurePolicy::CATEGORY_DD,
            $tenureYears,
            $startDate,
            $this->deposit_scheme_id ? (int) $this->deposit_scheme_id : null
        );

        $holdingMonths = $policy ? (int) $policy->holding_period_months : match ($tenureYears) {
            1 => 7,
            2 => 18,
            default => 24,
        };
        $deductionPercent = $policy
            ? DecimalMath::round((string) $policy->pre_eligibility_deduction_percent, 2)
            : ($tenureYears === 1 ? '4.00' : '5.00');

        $eligibilityDate = $startDate->copy()->addMonthsNoOverflow($holdingMonths)->startOfDay();
        $principalDec = DecimalMath::round((string) ($this->total_verified_deposits ?? '0.00'), 2);

        if ($closure->gte($maturityDate)) {
            $interestDec = DecimalMath::round((string) $this->calculateAccruedInterest($maturityDate), 2);
            $payoutDec = DecimalMath::add($principalDec, $interestDec, 2);

            return [
                'is_premature' => false,
                'allowed' => true,
                'settlement_type' => DepositSettlement::TYPE_MATURITY,
                'category' => 'DD',
                'deposit_category' => 'DD_PIGMY',
                'tenure_years' => $tenureYears,
                'holding_period_months' => $holdingMonths,
                'eligibility_date' => $eligibilityDate->toDateString(),
                'maturity_date' => $maturityDate->toDateString(),
                'principal_amount' => (float) $principalDec,
                'accrued_interest' => (float) $interestDec,
                'deduction_percent' => '0.00',
                'deduction_amount' => '0.00',
                'payout_amount' => (float) $payoutDec,
            ];
        }

        if ($closure->lt($eligibilityDate)) {
            $deductionDec = DecimalMath::percent($principalDec, $deductionPercent, 2);
            $payoutDec = DecimalMath::maxZero(DecimalMath::sub($principalDec, $deductionDec, 2), 2);

            return [
                'is_premature' => true,
                'allowed' => true,
                'settlement_type' => DepositSettlement::TYPE_PREMATURE_BEFORE_ELIGIBILITY,
                'category' => 'DD',
                'deposit_category' => 'DD_PIGMY',
                'tenure_years' => $tenureYears,
                'holding_period_months' => $holdingMonths,
                'eligibility_date' => $eligibilityDate->toDateString(),
                'maturity_date' => $maturityDate->toDateString(),
                'principal_amount' => (float) $principalDec,
                'accrued_interest' => 0.00,
                'deduction_percent' => $deductionPercent,
                'deduction_amount' => $deductionDec,
                'payout_amount' => (float) $payoutDec,
            ];
        }

        // On or after holding period, before maturity -> return principal only
        return [
            'is_premature' => true,
            'allowed' => true,
            'settlement_type' => DepositSettlement::TYPE_PREMATURE_ELIGIBLE,
            'category' => 'DD',
            'deposit_category' => 'DD_PIGMY',
            'tenure_years' => $tenureYears,
            'holding_period_months' => $holdingMonths,
            'eligibility_date' => $eligibilityDate->toDateString(),
            'maturity_date' => $maturityDate->toDateString(),
            'principal_amount' => (float) $principalDec,
            'accrued_interest' => 0.00,
            'deduction_percent' => '0.00',
            'deduction_amount' => '0.00',
            'payout_amount' => (float) $principalDec,
        ];
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(PigmiCollection::class, 'pigmi_customer_account_id')->latest('id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(PigmiCustomerLedger::class, 'pigmi_customer_account_id')->latest('id');
    }

    public function isActive(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_ACTIVE;
    }

    /**
     * Calculate simple daily accrued interest on verified Pigmi deposits up to a given date.
     */
    public function calculateAccruedInterest(?CarbonInterface $asOf = null): float
    {
        $rate = (float) ($this->interest_rate ?? 0);
        if ($rate <= 0) {
            return 0.00;
        }

        $asOfDate = ($asOf ? Carbon::parse($asOf) : Carbon::today())->startOfDay();

        $entries = $this->relationLoaded('ledgers')
            ? $this->getRelation('ledgers')
            : $this->ledgers()->get(['id', 'pigmi_collection_id', 'entry_type', 'amount', 'collection_date']);

        if ($entries->isNotEmpty() && ! array_key_exists('pigmi_collection_id', $entries->first()->getAttributes())) {
            $entries = $this->ledgers()->get(['id', 'pigmi_collection_id', 'entry_type', 'amount', 'collection_date']);
        }

        $reversedByCollection = [];
        foreach ($entries as $entry) {
            if (
                strtoupper((string) $entry->entry_type) === PigmiCustomerLedger::ENTRY_REVERSAL
                && $entry->pigmi_collection_id !== null
            ) {
                $collectionId = (int) $entry->pigmi_collection_id;
                $reversedByCollection[$collectionId] = ($reversedByCollection[$collectionId] ?? 0.0) + (float) $entry->amount;
            }
        }

        $totalInterest = 0.0;
        foreach ($entries as $entry) {
            if (strtoupper((string) $entry->entry_type) !== PigmiCustomerLedger::ENTRY_CREDIT || ! $entry->collection_date) {
                continue;
            }

            $netPrincipal = (float) $entry->amount;
            if ($entry->pigmi_collection_id !== null && isset($reversedByCollection[(int) $entry->pigmi_collection_id])) {
                $netPrincipal = max(0.0, $netPrincipal - $reversedByCollection[(int) $entry->pigmi_collection_id]);
            }

            if ($netPrincipal <= 0.0) {
                continue;
            }

            $entryDate = Carbon::parse($entry->collection_date)->startOfDay();
            $days = max(0, (int) $entryDate->diffInDays($asOfDate, false));
            if ($days <= 0) {
                continue;
            }

            $totalInterest += $netPrincipal * ($rate / 100) * ($days / 365);
        }

        return round($totalInterest, 2);
    }

    /**
     * Get total verified principal plus accrued interest.
     */
    public function getTotalWithInterest(?CarbonInterface $asOf = null): float
    {
        return round((float) $this->total_verified_deposits + $this->calculateAccruedInterest($asOf), 2);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function (Builder $q) use ($term): void {
            $q->where('pigmi_account_number', 'like', "%{$term}%")
                ->orWhereHas('customer', function (Builder $cq) use ($term): void {
                    $cq->where('name', 'like', "%{$term}%")
                        ->orWhere('customer_number', 'like', "%{$term}%")
                        ->orWhere('mobile', 'like', "%{$term}%");
                })
                ->orWhereHas('assignedAgent', function (Builder $aq) use ($term): void {
                    $aq->where('name', 'like', "%{$term}%")
                        ->orWhere('agent_id', 'like', "%{$term}%");
                });
        });
    }
}
