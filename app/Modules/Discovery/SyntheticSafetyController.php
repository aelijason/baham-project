<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SyntheticSafetyController extends Controller
{
    public function block(Request $request, int $fixture)
    {
        DB::transaction(function () use ($request, $fixture): void {
            $user = $request->user();
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            Gate::authorize('interact-synthetic-discovery', $fixture);
            DB::table('synthetic_account_blocks')->insertOrIgnore(['user_id' => $user->id, 'fixture_id' => $fixture, 'created_at' => now()]);
        });

        return to_route('discovery.blocked');
    }

    public function blocked(Request $request)
    {
        Gate::authorize('view-synthetic-discovery');
        $blocks = DB::table('synthetic_account_blocks as blocks')->join('discovery_fixtures as fixture', 'fixture.id', '=', 'blocks.fixture_id')
            ->where('blocks.user_id', $request->user()->id)->where('fixture.fixture_group', 'demo-v1')
            ->orderBy('blocks.id')->get(['fixture.id', 'fixture.display_name']);

        return response()->view('discovery.blocked', compact('blocks'))->header('Cache-Control', 'private, no-store');
    }

    public function unblock(Request $request, int $fixture)
    {
        Gate::authorize('view-synthetic-discovery');
        DB::transaction(function () use ($request, $fixture): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            DB::table('synthetic_account_blocks')->where('user_id', $request->user()->id)->where('fixture_id', $fixture)->delete();
        });

        return to_route('discovery.blocked');
    }

    public function report(Request $request, int $fixture)
    {
        Gate::authorize('interact-synthetic-discovery', $fixture);
        $input = $request->validate(['reason' => ['required', 'in:test_safety,test_other']]);
        DB::transaction(function () use ($request, $fixture, $input): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            Gate::authorize('interact-synthetic-discovery', $fixture);
            DB::table('synthetic_fixture_reports')->insert(['user_id' => $request->user()->id, 'fixture_id' => $fixture, 'reason' => $input['reason'], 'created_at' => now()]);
        });

        return to_route('discovery.example', ['fixture' => $fixture])->with('toast', __('discovery.report_saved'));
    }

    public function notifications(Request $request)
    {
        Gate::authorize('view-synthetic-discovery');
        $events = DB::table('synthetic_request_notifications')->where('user_id', $request->user()->id)
            ->orderByDesc('id')->paginate(20, ['id', 'event', 'created_at', 'read_at']);

        return response()->view('discovery.notifications', compact('events'))->header('Cache-Control', 'private, no-store');
    }

    public function markRead(Request $request, int $notification)
    {
        Gate::authorize('view-synthetic-discovery');
        $events = DB::table('synthetic_request_notifications')->where('user_id', $request->user()->id)->where('id', $notification);
        abort_unless((clone $events)->exists(), 404);
        $events->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('discovery.notifications');
    }
}
