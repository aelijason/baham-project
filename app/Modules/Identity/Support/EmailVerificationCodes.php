<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Notifications\EmailVerificationCode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class EmailVerificationCodes
{
    private function digest(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    public function metadata(User $user): ?object
    {
        return DB::table('email_verification_codes')->where('user_id', $user->id)
            ->first(['expires_at', 'resend_available_at', 'attempts']);
    }

    public function send(User $user): bool
    {
        try {
            $result = DB::transaction(function () use ($user): string {
                $current = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($current->hasVerifiedEmail()) {
                    return 'verified';
                }
                $previous = DB::table('email_verification_codes')->where('user_id', $user->id)->lockForUpdate()->first();
                if ($previous && CarbonImmutable::parse($previous->resend_available_at)->isFuture()) {
                    return 'cooldown';
                }
                do {
                    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $codeDigest = $this->digest($current->id.'|'.$current->email.'|'.$code);
                } while ($previous && hash_equals($previous->code_digest, $codeDigest));
                $minutes = (int) config('identity.otp.expire_minutes');
                DB::table('email_verification_codes')->updateOrInsert(['user_id' => $current->id], [
                    'email_digest' => $this->digest($current->email),
                    'code_digest' => $codeDigest,
                    'expires_at' => now()->addMinutes($minutes),
                    'resend_available_at' => now()->addSeconds((int) config('identity.otp.resend_seconds')),
                    'attempts' => 0,
                ]);
                // Synchronous delivery: rollback preserves the old challenge on a send failure.
                $current->notify(new EmailVerificationCode($code, $minutes));

                return 'sent';
            });
        } catch (Throwable $exception) {
            // Do not log SMTP payloads, which may contain the verification code.
            if ($exception instanceof TransportExceptionInterface) {
                throw ValidationException::withMessages(['code' => __('otp.delivery_failed')]);
            }
            throw $exception;
        }

        return $result === 'sent';
    }

    public function verify(User $user, string $code): void
    {
        $result = DB::transaction(function () use ($user, $code): string {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($current->hasVerifiedEmail()) {
                return 'already_verified';
            }
            $challenge = DB::table('email_verification_codes')->where('user_id', $current->id)->lockForUpdate()->first();
            if (! $challenge || CarbonImmutable::parse($challenge->expires_at)->lessThanOrEqualTo(now()) || ! hash_equals($challenge->email_digest, $this->digest($current->email))) {
                return 'expired';
            }
            if ($challenge->attempts >= (int) config('identity.otp.max_attempts')) {
                return 'locked';
            }
            if (! hash_equals($challenge->code_digest, $this->digest($current->id.'|'.$current->email.'|'.$code))) {
                DB::table('email_verification_codes')->where('user_id', $current->id)->increment('attempts');

                return $challenge->attempts + 1 >= (int) config('identity.otp.max_attempts') ? 'locked' : 'invalid';
            }
            $current->markEmailAsVerified();
            DB::table('email_verification_codes')->where('user_id', $current->id)->delete();

            return 'verified';
        });

        if ($result === 'verified') {
            $user->refresh();
            event(new Verified($user));
        } elseif ($result !== 'already_verified') {
            throw ValidationException::withMessages(['code' => __('otp.'.$result)]);
        }
    }
}
