@props(['field', 'name', 'section', 'value' => null])
@php
    $id = 'pf-'.$section.'-'.$name;
    $value = old('_profile_section') === $section ? old($name, $section === 'partner' ? ($field['type'] === 'multi' ? [] : null) : $value) : $value;
    $options = $field['options'];
    if($field['type'] === 'multi') $value = is_array($value) ? array_values(array_filter($value, 'is_scalar')) : (is_string($value) && filled($value) ? [$value] : []);
    elseif(!is_scalar($value)) $value = null;
    if($field['type'] === 'multi' && is_array($value)) foreach($value as $selectedValue) if(is_scalar($selectedValue) && !array_key_exists($selectedValue,$options)) $options[$selectedValue]=$selectedValue;
    $readonly = $field['type'] === 'readonly';
@endphp
<div @class(['profile-editor-field', 'profile-field-wide' => $name === 'headline' || in_array($field['type'], ['textarea','checkbox','blocked']) || ($field['type'] === 'multi' && empty($field['compact'])), 'profile-field-compact-choice' => $field['type'] === 'multi' && !empty($field['compact'])]) data-profile-field="{{ $name }}" @if(isset($field['when'])) data-field-condition="{{ $field['when'][0] }}" data-field-condition-value="{{ $field['when'][1] }}" @endif @if(isset($field['when_any'])) data-field-condition-any="{{ $field['when_any'][0] }}" data-field-condition-values="{{ implode('|', $field['when_any'][1]) }}" @endif>
    @if(in_array($section,['basic','location','career']) && in_array($name,['display_name','gender','country','city','marital_status','education','occupation','bio']))<span class="profile-legacy-anchor" id="{{ $name }}" aria-hidden="true"></span>@elseif($section==='culture' && $name==='mother_tongue')<span class="profile-legacy-anchor" id="languages" aria-hidden="true"></span>@endif
    @if($field['type'] === 'radio')<fieldset id="{{ $id }}" tabindex="-1"><legend>{{ __($field['label']) }} @if($field['required'] ?? false)<span class="profile-required">*</span>@else<small>{{ __('profile.optional') }}</small>@endif</legend><div class="profile-radio-options">@foreach($options as $key => $label)<label><input type="radio" name="{{ $name }}" value="{{ $key }}" @if($field['required'] ?? false) required @endif @checked((string)$value === (string)$key)><span>{{ __($label) }}</span></label>@endforeach</div></fieldset>
    @elseif($field['type'] === 'checkbox')
        <label class="profile-check"><input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked($value) @if($section === 'notifications' && $name === 'payment') disabled @endif><x-profile-icon :name="$field['icon']" /><span>{{ __($field['label']) }}</span></label>
    @elseif($field['type'] === 'blocked')
        <div class="profile-field-unavailable"><x-profile-icon :name="$field['icon']" /><strong>{{ __($field['label']) }}</strong><span>{{ __('profile_editor.unavailable') }}</span></div>
    @else
        <label for="{{ $id }}">{{ __($field['label']) }} @if(($field['required'] ?? false) || ($field['required_on_continue'] ?? false))<span class="profile-required">*</span>@elseif(!$readonly)<small>{{ __('profile.optional') }}</small>@endif</label>
        <div class="profile-input-wrap"><x-profile-icon :name="$field['icon']" />
        @if(in_array($field['type'], ['select','multi','city']))
            <select id="{{ $id }}" name="{{ $name }}{{ $field['type'] === 'multi' ? '[]' : '' }}" @if($field['type'] === 'multi') multiple size="5" @endif @if($field['required'] ?? false) required @endif @if(empty($options) && !isset($field['parent']) && $field['type'] !== 'city') disabled @endif @if(isset($field['parent'])) data-region-select data-country-select="pf-location-country" @endif @if($field['searchable'] ?? false) data-profile-choice data-custom-choice="{{ !empty($field['custom']) ? 'true' : 'false' }}" data-choice-search="{{ __('profile_editor.search') }}" data-choice-empty="{{ __('profile_editor.no_options') }}" data-choice-remove="{{ __('profile_editor.remove_choice') }}" data-choice-add="{{ __('profile_editor.add_choice') }}" data-choice-label="{{ __($field['label']) }}" @endif aria-describedby="{{ $id }}-error" @error($name) aria-invalid="true" @enderror>
                @if($field['type'] !== 'multi')<option value="">{{ __('profile_editor.choose') }}</option>@endif
                @if(is_scalar($value) && filled($value) && !array_key_exists($value, $options))<option value="{{ $value }}" selected>{{ $value }}</option>@endif
                @foreach($options as $key => $label)<option value="{{ $key }}" @selected(is_array($value) ? in_array((string)$key, array_map('strval',$value), true) : (string)$value === (string)$key)>{{ __($label) }}</option>@endforeach
                @if($field['type'] === 'city')<option value="__other__">{{ __('profile_editor.other_city') }}</option>@endif
                @if(!empty($field['custom']) && $field['type'] === 'select')<option value="__custom__">{{ __('profile_editor.other_specify') }}</option>@endif
            </select>
        @elseif($field['type'] === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" maxlength="{{ $field['max'] ?? 1000 }}" rows="4" @if($field['required_on_continue'] ?? false) required @endif @if($name === 'home_address') autocomplete="street-address" @endif @if($section === 'partner' && $name === 'expectations') placeholder="{{ __('match_preferences.expectations_placeholder') }}" @elseif($section === 'basic' && $name === 'bio') placeholder="{{ __('profile_editor.placeholders.bio') }}" @elseif($section === 'career' && $name === 'career_plans') placeholder="{{ __('profile_editor.placeholders.career_plans') }}" @elseif($section === 'family' && $name === 'family_about') placeholder="{{ __('profile_editor.placeholders.family_about') }}" @endif aria-describedby="{{ $id }}-error" @error($name) aria-invalid="true" @enderror>{{ is_scalar($value) ? $value : '' }}</textarea>
        @else
            <input id="{{ $id }}" @unless($readonly) name="{{ $name }}" @endunless type="{{ in_array($field['type'], ['date','number','tel']) ? $field['type'] : 'text' }}" value="{{ is_scalar($value) ? $value : '' }}" @if($readonly) readonly @endif @if($field['required'] ?? false) required @endif @if($field['type'] === 'number') min="{{ $field['min'] ?? 0 }}" max="{{ $field['max'] ?? 100 }}" @endif @if($field['type'] === 'date') min="1900-01-01" max="{{ \Carbon\CarbonImmutable::today('Asia/Karachi')->subYears(18)->toDateString() }}" @endif maxlength="{{ $field['max'] ?? 120 }}" @if($field['type'] === 'tags' && $section === 'lifestyle' && $name === 'interests') placeholder="{{ __('profile_editor.placeholders.interests') }}" @elseif($field['type'] === 'tags') placeholder="{{ __('profile_editor.tags_hint') }}" @elseif($section === 'basic' && $name === 'weight') placeholder="{{ __('profile_editor.placeholders.weight') }}" @elseif($section === 'basic' && $name === 'headline') placeholder="{{ __('profile_editor.placeholders.headline') }}" @elseif($section === 'career' && in_array($name, ['degree','university','job_title','company'])) placeholder="{{ __('profile_editor.placeholders.'.$name) }}" @elseif($section === 'family' && in_array($name, ['brothers','sisters'])) placeholder="{{ __('profile_editor.placeholders.'.$name) }}" @endif aria-describedby="{{ $id }}-error" @error($name) aria-invalid="true" @enderror>
        @endif
        </div>
        @if(!empty($field['custom']))<div data-choice-fallback class="profile-input-help"><label for="{{ $id }}-custom">{{ __('profile_editor.other_specify') }}</label><input id="{{ $id }}-custom" name="{{ $name }}_custom" type="text" maxlength="{{ $field['type'] === 'multi' ? 80 : 120 }}" value="{{ old($name.'_custom') }}"></div>@endif
        @if($field['type'] === 'multi' && $section !== 'culture' && !($section === 'lifestyle' && $name === 'religious_diet'))<small class="profile-input-help" @if($field['searchable'] ?? false) data-choice-help @endif>{{ __('profile_editor.multi_hint') }}</small>@endif
        @if(($section === 'culture' && in_array($name, ['religion','sect','religious_traditions','ethnicity','mother_tongue','other_languages','religious_practice','cultural_values'])) || ($section === 'family' && $name === 'family_values'))<small class="profile-input-help">{{ __('profile_editor.field_help.'.$name) }}</small>@endif
        @if($section === 'lifestyle' && in_array($name, ['diet','religious_diet','interests']))<small class="profile-input-help">{{ __('profile_editor.field_help.'.$name) }}</small>@endif
        @if($section === 'family' && $name === 'family_involvement')<small class="profile-input-help">{{ __('profile_editor.family_involvement_help') }}</small>@endif
        @if($section === 'culture' && $name === 'caste')<small class="profile-input-help">{{ __('profile_editor.biradari_help') }}</small>@endif
        @if($section === 'basic' && in_array($name,['full_name','display_name']))<small class="profile-input-help">{{ __('profile_editor.'.$name.'_help') }}</small>@endif
        @if($section === 'basic' && $name === 'age')<small class="profile-input-help">{{ __('profile_editor.age_help') }}</small>@endif
        @if($name === 'home_address')<small class="profile-input-help">{{ __('profile_editor.home_address_help') }}</small>@endif
        @if($field['type'] === 'textarea' || $name === 'headline')<small class="profile-char-counter" data-length-for="{{ $id }}" data-length-max="{{ $field['max'] ?? 1000 }}">{{ mb_strlen(is_string($value) ? $value : '') }} / {{ $field['max'] ?? 1000 }}</small>@endif
    @endif
    @if($section === 'location' && $name === 'city')
        <div data-other-city class="profile-other-city"><label for="{{ $id }}-other">{{ __('profile_editor.city_name') }}</label><input id="{{ $id }}-other" name="city_other" type="text" maxlength="120" value="{{ old('city_other') }}" aria-describedby="{{ $id }}-error" @error('city_other') aria-invalid="true" @enderror></div>

        @error('city_other')<p class="field-error">{{ $message }}</p>@enderror
    @endif
    <p class="field-error" id="{{ $id }}-error">@error($name){{ $message }}@enderror @error($name.'.*'){{ $message }}@enderror</p>
</div>
