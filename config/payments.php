<?php

use App\Services\Payments\ABAPaymentProvider;
use App\Services\Payments\ManualPaymentProvider;

/*
|--------------------------------------------------------------------------
| Payment providers
|--------------------------------------------------------------------------
|
| Every row in the `payment_methods` table names a provider in its `provider`
| column. PaymentService looks that key up here to find the class that decides
| what happens when a payment is recorded.
|
| PHASE 1 (today): every method uses "manual". Staff check that the money has
| really arrived (cash in the drawer, or the ABA app shows the transfer), type
| the amount, and press Confirm. Nothing talks to a bank.
|
| PHASE 2 (future): once ABA PayWay access is approved, implement
| App\Services\Payments\ABAPaymentProvider and set `provider = 'aba_payway'`
| on the `aba_khqr` payment method. No other code needs rewriting.
| See docs/ABA_INTEGRATION.md.
|
*/

return [

    'providers' => [
        'manual' => ManualPaymentProvider::class,
        'aba_payway' => ABAPaymentProvider::class,
    ],

    // Read by ABAPaymentProvider once it is implemented. Leave empty in Phase 1.
    'aba_payway' => [
        'merchant_id' => env('ABA_PAYWAY_MERCHANT_ID'),
        'api_key' => env('ABA_PAYWAY_API_KEY'),
        'base_url' => env('ABA_PAYWAY_BASE_URL'),
    ],

];
