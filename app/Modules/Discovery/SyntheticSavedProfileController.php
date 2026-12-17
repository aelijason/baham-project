<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SyntheticSavedProfileController extends Controller
{
    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $owner, User $target): void {
                DB::table('member_saved_profiles')->insertOrIgnore(['user_id' => $owner->id, 'target_id' => $target->id, 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search.profile', ['profileId' => $profileId]);
        }

        return to_route('discovery.search.profile', ['profileId' => $profileId])->with('toast', __('search_profiles.profile_saved'));
    }

    public function destroy(Request $request, string $profileId, SyntheticProfileSearch $search)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        try {
            DB::transaction(function () use ($request, $profileId, $search): void {
                $owner = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($owner), 403);
                $targets = User::query()->join('member_saved_profiles', 'member_saved_profiles.target_id', '=', 'users.id')
                    ->where('member_saved_profiles.user_id', $owner->id)
                    ->get(['users.id']);
                $target = $targets->first(fn (User $member) => hash_equals($search->publicId($member), $profileId));
                abort_unless($target, 404);
                DB::table('member_saved_profiles')->where('user_id', $owner->id)->where('target_id', $target->id)->delete();
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search');
        }

        return to_route('discovery.search')->with('toast', __('search_profiles.profile_unsaved'));
    }
}
