<?php

namespace App\Modules\Profiles;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileCompletion
{
    public static function requiredFields(User $user, ?Profile $profile, ?MemberProfileDetails $details = null): array
    {
        $values = ProfileEditor::values($user, $profile, null, $details);
        $result = [];
        foreach (['basic', 'location', 'career'] as $section) {
            foreach (ProfileFields::fields($section) as $name => $field) {
                $conditional = $field['required_when'] ?? null;
                $required = ($field['required'] ?? false) || ($conditional && data_get($values, $section.'.'.$conditional[0]) === $conditional[1]);
                if ($required) {
                    $value = data_get($values, $section.'.'.$name);
                    $rules = ['required'];
                    if ($name === 'state') {
                        $rules[] = Rule::in(array_keys(ProfileFields::states(data_get($values, 'location.country'))));
                    } elseif (in_array($field['type'], ['select', 'radio'], true)) {
                        $rules[] = Rule::in(array_keys($field['options']));
                    } elseif ($field['type'] === 'date') {
                        $rules[] = 'date_format:Y-m-d';
                        $rules[] = 'after_or_equal:1900-01-01';
                        $rules[] = 'before_or_equal:'.CarbonImmutable::today('Asia/Karachi')->subYears(18)->toDateString();
                    } elseif ($field['type'] === 'number') {
                        $rules = [...$rules, 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 100)];
                    } else {
                        $rules = [...$rules, 'string', 'max:'.($field['max'] ?? 120)];
                    }
                    $result[$section][$name] = Validator::make(['value' => $value], ['value' => $rules])->passes();
                }
            }
        }

        return $result;
    }

    public static function progress(User $user, ?Profile $profile, ?MemberProfileDetails $details = null): array
    {
        $fields = collect(self::requiredFields($user, $profile, $details))->flatten();
        $filled = $fields->filter()->count();
        $total = $fields->count();

        return ['filled' => $filled, 'total' => $total, 'percent' => $total ? (int) round($filled * 100 / $total) : 100, 'complete' => $filled === $total];
    }

    public static function checklist(User $user, ?Profile $profile, ?Preference $preference, ?MemberProfileDetails $details = null): array
    {
        $sections = [];
        $required = self::requiredFields($user, $profile, $details);
        foreach (['personal' => ['basic', 'location'], 'career' => ['career']] as $key => $groups) {
            $fields = collect($groups)->flatMap(fn ($group) => collect($required[$group] ?? [])->mapWithKeys(fn ($present, $name) => [$group.'.'.$name => $present]));
            $filled = $fields->filter()->count();
            $total = $fields->count();
            $missing = $fields->search(false, true);
            $anchor = $missing === false ? ($key === 'career' ? 'education' : 'display_name') : 'profile-section-'.explode('.', $missing)[0];
            $sections[$key] = ['filled' => $filled, 'total' => $total, 'status' => $filled === $total ? 'complete' : ($filled ? 'in_progress' : 'not_started'),
                'url' => route('profile.edit').'#'.$anchor];
        }
        $sections['languages'] = ['status' => filled($profile?->languages) ? 'saved' : 'not_started', 'url' => route('profile.edit').'#languages', 'optional' => true];
        $hasPreferences = collect(['age_min', 'age_max', 'gender', 'locations', 'education', 'marital_status', 'languages'])
            ->contains(fn ($field) => filled($preference?->{$field}))
            || collect(data_get($details?->data, 'partner', []))->contains(fn ($value) => filled($value));
        $sections['biography'] = ['status' => filled($profile?->bio) ? 'saved' : 'not_started', 'url' => route('profile.edit').'#bio', 'optional' => true];
        $sections['preferences'] = ['status' => $hasPreferences ? 'saved' : 'not_started', 'url' => route('member.preferences'), 'optional' => true];
        $sections['privacy'] = ['status' => $profile !== null ? 'saved' : 'not_started', 'url' => route('settings.edit', ['section' => 'privacy']), 'optional' => true];
        $next = collect($sections)->first(fn ($section) => ! isset($section['optional']) && $section['status'] !== 'complete');

        return ['sections' => $sections, 'next_url' => $next['url'] ?? route('profile.edit'),
            'registration_incomplete' => blank($user->birth_date) || blank($user->adult_declared_at)];
    }
}
