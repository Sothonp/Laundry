<?php

namespace App\Casts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A calendar date (business day) stored as plain 'Y-m-d'.
 *
 * Eloquent's built-in 'date' cast writes 'Y-m-d 00:00:00'. MySQL quietly trims that for a DATE column,
 * but other databases keep the time part and then "BETWEEN '2026-12-10' AND '2026-12-10'" finds nothing.
 * Storing exactly 'Y-m-d' makes every date filter and report behave the same everywhere.
 *
 * @implements CastsAttributes<Carbon|null, CarbonInterface|string|null>
 */
class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return ($value instanceof CarbonInterface ? $value : Carbon::parse($value))->toDateString();
    }
}
