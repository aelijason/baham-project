<?php

namespace App\Modules\Identity\Search;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AdminReportSearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'reports';
    }

    public function label(): string
    {
        return 'Member reports';
    }

    public function allowed(User $admin): bool
    {
        return $admin->can('access-admin-workspace');
    }

    public function search(string $term, int $limit, int $offset = 0): array
    {
        $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
        $query = DB::table('synthetic_member_reports')->where(function ($query) use ($term, $search): void {
            $query->whereRaw("LOWER(reason) LIKE ? ESCAPE '!'", [$search]);
            if (ctype_digit($term)) {
                $query->orWhere('id', (int) $term);
            }
        });
        if (ctype_digit($term)) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $term]);
        }

        return $query->orderByDesc('id')->offset($offset)->limit($limit + 1)->get(['id', 'reason'])->map(fn ($row) => [
            'title' => 'Report #'.$row->id, 'detail' => str_replace('_', ' ', $row->reason), 'url' => route('discovery.admin-reports.show', $row->id), 'icon' => 'report',
        ])->all();
    }
}
