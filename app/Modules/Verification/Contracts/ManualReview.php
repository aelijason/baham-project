<?php

namespace App\Modules\Verification\Contracts;

interface ManualReview
{
    /** Review remains subject to authorization and audit. */
    public function review(string $sessionId, int $reviewerId, string $decision): void;
}
