<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class ProfileVisitorsController extends Controller
{
    public function index(Request $request, SyntheticSearchAccess $access)
    {
        abort_unless($access->viewerAllowed($request->user()), 403);
        $enabled = ProfileVisitReceipt::enabled();
        $counts = null;
        $status = 200;

        if ($enabled) {
            try {
                $counts = DB::table('member_profile_visits')->where('profile_owner_id', $request->user()->id)
                    ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN visited_at >= ? THEN 1 END) AS recent', [now()->subDays(7)])
                    ->first();
            } catch (QueryException $exception) {
                Log::warning('Profile visitor totals could not be loaded.', ['exception' => get_class($exception)]);
                $status = 503;
            }
        }

        return response()->view('discovery.profile-visitors', compact('enabled', 'counts'), $status)
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver, ProfileVisitReceipt $receipt)
    {
        abort_unless(ProfileVisitReceipt::enabled(), 404);
        $data = $request->validate(['visit_receipt' => ['required', 'string', 'max:1024'], 'confirm' => ['accepted']]);
        $id = $receipt->read($data['visit_receipt'], $request->user(), $profileId);
        if ($id === null) {
            throw ValidationException::withMessages(['visit' => __('profile_visitors.expired')]);
        }

        $parameters = ['profileId' => $profileId];
        $origin = $request->query('from');
        if (in_array($origin, ['recommendations', 'interests', 'saved-profiles'], true)) {
            $parameters['from'] = $origin;
        }

        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $viewer, User $owner) use ($id): void {
                DB::table('member_profile_visits')->insertOrIgnore([
                    'id' => $id,
                    'profile_owner_id' => $owner->id,
                    'visited_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search.profile', $parameters);
        }

        return to_route('discovery.search.profile', $parameters)->with('toast', __('profile_visitors.counted'));
    }
}
