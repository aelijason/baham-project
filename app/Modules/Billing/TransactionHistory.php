<?php

namespace App\Modules\Billing;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Member-scoped, filterable payment history shared by the transactions list and CSV export. */
final class TransactionHistory
{
    public const SERVICES = ['membership'];

    public const STATUSES = ['pending_payment', 'under_review', 'successful', 'rejected', 'cancelled', 'expired'];

    public const SORTS = ['newest', 'oldest', 'highest', 'lowest'];

    public const PER_PAGE = [10, 25, 50];

    /**
     * Keeps only valid filter values; invalid ones are dropped instead of redirecting a GET request.
     *
     * @return array<string, string|int>
     */
    public function filters(array $input): array
    {
        $validator = Validator::make($input, [
            'q' => ['string', 'max:64'],
            'service' => ['string', 'in:'.implode(',', self::SERVICES)],
            'status' => ['string', 'in:'.implode(',', self::STATUSES)],
            'method' => ['string', 'in:'.implode(',', (array) config('payments.methods'))],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d'],
            'min' => ['integer', 'min:0', 'max:100000000'],
            'max' => ['integer', 'min:0', 'max:100000000'],
            'sort' => ['string', 'in:'.implode(',', self::SORTS)],
            'per_page' => ['integer', 'in:'.implode(',', self::PER_PAGE)],
        ]);
        $valid = array_filter($validator->valid(), fn ($value) => is_scalar($value) && trim((string) $value) !== '');
        $filters = array_map(fn ($value) => is_string($value) ? trim($value) : $value, array_intersect_key($valid, $validator->getRules()));
        foreach (['min', 'max', 'per_page'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = (int) $filters[$key];
            }
        }
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }
        if (isset($filters['min'], $filters['max']) && $filters['min'] > $filters['max']) {
            [$filters['min'], $filters['max']] = [$filters['max'], $filters['min']];
        }

        return $filters;
    }

    /** @param  list<string>|null  $statuses  restricts the list, e.g. to open orders on the Pending tab */
    public function query(int $userId, array $filters, ?array $statuses = null): Builder
    {
        $query = DB::table('payment_orders as o')
            ->leftJoin('payment_submissions as s', function (JoinClause $join): void {
                $join->on('s.payment_order_id', '=', 'o.id')
                    ->whereRaw('s.attempt = (select max(s2.attempt) from payment_submissions as s2 where s2.payment_order_id = o.id)');
            })
            ->leftJoin('payment_receipts as r', 'r.payment_order_id', '=', 'o.id')
            ->where('o.user_id', $userId)
            ->select(['o.id', 'o.reference', 'o.service', 'o.plan_code', 'o.duration_months', 'o.amount_minor', 'o.discount_minor', 'o.total_minor', 'o.currency', 'o.status', 'o.created_at', 'o.paid_at', 's.transaction_id', 's.method', 'r.receipt_number']);
        if ($statuses !== null) {
            $query->whereIn('o.status', $statuses);
        }
        if (isset($filters['q'])) {
            $needle = mb_strtoupper($filters['q']);
            $query->where(function (Builder $where) use ($needle): void {
                $where->whereRaw('instr(upper(o.reference), ?) > 0', [$needle])
                    ->orWhereRaw('instr(upper(coalesce(r.receipt_number, \'\')), ?) > 0', [$needle])
                    ->orWhereExists(fn (Builder $exists) => $exists->selectRaw('1')->from('payment_submissions as s3')
                        ->whereColumn('s3.payment_order_id', 'o.id')->whereRaw('instr(upper(s3.transaction_id), ?) > 0', [$needle]));
            });
        }
        foreach (['service' => 'o.service', 'status' => 'o.status', 'method' => 's.method'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('o.created_at', '>=', Carbon::parse($filters['from'], 'Asia/Karachi')->startOfDay()->utc());
        }
        if (isset($filters['to'])) {
            $query->where('o.created_at', '<=', Carbon::parse($filters['to'], 'Asia/Karachi')->endOfDay()->utc());
        }
        if (isset($filters['min'])) {
            $query->where('o.total_minor', '>=', $filters['min'] * 100);
        }
        if (isset($filters['max'])) {
            $query->where('o.total_minor', '<=', $filters['max'] * 100);
        }
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('o.created_at')->orderBy('o.id'),
            'highest' => $query->orderByDesc('o.total_minor')->orderByDesc('o.id'),
            'lowest' => $query->orderBy('o.total_minor')->orderBy('o.id'),
            default => $query->orderByDesc('o.created_at')->orderByDesc('o.id'),
        };

        return $query;
    }

    /** @return array{paid:int,successful:int,pending:int,refunded:int,net:int,receipts:int} */
    public function stats(int $userId): array
    {
        $orders = DB::table('payment_orders')->where('user_id', $userId);
        $paid = (int) (clone $orders)->where('status', 'successful')->sum('total_minor');
        // Refunds are not implemented yet (Phase 3), so nothing has been refunded.
        $refunded = 0;

        return [
            'paid' => $paid,
            'successful' => (clone $orders)->where('status', 'successful')->count(),
            'pending' => (clone $orders)->whereIn('status', ManualPayments::OPEN_STATUSES)->count(),
            'refunded' => $refunded,
            'net' => max(0, $paid - $refunded),
            'receipts' => DB::table('payment_receipts')->where('user_id', $userId)->count(),
        ];
    }
}
