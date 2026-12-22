<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class ProfileVisitReceipt
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']) && config('discovery.profile_visits_enabled') === true;
    }

    public function issue(User $viewer, string $profileId): string
    {
        return Crypt::encryptString(implode('|', [$viewer->id, $profileId, (string) Str::uuid(), now()->addMinutes(30)->timestamp]));
    }

    public function read(string $token, User $viewer, string $profileId): ?string
    {
        try {
            $receipt = explode('|', Crypt::decryptString($token), 4);
        } catch (DecryptException) {
            return null;
        }

        if (count($receipt) !== 4) {
            return null;
        }
        [$actorId, $profile, $id, $expiresAt] = $receipt;

        return $actorId === (string) $viewer->id && $profile === $profileId && Str::isUuid($id) && (int) $expiresAt > now()->timestamp
            ? $id : null;
    }
}
