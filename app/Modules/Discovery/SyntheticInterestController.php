<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Verification\ReviewBadge;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Interest requests do not grant photo or contact access. */
final class SyntheticInterestController extends Controller
{
    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $request->validate(['confirm' => ['accepted']]);
        $returnRoute = match ($request->query('from')) {
            'recommendations' => 'member.recommended-matches',
            'saved-profiles' => 'discovery.saved-profiles',
            default => null,
        };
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

            if ($returnRoute) {
                return to_route($returnRoute)->withErrors(['interest' => __('search_profiles.interaction_retry')]);
            }

            return to_route('discovery.search.profile', $profileId)->withErrors(['interest' => __('search_profiles.interaction_retry')]);
        }

        return to_route($returnRoute ?? 'discovery.interests')->with('toast', __('search_profiles.interest_sent'));
    }

    public function index(Request $request, SyntheticSearchAccess $access, ProfileSearchIndex $index, SyntheticProfileSearch $search)
    {
        $viewer = $request->user();
        abort_unless($access->viewerAllowed($viewer), 403);
        $filters = $this->listFilters($request);
        if (! $request->routeIs('discovery.interests')) {
            return to_route('discovery.interests', $filters)->header('Cache-Control', 'private, no-store');
        }

        $direction = $filters['direction'] ?? 'all';
        $status = $filters['status'] ?? 'all';
        $viewData = compact('filters', 'direction', 'status');
        try {
            $query = DB::table('member_interest_requests');
            match ($direction) {
                'received' => $query->where('recipient_id', $viewer->id),
                'sent' => $query->where('sender_id', $viewer->id),
                default => $query->where(fn ($pair) => $pair->where('sender_id', $viewer->id)->orWhere('recipient_id', $viewer->id)),
            };
            if ($status !== 'all') {
                $query->where('status', $status);
            }
            $rows = $query->orderByDesc('id')->paginate(20, ['*'], 'page', (int) ($filters['page'] ?? 1));
            if ($rows->currentPage() > $rows->lastPage()) {
                return to_route('discovery.interests', array_replace($filters, ['page' => $rows->lastPage()]))
                    ->header('Cache-Control', 'private, no-store');
            }
            $rows->appends($filters);
            $rows->through(function ($row) use ($viewer, $access, $index, $search): array {
                $outgoing = (int) $row->sender_id === (int) $viewer->id;
                $other = User::query()->find($outgoing ? $row->recipient_id : $row->sender_id);
                $item = ['id' => $row->id, 'outgoing' => $outgoing, 'status' => $row->status,
                    'created_at' => $row->created_at, 'profile_id' => null, 'name' => null];
                if (! $other || ! $access->candidateAllowed($viewer, $other)) {
                    return $item;
                }
                $projection = DB::table('profile_search_index')->where('user_id', $other->id)->first();
                $profile = Profile::query()->where('user_id', $other->id)->first();
                $details = MemberProfileDetails::query()->where('user_id', $other->id)->first();
                if ($projection && $profile && $index->matchesSources($other, $projection, $profile, $details)) {
                    $item['profile_id'] = $search->publicId($other);
                    $item['name'] = $search->displayName($other, $profile, $details);
                }

                return $item;
            });
        } catch (QueryException $exception) {
            Log::warning('Interest requests could not be loaded.', ['exception' => get_class($exception)]);

            return response()->view('discovery.interests', $viewData + ['requests' => null], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('discovery.interests', $viewData + ['requests' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'withdraw'])]]);
        $filters = $this->listFilters($request);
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

            return to_route('discovery.interests', $filters)->withErrors(['interest' => __('search_profiles.interaction_retry')]);
        }

        return to_route('discovery.interests', $filters)->with('toast', __('search_profiles.interest_updated'));
    }

    private function listFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'direction' => ['sometimes', 'required', Rule::in(['all', 'received', 'sent'])],
            'status' => ['sometimes', 'required', Rule::in(['all', 'pending', 'accepted', 'declined', 'withdrawn'])],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ])->validate();
    }
}
