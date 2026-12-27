<?php

namespace App\Models;

use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShareAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'share_accounts';

    public const SHARE_VALUE = 100.00;

    public const MIN_AGENT_INITIAL_SHARES = 5;

    public const MIN_CUSTOMER_INITIAL_SHARES = 1;

    public const HOLDER_AGENT = 'AGENT';

    public const HOLDER_CUSTOMER = 'CUSTOMER';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_SUSPENDED = 'SUSPENDED';

    protected $fillable = [
        'share_account_number',
        'holder_type',
        'agent_id',
        'customer_id',
        'branch_id',
        'introduced_by_agent_id',
        'share_price',
        'total_shares',
        'total_amount',
        'status',
        'first_allotted_at',
        'last_purchase_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'share_price' => 'decimal:2',
            'total_shares' => 'integer',
            'total_amount' => 'decimal:2',
            'first_allotted_at' => 'datetime',
            'last_purchase_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ShareAccount $account): void {
            if (empty($account->share_account_number)) {
                $account->share_account_number = static::generateAccountNumber();
            }
            if ($account->share_price === null) {
                $account->share_price = self::SHARE_VALUE;
            }
            if (empty($account->created_by) && auth()->check()) {
                $account->created_by = auth()->id();
            }
        });
    }

    public static function generateAccountNumber(): string
    {
        return app(NumberingService::class)->generateNext('share_account');
    }

    public static function minimumInitialSharesFor(string $holderType): int
    {
        return strtoupper(trim($holderType)) === self::HOLDER_AGENT
            ? self::MIN_AGENT_INITIAL_SHARES
            : self::MIN_CUSTOMER_INITIAL_SHARES;
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function introducedByAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'introduced_by_agent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ShareTransaction::class, 'share_account_id')->latest('id');
    }

    public function approvedTransactions(): HasMany
    {
        return $this->hasMany(ShareTransaction::class, 'share_account_id')
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->latest('id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'auditable_id')
            ->where('auditable_type', self::class)
            ->latest();
    }

    // ─── Accessors & Helpers ─────────────────────────────────────────────────

    public function getHolderNameAttribute(): string
    {
        if ($this->holder_type === self::HOLDER_AGENT) {
            return (string) ($this->agent?->name ?? 'Agent');
        }

        return (string) ($this->customer?->name ?? 'Customer');
    }

    public function getHolderCodeAttribute(): string
    {
        if ($this->holder_type === self::HOLDER_AGENT) {
            return (string) ($this->agent?->member_code ?? $this->agent?->agent_id ?? ('AGT#'.$this->agent_id));
        }

        return (string) ($this->customer?->customer_number ?? ('CUST#'.$this->customer_id));
    }

    public function getHolderPhoneAttribute(): ?string
    {
        if ($this->holder_type === self::HOLDER_AGENT) {
            return $this->agent?->phone;
        }

        return $this->customer?->mobile;
    }

    public function getMinimumInitialSharesAttribute(): int
    {
        return static::minimumInitialSharesFor((string) $this->holder_type);
    }

    public function hasApprovedShares(): bool
    {
        return (int) $this->total_shares > 0;
    }

    /**
     * All issued certificate numbers for this shareholding account (latest first).
     *
     * @return array<int, string>
     */
    public function getCertificateNumbersAttribute(): array
    {
        $txs = $this->relationLoaded('approvedTransactions')
            ? $this->getRelation('approvedTransactions')
            : $this->approvedTransactions()->get(['id', 'certificate_number']);

        return $txs->pluck('certificate_number')
            ->map(fn ($v): string => strtoupper(trim((string) $v)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function getLatestCertificateNumberAttribute(): ?string
    {
        return $this->certificate_numbers[0] ?? null;
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'badge-active',
            self::STATUS_SUSPENDED => 'badge-inactive',
            default => 'badge-pending',
        };
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeOfType(Builder $query, string $holderType): Builder
    {
        return $query->where('holder_type', strtoupper(trim($holderType)));
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $clean = trim($term);

        return $query->where(function (Builder $q) use ($clean) {
            $q->where('share_account_number', 'like', "%{$clean}%")
                ->orWhereHas('transactions', function (Builder $tq) use ($clean) {
                    $tq->where('certificate_number', 'like', "%{$clean}%")
                        ->orWhere('transaction_number', 'like', "%{$clean}%")
                        ->orWhere('receipt_number', 'like', "%{$clean}%");
                })
                ->orWhereHas('agent', function (Builder $aq) use ($clean) {
                    $aq->where('name', 'like', "%{$clean}%")
                        ->orWhere('agent_id', 'like', "%{$clean}%")
                        ->orWhere('member_code', 'like', "%{$clean}%")
                        ->orWhere('phone', 'like', "%{$clean}%");
                })
                ->orWhereHas('customer', function (Builder $cq) use ($clean) {
                    $cq->where('name', 'like', "%{$clean}%")
                        ->orWhere('customer_number', 'like', "%{$clean}%")
                        ->orWhere('mobile', 'like', "%{$clean}%");
                });
        });
    }
}
