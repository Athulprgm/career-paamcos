<?php

namespace App\Models;

use App\Services\CurrencyFormatter;
use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShareTransaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'share_transactions';

    public const PURCHASE_INITIAL = 'INITIAL';

    public const PURCHASE_ADDITIONAL = 'ADDITIONAL';

    public const STATUS_PENDING_VERIFICATION = 'PENDING_VERIFICATION';

    public const STATUS_VERIFIED = 'VERIFIED';

    public const STATUS_APPROVED = 'APPROVED';

    public const STATUS_REJECTED = 'REJECTED';

    public const PAYMENT_MODE_CASH = 'CASH';

    public const PAYMENT_MODE_BANK_TRANSFER = 'BANK_TRANSFER';

    public const PAYMENT_MODE_CHEQUE = 'CHEQUE';

    public const PAYMENT_MODE_ONLINE_UPI = 'ONLINE_UPI';

    public const PAYMENT_MODE_DD = 'DEMAND_DRAFT';

    /**
     * @var array<int, string>
     */
    public const PAYMENT_MODES = [
        self::PAYMENT_MODE_CASH,
        self::PAYMENT_MODE_BANK_TRANSFER,
        self::PAYMENT_MODE_CHEQUE,
        self::PAYMENT_MODE_ONLINE_UPI,
        self::PAYMENT_MODE_DD,
    ];

    protected $fillable = [
        'transaction_number',
        'share_account_id',
        'holder_type',
        'agent_id',
        'customer_id',
        'branch_id',
        'purchase_type',
        'shares_count',
        'share_price',
        'amount',
        'balance_before_shares',
        'balance_after_shares',
        'payment_mode',
        'payment_reference',
        'payment_date',
        'receipt_number',
        'certificate_number',
        'share_range_from',
        'share_range_to',
        'idempotency_key',
        'status',
        'remarks',
        'verification_remarks',
        'rejection_reason',
        'created_by',
        'verified_by',
        'verified_at',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'shares_count' => 'integer',
            'share_price' => 'decimal:2',
            'amount' => 'decimal:2',
            'balance_before_shares' => 'integer',
            'balance_after_shares' => 'integer',
            'share_range_from' => 'integer',
            'share_range_to' => 'integer',
            'payment_date' => 'date',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ShareTransaction $tx): void {
            if (empty($tx->transaction_number)) {
                $tx->transaction_number = static::generateTransactionNumber();
            }
            if (empty($tx->receipt_number)) {
                $tx->receipt_number = static::generateReceiptNumber();
            }
            if ($tx->share_price === null) {
                $tx->share_price = ShareAccount::SHARE_VALUE;
            }
            if (empty($tx->payment_date)) {
                $tx->payment_date = now()->toDateString();
            }
            if (empty($tx->created_by) && auth()->check()) {
                $tx->created_by = auth()->id();
            }
        });

        static::saving(function (ShareTransaction $tx): void {
            if (array_key_exists('certificate_number', $tx->attributes)) {
                $cleanCert = strtoupper(trim((string) ($tx->attributes['certificate_number'] ?? '')));
                $tx->attributes['certificate_number'] = $cleanCert !== '' ? $cleanCert : null;
            }
        });
    }

    public static function generateTransactionNumber(): string
    {
        return app(NumberingService::class)->generateNext('share_purchase');
    }

    public static function generateReceiptNumber(): string
    {
        return app(NumberingService::class)->generateNext('share_receipt');
    }

    public static function generateCertificateNumber(): string
    {
        return app(NumberingService::class)->generateNext('share_certificate');
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function shareAccount(): BelongsTo
    {
        return $this->belongsTo(ShareAccount::class, 'share_account_id');
    }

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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'auditable_id')
            ->where('auditable_type', self::class)
            ->latest();
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function isPendingVerification(): bool
    {
        return $this->status === self::STATUS_PENDING_VERIFICATION;
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function canBeVerified(): bool
    {
        return $this->status === self::STATUS_PENDING_VERIFICATION;
    }

    public function canBeApproved(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function canBeRejected(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_VERIFICATION, self::STATUS_VERIFIED], true);
    }

    public function getHolderNameAttribute(): string
    {
        if ($this->holder_type === ShareAccount::HOLDER_AGENT) {
            return (string) ($this->agent?->name ?? $this->shareAccount?->holder_name ?? 'Agent');
        }

        return (string) ($this->customer?->name ?? $this->shareAccount?->holder_name ?? 'Customer');
    }

    public function getHolderCodeAttribute(): string
    {
        if ($this->holder_type === ShareAccount::HOLDER_AGENT) {
            return (string) ($this->agent?->member_code ?? $this->agent?->agent_id ?? $this->shareAccount?->holder_code ?? '');
        }

        return (string) ($this->customer?->customer_number ?? $this->shareAccount?->holder_code ?? '');
    }

    public function getDistinctiveRangeLabelAttribute(): ?string
    {
        if ($this->share_range_from === null || $this->share_range_to === null) {
            return null;
        }

        $from = str_pad((string) $this->share_range_from, 6, '0', STR_PAD_LEFT);
        $to = str_pad((string) $this->share_range_to, 6, '0', STR_PAD_LEFT);

        return $this->share_range_from === $this->share_range_to
            ? $from
            : "{$from} – {$to}";
    }

    /**
     * Resolve normalized display fields for the official A4 landscape share certificate.
     *
     * @return array{
     *     certificate_number: string,
     *     issue_date: string,
     *     branch_name: string,
     *     membership_no: string,
     *     holder_name: string,
     *     address: string,
     *     age_gender: string,
     *     nominee_name: string,
     *     nominee_relation: string,
     *     share_units: string,
     *     share_price: string,
     *     share_amount: string,
     *     amount_in_words: string,
     *     share_account_number: string,
     *     distinctive_range: string|null,
     *     transaction_number: string,
     *     approver_name: string|null
     * }
     */
    public function certificateDetails(): array
    {
        $isAgent = $this->holder_type === ShareAccount::HOLDER_AGENT;
        $customer = $this->customer;
        $agent = $this->agent;

        $branchName = $this->branch?->name
            ?? ($isAgent ? $agent?->branch?->name : $customer?->branch?->name)
            ?? 'Head Office';

        $address = '—';
        if ($isAgent && $agent) {
            $parts = array_filter([
                trim((string) $agent->address),
                trim((string) $agent->place),
            ], fn (string $part): bool => $part !== '');
            if (! empty($parts)) {
                $address = implode(', ', array_unique($parts));
            }
        } elseif ($customer) {
            $rawAddress = trim((string) $customer->address);
            $pinCode = trim((string) $customer->pin_code);
            if ($rawAddress !== '' && $pinCode !== '' && ! str_contains($rawAddress, $pinCode)) {
                $address = "{$rawAddress}, PIN: {$pinCode}";
            } elseif ($rawAddress !== '') {
                $address = $rawAddress;
            } elseif ($pinCode !== '') {
                $address = "PIN: {$pinCode}";
            }
        }

        $ageGender = '—';
        if (! $isAgent && $customer && $customer->date_of_birth) {
            $age = $customer->date_of_birth->age;
            $ageGender = "{$age} Years";
        }

        $nomineeName = '—';
        $nomineeRelation = '—';
        if (! $isAgent && $customer) {
            $latestNomineeDeposit = $customer->relationLoaded('deposits')
                ? $customer->deposits->first(fn (Deposit $d): bool => ! empty($d->nominee_name))
                : $customer->deposits()
                    ->whereNotNull('nominee_name')
                    ->where('nominee_name', '!=', '')
                    ->latest('id')
                    ->first(['id', 'nominee_name', 'nominee_relation']);

            if ($latestNomineeDeposit) {
                $nomineeName = (string) $latestNomineeDeposit->nominee_name;
                $nomineeRelation = trim((string) ($latestNomineeDeposit->nominee_relation ?? '')) !== ''
                    ? (string) $latestNomineeDeposit->nominee_relation
                    : '—';
            }
        }

        $amountInWords = trim(CurrencyFormatter::toWords((float) $this->amount, true));
        if ($amountInWords !== '' && ! str_ends_with(strtolower($amountInWords), 'only')) {
            $amountInWords .= ' Only';
        }

        return [
            'certificate_number' => (string) ($this->certificate_number ?? '—'),
            'issue_date' => $this->approved_at?->format('d-m-Y') ?? $this->payment_date?->format('d-m-Y') ?? '—',
            'branch_name' => (string) $branchName,
            'membership_no' => $this->holder_code !== '' ? $this->holder_code : '—',
            'holder_name' => $this->holder_name,
            'address' => $address,
            'age_gender' => $ageGender,
            'nominee_name' => $nomineeName,
            'nominee_relation' => $nomineeRelation,
            'share_units' => number_format((int) $this->shares_count),
            'share_price' => number_format((float) $this->share_price, 0),
            'share_amount' => 'Rs. '.CurrencyFormatter::formatIndianNumber($this->amount, 2).'/-',
            'amount_in_words' => $amountInWords !== '' ? $amountInWords : '—',
            'share_account_number' => (string) ($this->shareAccount?->share_account_number ?? '—'),
            'distinctive_range' => $this->distinctive_range_label,
            'transaction_number' => (string) $this->transaction_number,
            'approver_name' => $this->approver?->name,
        ];
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'badge-active',
            self::STATUS_VERIFIED => 'bg-info-subtle text-info-emphasis border border-info-subtle badge',
            self::STATUS_REJECTED => 'badge-inactive',
            default => 'badge-pending',
        };
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $clean = trim($term);

        return $query->where(function (Builder $q) use ($clean) {
            $q->where('transaction_number', 'like', "%{$clean}%")
                ->orWhere('receipt_number', 'like', "%{$clean}%")
                ->orWhere('certificate_number', 'like', "%{$clean}%")
                ->orWhere('payment_reference', 'like', "%{$clean}%")
                ->orWhereHas('shareAccount', fn (Builder $sa) => $sa->where('share_account_number', 'like', "%{$clean}%"))
                ->orWhereHas('agent', function (Builder $aq) use ($clean) {
                    $aq->where('name', 'like', "%{$clean}%")
                        ->orWhere('agent_id', 'like', "%{$clean}%")
                        ->orWhere('member_code', 'like', "%{$clean}%");
                })
                ->orWhereHas('customer', function (Builder $cq) use ($clean) {
                    $cq->where('name', 'like', "%{$clean}%")
                        ->orWhere('customer_number', 'like', "%{$clean}%");
                });
        });
    }
}
