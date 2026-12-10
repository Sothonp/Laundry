<?php

namespace App\Support;

use App\Enums\Currency;

/**
 * Exact decimal arithmetic for money. Amounts travel as numeric strings and are
 * combined with bcmath, so no floating-point value ever touches a financial
 * calculation. Storage precision is DECIMAL(18,2); rates use 4 decimals.
 */
final class Money
{
    public const SCALE = 2;

    public static function norm(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        $value = trim((string) $value);
        // Accept "1,234.50" typed by people.
        $value = str_replace([',', ' '], '', $value);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new \InvalidArgumentException("Not a valid decimal amount: {$value}");
        }

        return $value;
    }

    public static function isNumeric(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return (bool) preg_match('/^-?\d+(\.\d+)?$/', str_replace([',', ' '], '', trim((string) $value)));
    }

    public static function add(mixed $a, mixed $b, int $scale = self::SCALE): string
    {
        return bcadd(self::norm($a), self::norm($b), $scale);
    }

    public static function sub(mixed $a, mixed $b, int $scale = self::SCALE): string
    {
        return bcsub(self::norm($a), self::norm($b), $scale);
    }

    /** Multiply and round half-up to $scale decimals. */
    public static function mul(mixed $a, mixed $b, int $scale = self::SCALE): string
    {
        return self::round(bcmul(self::norm($a), self::norm($b), $scale + 6), $scale);
    }

    /** Divide and round half-up to $scale decimals. */
    public static function div(mixed $a, mixed $b, int $scale = self::SCALE): string
    {
        return self::round(bcdiv(self::norm($a), self::norm($b), $scale + 6), $scale);
    }

    public static function cmp(mixed $a, mixed $b, int $scale = self::SCALE): int
    {
        return bccomp(self::norm($a), self::norm($b), $scale);
    }

    public static function gt(mixed $a, mixed $b): bool
    {
        return self::cmp($a, $b) === 1;
    }

    public static function gte(mixed $a, mixed $b): bool
    {
        return self::cmp($a, $b) >= 0;
    }

    public static function lt(mixed $a, mixed $b): bool
    {
        return self::cmp($a, $b) === -1;
    }

    public static function isZero(mixed $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function max(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::add($a, 0) : self::add($b, 0);
    }

    public static function min(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::add($a, 0) : self::add($b, 0);
    }

    /** Round half away from zero to $scale decimals. */
    public static function round(string $value, int $scale = self::SCALE): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';
        $adjusted = str_starts_with($value, '-')
            ? bcsub($value, $half, $scale + 1)
            : bcadd($value, $half, $scale + 1);

        return bcadd(self::truncate($adjusted, $scale), '0', $scale);
    }

    private static function truncate(string $value, int $scale): string
    {
        return bcadd($value, '0', $scale);
    }

    /** Sum a list of amounts. */
    public static function sum(iterable $values, int $scale = self::SCALE): string
    {
        $total = '0';
        foreach ($values as $v) {
            $total = bcadd($total, self::norm($v), $scale);
        }

        return bcadd($total, '0', $scale);
    }

    /** Convert an amount in $currency to KHR using $rate (KHR per 1 unit; rate = 1 for KHR). Whole riel. */
    public static function toKhr(mixed $amount, Currency|string $currency, mixed $rate): string
    {
        $currency = $currency instanceof Currency ? $currency : Currency::from($currency);

        if ($currency === Currency::KHR) {
            return bcadd(self::round(self::norm($amount), 0), '0', 2);
        }

        return bcadd(self::round(bcmul(self::norm($amount), self::norm($rate), 8), 0), '0', 2);
    }

    /** Convert a KHR value to $currency (USD) at $rate, rounded to cents. */
    public static function fromKhr(mixed $khr, Currency|string $currency, mixed $rate): string
    {
        $currency = $currency instanceof Currency ? $currency : Currency::from($currency);

        if ($currency === Currency::KHR) {
            return bcadd(self::norm($khr), '0', 2);
        }

        return self::div($khr, $rate, 2);
    }

    /** Human display: ៛20,000 / $12.50. */
    public static function format(mixed $amount, Currency|string $currency = Currency::KHR, bool $withSymbol = true): string
    {
        $currency = $currency instanceof Currency ? $currency : Currency::from($currency);
        $value = self::norm($amount ?? 0);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');

        $decimals = $currency->decimals();
        $rounded = self::round($value, $decimals);
        [$int, $frac] = array_pad(explode('.', $rounded), 2, '');

        $out = self::groupThousands($int).($decimals > 0 ? '.'.str_pad($frac, $decimals, '0') : '');
        $isZero = ! preg_match('/[1-9]/', $out);

        return ($negative && ! $isZero ? '-' : '').($withSymbol ? $currency->symbol() : '').$out;
    }

    private static function groupThousands(string $digits): string
    {
        return strrev(implode(',', str_split(strrev($digits), 3)));
    }
}
