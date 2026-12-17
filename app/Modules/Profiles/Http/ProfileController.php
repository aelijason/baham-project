<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use App\Modules\Profiles\ProfileEditor;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProfileController extends Controller
{
    public function preferences(Request $request): Response
    {
        $user = $request->user();
        Gate::authorize('manage-profile');
        $profile = Profile::query()->where('user_id', $user->id)->first();
        $preference = Preference::query()->where('user_id', $user->id)->first();
        $details = MemberProfileDetails::query()->where('user_id', $user->id)->first();

        return response()->view('profiles.preferences', [
            'editorValues' => ProfileEditor::values($user, $profile, $preference, $details),
            'preference' => $preference,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request): Response
    {
        $profile = Profile::query()->where('user_id', $request->user()->id)->first();
        Gate::authorize('manage-profile', [$profile]);

        $preference = Preference::query()->where('user_id', $request->user()->id)->first();
        $details = MemberProfileDetails::query()->where('user_id', $request->user()->id)->first();

        $profileSections = collect(ProfileFields::sections())->only(['basic', 'location', 'career', 'family', 'contact', 'culture', 'lifestyle'])->all();

        return response()->view('profiles.edit', ['profile' => $profile, 'preference' => $preference, 'progress' => ProfileCompletion::progress($request->user(), $profile, $details),
            'editorValues' => ProfileEditor::values($request->user(), $profile, $preference, $details), 'editorSections' => $profileSections, 'editorDetails' => $details,
            'editorPhotos' => MemberProfilePhoto::query()->where('user_id', $request->user()->id)->orderByDesc('is_primary')->get(),
            'editorSessions' => config('session.driver') === 'database' ? DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->limit(20)->get(['id', 'user_agent', 'last_activity']) : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data): void {
            $user = $request->user();
            // Serialize the first create and updates for this owner on databases with row locks.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $profile = Profile::query()->where('user_id', $user->id)->first() ?? new Profile;
            $profile->user_id = $user->id;
            Gate::authorize('manage-profile', [$profile]);
            $fields = ['display_name', 'gender', 'country', 'city', 'marital_status', 'education', 'occupation', 'languages', 'bio'];
            foreach ($fields as $field) {
                $profile->{$field} = $data[$field] ?? null;
            }
            $profile->visible = $data['visibility'] === 'visible';
            $details = MemberProfileDetails::query()->where('user_id', $user->id)->first();
            $complete = ProfileCompletion::progress($user, $profile, $details)['complete'];
            $profile->completed_at = $complete ? ($profile->completed_at ?? now()) : null;
            $profile->save();

            $preference = Preference::query()->where('user_id', $user->id)->first() ?? new Preference;
            $preference->user_id = $user->id;
            foreach (['age_min', 'age_max'] as $field) {
                $preference->{$field} = $data[$field] ?? null;
            }
            foreach (['gender', 'locations', 'education', 'marital_status', 'languages'] as $field) {
                $preference->{$field} = $data['preferred_'.$field] ?? null;
            }
            $preference->save();
            app(ProfileSearchIndex::class)->refresh($user);
        });

        return to_route('profile.edit')->with('toast', __('profile.saved'));
    }
}
