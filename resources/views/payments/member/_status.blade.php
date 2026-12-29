@props(['status'])
<span class="payment-status payment-status--{{ $status }}">{{ $label ?? __('member_payments.statuses.'.$status) }}</span>
