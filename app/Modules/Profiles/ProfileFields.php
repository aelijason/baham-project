<?php

namespace App\Modules\Profiles;

use Illuminate\Support\Str;
use libphonenumber\PhoneNumberUtil;

final class ProfileFields
{
    public static function sections(): array
    {
        return ['basic' => ['Basic information', 'user-round'], 'location' => ['Location & nationality', 'map-pin'],
            'culture' => ['Religion & cultural background', 'book-open'], 'career' => ['Education & career', 'graduation-cap'],
            'family' => ['Family information', 'users-round'], 'lifestyle' => ['Lifestyle & personality', 'sparkles'],
            'contact' => ['Contact information', 'contact'],
            'privacy' => ['Privacy & visibility', 'lock'], 'security' => ['Account & security', 'settings'],
            'notifications' => ['Notification preferences', 'bell']];
    }

    public static function fields(string $section): array
    {
        $f = fn ($label, $type = 'text', $options = [], $icon = 'user-round', $extra = []) => array_merge(compact('label', 'type', 'options', 'icon'), $extra);
        $select = fn ($label, $options, $icon = 'chevrons-up-down', $extra = []) => $f($label, 'select', $options, $icon, $extra);
        $multi = fn ($label, $options, $icon = 'list-checks', $extra = []) => $f($label, 'multi', $options, $icon, $extra);
        $yes = ['yes' => 'Yes', 'no' => 'No'];
        $discussion = $yes + ['discussion' => 'Open to discussion'];
        $list = fn ($values) => array_combine($values, $values);
        $marital = $list(['Never married', 'Divorced', 'Widowed', 'Separated', 'Married']);
        $languages = CultureOptions::languages();
        $religions = CultureOptions::religions();
        $sects = CultureOptions::sects();
        $ethnicities = CultureOptions::ethnicities();
        $education = $list(['No formal education', 'Primary', 'Middle', 'Matric', 'Intermediate', 'Diploma', "Bachelor's", "Master's", 'MPhil', 'PhD', 'Other']);
        $professions = $list(['Doctor', 'Dentist', 'Nurse', 'Pharmacist', 'Healthcare professional', 'Engineer', 'Developer', 'IT professional', 'Teacher', 'Academic', 'Accountant', 'Finance professional', 'Lawyer', 'Government employee', 'Military professional', 'Businessperson', 'Farmer', 'Skilled tradesperson', 'Sales professional', 'Marketing professional', 'Designer', 'Journalist', 'Hospitality professional', 'Transport professional', 'Office administrator', 'Social worker', 'Other']);
        $heights = [];
        for ($i = 48; $i <= 84; $i++) {
            $heights[$i] = intdiv($i, 12).'′ '.($i % 12).'″';
        }
        $countries = self::countries();
        $number = fn ($label, $max = 100) => $f($label, 'number', [], 'users', ['min' => 0, 'max' => $max]);
        $text = fn ($label, $max, $icon = 'file-text') => $f($label, 'textarea', [], $icon, ['max' => $max]);
        $habits = $list(['Never', 'Occasionally', 'Regularly', 'Prefer not to say']);
        $currency = $list(['PKR', 'USD', 'AUD', 'CAD', 'GBP', 'EUR', 'AED', 'OMR', 'Other']);
        $any = ['any' => 'Any / No preference'];
        $visibility = ['hidden' => 'Hidden', 'approved' => 'Approved members', 'verified' => 'Verified members'];

        return match ($section) {
            'basic' => [
                'full_name' => $f('Full name (private)', 'text', [], 'user', ['required' => true, 'max' => 100]),
                'display_name' => $f('Display name', 'text', [], 'user-round', ['required' => true, 'max' => 120]),
                'profile_created_for' => $select(__('account.profile_created_for'), ['myself' => __('account.for_myself'), 'son' => __('account.for_son'), 'daughter' => __('account.for_daughter'), 'brother' => __('account.for_brother'), 'sister' => __('account.for_sister'), 'relative' => __('account.for_relative'), 'friend' => __('account.for_friend'), 'other' => __('account.for_other')], 'users', ['required' => true]),
                'gender' => $f('Gender', 'radio', ['male' => 'Male', 'female' => 'Female'], 'users-round', ['required' => true]),
                'birth_date' => $f('Date of birth', 'date', [], 'calendar', ['required' => true]),
                'age' => $f('Age', 'readonly', [], 'calendar-days'),
                'marital_status' => $select('Marital status', $marital, 'heart', ['required' => true]),
                'have_children' => $f('Have children', 'radio', $yes, 'baby'),
                'children_count' => $f('Number of children', 'number', [], 'users', ['min' => 1, 'max' => 100, 'when' => ['have_children', 'yes'], 'required_when' => ['have_children', 'yes']]),
                'height' => $select('Height', $heights, 'ruler'), 'weight' => $f('Weight (kg)', 'number', [], 'weight', ['min' => 1, 'max' => 500]),
                'headline' => $f('Profile headline', 'text', [], 'type', ['max' => 100]), 'bio' => $text('About me', 1000),
            ],
            'location' => [
                'nationality' => $select('Nationality', $countries, 'flag', ['required' => true]),
                'country' => $select('Current country', $countries, 'globe', ['required' => true]),
                'state' => $select('Province / State', [], 'map', ['parent' => 'country', 'required' => true]),
                'city' => $f('Current city', 'city', [], 'map-pin', ['required' => true, 'max' => 120]),
                'home_address' => $f('profile_editor.home_address', 'textarea', [], 'house', ['required_on_continue' => true, 'max' => 300]),
                'residency_status' => $select('Residency status', $list(['Citizen', 'Permanent resident', 'Work visa', 'Student visa', 'Other']), 'id-card'),
                'relocate' => $f('Willing to relocate', 'radio', $discussion, 'plane', ['show_optional' => true]),
            ],
            'culture' => [
                'religion' => $select('Religion', $religions, 'book-open', ['searchable' => true]),
                'sect' => $select('Sect / Denomination', $sects, 'book', ['searchable' => true, 'when' => ['religion', 'Islam']]),
                'religious_traditions' => $multi('Religious traditions', CultureOptions::traditions(), 'book-open', ['searchable' => true, 'custom' => true, 'when' => ['religion', 'Islam']]),
                'ethnicity' => $multi('Ethnicity', $ethnicities, 'users', ['searchable' => true]),
                'caste' => $select('Caste / Biradari / Tribe', CultureOptions::biradaris(), 'network', ['searchable' => true, 'custom' => true]),
                'mother_tongue' => $select('Mother tongue', $languages, 'languages', ['searchable' => true]),
                'other_languages' => $multi('Other languages', $languages, 'languages', ['searchable' => true]),
                'religious_practice' => $select('Religious practice', $list(['Regularly practicing', 'Moderately practicing', 'Occasionally practicing', 'Spiritually inclined', 'Not currently practicing', 'Non-religious', 'Prefer to discuss later', 'Prefer not to say']), 'book-open'),
                'cultural_values' => $select('Cultural values', $list(['Traditional', 'Balanced', 'Modern', 'Flexible']), 'heart-handshake'),
            ],
            'career' => [
                'education' => $select('Highest education', $education, 'graduation-cap', ['required' => true]), 'degree' => $f('Degree / Qualification', 'text', [], 'award'),
                'study_field' => $select('Field of study', $list(['IT', 'Medical', 'Engineering', 'Business', 'Arts', 'Law', 'Education', 'Other']), 'book-open'),
                'university' => $f('University / Institute', 'text', [], 'school'),
                'employment_status' => $select('Employment status', self::employmentStatuses(), 'briefcase', ['required' => true]),
                'occupation' => $select('Profession', $professions, 'briefcase-business', ['when_any' => ['employment_status', self::workingStatuses()]]),
                'job_title' => $f('Job title', 'text', [], 'badge-check', ['when_any' => ['employment_status', self::workingStatuses()]]), 'company' => $f('Company name (private)', 'text', [], 'building-2', ['when_any' => ['employment_status', self::workingStatuses()]]),
                'sector' => $select('Employment sector', $list(['Government', 'Private', 'Freelance', 'Business', 'Other']), 'building', ['when_any' => ['employment_status', self::workingStatuses()]]),
                'income_currency' => $select('Income currency', $currency, 'coins', ['deferred' => true]),
                'income_range' => $select('Monthly income', [], 'wallet', ['deferred' => true]),
                'career_plans' => $text('Career plans', 1000, 'target'),
            ],
            'family' => [
                'family_values' => $select('Family values', $list(['Traditional', 'Moderately traditional', 'Balanced traditional and modern', 'Modern', 'Flexible', 'Prefer to discuss later', 'Prefer not to say']), 'heart-handshake'),
                'family_type' => $select('Family structure', $list(['Joint family', 'Nuclear family', 'Extended family', 'Flexible', 'Other']), 'users'),
                'brothers' => $number('Number of brothers'), 'sisters' => $number('Number of sisters'),
                'living_arrangement' => $select('Living arrangement', $list(['With parents', 'Independently', 'With relatives', 'Other']), 'house'),
                'family_involvement' => $select('Family involvement', $list(['Fully involved', 'Partially involved', 'Not involved yet']), 'heart-handshake'),
                'family_about' => $text('About my family', 1000),
            ],
            'lifestyle' => [
                'smoking' => $select('Smoking habits', $habits, 'cigarette'), 'drinking' => $select('Drinking habits', $habits, 'wine'),
                'diet' => $select('Everyday diet', $list(['Vegetarian', 'Non-vegetarian', 'Vegan', 'Other']), 'utensils'),
                'religious_diet' => $multi('Religious dietary needs', $list(['Halal', 'Kosher', 'Vegetarian', 'Vegan', 'No specific preference', 'Other']), 'utensils', ['searchable' => true, 'compact' => true]),
                'exercise' => $select('Exercise habits', $list(['Regularly', 'Occasionally', 'Rarely']), 'activity'),
                'personality' => $multi('Personality', $list(['Introvert', 'Extrovert', 'Ambivert', 'Friendly', 'Calm', 'Adventurous', 'Ambitious', 'Creative', 'Family-oriented', 'Independent', 'Optimistic', 'Organized', 'Humorous', 'Thoughtful', 'Practical', 'Spontaneous']), 'smile', ['searchable' => true, 'compact' => true]),
                'interests' => $multi('Hobbies & interests', $list(['Reading', 'Traveling', 'Cooking', 'Photography', 'Gaming', 'Technology', 'Fitness', 'Sports', 'Cycling', 'Hiking', 'Gardening', 'Art', 'Music', 'Movies', 'Volunteering', 'Writing', 'Learning languages', 'Business']), 'heart', ['searchable' => true, 'compact' => true, 'custom' => true]),
                'personal_values' => $multi('Personal values', $list(['Honesty', 'Respect', 'Family', 'Faith', 'Independence', 'Loyalty', 'Ambition']), 'gem', ['searchable' => true, 'compact' => true]),
                'marriage_timeline' => $select('Marriage timeline', $list(['Within 3 months', '6 months', '1 year', 'No specific timeline']), 'calendar-clock'),
                'future_living' => $select('Future living preference', $list(['Joint family', 'Independent', 'Open to discussion']), 'house'),
                'future_children' => $select('Future children preference', $list(['Yes', 'No', 'Undecided', 'Open to discussion']), 'baby'),
            ],
            'partner' => [
                'looking_for' => $f('Looking for', 'radio', $any + ['bride' => 'Bride', 'groom' => 'Groom'], 'heart'),
                'age_max' => $select('Maximum age', array_combine(range(18, 80), range(18, 80)), 'calendar-days', ['searchable' => true]),
                'height_max' => $select('Maximum height', $heights, 'ruler', ['searchable' => true]),
                'marital_statuses' => $multi('Preferred marital status', $marital, 'heart', ['searchable' => true, 'compact' => true]),
                'accept_children' => $select('Accept partner with children', $yes, 'baby'),
                'countries' => $multi('Preferred countries', $countries, 'globe', ['searchable' => true, 'compact' => true]),
                'religions' => $multi('Preferred religion', $religions, 'book-open', ['searchable' => true, 'compact' => true]),
                'sects' => $multi('Preferred sect', $sects, 'book-marked', ['searchable' => true, 'compact' => true]),
                'ethnicities' => $multi('Preferred ethnicity', $ethnicities, 'users', ['searchable' => true, 'compact' => true]),
                'overseas' => $f('Accept overseas proposals', 'radio', $any + $yes, 'earth'),
                'education_levels' => $multi('Preferred education', $education, 'graduation-cap', ['searchable' => true, 'compact' => true]),
                'professions' => $multi('Preferred profession', $professions, 'briefcase', ['searchable' => true, 'compact' => true]),
                'employment_statuses' => $multi('Preferred employment status', self::employmentStatuses(), 'briefcase', ['searchable' => true, 'compact' => true]),
                'expectations' => $text('Partner expectations', 1000, 'heart'),
            ],
            'contact' => [
                'phone_country' => $select('Country calling code', self::callingCodes(), 'globe'),
                'contact_phone' => $f('Mobile number', 'tel', [], 'phone', ['max' => 40]),
                'same_mobile' => $f('WhatsApp number same as mobile', 'checkbox', [], 'check-square'),
                'whatsapp' => $f('WhatsApp number', 'tel', [], 'message-circle', ['max' => 40]), 'alternate' => $f('Alternate number', 'tel', [], 'phone-call', ['max' => 40]),
                'guardian_name' => $f('Guardian name', 'text', [], 'user-round'),
                'guardian_relationship' => $select('Guardian relationship', $list(['Father', 'Mother', 'Brother', 'Sister', 'Other']), 'users'),
                'guardian_phone' => $f('Guardian contact number', 'tel', [], 'phone', ['max' => 40]),
                'guardian_consent' => $f('I have permission to save these guardian details privately.', 'checkbox', [], 'shield-check'),
                'contact_person' => $f('Preferred contact person', 'radio', ['myself' => 'Myself', 'guardian' => 'Guardian'], 'contact'),
                'contact_method' => $select('Preferred contact method', $list(['Phone', 'WhatsApp', 'Email']), 'message-square'),
                'contact_time' => $select('Preferred contact time', $list(['Morning', 'Afternoon', 'Evening', 'Anytime']), 'clock'),
            ],
            'privacy' => [
                'visibility' => $f('Profile visibility preference', 'radio', ['private' => 'Hidden', 'visible' => 'Visible when authorized discovery becomes available'], 'eye'),
                'display_name_visibility' => $select('Display name visibility', $list(['Display name', 'First name', 'Profile ID']), 'user-round'),
                'photo_visibility' => $f('Photo visibility preference', 'radio', $visibility, 'images'),
                'income_visible' => $f('Show income', 'checkbox', [], 'wallet'), 'online_visible' => $f('Show online status', 'checkbox', [], 'activity'),
                'last_active_visible' => $f('Show last active status', 'checkbox', [], 'clock'),
                'disclose_family' => $f('Share selected family details, including children status', 'checkbox', [], 'users-round'),
                'disclose_lifestyle' => $f('Share selected lifestyle details with eligible members', 'checkbox', [], 'sparkles'),
                'disclose_partner' => $f('Share selected partner preferences with eligible members', 'checkbox', [], 'heart'),
                'disclose_ethnicity' => $f('Show my ethnicity to eligible members', 'checkbox', [], 'users'),
                'disclose_religion' => $f('Show and allow searches for my religion and sect', 'checkbox', [], 'book-open'),
                'anonymous' => $f('Anonymous browsing', 'blocked', [], 'eye-off'),
                'interests_from' => $select('Who can send interests', ['eligible' => 'All eligible members', 'verified' => 'Verified members'], 'heart'),
                'allow_matchmaking' => $f('Allow personal matchmaking', 'checkbox', [], 'handshake'),
                'blocked_members' => $f('Blocked members', 'blocked', [], 'ban'), 'pause' => $f('Pause profile', 'checkbox', [], 'pause-circle'),
            ],
            'security' => ['timezone' => $select('Preferred timezone', array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()), 'clock')],
            'notifications' => array_combine(
                ['new_match', 'new_interest', 'profile_view', 'mutual_match', 'photo_access', 'contact_unlock', 'membership', 'payment', 'case_updates', 'email', 'sms', 'whatsapp', 'promotional'],
                array_map(fn ($label) => $f($label, 'checkbox', [], 'bell'), ['New match notifications', 'New interest notifications', 'Profile view notifications', 'Mutual match notifications', 'Photo access notifications', 'Contact unlock notifications', 'Membership reminders', 'Payment notifications', 'Matchmaking case updates', 'Email notifications', 'SMS notifications', 'WhatsApp notifications', 'Promotional notifications'])
            ),
            default => [],
        };
    }

    public static function employmentStatuses(): array
    {
        $values = ['Employed', 'Self-employed', 'Business owner', 'Student', 'Homemaker', 'Unemployed', 'Retired'];

        return array_combine($values, $values);
    }

    public static function workingStatuses(): array
    {
        return ['Employed', 'Self-employed', 'Business owner'];
    }

    public static function geography(): array
    {
        static $data;

        return $data ??= json_decode(file_get_contents(resource_path('data/profile-geography.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function countries(): array
    {
        return array_column(self::geography(), 'countryName', 'countryShortCode');
    }

    public static function states(?string $country): array
    {
        foreach (self::geography() as $item) {
            if ($item['countryShortCode'] === $country) {
                return array_column($item['regions'], 'name', 'name');
            }
        }

        return [];
    }

    public static function cities(?string $country, ?string $state = null): array
    {
        if (! preg_match('/^[A-Z]{2}$/D', $country ?? '')) {
            return [];
        }
        $path = public_path('data/profile-cities/'.$country.'.json');
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $region = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', Str::ascii($state ?? '')));
        $cities = $state ? ($data['regions'][$region] ?? $data['all']) : $data['all'];

        return array_combine($cities, $cities);
    }

    public static function callingCodes(): array
    {
        $phones = PhoneNumberUtil::getInstance();
        $result = [];
        foreach (self::countries() as $code => $label) {
            if ($dial = $phones->getCountryCodeForRegion($code)) {
                $result[$code] = $label.' (+'.$dial.')';
            }
        }

        return $result;
    }
}
