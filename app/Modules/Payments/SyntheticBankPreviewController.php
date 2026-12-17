<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use App\Modules\Discovery\SyntheticInteractionPolicy;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SyntheticBankPreviewController extends Controller
{
    private function member(Request $request): void
    {
        abort_unless(app(SyntheticDiscoveryPolicy::class)->view($request->user()), 403);
    }

    private function admin(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
    }

    public function show(Request $request, int $match)
    {
        $this->member($request);
        $this->eligible($request, $match);
        $order = DB::table('synthetic_bank_preview_orders as p')->join('synthetic_bank_transfer_references as r', 'r.order_id', '=', 'p.order_id')
            ->where('p.match_id', $match)->first(['r.reference']);
        $simulation = DB::table('synthetic_payment_simulations')->where('match_id', $match)->first();

        return response()->view('payments.bank-member', compact('match', 'order', 'simulation'))->header('Cache-Control', 'private, no-store');
    }

    public function simulate(Request $request, int $match)
    {
        $this->member($request);
        $data = $request->validate(['person' => ['required', 'in:viewer,example'], 'value' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $match, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $this->eligible($request, $match);
            abort_unless(DB::table('synthetic_bank_preview_orders')->where('match_id', $match)->exists(), 403);
            DB::table('synthetic_payment_simulations')->insertOrIgnore(['match_id' => $match, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_payment_simulations')->where('match_id', $match)->update([$data['person'].'_simulated' => (string) $data['value'] === '1', 'updated_at' => now()]);
        });

        return to_route('bank-preview.member', $match);
    }

    private function eligible(Request $request, int $match): void
    {
        $row = DB::table('synthetic_matches as m')->join('synthetic_match_requests as r', 'r.id', '=', 'm.request_id')
            ->where('m.id', $match)->where('m.user_id', $request->user()->id)
            ->whereColumn('r.user_id', 'm.user_id')->whereColumn('r.fixture_id', 'm.fixture_id')->where('r.status', 'accepted')->first(['m.fixture_id']);
        abort_unless($row && app(SyntheticInteractionPolicy::class)->access($request->user(), $row->fixture_id), 403);
    }

    public function create(Request $request, int $match)
    {
        $this->member($request);
        DB::transaction(function () use ($request, $match) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $this->eligible($request, $match);
            if (DB::table('synthetic_bank_preview_orders')->where('match_id', $match)->exists()) {
                return;
            }
            $order = DB::table('synthetic_payment_orders')->insertGetId(['user_id' => $request->user()->id, 'match_id' => $match, 'amount_minor' => 1234, 'currency' => 'TST', 'idempotency_key' => (string) Str::uuid(), 'fixture_state' => 'fixture_only', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_bank_preview_orders')->insert(['match_id' => $match, 'order_id' => $order]);
            DB::table('synthetic_bank_transfer_references')->insert(['order_id' => $order, 'reference' => (string) Str::uuid(), 'created_at' => now()]);
        });

        return to_route('bank-preview.member', $match);
    }

    public function queue(Request $request)
    {
        $this->admin($request);
        $orders = DB::table('synthetic_bank_preview_orders as p')->join('synthetic_bank_transfer_references as r', 'r.order_id', '=', 'p.order_id')
            ->orderByDesc('p.order_id')->paginate(20, ['r.reference']);

        return response()->view('payments.bank-admin', compact('orders'))->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request)
    {
        $this->admin($request);
        $data = $request->validate(['reference' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1', 'max:1000000000'], 'currency' => ['required', 'in:TST']]);
        DB::transaction(function () use ($request, $data) {
            $record = DB::table('synthetic_bank_preview_orders as p')->join('synthetic_bank_transfer_references as r', 'r.order_id', '=', 'p.order_id')
                ->join('synthetic_payment_orders as o', 'o.id', '=', 'p.order_id')->where('r.reference', strtolower($data['reference']))
                ->lockForUpdate()->first(['r.id', 'o.amount_minor', 'o.currency']);
            abort_unless($record, 404);
            $outcome = (int) $record->amount_minor === (int) $data['amount'] && $record->currency === $data['currency'] ? 'fixture_match' : 'fixture_mismatch';
            DB::table('synthetic_bank_transfer_reviews')->insert(['reference_id' => $record->id, 'reviewer_id' => $request->user()->id, 'outcome' => $outcome, 'created_at' => now()]);
            session()->flash('test_outcome', $outcome);
        });

        return to_route('bank-preview.admin');
    }
}
