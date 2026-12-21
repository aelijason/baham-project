<?php

namespace App\Modules\Identity\Search;

use App\Models\User;

final class AdminPageSearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'pages';
    }

    public function label(): string
    {
        return 'Admin pages';
    }

    public function allowed(User $admin): bool
    {
        return $admin->can('access-admin-workspace');
    }

    public function search(string $term, int $limit, int $offset = 0): array
    {
        $admin = auth()->user();
        $pages = [
            ['Overview', 'dashboard home', 'admin.home', 'page'],
            ['Members', 'accounts profiles', 'admin.members', 'person'],
            ['Member reports', 'reports moderation safety', 'discovery.admin-reports', 'report'],
            ['Deletion requests', 'delete requests', 'admin.deletions', 'deletion'],
            ['Access audit', 'logs activity', 'admin.audit', 'audit'],
            ['Account settings', 'password security sessions', 'admin.settings', 'settings'],
        ];
        if ($admin->can('review-identity-verification')) {
            $pages[] = ['Identity review', 'verification documents', 'identity-verification.queue', 'identity'];
        }
        if (app()->environment(['local', 'testing'])) {
            $pages[] = ['Photo review', 'moderation images', 'admin.photos.index', 'photo'];
        }

        return collect($pages)->filter(fn ($page) => $term === '' || str_contains(mb_strtolower($page[0].' '.$page[1]), mb_strtolower($term)))
            ->slice($offset, $limit + 1)->map(fn ($page) => ['title' => $page[0], 'detail' => '', 'url' => route($page[2]), 'icon' => $page[3]])->values()->all();
    }
}
