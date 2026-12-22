<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SyntheticSavedProfileController extends Controller
{
    public function index(Request $request, SyntheticProfileSearch $search)
    {
        $owner = $request->user();
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($owner), 403);
        $filters = $this->listFilters($request);
        $layout = $filters['view'] ?? 'grid';
        $sort = $filters['sort'] ?? 'latest';
        $viewData = compact('layout', 'sort', 'filters');

        try {
            $direction = $sort === 'oldest' ? 'asc' : 'desc';
            $bookmarks = DB::table('member_saved_profiles')->where('user_id', $owner->id)
                ->orderBy('created_at', $direction)->orderBy('id', $direction)
                ->paginate(20, ['id', 'target_id', 'created_at'], 'page', (int) ($filters['page'] ?? 1));
            if ($bookmarks->currentPage() > $bookmarks->lastPage()) {
                return to_route('discovery.saved-profiles', array_replace($filters, ['page' => $bookmarks->lastPage()]))
                    ->header('Cache-Control', 'private, no-store');
            }

            $cards = $search->savedCards($owner, $bookmarks->getCollection()->pluck('target_id')->all());
            $bookmarks->through(fn ($bookmark): array => [
                'id' => $bookmark->id,
                'saved_at' => $bookmark->created_at,
                'profile' => $cards->get($bookmark->target_id),
            ])->appends($filters);
        } catch (QueryException $exception) {
            Log::warning('Saved profiles could not be loaded.', ['exception' => get_class($exception)]);

            return response()->view('discovery.saved-profiles', $viewData + ['bookmarks' => null], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('discovery.saved-profiles', $viewData + ['bookmarks' => $bookmarks])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $returnRoute = match ($request->query('from')) {
            'recommendations' => 'member.recommended-matches',
            'saved-profiles' => 'discovery.saved-profiles',
            default => null,
        };
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $owner, User $target): void {
                DB::table('member_saved_profiles')->insertOrIgnore(['user_id' => $owner->id, 'target_id' => $target->id, 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (QueryException $exception) {
            if ($returnRoute) {
                return DiscoveryWriteFailure::retry($exception, $returnRoute);
            }

            return DiscoveryWriteFailure::retry($exception, 'discovery.search.profile', ['profileId' => $profileId]);
        }

        if ($returnRoute) {
            return to_route($returnRoute)->with('toast', __('search_profiles.profile_saved'));
        }

        return to_route('discovery.search.profile', ['profileId' => $profileId])->with('toast', __('search_profiles.profile_saved'));
    }

    public function destroy(Request $request, string $profileId, SyntheticProfileSearch $search)
    {
        $returnRoute = match ($request->query('from')) {
            'recommendations' => 'member.recommended-matches',
            'saved-profiles' => 'discovery.saved-profiles',
            default => 'discovery.search',
        };

        return $this->removeBookmark($request, $returnRoute, [], function (User $owner) use ($profileId, $search): void {
            $targets = User::query()->join('member_saved_profiles', 'member_saved_profiles.target_id', '=', 'users.id')
                ->where('member_saved_profiles.user_id', $owner->id)
                ->get(['users.id']);
            $target = $targets->first(fn (User $member) => hash_equals($search->publicId($member), $profileId));
            abort_unless($target, 404);
            DB::table('member_saved_profiles')->where('user_id', $owner->id)->where('target_id', $target->id)->delete();
        });
    }

    public function destroyBookmark(Request $request, int $bookmark)
    {
        return $this->removeBookmark($request, 'discovery.saved-profiles', $this->listFilters($request), function (User $owner) use ($bookmark): void {
            $deleted = DB::table('member_saved_profiles')->where('user_id', $owner->id)->where('id', $bookmark)->delete();
            abort_unless($deleted === 1, 404);
        });
    }

    private function removeBookmark(Request $request, string $returnRoute, array $filters, Closure $remove)
    {
        $access = app(SyntheticSearchAccess::class);
        abort_unless($access->viewerAllowed($request->user()), 403);
        try {
            DB::transaction(function () use ($request, $access, $remove): void {
                $owner = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless($access->viewerAllowed($owner), 403);
                $remove($owner);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, $returnRoute, $filters);
        }

        return to_route($returnRoute, $filters)->with('toast', __('search_profiles.profile_unsaved'));
    }

    private function listFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'view' => ['sometimes', 'required', Rule::in(['grid', 'list'])],
            'sort' => ['sometimes', 'required', Rule::in(['latest', 'oldest'])],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
        ])->validate();
    }
}
