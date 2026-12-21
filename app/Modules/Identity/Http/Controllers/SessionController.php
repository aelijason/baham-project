<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Models\MemberSecurity;
use App\Modules\Identity\Support\MemberSecurityService;
use App\Modules\Verification\SyntheticPreview;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function create(): View
    {
        return view('identity.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:256'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $remember = (bool) ($credentials['remember'] ?? false);
        unset($credentials['remember']);

        $challengeUser = null;
        $lockedPreview = SyntheticPreview::enabled() && str_ends_with($credentials['email'], '@example.test')
            && User::query()->where('email', $credentials['email'])->value('password') === '!';
        $authenticated = ! $lockedPreview && strlen($credentials['password']) <= 72 && Auth::attemptWhen($credentials, function ($user) use (&$challengeUser): bool {
            if ($user->role === Role::Member && MemberSecurity::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->exists()) {
                $challengeUser = $user;

                return false;
            }
            if ($user->role === Role::Admin && AdminMfa::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->exists()) {
                $challengeUser = $user;

                return false;
            }

            return true;
        }, $remember);
        if ($challengeUser) {
            $request->session()->regenerate();
            if ($challengeUser->role === Role::Admin) {
                $mfa = AdminMfa::query()->where('user_id', $challengeUser->id)->firstOrFail();
                $request->session()->put('admin_mfa_pending', ['id' => $challengeUser->id, 'until' => now()->addMinutes(5)->timestamp, 'password' => hash('sha256', $challengeUser->password), 'version' => $mfa->auth_version, 'remember' => $remember]);

                return to_route('admin.mfa.challenge');
            }
            $request->session()->put('mfa_pending', ['id' => $challengeUser->id, 'until' => now()->addMinutes(5)->timestamp, 'password' => hash('sha256', $challengeUser->password), 'version' => $challengeUser->member_security_version, 'remember' => $remember]);

            return to_route('mfa.challenge');
        }
        if (! $authenticated) {
            throw ValidationException::withMessages(['email' => __('identity.failed')]);
        }
        $request->session()->regenerate();
        app(MemberSecurityService::class)->bind($request->user(), $request);

        if ($request->user()->member_deactivated_at) {
            return to_route('member.reactivate');
        }

        return to_route($request->user()->hasVerifiedEmail() ? $request->user()->role->value.'.home' : 'verification.notice');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
