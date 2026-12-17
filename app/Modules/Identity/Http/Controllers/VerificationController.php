<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\ChangeVerificationEmailRequest;
use App\Modules\Identity\Support\EmailVerificationCodes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationController extends Controller
{
    public function notice(Request $request, EmailVerificationCodes $codes)
    {
        return $request->user()->hasVerifiedEmail()
            ? to_route($request->user()->role->value.'.home')
            : view('identity.auth.verify', ['challenge' => $codes->metadata($request->user())]);
    }

    public function verify(Request $request, EmailVerificationCodes $codes): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/D']], [
            'code.required' => __('otp.format'),
            'code.string' => __('otp.format'),
            'code.regex' => __('otp.format'),
        ]);
        $codes->verify($request->user(), $data['code']);
        $request->session()->regenerate();

        return to_route($request->user()->role->value.'.home')->with('status', __('identity.verified'));
    }

    public function legacy(Request $request, string $id, string $hash): RedirectResponse
    {
        abort_unless((string) $request->user()->id === $id && hash_equals(sha1($request->user()->email), $hash), 403);

        return to_route('verification.notice');
    }

    public function changeEmail(ChangeVerificationEmailRequest $request, EmailVerificationCodes $codes): RedirectResponse
    {
        DB::transaction(function () use ($request, $codes): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_if($user->hasVerifiedEmail(), 403);
            if ($user->email === $request->validated('email')) {
                throw ValidationException::withMessages(['email' => __('otp.different_email')]);
            }
            $challenge = $codes->metadata($user);
            if ($challenge && CarbonImmutable::parse($challenge->resend_available_at)->isFuture()) {
                throw ValidationException::withMessages(['email' => __('otp.cooldown')]);
            }
            $user->forceFill(['email' => $request->validated('email')])->save();
            DB::table('email_verification_codes')->where('user_id', $user->id)->delete();
            $codes->send($user);
        });

        return to_route('verification.notice')->with('status', __(config('identity.accounts_enabled') && config('mail.default') === 'smtp' ? 'otp.sent' : 'otp.prepared'));
    }

    public function resend(Request $request, EmailVerificationCodes $codes): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return to_route($request->user()->role->value.'.home');
        }
        if (! $codes->send($request->user())) {
            return to_route('verification.notice')->withErrors(['code' => __('otp.cooldown')]);
        }

        return to_route('verification.notice')->with('status', __(config('identity.accounts_enabled') && config('mail.default') === 'smtp' ? 'otp.sent' : 'otp.prepared'));
    }
}
