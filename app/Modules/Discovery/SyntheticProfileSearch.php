<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileFields;
use App\Modules\Verification\ReviewBadge;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Every indexed row is reauthorized against current source records. */
final class SyntheticProfileSearch
{
    private const MAX_AUTHORIZED = 200;

    public function publicId(User $member): string
    {
        $key = (string) config('app.key');
        if (strlen($key) < 32) {
            throw new \LogicException('A strong application key is required for synthetic profile identifiers.');
        }

        return 'BHM-'.strtoupper(substr(hash_hmac('sha256', (string) $member->id, $key), 0, 24));
    }

    public function search(User $viewer, array $input): LengthAwarePaginator
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
        $data = $this->validatedFilters($input);
        app(ProfileSearchIndex::class)->refreshStale();

        return $this->searchValidated($viewer, $data);
    }

    /** Authorize the targets on one bookmark page using the same projection as Search Profiles. */
    public function savedCards(User $viewer, array $targetIds): Collection
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
        if ($targetIds === []) {
            return collect();
        }

        app(ProfileSearchIndex::class)->refreshStale($targetIds);

        return $this->searchValidated($viewer, ['per_page' => count($targetIds)], $targetIds)->getCollection();
    }

    public function validatedFilters(array $input): array
    {
        $fields = ProfileFields::fields('basic');
        $career = ProfileFields::fields('career');
        $culture = ProfileFields::fields('culture');
        $rules = [
            'profile_id' => ['nullable', 'string', 'regex:/^BHM-[A-F0-9]{24}$/i'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'age_min' => ['nullable', 'integer', 'min:18', 'max:80'],
            'age_max' => array_merge(['nullable', 'integer', 'min:18', 'max:80'], filled($input['age_min'] ?? null) ? ['gte:age_min'] : []),
            'height_min' => ['nullable', 'integer', 'min:48', 'max:84'],
            'height_max' => array_merge(['nullable', 'integer', 'min:48', 'max:84'], filled($input['height_min'] ?? null) ? ['gte:height_min'] : []),
            'marital_status' => ['nullable', Rule::in(array_keys($fields['marital_status']['options']))],
            'country' => ['nullable', Rule::in(array_keys(ProfileFields::countries()))],
            'residence_country' => ['nullable', Rule::in(array_keys(ProfileFields::countries()))],
            'city' => ['nullable', 'string', 'max:120'],
            'education' => ['nullable', Rule::in(array_keys($career['education']['options']))],
            'profession' => ['nullable', Rule::in(array_keys($career['occupation']['options']))],
            'employment_status' => ['nullable', Rule::in(array_keys(ProfileFields::employmentStatuses()))],
            'religion' => ['nullable', Rule::in(array_keys($culture['religion']['options']))],
            'sect' => ['nullable', Rule::in(array_keys($culture['sect']['options']))],
            'review_status' => ['nullable', Rule::in(['reviewed', 'id', 'photo'])],
            'children_status' => ['nullable', Rule::in(['yes', 'no', 'exclude_yes'])],
            'accept_children' => ['nullable', Rule::in(['yes', 'no'])],
            'accept_overseas' => ['nullable', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', Rule::in(['newest', 'age_asc', 'age_desc'])],
            'view' => ['nullable', Rule::in(['grid', 'list'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 30, 40])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
        foreach (['country' => ProfileFields::countries(), 'marital_status' => $fields['marital_status']['options'], 'education' => $career['education']['options'], 'profession' => $career['occupation']['options'], 'employment_status' => ProfileFields::employmentStatuses(), 'religion' => $culture['religion']['options'], 'sect' => $culture['sect']['options']] as $field => $options) {
            $rules[$field.'_values'] = ['nullable', 'array', 'max:20'];
            $rules[$field.'_values.*'] = ['required', 'string', 'distinct', Rule::in(array_keys($options))];
        }
        $rules['ethnicity_values'] = ['nullable', 'array', 'max:20'];
        $rules['ethnicity_values.*'] = ['required', 'string', 'distinct', Rule::in(array_keys($culture['ethnicity']['options']))];
        $data = Validator::make($input, $rules)->validate();
        if ((filled($data['sect'] ?? null) || ! empty($data['sect_values'])) && ($data['religion'] ?? null) !== 'Islam' && ! in_array('Islam', $data['religion_values'] ?? [], true)) {
            throw ValidationException::withMessages(['sect' => __('search_profiles.sect_requires_islam')]);
        }

        return $data;
    }

    private function searchValidated(User $viewer, array $data, ?array $targetIds = null): LengthAwarePaginator
    {
        return DB::transaction(function () use ($viewer, $data, $targetIds): LengthAwarePaginator {
            $viewer = User::query()->whereKey($viewer->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);
            $source = DB::table('profile_search_index as i')->join('users as u', 'u.id', '=', 'i.user_id')
                ->where('i.age_as_of', CarbonImmutable::today('Asia/Karachi')->toDateString())
                ->select('i.*');
            if ($targetIds !== null) {
                $source->whereIn('i.user_id', $targetIds)
                    ->whereIn('i.user_id', DB::table('member_saved_profiles')->where('user_id', $viewer->id)->select('target_id'));
            }
            foreach (['gender', 'marital_status', 'country', 'city', 'education', 'profession', 'employment_status', 'religion', 'sect'] as $field) {
                $choices = $data[$field.'_values'] ?? [];
                if (filled($data[$field] ?? null)) {
                    $choices[] = $data[$field];
                }
                if ($choices) {
                    $source->whereIn('i.'.$field, array_unique($choices));
                }
            }
            foreach (['age_min' => ['age', '>='], 'age_max' => ['age', '<='], 'height_min' => ['height', '>='], 'height_max' => ['height', '<=']] as $filter => [$field, $operator]) {
                if (isset($data[$filter])) {
                    $source->where('i.'.$field, $operator, $data[$filter]);
                }
            }
            if (filled($data['residence_country'] ?? null)) {
                $source->where('i.country', $data['residence_country']);
            }
            if (! empty($data['ethnicity_values'])) {
                $source->where(function ($query) use ($data): void {
                    foreach ($data['ethnicity_values'] as $ethnicity) {
                        $query->orWhereJsonContains('i.ethnicity', $ethnicity);
                    }
                });
            }
            $allowed = [];
            $cards = [];
            $index = app(ProfileSearchIndex::class);
            $eligibility = app(ProfileDiscoveryEligibility::class);
            $senderEligible = $eligibility->eligible($viewer);
            $senderReview = DB::table('identity_verifications')->where('user_id', $viewer->id)->first();
            $senderReviewed = ReviewBadge::key($senderReview, $viewer->identity_verified_at) !== null;
            $source->orderBy('i.user_id')->chunk(100, function ($rows) use ($viewer, $data, $index, $eligibility, $senderEligible, $senderReviewed, &$allowed, &$cards): void {
                $ids = $rows->pluck('user_id')->all();
                $members = User::query()->whereIn('id', $ids)->get()->keyBy('id');
                $profiles = Profile::query()->whereIn('user_id', $ids)->get()->keyBy('user_id');
                $details = MemberProfileDetails::query()->whereIn('user_id', $ids)->get()->keyBy('user_id');
                $approvedPhotos = MemberProfilePhoto::query()->whereIn('user_id', $ids)->where('status', 'approved')->orderByDesc('is_primary')->orderBy('created_at')->get(['id', 'user_id']);
                $photos = $approvedPhotos->pluck('user_id')->flip();
                $primaryPhotoIds = $approvedPhotos->groupBy('user_id')->map(fn ($memberPhotos) => $memberPhotos->first()->id);
                $consents = DB::table('profile_publication_consents')->whereIn('user_id', $ids)->whereNotNull('consented_at')->whereNull('withdrawn_at')->pluck('user_id')->flip();
                $verifications = DB::table('identity_verifications')->whereIn('user_id', $ids)->get(['user_id', 'status', 'method', 'reviewed_at'])->keyBy('user_id');
                $saved = DB::table('member_saved_profiles')->where('user_id', $viewer->id)->whereIn('target_id', $ids)->pluck('target_id')->flip();
                $interests = DB::table('member_interest_requests')->where('sender_id', $viewer->id)->whereIn('recipient_id', $ids)->pluck('status', 'recipient_id');
                $photoRequests = DB::table('member_photo_access_requests')->where('requester_id', $viewer->id)->whereIn('owner_id', $ids)->pluck('status', 'owner_id');
                $blocked = DB::table('member_blocks')->where(function ($query) use ($viewer, $ids): void {
                    $query->where('blocker_id', $viewer->id)->whereIn('blocked_id', $ids);
                })->orWhere(function ($query) use ($viewer, $ids): void {
                    $query->where('blocked_id', $viewer->id)->whereIn('blocker_id', $ids);
                })->get(['blocker_id', 'blocked_id'])->mapWithKeys(fn ($block) => [((int) $block->blocker_id === (int) $viewer->id ? $block->blocked_id : $block->blocker_id) => true]);
                foreach ($rows as $row) {
                    $candidate = $members->get($row->user_id);
                    $profile = $profiles->get($row->user_id);
                    $detail = $details->get($row->user_id);
                    if (! $candidate || ! $profile || $viewer->is($candidate) || $blocked->has($candidate->id)
                        || $eligibility->reasonsFromSources($candidate, $profile, $detail, $photos->has($candidate->id), $consents->has($candidate->id)) !== []
                        || ! $index->matchesSources($candidate, $row, $profile, $detail)) {
                        continue;
                    }
                    if (filled($data['profile_id'] ?? null) && ! hash_equals($this->publicId($candidate), strtoupper($data['profile_id']))) {
                        continue;
                    }
                    $childrenShared = in_array(data_get($detail?->data, 'privacy.disclose_family'), [true, 1, '1'], true);
                    $partnerShared = in_array(data_get($detail?->data, 'privacy.disclose_partner'), [true, 1, '1'], true);
                    $candidateChildren = $childrenShared ? data_get($detail?->data, 'basic.have_children') : null;
                    if (filled($data['children_status'] ?? null) && ($data['children_status'] === 'exclude_yes' ? $candidateChildren === 'yes' : $candidateChildren !== $data['children_status'])) {
                        continue;
                    }
                    if (filled($data['accept_children'] ?? null) && (! $partnerShared || data_get($detail?->data, 'partner.accept_children') !== $data['accept_children'])) {
                        continue;
                    }
                    if (filled($data['accept_overseas'] ?? null) && (! $partnerShared || data_get($detail?->data, 'partner.overseas') !== $data['accept_overseas'])) {
                        continue;
                    }
                    $badge = ReviewBadge::key($verifications->get($candidate->id), $candidate->identity_verified_at);
                    if (filled($data['review_status'] ?? null) && ($badge === null || ($data['review_status'] !== 'reviewed' && $data['review_status'] !== $badge))) {
                        continue;
                    }
                    $allowed[] = $candidate->id;
                    $id = $this->publicId($candidate);
                    $name = $this->displayName($candidate, $profile, $detail) ?? $id;
                    $interestPermission = data_get($detail?->data, 'privacy.interests_from');
                    $photoVisibility = data_get($detail?->data, 'privacy.photo_visibility', 'hidden');
                    $photoPermitted = $senderEligible && ($photoVisibility === 'approved' || ($photoVisibility === 'verified' && $senderReviewed));
                    $photoGranted = $photoPermitted && $photoRequests->get($candidate->id) === 'approved';
                    $cards[$candidate->id] = ['id' => $id, 'name' => $name, 'age' => $row->age, 'gender' => $row->gender, 'height' => $row->height, 'marital_status' => $row->marital_status, 'country' => $row->country, 'city' => $row->city, 'education' => $row->education, 'profession' => $row->profession, 'employment_status' => $row->employment_status, 'religion' => $row->religion, 'sect' => $row->sect, 'review_badge' => $badge, 'saved' => $saved->has($candidate->id), 'interest_status' => $interests->get($candidate->id), 'can_send_interest' => $senderEligible && ($interestPermission === 'eligible' || ($interestPermission === 'verified' && $senderReviewed)), 'photo_status' => $photoRequests->get($candidate->id), 'photo_permitted' => $photoPermitted, 'photo_id' => $photoGranted ? $primaryPhotoIds->get($candidate->id) : null];
                    if (filled($data['profile_id'] ?? null)) {
                        $cards[$candidate->id]['disclosures'] = app(SyntheticProfileDisclosure::class)->sections($candidate, $detail);
                    }
                    if (count($allowed) > self::MAX_AUTHORIZED) {
                        throw ValidationException::withMessages(['search' => __('search_profiles.narrow_search')]);
                    }
                }
            });
            $query = DB::table('profile_search_index as i')->join('users as u', 'u.id', '=', 'i.user_id')->whereIn('i.user_id', $allowed);
            match ($data['sort'] ?? 'newest') {
                'age_asc' => $query->orderBy('i.age'),
                'age_desc' => $query->orderByDesc('i.age'),
                default => $query->orderByDesc('u.created_at'),
            };
            $page = $query->orderBy('i.user_id')->paginate((int) ($data['per_page'] ?? 20), ['i.user_id'], 'page', (int) ($data['page'] ?? 1));
            // The cards were authorized from current source records in this transaction.
            $page->setCollection($targetIds === null
                ? $page->getCollection()->map(fn ($row): array => $cards[$row->user_id])
                : $page->getCollection()->mapWithKeys(fn ($row): array => [$row->user_id => $cards[$row->user_id]]));

            return $page;
        });
    }

    /** Return the safe label for a candidate whose current access has already been checked. */
    public function displayName(User $candidate, Profile $profile, ?MemberProfileDetails $details): ?string
    {
        $name = match (data_get($details?->data, 'privacy.display_name_visibility')) {
            'Display name' => $profile->display_name,
            'First name' => explode(' ', trim((string) $profile->display_name))[0],
            default => null,
        };
        $display = trim((string) $name);
        if ($display === '' || mb_strtolower($display) === mb_strtolower(trim((string) $candidate->name))
            || ! preg_match('/^[\p{L}\p{M}\s\x{0027}\x{2019}\-]+$/uD', $display)) {
            return null;
        }

        return $name;
    }
}
