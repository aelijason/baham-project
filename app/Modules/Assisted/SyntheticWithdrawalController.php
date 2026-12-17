<?php

namespace App\Modules\Assisted;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SyntheticWithdrawalController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public static function available(string $agent): int
    {
        $cleared = DB::table('synthetic_commissions')->where('agent_fixture', $agent)->where('state', 'cleared')->sum('amount');
        $reserved = DB::table('synthetic_withdrawals')->where('agent_fixture', $agent)->whereIn('state', ['pending', 'approved', 'paid'])->sum('amount');

        return (int) $cleared - (int) $reserved;
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $agents = DB::table('synthetic_assisted_agents')->get()->map(fn ($agent) => (object) ['fixture' => $agent->fixture, 'available' => self::available($agent->fixture), 'key' => (string) Str::uuid()]);
        $withdrawals = DB::table('synthetic_withdrawals')->orderByDesc('id')->paginate(10);

        return response()->view('assisted.withdrawals', compact('agents', 'withdrawals'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['agent' => ['required', Rule::in(['agent_a', 'agent_b'])], 'amount' => ['required', 'integer', 'min:1', 'max:1000000000'], 'key' => ['required', 'uuid']]);
        DB::transaction(function () use ($request, $data) {
            $agent = DB::table('synthetic_assisted_agents')->where('fixture', $data['agent'])->lockForUpdate()->first();
            abort_unless($agent, 403);
            $existing = DB::table('synthetic_withdrawals')->where('request_key', $data['key'])->first();
            if ($existing) {
                if ($existing->agent_fixture !== $data['agent'] || (int) $existing->amount !== (int) $data['amount']) {
                    throw ValidationException::withMessages(['key' => __('withdrawal_preview.conflict')]);
                }

                return;
            }
            if (self::available($data['agent']) < (int) $data['amount']) {
                throw ValidationException::withMessages(['amount' => __('withdrawal_preview.insufficient')]);
            }
            $id = DB::table('synthetic_withdrawals')->insertGetId(['agent_fixture' => $data['agent'], 'amount' => $data['amount'], 'request_key' => $data['key'], 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_withdrawal_events')->insert(['withdrawal_id' => $id, 'actor_id' => $request->user()->id, 'state' => 'pending', 'created_at' => now()]);
        });

        return to_route('withdrawal-preview.index')->with('status', __('withdrawal_preview.saved'));
    }

    public function transition(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['state' => ['required', Rule::in(['approved', 'cancelled', 'paid'])]]);
        DB::transaction(function () use ($request, $id, $data) {
            $fixture = DB::table('synthetic_withdrawals')->where('id', $id)->value('agent_fixture');
            abort_unless($fixture, 404);
            DB::table('synthetic_assisted_agents')->where('fixture', $fixture)->lockForUpdate()->firstOrFail();
            $item = DB::table('synthetic_withdrawals')->where('id', $id)->lockForUpdate()->first();
            abort_unless($item, 404);
            if ($item->state === $data['state']) {
                return;
            }
            abort_unless(($item->state === 'pending' && in_array($data['state'], ['approved', 'cancelled'], true)) || ($item->state === 'approved' && $data['state'] === 'paid'), 403);
            $marker = $data['state'] === 'approved' ? 'TEST-'.Str::uuid() : $item->test_marker;
            DB::table('synthetic_withdrawals')->where('id', $id)->update(['state' => $data['state'], 'test_marker' => $marker, 'updated_at' => now()]);
            DB::table('synthetic_withdrawal_events')->insert(['withdrawal_id' => $id, 'actor_id' => $request->user()->id, 'state' => $data['state'], 'created_at' => now()]);
        });

        return to_route('withdrawal-preview.index')->with('status', __('withdrawal_preview.saved'));
    }
}
