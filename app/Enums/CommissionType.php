<?php

namespace App\Enums;

enum CommissionType: string
{
    case Spot = 'spot';
    case Regular = 'regular';

    public function label(): string
    {
        return match ($this) {
            self::Spot => 'Spot Commission',
            self::Regular => 'Regular Commission',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Spot => 'bg-indigo-100 text-indigo-800 border-indigo-200',
            self::Regular => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        };
    }
}
