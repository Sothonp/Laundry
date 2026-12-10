<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;

final class PaymentResult
{
    public function __construct(
        public readonly PaymentStatus $status,
        public readonly string $provider,
        public readonly ?string $reference = null,
    ) {}
}
