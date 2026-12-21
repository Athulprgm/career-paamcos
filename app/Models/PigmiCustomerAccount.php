<?php

namespace App\Models;

use App\Services\NumberingService;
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
            : $this->ledgers()->get(['id', 'entry_type', 'amount', 'collection_date']);

        $totalInterest = 0.0;
        foreach ($entries as $entry) {
            if (strtoupper((string) $entry->entry_type) !== 'CREDIT' || ! $entry->collection_date) {
                continue;
            }

            $entryDate = Carbon::parse($entry->collection_date)->startOfDay();
            $days = max(0, (int) $entryDate->diffInDays($asOfDate, false));
            if ($days <= 0) {
                continue;
            }

            $totalInterest += ((float) $entry->amount) * ($rate / 100) * ($days / 365);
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
