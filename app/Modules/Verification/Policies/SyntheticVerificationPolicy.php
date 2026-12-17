<?php

namespace App\Modules\Verification\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Models\SyntheticVerification;
use App\Modules\Verification\SyntheticPreview;

class SyntheticVerificationPolicy
{
    public function submit(User $user, ?SyntheticVerification $record = null): bool
    {
        return SyntheticPreview::enabled() && SyntheticPreview::account($user) && $user->role === Role::Member && $user->hasVerifiedEmail()
            && ($record === null || $record->user_id === $user->id);
    }

    public function review(User $user, SyntheticVerification $record): bool
    {
        return SyntheticPreview::enabled() && SyntheticPreview::account($user) && $user->role === Role::Admin && $user->hasVerifiedEmail();
    }
}
