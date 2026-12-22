<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class RecommendedMatchesController extends Controller
{
    public function __invoke(Request $request, SyntheticProfileSearch $search, ProfilePreferenceSearch $preferences)
    {
        $viewer = $request->user();
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($viewer), 403);

        $pagination = $request->validate(['page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000']]);
        $results = null;
        $message = null;
        $ageNotApplied = false;
        $status = 200;

        try {
            [$filters, $residenceMissing, $ageNotApplied] = $preferences->filtersFor($viewer, $search);
            if ($residenceMissing) {
                $message = __('recommended_matches.residence_required');
            } elseif ($filters === []) {
                $message = __('recommended_matches.preferences_required');
            } else {
                $filters['gender'] ??= $preferences->defaultGender($viewer);
                if ($filters['gender'] === null) {
                    $message = __('recommended_matches.gender_required');
                } else {
                    $results = $search->search($viewer, $filters + $pagination);
                }
            }
        } catch (ValidationException $exception) {
            $message = $exception->errors()['search'][0] ?? __('recommended_matches.preferences_required');
            $status = 422;
        } catch (QueryException $exception) {
            Log::warning('Member recommendations are temporarily unavailable.', ['exception' => get_class($exception)]);
            $message = __('recommended_matches.unavailable');
            $status = 503;
        }

        if ($results && $results->currentPage() > $results->lastPage()) {
            return to_route('member.recommended-matches', ['page' => $results->lastPage()])
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('discovery.recommended-matches', compact('results', 'message', 'ageNotApplied', 'status'), $status)
            ->header('Cache-Control', 'private, no-store');
    }
}
