<?php

namespace App\Modules\Payments;

use Illuminate\Support\Facades\DB;

/** Fictional preview calculation only. */
final class SyntheticRegionalDiscount
{
    public function amount(object $price): int
    {
        $base = (int) $price->amount_minor;
        $discount = DB::table('synthetic_regional_discounts')->where('region', $price->region)->first();
        if (! $discount || ! $discount->enabled || ($discount->starts_at !== null && now()->lt($discount->starts_at))
            || ($discount->ends_at !== null && now()->greaterThanOrEqualTo($discount->ends_at))) {
            return $base;
        }
        if ($discount->kind === 'percent' && $discount->value >= 1 && $discount->value <= 100) {
            return $base - intdiv($base * (int) $discount->value, 100);
        }
        if ($discount->kind === 'fixed' && $discount->currency === $price->currency && $discount->value > 0 && $discount->value <= $base) {
            return $base - (int) $discount->value;
        }

        return $base;
    }
}
