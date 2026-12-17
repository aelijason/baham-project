<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SyntheticDiscoveryController extends Controller
{
    public function __invoke(Request $request, SyntheticScoring $scoring)
    {
        Gate::authorize('view-synthetic-discovery');
        $input = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'age_min' => ['nullable', 'integer', 'min:18', 'max:150'],
            'age_max' => array_merge(['nullable', 'integer', 'min:18', 'max:150'], $request->filled('age_min') ? ['gte:age_min'] : []),
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $viewer = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-viewer')->where('fixture_group', 'demo-v1')->value('id');
        $ranked = $viewer ? $scoring->ranked($viewer) : collect();
        $blocked = DB::table('synthetic_account_blocks')->where('user_id', $request->user()->id)->pluck('fixture_id')->all();
        $ranked = $ranked->reject(fn (array $fixture): bool => in_array($fixture['id'], $blocked, true));
        $filtered = $ranked->filter(function (array $fixture) use ($input): bool {
            return (empty($input['name']) || mb_stripos($fixture['display_name'], trim($input['name'])) !== false)
                && (empty($input['age_min']) || $fixture['age'] >= (int) $input['age_min'])
                && (empty($input['age_max']) || $fixture['age'] <= (int) $input['age_max']);
        })->values();
        $page = (int) ($input['page'] ?? 1);
        $paginator = new LengthAwarePaginator($filtered->forPage($page, 4)->values(), $filtered->count(), 4, $page,
            ['path' => route('discovery.preview'), 'query' => $request->only(['name', 'age_min', 'age_max'])]);

        return response()->view('discovery.preview', ['results' => $paginator, 'filters' => $input])
            ->header('Cache-Control', 'private, no-store');
    }
}
