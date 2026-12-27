<?php

namespace App\Support;

/**
 * Exact arbitrary-precision decimal arithmetic helper powered by BCMath.
 * Avoids binary floating-point rounding drift in financial calculations.
 */
final class DecimalMath
{
    public const INTERNAL_SCALE = 10;

    public const MONEY_SCALE = 2;

    /**
     * Normalize numeric input to a canonical decimal string.
     */
    public static function normalize(int|float|string|null $value, int $scale = self::INTERNAL_SCALE): string
    {
        if ($value === null || $value === '') {
            return bcadd('0', '0', $scale);
        }

        if (is_int($value)) {
            return bcadd((string) $value, '0', $scale);
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                return bcadd('0', '0', $scale);
            }

            $formatted = rtrim(rtrim(sprintf('%.12F', $value), '0'), '.');

            return bcadd($formatted === '' || $formatted === '-0' ? '0' : $formatted, '0', $scale);
        }

        $clean = str_replace([',', ' '], '', trim($value));
        if ($clean === '' || ! is_numeric($clean)) {
            return bcadd('0', '0', $scale);
        }

        if (stripos($clean, 'e') !== false) {
            $clean = rtrim(rtrim(sprintf('%.12F', (float) $clean), '0'), '.');
        }

        return bcadd($clean, '0', $scale);
    }

    public static function add(int|float|string|null $left, int|float|string|null $right, int $scale = self::INTERNAL_SCALE): string
    {
        return bcadd(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function sub(int|float|string|null $left, int|float|string|null $right, int $scale = self::INTERNAL_SCALE): string
    {
        return bcsub(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function mul(int|float|string|null $left, int|float|string|null $right, int $scale = self::INTERNAL_SCALE): string
    {
        return bcmul(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function div(int|float|string|null $left, int|float|string|null $right, int $scale = self::INTERNAL_SCALE): string
    {
        $divisor = self::normalize($right, $scale);
        if (bccomp($divisor, '0', $scale) === 0) {
            return bcadd('0', '0', $scale);
        }

        return bcdiv(self::normalize($left, $scale), $divisor, $scale);
    }

    /**
     * Half-up decimal rounding (standard banking convention).
     */
    public static function round(int|float|string|null $value, int $precision = self::MONEY_SCALE): string
    {
        $calcScale = max($precision + 4, self::INTERNAL_SCALE);
        $normalized = self::normalize($value, $calcScale);
        $isNegative = str_starts_with($normalized, '-');

        $halfUnit = '0.'.str_repeat('0', $precision).'5';
        $adjusted = $isNegative
            ? bcsub($normalized, $halfUnit, $calcScale)
            : bcadd($normalized, $halfUnit, $calcScale);

        $truncated = bcadd($adjusted, '0', $precision);

        // Avoid negative zero "-0.00"
        if (bccomp($truncated, '0', $precision) === 0) {
            return bcadd('0', '0', $precision);
        }

        return $truncated;
    }

    /**
     * Calculate exact percentage of an amount rounded half-up to 2 decimal places.
     */
    public static function percent(int|float|string|null $amount, int|float|string|null $ratePercent, int $precision = self::MONEY_SCALE): string
    {
        $raw = self::div(
            self::mul($amount, $ratePercent, self::INTERNAL_SCALE),
            '100',
            self::INTERNAL_SCALE
        );

        return self::round($raw, $precision);
    }

    /**
     * Floor a decimal string at zero.
     */
    public static function maxZero(int|float|string|null $value, int $precision = self::MONEY_SCALE): string
    {
        $rounded = self::round($value, $precision);

        return bccomp($rounded, '0', $precision) === -1
            ? bcadd('0', '0', $precision)
            : $rounded;
    }

    public static function compare(int|float|string|null $left, int|float|string|null $right, int $scale = self::MONEY_SCALE): int
    {
        return bccomp(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }
}
