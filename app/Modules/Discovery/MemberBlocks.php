<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Storage and symmetric lookup only; callers must authorize member actions. */
final class MemberBlocks
{
    public function existsBetween(User $first, User $second): bool
    {
        return DB::table('member_blocks')->where(function ($query) use ($first, $second): void {
            $query->where('blocker_id', $first->id)->where('blocked_id', $second->id);
        })->orWhere(function ($query) use ($first, $second): void {
            $query->where('blocker_id', $second->id)->where('blocked_id', $first->id);
        })->exists();
    }

    public function block(User $owner, User $target): void
    {
        if (! $owner->exists || ! $target->exists || $owner->is($target)) {
            throw new InvalidArgumentException('A member cannot block themselves or an unsaved account.');
        }

        DB::table('member_blocks')->insertOrIgnore([
            'blocker_id' => $owner->id,
            'blocked_id' => $target->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unblock(User $owner, User $target): void
    {
        DB::table('member_blocks')->where('blocker_id', $owner->id)->where('blocked_id', $target->id)->delete();
    }
}
