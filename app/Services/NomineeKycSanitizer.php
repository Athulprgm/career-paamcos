<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Sanitizes and formats nominee gender, nominee DOB, and KYC/Aadhaar expiry dates
 * so null values and legacy placeholder values never display erroneously on authorization screens.
 */
class NomineeKycSanitizer
{
    /**
     * Allowed canonical nominee gender codes.
     *
     * @var array<string, string>
     */
    public const GENDER_OPTIONS = [
        'MALE' => 'Male',
        'FEMALE' => 'Female',
        'OTHER' => 'Other',
    ];

    /**
     * Legacy placeholder tokens that must be treated as null / unset.
     *
     * @var array<int, string>
     */
    private const PLACEHOLDER_TOKENS = [
        '',
        '-',
        '--',
        '—',
        'N/A',
        'NA',
        'NULL',
        'NONE',
        'NIL',
        'UNKNOWN',
        'NOT SPECIFIED',
        'NOT PROVIDED',
        'NOT APPLICABLE',
        'SELECT',
        '0',
        '0000-00-00',
        '0000-00-00 00:00:00',
        '00-00-0000',
        '00/00/0000',
        '01-01-1900',
        '01/01/1900',
        '1900-01-01',
        '1901-01-01',
        '01-01-1970',
        '01/01/1970',
        '1970-01-01',
        '1969-12-31',
        '9999-12-31',
        '31-12-9999',
        '31/12/9999',
        '2099-12-31',
        '31-12-2099',
        '31/12/2099',
        '2999-12-31',
    ];

    /**
     * Normalize nominee gender to MALE | FEMALE | OTHER or null.
     * Never silently defaults null or invalid/legacy tokens to Male.
     */
    public static function sanitizeGender(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = strtoupper(trim((string) $value));
        if ($clean === '' || in_array($clean, self::PLACEHOLDER_TOKENS, true)) {
            return null;
        }

        return match ($clean) {
            'M', 'MALE', 'MAN' => 'MALE',
            'F', 'FEMALE', 'WOMAN' => 'FEMALE',
            'O', 'OTHER', 'OTHERS', 'TRANSGENDER', 'NON-BINARY', 'NONBINARY' => 'OTHER',
            default => null,
        };
    }

    /**
     * Human-readable nominee gender label for authorization & review views.
     */
    public static function formatGenderForDisplay(mixed $value, string $emptyLabel = 'Not Specified'): string
    {
        $sanitized = self::sanitizeGender($value);

        return $sanitized !== null ? self::GENDER_OPTIONS[$sanitized] : $emptyLabel;
    }

    /**
     * Sanitize nominee date of birth:
     * - Strips null / empty / legacy placeholder dates (0000-00-00, 1900-01-01, 1970-01-01, 2099-12-31, 9999-12-31)
     * - Rejects future dates or implausible ages (> 120 years)
     */
    public static function sanitizeNomineeDob(mixed $value): ?Carbon
    {
        $parsed = self::parseCleanDate($value);
        if ($parsed === null) {
            return null;
        }

        $today = Carbon::today();
        if ($parsed->gt($today)) {
            return null;
        }

        $age = $parsed->diffInYears($today);
        if ($age > 120) {
            return null;
        }

        return $parsed;
    }

    /**
     * Format nominee DOB safely for authorization views.
     */
    public static function formatNomineeDobForDisplay(mixed $value, string $emptyLabel = 'Not Provided'): string
    {
        $dob = self::sanitizeNomineeDob($value);

        return $dob ? $dob->format('d M Y') : $emptyLabel;
    }

    /**
     * Derive nominee age from sanitized DOB, falling back to stored integer age when valid (1..120).
     */
    public static function resolveNomineeAge(mixed $dobValue, mixed $storedAge): ?int
    {
        $dob = self::sanitizeNomineeDob($dobValue);
        if ($dob !== null) {
            return (int) $dob->age;
        }

        if ($storedAge !== null && is_numeric($storedAge)) {
            $age = (int) $storedAge;
            if ($age >= 0 && $age <= 120) {
                return $age;
            }
        }

        return null;
    }

    /**
     * Determine whether an ID document type refers to Indian Aadhaar (which has no expiry date).
     */
    public static function isAadhaarIdType(?string $idType): bool
    {
        if ($idType === null) {
            return false;
        }

        $clean = strtoupper(trim($idType));

        return str_contains($clean, 'AADHAAR')
            || str_contains($clean, 'AADHAR')
            || str_contains($clean, 'ADHAAR')
            || str_contains($clean, 'ADHAR')
            || $clean === 'UID'
            || $clean === 'UIDAI';
    }

    /**
     * Sanitize KYC ID expiry date.
     * For Aadhaar IDs, ALWAYS returns null because Aadhaar cards do not expire.
     * For other IDs (Passport, Driving License), strips legacy placeholder dates.
     */
    public static function sanitizeIdExpiryDate(?string $idType, mixed $value): ?Carbon
    {
        if (self::isAadhaarIdType($idType)) {
            return null;
        }

        return self::parseCleanDate($value);
    }

    /**
     * Format KYC ID expiry date safely for authorization screens.
     */
    public static function formatIdExpiryForDisplay(?string $idType, mixed $value, string $emptyLabel = 'Not Applicable'): string
    {
        if (self::isAadhaarIdType($idType)) {
            return 'Not Applicable (Aadhaar Does Not Expire)';
        }

        $date = self::parseCleanDate($value);

        return $date ? $date->format('d M Y') : $emptyLabel;
    }

    /**
     * Parse a date value while rejecting sentinel / legacy placeholder dates.
     */
    public static function parseCleanDate(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            $iso = $value->format('Y-m-d');
            if (self::isPlaceholderIsoDate($iso)) {
                return null;
            }

            return Carbon::parse($iso)->startOfDay();
        }

        $raw = trim((string) $value);
        if ($raw === '' || in_array(strtoupper($raw), self::PLACEHOLDER_TOKENS, true)) {
            return null;
        }

        if (preg_match('/^0{4}[-\\/]0{2}[-\\/]0{2}/', $raw)) {
            return null;
        }

        try {
            $parsed = Carbon::parse($raw)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        $iso = $parsed->format('Y-m-d');
        if (self::isPlaceholderIsoDate($iso) || $parsed->year < 1902 || $parsed->year > 2098) {
            return null;
        }

        return $parsed;
    }

    private static function isPlaceholderIsoDate(string $isoDate): bool
    {
        return in_array($isoDate, [
            '0000-00-00',
            '0001-01-01',
            '1899-12-30',
            '1900-01-01',
            '1901-01-01',
            '1969-12-31',
            '1970-01-01',
            '2099-12-31',
            '2999-12-31',
            '9999-12-31',
        ], true);
    }
}
