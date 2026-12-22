<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileEditor;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Validation\ValidationException;

final class ProfilePreferenceSearch
{
    /** Translate saved partner preferences into the supported discovery filters. */
    public function filtersFor(User $user, SyntheticProfileSearch $search): array
    {
        $values = ProfileEditor::values($user, Profile::query()->where('user_id', $user->id)->first(), Preference::query()->where('user_id', $user->id)->first(), MemberProfileDetails::query()->where('user_id', $user->id)->first())['partner'] ?? [];
        $filters = [];
        $residenceMissing = false;
        $ageNotApplied = false;
        $gender = match ($values['looking_for'] ?? null) {
            'bride' => 'female', 'groom' => 'male', default => null
        };
        if ($gender) {
            $filters['gender'] = $gender;
        }
        foreach (['age_min' => 'age_min', 'age_max' => 'age_max', 'height_max' => 'height_max'] as $field => $target) {
            if (is_numeric($values[$field] ?? null)) {
                if (in_array($field, ['age_min', 'age_max'], true) && (int) $values[$field] > 80) {
                    $ageNotApplied = true;

                    continue;
                }
                $filters[$target] = (int) $values[$field];
            }
        }
        if (($values['accept_children'] ?? null) === 'no') {
            $filters['children_status'] = 'exclude_yes';
        }
        foreach (['countries' => 'country', 'marital_statuses' => 'marital_status', 'education_levels' => 'education', 'professions' => 'profession', 'employment_statuses' => 'employment_status', 'religions' => 'religion', 'sects' => 'sect'] as $field => $target) {
            $choices = array_values(array_filter((array) ($values[$field] ?? []), 'filled'));
            $choices = array_values(array_unique(array_diff($choices, ['any'])));
            $valid = [];
            foreach ($choices as $choice) {
                try {
                    $search->validatedFilters($target === 'sect' ? ['religion' => 'Islam', 'sect' => $choice] : [$target => $choice]);
                    $valid[] = $choice;
                } catch (ValidationException) {
                    // Preserve legacy preferences without turning invalid values into exclusions.
                }
            }
            if (count($valid) === 1) {
                $filters[$target] = $valid[0];
            } elseif (count($valid) > 1 && count($valid) <= 20) {
                $filters[$target.'_values'] = $valid;
            }
        }
        $ethnicities = array_values(array_unique(array_intersect((array) ($values['ethnicities'] ?? []), array_keys(ProfileFields::fields('culture')['ethnicity']['options']))));
        if ($ethnicities && count($ethnicities) <= 20) {
            $filters['ethnicity_values'] = $ethnicities;
        }
        if (($filters['religion'] ?? null) !== 'Islam' && ! in_array('Islam', $filters['religion_values'] ?? [], true)) {
            unset($filters['sect'], $filters['sect_values']);
        }
        if (($values['overseas'] ?? null) === 'no') {
            $residence = Profile::query()->where('user_id', $user->id)->value('country');
            if ($residence && array_key_exists($residence, ProfileFields::countries())) {
                // A separate constraint intersects with any chosen preferred countries.
                $filters['residence_country'] = $residence;
            } else {
                $residenceMissing = true;
            }
        }
        // Omit unsupported legacy values so they do not impose an invalid filter.
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            try {
                $search->validatedFilters($key === 'sect' ? ['religion' => 'Islam', 'sect' => $value] : [$key => $value]);
            } catch (ValidationException) {
                unset($filters[$key]);
            }
        }
        if (isset($filters['age_min'], $filters['age_max']) && $filters['age_min'] > $filters['age_max']) {
            unset($filters['age_min'], $filters['age_max']);
        }

        return [$filters, $residenceMissing, $ageNotApplied];
    }

    public function defaultGender(User $user): ?string
    {
        $profileGender = strtolower((string) Profile::query()->where('user_id', $user->id)->value('gender'));
        $memberGender = in_array($profileGender, ['male', 'female'], true) ? $profileGender : match ($user->candidate_role) {
            'bride' => 'female', 'groom' => 'male', default => null,
        };

        return match ($memberGender) {
            'female' => 'male', 'male' => 'female', default => null,
        };
    }
}
