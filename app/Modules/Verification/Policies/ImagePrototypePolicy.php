<?php

namespace App\Modules\Verification\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Images\ImagePrototypeGuard;
use App\Modules\Verification\SyntheticPreview;

class ImagePrototypePolicy
{
    public function submit(User $user): bool
    {
        return ImagePrototypeGuard::enabled() && SyntheticPreview::account($user) && $user->role === Role::Member && $user->hasVerifiedEmail();
    }

    public function review(User $user): bool
    {
        return ImagePrototypeGuard::enabled() && SyntheticPreview::account($user) && $user->role === Role::Admin && $user->hasVerifiedEmail();
    }
}
