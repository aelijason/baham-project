<?php

namespace App\Modules\Assisted;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Local preview: all parties and requests are fictional. */
final class SyntheticServiceProgressController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $assignments = DB::table('synthetic_assisted_assignments')->get();
        $requests = DB::table('synthetic_agent_change_requests')->get()->keyBy('client_fixture');
        $counts = DB::table('synthetic_assisted_proposals')->select('client_fixture', 'status', DB::raw('COUNT(*) as total'))->groupBy('client_fixture', 'status')->get()->groupBy('client_fixture');

        return response()->view('assisted.progress', compact('assignments', 'requests', 'counts'))->header('Cache-Control', 'private, no-store');
    }

    public function requestChange(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['client' => ['required', Rule::in(['client_a', 'client_b'])]]);
        DB::transaction(function () use ($request, $data) {
            $assignment = DB::table('synthetic_assisted_assignments')->where('client_fixture', $data['client'])->lockForUpdate()->first();
            abort_unless($assignment, 403);
            $exists = DB::table('synthetic_agent_change_requests')->where('client_fixture', $data['client'])->exists();
            if ($exists) {
                return;
            }
            DB::table('synthetic_agent_change_requests')->insert(['client_fixture' => $data['client'], 'agent_fixture' => $assignment->agent_fixture, 'created_at' => now()]);
            DB::table('synthetic_agent_change_events')->insert(['actor_id' => $request->user()->id, 'client_fixture' => $data['client'], 'agent_fixture' => $assignment->agent_fixture, 'action' => 'requested', 'created_at' => now()]);
        });

        return to_route('assisted-preview.progress')->with('status', __('assisted_preview.saved'));
    }

    public function clearChange(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['client' => ['required', Rule::in(['client_a', 'client_b'])]]);
        DB::transaction(function () use ($request, $data) {
            $assignment = DB::table('synthetic_assisted_assignments')->where('client_fixture', $data['client'])->lockForUpdate()->first();
            abort_unless($assignment, 403);
            $change = DB::table('synthetic_agent_change_requests')->where('client_fixture', $data['client'])->lockForUpdate()->first();
            if (! $change) {
                return;
            }
            DB::table('synthetic_agent_change_requests')->where('client_fixture', $data['client'])->delete();
            DB::table('synthetic_agent_change_events')->insert(['actor_id' => $request->user()->id, 'client_fixture' => $data['client'], 'agent_fixture' => $change->agent_fixture, 'action' => 'cleared', 'created_at' => now()]);
        });

        return to_route('assisted-preview.progress')->with('status', __('assisted_preview.saved'));
    }
}
