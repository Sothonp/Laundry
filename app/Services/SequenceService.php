<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Human-readable unique codes such as LND-20261210-0001.
 *
 * The counter row is locked, so two people saving at the same second can never
 * receive the same number. Call this inside the caller's DB transaction: if the
 * save rolls back, the number is released with it.
 */
class SequenceService
{
    public function next(string $prefix, CarbonInterface $at): string
    {
        $key = $prefix.'-'.$at->format('Ymd');

        return DB::transaction(function () use ($key) {
            DB::table('daily_counters')->insertOrIgnore(['key' => $key, 'last_number' => 0]);

            $row = DB::table('daily_counters')->where('key', $key)->lockForUpdate()->first();
            $next = $row->last_number + 1;

            DB::table('daily_counters')->where('key', $key)->update(['last_number' => $next]);

            return sprintf('%s-%04d', $key, $next);
        });
    }
}
