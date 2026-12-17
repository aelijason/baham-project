@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'value' => null, 'id' => null, 'errorBag' => 'default'])
@php($fieldId = $id ?? $name)
<div class="form-field">
    <label for="{{ $fieldId }}">{{ $label }}</label>
    <div class="identity-input-wrap"><input id="{{ $fieldId }}" name="{{ $name }}" type="{{ $type }}" required
        @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if(!in_array($type, ['password', 'date'])) value="{{ old($name, $value) }}" @endif
        @if($name === 'email') dir="ltr" maxlength="254" @endif
        @if($type === 'password' && $autocomplete !== 'current-password') minlength="12" aria-describedby="password-help {{ $fieldId }}-error" @else aria-describedby="{{ $fieldId }}-error" @endif
        @if($type === 'date') max="{{ now('Asia/Karachi')->subYears(18)->toDateString() }}" @endif
        @error($name, $errorBag) aria-invalid="true" @enderror
        {{ $attributes }}>
        @if($type === 'password')<button class="password-toggle baham-interactive" type="button" data-password-toggle="{{ $fieldId }}" data-show-label="{{ __('account.show_password') }}" data-hide-label="{{ __('account.hide_password') }}" aria-controls="{{ $fieldId }}" aria-pressed="false" hidden>{{ __('account.show_password') }}</button>@endif
    </div>
    <p id="{{ $fieldId }}-error" class="field-error">@error($name, $errorBag){{ $message }}@enderror</p>
</div>
