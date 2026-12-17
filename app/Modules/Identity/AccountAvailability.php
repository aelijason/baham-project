<?php

namespace App\Modules\Identity;

final class AccountAvailability
{
    public function enabled(): bool
    {
        return (bool) config('identity.accounts_enabled')
            && (config('mail.default') === 'smtp' || (app()->environment('testing') && config('mail.default') === 'array'));
    }
}
