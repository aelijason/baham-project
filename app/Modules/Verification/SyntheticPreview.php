<?php

namespace App\Modules\Verification;

use App\Models\User;

class SyntheticPreview
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing'])
            && config('synthetic_verification.enabled')
            && config('identity.preview_enabled')
            && config('database.default') === 'sqlite'
            && in_array(config('mail.default'), ['log', 'array'], true);
    }

    public static function account(User $user): bool
    {
        return is_string($user->email) && str_ends_with(strtolower($user->email), '@example.test');
    }
}
