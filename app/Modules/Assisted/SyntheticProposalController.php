<?php

namespace App\Modules\Assisted;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** An administrator simulates all fictional parties. No real consent or proposal is recorded. */
final class SyntheticProposalController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $assignments = DB::table('synthetic_assisted_assignments as a')->join('synthetic_assisted_agents as g', 'g.fixture', '=', 'a.agent_fixture')->where('g.approved', true)->get(['a.client_fixture', 'a.agent_fixture']);
        $consents = DB::table('synthetic_assisted_candidate_consents')->get()->keyBy(fn ($item) => $item->client_fixture.':'.$item->candidate_fixture);
        $proposals = DB::table('synthetic_assisted_proposals')->get()->keyBy(fn ($item) => $item->client_fixture.':'.$item->candidate_fixture);

        return response()->view('assisted.proposals', compact('assignments', 'consents', 'proposals'))->header('Cache-Control', 'private, no-store');
    }

    private function validatePair(Request $request): array
    {
        return $request->validate(['client' => ['required', Rule::in(['client_a', 'client_b'])], 'candidate' => ['required', Rule::in(['candidate_a', 'candidate_b'])]]);
    }

    private function assignment(string $client): object
    {
        $assignment = DB::table('synthetic_assisted_assignments')->where('client_fixture', $client)->lockForUpdate()->first();
        abort_unless($assignment, 403);
        $agent = DB::table('synthetic_assisted_agents')->where('fixture', $assignment->agent_fixture)->lockForUpdate()->first();
        abort_unless($agent && $agent->approved, 403);

        return $assignment;
    }

    private function event(Request $request, array $data, string $action): void
    {
        DB::table('synthetic_assisted_proposal_events')->insert(['actor_id' => $request->user()->id, 'client_fixture' => $data['client'], 'candidate_fixture' => $data['candidate'], 'action' => $action, 'created_at' => now()]);
    }

    public function consent(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = array_merge($this->validatePair($request), $request->validate(['allowed' => ['required', 'in:0,1']]));
        DB::transaction(function () use ($request, $data) {
            $this->assignment($data['client']);
            $allowed = (string) $data['allowed'] === '1';
            DB::table('synthetic_assisted_candidate_consents')->upsert([['client_fixture' => $data['client'], 'candidate_fixture' => $data['candidate'], 'allowed' => $allowed]], ['client_fixture', 'candidate_fixture'], ['allowed']);
            $this->event($request, $data, $allowed ? 'consent_simulated' : 'consent_withdrawn');
        });

        return to_route('assisted-preview.proposals')->with('status', __('assisted_preview.saved'));
    }

    public function submit(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $this->validatePair($request);
        DB::transaction(function () use ($request, $data) {
            $assignment = $this->assignment($data['client']);
            $consent = DB::table('synthetic_assisted_candidate_consents')->where('client_fixture', $data['client'])->where('candidate_fixture', $data['candidate'])->lockForUpdate()->first();
            abort_unless($consent && $consent->allowed, 403);
            if (DB::table('synthetic_assisted_proposals')->where('client_fixture', $data['client'])->where('candidate_fixture', $data['candidate'])->exists()) {
                return;
            }
            DB::table('synthetic_assisted_proposals')->insert(['client_fixture' => $data['client'], 'agent_fixture' => $assignment->agent_fixture, 'candidate_fixture' => $data['candidate'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $this->event($request, $data, 'submitted');
        });

        return to_route('assisted-preview.proposals')->with('status', __('assisted_preview.saved'));
    }

    public function decide(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = array_merge($this->validatePair($request), $request->validate(['decision' => ['required', Rule::in(['accepted', 'declined'])]]));
        DB::transaction(function () use ($request, $data) {
            $assignment = $this->assignment($data['client']);
            $consent = DB::table('synthetic_assisted_candidate_consents')->where('client_fixture', $data['client'])->where('candidate_fixture', $data['candidate'])->lockForUpdate()->first();
            abort_unless($consent && $consent->allowed, 403);
            $proposal = DB::table('synthetic_assisted_proposals')->where('client_fixture', $data['client'])->where('candidate_fixture', $data['candidate'])->lockForUpdate()->first();
            abort_unless($proposal && $proposal->status === 'pending' && $proposal->agent_fixture === $assignment->agent_fixture, 403);
            DB::table('synthetic_assisted_proposals')->where('id', $proposal->id)->update(['status' => $data['decision'], 'updated_at' => now()]);
            $this->event($request, $data, $data['decision']);
        });

        return to_route('assisted-preview.proposals')->with('status', __('assisted_preview.saved'));
    }
}
