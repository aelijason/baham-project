<?php

namespace App\Modules\Payments;

final readonly class VerifiedSyntheticPaymentEvent
{
    public function __construct(public string $eventId, public int $orderId, public int $amountMinor, public string $currency) {}
}
