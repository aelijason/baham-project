<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\ProfileFields;

/** Explicit opt-in and enumerated values only; never render free text or contact data. */
final class SyntheticProfileDisclosure
{
    public function sections(User $member, ?MemberProfileDetails $details): array
    {
        $data = $details?->data ?? [];
        $privacy = $data['privacy'] ?? [];
        $sections = [];
        if ($this->enabled($privacy['disclose_family'] ?? null)) {
            $sections['family'] = array_merge($this->fields('family', $data['family'] ?? [], ['family_values', 'family_type', 'living_arrangement', 'family_involvement']), $this->fields('basic', $data['basic'] ?? [], ['have_children']));
        }
        if ($this->enabled($privacy['disclose_lifestyle'] ?? null)) {
            $names = ['smoking', 'drinking', 'diet', 'exercise', 'personality', 'interests', 'personal_values', 'marriage_timeline', 'future_living', 'future_children'];
            if (filled(data_get($data, 'lifestyle.dietary_consented_at'))) {
                $names[] = 'religious_diet';
            }
            $sections['lifestyle'] = $this->fields('lifestyle', $data['lifestyle'] ?? [], $names);
        }
        if ($this->enabled($privacy['disclose_ethnicity'] ?? null) && filled(data_get($data, 'culture.consented_at'))) {
            $sections['culture'] = $this->fields('culture', $data['culture'] ?? [], ['ethnicity']);
        }
        if ($this->enabled($privacy['disclose_partner'] ?? null)) {
            $values = $data['partner'] ?? [];
            $preference = Preference::query()->where('user_id', $member->id)->first();
            if ($preference) {
                $values['age_max'] = $preference->age_max;
                $values['looking_for'] = match (strtolower($preference->gender ?? '')) {
                    'female' => 'bride', 'male' => 'groom', default => null
                };
                foreach (['countries' => 'locations', 'education_levels' => 'education', 'marital_statuses' => 'marital_status'] as $field => $column) {
                    $values[$field] = array_values(array_filter(array_map('trim', explode(',', $preference->{$column} ?? ''))));
                }
            }
            $names = ['looking_for', 'age_max', 'height_max', 'marital_statuses', 'accept_children', 'countries', 'religions', 'education_levels', 'professions', 'employment_statuses', 'overseas'];
            if (in_array('Islam', (array) ($values['religions'] ?? []), true)) {
                $names[] = 'sects';
            }
            if ($this->enabled($privacy['disclose_ethnicity'] ?? null)) {
                $names[] = 'ethnicities';
            }
            $sections['partner'] = $this->fields('partner', $values, $names);
        }

        return array_filter($sections);
    }

    private function enabled(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }

    private function fields(string $section, array $values, array $names): array
    {
        $definitions = ProfileFields::fields($section);
        $result = [];
        foreach ($names as $name) {
            $options = $definitions[$name]['options'] ?? [];
            $selected = is_array($values[$name] ?? null) ? $values[$name] : [$values[$name] ?? null];
            $labels = [];
            foreach ($selected as $value) {
                if (is_scalar($value) && $value !== 'any' && array_key_exists((string) $value, $options)) {
                    $labels[] = $options[(string) $value];
                }
            }
            if ($labels) {
                $result[] = ['label' => $definitions[$name]['label'], 'values' => array_values(array_unique($labels))];
            }
        }

        return $result;
    }
}
