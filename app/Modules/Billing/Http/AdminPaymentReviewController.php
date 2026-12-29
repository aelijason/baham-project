<?php

namespace App\Modules\Billing\Http;

use App\Http\Controllers\Controller;
use App\Modules\Billing\ProofStorage;
use App\Modules\Billing\ReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AdminPaymentReviewController extends Controller
{
    use ReturnsErrorsToForm;

    public function index(Request $request)
    {
        // Invalid filter values are dropped rather than redirecting this GET back to the previous page.
        $filters = array_filter(Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['under_review', 'approved', 'rejected', 'all'])],
            'method' => ['nullable', Rule::in(config('payments.methods'))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ])->valid(), fn ($value) => is_string($value) && trim($value) !== '');
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }
        $status = $filters['status'] ?? 'under_review';
        $query = DB::table('payment_submissions as s')->join('payment_orders as o', 'o.id', '=', 's.payment_order_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->when($status !== 'all', fn ($q) => $q->where('s.status', $status))
            ->when($filters['method'] ?? null, fn ($q, $method) => $q->where('s.method', $method))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('s.submitted_at', '>=', now('Asia/Karachi')->parse($from, 'Asia/Karachi')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('s.submitted_at', '<=', now('Asia/Karachi')->parse($to, 'Asia/Karachi')->endOfDay()->utc()))
            ->when(trim($filters['q'] ?? '') !== '', function ($q) use ($filters) {
                $term = '%'.addcslashes(trim($filters['q']), '\\%_').'%';
                $q->where(fn ($inner) => $inner->where('s.transaction_id', 'like', $term)->orWhere('o.reference', 'like', $term)->orWhere('u.email', 'like', $term));
            });
        $submissions = $query->orderBy($status === 'under_review' ? 's.submitted_at' : 's.id', $status === 'under_review' ? 'asc' : 'desc')
            ->paginate(20, ['s.id', 's.attempt', 's.method', 's.transaction_id', 's.status', 's.submitted_at', 'o.reference', 'o.total_minor', 'o.plan_code', 'o.duration_months', 'u.email'])
            ->withQueryString();
        $alerts = DB::table('admin_notifications')->where('recipient_id', $request->user()->id)->whereNull('read_at')->count();

        return response()->view('payments.admin.index', [
            'submissions' => $submissions, 'filters' => $filters + ['status' => $status], 'alerts' => $alerts,
            'pendingCount' => DB::table('payment_submissions')->where('status', 'under_review')->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $submission)
    {
        $row = DB::table('payment_submissions')->find($submission);
        abort_if(! $row, 404);
        $order = DB::table('payment_orders')->find($row->payment_order_id);
        $member = $order->user_id ? DB::table('users')->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')->where('users.id', $order->user_id)->first(['users.id', 'users.email', 'profiles.display_name']) : null;
        $history = DB::table('payment_submissions as s')->leftJoin('users as r', 'r.id', '=', 's.reviewed_by')->where('s.payment_order_id', $order->id)->orderByDesc('s.attempt')
            ->get(['s.id', 's.attempt', 's.method', 's.transaction_id', 's.status', 's.rejection_reason', 's.submitted_at', 's.reviewed_at', 'r.email as reviewer']);
        $sender = null;
        if ($row->sender) {
            try {
                $sender = Crypt::decryptString($row->sender);
            } catch (\Throwable) {
                $sender = null;
            }
        }
        DB::table('admin_notifications')->where('recipient_id', $request->user()->id)->where('source_type', 'payment_submission')->where('source_id', (string) $row->id)
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->view('payments.admin.show', [
            'submission' => $row, 'order' => $order, 'member' => $member, 'history' => $history, 'sender' => $sender,
            'account' => json_decode($row->account_snapshot, true) ?: [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function proof(Request $request, int $submission, ProofStorage $proofs)
    {
        $row = DB::table('payment_submissions as s')->join('payment_orders as o', 'o.id', '=', 's.payment_order_id')->where('s.id', $submission)
            ->first(['s.id', 's.payment_order_id', 's.proof_key', 's.proof_type', 's.attempt', 'o.reference']);
        abort_if(! $row, 404);
        DB::table('payment_events')->insert(['payment_order_id' => $row->payment_order_id, 'payment_submission_id' => $row->id, 'actor_id' => $request->user()->id, 'action' => 'proof_viewed', 'details' => null, 'occurred_at' => now()]);

        return $proofs->response($row, $row->reference);
    }

    public function approve(Request $request, int $submission, ReviewService $reviews)
    {
        return $this->onErrorReturnTo(route('admin.payments.show', $submission), function () use ($request, $submission, $reviews) {
            $request->validate(['funds_confirmed' => ['accepted']], ['funds_confirmed.accepted' => __('admin_payments.confirm_required')]);
            $changed = $reviews->approve($request->user(), $submission);

            return to_route('admin.payments.show', $submission)->with($changed ? 'toast' : 'toast_info', __($changed ? 'admin_payments.approved' : 'admin_payments.already_approved'));
        });
    }

    public function reject(Request $request, int $submission, ReviewService $reviews)
    {
        return $this->onErrorReturnTo(route('admin.payments.show', $submission), function () use ($request, $submission, $reviews) {
            $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], [], ['reason' => __('admin_payments.reason')]);
            $reviews->reject($request->user(), $submission, trim($data['reason']));

            return to_route('admin.payments.show', $submission)->with('toast', __('admin_payments.rejected'));
        });
    }

    public function readAlerts(Request $request)
    {
        DB::table('admin_notifications')->where('recipient_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        // Keep the list's filters, but never return to a proof file that happened to be the last page opened.
        $index = route('admin.payments.index');
        $previous = url()->previous();
        $target = $previous === $index || str_starts_with($previous, $index.'?') ? $previous : $index;

        return redirect($target)->with('toast', __('admin_payments.alerts_read'));
    }
}
