<?php

namespace App\Modules\Membership;

use App\Http\Controllers\Controller;
use App\Modules\Billing\ManualPayments;
use App\Modules\Billing\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MembershipController extends Controller
{
    public function legacy(): RedirectResponse
    {
        return to_route('member.membership');
    }

    public function __invoke(Request $request, Subscriptions $subscriptions): Response
    {
        $tab = $request->query('tab', 'overview');
        if (! in_array($tab, ['overview', 'plans', 'benefits', 'compare', 'history'], true)) {
            $tab = 'overview';
        }

        return response()->view('membership.index', [
            'tab' => $tab,
            'plans' => config('membership.plans'),
            'durations' => config('membership.premium_duration_pkr'),
            'current' => $subscriptions->current($request->user()->id),
            'canPay' => ManualPayments::memberMayPay($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }
}
