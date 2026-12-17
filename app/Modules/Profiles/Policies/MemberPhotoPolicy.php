<?php

namespace App\Modules\Profiles\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfilePhoto;

class MemberPhotoPolicy
{
    public function manage(User $user, ?MemberProfilePhoto $photo = null): bool
    {
        return ! $user->member_deactivated_at && app()->environment(['local', 'testing']) && $user->role === Role::Member && $user->hasVerifiedEmail() && ($photo === null || (int) $photo->user_id === (int) $user->id);
    }
}
