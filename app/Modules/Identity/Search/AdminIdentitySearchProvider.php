<?php

namespace App\Modules\Identity\Search;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AdminIdentitySearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'identity';
    }

    public function label(): string
    {
        return 'Identity reviews';
    }

    public function allowed(User $admin): bool
    {
        return $admin->can('review-identity-verification');
    }

    public function search(string $term, int $limit, int $offset = 0): array
    {
        if (! ctype_digit($term)) {
            return [];
        }

        return DB::table('identity_verifications')->where(fn ($query) => $query->where('id', (int) $term)->orWhere('user_id', (int) $term))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $term])->orderByDesc('id')->offset($offset)->limit($limit + 1)->get(['id', 'status'])
            ->map(fn ($row) => ['title' => 'Identity review #'.$row->id, 'detail' => str_replace('_', ' ', $row->status), 'url' => route('identity-verification.show', $row->id), 'icon' => 'identity'])->all();
    }
}
