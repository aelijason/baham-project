<?php

namespace App\Modules\Verification;

/** Maps current manual review records to public wording without exposing documents. */
final class ReviewBadge
{
    public static function key(?object $verification, mixed $verifiedAt): ?string
    {
        if (! $verifiedAt || ! $verification || $verification->status !== 'approved' || ! $verification->reviewed_at) {
            return null;
        }

        return match ($verification->method) {
            'cnic' => 'id',
            'face' => 'photo',
            default => null,
        };
    }
}
