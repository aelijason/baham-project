<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\AdminEmailChange;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Notifications\AdminEmailChangeNotice;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use App\Modules\Identity\Support\MemberSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminEmailChangeController extends Controller
{
    public function __construct(private MemberSecurityService $security) {}

    private function reauthenticate(Request $request, User $user): void
    {
        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
        $mfa = AdminMfa::query()->where('user_id', $user->id)->first();
        if ($mfa?->confirmed_at && (! is_string($request->input('mfa_code')) || ! $this->security->consume($mfa, $request->input('mfa_code')))) {
            throw ValidationException::withMessages(['mfa_code' => 'Enter a current authenticator code or an unused recovery code.']);
        }
        if ($mfa?->confirmed_at && str_contains($request->input('mfa_code'), '-')) {
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_recovery_used', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'recovery_used', $audit);
        }
    }

    private function notify(string $address, string $kind, ?string $url = null): bool
    {
        try {
            Notification::route('mail', $address)->notify(new AdminEmailChangeNotice($kind, $url));

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function requestChange(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        if (config('mail.default') !== 'smtp') {
            throw ValidationException::withMessages(['email' => 'Email delivery is not configured.']);
        }
        $connection = config('session.connection');
        abort_unless(config('session.driver') === 'database' && ($connection === null || $connection === config('database.default')), 503, 'Email changes require database session storage.');
        $appUrl = config('app.url');
        abort_unless(is_string($appUrl) && filter_var($appUrl, FILTER_VALIDATE_URL) && (! app()->environment('production') || str_starts_with($appUrl, 'https://')), 503, 'A secure application URL is required.');
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'current_password' => ['required', 'string', 'max:256'], 'mfa_code' => ['nullable', 'string', 'max:40']]);
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($request, $data, $token): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $this->reauthenticate($request, $user);
            if (User::query()->whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
            }
            $change = AdminEmailChange::query()->where('user_id', $user->id)->first() ?? new AdminEmailChange;
            $change->user_id = $user->id;
            $change->pending_email = $data['email'];
            $change->token_hash = hash('sha256', $token);
            $change->expires_at = now()->addMinutes(30);
            $change->save();
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_email_requested', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'email_requested', $audit);
        });
        $url = rtrim($appUrl, '/').'/admin/settings/email/verify#'.$token;
        $sent = $this->notify($data['email'], 'verify', $url);

        return to_route('admin.settings')->with($sent ? 'status' : 'email_delivery_error', $sent
            ? 'Check the new email address for your verification link.'
            : 'The request was saved, but the verification email could not be delivered. Check your mail configuration and request a new link.');
    }

    public function cancel(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $request->validate(['current_password' => ['required', 'string', 'max:256'], 'mfa_code' => ['nullable', 'string', 'max:40']]);
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $this->reauthenticate($request, $user);
            AdminEmailChange::query()->where('user_id', $user->id)->delete();
            DB::table('admin_access_events')->insert(['actor_id' => $user->id, 'action' => 'admin_email_cancelled', 'occurred_at' => now()]);
        });

        return to_route('admin.settings')->with('status', 'Pending email change cancelled.');
    }

    public function form()
    {
        Gate::authorize('access-admin-workspace');

        return response()->view('identity.admin.email-confirm')->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function verify(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']]);
        $connection = config('session.connection');
        abort_unless(config('session.driver') === 'database' && ($connection === null || $connection === config('database.default')), 503, 'Email changes require database session storage.');
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $change = AdminEmailChange::query()->where('user_id', $user->id)->first();
            if (! $change || ! $change->expires_at->isFuture() || ! hash_equals($change->token_hash, hash('sha256', $data['token']))) {
                throw ValidationException::withMessages(['token' => 'This verification link is invalid or expired. Request a new link.']);
            }
            if (User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($change->pending_email)])->exists()) {
                throw ValidationException::withMessages(['token' => 'This email address is no longer available. Request another address.']);
            }
            $old = $user->email;
            $user->forceFill(['email' => $change->pending_email, 'remember_token' => Str::random(60)])->save();
            $change->delete();
            DB::table('password_reset_tokens')->whereIn('email', [$old, $user->email])->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            $mfa = AdminMfa::query()->where('user_id', $user->id)->first();
            if ($mfa?->confirmed_at) {
                $mfa->auth_version = Str::random(40);
                $mfa->save();
                $request->session()->put('admin_mfa_version', $mfa->auth_version);
            }
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_email_changed', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'email_changed', $audit, $old);
            $request->user()->setRawAttributes($user->getAttributes(), true);
        });
        $request->session()->regenerate();

        return to_route('admin.settings')->with('status', 'Your email address has been changed.');
    }
}
