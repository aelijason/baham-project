<?php

namespace App\Modules\Billing;

use Illuminate\Support\Facades\DB;

final class Subscriptions
{
    /** The highest active plan for a member, or null for the Free membership. */
    public function current(int $userId): ?object
    {
        return DB::table('member_subscriptions')->where('user_id', $userId)
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->get()->sortByDesc(fn ($row) => [MembershipCatalog::rank($row->plan_code), $row->ends_at])->first();
    }

    /** Creates the subscription for an approved order. Called inside the approval transaction. */
    public function activate(object $order): void
    {
        if (DB::table('member_subscriptions')->where('payment_order_id', $order->id)->exists()) {
            return;
        }
        // Same plan renews from the end of the current period; a different plan starts now (provisional default).
        $latestEnd = DB::table('member_subscriptions')->where('user_id', $order->user_id)->where('plan_code', $order->plan_code)
            ->where('ends_at', '>', now())->max('ends_at');
        $starts = $latestEnd ? now()->parse($latestEnd) : now();
        DB::table('member_subscriptions')->insert([
            'user_id' => $order->user_id, 'payment_order_id' => $order->id, 'plan_code' => $order->plan_code,
            'starts_at' => $starts, 'ends_at' => $starts->copy()->addMonthsNoOverflow((int) $order->duration_months),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
