<?php

namespace App\Modules\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SyntheticAdminReportingController extends Controller
{
    private function authorizeAndAudit(Request $request, string $section): void
    {
        abort_unless(app(SyntheticPaymentMethodsPolicy::class)->access($request->user(), Role::Admin), 403);
        DB::table('synthetic_admin_overview_events')->insert(['actor_id' => $request->user()->id, 'section' => $section, 'created_at' => now()]);
    }

    private function totals(): array
    {
        $definitions = [
            'orders' => ['synthetic_payment_orders as x', []],
            'payments' => ['synthetic_payment_records as x', [['synthetic_payment_orders as o', 'o.id', '=', 'x.order_id']]],
            'refunds' => ['synthetic_refund_records as x', [['synthetic_payment_records as p', 'p.id', '=', 'x.payment_id'], ['synthetic_payment_orders as o', 'o.id', '=', 'p.order_id']]],
        ];
        $rows = [];
        foreach ($definitions as $category => [$table, $joins]) {
            $query = DB::table($table);
            foreach ($joins as $join) {
                $query->join(...$join);
            }
            $ownerColumn = $category === 'orders' ? 'x.user_id' : 'o.user_id';
            $groups = $query->join('users as u', 'u.id', '=', $ownerColumn)->whereRaw('LOWER(u.email) LIKE ?', ['%@example.test'])
                ->selectRaw('x.currency, COUNT(*) as record_count, SUM(x.amount_minor) as amount_minor')->groupBy('x.currency')->orderBy('x.currency')->get();
            foreach ($groups as $group) {
                if (! preg_match('/\A[A-Z]{3}\z/', $group->currency)) {
                    continue;
                }
                $rows[] = ['category' => $category, 'currency' => $group->currency, 'count' => (int) $group->record_count, 'amount' => (string) $group->amount_minor];
            }
        }

        return $rows;
    }

    public function index(Request $request)
    {
        $this->authorizeAndAudit($request, 'report');
        $rows = $this->totals();
        $events = DB::table('synthetic_admin_overview_events')->orderByDesc('id')->paginate(20, ['id', 'section', 'created_at']);

        return response()->view('payments.admin-report', compact('rows', 'events'))->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request)
    {
        $this->authorizeAndAudit($request, 'export');
        $rows = $this->totals();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['category', 'currency', 'record_count', 'fictional_minor_units']);
            foreach ($rows as $row) {
                fputcsv($out, [$row['category'], $row['currency'], $row['count'], $row['amount']]);
            }
            fclose($out);
        }, 'baham-test-finance.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
