<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

class WorkspacePolicy
{
    public function access(User $user, Role $role): bool
    {
        return $user->role === $role;
    }
}
