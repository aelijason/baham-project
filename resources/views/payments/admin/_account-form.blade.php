@php($isOld = (string) old('account_id') === (string) ($account->id ?? 'new'))
@php($value = fn ($field) => $isOld ? old($field) : ($account->{$field} ?? null))
<form method="POST" action="{{ $action }}" class="payments-form payments-account-form">
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <input type="hidden" name="account_id" value="{{ $account->id ?? 'new' }}">
    <div class="payments-field"><label for="{{ $prefix }}-method">{{ __('admin_payments.method') }}</label><select id="{{ $prefix }}-method" name="method" required>@foreach(config('payments.methods') as $option)<option value="{{ $option }}" @selected($value('method') === $option)>{{ __('member_payments.methods.'.$option) }}</option>@endforeach</select></div>
    <div class="payments-field"><label for="{{ $prefix }}-title">{{ __('admin_payments.account_title') }}</label><input id="{{ $prefix }}-title" name="account_title" maxlength="120" required value="{{ $value('account_title') }}"></div>
    <div class="payments-field"><label for="{{ $prefix }}-number">{{ __('admin_payments.account_number') }}</label><input id="{{ $prefix }}-number" name="account_number" dir="ltr" maxlength="64" required value="{{ $value('account_number') }}"></div>
    <div class="payments-field"><label for="{{ $prefix }}-iban">{{ __('admin_payments.iban') }}</label><input id="{{ $prefix }}-iban" name="iban" dir="ltr" maxlength="34" value="{{ $value('iban') }}"></div>
    <div class="payments-field"><label for="{{ $prefix }}-bank">{{ __('admin_payments.bank_name') }}</label><input id="{{ $prefix }}-bank" name="bank_name" maxlength="80" value="{{ $value('bank_name') }}"></div>
    <div class="payments-field payments-field--wide"><label for="{{ $prefix }}-instructions">{{ __('admin_payments.instructions') }}</label><textarea id="{{ $prefix }}-instructions" name="instructions" rows="3" maxlength="1000">{{ $value('instructions') }}</textarea></div>
    <x-button variant="emerald" type="submit" data-loading-label="{{ trans('admin_payments.saving', [], 'en') }}" data-loading-label-ur="{{ trans('admin_payments.saving', [], 'ur') }}">{{ __('admin_payments.save') }}</x-button>
</form>
