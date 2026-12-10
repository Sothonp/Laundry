<?php

namespace App\Services\Payments;

/**
 * A way of turning "the customer wants to pay X" into a payment status.
 *
 * Manual (Phase 1): staff already verified the money, so the payment is
 * Confirmed immediately. A future ABA PayWay provider would instead create a
 * Pending payment with a dynamic QR / payment request, and a signed webhook
 * would later move it to Confirmed (matching on `reference`, rejecting
 * duplicates). Either way PaymentService stays the single place that writes
 * payments and updates balances.
 */
interface PaymentProvider
{
    /** Matches the key used in config/payments.php and payment_methods.provider. */
    public function key(): string;

    /** Decide the initial status (and any provider reference) for a payment being recorded. */
    public function initiate(PaymentRequest $request): PaymentResult;
}
