<?php

namespace App\Modules\Verification\Contracts;

interface ImageQualityAssessment
{
    /** Assess image quality without making an identity or liveness decision. */
    public function assess(string $privateImageReference): array;
}
