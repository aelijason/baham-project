<?php

namespace App\Modules\Identity;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('identity-register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('identity-login', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('account:'.hash('sha256', mb_strtolower(is_string($request->input('email')) ? trim($request->input('email')) : '').'|'.$request->ip())),
        ]);
        RateLimiter::for('identity-recovery', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('admin-mfa', fn (Request $request) => [
            Limit::perMinute(5)->by('admin-mfa-account:'.($request->user()?->id ?? $request->session()->get('admin_mfa_pending.id', 'none'))),
            Limit::perMinute(20)->by('admin-mfa-ip:'.$request->ip()),
        ]);
        RateLimiter::for('identity-verification', fn (Request $request) => [
            Limit::perMinute(10)->by('otp-user:'.$request->user()->id),
            Limit::perMinute(30)->by('otp-ip:'.$request->ip()),
        ]);
        RateLimiter::for('identity-verification-resend', fn (Request $request) => [
            Limit::perHour(5)->by('otp-send-user:'.$request->user()->id),
            Limit::perHour(20)->by('otp-send-ip:'.$request->ip()),
        ]);
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject(__('identity.reset_subject'))->greeting(__('identity.hello'))
            ->line(__('identity.reset_mail', ['minutes' => config('auth.passwords.users.expire')]))
            ->action(__('identity.reset_button'), route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line(__('identity.ignore_reset'))->salutation(__('identity.salutation')));
    }
}
