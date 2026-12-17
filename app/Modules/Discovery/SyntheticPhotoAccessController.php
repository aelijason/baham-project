<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class SyntheticPhotoAccessController extends Controller
{
    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $request->validate(['confirm' => ['accepted']]);
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $requester, User $owner): void {
                abort_unless(app(SyntheticPhotoAccess::class)->requestPermitted($requester, $owner), 403);
                $inserted = DB::table('member_photo_access_requests')->insertOrIgnore(['requester_id' => $requester->id, 'owner_id' => $owner->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                abort_unless($inserted === 1, 409, __('search_profiles.photo_request_conflict'));
                $id = DB::table('member_photo_access_requests')->where('requester_id', $requester->id)->where('owner_id', $owner->id)->value('id');
                app(SyntheticInteractionNotifications::class)->record($owner, $requester, 'photo_requested', (int) $id);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.search.profile', ['profileId' => $profileId]);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return response()->view('discovery.photo-conflict', [], 409)->header('Cache-Control', 'private, no-store');
        }

        return to_route('discovery.photo-requests')->with('toast', __('search_profiles.photo_request_sent'));
    }

    public function index(Request $request)
    {
        $viewer = $request->user();
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
        $rows = DB::table('member_photo_access_requests')->where(fn ($q) => $q->where('requester_id', $viewer->id)->orWhere('owner_id', $viewer->id))->orderByDesc('id')->paginate(20);
        $rows->setCollection($rows->getCollection()->map(function ($row) use ($viewer): array {
            $outgoing = (int) $row->requester_id === (int) $viewer->id;
            $other = User::query()->find($outgoing ? $row->owner_id : $row->requester_id);
            $accessible = $other && app(SyntheticSearchAccess::class)->candidateAllowed($viewer, $other);
            $projection = $accessible ? DB::table('profile_search_index')->where('user_id', $other->id)->first() : null;
            $accessible = $projection && app(ProfileSearchIndex::class)->isCurrent($other, $projection);

            return ['id' => $row->id, 'outgoing' => $outgoing, 'status' => $row->status, 'profile_id' => $accessible ? app(SyntheticProfileSearch::class)->publicId($other) : null];
        }));

        return response()->view('discovery.photo-requests', ['requests' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'decline', 'revoke'])]]);
        try {
            DB::transaction(function () use ($request, $id, $data): void {
                $initial = DB::table('member_photo_access_requests')->where('id', $id)->where('owner_id', $request->user()->id)->first();
                abort_unless($initial, 404);
                $accounts = User::query()->whereIn('id', [$initial->requester_id, $initial->owner_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $owner = $accounts->get($request->user()->id);
                $requester = $accounts->get($initial->requester_id);
                abort_unless($owner && app(SyntheticSearchAccess::class)->viewerAllowed($owner), 403);
                $row = DB::table('member_photo_access_requests')->where('id', $id)->where('owner_id', $owner->id)->lockForUpdate()->first();
                abort_unless($row && $row->status === ($data['action'] === 'revoke' ? 'approved' : 'pending'), 409, __('search_profiles.photo_request_conflict'));
                if ($data['action'] === 'approve') {
                    abort_unless($requester && app(SyntheticPhotoAccess::class)->requestPermitted($requester, $owner), 404);
                    $requesterIndex = DB::table('profile_search_index')->where('user_id', $requester->id)->first();
                    $ownerIndex = DB::table('profile_search_index')->where('user_id', $owner->id)->first();
                    abort_unless($requesterIndex && $ownerIndex && app(ProfileSearchIndex::class)->isCurrent($requester, $requesterIndex) && app(ProfileSearchIndex::class)->isCurrent($owner, $ownerIndex), 404);
                }
                DB::table('member_photo_access_requests')->where('id', $id)->where('owner_id', $owner->id)->update(['status' => match ($data['action']) {
                    'approve' => 'approved', 'decline' => 'declined', default => 'revoked'
                }, 'updated_at' => now()]);
                if ($requester && in_array($data['action'], ['approve', 'decline'], true)) {
                    app(SyntheticInteractionNotifications::class)->record($requester, $owner, $data['action'] === 'approve' ? 'photo_approved' : 'photo_declined', $id);
                }
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.photo-requests');
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return response()->view('discovery.photo-conflict', [], 409)->header('Cache-Control', 'private, no-store');
        }

        return to_route('discovery.photo-requests')->with('toast', __('search_profiles.photo_request_updated'));
    }

    public function gallery(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $photos = [];
        $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $viewer, User $owner) use (&$photos): void {
            abort_unless(app(SyntheticPhotoAccess::class)->granted($viewer, $owner), 404);
            $photos = MemberProfilePhoto::query()->where('user_id', $owner->id)->where('status', 'approved')->orderByDesc('is_primary')->pluck('id')->all();
        });

        return response()->view('discovery.photo-gallery', ['profileId' => $profileId, 'photos' => $photos])->header('Cache-Control', 'private, no-store');
    }

    public function image(Request $request, string $profileId, string $photo, SyntheticCandidateResolver $resolver)
    {
        $jpeg = null;
        $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $viewer, User $owner) use ($photo, &$jpeg): void {
            abort_unless(app(SyntheticPhotoAccess::class)->granted($viewer, $owner), 404);
            $record = MemberProfilePhoto::query()->where('user_id', $owner->id)->where('status', 'approved')->findOrFail($photo);
            try {
                $jpeg = Crypt::decryptString(Storage::disk('local')->get($record->storage_key));
            } catch (\Throwable) {
                abort(404);
            }
        });

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Content-Disposition' => 'inline; filename="profile-photo.jpg"']);
    }
}
