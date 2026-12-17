<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Saved searches are available only to their authenticated owner. */
final class SyntheticSavedSearchController extends Controller
{
    private function authorizeViewer(Request $request): void
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeViewer($request);

        return response()->view('discovery.saved-searches', ['searches' => MemberSavedSearch::query()->where('user_id', $request->user()->id)->orderByDesc('updated_at')->paginate(20)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, SyntheticProfileSearch $search)
    {
        $this->authorizeViewer($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'filters' => ['nullable', 'array']]);
        $filters = $search->validatedFilters($data['filters'] ?? []);
        unset($filters['page']);
        try {
            DB::transaction(function () use ($request, $data, $filters): void {
                $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($user), 403);
                $record = new MemberSavedSearch;
                $record->forceFill(['user_id' => $user->id, 'name' => trim($data['name']), 'filters' => $filters])->save();
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search', $filters)->withInput($request->only(['name', 'filters']));
        }

        return to_route('discovery.saved-searches')->with('toast', __('search_profiles.saved'));
    }

    public function update(Request $request, int $id, SyntheticProfileSearch $search)
    {
        $this->authorizeViewer($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'filters' => ['nullable', 'array']]);
        $retryFilters = array_key_exists('filters', $data) ? $search->validatedFilters($data['filters'] ?? []) : null;
        if ($retryFilters !== null) {
            unset($retryFilters['page']);
        }
        try {
            DB::transaction(function () use ($request, $id, $retryFilters, $data): void {
                $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($user), 403);
                $record = MemberSavedSearch::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
                $filters = $retryFilters ?? $record->filters;
                unset($filters['page']);
                $record->forceFill(['name' => trim($data['name']), 'filters' => $filters])->save();
            });
        } catch (QueryException $exception) {
            if ($retryFilters !== null) {
                return DiscoveryWriteFailure::retry($exception, 'discovery.search', $retryFilters + ['edit_saved' => $id])->withInput($request->only(['name', 'filters']));
            }

            return DiscoveryWriteFailure::retry($exception, 'discovery.saved-searches')->withInput($request->only(['name', 'filters']) + ['_saved_id' => $id]);
        }

        return to_route('discovery.saved-searches')->with('toast', __('search_profiles.saved'));
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeViewer($request);
        try {
            DB::transaction(function () use ($request, $id): void {
                $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($user), 403);
                MemberSavedSearch::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id)->delete();
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.saved-searches');
        }

        return to_route('discovery.saved-searches')->with('toast', __('search_profiles.deleted'));
    }
}
