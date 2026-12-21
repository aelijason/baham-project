<?php

namespace App\Modules\Identity\Search;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AdminPhotoSearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'photos';
    }

    public function label(): string
    {
        return 'Photo reviews';
    }

    public function allowed(User $admin): bool
    {
        return $admin->can('access-admin-workspace') && app()->environment(['local', 'testing']);
    }

    public function search(string $term, int $limit, int $offset = 0): array
    {
        if (! Str::isUuid($term) && ! ctype_digit($term)) {
            return [];
        }
        $query = DB::table('member_profile_photos');
        if (Str::isUuid($term)) {
            $query->where('id', $term);
        } else {
            $query->where('user_id', (int) $term);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->offset($offset)->limit($limit + 1)->get(['id', 'status'])->map(fn ($row) => [
            'title' => 'Photo review '.$row->id, 'detail' => str_replace('_', ' ', $row->status), 'url' => route('admin.photos.index', ['status' => 'all', 'photo' => $row->id]), 'icon' => 'photo',
        ])->all();
    }
}
