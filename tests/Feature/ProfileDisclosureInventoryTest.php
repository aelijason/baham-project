<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticProfileDisclosure;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileDisclosureInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_authorized_optional_field_requires_its_section_permission(): void
    {
        $member = User::factory()->create();
        $groups = [
            'family' => ['family_values', 'family_type', 'living_arrangement', 'family_involvement'],
            'lifestyle' => ['smoking', 'drinking', 'diet', 'exercise', 'personality', 'interests', 'personal_values', 'marriage_timeline', 'future_living', 'future_children', 'religious_diet'],
            'partner' => ['looking_for', 'age_max', 'height_max', 'marital_statuses', 'accept_children', 'countries', 'religions', 'sects', 'ethnicities', 'overseas', 'education_levels', 'professions', 'employment_statuses'],
        ];
        $data = ['basic' => ['have_children' => 'yes'], 'culture' => ['consented_at' => now()->toIso8601String(), 'ethnicity' => ['Hazara']], 'privacy' => []];
        foreach ($groups as $section => $names) {
            foreach ($names as $name) {
                $options = ProfileFields::fields($section)[$name]['options'];
                $key = array_key_first(array_diff_key($options, ['any' => true]));
                $data[$section][$name] = [$key];
            }
        }
        $data['partner']['religions'] = ['Islam'];
        $data['lifestyle']['dietary_consented_at'] = now()->toIso8601String();
        $data['partner']['expectations'] = 'private-contact-123456789';
        $details = new MemberProfileDetails;
        $details->forceFill(['user_id' => $member->id, 'data' => $data])->save();
        $service = app(SyntheticProfileDisclosure::class);
        $this->assertSame([], $service->sections($member, $details));

        $data['privacy'] = ['disclose_family' => true, 'disclose_lifestyle' => true, 'disclose_partner' => true, 'disclose_ethnicity' => true];
        $details->data = $data;
        $details->save();
        $sections = $service->sections($member, $details);
        foreach ($groups as $section => $names) {
            $labels = array_column($sections[$section], 'label');
            foreach ($names as $name) {
                $this->assertContains(ProfileFields::fields($section)[$name]['label'], $labels, $section.'.'.$name);
            }
        }
        $this->assertContains(ProfileFields::fields('basic')['have_children']['label'], array_column($sections['family'], 'label'));
        $this->assertContains(ProfileFields::fields('culture')['ethnicity']['label'], array_column($sections['culture'], 'label'));
        $this->assertStringNotContainsString('private-contact-123456789', json_encode($sections));

        unset($data['lifestyle']['dietary_consented_at'], $data['culture']['consented_at']);
        $data['privacy']['disclose_ethnicity'] = false;
        $details->data = $data;
        $details->save();
        $sections = $service->sections($member, $details);
        $this->assertArrayNotHasKey('culture', $sections);
        $this->assertNotContains(ProfileFields::fields('lifestyle')['religious_diet']['label'], array_column($sections['lifestyle'], 'label'));
        $this->assertNotContains(ProfileFields::fields('partner')['ethnicities']['label'], array_column($sections['partner'], 'label'));
    }
}
