<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticPaymentMethodsPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SyntheticAdminOverviewController extends Controller
{
    public function show(Request $request, string $section)
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
        abort_unless(in_array($section, ['accounts', 'reports'], true), 404);
        DB::table('synthetic_admin_overview_events')->insert(['actor_id' => $request->user()->id, 'section' => $section, 'created_at' => now()]);
        if ($section === 'accounts') {
            $records = DB::table('users')->whereRaw('LOWER(email) LIKE ?', ['%@example.test'])->orderBy('id')->paginate(20, ['id', 'role', 'email_verified_at']);
        } else {
            $records = DB::table('synthetic_fixture_reports as r')->join('users as u', 'u.id', '=', 'r.user_id')->join('discovery_fixtures as f', 'f.id', '=', 'r.fixture_id')->leftJoin('synthetic_report_reviews as review', 'review.report_id', '=', 'r.id')
                ->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->where('f.fixture_group', 'demo-v1')->orderByDesc('r.id')->paginate(20, ['r.id', 'r.fixture_id', 'r.reason', 'r.created_at', 'review.created_at as reviewed_at']);
        }

        return response()->view('identity.synthetic-admin-overview', compact('section', 'records'))->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, int $id)
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
        DB::transaction(function () use ($request, $id): void {
            $report = DB::table('synthetic_fixture_reports as r')->join('users as u', 'u.id', '=', 'r.user_id')->join('discovery_fixtures as f', 'f.id', '=', 'r.fixture_id')
                ->where('r.id', $id)->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])->where('f.fixture_group', 'demo-v1')->lockForUpdate()->first(['r.id']);
            abort_unless($report, 404);
            if (! DB::table('synthetic_report_reviews')->where('report_id', $id)->exists()) {
                DB::table('synthetic_report_reviews')->insert(['report_id' => $id, 'actor_id' => $request->user()->id, 'created_at' => now()]);
            }
        });

        return to_route('admin-overview.show', 'reports')->with('status', __('admin_overview.review_saved'));
    }
}
