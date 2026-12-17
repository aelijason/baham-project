@props(['name', 'label', 'type' => 'text', 'icon', 'autocomplete' => null, 'placeholder' => null, 'passwordMinimum' => 12, 'value' => null])
<div class="registration-field">
    <label for="{{ $name }}">{{ $label }} <span class="required-mark" aria-hidden="true">*</span></label>
    <div class="registration-input-wrap">
        <x-registration-icon :name="$icon" class="registration-input-icon" />
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" required
            @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if($placeholder) placeholder="{{ $placeholder }}" @endif
            @if(!in_array($type, ['password', 'date'])) value="{{ old($name, $value) }}" @endif
            @if($name === 'email') dir="ltr" maxlength="254" @endif
            @if($type === 'date') max="{{ now('Asia/Karachi')->subYears(18)->toDateString() }}" @endif
            @if($type === 'password' && $passwordMinimum) minlength="{{ $passwordMinimum }}" aria-describedby="password-help {{ $name }}-error" @else aria-describedby="{{ $name }}-error" @endif
            @error($name) aria-invalid="true" @enderror
            {{ $attributes }}>
        @if($type === 'password')
            <button type="button" class="registration-password-toggle baham-interactive" data-password-toggle="{{ $name }}" data-show-label="{{ __('account.show_password_full') }}" data-hide-label="{{ __('account.hide_password_full') }}" aria-controls="{{ $name }}" aria-pressed="false" hidden>
                <x-registration-icon name="eye" /><span class="sr-only" data-password-toggle-label>{{ __('account.show_password_full') }}</span>
            </button>
        @endif
    </div>
    <p class="field-error" id="{{ $name }}-error">@error($name){{ $message }}@enderror</p>
</div>
