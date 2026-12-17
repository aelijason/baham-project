<?php

namespace App\Modules\Assisted;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SyntheticAssistedController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $agents = DB::table('synthetic_assisted_agents')->get()->keyBy('fixture');
        $assignments = DB::table('synthetic_assisted_assignments')->get()->keyBy('client_fixture');

        return response()->view('assisted.preview', compact('agents', 'assignments'))->header('Cache-Control', 'private, no-store');
    }

    public function approval(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['agent' => ['required', Rule::in(['agent_a', 'agent_b'])], 'approved' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $data) {
            $approved = (string) $data['approved'] === '1';
            DB::table('synthetic_assisted_agents')->upsert([['fixture' => $data['agent'], 'approved' => $approved, 'created_at' => now(), 'updated_at' => now()]], ['fixture'], ['approved', 'updated_at']);
            DB::table('synthetic_assisted_events')->insert(['actor_id' => $request->user()->id, 'action' => $approved ? 'approved' : 'revoked', 'agent_fixture' => $data['agent'], 'created_at' => now()]);
        });

        return to_route('assisted-preview.index')->with('status', __('assisted_preview.saved'));
    }

    public function assign(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'agent' => ['required', Rule::in(['agent_a', 'agent_b'])],
            'client' => ['required', Rule::in(['client_a', 'client_b'])],
            'package' => ['required', Rule::in(['package_a', 'package_b'])],
        ]);
        DB::transaction(function () use ($request, $data) {
            $agent = DB::table('synthetic_assisted_agents')->where('fixture', $data['agent'])->lockForUpdate()->first();
            if (! $agent || ! $agent->approved) {
                throw ValidationException::withMessages(['agent' => __('assisted_preview.must_approve')]);
            }
            DB::table('synthetic_assisted_assignments')->upsert([['client_fixture' => $data['client'], 'agent_fixture' => $data['agent'], 'package_fixture' => $data['package'], 'created_at' => now(), 'updated_at' => now()]], ['client_fixture'], ['agent_fixture', 'package_fixture', 'updated_at']);
            DB::table('synthetic_assisted_events')->insert(['actor_id' => $request->user()->id, 'action' => 'assigned', 'agent_fixture' => $data['agent'], 'client_fixture' => $data['client'], 'package_fixture' => $data['package'], 'created_at' => now()]);
        });

        return to_route('assisted-preview.index')->with('status', __('assisted_preview.saved'));
    }
}
