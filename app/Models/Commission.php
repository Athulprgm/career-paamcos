<?php

namespace App\Models;

use App\Services\CommissionService;
use App\Services\NumberingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Commission extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'commission_ledgers';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_APPROVED = 'APPROVED';

    public const STATUS_PAYABLE = 'PAYABLE';

    public const STATUS_PAID = 'PAID';

    public const STATUS_REJECTED = 'REJECTED';

    public const TYPE_SPOT = 'spot';

    public const TYPE_REGULAR = 'regular';

    public const ALLOCATION_DIRECT = 'direct';

    public const ALLOCATION_OVERRIDE = 'override';

    public const ALLOCATION_GAP = 'gap';

    protected $fillable = [
        'commission_number',
        'commission_id',
        'agent_id',
        'source_agent_id',
        'branch_id',
        'customer_id',
        'lead_id',
        'deposit_id',
        'deposit_scheme_id',
        'deposit_collection_id',
        'collection_payment_id',
        'rule_id',
        'commission_type',
        'is_override',
        'allocation_type',
        'is_gap',
        'base_amount',
        'rate',
        'commission_rate',
        'calculated_amount',
        'commission_amount',
        'clawback_deducted_amount',
        'status',
        'period',
        'transaction_date',
        'created_by',
        'approved_by',
        'approved_at',
        'paid_by',
        'paid_at',
        'payment_date',
        'payment_method',
        'payment_reference',
        'reference_number',
        'payment_notes',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'notes',
        'member_code',
        'rank_id',
        'original_rank_id',
        'original_rank_level',
        'original_rank_name',
        'recipient_rank_level',
        'recipient_rank_name',
        'missing_ranks',
        'allocation_reason',
        'payout_year',
        'payout_remarks',
    ];

    protected $casts = [
        'base_amount' => 'decimal:2',
        'rate' => 'decimal:3',
        'commission_rate' => 'decimal:3',
        'calculated_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'clawback_deducted_amount' => 'decimal:2',
        'payout_year' => 'integer',
        'is_override' => 'boolean',
        'is_gap' => 'boolean',
        'original_rank_level' => 'integer',
        'recipient_rank_level' => 'integer',
        'missing_ranks' => 'array',
        'transaction_date' => 'date',
        'payment_date' => 'date',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Commission $commission) {
            if (empty($commission->commission_number)) {
                $commission->commission_number = static::generateCommissionNumber();
            }
            if (empty($commission->commission_id)) {
                $commission->commission_id = $commission->commission_number;
            }
            if (empty($commission->commission_type)) {
                $commission->commission_type = self::TYPE_REGULAR;
            }
            if (empty($commission->period)) {
                $commission->period = now()->format('Y-m');
            }
            if (empty($commission->status)) {
                $commission->status = self::STATUS_PENDING;
            }
            if (empty($commission->commission_amount) && ! empty($commission->calculated_amount)) {
                $commission->commission_amount = $commission->calculated_amount;
            }
            if (empty($commission->commission_rate) && ! empty($commission->rate)) {
                $commission->commission_rate = $commission->rate;
            }
            if (empty($commission->rate) && ! empty($commission->commission_rate)) {
                $commission->rate = $commission->commission_rate;
            }
            if (empty($commission->calculated_amount) && ! empty($commission->commission_amount)) {
                $commission->calculated_amount = $commission->commission_amount;
            }
            if (empty($commission->created_by) && auth()->check()) {
                $commission->created_by = auth()->id();
            }
            if (empty($commission->member_code) && $commission->agent) {
                $commission->member_code = $commission->agent->member_code ?? $commission->agent->agent_id;
            }
            if (empty($commission->rank_id) && $commission->agent) {
                $commission->rank_id = $commission->agent->rank_id;
            }
            if ($commission->is_gap) {
                $commission->allocation_type = self::ALLOCATION_GAP;
                $commission->is_override = true;
            } elseif (empty($commission->allocation_type)) {
                $commission->allocation_type = $commission->is_override
                    ? self::ALLOCATION_OVERRIDE
                    : self::ALLOCATION_DIRECT;
            } else {
                $commission->is_gap = $commission->allocation_type === self::ALLOCATION_GAP;
            }
            if (empty($commission->source_agent_id) && ! $commission->is_override && ! $commission->is_gap) {
                $commission->source_agent_id = $commission->agent_id;
            }
            if (empty($commission->transaction_date)) {
                $commission->transaction_date = now()->toDateString();
            }
            if (! $commission->is_gap && empty($commission->original_rank_id) && ! empty($commission->rank_id)) {
                $commission->original_rank_id = $commission->rank_id;
            }
            if ($commission->agent && $commission->agent->relationLoaded('rank') && $commission->agent->rank) {
                $agentRank = $commission->agent->rank;
                if ($commission->recipient_rank_level === null) {
                    $commission->recipient_rank_level = (int) ($agentRank->level ?? $agentRank->sort_order ?? 0) ?: null;
                }
                if (empty($commission->recipient_rank_name)) {
                    $commission->recipient_rank_name = $agentRank->name;
                }
                if (! $commission->is_gap) {
                    if ($commission->original_rank_level === null) {
                        $commission->original_rank_level = $commission->recipient_rank_level;
                    }
                    if (empty($commission->original_rank_name)) {
                        $commission->original_rank_name = $commission->recipient_rank_name;
                    }
                }
            }
        });

        static::deleted(function (Commission $commission) {
            CommissionRankAllocation::where('commission_ledger_id', $commission->id)
                ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                ->update([
                    'status' => CommissionRankAllocation::STATUS_REVERSED,
                    'active_unique_key' => null,
                ]);
        });
    }

    // ─── Dual-column compatibility accessors ──────────────────────────────────

    public function getCommissionNumberAttribute(): ?string
    {
        return $this->attributes['commission_number'] ?? $this->attributes['commission_id'] ?? null;
    }

    public function setCommissionNumberAttribute($value): void
    {
        $this->attributes['commission_number'] = $value;
        if (empty($this->attributes['commission_id'])) {
            $this->attributes['commission_id'] = $value;
        }
    }

    public function getRateAttribute(): float
    {
        return (float) ($this->attributes['commission_rate'] ?? $this->attributes['rate'] ?? 0.00);
    }

    public function setRateAttribute($value): void
    {
        $this->attributes['commission_rate'] = $value;
    }

    public function getCalculatedAmountAttribute(): float
    {
        return (float) ($this->attributes['commission_amount'] ?? $this->attributes['calculated_amount'] ?? 0.00);
    }

    public function setCalculatedAmountAttribute($value): void
    {
        $this->attributes['commission_amount'] = $value;
    }

    public function getReferenceNumberAttribute(): ?string
    {
        return $this->attributes['payment_reference'] ?? null;
    }

    public function setReferenceNumberAttribute($value): void
    {
        $this->attributes['payment_reference'] = $value;
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function agent()
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function sourceAgent()
    {
        return $this->belongsTo(Agent::class, 'source_agent_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function deposit()
    {
        return $this->belongsTo(Deposit::class, 'deposit_id');
    }

    public function originalRank()
    {
        return $this->belongsTo(AgentRank::class, 'original_rank_id');
    }

    public function rankAllocations()
    {
        return $this->hasMany(CommissionRankAllocation::class, 'commission_ledger_id')
            ->orderBy('original_rank_level');
    }

    public function scheme()
    {
        return $this->belongsTo(DepositScheme::class, 'deposit_scheme_id');
    }

    public function collection()
    {
        return $this->belongsTo(DepositCollection::class, 'deposit_collection_id');
    }

    public function collectionPayment()
    {
        return $this->belongsTo(CollectionPayment::class, 'collection_payment_id');
    }

    public function rule()
    {
        return $this->belongsTo(CommissionRule::class, 'rule_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function rejecter()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class, 'auditable_id')
            ->where('auditable_type', self::class)
            ->latest();
    }

    // ─── Status Workflow Helpers ──────────────────────────────────────────────

    public function isPending(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_APPROVED;
    }

    public function isPayable(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_PAYABLE;
    }

    public function isPaid(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_PAID;
    }

    public function isRejected(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_REJECTED;
    }

    /**
     * Date from which a future-period commission may be processed, or null when it is already due.
     */
    public function dueFrom(): ?CarbonInterface
    {
        if ($this->isSpot()) {
            return null;
        }

        // Money already received for the installment earns it, even when collected in advance.
        if ($this->collection_payment_id || $this->isCoveredByReceivedInstallment()) {
            return null;
        }

        $dates = collect();

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->period)) {
            $dates->push(Carbon::createFromFormat('!Y-m', $this->period));
        }

        if ((int) $this->payout_year > 1 && $this->deposit?->start_date) {
            $dates->push(Carbon::parse($this->deposit->start_date)->startOfDay()->addYearsNoOverflow($this->payout_year - 1));
        }

        $dueFrom = $dates->max();

        return $dueFrom?->isFuture() ? $dueFrom : null;
    }

    private function isCoveredByReceivedInstallment(): bool
    {
        $collection = $this->deposit_collection_id ? $this->collection : null;

        return $collection?->status === DepositCollection::STATUS_PAID
            && $collection->due_date
            && (string) $this->period <= Carbon::parse($collection->due_date)->format('Y-m');
    }

    public function getNetPayableAmountAttribute(): float
    {
        return (float) bcsub((string) ($this->attributes['commission_amount'] ?? '0'), (string) ($this->attributes['clawback_deducted_amount'] ?? '0'), 2);
    }

    public function canBeApproved(): bool
    {
        return $this->isPending();
    }

    public function canBeRejected(): bool
    {
        return $this->isPending();
    }

    public function canBeMarkedPayable(): bool
    {
        return $this->isApproved();
    }

    public function canBePaid(): bool
    {
        return $this->isPayable();
    }

    public function getStatusBadgeClass(): string
    {
        return match (strtoupper((string) $this->status)) {
            self::STATUS_PENDING => 'badge-pending',
            self::STATUS_APPROVED => 'badge bg-primary text-white',
            self::STATUS_PAYABLE => 'badge-active',
            self::STATUS_PAID => 'badge-paid',
            self::STATUS_REJECTED => 'badge-rejected',
            default => 'badge bg-light text-dark border',
        };
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopeSearch($query, $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('commission_number', 'like', "%{$term}%")
                ->orWhere('commission_id', 'like', "%{$term}%")
                ->orWhere('payment_reference', 'like', "%{$term}%")
                ->orWhereHas('agent', function ($aq) use ($term) {
                    $aq->where('name', 'like', "%{$term}%")
                        ->orWhere('agent_id', 'like', "%{$term}%");
                })
                ->orWhereHas('customer', function ($cq) use ($term) {
                    $cq->where('name', 'like', "%{$term}%")
                        ->orWhere('customer_number', 'like', "%{$term}%");
                })
                ->orWhereHas('deposit', function ($dq) use ($term) {
                    $dq->where('deposit_number', 'like', "%{$term}%");
                })
                ->orWhereHas('collection', function ($cq) use ($term) {
                    $cq->where('collection_number', 'like', "%{$term}%");
                });
        });
    }

    public function scopeByBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    public function scopeByAgent($query, $agentId)
    {
        return $query->where('agent_id', $agentId);
    }

    public function scopeByPeriod($query, $period)
    {
        return $query->where('period', $period);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', strtoupper((string) $status));
    }

    public function scopeByScheme($query, $schemeId)
    {
        return $query->where(function ($q) use ($schemeId) {
            $q->where('deposit_scheme_id', $schemeId)
                ->orWhereHas('deposit', fn ($dq) => $dq->where('deposit_scheme_id', $schemeId));
        });
    }

    public function scopeByPayoutYear($query, $year)
    {
        return $query->where('payout_year', (int) $year);
    }

    public function scopeSpot($query)
    {
        return $query->where('commission_type', self::TYPE_SPOT);
    }

    public function scopeRegular($query)
    {
        return $query->where(function ($q) {
            $q->where('commission_type', self::TYPE_REGULAR)
                ->orWhereNull('commission_type');
        });
    }

    public function scopeByCommissionType($query, ?string $type)
    {
        if (empty($type) || strtolower($type) === 'all') {
            return $query;
        }

        $cleanType = strtolower(trim($type));
        if ($cleanType === self::TYPE_SPOT) {
            return $query->where('commission_type', self::TYPE_SPOT);
        }

        return $query->where(function ($q) {
            $q->where('commission_type', self::TYPE_REGULAR)
                ->orWhereNull('commission_type');
        });
    }

    public function scopeOverridesOnly($query)
    {
        return $query->where('is_override', true);
    }

    public function scopeDirectOnly($query)
    {
        return $query->where('is_override', false)->where('is_gap', false);
    }

    public function scopeGapOnly($query)
    {
        return $query->where('is_gap', true);
    }

    public function scopeNonGapOnly($query)
    {
        return $query->where(function ($q) {
            $q->where('is_gap', false)->orWhereNull('is_gap');
        });
    }

    public function scopeByAllocationType($query, ?string $allocationType)
    {
        if (empty($allocationType) || strtolower($allocationType) === 'all') {
            return $query;
        }

        $clean = strtolower(trim($allocationType));

        return match ($clean) {
            self::ALLOCATION_GAP => $query->where('is_gap', true),
            self::ALLOCATION_OVERRIDE => $query->where('is_override', true)->where(function ($q) {
                $q->where('is_gap', false)->orWhereNull('is_gap');
            }),
            self::ALLOCATION_DIRECT => $query->where('is_override', false)->where(function ($q) {
                $q->where('is_gap', false)->orWhereNull('is_gap');
            }),
            default => $query,
        };
    }

    public function isGap(): bool
    {
        return (bool) ($this->is_gap ?? false) || ($this->allocation_type ?? null) === self::ALLOCATION_GAP;
    }

    public function isDirect(): bool
    {
        return ! $this->isGap() && ! (bool) ($this->is_override ?? false);
    }

    public function isOccupiedOverride(): bool
    {
        return ! $this->isGap() && (bool) ($this->is_override ?? false);
    }

    /**
     * Determine whether this entry is a Year 1 Regular Override (Ranks 2..ownRank)
     * credited to the same originating agent.
     */
    public function isSelfOverride(): bool
    {
        return $this->isOccupiedOverride()
            && $this->source_agent_id !== null
            && (int) $this->source_agent_id === (int) $this->agent_id;
    }

    public function getAllocationTypeLabel(): string
    {
        if ($this->hasCombinedSuperAdminOwnRank()) {
            return 'Super Admin + Gap';
        }

        if ($this->isGap()) {
            return 'Gap Commission';
        }

        if ($this->isSelfOverride()) {
            return 'Regular Override';
        }

        return $this->is_override ? 'Hierarchy Override' : 'Direct Commission';
    }

    /**
     * Determine whether this Gap commission ledger record also bundles the Super Admin's own apex rank commission.
     */
    public function hasCombinedSuperAdminOwnRank(): bool
    {
        if (! $this->isGap()) {
            return false;
        }

        $items = is_array($this->missing_ranks) ? $this->missing_ranks : [];
        if ($items === []) {
            return false;
        }

        $recipientLevel = (int) ($this->recipient_rank_level ?? 0);
        $originalLevel = (int) ($this->original_rank_level ?? 0);
        if ($recipientLevel < 12 && $originalLevel < 12) {
            return false;
        }

        $gapRateSum = 0.0;
        $gapAmtSum = 0.0;
        foreach ($items as $item) {
            $gapRateSum += (float) ($item['rate'] ?? 0);
            $gapAmtSum += (float) ($item['amount'] ?? 0);
        }

        return ((float) $this->rate - $gapRateSum) > 0.0005
            || ((float) $this->calculated_amount - $gapAmtSum) > 0.005;
    }

    /**
     * Break a gap commission record into vacant-rank gap portion and optional bundled Super Admin own-rank portion.
     *
     * @return array{
     *     has_own: bool,
     *     gap_rate: float,
     *     gap_amount: float,
     *     own_rate: float,
     *     own_amount: float,
     *     own_rank_level: ?int,
     *     own_rank_name: ?string
     * }
     */
    public function getGapComponentSummary(): array
    {
        $items = is_array($this->missing_ranks) ? $this->missing_ranks : [];
        $gapRate = '0.000';
        $gapAmount = '0.00';

        foreach ($items as $item) {
            $gapRate = bcadd($gapRate, number_format((float) ($item['rate'] ?? 0), 3, '.', ''), 3);
            $gapAmount = bcadd($gapAmount, number_format((float) ($item['amount'] ?? 0), 2, '.', ''), 2);
        }

        $totalRate = number_format((float) ($this->rate ?? 0), 3, '.', '');
        $totalAmount = number_format((float) ($this->calculated_amount ?? 0), 2, '.', '');

        $hasOwn = $this->hasCombinedSuperAdminOwnRank();
        $ownRate = $hasOwn ? max(0.0, (float) bcsub($totalRate, $gapRate, 3)) : 0.0;
        $ownAmount = $hasOwn ? max(0.0, (float) bcsub($totalAmount, $gapAmount, 2)) : 0.0;

        return [
            'has_own' => $hasOwn,
            'gap_rate' => $hasOwn ? (float) $gapRate : (float) $totalRate,
            'gap_amount' => $hasOwn ? (float) $gapAmount : (float) $totalAmount,
            'own_rate' => $ownRate,
            'own_amount' => $ownAmount,
            'own_rank_level' => $hasOwn ? (int) ($this->original_rank_level ?? $this->recipient_rank_level ?? 12) : null,
            'own_rank_name' => $hasOwn ? ($this->original_rank_name ?? $this->recipient_rank_name ?? 'Deputy Director') : null,
        ];
    }

    public function getAllocationTypeBadgeClass(): string
    {
        if ($this->isGap()) {
            return 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle';
        }

        return $this->is_override ? 'badge pill-override' : 'badge pill-direct';
    }

    /**
     * Format missing rank levels covered by a gap commission into a concise label (e.g. "Ranks 2–4").
     */
    public function getMissingRanksSummary(): string
    {
        $items = is_array($this->missing_ranks) ? $this->missing_ranks : [];
        if ($items === []) {
            return '—';
        }

        $levels = collect($items)
            ->pluck('rank_level')
            ->filter(fn ($v) => $v !== null)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($levels === []) {
            return '—';
        }

        if (count($levels) === 1) {
            $first = $items[0];
            $name = $first['rank_name'] ?? null;

            return 'Rank '.$levels[0].($name ? " ({$name})" : '');
        }

        // Collapse consecutive runs (e.g. [2, 3, 4, 6, 7] => "Ranks 2–4, 6–7")
        $ranges = [];
        $start = $levels[0];
        $prev = $levels[0];

        for ($i = 1, $len = count($levels); $i < $len; $i++) {
            $lvl = $levels[$i];
            if ($lvl === $prev + 1) {
                $prev = $lvl;

                continue;
            }
            $ranges[] = $start === $prev ? (string) $start : "{$start}–{$prev}";
            $start = $lvl;
            $prev = $lvl;
        }
        $ranges[] = $start === $prev ? (string) $start : "{$start}–{$prev}";

        return 'Ranks '.implode(', ', $ranges);
    }

    /**
     * Break a direct commission OR self Regular Override ledger record into its underlying active rank components
     * (e.g., Year 1 Ranks 2–5 Regular Override or cumulative Ranks 1–7 from Year 2 onwards).
     *
     * @return array{
     *     has_dual_components: bool,
     *     is_cumulative: bool,
     *     ranks_summary: string,
     *     components: array<int, array{
     *         rank_id: ?int,
     *         rank_level: int,
     *         rank_name: string,
     *         is_facilitator: bool,
     *         component_type: string,
     *         rate: float,
     *         allocated_amount: float,
     *         reason: string
     *     }>
     * }
     */
    public function getRankComponentSummary(): array
    {
        if ($this->isGap()) {
            return ['has_dual_components' => false, 'is_cumulative' => false, 'ranks_summary' => '', 'components' => []];
        }

        $allocs = $this->relationLoaded('rankAllocations')
            ? $this->rankAllocations
            : $this->rankAllocations()->get();

        $activeDirect = $allocs
            ->filter(fn (CommissionRankAllocation $a): bool => ! $a->is_gap && $a->status === CommissionRankAllocation::STATUS_ACTIVE)
            ->sortBy('original_rank_level')
            ->values();

        if ($activeDirect->isEmpty()) {
            return ['has_dual_components' => false, 'is_cumulative' => false, 'ranks_summary' => '', 'components' => []];
        }

        $facRank = AgentRank::facilitator();
        $facLevel = (int) ($facRank?->level ?? 1);
        $recipientLevel = (int) ($this->recipient_rank_level ?? 0);

        $components = $activeDirect->map(function (CommissionRankAllocation $a) use ($facRank, $facLevel, $recipientLevel): array {
            $lvl = (int) $a->original_rank_level;
            $isFac = ($facRank !== null && (int) $a->original_rank_id === (int) $facRank->id) || $lvl === $facLevel;
            $isOwn = $recipientLevel > 0 && $lvl === $recipientLevel;

            return [
                'rank_id' => $a->original_rank_id ? (int) $a->original_rank_id : null,
                'rank_level' => $lvl,
                'rank_name' => (string) $a->original_rank_name,
                'is_facilitator' => $isFac,
                'component_type' => $isFac ? 'facilitator' : ($isOwn ? 'own_rank' : 'intermediate_rank'),
                'rate' => (float) $a->rate,
                'allocated_amount' => (float) $a->allocated_amount,
                'reason' => (string) ($a->allocation_reason ?? ''),
            ];
        })->all();

        $hasMultiple = count($components) > 1;
        $ranksSummary = $hasMultiple
            ? CommissionService::formatRankRangesLabel(array_column($components, 'rank_level'))
            : '';

        return [
            'has_dual_components' => $hasMultiple,
            'is_cumulative' => $hasMultiple,
            'ranks_summary' => $ranksSummary,
            'components' => $components,
        ];
    }

    /**
     * Break a direct commission ledger record into its underlying active rank components
     * (e.g., cumulative Ranks 1–7 from Year 2 onwards).
     *
     * @return array{
     *     has_dual_components: bool,
     *     is_cumulative: bool,
     *     ranks_summary: string,
     *     components: array<int, array{
     *         rank_id: ?int,
     *         rank_level: int,
     *         rank_name: string,
     *         is_facilitator: bool,
     *         component_type: string,
     *         rate: float,
     *         allocated_amount: float,
     *         reason: string
     *     }>
     * }
     */
    public function getDirectComponentSummary(): array
    {
        if (! $this->isDirect()) {
            return ['has_dual_components' => false, 'is_cumulative' => false, 'ranks_summary' => '', 'components' => []];
        }

        return $this->getRankComponentSummary();
    }

    /**
     * Determine whether this direct commission combines multiple entitlements (e.g., Facilitator + Own Rank).
     */
    public function hasDualDirectComponents(): bool
    {
        return $this->getDirectComponentSummary()['has_dual_components'];
    }

    /**
     * Display label for the original rank(s) that generated this commission entitlement.
     */
    public function getOriginalRankDisplay(): string
    {
        if ($this->hasCombinedSuperAdminOwnRank()) {
            $ownLvl = (int) ($this->original_rank_level ?? $this->recipient_rank_level ?? 12);

            return $this->getMissingRanksSummary()." + Rank {$ownLvl} (Super Admin)";
        }

        if ($this->isGap()) {
            return $this->getMissingRanksSummary();
        }

        $rankSummary = ($this->isDirect() || $this->isSelfOverride())
            ? $this->getRankComponentSummary()
            : ['has_dual_components' => false, 'components' => []];
        if ($rankSummary['has_dual_components']) {
            if (count($rankSummary['components']) > 2) {
                $first = $rankSummary['components'][0];
                $last = $rankSummary['components'][count($rankSummary['components']) - 1];
                $prefix = $this->isSelfOverride() ? 'Override' : 'Cumulative';

                return "{$prefix} {$rankSummary['ranks_summary']} ({$first['rank_name']}–{$last['rank_name']})";
            }

            return implode(' + ', array_map(
                fn (array $c): string => ($c['is_facilitator'] ? 'Facilitator ' : '')."Rank {$c['rank_level']} ({$c['rank_name']})",
                $rankSummary['components']
            ));
        }

        if ($this->original_rank_level !== null) {
            return 'Rank '.$this->original_rank_level.($this->original_rank_name ? " ({$this->original_rank_name})" : '');
        }

        if ($this->relationLoaded('originalRank') && $this->originalRank) {
            $lvl = (int) ($this->originalRank->level ?? $this->originalRank->sort_order ?? 0);

            return ($lvl > 0 ? "Rank {$lvl} " : '')."({$this->originalRank->name})";
        }

        if ($this->recipient_rank_level !== null) {
            return 'Rank '.$this->recipient_rank_level.($this->recipient_rank_name ? " ({$this->recipient_rank_name})" : '');
        }

        return '—';
    }

    public function isSpot(): bool
    {
        return strtolower(trim((string) ($this->commission_type ?? self::TYPE_REGULAR))) === self::TYPE_SPOT;
    }

    public function isRegular(): bool
    {
        return strtolower(trim((string) ($this->commission_type ?? self::TYPE_REGULAR))) === self::TYPE_REGULAR;
    }

    public function getCommissionTypeLabel(): string
    {
        return $this->isSpot() ? 'Spot Commission' : 'Regular Commission';
    }

    public function getCommissionTypeBadgeClass(): string
    {
        return $this->isSpot()
            ? 'badge bg-purple text-white'
            : 'badge bg-teal text-white';
    }

    // ─── Number Generator ────────────────────────────────────────────────────

    public static function generateCommissionNumber(): string
    {
        return app(NumberingService::class)->generateNext('commission');
    }
}
