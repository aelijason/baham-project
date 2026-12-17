<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Models\MemberSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class MemberSecurityService
{
    // Call only under the owning user's transaction lock.
    public function consume(MemberSecurity $security, #[\SensitiveParameter] string $code): bool
    {
        if (! $security->confirmed_at || ! $security->secret) {
            return false;
        }
        $code = trim($code);
        if (preg_match('/^\d{6}$/D', $code)) {
            $counter = (new Google2FA)->verifyKeyNewer($security->secret, $code, $security->last_counter ?? 0, 1);
            if ($counter !== false) {
                $security->last_counter = $counter;
                $security->save();

                return true;
            }
        } elseif (preg_match('/^[a-f0-9]{8}-[a-f0-9]{8}-[a-f0-9]{8}$/Di', $code)) {
            $hashes = $security->recovery_hashes ?? [];
            foreach ($hashes as $key => $hash) {
                if (Hash::check(strtolower($code), $hash)) {
                    unset($hashes[$key]);
                    $security->recovery_hashes = array_values($hashes);
                    $security->save();

                    return true;
                }
            }
        }

        return false;
    }

    public function recoveryCodes(MemberSecurity $security): array
    {
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = implode('-', str_split(bin2hex(random_bytes(12)), 8));
        }
        $security->recovery_hashes = array_map(fn ($code) => Hash::make($code), $codes);
        $security->save();

        return $codes;
    }

    public function rotate(User $user, ?Request $request = null): void
    {
        $user->member_security_version = Str::random(40);
        $user->setRememberToken(Str::random(60));
        $user->save();
        if ($request) {
            $request->session()->regenerate();
            $this->bind($user, $request);
        }
    }

    public function bind(User $user, Request $request): void
    {
        $request->session()->put('member_auth_version', $user->member_security_version);
    }

    public function password(User $user, Request $request): void
    {
        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
    }

    public function audit(User $user, string $action): void
    {
        DB::table('member_profile_events')->insert(['user_id' => $user->id, 'section' => 'security', 'action' => $action, 'created_at' => now()]);
    }
}
