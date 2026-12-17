<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Rechecks both synthetic accounts and the projection under account locks. */
final class SyntheticCandidateResolver
{
    public function withAccessibleCandidate(User $actor, string $profileId, callable $action): void
    {
        $search = app(SyntheticProfileSearch::class);
        abort_unless($search->search($actor, ['profile_id' => $profileId])->isNotEmpty(), 404);
        $targetId = null;
        foreach (User::query()->join('profile_search_index', 'profile_search_index.user_id', '=', 'users.id')->select('users.*')->cursor() as $candidate) {
            if (hash_equals($search->publicId($candidate), $profileId)) {
                $targetId = $candidate->id;
                break;
            }
        }
        abort_unless($targetId, 404);
        DB::transaction(function () use ($actor, $targetId, $action): void {
            $accounts = User::query()->whereIn('id', [$actor->id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $viewer = $accounts->get($actor->id);
            $candidate = $accounts->get($targetId);
            abort_unless($viewer && $candidate && app(SyntheticSearchAccess::class)->candidateAllowed($viewer, $candidate), 404);
            $row = DB::table('profile_search_index')->where('user_id', $candidate->id)->first();
            abort_unless($row && app(ProfileSearchIndex::class)->isCurrent($candidate, $row), 404);
            $action($viewer, $candidate);
        });
    }
}
