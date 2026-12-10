<?php

namespace App\Services\Payments;

/**
 * PLACEHOLDER for the future ABA PayWay integration (Phase 2).
 *
 * This is intentionally NOT implemented: no request is ever sent to ABA and no
 * payment is ever "pretend confirmed". If someone points a payment method at
 * `aba_payway` before the integration exists, recording a payment fails loudly
 * instead of silently doing the wrong thing.
 *
 * To implement (see docs/ABA_INTEGRATION.md):
 *  1. Obtain PayWay merchant credentials and put them in .env (config/payments.php).
 *  2. initiate(): call PayWay to create a payment request / dynamic KHQR and
 *     return PaymentStatus::Pending with the provider reference.
 *  3. Add a signed webhook route that verifies the signature, finds the payment by
 *     `reference`, rejects duplicates, and confirms it through PaymentService.
 *  4. Set payment_methods.provider = 'aba_payway' for `aba_khqr`.
 */
class ABAPaymentProvider implements PaymentProvider
{
    public function key(): string
    {
        return 'aba_payway';
    }

    public function initiate(PaymentRequest $request): PaymentResult
    {
        throw new PaymentProviderNotConfigured(
            'ABA PayWay integration is not implemented yet. Record ABA KHQR payments manually '
            .'(payment method provider = "manual").'
        );
    }
}
