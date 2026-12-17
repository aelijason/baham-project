<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SyntheticPaymentMethodsController extends Controller
{
    private const METHODS = ['bank_transfer', 'easypaisa', 'jazzcash', 'nayapay'];

    public function admin(Request $request): View
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);

        return view('payments.methods', ['admin' => true, 'methods' => $this->methods()]);
    }

    public function member(Request $request): View
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Member), 403);

        return view('payments.methods', ['admin' => false, 'methods' => $this->methods()]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
        $data = $request->validate(['method' => ['required', Rule::in(self::METHODS)], 'enabled' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $data) {
            $enabled = (string) $data['enabled'] === '1';
            DB::table('synthetic_payment_methods')->updateOrInsert(['method' => $data['method']], ['enabled' => $enabled, 'updated_at' => now(), 'created_at' => now()]);
            DB::table('synthetic_payment_method_events')->insert(['actor_id' => $request->user()->id, 'method' => $data['method'], 'enabled' => $enabled, 'created_at' => now()]);
        });

        return to_route('payments.preview.admin')->with('status', __('payments.saved'));
    }

    private function methods(): array
    {
        $enabled = DB::table('synthetic_payment_methods')->where('enabled', true)->pluck('method')->all();

        return array_map(fn ($method) => in_array($method, $enabled, true), array_combine(self::METHODS, self::METHODS));
    }
}
