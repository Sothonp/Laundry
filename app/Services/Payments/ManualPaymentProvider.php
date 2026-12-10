<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;

/**
 * Phase 1 provider. Used for KHR cash, USD cash AND ABA KHQR.
 *
 * It never calls a bank. By the time staff press "Confirm payment" they have
 * checked that the money really arrived, so the payment is Confirmed. Selecting
 * ABA KHQR alone never marks anything as paid: a payment only exists once an
 * amount has been entered and confirmed.
 */
class ManualPaymentProvider implements PaymentProvider
{
    public function key(): string
    {
        return 'manual';
    }

    public function initiate(PaymentRequest $request): PaymentResult
    {
        return new PaymentResult(
            status: PaymentStatus::Confirmed,
            provider: $this->key(),
            reference: $request->reference,
        );
    }
}
