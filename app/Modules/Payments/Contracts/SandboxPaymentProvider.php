<?php

namespace App\Modules\Payments\Contracts;

/** Future adapter boundary only; no provider-specific behavior is assumed. */
interface SandboxPaymentProvider
{
    public function initiate(int $syntheticOrderId): void;
}
