<?php

namespace App\Modules\Profiles;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Identity\Support\ContactPhone;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;

final class ProfileEditor
{
    public static function values(User $user, ?Profile $profile, ?Preference $preference, ?MemberProfileDetails $details): array
    {
        $data = $details?->data ?? [];
        // Fold legacy preset hobbies into the combined free-form field so older
        // saved selections remain visible and are retained on the next save.
        $savedInterests = $data['lifestyle']['interests'] ?? '';
        $savedInterests = is_string($savedInterests) ? explode(',', $savedInterests) : (is_array($savedInterests) ? $savedInterests : []);
        $legacyHobbies = $data['lifestyle']['hobbies'] ?? [];
        $legacyHobbies = is_array($legacyHobbies) ? $legacyHobbies : [$legacyHobbies];
        $combinedInterests = array_values(array_unique(array_filter(array_map('trim', [...$savedInterests, ...$legacyHobbies]), 'filled')));
        if ($combinedInterests) {
            $data['lifestyle']['interests'] = $combinedInterests;
        }
        $data['family']['family_values'] ??= $data['culture']['family_values'] ?? null;
        if (is_string($data['culture']['ethnicity'] ?? null)) {
            $data['culture']['ethnicity'] = [$data['culture']['ethnicity']];
        }
        // Registration remains authoritative for private account/candidate fields.
        $data['basic'] = array_replace($data['basic'] ?? [], ['full_name' => $user->name, 'birth_date' => $user->birth_date, 'profile_created_for' => $user->profile_created_for]);
        $data['basic']['display_name'] = $profile?->display_name;
        $data['basic']['gender'] = in_array(strtolower($profile?->gender ?? ''), ['male', 'female']) ? strtolower($profile->gender) : match ($user->candidate_role) {
            'groom' => 'male', 'bride' => 'female', default => null
        };
        $data['basic']['marital_status'] = $profile?->marital_status;
        $data['basic']['bio'] = $profile?->bio;
        foreach (['country', 'city'] as $field) {
            $data['location'][$field] = $profile?->{$field};
        }
        foreach (['education', 'occupation'] as $field) {
            $data['career'][$field] = $profile?->{$field};
        }
        $data['contact'] = array_replace($data['contact'] ?? [], ['email' => $user->email, 'contact_phone' => $user->contact_phone]);
        $data['contact']['phone_country'] ??= 'PK';
        if ($user->contact_phone) {
            try {
                $phones = PhoneNumberUtil::getInstance();
                $region = $phones->getRegionCodeForNumber($phones->parse($user->contact_phone, null));
                if ($region && isset(ProfileFields::callingCodes()[$region])) {
                    $data['contact']['phone_country'] = $region;
                }
            } catch (NumberParseException) { /* Preserve the saved selector if an older value cannot be parsed. */
            }
        }
        $data['privacy']['visibility'] = $profile?->visible ? 'visible' : 'private';
        $data['privacy']['photo_visibility'] ??= 'hidden';
        $data['security']['timezone'] ??= 'Asia/Karachi';
        $data['notifications']['promotional'] ??= false;
        $data['notifications']['email'] ??= true;
        $data['notifications']['payment'] = true;
        foreach (['new_interest', 'mutual_match', 'photo_access'] as $supportedNotification) {
            $data['notifications'][$supportedNotification] ??= true;
        }
        if ($preference) {
            $data['partner']['age_min'] = $preference->age_min;
            $data['partner']['age_max'] = $preference->age_max;
            $data['partner']['looking_for'] = match (strtolower($preference->gender ?? '')) {
                'female' => 'bride', 'male' => 'groom', default => 'any'
            };
            foreach (['countries' => 'locations', 'education_levels' => 'education', 'marital_statuses' => 'marital_status', 'languages' => 'languages'] as $field => $column) {
                $data['partner'][$field] = array_values(array_filter(array_map('trim', explode(',', $preference->{$column} ?? ''))));
            }
        }
        foreach (['height_max', 'accept_children', 'overseas'] as $field) {
            if (in_array($data['partner'][$field] ?? null, ['any', 'discussion'], true)) {
                $data['partner'][$field] = null;
            }
        }
        foreach (['marital_statuses', 'countries', 'religions', 'sects', 'ethnicities', 'education_levels', 'professions', 'employment_statuses'] as $field) {
            if (is_array($data['partner'][$field] ?? null)) {
                $data['partner'][$field] = array_values(array_diff($data['partner'][$field], ['any']));
            }
        }

        return $data;
    }

