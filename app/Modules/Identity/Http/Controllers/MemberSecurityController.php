<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\MemberSecurity;
use App\Modules\Identity\Support\MemberSecurityService;
use App\Modules\Profiles\Models\Profile;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class MemberSecurityController extends Controller
{
    public function __construct(private MemberSecurityService $security) {}

    private function page(string $mode, array $data = [])
    {
        return response()->view('identity.auth.member-security', ['mode' => $mode] + $data)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function settings(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $security = MemberSecurity::query()->where('user_id', $request->user()->id)->first();
        $qr = null;
        if ($security?->pending_secret && $security->pending_expires_at?->isFuture() && ! $security->confirmed_at && hash_equals(hash('sha256', $security->pending_secret), (string) $request->session()->get('mfa_enrollment'))) {
            $uri = (new Google2FA)->getQRCodeUrl('Baham', $request->user()->email, $security->pending_secret);
            $svg = (new Writer(new ImageRenderer(new RendererStyle(224), new SvgImageBackEnd)))->writeString($uri);
            $qr = 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        return $this->page('settings', compact('security', 'qr'));
    }

    public function start(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'max:256']]);
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('manage-member-settings');
            $this->security->password($user, $request);
            $security = MemberSecurity::query()->where('user_id', $user->id)->first() ?? new MemberSecurity;
            abort_if($security->confirmed_at !== null, 409);
            $security->user_id = $user->id;
            $security->pending_secret = (new Google2FA)->generateSecretKey(32);
            $security->pending_expires_at = now()->addMinutes(10);
            $security->save();
            $request->session()->put('mfa_enrollment', hash('sha256', $security->pending_secret));
        });

        return to_route('member.security');
    }

    public function confirm(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['mfa_code' => ['required', 'string', 'regex:/^\d{6}$/D']]);
        $codes = DB::transaction(function () use ($request): array {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('manage-member-settings');
            $security = MemberSecurity::query()->where('user_id', $user->id)->firstOrFail();
            $counter = $security->pending_secret && $security->pending_expires_at?->isFuture() && ! $security->confirmed_at && hash_equals(hash('sha256', $security->pending_secret), (string) $request->session()->get('mfa_enrollment'))
                ? (new Google2FA)->verifyKeyNewer($security->pending_secret, $request->input('mfa_code'), 0, 1) : false;
            if ($counter === false) {
                throw ValidationException::withMessages(['mfa_code' => 'This code is incorrect or setup has expired. Please try again or restart setup.']);
            }
            $security->secret = $security->pending_secret;
            $security->pending_secret = null;
            $security->pending_expires_at = null;
            $security->confirmed_at = now();
            $security->last_counter = $counter;
            $security->save();
            $codes = $this->security->recoveryCodes($security);
            $this->security->rotate($user, $request);
            $this->security->audit($user, 'mfa_enabled');
            $request->session()->forget('mfa_enrollment');

            return $codes;
        });

        return to_route('member.security')->with('recovery_codes', encrypt($codes))->with('status', 'Two-factor authentication is enabled. Save your recovery codes now.');
    }

    public function change(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'max:256'], 'mfa_code' => ['required', 'string', 'max:40'], 'action' => ['required', 'in:rotate,disable']]);
        $codes = DB::transaction(function () use ($request): array {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('manage-member-settings');
            $this->security->password($user, $request);
            $security = MemberSecurity::query()->where('user_id', $user->id)->firstOrFail();
            if (! $this->security->consume($security, $request->input('mfa_code'))) {
                throw ValidationException::withMessages(['mfa_code' => 'Enter a current authenticator code or an unused recovery code.']);
            }
            $codes = [];
            if ($request->input('action') === 'disable') {
                $security->secret = null;
                $security->confirmed_at = null;
                $security->last_counter = null;
                $security->recovery_hashes = null;
                $security->save();
            } else {
                $codes = $this->security->recoveryCodes($security);
            }
            $this->security->rotate($user, $request);
            $this->security->audit($user, $codes ? 'recovery_rotated' : 'mfa_disabled');

            return $codes;
        });

        return to_route('member.security')->with('recovery_codes', $codes ? encrypt($codes) : null)->with('status', $codes ? 'New recovery codes are ready. Your previous codes no longer work.' : 'Two-factor authentication has been disabled.');
    }

    private function pending(Request $request): User
    {
        $pending = $request->session()->get('mfa_pending', []);
        $user = User::find($pending['id'] ?? 0);
        abort_unless($user && ($pending['until'] ?? 0) > now()->timestamp && $user->role === Role::Member
            && hash_equals(hash('sha256', $user->password), $pending['password'] ?? '')
            && hash_equals((string) $user->member_security_version, (string) ($pending['version'] ?? '')), 419, 'Your sign-in session has expired. Please sign in again.');

        return $user;
    }

    public function challenge(Request $request)
    {
        $this->pending($request);

        return $this->page('challenge');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        $request->validate(['mfa_code' => ['required', 'string', 'max:40']]);
        DB::transaction(function () use ($request, $user): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $this->pending($request);
            $security = MemberSecurity::query()->where('user_id', $user->id)->firstOrFail();
            if (! $this->security->consume($security, $request->input('mfa_code'))) {
                throw ValidationException::withMessages(['mfa_code' => 'This code is incorrect or has already been used. Try a new code.']);
            }
        });
        $remember = (bool) $request->session()->get('mfa_pending.remember');
        $request->session()->forget('mfa_pending');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $this->security->bind($user, $request);

        return to_route($user->member_deactivated_at ? 'member.reactivate' : ($user->hasVerifiedEmail() ? $user->role->value.'.home' : 'verification.notice'));
    }

    public function reactivate(Request $request)
    {
        abort_unless($request->user()->role === Role::Member, 403);

        return $request->user()->member_deactivated_at ? $this->page('reactivate') : to_route('member.home');
    }

    public function restore(Request $request)
    {
        abort_unless($request->user()->role === Role::Member, 403);
        $request->validate(['confirm' => ['accepted']]);
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if ($user->member_deactivated_at) {
                $user->member_deactivated_at = null;
                $this->security->rotate($user, $request);
                $this->security->audit($user, 'reactivated');
            }
        });

        return to_route('member.home')->with('status', 'Your account has been reactivated. Your profile remains private.');
    }

    public function deactivate(Request $request)
    {
        Gate::authorize('manage-member-settings');
        $request->validate(['current_password' => ['required', 'string', 'max:256'], 'confirm' => ['accepted']]);
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->security->password($user, $request);
            $user->member_deactivated_at = now();
            $this->security->rotate($user);
            Profile::query()->where('user_id', $user->id)->update(['visible' => false]);
            $this->security->audit($user, 'deactivated');
            app(ProfileSearchIndex::class)->refresh($user);
        });
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', 'Your account has been deactivated. Sign in and choose Reactivate Account whenever you are ready to return.');
    }
}
