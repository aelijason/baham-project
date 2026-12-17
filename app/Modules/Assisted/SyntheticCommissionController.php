<?php

namespace App\Modules\Assisted;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Fictional administrator simulation; not earnings, approval or payout. */
final class SyntheticCommissionController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $assignments = DB::table('synthetic_assisted_assignments as a')->join('synthetic_assisted_agents as g', 'g.fixture', '=', 'a.agent_fixture')->where('g.approved', true)->get(['a.client_fixture', 'a.agent_fixture']);
        $commissions = DB::table('synthetic_commissions')->orderByDesc('id')->paginate(10);

        return response()->view('assisted.commissions', compact('assignments', 'commissions'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['client' => ['required', Rule::in(['client_a', 'client_b'])], 'milestone' => ['required', Rule::in(['milestone_a', 'milestone_b'])], 'amount' => ['required', 'integer', 'min:1', 'max:1000000000']]);
        DB::transaction(function () use ($request, $data) {
            $assignment = DB::table('synthetic_assisted_assignments')->where('client_fixture', $data['client'])->lockForUpdate()->first();
            abort_unless($assignment, 403);
            $agent = DB::table('synthetic_assisted_agents')->where('fixture', $assignment->agent_fixture)->lockForUpdate()->first();
            abort_unless($agent && $agent->approved, 403);
            $existing = DB::table('synthetic_commissions')->where('client_fixture', $data['client'])->where('milestone_fixture', $data['milestone'])->first();
            if ($existing) {
                if ((int) $existing->amount !== (int) $data['amount'] || $existing->agent_fixture !== $assignment->agent_fixture) {
                    throw ValidationException::withMessages(['milestone' => __('commission_preview.conflict')]);
                }

                return;
            }
            $id = DB::table('synthetic_commissions')->insertGetId(['client_fixture' => $data['client'], 'agent_fixture' => $assignment->agent_fixture, 'milestone_fixture' => $data['milestone'], 'amount' => $data['amount'], 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_commission_events')->insert(['commission_id' => $id, 'actor_id' => $request->user()->id, 'state' => 'pending', 'created_at' => now()]);
        });

        return to_route('commission-preview.index')->with('status', __('commission_preview.saved'));
    }

    public function transition(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['state' => ['required', Rule::in(['cleared', 'reversed'])]]);
        DB::transaction(function () use ($request, $id, $data) {
            $fixture = DB::table('synthetic_commissions')->where('id', $id)->value('agent_fixture');
            abort_unless($fixture, 404);
            DB::table('synthetic_assisted_agents')->where('fixture', $fixture)->lockForUpdate()->firstOrFail();
            $item = DB::table('synthetic_commissions')->where('id', $id)->lockForUpdate()->first();
            abort_unless($item, 404);
            if ($item->state === $data['state']) {
                return;
            }
            abort_unless(in_array($item->state, ['pending', 'cleared'], true) && ! ($item->state === 'cleared' && $data['state'] === 'cleared'), 403);
            if ($data['state'] === 'cleared') {
                $request->validate(['test_payment' => ['accepted'], 'test_work' => ['accepted']]);
            }
            if ($item->state === 'cleared' && $data['state'] === 'reversed' && SyntheticWithdrawalController::available($fixture) < $item->amount) {
                throw ValidationException::withMessages(['state' => __('withdrawal_preview.reserved')]);
            }
            DB::table('synthetic_commissions')->where('id', $id)->update(['state' => $data['state'], 'updated_at' => now()]);
            DB::table('synthetic_commission_events')->insert(['commission_id' => $id, 'actor_id' => $request->user()->id, 'state' => $data['state'], 'created_at' => now()]);
        });

        return to_route('commission-preview.index')->with('status', __('commission_preview.saved'));
    }
}
