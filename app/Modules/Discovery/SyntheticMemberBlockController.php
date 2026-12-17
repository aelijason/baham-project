<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Blocking relationships are checked again under account locks. */
final class SyntheticMemberBlockController extends Controller
{
    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $request->validate(['confirm' => ['accepted']]);
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $viewer, User $candidate): void {
                app(MemberBlocks::class)->block($viewer, $candidate);
                DB::table('member_photo_access_requests')->where(function ($query) use ($viewer, $candidate): void {
                    $query->where(function ($pair) use ($viewer, $candidate): void {
                        $pair->where('requester_id', $viewer->id)->where('owner_id', $candidate->id);
                    })->orWhere(function ($pair) use ($viewer, $candidate): void {
                        $pair->where('requester_id', $candidate->id)->where('owner_id', $viewer->id);
                    });
                })->whereIn('status', ['pending', 'approved'])->update(['status' => 'revoked', 'updated_at' => now()]);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search.profile', ['profileId' => $profileId]);
        }

        return to_route('discovery.search')->with('toast', __('search_profiles.blocked'));
    }

    public function destroy(Request $request, int $id)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        try {
            DB::transaction(function () use ($request, $id): void {
                $viewer = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
                $block = DB::table('member_blocks')->where('id', $id)->where('blocker_id', $viewer->id)->lockForUpdate()->first();
                abort_unless($block, 404);
                DB::table('member_blocks')->where('id', $block->id)->where('blocker_id', $viewer->id)->delete();
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'settings.edit', ['section' => 'blocked']);
        }

        return to_route('settings.edit', ['section' => 'blocked'])->with('toast', __('search_profiles.unblocked'));
    }
}
