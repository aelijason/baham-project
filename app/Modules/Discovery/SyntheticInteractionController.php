<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SyntheticInteractionController extends Controller
{
    public function show(Request $request, int $fixture)
    {
        Gate::authorize('interact-synthetic-discovery', $fixture);
        $profile = DB::table('discovery_fixtures')->where('id', $fixture)->first(['id', 'display_name', 'age']);
        abort_if($profile === null, 404);
        $liked = DB::table('synthetic_discovery_likes')->where('user_id', $request->user()->id)->where('fixture_id', $fixture)->exists();
        $matchRequest = DB::table('synthetic_match_requests')->where('user_id', $request->user()->id)->where('fixture_id', $fixture)->first(['status', 'expires_at']);
        $requestStatus = $matchRequest?->status;
        if ($requestStatus === 'pending' && now()->greaterThanOrEqualTo($matchRequest->expires_at)) {
            $requestStatus = 'expired';
        }
        $matchId = $requestStatus === 'accepted' ? DB::table('synthetic_matches')->where('user_id', $request->user()->id)->where('fixture_id', $fixture)->value('id') : null;

        return response()->view('discovery.example', compact('profile', 'liked', 'requestStatus', 'matchRequest', 'matchId'))->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, int $fixture)
    {
        DB::transaction(function () use ($request, $fixture): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            Gate::authorize('interact-synthetic-discovery', $fixture);
            DB::table('synthetic_discovery_views')->insert(['user_id' => $request->user()->id, 'fixture_id' => $fixture, 'created_at' => now()]);
        });

        return to_route('discovery.example', ['fixture' => $fixture]);
    }

    public function like(Request $request, int $fixture)
    {
        DB::transaction(function () use ($request, $fixture): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            Gate::authorize('interact-synthetic-discovery', $fixture);
            DB::table('synthetic_discovery_likes')->insertOrIgnore(['user_id' => $request->user()->id, 'fixture_id' => $fixture, 'created_at' => now()]);
        });

        return to_route('discovery.example', ['fixture' => $fixture]);
    }

    public function sendRequest(Request $request, int $fixture, SyntheticMatchRequests $service)
    {
        $days = config('synthetic_discovery.request_expiry_days');
        abort_unless(is_int($days) && $days > 0, 503);
        $service->send($request->user(), $fixture, now()->addDays($days));

        return to_route('discovery.example', ['fixture' => $fixture]);
    }

    public function decideRequest(Request $request, int $fixture, SyntheticMatchRequests $service)
    {
        $input = $request->validate(['decision' => ['required', 'in:accepted,declined,cancelled']]);
        $service->decide($request->user(), $fixture, $input['decision']);

        return to_route('discovery.example', ['fixture' => $fixture]);
    }
}
