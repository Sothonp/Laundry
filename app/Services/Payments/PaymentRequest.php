<?php

namespace App\Services\Payments;

use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;

/** What the provider is asked to handle. Amounts are decimal strings in the method's own currency. */
final class PaymentRequest
{
    public function __construct(
        public readonly Transaction $transaction,
        public readonly PaymentMethod $method,
        public readonly string $amount,
        public readonly ?string $reference,
        public readonly User $by,
    ) {}
}
