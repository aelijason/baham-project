<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\VerifiedSyntheticPaymentEvent;

interface SandboxWebhookVerifier
{
    public function verify(string $payload, string $signature): VerifiedSyntheticPaymentEvent;
}
