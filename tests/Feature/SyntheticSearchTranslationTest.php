<?php

namespace Tests\Feature;

use App\Modules\Discovery\SyntheticSearchLabels;
use App\Modules\Profiles\ProfileFields;
use Tests\TestCase;

class SyntheticSearchTranslationTest extends TestCase
{
    public function test_identity_verification_has_urdu_translation_for_each_english_key(): void
    {
        $english = require base_path('lang/en/identity_verification.php');
        $urdu = require base_path('lang/ur/identity_verification.php');
        foreach ($english as $key => $value) {
            $this->assertArrayHasKey($key, $urdu);
            $this->assertNotSame('', $urdu[$key]);
        }
    }

    public function test_search_interface_keys_have_urdu_translations(): void
    {
        $english = require base_path('lang/en/search_profiles.php');
        $urdu = require base_path('lang/ur/search_profiles.php');
        foreach ($english as $key => $value) {
            $this->assertArrayHasKey($key, $urdu);
            $this->assertNotSame('', $urdu[$key]);
        }
    }

    public function test_canonical_search_options_and_countries_have_urdu_display_values(): void
    {
        app()->setLocale('ur');
        $translations = trans('search_options');
        $labels = app(SyntheticSearchLabels::class);
        $categories = [ProfileFields::fields('basic')['marital_status']['options'], ProfileFields::fields('career')['education']['options'], ProfileFields::fields('career')['occupation']['options'], ProfileFields::employmentStatuses(), ProfileFields::fields('culture')['religion']['options'], ProfileFields::fields('culture')['sect']['options'], ProfileFields::fields('culture')['ethnicity']['options']];
        foreach ($categories as $options) {
            foreach ($options as $label) {
                $this->assertArrayHasKey($label, $translations);
                $this->assertNotSame('', $translations[$label]);
            }
        }
        foreach (['basic' => ['have_children'], 'family' => ['family_values', 'family_type', 'living_arrangement', 'family_involvement'], 'lifestyle' => ['smoking', 'drinking', 'diet', 'religious_diet', 'exercise', 'personality', 'interests', 'personal_values', 'marriage_timeline', 'future_living', 'future_children'], 'partner' => ['looking_for', 'marital_statuses', 'accept_children', 'religions', 'sects', 'ethnicities', 'overseas', 'education_levels', 'professions', 'employment_statuses']] as $section => $names) {
            $fields = ProfileFields::fields($section);
            foreach ($names as $name) {
                $this->assertNotSame($fields[$name]['label'], __($fields[$name]['label']), 'Missing Urdu field label: '.$section.'.'.$name);
                foreach ($fields[$name]['options'] as $label) {
                    $this->assertArrayHasKey($label, $translations, $section.'.'.$name);
                }
            }
        }
        $this->assertSame('پاکستان', $labels->value('country', 'PK'));
        foreach (ProfileFields::countries() as $code => $name) {
            $this->assertNotSame($code, $labels->value('country', $code), $name);
        }
        $this->assertSame('Synthetic City', $labels->value('city', 'Synthetic City'));
        $this->assertSame('کوئٹہ', $labels->value('city', 'Quetta'));
        $this->assertSame('Synthetic custom value', $labels->text('Synthetic custom value'));
    }
}
