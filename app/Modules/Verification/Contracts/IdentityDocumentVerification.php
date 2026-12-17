<?php

namespace App\Modules\Verification\Contracts;

interface IdentityDocumentVerification
{
    public function evaluate(string $sessionId): void;
}
