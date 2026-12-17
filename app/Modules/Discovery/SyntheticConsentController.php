<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SyntheticConsentController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app(SyntheticDiscoveryPolicy::class)->view($request->user()), 403);
        $matches = DB::table('synthetic_matches as m')->join('discovery_fixtures as f', 'f.id', '=', 'm.fixture_id')
            ->where('m.user_id', $request->user()->id)->orderBy('m.id')->get(['m.id', 'f.display_name']);

        return response()->view('discovery.consent-index', ['matches' => $matches])->header('Cache-Control', 'private, no-store');
    }

    private function ownedMatch(Request $request, int $match): object
    {
        abort_unless(app(SyntheticDiscoveryPolicy::class)->view($request->user()), 403);
        $record = DB::table('synthetic_matches as m')->join('synthetic_match_requests as r', 'r.id', '=', 'm.request_id')
            ->where('m.id', $match)->where('m.user_id', $request->user()->id)
            ->whereColumn('r.user_id', 'm.user_id')->whereColumn('r.fixture_id', 'm.fixture_id')
            ->first(['m.fixture_id', 'r.status']);
        abort_unless($record, 403);

        return $record;
    }

    public function show(Request $request, int $match)
    {
        $this->ownedMatch($request, $match);
        $consent = DB::table('synthetic_disclosure_consents')->where('match_id', $match)->first();

        return response()->view('discovery.consent', ['match' => $match, 'consent' => $consent])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $match)
    {
        $data = $request->validate(['kind' => ['required', 'in:contact,photo'], 'allowed' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $match, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $record = $this->ownedMatch($request, $match);
            $allowed = (string) $data['allowed'] === '1';
            if ($allowed) {
                abort_unless($record->status === 'accepted' && app(SyntheticInteractionPolicy::class)->access($request->user(), $record->fixture_id), 403);
            }
            $column = 'viewer_'.$data['kind'];
            DB::table('synthetic_disclosure_consents')->insertOrIgnore(['match_id' => $match]);
            $existing = DB::table('synthetic_disclosure_consents')->where('match_id', $match)->lockForUpdate()->first();
            if ((bool) $existing->{$column} !== $allowed) {
                DB::table('synthetic_disclosure_consents')->where('match_id', $match)->update([$column => $allowed]);
                DB::table('synthetic_consent_events')->insert(['match_id' => $match, 'actor_id' => $request->user()->id, 'kind' => $data['kind'], 'allowed' => $allowed, 'created_at' => now()]);
            }
        });

        return to_route('discovery.consent', $match)->with('toast', __('consent.saved'));
    }
}
