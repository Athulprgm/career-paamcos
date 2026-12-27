<?php

namespace App\Services;

use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositScheme;
use App\Models\DepositSchemeCommissionHistory;
use App\Models\DepositSchemeInterestRate;
use App\Models\DepositSchemeRankCommission;
use App\Models\SchemeCommissionRule;
use App\Models\SchemeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FdCommissionSchemeService
{
    /**
     * Calculate total commission percentage as the sum of all eligible rank commission percentages.
     * Includes regular_commission_rate, commission_percentage, and spot_commission_rate with decimal-safe precision.
     *
     * @throws ValidationException
     */
    public function calculateTotalCommission(array $ranksData): float
    {
        $total = '0.00';

        foreach ($ranksData as $item) {
            if (! is_array($item)) {
                continue;
            }

            $hasCommission = isset($item['commission_percentage']) && $item['commission_percentage'] !== '';
            $hasRegular = isset($item['regular_commission_rate']) && $item['regular_commission_rate'] !== '';
            $hasSpot = isset($item['spot_commission_rate']) && $item['spot_commission_rate'] !== '';
            $hasSpotPct = isset($item['spot_pct']) && $item['spot_pct'] !== '';

            if (! $hasCommission && ! $hasRegular && ! $hasSpot && ! $hasSpotPct) {
                continue;
            }

            $rawPct = $hasCommission ? (float) $item['commission_percentage'] : 0.0;
            $rawRegular = $hasRegular ? (float) $item['regular_commission_rate'] : 0.0;
            $rawSpot = $hasSpot
                ? (float) $item['spot_commission_rate']
                : ($hasSpotPct ? (float) $item['spot_pct'] : 0.0);

            if ($rawPct < 0 || $rawRegular < 0 || $rawSpot < 0) {
                throw ValidationException::withMessages([
                    'ranks' => 'Commission percentage cannot be negative.',
                ]);
            }

            $isEligible = filter_var($item['is_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $isEligible) {
                continue;
            }

            $effectiveRegular = $rawPct > 0 ? $rawPct : $rawRegular;
            if ($effectiveRegular > 100.00 || $rawSpot > 100.00) {
                throw ValidationException::withMessages([
                    'ranks' => 'Individual rank commission percentage cannot exceed 100.00%.',
                ]);
            }

            $rowTotal = bcadd(
                number_format($effectiveRegular, 2, '.', ''),
                number_format($rawSpot, 2, '.', ''),
                2
            );
            $total = bcadd($total, $rowTotal, 2);
        }

        return (float) $total;
    }

    /**
     * Validate and normalize a multi-year years_data payload.
     * Enforces valid JSON structure, year bounds (1..50), existing rank IDs, boolean eligibility,
     * non-negative numeric rates, and combined regular + spot <= 100% per payout year.
     *
     * @return array{years_data: array<int, array<int, array<string, mixed>>>, total_commission: float}
     *
     * @throws ValidationException
     */
    public static function validateYearsDataPayload(mixed $rawYearsData): array
    {
        if ($rawYearsData === null || $rawYearsData === '') {
            return [
                'years_data' => [],
                'total_commission' => 0.0,
            ];
        }

        if (is_array($rawYearsData)) {
            $yearsData = $rawYearsData;
        } elseif (is_string($rawYearsData)) {
            $decoded = json_decode($rawYearsData, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'years_data' => 'Invalid multi-year commission schedule format. Must be valid JSON.',
                ]);
            }
            $yearsData = $decoded;
        } else {
            throw ValidationException::withMessages([
                'years_data' => 'Invalid multi-year commission schedule format.',
            ]);
        }

        if (empty($yearsData)) {
            return [
                'years_data' => [],
                'total_commission' => 0.0,
            ];
        }

        $referencedRankIds = [];
        foreach ($yearsData as $yr => $rows) {
            $yearKey = (string) $yr;
            if (! preg_match('/^\d+$/', $yearKey)) {
                throw ValidationException::withMessages([
                    'years_data' => "Invalid payout year '{$yearKey}' in multi-year commission schedule.",
                ]);
            }

            $yearNum = (int) $yearKey;
            if ($yearNum < 1 || $yearNum > 50) {
                throw ValidationException::withMessages([
                    'years_data' => "Payout year {$yearNum} must be between 1 and 50.",
                ]);
            }

            if (! is_array($rows)) {
                throw ValidationException::withMessages([
                    'years_data' => "Year {$yearNum} commission rows must be a valid array.",
                ]);
            }

            foreach ($rows as $rowIndex => $item) {
                if (! is_array($item)) {
                    throw ValidationException::withMessages([
                        'years_data' => "Year {$yearNum} row {$rowIndex} must be a valid object.",
                    ]);
                }

                if (! array_key_exists('rank_id', $item) || is_bool($item['rank_id']) || filter_var($item['rank_id'], FILTER_VALIDATE_INT) === false) {
                    throw ValidationException::withMessages([
                        'years_data' => "Year {$yearNum} row {$rowIndex} must specify a valid integer rank_id.",
                    ]);
                }

                $rankId = (int) $item['rank_id'];
                if ($rankId <= 0) {
                    throw ValidationException::withMessages([
                        'years_data' => "Year {$yearNum} row {$rowIndex} must specify a valid positive rank_id.",
                    ]);
                }

                $referencedRankIds[$rankId] = $rankId;
            }
        }

        $existingRankIds = empty($referencedRankIds)
            ? []
            : AgentRank::whereIn('id', array_values($referencedRankIds))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        $existingRankMap = array_flip($existingRankIds);

        $normalizedYears = [];
        $cumulativeTotal = '0.00';

        foreach ($yearsData as $yr => $rows) {
            $yearNum = (int) $yr;
            $yearTotal = '0.00';
            $yearSpotTotal = '0.00';

            foreach ($rows as $rowIndex => $item) {
                $rankId = (int) $item['rank_id'];
                if (! isset($existingRankMap[$rankId])) {
                    throw ValidationException::withMessages([
                        'years_data' => "Year {$yearNum} references invalid rank_id {$rankId}.",
                    ]);
                }

                $eligibleField = array_key_exists('eligible', $item) ? 'eligible' : (array_key_exists('is_eligible', $item) ? 'is_eligible' : null);
                $isEligible = false;
                if ($eligibleField !== null && $item[$eligibleField] !== null && $item[$eligibleField] !== '') {
                    $parsedEligible = filter_var($item[$eligibleField], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($parsedEligible === null) {
                        throw ValidationException::withMessages([
                            'years_data' => "Year {$yearNum} row {$rowIndex} eligibility flag must be a boolean.",
                        ]);
                    }
                    $isEligible = $parsedEligible;
                }

                $rateFields = ['pct', 'commission_percentage', 'regular_commission_rate', 'spot_pct', 'spot_commission_rate'];
                foreach ($rateFields as $rateField) {
                    if (! array_key_exists($rateField, $item) || $item[$rateField] === null || $item[$rateField] === '') {
                        continue;
                    }
                    if (! is_numeric($item[$rateField]) || ! is_finite((float) $item[$rateField])) {
                        throw ValidationException::withMessages([
                            'years_data' => "Year {$yearNum} row {$rowIndex} {$rateField} must be a valid number.",
                        ]);
                    }
                    $numericVal = (float) $item[$rateField];
                    if ($numericVal < 0) {
                        throw ValidationException::withMessages([
                            'ranks' => 'Commission percentage cannot be negative.',
                        ]);
                    }
                    if ($numericVal > 100.00) {
                        throw ValidationException::withMessages([
                            'ranks' => "Year {$yearNum} individual rank commission percentage cannot exceed 100.00%.",
                        ]);
                    }
                }

                $pct = self::extractFirstNumericRate($item, ['pct', 'commission_percentage', 'regular_commission_rate']);
                $spotPct = self::extractFirstNumericRate($item, ['spot_pct', 'spot_commission_rate']);

                if ($isEligible) {
                    $pctDec = number_format($pct, 2, '.', '');
                    $spotDec = number_format($spotPct, 2, '.', '');
                    $yearTotal = bcadd($yearTotal, $pctDec, 2);
                    $yearSpotTotal = bcadd($yearSpotTotal, $spotDec, 2);

                    $effectiveSpot = $yearNum === 1 ? $spotDec : '0.00';
                    $cumulativeTotal = bcadd($cumulativeTotal, bcadd($pctDec, $effectiveSpot, 2), 2);
                }
            }

            if (bccomp(bcadd($yearTotal, $yearSpotTotal, 2), '100.00', 2) > 0) {
                throw ValidationException::withMessages([
                    'ranks' => "Year {$yearNum} combined regular and spot commission percentage cannot exceed 100.00%.",
                ]);
            }

            $normalizedYears[$yearNum] = array_values($rows);
        }

        ksort($normalizedYears, SORT_NUMERIC);

        return [
            'years_data' => $normalizedYears,
            'total_commission' => (float) $cumulativeTotal,
        ];
    }

    /**
     * Extract the first present non-empty numeric rate from candidate keys, preferring the first non-zero value.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $keys
     */
    private static function extractFirstNumericRate(array $item, array $keys): float
    {
        $firstPresent = null;
        foreach ($keys as $key) {
            if (! array_key_exists($key, $item) || $item[$key] === null || $item[$key] === '') {
                continue;
            }
            $val = (float) $item[$key];
            if ($val > 0) {
                return $val;
            }
            $firstPresent ??= $val;
        }

        return $firstPresent ?? 0.0;
    }

    /**
     * Parse and validate single-year or multi-year commission payload.
     *
     * @return array{years_data: array<int, array<int, array<string, mixed>>>, total_commission: float}
     *
     * @throws ValidationException
     */
    private function resolveCommissionPayload(array $schemeData, array $ranksData): array
    {
        if (array_key_exists('years_data', $schemeData) && $schemeData['years_data'] !== null && $schemeData['years_data'] !== '') {
            $validatedYears = self::validateYearsDataPayload($schemeData['years_data']);
            if (! empty($validatedYears['years_data'])) {
                return $validatedYears;
            }
        }

        $totalCommission = $this->calculateTotalCommission($ranksData);
        if ($totalCommission > 100.00) {
            throw ValidationException::withMessages([
                'ranks' => 'The combined total commission percentage cannot exceed 100.00%.',
            ]);
        }

        return [
            'years_data' => [],
            'total_commission' => $totalCommission,
        ];
    }

    /**
     * Persist rank commission records and synchronize legacy & dynamic commission rule tables.
     *
     * @return array<int, array<string, mixed>>
     */
    private function persistSchemeRankCommissions(
        DepositScheme $scheme,
        array $schemeData,
        array $ranksData,
        array $yearsData,
        ?int $userId,
        bool $isUpdate
    ): array {
        $ranksById = AgentRank::all()->keyBy('id');
        $rankSnapshot = [];

        if (! empty($yearsData)) {
            $submittedYears = [];
            foreach ($yearsData as $yr => $rows) {
                $yr = (int) $yr;
                if ($yr < 1 || $yr > 50) {
                    continue;
                }
                $submittedYears[] = $yr;

                foreach ($rows as $item) {
                    if (! is_array($item) || empty($item['rank_id'])) {
                        continue;
                    }
                    $rankId = (int) $item['rank_id'];
                    if (! $ranksById->has($rankId)) {
                        throw ValidationException::withMessages([
                            'years_data' => "Year {$yr} references invalid rank_id {$rankId}.",
                        ]);
                    }
                    $isEligible = filter_var($item['eligible'] ?? $item['is_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $pct = $isEligible ? self::extractFirstNumericRate($item, ['pct', 'commission_percentage', 'regular_commission_rate']) : 0.00;
                    $spotPct = ($isEligible && $yr === 1) ? self::extractFirstNumericRate($item, ['spot_pct', 'spot_commission_rate']) : 0.00;
                    $displayPct = $pct > 0 ? $pct : $spotPct;

                    DepositSchemeRankCommission::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rankId,
                            'payout_year' => $yr,
                        ],
                        [
                            'commission_percentage' => $displayPct,
                            'is_eligible' => $isEligible,
                        ]
                    );

                    $rank = $ranksById->get($rankId);
                    $rankSnapshot[] = [
                        'rank_id' => $rankId,
                        'rank_name' => $rank?->name,
                        'rank_code' => $rank?->code,
                        'sort_order' => $rank?->sort_order,
                        'is_eligible' => $isEligible,
                        'commission_percentage' => $displayPct,
                        'regular_commission_rate' => $pct,
                        'spot_commission_rate' => $spotPct,
                        'payout_year' => $yr,
                    ];
                }
            }

            if ($isUpdate && ! empty($submittedYears)) {
                DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                    ->whereNotIn('payout_year', $submittedYears)
                    ->delete();
            }
        } else {
            $effectivePayoutYear = ! empty($schemeData['payout_year'])
                ? (int) $schemeData['payout_year']
                : max(1, $scheme->getTenureInYears());

            if ($isUpdate) {
                DepositSchemeRankCommission::where('deposit_scheme_id', $scheme->id)
                    ->where('payout_year', '!=', $effectivePayoutYear)
                    ->delete();
            }

            $year1SpotRows = [];

            foreach ($ranksData as $item) {
                $rankId = (int) $item['rank_id'];
                if (! $ranksById->has($rankId)) {
                    throw ValidationException::withMessages([
                        'ranks' => "Invalid rank_id {$rankId} provided.",
                    ]);
                }
                $isEligible = filter_var($item['is_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $pct = $isEligible ? self::extractFirstNumericRate($item, ['commission_percentage', 'regular_commission_rate']) : 0.00;
                $spotPct = $isEligible ? self::extractFirstNumericRate($item, ['spot_commission_rate', 'spot_pct']) : 0.00;
                $displayPct = $pct > 0 ? $pct : $spotPct;

                DepositSchemeRankCommission::updateOrCreate(
                    [
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rankId,
                        'payout_year' => $effectivePayoutYear,
                    ],
                    [
                        'commission_percentage' => $displayPct,
                        'is_eligible' => $isEligible,
                    ]
                );

                $rank = $ranksById->get($rankId);
                $yearRuleSpot = $effectivePayoutYear === 1 ? $spotPct : 0.00;

                if ($effectivePayoutYear > 1 && $spotPct > 0) {
                    $year1SpotRows[] = [
                        'rank_id' => $rankId,
                        'is_eligible' => true,
                        'commission_percentage' => 0.00,
                        'regular_commission_rate' => 0.00,
                        'spot_commission_rate' => $spotPct,
                        'payout_year' => 1,
                    ];
                }

                $rankSnapshot[] = [
                    'rank_id' => $rankId,
                    'rank_name' => $rank?->name,
                    'rank_code' => $rank?->code,
                    'sort_order' => $rank?->sort_order,
                    'is_eligible' => $isEligible,
                    'commission_percentage' => $displayPct,
                    'regular_commission_rate' => $pct,
                    'spot_commission_rate' => $yearRuleSpot,
                    'payout_year' => $effectivePayoutYear,
                ];
            }

            $this->syncCommissionRules($scheme, $rankSnapshot, $userId);
            $this->syncDynamicSchemeCommissionRules($scheme, array_merge($year1SpotRows, $rankSnapshot));

            return $rankSnapshot;
        }

        $this->syncCommissionRules($scheme, $rankSnapshot, $userId);
        $this->syncDynamicSchemeCommissionRules($scheme, $rankSnapshot);

        return $rankSnapshot;
    }

    /**
     * Create a new FD Scheme along with rank commission rules and audit history.
     * Supports per-year commission configuration (payout_year 1-50).
     *
     * @throws ValidationException
     */
    public function createScheme(array $schemeData, array $ranksData, ?int $userId = null): DepositScheme
    {
        $userId = $userId ?? auth()->id();
        $resolved = $this->resolveCommissionPayload($schemeData, $ranksData);
        $yearsData = $resolved['years_data'];
        $totalCommission = $resolved['total_commission'];

        return DB::transaction(function () use ($schemeData, $ranksData, $totalCommission, $userId, $yearsData) {
            $schemeType = strtoupper(trim($schemeData['scheme_type'] ?? DepositScheme::TYPE_FD));
            $schemeTypeModel = ! empty($schemeData['scheme_type_id'])
                ? SchemeType::find((int) $schemeData['scheme_type_id'])
                : SchemeType::where('code', $schemeType)->first();

            $collectionFreq = $schemeData['collection_frequency'] ?? match ($schemeType) {
                DepositScheme::TYPE_RD => DepositScheme::FREQ_MONTHLY,
                DepositScheme::TYPE_DD => DepositScheme::FREQ_DAILY,
                default => DepositScheme::FREQ_ONE_TIME,
            };

            $paymentFreq = strtolower(trim((string) ($schemeData['payment_frequency'] ?? $collectionFreq ?? 'one_time')));
            $rawCommissionPayoutFreq = strtolower(trim((string) ($schemeData['commission_payout_frequency'] ?? '')));
            $commissionPayoutFreq = $rawCommissionPayoutFreq !== ''
                ? $rawCommissionPayoutFreq
                : ((count($yearsData) > 1 && $paymentFreq === 'one_time') ? 'yearly' : $paymentFreq);

            $payoutFreq = $schemeData['interest_payout_frequency'] ?? match ($schemeType) {
                'MIS' => DepositScheme::PAYOUT_MONTHLY,
                default => DepositScheme::PAYOUT_AT_MATURITY,
            };

            $code = ! empty($schemeData['code'])
                ? trim($schemeData['code'])
                : DepositScheme::generateSchemeCode(
                    $schemeType,
                    $schemeData['name'],
                    (int) $schemeData['tenure'],
                    (string) ($schemeData['tenure_unit'] ?? DepositScheme::TENURE_MONTHS)
                );

            $isDouble = filter_var($schemeData['is_double'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || $schemeType === DepositScheme::TYPE_DOUBLE;

            $scheme = DepositScheme::create([
                'name' => trim($schemeData['name']),
                'code' => $code,
                'scheme_type_id' => $schemeTypeModel?->id,
                'scheme_type' => $schemeType,
                'description' => $schemeData['description'] ?? null,
                'min_amount' => isset($schemeData['min_amount']) && $schemeData['min_amount'] !== '' ? (float) $schemeData['min_amount'] : 0.00,
                'max_amount' => isset($schemeData['max_amount']) && $schemeData['max_amount'] !== '' ? (float) $schemeData['max_amount'] : null,
                'tenure' => (int) $schemeData['tenure'],
                'tenure_unit' => strtoupper(trim($schemeData['tenure_unit'] ?? DepositScheme::TENURE_MONTHS)),
                'interest_rate' => $isDouble ? 0.00 : $schemeData['interest_rate'],
                'is_double' => $isDouble,
                'total_commission_percentage' => $totalCommission,
                'promotion_target_percentage' => isset($schemeData['promotion_target_percentage']) && $schemeData['promotion_target_percentage'] !== '' ? (float) $schemeData['promotion_target_percentage'] : null,
                'collection_frequency' => $collectionFreq,
                'deposit_frequency' => $paymentFreq,
                'payment_frequency' => $paymentFreq,
                'commission_payout_frequency' => $commissionPayoutFreq,
                'interest_payout_frequency' => $payoutFreq,
                'senior_citizen_extra_rate' => isset($schemeData['senior_citizen_extra_rate']) && $schemeData['senior_citizen_extra_rate'] !== '' ? (float) $schemeData['senior_citizen_extra_rate'] : 0.00,
                'lock_in_months' => $schemeData['lock_in_months'] ?? 0,
                'allow_premature_withdrawal' => $schemeData['allow_premature_withdrawal'] ?? true,
                'premature_penalty_percent' => $schemeData['premature_penalty_percent'] ?? 1.00,
                'allow_loan_against_deposit' => $schemeData['allow_loan_against_deposit'] ?? true,
                'max_loan_percentage' => $schemeData['max_loan_percentage'] ?? 80.00,
                'status' => strtoupper(trim($schemeData['status'] ?? DepositScheme::STATUS_ACTIVE)),
                'created_by' => $userId,
            ]);

            if (! empty($schemeData['tenure_rates']) && is_array($schemeData['tenure_rates'])) {
                $scheme->syncInterestRates($schemeData['tenure_rates'], $userId);
            }

            $rankSnapshot = $this->persistSchemeRankCommissions($scheme, $schemeData, $ranksData, $yearsData, $userId, false);

            // Record configuration history
            DepositSchemeCommissionHistory::create([
                'deposit_scheme_id' => $scheme->id,
                'user_id' => $userId,
                'action' => 'created',
                'total_commission_percentage' => $totalCommission,
                'old_values' => null,
                'new_values' => [
                    'name' => $scheme->name,
                    'code' => $scheme->code,
                    'interest_rate' => $scheme->interest_rate,
                    'senior_citizen_extra_rate' => $scheme->senior_citizen_extra_rate,
                    'tenure' => $scheme->tenure,
                    'tenure_unit' => $scheme->tenure_unit,
                    'commission_payout_frequency' => $scheme->commission_payout_frequency,
                    'status' => $scheme->status,
                    'total_commission_percentage' => $totalCommission,
                    'promotion_target_percentage' => $scheme->promotion_target_percentage,
                ],
                'rank_rules_snapshot' => $rankSnapshot,
                'notes' => $schemeData['notes'] ?? 'Initial creation of FD scheme and rank commissions.',
            ]);

            // System Audit Log
            AuditLog::record(
                event: 'fd_scheme_created',
                description: "Created FD Scheme [{$scheme->name}] ({$scheme->code}) with {$scheme->interest_rate}% interest, {$scheme->tenure} {$scheme->tenure_unit} tenure, {$commissionPayoutFreq} commission payout, and {$totalCommission}% total commission.",
                auditable: $scheme,
                newValues: [
                    'name' => $scheme->name,
                    'code' => $scheme->code,
                    'interest_rate' => $scheme->interest_rate,
                    'commission_payout_frequency' => $commissionPayoutFreq,
                    'total_commission_percentage' => $totalCommission,
                    'ranks_count' => count($rankSnapshot),
                ]
            );

            return $scheme;
        });
    }

    /**
     * Update an existing FD Scheme and its rank commissions safely without altering historical data.
     *
     * @throws ValidationException
     */
    public function updateScheme(
        DepositScheme $scheme,
        array $schemeData,
        array $ranksData,
        ?string $notes = null,
        ?int $userId = null
    ): DepositScheme {
        $userId = $userId ?? auth()->id();
        $resolved = $this->resolveCommissionPayload($schemeData, $ranksData);
        $yearsData = $resolved['years_data'];
        $totalCommission = $resolved['total_commission'];

        return DB::transaction(function () use ($scheme, $schemeData, $ranksData, $totalCommission, $notes, $userId, $yearsData) {
            $oldValues = [
                'name' => $scheme->name,
                'code' => $scheme->code,
                'interest_rate' => $scheme->interest_rate,
                'senior_citizen_extra_rate' => $scheme->senior_citizen_extra_rate,
                'tenure' => $scheme->tenure,
                'tenure_unit' => $scheme->tenure_unit,
                'min_amount' => $scheme->min_amount,
                'max_amount' => $scheme->max_amount,
                'commission_payout_frequency' => $scheme->commission_payout_frequency,
                'status' => $scheme->status,
                'total_commission_percentage' => $scheme->total_commission_percentage,
                'promotion_target_percentage' => $scheme->promotion_target_percentage,
                'description' => $scheme->description,
            ];

            $schemeType = strtoupper(trim($schemeData['scheme_type'] ?? $scheme->scheme_type ?? DepositScheme::TYPE_FD));
            $existingSchemeType = strtoupper(trim((string) ($scheme->scheme_type ?? '')));
            if (! empty($schemeData['scheme_type_id'])) {
                $schemeTypeModel = SchemeType::find((int) $schemeData['scheme_type_id']);
            } elseif ($schemeType !== $existingSchemeType || empty($scheme->scheme_type_id)) {
                $schemeTypeModel = SchemeType::where('code', $schemeType)->first();
            } else {
                $schemeTypeModel = SchemeType::find($scheme->scheme_type_id);
            }

            $collectionFreq = $schemeData['collection_frequency'] ?? $scheme->collection_frequency ?? match ($schemeType) {
                DepositScheme::TYPE_RD => DepositScheme::FREQ_MONTHLY,
                DepositScheme::TYPE_DD => DepositScheme::FREQ_DAILY,
                default => DepositScheme::FREQ_ONE_TIME,
            };

            $payoutFreq = $schemeData['interest_payout_frequency'] ?? $scheme->interest_payout_frequency ?? DepositScheme::PAYOUT_AT_MATURITY;
            $paymentFreq = strtolower(trim((string) ($schemeData['payment_frequency'] ?? $collectionFreq ?? $scheme->payment_frequency ?? 'one_time')));
            $rawCommissionPayoutFreq = strtolower(trim((string) ($schemeData['commission_payout_frequency'] ?? '')));
            $commissionPayoutFreq = $rawCommissionPayoutFreq !== ''
                ? $rawCommissionPayoutFreq
                : strtolower(trim((string) ($scheme->commission_payout_frequency ?: ((count($yearsData) > 1 && $paymentFreq === 'one_time') ? 'yearly' : $paymentFreq))));
            if ($commissionPayoutFreq === 'one_time' && count($yearsData) > 1 && $paymentFreq === 'one_time' && $rawCommissionPayoutFreq === '') {
                $commissionPayoutFreq = 'yearly';
            }

            $isDouble = array_key_exists('is_double', $schemeData)
                ? filter_var($schemeData['is_double'], FILTER_VALIDATE_BOOLEAN)
                : ($scheme->is_double || $schemeType === DepositScheme::TYPE_DOUBLE);

            $description = array_key_exists('description', $schemeData)
                ? ($schemeData['description'] !== null && trim((string) $schemeData['description']) !== '' ? $schemeData['description'] : null)
                : $scheme->description;
            $minAmount = array_key_exists('min_amount', $schemeData)
                ? ($schemeData['min_amount'] !== null && $schemeData['min_amount'] !== '' ? (float) $schemeData['min_amount'] : 0.00)
                : $scheme->min_amount;
            $maxAmount = array_key_exists('max_amount', $schemeData)
                ? ($schemeData['max_amount'] !== null && $schemeData['max_amount'] !== '' ? (float) $schemeData['max_amount'] : null)
                : $scheme->max_amount;

            $scheme->update([
                'name' => trim($schemeData['name']),
                'code' => ! empty($schemeData['code']) ? trim($schemeData['code']) : $scheme->code,
                'scheme_type_id' => $schemeTypeModel?->id ?? $scheme->scheme_type_id,
                'scheme_type' => $schemeType,
                'description' => $description,
                'min_amount' => $minAmount,
                'max_amount' => $maxAmount,
                'tenure' => (int) $schemeData['tenure'],
                'tenure_unit' => strtoupper(trim($schemeData['tenure_unit'] ?? $scheme->tenure_unit)),
                'interest_rate' => $isDouble ? 0.00 : $schemeData['interest_rate'],
                'is_double' => $isDouble,
                'senior_citizen_extra_rate' => array_key_exists('senior_citizen_extra_rate', $schemeData)
                    ? ($schemeData['senior_citizen_extra_rate'] !== '' && $schemeData['senior_citizen_extra_rate'] !== null ? (float) $schemeData['senior_citizen_extra_rate'] : 0.00)
                    : $scheme->senior_citizen_extra_rate,
                'collection_frequency' => $collectionFreq,
                'deposit_frequency' => $paymentFreq,
                'payment_frequency' => $paymentFreq,
                'commission_payout_frequency' => $commissionPayoutFreq,
                'interest_payout_frequency' => $payoutFreq,
                'total_commission_percentage' => $totalCommission,
                'promotion_target_percentage' => array_key_exists('promotion_target_percentage', $schemeData)
                    ? ($schemeData['promotion_target_percentage'] !== '' && $schemeData['promotion_target_percentage'] !== null ? (float) $schemeData['promotion_target_percentage'] : null)
                    : $scheme->promotion_target_percentage,
                'status' => strtoupper(trim($schemeData['status'] ?? $scheme->status)),
            ]);

            if (! empty($schemeData['tenure_rates']) && is_array($schemeData['tenure_rates'])) {
                $scheme->syncInterestRates($schemeData['tenure_rates'], $userId);
            } else {
                // Keep any pre-existing matching DepositSchemeInterestRate tier synchronized without creating artificial rows
                $matchingRate = $scheme->findInterestRateRecord((int) $scheme->tenure, (string) $scheme->tenure_unit);
                if ($matchingRate) {
                    $matchingRate->update([
                        'interest_rate' => $scheme->interest_rate,
                        'senior_citizen_extra_rate' => $scheme->senior_citizen_extra_rate ?? 0.00,
                        'updated_by' => $userId,
                    ]);
                }
            }

            $rankSnapshot = $this->persistSchemeRankCommissions($scheme, $schemeData, $ranksData, $yearsData, $userId, true);

            $newValues = [
                'name' => $scheme->name,
                'code' => $scheme->code,
                'interest_rate' => $scheme->interest_rate,
                'senior_citizen_extra_rate' => $scheme->senior_citizen_extra_rate,
                'tenure' => $scheme->tenure,
                'tenure_unit' => $scheme->tenure_unit,
                'min_amount' => $scheme->min_amount,
                'max_amount' => $scheme->max_amount,
                'commission_payout_frequency' => $scheme->commission_payout_frequency,
                'status' => $scheme->status,
                'total_commission_percentage' => $totalCommission,
                'promotion_target_percentage' => $scheme->promotion_target_percentage,
                'description' => $scheme->description,
            ];

            // Record configuration audit history
            DepositSchemeCommissionHistory::create([
                'deposit_scheme_id' => $scheme->id,
                'user_id' => $userId,
                'action' => 'updated',
                'total_commission_percentage' => $totalCommission,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'rank_rules_snapshot' => $rankSnapshot,
                'notes' => $notes ?? 'Updated FD scheme configuration and rank commission percentages.',
            ]);

            // System Audit Log
            AuditLog::record(
                event: 'fd_scheme_updated',
                description: "Updated FD Scheme [{$scheme->name}] ({$scheme->code}). Total commission updated to {$totalCommission}%.",
                auditable: $scheme,
                oldValues: $oldValues,
                newValues: $newValues
            );

            return $scheme;
        });
    }

    /**
     * Toggle the status of an FD Scheme.
     */
    public function toggleStatus(DepositScheme $scheme, ?int $userId = null): DepositScheme
    {
        $userId = $userId ?? auth()->id();

        return DB::transaction(function () use ($scheme, $userId) {
            $oldStatus = strtoupper((string) $scheme->status);
            $newStatus = ($oldStatus === DepositScheme::STATUS_ACTIVE)
                ? DepositScheme::STATUS_INACTIVE
                : DepositScheme::STATUS_ACTIVE;

            $scheme->update(['status' => $newStatus]);

            // Also toggle corresponding CommissionRules and SchemeCommissionRules
            CommissionRule::where('deposit_scheme_id', $scheme->id)->update([
                'status' => $newStatus === DepositScheme::STATUS_ACTIVE ? CommissionRule::STATUS_ACTIVE : CommissionRule::STATUS_INACTIVE,
            ]);

            SchemeCommissionRule::where('deposit_scheme_id', $scheme->id)->update([
                'is_active' => $newStatus === DepositScheme::STATUS_ACTIVE,
            ]);

            // Record configuration history
            DepositSchemeCommissionHistory::create([
                'deposit_scheme_id' => $scheme->id,
                'user_id' => $userId,
                'action' => 'status_toggled',
                'total_commission_percentage' => (float) $scheme->total_commission_percentage,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $newStatus],
                'rank_rules_snapshot' => null,
                'notes' => "Scheme status toggled from {$oldStatus} to {$newStatus}.",
            ]);

            AuditLog::record(
                event: 'fd_scheme_status_toggled',
                description: "Toggled status of FD Scheme [{$scheme->name}] from {$oldStatus} to {$newStatus}.",
                auditable: $scheme,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $newStatus]
            );

            return $scheme;
        });
    }

    /**
     * Determine if an FD scheme can be safely deleted.
     * Prevents deletion when financial records (deposits, collections, commissions) depend on it.
     *
     * @return array{can_delete: bool, reason: ?string, deposits_count: int, commissions_count: int}
     */
    public function canDeleteScheme(DepositScheme $scheme): array
    {
        $depositCount = Deposit::where('deposit_scheme_id', $scheme->id)->count();
        $commissionCount = Commission::where('deposit_scheme_id', $scheme->id)->count();

        if ($depositCount > 0) {
            return [
                'can_delete' => false,
                'reason' => "Cannot delete scheme '{$scheme->name}' because {$depositCount} deposit account(s) are linked to it. Please deactivate the scheme instead to preserve historical records.",
                'deposits_count' => $depositCount,
                'commissions_count' => $commissionCount,
            ];
        }

        if ($commissionCount > 0) {
            return [
                'can_delete' => false,
                'reason' => "Cannot delete scheme '{$scheme->name}' because {$commissionCount} commission ledger record(s) depend on it. Please deactivate the scheme instead to preserve financial records.",
                'deposits_count' => $depositCount,
                'commissions_count' => $commissionCount,
            ];
        }

        return [
            'can_delete' => true,
            'reason' => null,
            'deposits_count' => 0,
            'commissions_count' => 0,
        ];
    }

    /**
     * Safely delete an FD scheme if no dependent financial records exist, or force delete if explicitly requested.
     * Performs safety checks inside a transaction under a row lock to prevent TOCTOU races.
     *
     * @throws ValidationException
     */
    public function deleteScheme(DepositScheme $scheme, ?int $userId = null, bool $force = false): bool
    {
        $userId = $userId ?? auth()->id();

        return DB::transaction(function () use ($scheme, $userId, $force): bool {
            /** @var DepositScheme $lockedScheme */
            $lockedScheme = DepositScheme::query()
                ->where('id', $scheme->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $force) {
                $check = $this->canDeleteScheme($lockedScheme);
                if (! $check['can_delete']) {
                    throw ValidationException::withMessages([
                        'scheme' => $check['reason'],
                    ]);
                }
            }

            $schemeName = $lockedScheme->name;
            $schemeCode = $lockedScheme->code;

            // Record history before deletion
            DepositSchemeCommissionHistory::create([
                'deposit_scheme_id' => $lockedScheme->id,
                'user_id' => $userId,
                'action' => 'deleted',
                'total_commission_percentage' => (float) $lockedScheme->total_commission_percentage,
                'old_values' => $lockedScheme->toArray(),
                'new_values' => null,
                'rank_rules_snapshot' => null,
                'notes' => "FD Scheme [{$schemeName}] ({$schemeCode}) deleted".($force ? ' (forced cleanup).' : '.'),
            ]);

            if ($force) {
                $depositIds = Deposit::where('deposit_scheme_id', $lockedScheme->id)->pluck('id')->all();
                if (! empty($depositIds)) {
                    CollectionPayment::whereIn('deposit_id', $depositIds)->delete();
                    DepositCollection::whereIn('deposit_id', $depositIds)->delete();
                    Commission::whereIn('deposit_id', $depositIds)->delete();
                    Deposit::whereIn('id', $depositIds)->delete();
                }
                Commission::where('deposit_scheme_id', $lockedScheme->id)->delete();
                DepositSchemeRankCommission::where('deposit_scheme_id', $lockedScheme->id)->delete();
                DepositSchemeInterestRate::where('deposit_scheme_id', $lockedScheme->id)->delete();
            }

            // Soft-delete or remove associated commission rules
            CommissionRule::where('deposit_scheme_id', $lockedScheme->id)->delete();
            SchemeCommissionRule::where('deposit_scheme_id', $lockedScheme->id)->delete();

            // Delete scheme
            $lockedScheme->delete();

            AuditLog::record(
                event: 'fd_scheme_deleted',
                description: "Deleted FD Scheme [{$schemeName}] ({$schemeCode})".($force ? ' with cascade cleanup.' : '.'),
                auditable: $lockedScheme,
                oldValues: ['name' => $schemeName, 'code' => $schemeCode]
            );

            return true;
        });
    }

    /**
     * Synchronize scheme rank rules into commission_rules table for seamless CommissionService integration.
     */
    public function syncCommissionRules(DepositScheme $scheme, ?array $rankRules = null, ?int $userId = null): void
    {
        $today = now()->toDateString();
        $schemeActive = ($scheme->status === DepositScheme::STATUS_ACTIVE);

        if ($rankRules === null) {
            $rankRules = $scheme->rankCommissions()->get()->map(function ($rc) {
                return [
                    'rank_id' => $rc->rank_id,
                    'is_eligible' => (bool) $rc->is_eligible,
                    'commission_percentage' => (float) $rc->commission_percentage,
                    'payout_year' => (int) $rc->payout_year,
                ];
            })->all();
        }

        $isRecurringOrDaily = in_array(strtoupper((string) $scheme->scheme_type), [DepositScheme::TYPE_RD, DepositScheme::TYPE_DD]);
        $calculationBasis = $isRecurringOrDaily ? CommissionRule::BASIS_COLLECTION_AMOUNT : CommissionRule::BASIS_DEPOSIT_AMOUNT;
        $syncedRuleIds = [];

        foreach ($rankRules as $item) {
            $rankId = $item['rank_id'];
            $isEligible = $item['is_eligible'] ?? false;
            $rate = (float) ($item['commission_percentage'] ?? 0.00);
            $payoutYear = (int) ($item['payout_year'] ?? 1);

            $rank = AgentRank::find($rankId);
            $ruleName = ($payoutYear > 1)
                ? "{$scheme->name} - {$rank?->name} (Year {$payoutYear})"
                : "{$scheme->name} - {$rank?->name}";

            $ruleQuery = CommissionRule::where('deposit_scheme_id', $scheme->id)
                ->where('rank_id', $rankId);

            if ($payoutYear > 1) {
                $rule = (clone $ruleQuery)->where(function ($q) use ($payoutYear, $ruleName) {
                    $q->where('name', $ruleName)
                        ->orWhere('name', 'like', "%(Year {$payoutYear})%");
                })->first();
            } else {
                $rule = (clone $ruleQuery)->where(function ($q) use ($ruleName) {
                    $q->where('name', $ruleName)
                        ->orWhere('name', 'not like', '%(Year %');
                })->first();
            }

            if ($isEligible && $rate > 0) {
                $ruleStatus = $schemeActive ? CommissionRule::STATUS_ACTIVE : CommissionRule::STATUS_INACTIVE;

                if ($rule) {
                    $rule->update([
                        'rate' => $rate,
                        'status' => $ruleStatus,
                        'name' => $ruleName,
                        'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                        'calculation_basis' => $calculationBasis,
                        'effective_from' => $today,
                    ]);
                } else {
                    $rule = CommissionRule::create([
                        'name' => $ruleName,
                        'code' => CommissionRule::generateRuleCode(),
                        'commission_type' => CommissionRule::TYPE_PERCENTAGE,
                        'calculation_basis' => $calculationBasis,
                        'rate' => $rate,
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $rankId,
                        'effective_from' => $today,
                        'status' => $ruleStatus,
                        'created_by' => $userId,
                    ]);
                }
                $syncedRuleIds[] = $rule->id;
            } elseif ($rule) {
                // If previously created but now not eligible or 0 rate, mark inactive
                $rule->update(['status' => CommissionRule::STATUS_INACTIVE]);
            }
        }

        $deactivateQuery = CommissionRule::where('deposit_scheme_id', $scheme->id);
        if (! empty($syncedRuleIds)) {
            $deactivateQuery->whereNotIn('id', $syncedRuleIds);
        }
        $deactivateQuery->update(['status' => CommissionRule::STATUS_INACTIVE]);
    }

    /**
     * Synchronize dynamic scheme commission rules (Spot and Regular) into scheme_commission_rules table.
     */
    public function syncDynamicSchemeCommissionRules(DepositScheme $scheme, array $rankRules): void
    {
        $tenureMonths = $scheme->getTenureInMonths();
        $schemeActive = ($scheme->status === DepositScheme::STATUS_ACTIVE);
        $syncedIds = [];

        foreach ($rankRules as $item) {
            $rankId = (int) $item['rank_id'];
            $yr = (int) ($item['payout_year'] ?? 1);
            $isEligible = filter_var($item['is_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $regularRate = (float) ($item['regular_commission_rate'] ?? $item['commission_percentage'] ?? 0.00);
            $spotRate = (float) ($item['spot_commission_rate'] ?? 0.00);

            $rule = SchemeCommissionRule::updateOrCreate(
                [
                    'deposit_scheme_id' => $scheme->id,
                    'rank_id' => $rankId,
                    'year_number' => $yr,
                ],
                [
                    'tenure_months' => $tenureMonths,
                    'spot_commission_rate' => $spotRate,
                    'regular_commission_rate' => $regularRate,
                    'is_active' => $isEligible && $schemeActive,
                ]
            );
            $syncedIds[] = $rule->id;
        }

        $staleQuery = SchemeCommissionRule::where('deposit_scheme_id', $scheme->id);
        if (! empty($syncedIds)) {
            $staleQuery->whereNotIn('id', $syncedIds);
        }
        $staleQuery->update(['is_active' => false]);
    }

    /**
     * Aggregate rank rules across all payout years so each rank receives its cumulative commission percentage.
     */
    public function aggregateRankRulesAcrossYears(array $rankRules): array
    {
        $aggregated = [];
        foreach ($rankRules as $row) {
            $rankId = $row['rank_id'];
            if (! isset($aggregated[$rankId])) {
                $aggregated[$rankId] = [
                    'rank_id' => $rankId,
                    'rank_name' => $row['rank_name'] ?? null,
                    'rank_code' => $row['rank_code'] ?? null,
                    'sort_order' => $row['sort_order'] ?? null,
                    'is_eligible' => false,
                    'commission_percentage' => 0.00,
                ];
            }
            if (! empty($row['is_eligible'])) {
                $aggregated[$rankId]['is_eligible'] = true;
                $aggregated[$rankId]['commission_percentage'] = round(
                    $aggregated[$rankId]['commission_percentage'] + (float) ($row['commission_percentage'] ?? 0.00),
                    2
                );
            }
        }

        return array_values($aggregated);
    }
}
