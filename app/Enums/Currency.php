<?php

namespace App\Enums;

/**
 * The two currencies the business handles. They are never added together
 * directly; any combined figure is an explicitly labelled KHR estimate.
 */
enum Currency: string
{
    case KHR = 'KHR';
    case USD = 'USD';

    public function symbol(): string
    {
        return match ($this) {
            self::KHR => '៛',
            self::USD => '$',
        };
    }

    /** Decimal places shown to people (storage is always DECIMAL(18,2)). */
    public function decimals(): int
    {
        return match ($this) {
            self::KHR => 0,
            self::USD => 2,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::KHR => 'Cambodian Riel',
            self::USD => 'US Dollar',
        };
    }
}
