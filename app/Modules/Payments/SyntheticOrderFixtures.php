<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use App\Modules\Discovery\SyntheticInteractionPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Automated test fixtures only. Never use to create a real order or payment. */
final class SyntheticOrderFixtures
{
    public function create(User $user, int $matchId, mixed $amountMinor, mixed $currency, mixed $key): int
    {
        abort_unless(app()->environment('testing') && app(SyntheticDiscoveryPolicy::class)->view($user), 403);
        $data = Validator::make(['amount' => $amountMinor, 'currency' => $currency, 'key' => $key], [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'key' => ['required', 'uuid'],
        ])->validate();
        $match = DB::table('synthetic_matches as match')->join('synthetic_match_requests as request', 'request.id', '=', 'match.request_id')
            ->where('match.id', $matchId)->where('match.user_id', $user->id)
            ->whereColumn('request.user_id', 'match.user_id')->whereColumn('request.fixture_id', 'match.fixture_id')
            ->where('request.status', 'accepted')->first(['match.fixture_id']);
        abort_if($match === null || ! app(SyntheticInteractionPolicy::class)->access($user, $match->fixture_id), 403);

        return DB::table('synthetic_payment_orders')->insertGetId([
            'user_id' => $user->id, 'match_id' => $matchId, 'amount_minor' => $data['amount'], 'currency' => $data['currency'],
            'idempotency_key' => $data['key'], 'fixture_state' => 'fixture_only', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