    public static function save(User $actor, string $section, array $input): void
    {
        DB::transaction(function () use ($actor, $section, $input): void {
            $user = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('manage-profile');
            $details = MemberProfileDetails::query()->where('user_id', $user->id)->first() ?? new MemberProfileDetails;
            $details->user_id = $user->id;
            $data = $details->data ?? [];
            $values = [];
            foreach (ProfileFields::fields($section) as $key => $field) {
                if (in_array($field['type'], ['readonly', 'blocked']) || ($field['deferred'] ?? false)) {
                    continue;
                }
                if ($section === 'notifications' && ! array_key_exists($key, $input) && ! in_array($key, ['new_interest', 'mutual_match', 'photo_access'], true)) {
                    continue;
                }
                $values[$key] = $input[$key] ?? ($field['type'] === 'multi' ? [] : ($field['type'] === 'checkbox' ? false : null));
            }
            $profile = Profile::query()->where('user_id', $user->id)->first() ?? new Profile;
            $profile->user_id = $user->id;
            Gate::forUser($user)->authorize('manage-profile', [$profile]);
            if ($section === 'basic') {
                $values['permission_declared_at'] = ! empty($input['permission_declaration']) && ($values['profile_created_for'] ?? $user->profile_created_for) === $user->profile_created_for ? ($data['basic']['permission_declared_at'] ?? now()->toIso8601String()) : null;
                $values['candidate_permission_declared_at'] = ! empty($input['candidate_permission']) && ($values['profile_created_for'] ?? $user->profile_created_for) === $user->profile_created_for ? ($data['basic']['candidate_permission_declared_at'] ?? now()->toIso8601String()) : null;
                foreach (['display_name', 'gender', 'marital_status', 'bio'] as $key) {
                    $profile->{$key} = $values[$key];
                }
                $user->name = $values['full_name'] ?? $user->name;
                $user->birth_date = $values['birth_date'] ?? $user->birth_date;
                if (filled($values['profile_created_for'])) {
                    $user->profile_created_for = $values['profile_created_for'];
                }
                if (in_array($values['gender'], ['male', 'female'])) {
                    $user->candidate_role = $values['gender'] === 'male' ? 'groom' : 'bride';
                }
                if ($values['have_children'] !== 'yes') {
                    $values['children_count'] = null;
                }
                unset($values['full_name'], $values['birth_date'], $values['profile_created_for']);
                $user->save();
            }
            if ($section === 'location') {
                if (! array_key_exists('home_address', $input)) {
                    $values['home_address'] = $data['location']['home_address'] ?? null;
                }
                foreach (['country', 'city'] as $key) {
                    $profile->{$key} = $values[$key];
                }
            }
            if ($section === 'family') {
                unset($data['culture']['family_values']);
            }
            if ($section === 'career') {
                // Hidden current-work fields and deferred income retain their existing private values.
                foreach (['income_currency', 'income_range'] as $key) {
                    if (array_key_exists($key, $data['career'] ?? [])) {
                        $values[$key] = $data['career'][$key];
                    }
                }
                if (! in_array($values['employment_status'], ProfileFields::workingStatuses(), true)) {
                    foreach (['occupation', 'job_title', 'company', 'sector'] as $key) {
                        $values[$key] = $data['career'][$key] ?? ($key === 'occupation' ? $profile->occupation : null);
                    }
                }
                foreach (['education', 'occupation'] as $key) {
                    $profile->{$key} = $values[$key];
                }
            }
            if ($section === 'culture') {
                if (array_key_exists('family_values', $data['culture'] ?? [])) {
                    $values['family_values'] = $data['culture']['family_values'];
                }
                if ($values['religion'] !== 'Islam') {
                    $values['sect'] = null;
                    $values['religious_traditions'] = [];
                }
                $values['consented_at'] = ! empty($input['sensitive_consent']) ? now()->toIso8601String() : null;
                $values['ethnicity_search_consented_at'] = ! empty($input['ethnicity_search_consent']) && ! empty($input['sensitive_consent']) && ! empty($values['ethnicity']) ? now()->toIso8601String() : null;
                $languageValues = array_filter(array_merge([$values['mother_tongue']], $values['other_languages']));
                if ($languageValues) {
                    $profile->languages = implode(', ', array_unique($languageValues));
                } elseif (isset($data['culture'])) {
                    $profile->languages = null;
                }
            }
            if ($section === 'lifestyle') {
                $values['dietary_consented_at'] = ! empty($input['dietary_consent']) ? now()->toIso8601String() : null;
            }
            if ($section === 'partner') {
                if (($data['partner']['accept_children'] ?? null) === 'discussion') {
                    $data['partner']['legacy_accept_children'] ??= 'discussion';
                }
                $preference = Preference::query()->where('user_id', $user->id)->first() ?? new Preference;
                $preference->user_id = $user->id;
                foreach (['age_max'] as $key) {
                    $preference->{$key} = is_numeric($values[$key]) ? (int) $values[$key] : null;
                }
                foreach (['marital_statuses' => 'marital_status', 'countries' => 'locations', 'education_levels' => 'education'] as $key => $column) {
                    $preference->{$column} = empty($values[$key]) || in_array('any', $values[$key]) ? null : implode(', ', $values[$key]);
                }
                $preference->gender = match ($values['looking_for']) {
                    'bride' => 'female', 'groom' => 'male', default => null
                };
                $preference->save();
            }
            if ($section === 'contact') {
                foreach (['contact_phone', 'whatsapp', 'alternate', 'guardian_phone'] as $key) {
                    $values[$key] = filled($values[$key]) ? ContactPhone::normalize($values[$key], $values['phone_country'] ?: 'PK') : null;
                }
                if ($values['same_mobile']) {
                    $values['whatsapp'] = $values['contact_phone'];
                }
                $user->contact_phone = $values['contact_phone'];
                $user->save();
                $values['guardian_consented_at'] = $values['guardian_consent'] ? now()->toIso8601String() : null;
                unset($values['contact_phone']);
            }
            if ($section === 'privacy') {
                // Resuming a previously paused profile requires a fresh visibility choice.
                $wasPaused = (bool) data_get($data, 'privacy.pause');
                $profile->visible = $values['visibility'] === 'visible' && ! $values['pause'] && ! $wasPaused;
            }
            if ($section === 'notifications') {
                $values['payment'] = true;
                $values['promotional'] ??= $data['notifications']['promotional'] ?? false;
                $values['email'] ??= $data['notifications']['email'] ?? true;
            }
            $data[$section] = in_array($section, ['partner', 'notifications'], true) ? array_replace($data[$section] ?? [], $values) : $values;
            $details->data = $data;
            $details->save();
            $profile->completed_at = ProfileCompletion::progress($user, $profile, $details)['complete'] ? ($profile->completed_at ?? now()) : null;
            $profile->save();
            DB::table('member_profile_events')->insert(['user_id' => $user->id, 'section' => $section, 'action' => 'saved', 'created_at' => now()]);
            app(ProfileSearchIndex::class)->refresh($user);
        });
    }
}
