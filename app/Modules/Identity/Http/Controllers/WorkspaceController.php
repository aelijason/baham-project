<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Discovery\ProfileDiscoveryEligibility;
use App\Modules\Discovery\SyntheticDashboard;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkspaceController extends Controller
{
    public function __invoke(Request $request, SyntheticDashboard $dashboard): View|Response
    {
        $user = $request->user();
        Gate::authorize('access-workspace', [$user->role]);
        if ($user->role === Role::Agent) {
            return response()->view('identity.agent-dashboard')->header('Cache-Control', 'private, no-store');
        }
        if ($user->role === Role::Member && config('identity.accounts_enabled') && config('mail.default') === 'smtp') {
            $profile = Profile::query()->where('user_id', $user->id)->first();
            $preference = Preference::query()->where('user_id', $user->id)->first();
            $details = MemberProfileDetails::query()->where('user_id', $user->id)->first();

            return response()->view('identity.member-dashboard', [
                'profile' => $profile,
                'preference' => $preference,
                'checklist' => ProfileCompletion::checklist($user, $profile, $preference, $details),
                'progress' => ProfileCompletion::progress($user, $profile, $details),
                'needsHomeAddress' => blank(data_get($details?->data, 'location.home_address')),
                'identityVerification' => DB::table('identity_verifications')->where('user_id', $user->id)->first(),
                'publicationConsent' => DB::table('profile_publication_consents')->where('user_id', $user->id)->first(),
                'discoveryReasons' => app(ProfileDiscoveryEligibility::class)->reasons($user),
                'deletionRequested' => DB::table('deletion_requests')->where('user_id', $user->id)->exists(),
            ])->header('Cache-Control', 'private, no-store');
        }
        $stats = Gate::forUser($user)->allows('view-synthetic-discovery') ? $dashboard->forUser($user) : null;

        return view('identity.workspace', ['role' => $user->role, 'stats' => $stats]);
    }
}
