<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Automated fixture only: no real credits, purchase, transfer or entitlement. */
final class SyntheticCreditLedger
{
    public function balance(User $user): int
    {
        $this->authorize($user);

        return (int) DB::table('synthetic_credit_entries')->where('user_id', $user->id)->sum('delta');
    }

    public function record(User $user, int $delta, string $key): int
    {
        $this->authorize($user);
        Validator::make(['delta' => $delta, 'key' => $key], [
            'delta' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'], 'key' => ['required', 'uuid'],
        ])->validate();
        $key = strtolower($key);

        return DB::transaction(function () use ($user, $delta, $key) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $existing = DB::table('synthetic_credit_entries')->where('user_id', $user->id)->where('fixture_key', $key)->first();
            if ($existing && (int) $existing->delta !== $delta) {
                throw new DomainException('Fixture key already used with a different amount.');
            }
            $balance = $this->balance($user);
            if ($existing) {
                return $balance;
            }
            $newBalance = $balance + $delta;
            if ($newBalance < 0 || $newBalance > 1000000) {
                throw new DomainException('Fixture balance is outside the test bounds.');
            }
            DB::table('synthetic_credit_entries')->insert(['user_id' => $user->id, 'delta' => $delta, 'fixture_key' => $key, 'created_at' => now()]);

            return $newBalance;
        });
    }

    private function authorize(User $user): void
    {
        abort_unless(app()->environment('testing') && app(SyntheticDiscoveryPolicy::class)->view($user), 403);
    }
}
