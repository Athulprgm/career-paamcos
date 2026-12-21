<?php

namespace App\Models;

use App\Enums\PaymentFrequency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Deposit Type / Scheme Type master configuration.
 *
 * Defines reusable defaults for Commission Duration, Payment Pay frequency,
 * Payment Out schedule, and calculation mode synchronized across Deposit Schemes.
 */
class SchemeType extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const CALC_LUMP_SUM = 'LUMP_SUM';

    public const CALC_RECURRING = 'RECURRING';

    public const CALC_DAILY = 'DAILY';

    public const CALC_SIMPLE = 'SIMPLE';

    public const CALC_DOUBLE = 'DOUBLE';

    public const PAYOUT_AT_MATURITY = 'AT_MATURITY';

    public const PAYOUT_MONTHLY = 'MONTHLY';

    public const PAYOUT_QUARTERLY = 'QUARTERLY';

    public const PAYOUT_HALF_YEARLY = 'HALF_YEARLY';

    public const PAYOUT_ANNUALLY = 'ANNUALLY';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'calculation_type',
        'default_frequency',
        'commission_duration',
        'payment_frequency',
        'payout_frequency',
        'default_tenure_unit',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Automatically normalize codes and frequency fields before persisting.
     */
    protected static function booted(): void
    {
        static::creating(function (SchemeType $schemeType): void {
            if (empty($schemeType->created_by) && auth()->check()) {
                $schemeType->created_by = auth()->id();
            }
        });

        static::saving(function (SchemeType $schemeType): void {
            if (empty($schemeType->code) && ! empty($schemeType->name)) {
                $schemeType->code = self::generateUniqueCode($schemeType->name, $schemeType->id);
            } else {
                $schemeType->code = strtoupper(trim((string) $schemeType->code));
            }

            $schemeType->payment_frequency = strtolower(trim((string) ($schemeType->payment_frequency ?: 'one_time')));
            $schemeType->commission_duration = strtolower(trim((string) ($schemeType->commission_duration ?: $schemeType->payment_frequency)));
            $schemeType->payout_frequency = strtoupper(trim((string) ($schemeType->payout_frequency ?: self::PAYOUT_AT_MATURITY)));
            $schemeType->default_frequency = strtoupper($schemeType->payment_frequency);
            $schemeType->default_tenure_unit = strtoupper(trim((string) ($schemeType->default_tenure_unit ?: 'YEARS')));
            $schemeType->calculation_type = strtoupper(trim((string) ($schemeType->calculation_type ?: self::CALC_LUMP_SUM)));
        });
    }

    /**
     * Linked deposit schemes belonging to this deposit type.
     */
    public function depositSchemes(): HasMany
    {
        return $this->hasMany(DepositScheme::class, 'scheme_type_id');
    }

    /**
     * User who created this deposit type.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope to active deposit types.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope search by code, name, or description.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($term): void {
            $sub->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%");
        });
    }

    /**
     * Supported commission duration options (e.g. Monthly, Yearly, One Time).
     *
     * @return array<string, string>
     */
    public static function getCommissionDurations(): array
    {
        $options = [];
        foreach (PaymentFrequency::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Supported customer payment pay frequency options.
     *
     * @return array<string, string>
     */
    public static function getPaymentFrequencies(): array
    {
        $options = [];
        foreach (PaymentFrequency::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Supported payment out / maturity payout options.
     *
     * @return array<string, string>
     */
    public static function getPayoutFrequencies(): array
    {
        return [
            self::PAYOUT_AT_MATURITY => 'At Maturity',
            self::PAYOUT_MONTHLY => 'Monthly',
            self::PAYOUT_QUARTERLY => 'Quarterly',
            self::PAYOUT_HALF_YEARLY => 'Half Yearly',
            self::PAYOUT_ANNUALLY => 'Yearly / Annually',
        ];
    }

    /**
     * Supported interest / maturity calculation modes.
     *
     * @return array<string, string>
     */
    public static function getCalculationTypes(): array
    {
        return [
            self::CALC_LUMP_SUM => 'Lump Sum (Compound / Fixed)',
            self::CALC_RECURRING => 'Recurring Deposit (Half-Yearly Compound)',
            self::CALC_DAILY => 'Daily Collection (Pigmy)',
            self::CALC_SIMPLE => 'Simple Interest',
            self::CALC_DOUBLE => 'Double / Doubling Plan',
        ];
    }

    /**
     * Supported default tenure unit options.
     *
     * @return array<string, string>
     */
    public static function getTenureUnits(): array
    {
        return [
            'YEARS' => 'Years',
            'MONTHS' => 'Months',
            'DAYS' => 'Days',
        ];
    }

    /**
     * Generate a clean, unique uppercase code from a Deposit Type Name.
     */
    public static function generateUniqueCode(string $name, ?int $ignoreId = null): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', trim($name)) ?? '');
        $normalized = trim($normalized, '_');

        if ($normalized === '') {
            $normalized = 'TYPE';
        }

        if (strlen($normalized) > 20) {
            $words = array_values(array_filter(explode('_', $normalized)));
            if (count($words) > 1) {
                $acronym = '';
                foreach ($words as $word) {
                    $acronym .= $word[0];
                }
                $normalized = strlen($acronym) >= 2 ? $acronym : substr($normalized, 0, 20);
            } else {
                $normalized = substr($normalized, 0, 20);
            }
        }

        $base = $normalized;
        $candidate = $base;
        $counter = 2;

        while (
            self::withTrashed()
                ->where('code', $candidate)
                ->when($ignoreId, fn (Builder $q): Builder => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $suffix = '_'.$counter;
            $candidate = Str::limit($base, 20 - strlen($suffix), '').$suffix;
            $counter++;
        }

        return $candidate;
    }

    /**
     * Sync linked DepositScheme rows to inherit this Deposit Type's settings.
     */
    public function syncLinkedSchemes(?string $previousCode = null, bool $updateSchemeTypeCode = false): int
    {
        $matchCodes = array_values(array_unique(array_filter([
            strtoupper((string) $this->code),
            $previousCode ? strtoupper($previousCode) : null,
        ])));

        $schemes = DepositScheme::query()
            ->where(function (Builder $query) use ($matchCodes): void {
                $query->where('scheme_type_id', $this->id);

                if (! empty($matchCodes)) {
                    $placeholders = implode(',', array_fill(0, count($matchCodes), '?'));
                    $query->orWhere(function (Builder $fallback) use ($matchCodes, $placeholders): void {
                        $fallback->whereNull('scheme_type_id')
                            ->whereRaw("UPPER(scheme_type) IN ({$placeholders})", $matchCodes);
                    });
                }
            })
            ->get();

        $updated = 0;
        $paymentFreqLower = strtolower((string) ($this->payment_frequency ?: 'one_time'));
        $paymentFreqUpper = strtoupper($paymentFreqLower);
        $commissionDuration = strtolower((string) ($this->commission_duration ?: $paymentFreqLower));
        $payoutFrequency = strtoupper((string) ($this->payout_frequency ?: self::PAYOUT_AT_MATURITY));

        foreach ($schemes as $scheme) {
            $scheme->scheme_type_id = $this->id;

            if (
                $updateSchemeTypeCode
                || empty($scheme->scheme_type)
                || ($previousCode && strtoupper((string) $scheme->scheme_type) === strtoupper($previousCode))
            ) {
                $scheme->scheme_type = $this->code;
            }

            $scheme->payment_frequency = $paymentFreqLower;
            $scheme->deposit_frequency = $paymentFreqLower;
            $scheme->collection_frequency = $paymentFreqUpper;
            $scheme->commission_payout_frequency = $commissionDuration;
            $scheme->interest_payout_frequency = $payoutFrequency;

            if ($this->calculation_type === self::CALC_DOUBLE) {
                $scheme->is_double = true;
            }

            $scheme->save();
            $updated++;
        }

        return $updated;
    }

    /**
     * Human-readable Commission Duration label.
     */
    public function getCommissionDurationLabel(): string
    {
        $durations = self::getCommissionDurations();
        $key = strtolower((string) ($this->commission_duration ?: 'one_time'));

        return $durations[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * Human-readable Payment Pay label.
     */
    public function getPaymentFrequencyLabel(): string
    {
        $frequencies = self::getPaymentFrequencies();
        $key = strtolower((string) ($this->payment_frequency ?: strtolower((string) $this->default_frequency ?: 'one_time')));

        return $frequencies[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * Human-readable Payment Out label.
     */
    public function getPayoutFrequencyLabel(): string
    {
        $payouts = self::getPayoutFrequencies();
        $key = strtoupper((string) ($this->payout_frequency ?: self::PAYOUT_AT_MATURITY));

        return $payouts[$key] ?? ucwords(strtolower(str_replace('_', ' ', $key)));
    }

    /**
     * Human-readable Calculation Mode label.
     */
    public function getCalculationTypeLabel(): string
    {
        $types = self::getCalculationTypes();
        $key = strtoupper((string) ($this->calculation_type ?: self::CALC_LUMP_SUM));

        return $types[$key] ?? $key;
    }

    /**
     * Serialize Deposit Type rules for frontend auto-fill & sync scripts.
     *
     * @return array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     calculation_type: string,
     *     default_frequency: string,
     *     commission_duration: string,
     *     commission_duration_label: string,
     *     payment_frequency: string,
     *     payment_frequency_label: string,
     *     payout_frequency: string,
     *     payout_frequency_label: string,
     *     default_tenure_unit: string,
     *     is_active: bool
     * }
     */
    public function toFrontendConfig(): array
    {
        return [
            'id' => (int) $this->id,
            'code' => (string) $this->code,
            'name' => (string) $this->name,
            'calculation_type' => (string) $this->calculation_type,
            'default_frequency' => (string) $this->default_frequency,
            'commission_duration' => (string) $this->commission_duration,
            'commission_duration_label' => $this->getCommissionDurationLabel(),
            'payment_frequency' => (string) $this->payment_frequency,
            'payment_frequency_label' => $this->getPaymentFrequencyLabel(),
            'payout_frequency' => (string) $this->payout_frequency,
            'payout_frequency_label' => $this->getPayoutFrequencyLabel(),
            'default_tenure_unit' => (string) ($this->default_tenure_unit ?: 'YEARS'),
            'is_active' => (bool) $this->is_active,
        ];
    }
}
