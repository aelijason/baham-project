<?php

namespace App\Modules\Identity\Search;

use App\Models\User;

final class AdminGlobalSearch
{
    /** @return list<AdminSearchProvider> */
    public function providers(User $admin): array
    {
        return array_values(array_filter([
            app(AdminMemberSearchProvider::class), app(AdminIdentitySearchProvider::class), app(AdminPhotoSearchProvider::class), app(AdminReportSearchProvider::class), app(AdminPageSearchProvider::class),
        ], fn (AdminSearchProvider $provider) => $provider->allowed($admin)));
    }

    public function results(User $admin, string $term): array
    {
        $groups = [];
        $remaining = 20;
        $providers = $this->providers($admin);
        foreach ($providers as $index => $provider) {
            if ($term === '' && $provider->key() !== 'pages') {
                continue;
            }
            $limit = min(5, max(0, $remaining - (count($providers) - $index - 1)));
            if ($limit === 0) {
                break;
            }
            $items = $provider->search($term, $limit);
            if ($items === []) {
                continue;
            }
            $groups[] = ['key' => $provider->key(), 'label' => $provider->label(), 'items' => array_slice($items, 0, $limit), 'more' => $provider->key() !== 'pages' && count($items) > $limit];
            $remaining -= min(count($items), $limit);
        }

        return $groups;
    }
}
