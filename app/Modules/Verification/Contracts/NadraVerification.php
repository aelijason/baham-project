<?php

namespace App\Modules\Verification\Contracts;

interface NadraVerification
{
    /** Requires approved access and an authorized integration. */
    public function evaluate(string $sessionId): void;
}
