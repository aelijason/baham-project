<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Automated testing only; these snapshots are not orders or payment evidence. */
final class SyntheticRegionalOrderFixtures
{
    public function create(User $user, string $region, string $currency, string $key): int
    {
        abort_unless(app()->environment('testing') && app(SyntheticDiscoveryPolicy::class)->view($user), 403);
        Validator::make(compact('region', 'currency', 'key'), [
            'region' => ['required', Rule::in(['example_a', 'example_b'])],
            'currency' => ['required', Rule::in(['XTS', 'ZZZ'])], 'key' => ['required', 'uuid'],
        ])->validate();
        $key = strtolower($key);

        return DB::transaction(function () use ($user, $region, $currency, $key) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $existing = DB::table('synthetic_regional_order_snapshots')->where('user_id', $user->id)->where('fixture_key', $key)->first();
            if ($existing) {
                if ($existing->region !== $region || $existing->currency !== $currency) {
                    throw new DomainException('Fixture key has different order details.');
                }

                return (int) $existing->id;
            }
            $price = DB::table('synthetic_regional_prices')->where('region', $region)->lockForUpdate()->first();
            if (! $price || $price->currency !== $currency) {
                throw new DomainException('Test price is missing or currency does not match.');
            }

            return DB::table('synthetic_regional_order_snapshots')->insertGetId(['user_id' => $user->id, 'region' => $region, 'currency' => $currency, 'amount_minor' => app(SyntheticRegionalDiscount::class)->amount($price), 'fixture_key' => $key, 'created_at' => now()]);
        });
    }
}
