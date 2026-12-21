<?php

namespace App\Enums;

enum PaymentFrequency: string
{
    case OneTime = 'one_time';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case HalfYearly = 'half_yearly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::OneTime => 'One Time (Lump Sum)',
            self::Daily => 'Daily',
            self::Weekly => 'Weekly',
            self::Monthly => 'Monthly',
            self::Quarterly => 'Quarterly',
            self::HalfYearly => 'Half Yearly',
            self::Yearly => 'Yearly',
        };
    }

    public function installmentsPerYear(): int
    {
        return match ($this) {
            self::OneTime => 1,
            self::Daily => 365,
            self::Weekly => 52,
            self::Monthly => 12,
            self::Quarterly => 4,
            self::HalfYearly => 2,
            self::Yearly => 1,
        };
    }

    public function isRecurring(): bool
    {
        return $this !== self::OneTime;
    }
}
