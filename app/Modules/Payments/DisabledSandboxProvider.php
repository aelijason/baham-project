<?php

namespace App\Modules\Payments;

use App\Modules\Payments\Contracts\SandboxPaymentProvider;
use LogicException;

/** There is no configured sandbox provider, so initiation always fails closed. */
final class DisabledSandboxProvider implements SandboxPaymentProvider
{
    public function initiate(int $syntheticOrderId): void
    {
        throw new LogicException('No payment sandbox provider is configured.');
    }
}
