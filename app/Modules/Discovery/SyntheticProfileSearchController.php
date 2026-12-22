<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

final class SyntheticProfileSearchController extends Controller
{
    public function __invoke(Request $request, SyntheticProfileSearch $search, ProfilePreferenceSearch $preferences)
    {
        if (! app(SyntheticSearchAccess::class)->viewerAllowed($request->user())) {
            return response()->view('discovery.search-ineligible', [], 403)->header('Cache-Control', 'private, no-store');
        }
        if ($request->query('apply_preferences') === '1') {
            [$filters, $residenceMissing, $ageNotApplied] = $preferences->filtersFor($request->user(), $search);

            return to_route('discovery.search', $filters)->with('toast', __('search_profiles.preferences_applied').($residenceMissing ? ' '.__('search_profiles.residence_unknown') : '').($ageNotApplied ? ' '.__('search_profiles.age_preference_not_applied') : ''));
        }
        $filters = $request->query();
        if (! filled($filters['gender'] ?? null)) {
            $filters['gender'] = $preferences->defaultGender($request->user());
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

    public function show(Request $request, string $profileId, SyntheticProfileSearch $search, ProfileVisitReceipt $visits)
    {
        $result = $search->search($request->user(), ['profile_id' => $profileId])->first();
        $visitReceipt = $result && ProfileVisitReceipt::enabled() ? $visits->issue($request->user(), $profileId) : null;
        $fromRecommendations = $request->query('from') === 'recommendations';
        $fromInterests = $request->query('from') === 'interests';
        $fromSavedProfiles = $request->query('from') === 'saved-profiles';
        $back = route(match (true) {
            $fromRecommendations => 'member.recommended-matches',
            $fromInterests => 'discovery.interests',
            $fromSavedProfiles => 'discovery.saved-profiles',
            default => 'discovery.search',
        });
        $rawQuery = $request->query('return_query');
        if (! $fromRecommendations && ! $fromInterests && ! $fromSavedProfiles && is_string($rawQuery) && strlen($rawQuery) <= 2048) {
            parse_str($rawQuery, $values);
            $allowed = array_flip(['profile_id', 'gender', 'age_min', 'age_max', 'height_min', 'height_max', 'marital_status', 'country', 'residence_country', 'city', 'education', 'profession', 'employment_status', 'religion', 'sect', 'review_status', 'children_status', 'accept_children', 'accept_overseas', 'sort', 'view', 'per_page', 'page', 'country_values', 'marital_status_values', 'education_values', 'profession_values', 'employment_status_values', 'religion_values', 'sect_values', 'ethnicity_values']);
            $values = array_filter(array_intersect_key($values, $allowed), fn ($value) => (is_string($value) && strlen($value) <= 120) || (is_array($value) && count($value) <= 20 && count(array_filter($value, fn ($item) => is_string($item) && strlen($item) <= 120)) === count($value)));
            if ($values) {
                $back .= '?'.http_build_query($values);
            }
        }

        return response()->view('discovery.search-profile', ['profile' => $result, 'backSearch' => $back, 'fromRecommendations' => $fromRecommendations, 'fromInterests' => $fromInterests, 'fromSavedProfiles' => $fromSavedProfiles, 'visitReceipt' => $visitReceipt], $result ? 200 : 404)
            ->header('Cache-Control', 'private, no-store');
    }
}
