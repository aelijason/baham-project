<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Verification\ReviewBadge;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Interest requests do not grant photo or contact access. */
final class SyntheticInterestController extends Controller
{
    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $request->validate(['confirm' => ['accepted']]);
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $sender, User $recipient): void {
                abort_unless(app(ProfileDiscoveryEligibility::class)->eligible($sender), 403);
                $details = MemberProfileDetails::query()->where('user_id', $recipient->id)->first();
                $permission = data_get($details?->data, 'privacy.interests_from');
                $review = DB::table('identity_verifications')->where('user_id', $sender->id)->first();
                abort_unless($permission === 'eligible' || ($permission === 'verified' && ReviewBadge::key($review, $sender->identity_verified_at)), 403);
                $inserted = DB::table('member_interest_requests')->insertOrIgnore(['sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                abort_unless($inserted === 1, 409);
                $id = DB::table('member_interest_requests')->where('sender_id', $sender->id)->where('recipient_id', $recipient->id)->value('id');
                app(SyntheticInteractionNotifications::class)->record($recipient, $sender, 'interest_received', (int) $id);
            });
        } catch (QueryException $exception) {
            Log::warning('Interest request could not be saved.', ['exception' => get_class($exception)]);

            return to_route('discovery.search.profile', $profileId)->withErrors(['interest' => __('search_profiles.interaction_retry')]);
        }

        return to_route('discovery.interests')->with('toast', __('search_profiles.interest_sent'));
    }

    public function index(Request $request)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        $viewer = $request->user();
        $rows = DB::table('member_interest_requests')->where(fn ($q) => $q->where('sender_id', $viewer->id)->orWhere('recipient_id', $viewer->id))->orderByDesc('id')->paginate(20);
        $rows->setCollection($rows->getCollection()->map(function ($row) use ($viewer): array {
            $outgoing = (int) $row->sender_id === (int) $viewer->id;
            $other = User::query()->find($outgoing ? $row->recipient_id : $row->sender_id);
            $accessible = $other && app(SyntheticSearchAccess::class)->candidateAllowed($viewer, $other);
            $projection = $accessible ? DB::table('profile_search_index')->where('user_id', $other->id)->first() : null;
            $accessible = $projection && app(ProfileSearchIndex::class)->isCurrent($other, $projection);

            return ['id' => $row->id, 'outgoing' => $outgoing, 'status' => $row->status, 'profile_id' => $accessible ? app(SyntheticProfileSearch::class)->publicId($other) : null];
        }));

        return response()->view('discovery.interests', ['requests' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'withdraw'])]]);
        try {
            DB::transaction(function () use ($request, $id, $data): void {
                $initial = DB::table('member_interest_requests')->where('id', $id)
                    ->where($data['action'] === 'withdraw' ? 'sender_id' : 'recipient_id', $request->user()->id)->first();
                abort_unless($initial, 404);
                $accounts = User::query()->whereIn('id', [$initial->sender_id, $initial->recipient_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $viewer = $accounts->get($request->user()->id);
                abort_unless($viewer && app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
                $row = DB::table('member_interest_requests')->where('id', $id)->lockForUpdate()->first();
                abort_unless($row && $row->status === 'pending', 409);
                if ($data['action'] !== 'withdraw') {
                    $sender = $accounts->get($row->sender_id);
                    abort_unless($sender && app(SyntheticSearchAccess::class)->candidateAllowed($viewer, $sender), 404);
                    $projection = DB::table('profile_search_index')->where('user_id', $sender->id)->first();
                    abort_unless($projection && app(ProfileSearchIndex::class)->isCurrent($sender, $projection), 404);
                }
                DB::table('member_interest_requests')->where('id', $id)->update(['status' => match ($data['action']) {
                    'accept' => 'accepted', 'decline' => 'declined', default => 'withdrawn'
                }, 'updated_at' => now()]);
                if ($data['action'] === 'accept' && $sender) {
                    app(SyntheticInteractionNotifications::class)->record($sender, $viewer, 'interest_accepted', $id);
                }
            });
        } catch (QueryException $exception) {
            Log::warning('Interest request could not be updated.', ['exception' => get_class($exception)]);

            return to_route('discovery.interests')->withErrors(['interest' => __('search_profiles.interaction_retry')]);
        }

        return to_route('discovery.interests')->with('toast', __('search_profiles.interest_updated'));
    }
}
