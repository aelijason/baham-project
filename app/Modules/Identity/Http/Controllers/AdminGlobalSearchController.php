<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Search\AdminGlobalSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AdminGlobalSearchController extends Controller
{
    public function preview(Request $request, AdminGlobalSearch $search)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['q' => ['nullable', 'string', 'min:2', 'max:100']]);
        $term = trim($data['q'] ?? '');
        if ($term !== '') {
            DB::table('admin_access_events')->insert(['actor_id' => $request->user()->id, 'action' => 'global_search', 'occurred_at' => now()]);
        }

        return response()->json(['groups' => $search->results($request->user(), $term)])->header('Cache-Control', 'private, no-store');
    }

    public function results(Request $request, AdminGlobalSearch $search)
    {
        Gate::authorize('access-admin-workspace');
        $providers = collect($search->providers($request->user()))->reject(fn ($provider) => $provider->key() === 'pages')->keyBy(fn ($provider) => $provider->key());
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100'], 'category' => ['required', Rule::in($providers->keys()->all())], 'page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $term = trim($data['q'] ?? '');
        $page = (int) ($data['page'] ?? 1);
        $provider = $providers[$data['category']];
        DB::table('admin_access_events')->insert(['actor_id' => $request->user()->id, 'action' => 'global_search', 'occurred_at' => now()]);
        $items = $provider->search($term, 20, ($page - 1) * 20);
        $more = count($items) > 20;
        $items = array_slice($items, 0, 20);

        return response()->view('identity.admin.search-results', compact('provider', 'term', 'page', 'items', 'more'))->header('Cache-Control', 'private, no-store');
    }
}
