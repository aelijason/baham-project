<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProfileAccountController extends Controller
{
    public static function sessionReference(int $userId, string $sessionId): string
    {
        return hash_hmac('sha256', 'session-revoke|'.$userId.'|'.$sessionId, config('app.key'));
    }

    public function revoke(Request $request, string $session)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256']]);
        abort_unless(config('session.driver') === 'database', 404);
        $userId = $request->user()->id;
        $sessionId = DB::table('sessions')->where('user_id', $userId)->pluck('id')
            ->first(fn ($id) => hash_equals(self::sessionReference($userId, $id), $session));
        abort_unless($sessionId, 404);
        abort_if(hash_equals($request->session()->getId(), $sessionId), 422);
        $deleted = DB::table('sessions')->where('id', $sessionId)->where('user_id', $userId)->delete();
        abort_unless($deleted, 404);
        DB::table('member_profile_events')->insert(['user_id' => $request->user()->id, 'section' => 'security', 'action' => 'session_revoked', 'created_at' => now()]);

        return redirect(route('settings.edit', ['section' => 'security']))->with('status', 'Session revoked.');
    }

    public function revokeOthers(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256']]);
        abort_unless(config('session.driver') === 'database', 404);
        DB::transaction(function () use ($request): void {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('manage-member-settings');
            abort_unless(Hash::check($request->input('current_password'), $user->password), 403);
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            DB::table('member_profile_events')->insert(['user_id' => $user->id, 'section' => 'security', 'action' => 'other_sessions_revoked', 'created_at' => now()]);
        });

        return redirect(route('settings.edit', ['section' => 'security']))->with('status', 'Other sessions revoked.');
    }

    public function export(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'current_password', 'max:256']]);
        $user = $request->user();
        $data = ['exported_at' => now()->toIso8601String(), 'account' => ['name' => $user->name, 'email' => $user->email, 'birth_date' => $user->birth_date, 'contact_phone' => $user->contact_phone, 'profile_created_for' => $user->profile_created_for, 'candidate_role' => $user->candidate_role, 'locale' => $user->locale],
            'profile' => Profile::query()->where('user_id', $user->id)->first()?->toArray(), 'preferences' => Preference::query()->where('user_id', $user->id)->first()?->toArray(),
            'details' => MemberProfileDetails::query()->where('user_id', $user->id)->first()?->data ?? [],
            'photos' => MemberProfilePhoto::query()->where('user_id', $user->id)->get(['id', 'is_primary', 'status', 'created_at'])->toArray()];
        DB::table('member_profile_events')->insert(['user_id' => $user->id, 'section' => 'security', 'action' => 'exported', 'created_at' => now()]);

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, 'baham-personal-data.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
