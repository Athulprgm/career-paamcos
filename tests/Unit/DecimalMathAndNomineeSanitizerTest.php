<?php

namespace Tests\Unit;

use App\Services\NomineeKycSanitizer;
use App\Support\DecimalMath;
use PHPUnit\Framework\TestCase;

class DecimalMathAndNomineeSanitizerTest extends TestCase
{
    public function test_decimal_math_eliminates_binary_floating_point_drift(): void
    {
        $sum = DecimalMath::add(0.1, 0.2, 2);
        $this->assertSame('0.30', $sum);

        // 100000 * 5% * 183 / 365 = 2506.849315... -> half-up rounds to 2506.85
        $interest = DecimalMath::round(
            DecimalMath::div(DecimalMath::mul(DecimalMath::mul('100000', '5'), '183'), '36500'),
            2
        );
        $this->assertSame('2506.85', $interest);
    }

    public function test_decimal_math_performs_half_up_rounding_and_prevents_negative_zero(): void
    {
        $this->assertSame('1.01', DecimalMath::round('1.005', 2));
        $this->assertSame('1.00', DecimalMath::round('1.0049', 2));
        $this->assertSame('-1.01', DecimalMath::round('-1.005', 2));
        $this->assertSame('0.00', DecimalMath::round('-0.004', 2));
        $this->assertSame('0.00', DecimalMath::div('100', '0', 2));
        $this->assertSame('0.00', DecimalMath::maxZero('-25.40', 2));
    }

    public function test_decimal_math_computes_exact_percentages(): void
    {
        $this->assertSame('2000.00', DecimalMath::percent('100000.00', '2.00'));
        $this->assertSame('622.22', DecimalMath::percent('15555.55', '4.00'));
        $this->assertSame('12.00', DecimalMath::percent('600.00', '2.00'));
    }

    public function test_nominee_gender_sanitization_never_defaults_null_or_placeholders_to_male(): void
    {
        foreach ([null, '', ' ', '-', 'N/A', 'NA', 'NULL', 'NONE', 'UNKNOWN', 'Not Specified', '0'] as $raw) {
            $this->assertNull(NomineeKycSanitizer::sanitizeGender($raw));
            $this->assertSame('Not Specified', NomineeKycSanitizer::formatGenderForDisplay($raw));
        }

        $this->assertSame('MALE', NomineeKycSanitizer::sanitizeGender('male'));
        $this->assertSame('MALE', NomineeKycSanitizer::sanitizeGender('M'));
        $this->assertSame('FEMALE', NomineeKycSanitizer::sanitizeGender('Female'));
        $this->assertSame('FEMALE', NomineeKycSanitizer::sanitizeGender('f'));
        $this->assertSame('OTHER', NomineeKycSanitizer::sanitizeGender('Transgender'));
        $this->assertSame('Female', NomineeKycSanitizer::formatGenderForDisplay('FEMALE'));
    }

    public function test_nominee_dob_sanitization_rejects_legacy_placeholders_and_future_dates(): void
    {
        $placeholders = [
            null,
            '',
            'N/A',
            '0000-00-00',
            '0000-00-00 00:00:00',
            '1900-01-01',
            '01-01-1900',
            '1970-01-01',
            '01/01/1970',
            '2099-12-31',
            '9999-12-31',
            '2080-05-01',
            '1880-01-01',
        ];

        foreach ($placeholders as $raw) {
            $this->assertNull(NomineeKycSanitizer::sanitizeNomineeDob($raw), 'Expected null for placeholder DOB: '.var_export($raw, true));
            $this->assertSame('Not Provided', NomineeKycSanitizer::formatNomineeDobForDisplay($raw));
        }

        $validDob = NomineeKycSanitizer::sanitizeNomineeDob('1992-05-15');
        $this->assertNotNull($validDob);
        $this->assertSame('1992-05-15', $validDob->toDateString());
        $this->assertSame('15 May 1992', NomineeKycSanitizer::formatNomineeDobForDisplay('1992-05-15'));
    }

    public function test_aadhaar_expiry_is_always_null_while_other_ids_keep_valid_expiry_and_strip_placeholders(): void
    {
        foreach (['Aadhaar', 'AADHAR', 'Aadhaar Card', 'UID', 'UIDAI'] as $aadhaarType) {
            $this->assertTrue(NomineeKycSanitizer::isAadhaarIdType($aadhaarType));
            $this->assertNull(NomineeKycSanitizer::sanitizeIdExpiryDate($aadhaarType, '2035-12-31'));
            $this->assertNull(NomineeKycSanitizer::sanitizeIdExpiryDate($aadhaarType, '9999-12-31'));
            $this->assertSame(
                'Not Applicable (Aadhaar Does Not Expire)',
                NomineeKycSanitizer::formatIdExpiryForDisplay($aadhaarType, '2035-12-31')
            );
        }

        $this->assertFalse(NomineeKycSanitizer::isAadhaarIdType('Passport'));
        $this->assertNull(NomineeKycSanitizer::sanitizeIdExpiryDate('Passport', '9999-12-31'));
        $this->assertNull(NomineeKycSanitizer::sanitizeIdExpiryDate('Passport', '1970-01-01'));
        $this->assertSame('Not Applicable', NomineeKycSanitizer::formatIdExpiryForDisplay('Passport', '9999-12-31'));

        $passportExpiry = NomineeKycSanitizer::sanitizeIdExpiryDate('Passport', '2032-08-10');
        $this->assertNotNull($passportExpiry);
        $this->assertSame('2032-08-10', $passportExpiry->toDateString());
        $this->assertSame('10 Aug 2032', NomineeKycSanitizer::formatIdExpiryForDisplay('Passport', '2032-08-10'));
    }
}
