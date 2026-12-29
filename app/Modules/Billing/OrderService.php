<?php

namespace App\Modules\Billing;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OrderService
{
    public function __construct(private readonly MembershipCatalog $catalog) {}

    /** Returns the new order, or the member's existing open order for the same service. */
    public function createMembershipOrder(User $user, string $plan, int $months): object
    {
        $amount = $this->catalog->price($plan, $months);
        if ($amount === null) {
            throw ValidationException::withMessages(['plan' => __('member_payments.invalid_plan')]);
        }
        $this->expireStale($user->id);

        return DB::transaction(function () use ($user, $plan, $months, $amount) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $open = DB::table('payment_orders')->where('user_id', $user->id)->where('service', 'membership')
                ->whereIn('status', ManualPayments::OPEN_STATUSES)->first();
            if ($open) {
                return $open;
            }
            $id = null;
            for ($try = 0; $try < 5 && $id === null; $try++) {
                try {
                    $id = DB::table('payment_orders')->insertGetId([
                        'reference' => 'BHM-ORD-'.now('Asia/Karachi')->format('Ymd').'-'.strtoupper(Str::random(6)),
                        'user_id' => $user->id, 'service' => 'membership', 'plan_code' => $plan, 'duration_months' => $months,
                        'price_snapshot' => json_encode(['source' => 'config/membership.php', 'plan' => $plan, 'months' => $months, 'amount_minor' => $amount, 'currency' => config('payments.currency'), 'captured_at' => now()->toIso8601String()]),
                        'amount_minor' => $amount, 'discount_minor' => 0, 'total_minor' => $amount, 'currency' => config('payments.currency'),
                        'status' => 'pending_payment', 'expires_at' => now()->addHours(max(1, (int) config('payments.order_expiry_hours'))),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } catch (QueryException $exception) {
                    if (! str_contains(strtolower($exception->getMessage()), 'unique')) {
                        throw $exception;
                    }
                }
            }
            abort_if($id === null, 503);
            DB::table('payment_events')->insert(['payment_order_id' => $id, 'actor_id' => $user->id, 'action' => 'order_created', 'details' => null, 'occurred_at' => now()]);

            return DB::table('payment_orders')->find($id);
        });
    }

    public function cancel(User $user, string $reference): void
    {
        DB::transaction(function () use ($user, $reference): void {
            $order = DB::table('payment_orders')->where('reference', $reference)->where('user_id', $user->id)->lockForUpdate()->first();
            abort_if(! $order, 404);
            if ($order->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => __('member_payments.cannot_cancel')]);
            }
            DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            DB::table('payment_events')->insert(['payment_order_id' => $order->id, 'actor_id' => $user->id, 'action' => 'order_cancelled', 'details' => null, 'occurred_at' => now()]);
        });
    }

    /** Unpaid and rejected orders past their deadline expire; an order under review never expires. */
    public function expireStale(?int $userId = null): int
    {
        $query = DB::table('payment_orders')->whereIn('status', ['pending_payment', 'rejected'])->where('expires_at', '<', now());
        if ($userId !== null) {
            $query->where('user_id', $userId);
        }
        $expired = 0;
        foreach ($query->limit(200)->pluck('id') as $id) {
            $expired += DB::transaction(function () use ($id): int {
                $changed = DB::table('payment_orders')->where('id', $id)->whereIn('status', ['pending_payment', 'rejected'])->where('expires_at', '<', now())
                    ->update(['status' => 'expired', 'updated_at' => now()]);
                if ($changed) {
                    DB::table('payment_events')->insert(['payment_order_id' => $id, 'actor_id' => null, 'action' => 'order_expired', 'details' => null, 'occurred_at' => now()]);
                }

                return $changed;
            });
        }

        return $expired;
    }
}
