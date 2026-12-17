<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SyntheticFinanceOverviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
        DB::table('synthetic_admin_overview_events')->insert(['actor_id' => $request->user()->id, 'section' => 'finance', 'created_at' => now()]);
        $orders = DB::table('synthetic_payment_orders as o')->join('users as u', 'u.id', '=', 'o.user_id')
            ->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->orderByDesc('o.id')
            ->paginate(10, ['o.id', 'o.amount_minor', 'o.currency', 'o.fixture_state'], 'orders_page');
        $payments = DB::table('synthetic_payment_records as p')->join('synthetic_payment_orders as o', 'o.id', '=', 'p.order_id')->join('users as u', 'u.id', '=', 'o.user_id')
            ->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->orderByDesc('p.id')
            ->paginate(10, ['p.id', 'p.amount_minor', 'p.currency', 'p.fixture_state'], 'payments_page');
        $refunds = DB::table('synthetic_refund_records as r')->join('synthetic_payment_records as p', 'p.id', '=', 'r.payment_id')->join('synthetic_payment_orders as o', 'o.id', '=', 'p.order_id')->join('users as u', 'u.id', '=', 'o.user_id')
            ->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->orderByDesc('r.id')
            ->paginate(10, ['r.id', 'r.amount_minor', 'r.currency', 'r.fixture_state'], 'refunds_page');
        $regionalOrders = DB::table('synthetic_regional_order_snapshots as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->orderByDesc('s.id')
            ->paginate(10, ['s.id', 's.region', 's.currency', 's.amount_minor'], 'regional_page');

        return response()->view('payments.finance-overview', compact('orders', 'payments', 'refunds', 'regionalOrders'))->header('Cache-Control', 'private, no-store');
    }
}
