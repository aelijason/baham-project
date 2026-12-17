<?php

namespace App\Modules\Verification\Contracts;

interface GuidedCapture
{
    /** Start an authorized capture session; never confer identity approval. */
    public function begin(string $sessionId): void;
}
