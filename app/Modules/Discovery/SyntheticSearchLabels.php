<?php

namespace App\Modules\Discovery;

use App\Modules\Profiles\ProfileFields;

/** Display canonical choices without changing the values used by search. */
final class SyntheticSearchLabels
{
    public function value(string $field, mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        if (in_array($field, ['country', 'residence_country'], true)) {
            $names = ProfileFields::countries();
            if (! array_key_exists($value, $names)) {
                return $value;
            }
            if (app()->getLocale() === 'ur') {
                static $urdu;
                $urdu ??= json_decode(file_get_contents(resource_path('data/profile-country-ur.json')), true, flags: JSON_THROW_ON_ERROR);

                return $urdu[$value] ?? $names[$value];
            }

            return $names[$value];
        }
        if ($field === 'gender' && in_array($value, ['male', 'female'], true)) {
            return __('search_profiles.'.$value);
        }
        if ($field === 'review_status' && in_array($value, ['reviewed', 'id', 'photo'], true)) {
            return __('search_profiles.review_'.$value);
        }
        if (in_array($field, ['children_status', 'accept_children', 'accept_overseas'], true) && in_array($value, ['yes', 'no', 'exclude_yes'], true)) {
            return __('search_profiles.filter_'.$value);
        }
        if (in_array($field, ['height_min', 'height_max'], true)) {
            return (string) (ProfileFields::fields('basic')['height']['options'][$value] ?? $value);
        }
        if ($field === 'city' && app()->getLocale() === 'ur') {
            $cities = trans('search_cities');

            return is_array($cities) ? ($cities[$value] ?? $value) : $value;
        }
        if ($field === 'city' || $field === 'profile_id') {
            return $value;
        }

        return $this->text($value);
    }

    public function text(string $value): string
    {
        if (app()->getLocale() !== 'ur') {
            return $value;
        }
        $options = trans('search_options');
        if (is_array($options) && isset($options[$value])) {
            return $options[$value];
        }
        $code = array_search($value, ProfileFields::countries(), true);
        if ($code !== false) {
            return $this->value('country', $code);
        }

        return $value;
    }
}
