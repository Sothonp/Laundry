<?php

namespace App\Services\Payments;

use App\Models\PaymentMethod;

/** Resolves the provider class configured for a payment method. */
class PaymentProviderManager
{
    public function forMethod(PaymentMethod $method): PaymentProvider
    {
        $class = config('payments.providers.'.$method->provider);

        if (! $class) {
            throw new PaymentProviderNotConfigured("Unknown payment provider '{$method->provider}' for method {$method->code}.");
        }

        return app($class);
    }
}
