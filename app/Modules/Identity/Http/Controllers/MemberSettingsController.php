<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Discovery\SyntheticSearchAccess;
use App\Modules\Identity\Http\Requests\DeletionRequest;
use App\Modules\Identity\Http\Requests\MemberPasswordRequest;
use App\Modules\Identity\Models\MemberSecurity;
use App\Modules\Identity\Support\DeleteMemberAccount;
use App\Modules\Notifications\MemberNotifier;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MemberSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        Gate::authorize('manage-member-settings');
        Gate::authorize('manage-profile');
        $user = $request->user();
        $profile = Profile::query()->where('user_id', $user->id)->first();
        $details = MemberProfileDetails::query()->where('user_id', $user->id)->first();
        $section = $request->query('section', 'account');
        abort_unless(is_string($section) && in_array($section, ['account', 'privacy', 'security', 'notifications', 'blocked', 'management'], true), 404);
        $syntheticBlocks = null;
        if ($section === 'blocked' && app(SyntheticSearchAccess::class)->viewerAllowed($user)) {
            $syntheticBlocks = User::query()->join('member_blocks', 'member_blocks.blocked_id', '=', 'users.id')
                ->where('member_blocks.blocker_id', $user->id)
                ->orderByDesc('member_blocks.id')->get(['users.id', 'member_blocks.id as block_id'])
                ->map(fn (User $blocked) => ['block_id' => $blocked->block_id, 'profile_id' => app(SyntheticProfileSearch::class)->publicId($blocked)]);
        }

        return view('identity.settings', [
            'requested' => DB::table('deletion_requests')->where('user_id', $user->id)->exists(),
            'editorValues' => ProfileEditor::values($user, $profile, Preference::query()->where('user_id', $user->id)->first(), $details),
            'editorDetails' => $details,
            'profile' => $profile,
            'settingsSection' => $section,
            'syntheticBlocks' => $syntheticBlocks,
            'publicationConsent' => DB::table('profile_publication_consents')->where('user_id', $user->id)->first(),
            'twoFactorEnabled' => MemberSecurity::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->exists(),
            'editorSessions' => config('session.driver') === 'database' ? DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(20)->get(['id', 'user_agent', 'last_activity']) : collect(),
        ]);
    }

    public function identityVerification(Request $request): Response
    {
        Gate::authorize('manage-member-settings');
        Gate::authorize('manage-profile');
        $user = $request->user();
        $profile = Profile::query()->where('user_id', $user->id)->first();

        return response()->view('identity.settings-photos', [
            'editorPhotos' => MemberProfilePhoto::query()->where('user_id', $user->id)->orderByDesc('is_primary')->get(),
            'editorValues' => ProfileEditor::values($user, $profile, Preference::query()->where('user_id', $user->id)->first(), MemberProfileDetails::query()->where('user_id', $user->id)->first()),
            'verification' => DB::table('identity_verifications')->where('user_id', $user->id)->first(),
            'verificationHistory' => DB::table('identity_verification_events as e')
                ->join('identity_verifications as v', 'v.id', '=', 'e.verification_id')
                ->where('v.user_id', $user->id)->whereIn('e.action', ['submitted', 'under_review', 'resubmission', 'approved', 'rejected', 'revoked', 'photos_reviewed'])
                ->orderByDesc('e.id')->limit(100)->select('e.action', 'e.details', 'e.submission_version', 'e.occurred_at')->get(),
            'verificationNotifications' => DB::table('identity_verification_notifications')->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get(['event_type', 'created_at']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function deleteAccount(DeletionRequest $request, DeleteMemberAccount $deletion): RedirectResponse
    {
        $user = $request->user();
        $deletion->delete($user, $request->validated('password'));
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home')->with('status', __('member.deletion_complete'));
    }

    public function password(MemberPasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($request, $user): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($locked)->authorize('manage-member-settings');
            // Recheck under the account lock in case the password changed concurrently.
            abort_unless(Hash::check($request->validated('current_password'), $locked->password), 403);
            $locked->forceFill(['password' => $request->validated('password'), 'remember_token' => Str::random(60)])->save();
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            app(MemberNotifier::class)->record($locked, 'password_changed', 'password:'.$locked->id.':'.now()->format('YmdHis.u'));
            $user->setRawAttributes($locked->getAttributes(), true);
        });
        $request->session()->regenerate();

        return redirect(route('settings.edit', ['section' => 'security']))->with('status', __('member.password_saved'));
    }
}
