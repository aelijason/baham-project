<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Support\PasswordRules;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public function request(): View
    {
        return view('identity.auth.forgot');
    }

    public function send(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        $status = Password::sendResetLink($data);
        if ($status !== Password::ResetLinkSent) {
            throw ValidationException::withMessages(['email' => __(match ($status) {
                Password::InvalidUser => 'account.email_not_registered',
                Password::ResetThrottled => 'account.reset_wait',
                default => 'account.reset_failed',
            })]);
        }

        return to_route('password.request')->with('status', __(config('identity.accounts_enabled') && config('mail.default') === 'smtp' ? 'account.reset_sent' : 'identity.reset_sent'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('identity.auth.reset', ['token' => $token, 'email' => is_string($request->query('email')) ? $request->query('email') : '']);
    }

    public function update(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'token' => ['required', 'string', 'max:256'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => PasswordRules::rules(),
        ]);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => __('identity.invalid_reset')]);
        }

        return to_route('login')->with('status', __('identity.reset_done'))->with('password_reset_complete', true);
    }
}
