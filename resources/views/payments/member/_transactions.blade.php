{{-- Member transaction rows; becomes labelled cards below 768px (see .payments-table in app.css). --}}
<div class="payments-table-wrap"><table class="admin-table payments-table">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead><tr>
        <th scope="col">{{ __('member_payments.transaction_id') }}</th>
        <th scope="col">{{ __('member_payments.service') }}</th>
        <th scope="col">{{ __('member_payments.method') }}</th>
        <th scope="col">{{ __('member_payments.date') }}</th>
        <th scope="col">{{ __('member_payments.amount') }}</th>
        <th scope="col">{{ __('member_payments.status') }}</th>
        <th scope="col">{{ __('member_payments.actions') }}</th>
    </tr></thead>
    <tbody>
    @foreach($rows as $row)
        <tr>
            <td data-label="{{ __('member_payments.transaction_id') }}">
                <span class="payments-cell-stack">
                    @if($row->transaction_id)<span dir="ltr">{{ $row->transaction_id }}</span>@else<span class="payments-subtle">{{ __('member_payments.not_submitted') }}</span>@endif
                    <span class="payments-subtle" dir="ltr">{{ $row->reference }}</span>
                </span>
            </td>
            <td data-label="{{ __('member_payments.service') }}">{{ __('member_payments.plan_label', ['plan' => __('member_membership.'.$row->plan_code), 'months' => $row->duration_months]) }}</td>
            <td data-label="{{ __('member_payments.method') }}">{{ $row->method ? __('member_payments.methods.'.$row->method) : '—' }}</td>
            <td data-label="{{ __('member_payments.date') }}"><time datetime="{{ \Illuminate\Support\Carbon::parse($row->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A') }}</time></td>
            <td data-label="{{ __('member_payments.amount') }}"><span dir="ltr">PKR {{ \App\Modules\Billing\ManualPayments::formatMinor((int) $row->total_minor) }}</span></td>
            <td data-label="{{ __('member_payments.status') }}">@include('payments.member._status', ['status' => $row->status])</td>
            <td data-label="{{ __('member_payments.actions') }}">
                <span class="payments-row-actions">
                    @switch($row->status)
                        @case('pending_payment')
                            <x-button variant="emerald" size="xs" :href="route('member.payments.order', $row->reference)">{{ __('member_payments.complete_payment') }}</x-button>
                            <form method="POST" action="{{ route('member.payments.cancel', $row->reference) }}" data-confirm-submit="{{ __('member_payments.cancel_confirm') }}">@csrf<x-button variant="outline-burgundy" size="xs" type="submit">{{ __('member_payments.cancel_order') }}</x-button></form>
                            @break
                        @case('rejected')
                            <x-button variant="emerald" size="xs" :href="route('member.payments.order', $row->reference)">{{ __('member_payments.submit_again') }}</x-button>
                            @break
                        @case('successful')
                            <x-button variant="secondary" size="xs" :href="route('member.payments.order', $row->reference)">{{ __('member_payments.view') }}</x-button>
                            @if($row->receipt_number)<x-button variant="outline-gold" size="xs" :href="route('member.payments.receipt', $row->reference)">{{ __('member_payments.receipt.download_short') }}</x-button>@endif
                            @break
                        @case('cancelled')
                        @case('expired')
                            <x-button variant="emerald" size="xs" :href="route('member.payments.checkout', ['plan' => $row->plan_code])">{{ __('member_payments.start_new') }}</x-button>
                            @break
                        @default
                            <x-button variant="secondary" size="xs" :href="route('member.payments.order', $row->reference)">{{ __('member_payments.view') }}</x-button>
                    @endswitch
                </span>
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
