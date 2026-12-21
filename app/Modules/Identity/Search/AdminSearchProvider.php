<?php

namespace App\Modules\Identity\Search;

use App\Models\User;

interface AdminSearchProvider
{
    public function key(): string;

    public function label(): string;

    public function allowed(User $admin): bool;

    /** Return up to $limit + 1 authorized lightweight results, beginning at $offset. */
    public function search(string $term, int $limit, int $offset = 0): array;
}
