<?php

namespace App\Modules\Billing\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Accounts are edited in place; transactions keep a snapshot of the details used at submission time. */
final class AdminPaymentAccountController extends Controller
{
    use ReturnsErrorsToForm;

    private const FIELDS = ['method', 'account_title', 'account_number', 'iban', 'bank_name', 'instructions'];

    public function index()
    {
        return response()->view('payments.admin.accounts', [
            'accounts' => DB::table('payment_accounts')->orderByDesc('is_active')->orderBy('method')->orderBy('id')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data): void {
            $id = DB::table('payment_accounts')->insertGetId($data + ['is_active' => true, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->event($id, $request->user()->id, 'created', ['after' => $data]);
        });

        return to_route('admin.payment-accounts.index')->with('toast', __('admin_payments.account_saved'));
    }

    public function update(Request $request, int $account)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data, $account): void {
            $current = DB::table('payment_accounts')->where('id', $account)->lockForUpdate()->first();
            abort_if(! $current, 404);
            $before = array_intersect_key((array) $current, array_flip(self::FIELDS));
            $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $before)));
            if (! $changed) {
                return;
            }
            DB::table('payment_accounts')->where('id', $account)->update($data + ['updated_by' => $request->user()->id, 'updated_at' => now()]);
            $this->event($account, $request->user()->id, 'updated', ['fields' => $changed, 'before' => array_intersect_key($before, array_flip($changed)), 'after' => array_intersect_key($data, array_flip($changed))]);
        });

        return to_route('admin.payment-accounts.index')->with('toast', __('admin_payments.account_saved'));
    }

    public function status(Request $request, int $account)
    {
        $data = $this->onErrorReturnTo(route('admin.payment-accounts.index'), fn () => $request->validate(['active' => ['required', 'boolean']]));
        DB::transaction(function () use ($request, $data, $account): void {
            $current = DB::table('payment_accounts')->where('id', $account)->lockForUpdate()->first();
            abort_if(! $current, 404);
            if ((bool) $current->is_active === (bool) $data['active']) {
                return;
            }
            DB::table('payment_accounts')->where('id', $account)->update(['is_active' => (bool) $data['active'], 'updated_by' => $request->user()->id, 'updated_at' => now()]);
            $this->event($account, $request->user()->id, $data['active'] ? 'activated' : 'deactivated', null);
        });

        return to_route('admin.payment-accounts.index')->with('toast', __($data['active'] ? 'admin_payments.account_activated' : 'admin_payments.account_deactivated'));
    }

    private function validated(Request $request): array
    {
        $data = $this->onErrorReturnTo(route('admin.payment-accounts.index'), fn () => $request->validate([
            'method' => ['required', Rule::in(config('payments.methods'))],
            'account_title' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9 +\-]+$/'],
            'iban' => ['nullable', 'string', 'max:34', 'regex:/^[A-Za-z0-9 ]+$/'],
            'bank_name' => ['nullable', 'required_if:method,bank_transfer', 'string', 'max:80'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ], ['bank_name.required_if' => __('admin_payments.bank_name_required')], [
            'method' => __('admin_payments.method'), 'account_title' => __('admin_payments.account_title'),
            'account_number' => __('admin_payments.account_number'), 'iban' => __('admin_payments.iban'),
            'bank_name' => __('admin_payments.bank_name'), 'instructions' => __('admin_payments.instructions'),
        ]));
        foreach (self::FIELDS as $field) {
            $data[$field] = isset($data[$field]) && trim((string) $data[$field]) !== '' ? trim((string) $data[$field]) : null;
        }
        if ($data['iban']) {
            $data['iban'] = strtoupper(str_replace(' ', '', $data['iban']));
        }

        return $data;
    }

    private function event(int $accountId, int $actorId, string $action, ?array $changes): void
    {
        DB::table('payment_account_events')->insert(['payment_account_id' => $accountId, 'actor_id' => $actorId, 'action' => $action, 'changes' => $changes ? json_encode($changes) : null, 'occurred_at' => now()]);
    }
}
