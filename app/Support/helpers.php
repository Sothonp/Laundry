<?php

use App\Enums\Currency;
use App\Support\Money;

if (! function_exists('money')) {
    /** Format an amount for display: money('20000') => ៛20,000, money('12.5', 'USD') => $12.50 */
    function money(mixed $amount, Currency|string $currency = 'KHR', bool $symbol = true): string
    {
        return Money::format($amount, $currency, $symbol);
    }
}

if (! function_exists('money_pdf')) {
    /**
     * Same as money() but safe for PDF files: the PDF engine's fonts have no riel sign (៛),
     * so riel is written as "KHR 20,000". Dollars keep the $ sign.
     */
    function money_pdf(mixed $amount, Currency|string $currency = 'KHR'): string
    {
        $currency = $currency instanceof Currency ? $currency : Currency::from($currency);

        return $currency === Currency::KHR
            ? 'KHR '.Money::format($amount, $currency, false)
            : Money::format($amount, $currency);
    }
}

if (! function_exists('khr')) {
    function khr(mixed $amount): string
    {
        return Money::format($amount, Currency::KHR);
    }
}

if (! function_exists('usd')) {
    function usd(mixed $amount): string
    {
        return Money::format($amount, Currency::USD);
    }
}
