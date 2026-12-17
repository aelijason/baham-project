<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SyntheticRegionalPriceController extends Controller
{
    private function authorizeRole(Request $request, Role $role): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), $role), 403);
    }

    public function admin(Request $request)
    {
        $this->authorizeRole($request, Role::Admin);

        return response()->view('payments.regional-prices', ['admin' => true, 'prices' => $this->prices(), 'discounts' => $this->discounts()])->header('Cache-Control', 'private, no-store');
    }

    public function member(Request $request)
    {
        $this->authorizeRole($request, Role::Member);

        return response()->view('payments.regional-prices', ['admin' => false, 'prices' => $this->prices(), 'discounts' => $this->discounts()])->header('Cache-Control', 'private, no-store');
    }

    public function discount(Request $request)
    {
        $this->authorizeRole($request, Role::Admin);
        $data = $request->validate([
            'region' => ['required', Rule::in(['example_a', 'example_b'])], 'kind' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'integer', 'min:1', 'max:1000000000'], 'enabled' => ['required', 'in:0,1'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $price = DB::table('synthetic_regional_prices')->where('region', $data['region'])->lockForUpdate()->first();
            if (! $price || ($data['kind'] === 'percent' && (int) $data['value'] > 100) || ($data['kind'] === 'fixed' && (int) $data['value'] > (int) $price->amount_minor)) {
                throw ValidationException::withMessages(['value' => __('regional_preview.invalid')]);
            }
            $fields = ['kind' => $data['kind'], 'value' => $data['value'], 'currency' => $price->currency, 'enabled' => (string) $data['enabled'] === '1', 'starts_at' => $data['starts_at'] ?? null, 'ends_at' => $data['ends_at'] ?? null];
            DB::table('synthetic_regional_discounts')->upsert([array_merge(['region' => $data['region'], 'created_at' => now(), 'updated_at' => now()], $fields)], ['region'], ['kind', 'value', 'currency', 'enabled', 'starts_at', 'ends_at', 'updated_at']);
            DB::table('synthetic_regional_discount_events')->insert(array_merge(['actor_id' => $request->user()->id, 'region' => $data['region'], 'created_at' => now()], $fields));
        });

        return to_route('regional-preview.admin')->with('status', __('regional_preview.saved'));
    }

    private function discounts()
    {
        return DB::table('synthetic_regional_discounts')->get()->keyBy('region');
    }

    public function update(Request $request)
    {
        $this->authorizeRole($request, Role::Admin);
        $data = $request->validate([
            'region' => ['required', Rule::in(['example_a', 'example_b'])],
            'currency' => ['required', Rule::in(['XTS', 'ZZZ'])],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);
        DB::transaction(function () use ($request, $data) {
            DB::table('synthetic_regional_prices')->upsert([['region' => $data['region'], 'currency' => $data['currency'], 'amount_minor' => $data['amount'], 'created_at' => now(), 'updated_at' => now()]], ['region'], ['currency', 'amount_minor', 'updated_at']);
            DB::table('synthetic_regional_price_events')->insert(['actor_id' => $request->user()->id, 'region' => $data['region'], 'currency' => $data['currency'], 'amount_minor' => $data['amount'], 'created_at' => now()]);
        });

        return to_route('regional-preview.admin')->with('status', __('regional_preview.saved'));
    }

    private function prices()
    {
        return DB::table('synthetic_regional_prices')->whereIn('region', ['example_a', 'example_b'])->orderBy('region')->get();
    }
}
