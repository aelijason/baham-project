<?php

namespace App\Modules\Billing\Http;

use App\Http\Controllers\Controller;
use App\Modules\Billing\ManualPayments;
use App\Modules\Billing\MembershipCatalog;
use App\Modules\Billing\OrderService;
use App\Modules\Billing\PaymentAlerts;
use App\Modules\Billing\ProofStorage;
use App\Modules\Billing\Receipts;
use App\Modules\Billing\SubmissionService;
use App\Modules\Billing\Subscriptions;
use App\Modules\Billing\TransactionHistory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MemberPaymentController extends Controller
{
    use ReturnsErrorsToForm;

    public const TABS = ['overview', 'all', 'pending', 'receipts'];

    public function index(Request $request, OrderService $orders, Subscriptions $subscriptions, TransactionHistory $history, Receipts $receipts, MembershipCatalog $catalog)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overview';
        $filters = $tab === 'receipts' ? array_intersect_key($history->filters($request->query()), ['per_page' => true]) : $history->filters($request->query());
        if ($tab === 'pending' && isset($filters['status']) && ! in_array($filters['status'], ManualPayments::OPEN_STATUSES, true)) {
            unset($filters['status']);
        }
        $view = ['tab' => $tab, 'filters' => $filters, 'current' => null, 'loadError' => false, 'orders' => null, 'plans' => [], 'open' => null, 'receiptRows' => null,
            'stats' => ['paid' => 0, 'successful' => 0, 'pending' => 0, 'refunded' => 0, 'net' => 0, 'receipts' => 0]];
        try {
            $orders->expireStale($user->id);
            $this->issueMissingReceipts($user->id, $receipts);
            $view['stats'] = $history->stats($user->id);
            $view['current'] = $subscriptions->current($user->id);
            $perPage = (int) ($filters['per_page'] ?? 10);
            match ($tab) {
                // The overview offers the paid plans; the transaction list lives in its own tab.
                'overview' => [$view['plans'], $view['open']] = [$catalog->options(), $this->openMembershipOrder($user->id)],
                'receipts' => $view['receiptRows'] = DB::table('payment_receipts as r')->join('payment_orders as o', 'o.id', '=', 'r.payment_order_id')
                    ->where('o.user_id', $user->id)->orderByDesc('r.issued_at')->orderByDesc('r.id')
                    ->select(['r.receipt_number', 'r.issued_at', 'o.reference', 'o.plan_code', 'o.duration_months', 'o.total_minor'])
                    ->paginate($perPage)->withQueryString(),
                default => $view['orders'] = $history->query($user->id, $filters, $tab === 'pending' ? ManualPayments::OPEN_STATUSES : null)
                    ->paginate($perPage)->withQueryString(),
            };
        } catch (QueryException $error) {
            report($error);
            $view['loadError'] = true;
        }

        return response()->view('payments.member.index', $view)->header('Cache-Control', 'private, no-store');
    }

    /** CSV of the member's own records, using the same filters as the list. */
    public function export(Request $request, TransactionHistory $history): StreamedResponse
    {
        $user = $request->user();
        $filters = $history->filters($request->query());
        $pendingOnly = $request->query('tab') === 'pending';
        if ($pendingOnly && isset($filters['status']) && ! in_array($filters['status'], ManualPayments::OPEN_STATUSES, true)) {
            unset($filters['status']);
        }
        $rows = $history->query($user->id, $filters, $pendingOnly ? ManualPayments::OPEN_STATUSES : null)->limit(5000)->get();
        $cell = static function ($value): string {
            $value = (string) $value;

            // Neutralise spreadsheet formulas in member-entered values such as transaction IDs.
            return preg_match('/\A[=+\-@\t\r]/', $value) ? "'".$value : $value;
        };
        $filename = 'baham-payments-'.now('Asia/Karachi')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows, $cell): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($key) => __('member_payments.csv.'.$key), ['reference', 'transaction_id', 'service', 'method', 'created', 'amount', 'discount', 'total', 'currency', 'status', 'paid_at', 'receipt']), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map($cell, [
                    $row->reference,
                    $row->transaction_id ?? '',
                    __('member_payments.plan_label', ['plan' => __('member_membership.'.$row->plan_code), 'months' => $row->duration_months]),
                    $row->method ? __('member_payments.methods.'.$row->method) : '',
                    Carbon::parse($row->created_at)->timezone('Asia/Karachi')->format('Y-m-d H:i'),
                    number_format($row->amount_minor / 100, 2, '.', ''),
                    number_format($row->discount_minor / 100, 2, '.', ''),
                    number_format($row->total_minor / 100, 2, '.', ''),
                    $row->currency,
                    __('member_payments.statuses.'.$row->status),
                    $row->paid_at ? Carbon::parse($row->paid_at)->timezone('Asia/Karachi')->format('Y-m-d H:i') : '',
                    $row->receipt_number ?? '',
                ]), ',', '"', '');
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function receipt(Request $request, string $reference, Receipts $receipts)
    {
        $order = $this->ownedOrder($request, $reference);
        $receipt = $receipts->forOrder($order);
        abort_if(! $receipt, 404);
        DB::table('payment_events')->insert(['payment_order_id' => $order->id, 'actor_id' => $request->user()->id, 'action' => 'receipt_downloaded', 'details' => null, 'occurred_at' => now()]);

        return response($receipts->pdf($receipt, $order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$receipt->receipt_number.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function emailReceipt(Request $request, string $reference, Receipts $receipts, PaymentAlerts $alerts)
    {
        $order = $this->ownedOrder($request, $reference);
        abort_if(! $receipts->forOrder($order), 404);
        $queued = DB::transaction(fn () => $alerts->receiptRequested($order, $request->user()));
        $alerts->flush();

        return to_route('member.payments.order', $reference)
            ->with($queued ? 'toast' : 'toast_info', __($queued ? 'member_payments.receipt.email_queued' : 'member_payments.receipt.email_recent'));
    }

    private function openMembershipOrder(int $userId): ?object
    {
        return DB::table('payment_orders')->where('user_id', $userId)->where('service', 'membership')
            ->whereIn('status', ManualPayments::OPEN_STATUSES)->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())->orWhere('status', 'under_review'))->first();
    }

    private function ownedOrder(Request $request, string $reference): object
    {
        $order = DB::table('payment_orders')->where('reference', $reference)->where('user_id', $request->user()->id)->first();
        abort_if(! $order, 404);

        return $order;
    }

    /** Orders approved before receipts existed get their receipt the first time the history is opened. */
    private function issueMissingReceipts(int $userId, Receipts $receipts): void
    {
        DB::table('payment_orders as o')->leftJoin('payment_receipts as r', 'r.payment_order_id', '=', 'o.id')
            ->where('o.user_id', $userId)->where('o.status', 'successful')->whereNull('r.id')->limit(50)
            ->get(['o.*'])->each(fn ($order) => $receipts->forOrder($order));
    }

    public function checkout(Request $request, MembershipCatalog $catalog, Subscriptions $subscriptions)
    {
        $data = $this->onErrorReturnTo(route('member.payments.checkout'), fn () => $request->validate(['plan' => ['nullable', Rule::in(MembershipCatalog::PLANS)]]));
        $open = $this->openMembershipOrder($request->user()->id);

        return response()->view('payments.member.checkout', [
            'options' => $catalog->options(), 'selected' => $data['plan'] ?? null, 'open' => $open, 'current' => $subscriptions->current($request->user()->id),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, OrderService $orders)
    {
        return $this->onErrorReturnTo(route('member.payments.checkout'), fn () => $this->createOrder($request, $orders));
    }

    private function createOrder(Request $request, OrderService $orders)
    {
        $data = $request->validate([
            'selection' => ['required', 'string', 'regex:/^(basic|standard|premium):([1-9]|1[0-9]|2[0-4])$/'],
            'terms' => ['accepted'],
        ], ['selection.required' => __('member_payments.invalid_plan'), 'selection.regex' => __('member_payments.invalid_plan'), 'terms.accepted' => __('member_payments.terms_required')]);
        [$plan, $months] = explode(':', $data['selection']);
        $existingIds = DB::table('payment_orders')->where('user_id', $request->user()->id)->pluck('id')->all();
        $order = $orders->createMembershipOrder($request->user(), $plan, (int) $months);
        $isExisting = in_array($order->id, $existingIds);

        return to_route('member.payments.order', $order->reference)
            ->with($isExisting ? 'toast_info' : 'toast', __($isExisting ? 'member_payments.existing_order' : 'member_payments.order_created'));
    }

    public function show(Request $request, string $reference, OrderService $orders, Receipts $receipts)
    {
        $orders->expireStale($request->user()->id);
        $order = $this->ownedOrder($request, $reference);
        $submissions = DB::table('payment_submissions')->where('payment_order_id', $order->id)->orderByDesc('attempt')
            ->get(['id', 'attempt', 'method', 'account_snapshot', 'transaction_id', 'proof_type', 'status', 'rejection_reason', 'submitted_at', 'reviewed_at']);
        $accounts = in_array($order->status, ['pending_payment', 'rejected'], true)
            ? DB::table('payment_accounts')->where('is_active', true)->orderBy('method')->orderBy('id')->get()
            : collect();
        $receipt = $receipts->forOrder($order);
        $subscription = DB::table('member_subscriptions')->where('payment_order_id', $order->id)->first();
        // Member-facing timeline: administrative events such as proof views stay in the admin audit trail only.
        $timeline = DB::table('payment_events')->where('payment_order_id', $order->id)
            ->whereIn('action', ['order_created', 'proof_submitted', 'payment_approved', 'payment_rejected', 'order_cancelled', 'order_expired'])
            ->orderBy('occurred_at')->orderBy('id')->get(['action', 'details', 'occurred_at']);
        if ($receipt) {
            $timeline->push((object) ['action' => 'receipt_issued', 'details' => null, 'occurred_at' => $receipt->issued_at]);
        }

        return response()->view('payments.member.order', compact('order', 'submissions', 'accounts', 'receipt', 'subscription', 'timeline'))->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, string $reference, SubmissionService $service)
    {
        // Ownership before validation: another member's reference is "not found", never a redirect to it.
        $this->ownedOrder($request, $reference);

        return $this->onErrorReturnTo(route('member.payments.order', $reference), fn () => $this->submitProof($request, $reference, $service));
    }

    private function submitProof(Request $request, string $reference, SubmissionService $service)
    {
        // With Baham accounts listed the member picks the one they paid; with none listed, the method they used.
        $listed = DB::table('payment_accounts')->where('is_active', true)->exists();
        $data = $request->validate([
            // An account chosen on a page opened before every account was deactivated is reported as unavailable.
            'payment_account_id' => $listed ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'method' => $listed ? ['exclude'] : ['required', 'string', Rule::in((array) config('payments.methods'))],
            'transaction_id' => ['required', 'string', 'min:4', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-_.\/]*$/'],
            'sender' => ['nullable', 'string', 'max:120'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.(int) config('payments.proof_max_kilobytes')],
        ], [
            // A file over PHP's upload_max_filesize arrives as a failed upload; tell the member the real limit.
            'proof.uploaded' => __('member_payments.proof_invalid'), 'proof.max' => __('member_payments.proof_invalid'),
            'proof.mimes' => __('member_payments.proof_invalid'), 'proof.file' => __('member_payments.proof_invalid'),
            'method.required' => __('member_payments.method_required'), 'method.in' => __('member_payments.method_required'),
            'payment_account_id.prohibited' => __('member_payments.account_unavailable'),
        ], [
            'payment_account_id' => __('member_payments.paid_to'), 'method' => __('member_payments.paid_with'), 'transaction_id' => __('member_payments.transaction_id'),
            'sender' => __('member_payments.sender'), 'proof' => __('member_payments.proof'),
        ]);
        $service->submit($request->user(), $reference, $data, $request->file('proof'));

        return to_route('member.payments.order', $reference)->with('toast', __('member_payments.submitted'));
    }

    public function cancel(Request $request, string $reference, OrderService $orders)
    {
        return $this->onErrorReturnTo(route('member.payments.order', $reference), function () use ($request, $reference, $orders) {
            $orders->cancel($request->user(), $reference);

            return to_route('member.payments.order', $reference)->with('toast', __('member_payments.cancelled'));
        });
    }

    public function proof(Request $request, string $reference, int $submission, ProofStorage $proofs)
    {
        $row = DB::table('payment_submissions as s')->join('payment_orders as o', 'o.id', '=', 's.payment_order_id')
            ->where('o.reference', $reference)->where('o.user_id', $request->user()->id)->where('s.id', $submission)
            ->first(['s.proof_key', 's.proof_type', 's.attempt']);
        abort_if(! $row, 404);

        return $proofs->response($row, $reference);
    }

    public function legacy()
    {
        return to_route('member.payments');
    }
}
