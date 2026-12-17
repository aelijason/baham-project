<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Test-only arithmetic; does not promote profiles or establish a commercial boost. */
final class SyntheticBoostFixtures
{
    public function create(User $user, string $key): int
    {
        $this->authorize($user);
        Validator::make(['key' => $key], ['key' => ['required', 'uuid']])->validate();
        $key = strtolower($key);

        return DB::transaction(function () use ($user, $key) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $existing = DB::table('synthetic_boosts')->where('user_id', $user->id)->where('fixture_key', $key)->value('id');
            if ($existing !== null) {
                return (int) $existing;
            }
            $cost = config('synthetic_boost.fixture_cost');
            $minutes = config('synthetic_boost.fixture_minutes');
            abort_unless(is_int($cost) && $cost > 0 && $cost <= 1000000 && is_int($minutes) && $minutes > 0 && $minutes <= 525600, 503);
            if (DB::table('synthetic_credit_entries')->where('user_id', $user->id)->where('fixture_key', $key)->exists()) {
                throw new DomainException('Fixture key already belongs to another ledger entry.');
            }
            app(SyntheticCreditLedger::class)->record($user, -$cost, $key);
            $entry = DB::table('synthetic_credit_entries')->where('user_id', $user->id)->where('fixture_key', $key)->value('id');
            $start = now();

            return DB::table('synthetic_boosts')->insertGetId(['user_id' => $user->id, 'credit_entry_id' => $entry, 'fixture_key' => $key, 'fixture_cost' => $cost, 'starts_at' => $start, 'expires_at' => $start->copy()->addMinutes($minutes)]);
        });
    }

    public function active(User $user, int $id): bool
    {
        $this->authorize($user);

        return DB::table('synthetic_boosts')->where('id', $id)->where('user_id', $user->id)->where('starts_at', '<=', now())->where('expires_at', '>', now())->exists();
    }

    private function authorize(User $user): void
    {
        abort_unless(app()->environment('testing') && app(SyntheticDiscoveryPolicy::class)->view($user), 403);
    }
}
