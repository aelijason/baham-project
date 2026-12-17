<?php

namespace App\Modules\Payments;

use App\Modules\Payments\Contracts\SandboxWebhookVerifier;
use LogicException;

final class DisabledSandboxWebhookVerifier implements SandboxWebhookVerifier
{
    public function verify(string $payload, string $signature): VerifiedSyntheticPaymentEvent
    {
        throw new LogicException('No webhook verifier is configured.');
    }
}
