<?php

namespace App\Modules\Verification\Contracts;

interface LivenessVerification
{
    /** Invoke an explicitly approved provider; no provider is configured. */
    public function evaluate(string $sessionId): void;
}
