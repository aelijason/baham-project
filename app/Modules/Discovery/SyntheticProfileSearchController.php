<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use App\Modules\Profiles\ProfileEditor;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class SyntheticProfileSearchController extends Controller
{
    public function __invoke(Request $request, SyntheticProfileSearch $search)
    {
        if (! app(SyntheticSearchAccess::class)->viewerAllowed($request->user())) {
            return response()->view('discovery.search-ineligible', [], 403)->header('Cache-Control', 'private, no-store');
        }
        if ($request->query('apply_preferences') === '1') {
            abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
            $user = $request->user();
            $values = ProfileEditor::values($user, Profile::query()->where('user_id', $user->id)->first(), Preference::query()->where('user_id', $user->id)->first(), MemberProfileDetails::query()->where('user_id', $user->id)->first())['partner'] ?? [];
            $filters = [];
            $residenceMissing = false;
            $ageNotApplied = false;
            $gender = match ($values['looking_for'] ?? null) {
                'bride' => 'female', 'groom' => 'male', default => null
            };
            if ($gender) {
                $filters['gender'] = $gender;
            }
            foreach (['age_min' => 'age_min', 'age_max' => 'age_max', 'height_max' => 'height_max'] as $field => $target) {
                if (is_numeric($values[$field] ?? null)) {
                    if (in_array($field, ['age_min', 'age_max'], true) && (int) $values[$field] > 80) {
                        $ageNotApplied = true;

                        continue;
                    }
                    $filters[$target] = (int) $values[$field];
                }
            }
            if (($values['accept_children'] ?? null) === 'no') {
                $filters['children_status'] = 'exclude_yes';
            }
            foreach (['countries' => 'country', 'marital_statuses' => 'marital_status', 'education_levels' => 'education', 'professions' => 'profession', 'employment_statuses' => 'employment_status', 'religions' => 'religion', 'sects' => 'sect'] as $field => $target) {
                $choices = array_values(array_filter((array) ($values[$field] ?? []), 'filled'));
                $choices = array_values(array_unique(array_diff($choices, ['any'])));
                $valid = [];
                foreach ($choices as $choice) {
                    try {
                        $search->validatedFilters($target === 'sect' ? ['religion' => 'Islam', 'sect' => $choice] : [$target => $choice]);
                        $valid[] = $choice;
                    } catch (ValidationException) {
                        // Preserve legacy preferences without turning invalid values into exclusions.
                    }
                }
                if (count($valid) === 1) {
                    $filters[$target] = $valid[0];
                } elseif (count($valid) > 1 && count($valid) <= 20) {
                    $filters[$target.'_values'] = $valid;
                }
            }
            $ethnicities = array_values(array_unique(array_intersect((array) ($values['ethnicities'] ?? []), array_keys(ProfileFields::fields('culture')['ethnicity']['options']))));
            if ($ethnicities && count($ethnicities) <= 20) {
                $filters['ethnicity_values'] = $ethnicities;
            }
            if (($filters['religion'] ?? null) !== 'Islam' && ! in_array('Islam', $filters['religion_values'] ?? [], true)) {
                unset($filters['sect'], $filters['sect_values']);
            }
            if (($values['overseas'] ?? null) === 'no') {
                $residence = Profile::query()->where('user_id', $user->id)->value('country');
                if ($residence && array_key_exists($residence, ProfileFields::countries())) {
                    // A separate constraint intersects with any chosen preferred countries.
                    $filters['residence_country'] = $residence;
                } else {
                    $residenceMissing = true;
                }
            }
            // Legacy values may no longer be accepted; omit them instead of imposing an invalid filter.
            foreach ($filters as $key => $value) {
                if (is_array($value)) {
                    continue;
                }
                try {
                    $search->validatedFilters($key === 'sect' ? ['religion' => 'Islam', 'sect' => $value] : [$key => $value]);
                } catch (ValidationException) {
                    unset($filters[$key]);
                }
            }
            if (isset($filters['age_min'], $filters['age_max']) && $filters['age_min'] > $filters['age_max']) {
                unset($filters['age_min'], $filters['age_max']);
            }

            return to_route('discovery.search', $filters)->with('toast', __('search_profiles.preferences_applied').($residenceMissing ? ' '.__('search_profiles.residence_unknown') : '').($ageNotApplied ? ' '.__('search_profiles.age_preference_not_applied') : ''));
        }
        $filters = $request->query();
        if (! filled($filters['gender'] ?? null)) {
            $profileGender = strtolower((string) Profile::query()->where('user_id', $request->user()->id)->value('gender'));
            $memberGender = in_array($profileGender, ['male', 'female'], true) ? $profileGender : match ($request->user()->candidate_role) {
                'bride' => 'female', 'groom' => 'male', default => null,
            };
            $filters['gender'] = match ($memberGender) {
                'female' => 'male', 'male' => 'female', default => null,
            };
        }
        $genderSelectionRequired = ! filled($filters['gender'] ?? null);
        try {
            if ($genderSelectionRequired) {
                $validated = $search->validatedFilters($filters);
                $results = new LengthAwarePaginator([], 0, (int) ($validated['per_page'] ?? 20), (int) ($validated['page'] ?? 1), ['path' => $request->url()]);
            } else {
                $results = $search->search($request->user(), $filters);
            }
        } catch (QueryException $exception) {
            Log::warning('Synthetic profile search is temporarily unavailable.', ['exception' => get_class($exception)]);
            if ($request->boolean('preview_count')) {
                return response()->json(['message' => __('search_profiles.count_unavailable')], 503)->header('Cache-Control', 'private, no-store');
            }
            $retry = route('discovery.search').($request->getQueryString() ? '?'.$request->getQueryString() : '');

            return response()->view('discovery.search-error', ['retry' => $retry], 503)->header('Cache-Control', 'private, no-store');
        }
        if ($request->boolean('preview_count')) {
            return response()->json(['count' => $results->total()])->header('Cache-Control', 'private, no-store');
        }
        $results->withQueryString();
        $editing = null;
        if ($request->filled('edit_saved')) {
            $request->validate(['edit_saved' => ['integer', 'min:1']]);
            $editing = MemberSavedSearch::query()->where('user_id', $request->user()->id)->findOrFail($request->query('edit_saved'));
        }

        $discoveryReasons = app(ProfileDiscoveryEligibility::class)->reasons($request->user());
        $photoReviewState = MemberProfilePhoto::query()->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'rejected'])->orderByDesc('created_at')->get(['status', 'review_reason']);
        $pendingPhotoReview = $photoReviewState->contains('status', 'pending');
        $rejectedPhotoReason = $pendingPhotoReview ? null : $photoReviewState->firstWhere('status', 'rejected')?->review_reason;

        $cityCountry = $request->query('country') ?: collect((array) $request->query('country_values', []))->first();
        $cityOptions = is_string($cityCountry) && array_key_exists($cityCountry, ProfileFields::countries())
            ? array_keys(ProfileFields::cities($cityCountry))
            : [];

        return response()->view('discovery.search', [
            'results' => $results,
            'filters' => $filters,
            'genderSelectionRequired' => $genderSelectionRequired,
            'basicFields' => ProfileFields::fields('basic'),
            'careerFields' => ProfileFields::fields('career'),
            'cultureFields' => ProfileFields::fields('culture'),
            'countries' => ProfileFields::countries(),
            'cityOptions' => $cityOptions,
            'editing' => $editing,
            'discoveryReasons' => $discoveryReasons,
            'pendingPhotoReview' => $pendingPhotoReview,
            'rejectedPhotoReason' => $rejectedPhotoReason,
            'missingProfileFields' => ProfileCompletion::requiredFields(
                $request->user(),
                Profile::query()->where('user_id', $request->user()->id)->first(),
                MemberProfileDetails::query()->where('user_id', $request->user()->id)->first(),
            ),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $profileId, SyntheticProfileSearch $search)
    {
        $result = $search->search($request->user(), ['profile_id' => $profileId])->first();
        $back = route('discovery.search');
        $rawQuery = $request->query('return_query');
        if (is_string($rawQuery) && strlen($rawQuery) <= 2048) {
            parse_str($rawQuery, $values);
            $allowed = array_flip(['profile_id', 'gender', 'age_min', 'age_max', 'height_min', 'height_max', 'marital_status', 'country', 'residence_country', 'city', 'education', 'profession', 'employment_status', 'religion', 'sect', 'review_status', 'children_status', 'accept_children', 'accept_overseas', 'sort', 'view', 'per_page', 'page', 'country_values', 'marital_status_values', 'education_values', 'profession_values', 'employment_status_values', 'religion_values', 'sect_values', 'ethnicity_values']);
            $values = array_filter(array_intersect_key($values, $allowed), fn ($value) => (is_string($value) && strlen($value) <= 120) || (is_array($value) && count($value) <= 20 && count(array_filter($value, fn ($item) => is_string($item) && strlen($item) <= 120)) === count($value)));
            if ($values) {
                $back .= '?'.http_build_query($values);
            }
        }

        return response()->view('discovery.search-profile', ['profile' => $result, 'backSearch' => $back], $result ? 200 : 404)
            ->header('Cache-Control', 'private, no-store');
    }
}
