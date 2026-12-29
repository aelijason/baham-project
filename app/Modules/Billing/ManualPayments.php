<?php

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Support\Facades\Gate;

final class ManualPayments
{
    public const OPEN_STATUSES = ['pending_payment', 'under_review', 'rejected'];

    public static function available(): bool
    {
        return app()->environment(['local', 'testing']) || (bool) config('payments.manual_enabled');
    }

    public static function memberMayPay(User $user): bool
    {
        return self::available() && $user->role === Role::Member && $user->hasVerifiedEmail() && $user->member_deactivated_at === null;
    }

    public static function adminMayReview(User $user): bool
    {
        return self::available() && Gate::forUser($user)->allows('access-admin-workspace');
    }

    public static function formatMinor(int $minor): string
    {
        return number_format(intdiv($minor, 100)).($minor % 100 ? '.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT) : '');
    }

    public static function normalizeTransactionId(string $value): string
    {
        return strtoupper(preg_replace('/[\s\-]+/', '', $value));
    }
}
