<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Notifications\MemberNotifier;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

final class AdminPhotoReviewController extends Controller
{
    private function authorizeReview(): void
    {
        Gate::authorize('access-admin-workspace');
        abort_unless(app()->environment(['local', 'testing']), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeReview();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'photo' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $status = $filters['status'] ?? 'pending';
        $search = trim($filters['search'] ?? '');
        $sort = $filters['sort'] ?? 'newest';
        $counts = DB::table('member_profile_photos')->select('status')->selectRaw('COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $allPhotoCount = (int) $counts->sum();

        $query = MemberProfilePhoto::query()->join('users', 'users.id', '=', 'member_profile_photos.user_id')
            ->select('member_profile_photos.*', 'users.name as member_name');
        if ($status !== 'all') {
            $query->where('member_profile_photos.status', $status);
        }
        if ($search !== '') {
            $matchingIds = collect();
            if (preg_match('/^BHM-[A-F0-9]{24}$/i', $search)) {
                $userIds = (clone $query)->distinct()->pluck('member_profile_photos.user_id');
                $matchingIds = User::query()->whereIn('id', $userIds)->get()->filter(
                    fn (User $member): bool => hash_equals(app(SyntheticProfileSearch::class)->publicId($member), strtoupper($search)),
                )->pluck('id');
            }
            $query->where(function ($builder) use ($search, $matchingIds): void {
                $builder->where('users.name', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $builder->orWhere('users.id', (int) $search);
                }
                if ($matchingIds->isNotEmpty()) {
                    $builder->orWhereIn('member_profile_photos.user_id', $matchingIds);
                }
            });
        }
        $query->orderBy('member_profile_photos.created_at', $sort === 'oldest' ? 'asc' : 'desc');
        $photos = $query->paginate(8)->withQueryString();
        $selected = $photos->getCollection()->firstWhere('id', $filters['photo'] ?? null) ?? $photos->first();
        $memberPhotos = collect();
        $reviewHistory = collect();
        $memberProfileId = null;
        $memberPhotoCount = 0;
        $privateNotes = null;
        $fileInfo = null;
        if ($selected) {
            $member = User::query()->find($selected->user_id);
            $memberProfileId = $member ? app(SyntheticProfileSearch::class)->publicId($member) : null;
            $memberPhotos = MemberProfilePhoto::query()->where('user_id', $selected->user_id)->orderByDesc('is_primary')->orderBy('created_at')->get();
            $memberPhotoCount = $memberPhotos->count();
            $reviewHistory = DB::table('profile_photo_review_events')->leftJoin('users as actors', 'actors.id', '=', 'profile_photo_review_events.actor_id')
                ->where('photo_id', $selected->id)->select('profile_photo_review_events.*', 'actors.name as actor_name')->orderByDesc('created_at')->get()
                ->map(function (object $event): object {
                    if ($event->private_notes) {
                        try {
                            $event->private_notes = Crypt::decryptString($event->private_notes);
                        } catch (Throwable) {
                            $event->private_notes = null;
                        }
                    }

                    return $event;
                });
            if ($selected->review_notes) {
                try {
                    $privateNotes = Crypt::decryptString($selected->review_notes);
                } catch (Throwable) {
                    $privateNotes = null;
                }
            }
            try {
                $bytes = Crypt::decryptString(Storage::disk('local')->get($selected->storage_key));
                $dimensions = @getimagesizefromstring($bytes);
                $fileInfo = ['format' => strtoupper(str_replace('image/', '', $dimensions['mime'] ?? 'image/jpeg')), 'size' => strlen($bytes), 'width' => $dimensions[0] ?? null, 'height' => $dimensions[1] ?? null];
            } catch (Throwable) {
                $fileInfo = null;
            }
        }

        return response()->view('profiles.admin-photos', compact('photos', 'counts', 'allPhotoCount', 'status', 'search', 'sort', 'selected', 'memberPhotos', 'memberProfileId', 'memberPhotoCount', 'reviewHistory', 'privateNotes', 'fileInfo'))->header('Cache-Control', 'private, no-store');
    }

    public function image(Request $request, string $id)
    {
        $this->authorizeReview();
        $photo = MemberProfilePhoto::query()->findOrFail($id);
        try {
            $jpeg = Crypt::decryptString(Storage::disk('local')->get($photo->storage_key));
        } catch (Throwable) {
            abort(404);
        }
        DB::table('profile_photo_review_events')->insert(['photo_id' => $photo->id, 'member_id' => $photo->user_id, 'actor_id' => $request->user()->id, 'action' => 'viewed', 'created_at' => now()]);

        // This route returns an image resource, not an HTML document. A sandbox CSP
        // on the image response can prevent browsers from rendering it in <img>.
        // Authorization, private caching and MIME sniffing protections remain in place.
        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="profile-review.jpg"']);
    }

    public function decide(Request $request, string $id)
    {
        $this->authorizeReview();
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected', 'revoked'])], 'reason' => ['required_if:decision,rejected,revoked', 'nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $id, $data): void {
            $photo = MemberProfilePhoto::query()->findOrFail($id);
            $user = User::query()->whereKey($photo->user_id)->lockForUpdate()->firstOrFail();
            $photo = MemberProfilePhoto::query()->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($photo->status, $data['decision'] === 'revoked' ? ['approved'] : ['pending'], true), 409);
            $photo->forceFill(['status' => $data['decision'], 'review_reason' => $data['reason'] ?? null, 'review_notes' => ! empty($data['notes']) ? Crypt::encryptString($data['notes']) : null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();
            DB::table('profile_photo_review_events')->insert(['photo_id' => $photo->id, 'member_id' => $photo->user_id, 'actor_id' => $request->user()->id, 'action' => $data['decision'], 'private_notes' => ! empty($data['notes']) ? Crypt::encryptString($data['notes']) : null, 'created_at' => now()]);
            app(MemberNotifier::class)->record($user, 'photo_review_'.$data['decision'], 'photo-review:'.$photo->id.':'.$data['decision'].':'.$photo->reviewed_at, (string) $photo->id);
            app(ProfileSearchIndex::class)->refresh($user);
        });

        return to_route('admin.photos.index', ['status' => 'all', 'photo' => $id])->with('toast', 'Photo review saved.');
    }
}
