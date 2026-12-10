<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The business exchange rate (KHR per 1 USD), set by hand by the admin.
 *
 * Rates are append-only. Each payment and expense copies the rate in force when
 * it was recorded, so changing the rate today never alters any past figure.
 */
class ExchangeRateService
{
    public const MIN = '1000';

    public const MAX = '10000';

    /** Used only if nothing has been configured yet (the seeder normally creates this). */
    public const FALLBACK = '4000';

    public function __construct(private AuditLogger $audit) {}

    /** Current KHR-per-USD rate as a decimal string. */
    public function current(): string
    {
        $rate = ExchangeRate::orderByDesc('effective_at')->orderByDesc('id')->value('usd_to_khr');

        return Money::norm($rate ?? self::FALLBACK);
    }

    public function set(mixed $rate, User $by, ?string $note = null): ExchangeRate
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can change the exchange rate.');
        }

        if (! Money::isNumeric($rate) || Money::lt($rate, self::MIN) || Money::gt($rate, self::MAX)) {
            throw ValidationException::withMessages([
                'rate' => 'Enter a rate between '.number_format((int) self::MIN).' and '.number_format((int) self::MAX).' KHR per 1 USD.',
            ]);
        }

        $previous = $this->current();

        $row = ExchangeRate::create([
            'usd_to_khr' => bcadd(Money::norm($rate), '0', 4),
            'effective_at' => now(),
            'set_by' => $by->id,
            'note' => $note,
        ]);

        $this->audit->log(
            'exchange_rate.changed',
            "Exchange rate changed from {$previous} to {$row->usd_to_khr} KHR per USD",
            $row,
            ['usd_to_khr' => $previous],
            ['usd_to_khr' => $row->usd_to_khr],
        );

        return $row;
    }
}
