<?php

namespace App\Modules\Identity\Search;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Support\Facades\DB;

final class AdminMemberSearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'members';
    }

    public function label(): string
    {
        return 'Members';
    }

    public function allowed(User $admin): bool
    {
        return $admin->can('access-admin-workspace');
    }

    public static function filter($query, string $term): void
    {
        $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term))).'%';
        $query->where(function ($query) use ($search, $term): void {
            $query->whereRaw("LOWER(users.email) LIKE ? ESCAPE '!'", [$search])->orWhereRaw("LOWER(profiles.display_name) LIKE ? ESCAPE '!'", [$search]);
            if (ctype_digit($term)) {
                $query->orWhere('users.id', (int) $term);
            }
        });
    }

    public function search(string $term, int $limit, int $offset = 0): array
    {
        $query = DB::table('users')->where('users.role', Role::Member->value)->leftJoin('profiles', 'profiles.user_id', '=', 'users.id');
        self::filter($query, $term);
        if (ctype_digit($term)) {
            $query->orderByRaw('CASE WHEN users.id = ? THEN 0 ELSE 1 END', [(int) $term]);
        }

        return $query->orderByDesc('users.id')->offset($offset)->limit($limit + 1)->get(['users.id', 'users.email', 'profiles.display_name'])->map(fn ($row) => [
            'title' => $row->display_name ?: __('admin.unnamed'), 'detail' => $row->email, 'url' => route('admin.member', $row->id), 'icon' => 'person',
        ])->all();
    }
}
