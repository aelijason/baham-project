<?php

namespace App\Modules\Verification\Images;

final readonly class PreparedImage
{
    public function __construct(
        public string $jpeg,
        public int $width,
        public int $height,
        public float $edgeScore,
    ) {}
}
