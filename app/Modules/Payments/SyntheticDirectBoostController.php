<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SyntheticDirectBoostController extends Controller
{
    private function authorizeMember(Request $request): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Member), 403);
    }

    public function show(Request $request)
    {
        $this->authorizeMember($request);
        $fixture = DB::table('synthetic_direct_boost_previews')->where('user_id', $request->user()->id)
            ->where('starts_at', '<=', now())->where('expires_at', '>', now())->orderByDesc('id')->first();

        return response()->view('payments.direct-boost', ['fixture' => $fixture, 'key' => (string) Str::uuid()])->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        $this->authorizeMember($request);
        $fixtures = DB::table('synthetic_direct_boost_previews')->where('user_id', $request->user()->id)
            ->orderByDesc('id')->paginate(10, ['id', 'starts_at', 'expires_at']);

        return response()->view('payments.direct-boost-history', ['fixtures' => $fixtures, 'checkedAt' => now()])->header('Cache-Control', 'private, no-store');
    }

    public function simulate(Request $request)
    {
        $this->authorizeMember($request);
        $data = $request->validate(['key' => ['required', 'uuid']]);
        DB::transaction(function () use ($request, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $start = now();
            DB::table('synthetic_direct_boost_previews')->insertOrIgnore(['user_id' => $request->user()->id, 'fixture_key' => strtolower($data['key']), 'starts_at' => $start, 'expires_at' => $start->copy()->addDays(7)]);
        });

        return to_route('direct-boost.preview')->with('status', __('boost_preview.saved'));
    }
}
