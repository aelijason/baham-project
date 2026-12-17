<?php

namespace App\Modules\Profiles\Http;

use App\Modules\Identity\Support\ContactPhone;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileFields;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProfileSectionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['_profile_section' => $this->route('section')]);
        if ($this->route('section') === 'location' && $this->input('city') === '__other__') {
            $this->merge(['city' => $this->input('city_other')]);
        }
        if ($this->route('section') === 'culture') {
            if ($this->input('caste') === '__custom__') {
                $this->merge(['caste' => $this->input('caste_custom')]);
            }
            if ($this->filled('religious_traditions_custom') && is_array($this->input('religious_traditions', []))) {
                $this->merge(['religious_traditions' => [...$this->input('religious_traditions', []), $this->input('religious_traditions_custom')]]);
            }
        }
        if ($this->route('section') === 'lifestyle' && $this->filled('interests_custom') && is_array($this->input('interests', []))) {
            $this->merge(['interests' => [...$this->input('interests', []), $this->input('interests_custom')]]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('manage-profile') ?? false;
    }

    protected function getRedirectUrl(): string
    {
        if ($this->route('section') === 'partner') {
            return route('member.preferences');
        }

        $section = $this->route('section');
        if (in_array($section, ['privacy', 'security', 'notifications'], true)) {
            return route('settings.edit', ['section' => $section === 'security' ? 'account' : $section]);
        }

        return route('profile.edit').'#profile-section-'.$section;
    }

    public function rules(): array
    {
        $section = $this->route('section');
        abort_unless(isset(ProfileFields::sections()[$section]) || $section === 'partner', 404);
        $rules = ['intent' => ['nullable', Rule::in(['save', 'continue'])], '_profile_section' => ['required', Rule::in([$section])]];
        $allowIncompleteDraft = $this->input('intent') === 'save';
        $existing = Profile::query()->where('user_id', $this->user()->id)->first();
        $savedDetails = MemberProfileDetails::query()->where('user_id', $this->user()->id)->first()?->data[$section] ?? [];
        foreach (ProfileFields::fields($section) as $name => $field) {
            if ($field['deferred'] ?? false) {
                $rules[$name] = ['prohibited'];

                continue;
            }
            if (in_array($field['type'], ['readonly', 'blocked'])) {
                $rules[$name] = ['prohibited'];

                continue;
            }
            // The editor has separate Save as Draft and Save & Continue actions.
            // A draft may be incomplete; continue still enforces required fields.
            $required = (($field['required'] ?? false) && ! $allowIncompleteDraft)
                || (($field['required_on_continue'] ?? false) && $this->input('intent') === 'continue');
            $base = [$required ? 'required' : 'nullable'];
            if (isset($field['when_any'])) {
                $base[] = Rule::excludeIf(! in_array($this->input($field['when_any'][0]), $field['when_any'][1], true));
            }
            if ($field['type'] === 'multi') {
                $rules[$name] = [...$base, 'array', 'max:'.($section === 'culture' && $name === 'other_languages' ? 40 : 30)];
                $options = array_map('strval', array_keys($field['options']));
                if ($section === 'culture') {
                    $saved = $savedDetails[$name] ?? [];
                    $options = array_merge($options, is_array($saved) ? $saved : (is_string($saved) ? [$saved] : []));
                }
                $legacy = ['countries' => 'locations', 'education_levels' => 'education', 'marital_statuses' => 'marital_status', 'languages' => 'languages'];
                if ($section === 'partner' && isset($legacy[$name])) {
                    $saved = Preference::query()->where('user_id', $this->user()->id)->value($legacy[$name]);
                    $options = array_merge($options, array_filter(array_map('trim', explode(',', $saved ?? ''))));
                }
                $rules[$name.'.*'] = ! empty($field['custom']) ? ['string', 'distinct', 'max:80'] : ['string', 'distinct', Rule::in($options)];
            } elseif ($field['type'] === 'checkbox') {
                $rules[$name] = ['nullable', 'boolean'];
            } elseif ($name === 'state' && $section === 'location') {
                $rules[$name] = [...$base, 'string', Rule::in(ProfileFields::states(is_string($this->country) ? $this->country : null))];
            } elseif (in_array($field['type'], ['select', 'radio'])) {
                $options = array_map('strval', array_keys($field['options']));
                if ($section === 'partner' && $name === 'age_max') {
                    $savedAge = Preference::query()->where('user_id', $this->user()->id)->value('age_max');
                    if (is_numeric($savedAge) && (int) $savedAge > 80) {
                        $options[] = (string) $savedAge;
                    }
                }
                if ($section === 'family' && $name === 'family_values') {
                    $old = MemberProfileDetails::query()->where('user_id', $this->user()->id)->first()?->data['culture']['family_values'] ?? null;
                    if (is_string($old)) {
                        $options[] = $old;
                    }
                }
                if (in_array($section, ['culture', 'family'], true) && is_string($savedDetails[$name] ?? null)) {
                    $options[] = $savedDetails[$name];
                }
                // Preserve an owner's existing free-text choice from the compact editor;
                // this exception accepts that exact stored value, never a new arbitrary option.
                if (in_array($section, ['basic', 'location', 'career']) && in_array($name, ['marital_status', 'country', 'education', 'occupation']) && filled($existing?->{$name})) {
                    $options[] = $existing->{$name};
                }
                $rules[$name] = ! empty($field['custom']) ? [...$base, 'string', 'max:120'] : [...$base, 'string', Rule::in($options)];
            } elseif ($field['type'] === 'number') {
                $rules[$name] = [...$base, 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 100)];
            } elseif ($field['type'] === 'date') {
                $rules[$name] = [...$base, 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.CarbonImmutable::today('Asia/Karachi')->subYears(18)->toDateString()];
            } else {
                $rules[$name] = [...$base, 'string', 'max:'.($field['max'] ?? 120)];
            }
        }
        if ($section === 'contact') {
            $rules['email'] = ['prohibited'];
        }
        if ($section === 'culture') {
            $rules['sensitive_consent'] = ['nullable', 'boolean'];
            $rules['ethnicity_search_consent'] = ['nullable', 'boolean'];
            $rules['caste_custom'] = ['nullable', 'string', 'max:120'];
            $rules['religious_traditions_custom'] = ['nullable', 'string', 'max:80'];
        }
        if ($section === 'basic') {
            $rules['permission_declaration'] = ['nullable', 'boolean'];
            $rules['candidate_permission'] = ['nullable', 'boolean'];
        }
        if ($section === 'family') {
            foreach (['family_background', 'father_occupation', 'mother_occupation', 'married_brothers', 'married_sisters'] as $removed) {
                $rules[$removed] = ['prohibited'];
            }
        }
        if ($section === 'lifestyle') {
            $rules['interests_custom'] = ['nullable', 'string', 'max:80'];
            $rules['dietary_consent'] = ['nullable', 'boolean'];
            $rules['lifestyle_about'] = ['prohibited'];
        }
        if ($section === 'location') {
            $rules['city_other'] = ['nullable', 'string', 'max:120'];
            foreach (['native_country', 'hometown', 'raised_overseas'] as $removed) {
                $rules[$removed] = ['prohibited'];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $section = $this->route('section');
            if ($section === 'location' && $this->filled('city') && (! $this->filled('country') || ! $this->filled('state'))) {
                $validator->errors()->add('state', 'Choose a country and province or state before entering a city.');
            }
            if ($section === 'culture') {
                foreach (['ethnicity', 'other_languages', 'religious_traditions'] as $field) {
                    if (in_array('Prefer not to say', $this->input($field, []) ?? [], true) && count($this->input($field)) > 1) {
                        $validator->errors()->add($field, __('profile_editor.prefer_alone'));
                    }
                }
            }
            if ($section === 'lifestyle' && $this->filled('religious_diet') && ! $this->boolean('dietary_consent')) {
                $validator->errors()->add('dietary_consent', __('profile_editor.dietary_consent_error'));
            }
            if ($section === 'lifestyle' && in_array('No specific preference', $this->input('religious_diet', []) ?? [], true) && count($this->input('religious_diet')) > 1) {
                $validator->errors()->add('religious_diet', __('profile_editor.no_preference_alone'));
            }
            if ($section === 'basic' && $this->have_children === 'yes' && ! $this->filled('children_count')) {
                $validator->errors()->add('children_count', 'Enter the number of children.');
            }
            if ($section === 'family') {
                foreach (['brothers', 'sisters'] as $key) {
                    if ($this->filled('married_'.$key) && (! $this->filled($key) || $this->input('married_'.$key) > $this->input($key))) {
                        $validator->errors()->add('married_'.$key, 'This cannot exceed the total number of '.$key.'.');
                    }
                }
            }
            if ($section === 'partner') {
                if ($this->filled('sects') && ! in_array('Islam', $this->input('religions', []) ?? [], true)) {
                    $validator->errors()->add('sects', 'Choose Islam to select the available sect options.');
                }
                foreach (['countries', 'education_levels', 'marital_statuses'] as $field) {
                    if (mb_strlen(implode(', ', $this->input($field, []) ?? [])) > 255) {
                        $validator->errors()->add($field, 'Choose fewer options so the selection can be saved.');
                    }
                }
                foreach (array_keys(ProfileFields::fields('partner')) as $key) {
                    $value = $this->input($key);
                    if (is_array($value) && in_array('any', $value) && count($value) > 1) {
                        $validator->errors()->add($key, 'Choose Any on its own, or choose specific preferences.');
                    }
                }
            }
            if ($section === 'culture' && collect(ProfileFields::fields('culture'))->keys()->contains(fn ($key) => $this->filled($key)) && ! $this->boolean('sensitive_consent')) {
                $validator->errors()->add('sensitive_consent', 'Please give permission to save your optional cultural and religious details privately.');
            }
            if ($section === 'contact') {
                foreach (['contact_phone', 'whatsapp', 'alternate', 'guardian_phone'] as $key) {
                    if ($this->filled($key) && ContactPhone::normalize($this->input($key), $this->input('phone_country') ?: 'PK') === null) {
                        $validator->errors()->add($key, __('account.phone_invalid'));
                    }
                }
                if (collect(['guardian_name', 'guardian_relationship', 'guardian_phone'])->contains(fn ($key) => $this->filled($key)) && ! $this->boolean('guardian_consent')) {
                    $validator->errors()->add('guardian_consent', 'Permission is required to save guardian details.');
                }
                if ($this->contact_person === 'guardian' && (! $this->filled('guardian_name') || ! $this->filled('guardian_phone') || ! $this->boolean('guardian_consent'))) {
                    $validator->errors()->add('guardian_name', 'Add the guardian name, phone and permission before choosing Guardian.');
                }
                if ($this->boolean('same_mobile') && ! $this->filled('contact_phone')) {
                    $validator->errors()->add('contact_phone', 'Add your mobile number first.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        return collect(ProfileFields::fields($this->route('section')))->mapWithKeys(fn ($field, $key) => [$key => $field['label']])->all();
    }
}
