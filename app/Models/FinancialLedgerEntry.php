<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialLedgerEntry extends Model
{
    use HasFactory;

    protected $table = 'financial_ledger_entries';

    public const DIRECTION_DEBIT = 'DEBIT';

    public const DIRECTION_CREDIT = 'CREDIT';

    public const HEAD_PRINCIPAL_PAYOUT = 'PRINCIPAL_PAYOUT';

    public const HEAD_INTEREST_EXPENSE = 'INTEREST_EXPENSE';

    public const HEAD_PRECLOSURE_DEDUCTION_INCOME = 'PRECLOSURE_DEDUCTION_INCOME';

    public const HEAD_LATE_PENALTY_INCOME = 'LATE_PENALTY_INCOME';

    public const HEAD_PENALTY_WAIVER = 'PENALTY_WAIVER';

    public const HEAD_COMMISSION_REVERSAL = 'COMMISSION_REVERSAL';

    public const HEAD_COMMISSION_PAYABLE_LIABILITY = 'COMMISSION_PAYABLE_LIABILITY';

    public const HEAD_COMMISSION_CLAWBACK_RECEIVABLE = 'COMMISSION_CLAWBACK_RECEIVABLE';

    public const HEAD_PREPAID_RETURNS_RECOVERY = 'PREPAID_RETURNS_RECOVERY';

    public const HEAD_CASH_BANK_PAYOUT = 'CASH_BANK_PAYOUT';

    protected $fillable = [
        'entry_number',
        'voucher_number',
        'branch_id',
        'deposit_id',
        'deposit_settlement_id',
        'deposit_collection_id',
        'commission_id',
        'customer_id',
        'agent_id',
        'entry_date',
        'account_head',
        'direction',
        'amount',
        'narration',
        'idempotency_key',
        'metadata',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DepositSettlement::class, 'deposit_settlement_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DepositCollection::class, 'deposit_collection_id');
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class, 'commission_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getHeadLabel(): string
    {
        return match ($this->account_head) {
            self::HEAD_PRINCIPAL_PAYOUT => 'Deposit Principal Payout',
            self::HEAD_INTEREST_EXPENSE => 'Deposit Interest Expense',
            self::HEAD_PRECLOSURE_DEDUCTION_INCOME => 'Premature Closure Deduction Income',
            self::HEAD_LATE_PENALTY_INCOME => 'RD Late Installment Penalty Income',
            self::HEAD_PENALTY_WAIVER => 'RD Penalty Waiver Concession',
            self::HEAD_COMMISSION_REVERSAL => 'Commission Reversal',
            self::HEAD_COMMISSION_PAYABLE_LIABILITY => 'Agency Commission Payable Liability',
            self::HEAD_COMMISSION_CLAWBACK_RECEIVABLE => 'Commission Clawback Receivable',
            self::HEAD_PREPAID_RETURNS_RECOVERY => 'Prepaid Periodic Returns Recovery',
            self::HEAD_CASH_BANK_PAYOUT => 'Cash / Bank Settlement Outflow',
            default => str_replace('_', ' ', (string) $this->account_head),
        };
    }
}
