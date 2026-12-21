<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use App\Modules\Identity\Support\MemberSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class AdminMfaController extends Controller
{
    public function __construct(private MemberSecurityService $security) {}

    private function rotate(AdminMfa $mfa, User $user, Request $request): void
    {
        $mfa->auth_version = Str::random(40);
        $mfa->save();
        $user->setRememberToken(Str::random(60));
        $user->save();
        if (config('session.driver') === 'database' && (config('session.connection') === null || config('session.connection') === config('database.default'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        $request->session()->regenerate();
        $request->session()->put('admin_mfa_version', $mfa->auth_version);
    }

    public function start(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['current_password' => ['required', 'string', 'max:256']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $mfa = AdminMfa::query()->where('user_id', $user->id)->first() ?? new AdminMfa;
            abort_if($mfa->confirmed_at, 409);
            $mfa->user_id = $user->id;
            $mfa->pending_secret = (new Google2FA)->generateSecretKey(32);
            $mfa->pending_expires_at = now()->addMinutes(10);
            $mfa->save();
            $request->session()->put('admin_mfa_enrollment', hash('sha256', $mfa->pending_secret));
        });

        return to_route('admin.settings.security');
    }

    public function confirm(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['mfa_code' => ['required', 'string', 'regex:/^\d{6}$/D']]);
        $codes = DB::transaction(function () use ($request, $data): array {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $mfa = AdminMfa::query()->where('user_id', $user->id)->firstOrFail();
            $counter = $mfa->pending_secret && $mfa->pending_expires_at?->isFuture() && ! $mfa->confirmed_at && hash_equals(hash('sha256', $mfa->pending_secret), (string) $request->session()->get('admin_mfa_enrollment'))
                ? (new Google2FA)->verifyKeyNewer($mfa->pending_secret, $data['mfa_code'], 0, 1) : false;
            if ($counter === false) {
                throw ValidationException::withMessages(['mfa_code' => 'The code is incorrect or setup has expired.']);
            }
            $mfa->secret = $mfa->pending_secret;
            $mfa->pending_secret = null;
            $mfa->pending_expires_at = null;
            $mfa->confirmed_at = now();
            $mfa->last_counter = $counter;
            $mfa->save();
            $codes = $this->security->recoveryCodes($mfa);
            $this->rotate($mfa, $user, $request);
            $request->session()->forget('admin_mfa_enrollment');
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_mfa_enabled', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'mfa_enabled', $audit);

            return $codes;
        });

        return to_route('admin.settings.security')->with('recovery_codes', encrypt($codes))->with('status', 'Two-factor authentication enabled. Save your recovery codes.');
    }

    public function regenerate(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['current_password' => ['required', 'string', 'max:256'], 'mfa_code' => ['required', 'string', 'max:40']]);
        $codes = DB::transaction(function () use ($request, $data): array {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            abort_unless(Hash::check($data['current_password'], $user->password), 403);
            $mfa = AdminMfa::query()->where('user_id', $user->id)->firstOrFail();
            if (! $this->security->consume($mfa, $data['mfa_code'])) {
                throw ValidationException::withMessages(['mfa_code' => 'Enter a current authenticator code or an unused recovery code.']);
            }
            if (str_contains($data['mfa_code'], '-')) {
                $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_recovery_used', 'occurred_at' => now()]);
                app(AdminSecurityNotifications::class)->record($user, 'recovery_used', $audit);
            }
            $codes = $this->security->recoveryCodes($mfa);
            $this->rotate($mfa, $user, $request);
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_mfa_codes_rotated', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'recovery_regenerated', $audit);

            return $codes;
        });

        return to_route('admin.settings.security')->with('recovery_codes', encrypt($codes))->with('status', 'New recovery codes created. Previous codes no longer work.');
    }

    private function pending(Request $request): User
    {
        $pending = $request->session()->get('admin_mfa_pending', []);
        $user = User::find($pending['id'] ?? 0);
        $mfa = $user ? AdminMfa::query()->where('user_id', $user->id)->first() : null;
        abort_unless($user && $user->role === Role::Admin && $mfa?->confirmed_at && ($pending['until'] ?? 0) > now()->timestamp
            && hash_equals(hash('sha256', $user->password), $pending['password'] ?? '')
            && hash_equals((string) $mfa->auth_version, (string) ($pending['version'] ?? '')), 419, 'Your sign-in session has expired.');

        return $user;
    }

    public function challenge(Request $request)
    {
        $this->pending($request);

        return response()->view('identity.auth.admin-mfa')->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        $data = $request->validate(['mfa_code' => ['required', 'string', 'max:40']]);
        DB::transaction(function () use ($request, $user, $data): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $this->pending($request);
            $mfa = AdminMfa::query()->where('user_id', $user->id)->firstOrFail();
            if (! $this->security->consume($mfa, $data['mfa_code'])) {
                throw ValidationException::withMessages(['mfa_code' => 'This code is incorrect or has already been used.']);
            }
            if (str_contains($data['mfa_code'], '-')) {
                $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_recovery_used', 'occurred_at' => now()]);
                app(AdminSecurityNotifications::class)->record($user, 'recovery_used', $audit);
            }
        });
        $remember = (bool) $request->session()->get('admin_mfa_pending.remember');
        $version = $request->session()->get('admin_mfa_pending.version');
        $request->session()->forget('admin_mfa_pending');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('admin_mfa_version', $version);

        return to_route($user->hasVerifiedEmail() ? 'admin.home' : 'verification.notice');
    }
}
