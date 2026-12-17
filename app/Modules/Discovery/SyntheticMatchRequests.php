<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Test account to fictional fixture only; decisions simulate a fictional recipient. */
final class SyntheticMatchRequests
{
    public function send(User $user, int $fixture, CarbonInterface $expiresAt): bool
    {
        Gate::forUser($user)->authorize('interact-synthetic-discovery', $fixture);
        abort_unless($expiresAt->isFuture(), 422);

        return DB::transaction(function () use ($user, $fixture, $expiresAt): bool {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            Gate::forUser($user)->authorize('interact-synthetic-discovery', $fixture);
            if (DB::table('synthetic_match_requests')->where('user_id', $user->id)->where('fixture_id', $fixture)->exists()) {
                return false;
            }
            $requestId = DB::table('synthetic_match_requests')->insertGetId([
                'user_id' => $user->id, 'fixture_id' => $fixture, 'status' => 'pending',
                'expires_at' => $expiresAt, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('synthetic_request_notifications')->insert(['user_id' => $user->id, 'request_id' => $requestId, 'event' => 'sent', 'created_at' => now()]);

            return true;
        });
    }

    public function decide(User $user, int $fixture, string $decision): string
    {
        Gate::forUser($user)->authorize('interact-synthetic-discovery', $fixture);
        abort_unless(in_array($decision, ['accepted', 'declined', 'cancelled'], true), 422);

        return DB::transaction(function () use ($user, $fixture, $decision): string {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            Gate::forUser($user)->authorize('interact-synthetic-discovery', $fixture);
            $request = DB::table('synthetic_match_requests')->where('user_id', $user->id)->where('fixture_id', $fixture)->lockForUpdate()->first();
            abort_if($request === null, 404);
            if ($request->status !== 'pending') {
                return $request->status;
            }
            if (now()->greaterThanOrEqualTo($request->expires_at)) {
                DB::table('synthetic_match_requests')->where('id', $request->id)->update(['status' => 'expired', 'updated_at' => now()]);

                return 'expired';
            }
            DB::table('synthetic_match_requests')->where('id', $request->id)->update(['status' => $decision, 'updated_at' => now()]);
            if ($decision === 'accepted') {
                DB::table('synthetic_matches')->insert([
                    'user_id' => $user->id, 'fixture_id' => $fixture, 'request_id' => $request->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('synthetic_request_notifications')->insert(['user_id' => $user->id, 'request_id' => $request->id, 'event' => $decision, 'created_at' => now()]);

            return $decision;
        }, 3);
    }
}
