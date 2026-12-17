<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SyntheticMemberReportController extends Controller
{
    public const REASONS = ['misleading', 'inappropriate', 'suspicious', 'impersonation', 'harassment', 'fraud', 'other'];

    public function store(Request $request, string $profileId, SyntheticCandidateResolver $resolver)
    {
        $input = $request->validate(['reason' => ['required', Rule::in(self::REASONS)], 'description' => ['nullable', 'string', 'max:500']]);
        try {
            $resolver->withAccessibleCandidate($request->user(), $profileId, function (User $reporter, User $target) use ($input): void {
                if (DB::table('synthetic_member_reports')->where('reporter_id', $reporter->id)->where('target_id', $target->id)->whereIn('status', ['pending', 'under_review'])->exists()) {
                    throw ValidationException::withMessages(['reason' => __('search_profiles.report_duplicate')]);
                }
                $id = DB::table('synthetic_member_reports')->insertGetId(['reporter_id' => $reporter->id, 'target_id' => $target->id, 'reason' => $input['reason'], 'description' => filled($input['description'] ?? null) ? Crypt::encryptString(trim($input['description'])) : null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('synthetic_member_report_events')->insert(['report_id' => $id, 'actor_id' => $reporter->id, 'action' => 'submitted', 'created_at' => now()]);
            });
        } catch (QueryException $exception) {
            Log::warning('Synthetic report submission is temporarily unavailable.', ['exception' => get_class($exception)]);

            return to_route('discovery.search.profile', $profileId)->withErrors(['report' => __('search_profiles.report_retry')])->withInput($request->only(['reason', 'description']));
        }

        return to_route('discovery.search.profile', $profileId)->with('toast', __('search_profiles.report_success'));
    }
}
