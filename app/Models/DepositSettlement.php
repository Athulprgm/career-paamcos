<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DepositSettlement extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'deposit_settlements';

    public const TYPE_MATURITY = 'MATURITY';

    public const TYPE_PREMATURE_BEFORE_ELIGIBILITY = 'PREMATURE_BEFORE_ELIGIBILITY';

    public const TYPE_PREMATURE_ELIGIBLE = 'PREMATURE_ELIGIBLE';

    public const STATUS_PENDING_APPROVAL = 'PENDING_APPROVAL';

    public const STATUS_APPROVED = 'APPROVED';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'settlement_number',
        'voucher_number',
        'deposit_id',
        'branch_id',
        'customer_id',
        'policy_id',
        'policy_version',
        'policy_snapshot',
        'settlement_type',
        'status',
        'closure_date',
        'eligibility_date',
        'elapsed_days',
        'elapsed_months',
        'principal_amount',
        'gross_interest_amount',
        'effective_interest_rate',
        'deduction_percent',
        'deduction_amount',
        'unpaid_penalty_deduction',
        'already_paid_returns_deduction',
        'net_payout_amount',
        'payment_mode',
        'payment_reference',
        'idempotency_key',
        'active_deposit_lock_key',
        'remarks',
        'rejection_reason',
        'requested_by',
        'requested_at',
        'approved_by',
        'approved_at',
        'completed_by',
        'completed_at',
        'rejected_by',
        'rejected_at',
        'commissions_cancelled_count',
        'commissions_cancelled_amount',
        'commissions_clawback_count',
        'commissions_clawback_amount',
        'calculation_breakdown',
    ];

    protected function casts(): array
    {
        return [
            'policy_version' => 'integer',
            'policy_snapshot' => 'array',
            'closure_date' => 'date',
            'eligibility_date' => 'date',
            'elapsed_days' => 'integer',
            'elapsed_months' => 'integer',
            'principal_amount' => 'decimal:2',
            'gross_interest_amount' => 'decimal:2',
            'effective_interest_rate' => 'decimal:2',
            'deduction_percent' => 'decimal:2',
            'deduction_amount' => 'decimal:2',
            'unpaid_penalty_deduction' => 'decimal:2',
            'already_paid_returns_deduction' => 'decimal:2',
            'net_payout_amount' => 'decimal:2',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'rejected_at' => 'datetime',
            'commissions_cancelled_count' => 'integer',
            'commissions_cancelled_amount' => 'decimal:2',
            'commissions_clawback_count' => 'integer',
            'commissions_clawback_amount' => 'decimal:2',
            'calculation_breakdown' => 'array',
        ];
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(DepositPreclosurePolicy::class, 'policy_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(FinancialLedgerEntry::class, 'deposit_settlement_id');
    }

    public function commissionClawbacks(): HasMany
    {
        return $this->hasMany(CommissionClawback::class, 'deposit_settlement_id');
    }

    public function isPendingApproval(): bool
    {
        return $this->status === self::STATUS_PENDING_APPROVAL;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isPremature(): bool
    {
        return $this->settlement_type !== self::TYPE_MATURITY;
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'badge bg-success text-white',
            self::STATUS_APPROVED => 'badge bg-primary text-white',
            self::STATUS_PENDING_APPROVAL => 'badge bg-warning text-dark',
            self::STATUS_REJECTED, self::STATUS_CANCELLED => 'badge bg-danger text-white',
            default => 'badge bg-secondary text-white',
        };
    }

    public static function lockKeyForDeposit(int $depositId): string
    {
        return 'DEP-'.$depositId;
    }
}
