<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Http\ProfileAccountController;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompleteProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function member(array $values = []): User
    {
        return User::factory()->create($values + ['name' => 'Synthetic candidate', 'email' => 'candidate@example.test', 'password' => 'Synthetic-password-123', 'birth_date' => '2000-01-02', 'profile_created_for' => 'daughter', 'candidate_role' => 'bride', 'contact_phone' => '+923001234567', 'adult_declared_at' => now()]);
    }

    private function basic(array $values = []): array
    {
        return $values + ['full_name' => 'Synthetic candidate', 'display_name' => 'Example display', 'birth_date' => '2000-01-02', 'profile_created_for' => 'daughter', 'gender' => 'female', 'marital_status' => 'Never married'];
    }

    private function save(string $section, array $data = [])
    {
        return $this->put('/member/profile/sections/'.$section, $data);
    }

    public function test_private_home_address_is_encrypted_and_reminders_clear_after_saving(): void
    {
        $user = $this->member();
        $address = '42 Example Lane, Example City';
        $this->actingAs($user)->get('/member')->assertSee(__('profile_editor.address_reminder_title'));
        $this->get('/member/profile')->assertSee(__('profile_editor.address_reminder_title'));
        $this->save('location', ['intent' => 'save', 'home_address' => $address])->assertSessionHasNoErrors();
        $details = MemberProfileDetails::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($address, data_get($details->data, 'location.home_address'));
        $this->assertStringNotContainsString($address, DB::table('member_profile_details')->where('user_id', $user->id)->value('data'));
        $this->get('/member')->assertDontSee(__('profile_editor.address_reminder_title'))->assertDontSee($address);
        $this->get('/member/profile')->assertDontSee(__('profile_editor.address_reminder_title'))->assertSee($address);
        $this->save('location', ['intent' => 'save'])->assertSessionHasNoErrors();
        $this->assertSame($address, data_get($details->fresh()->data, 'location.home_address'));
    }

    public function test_address_is_required_when_continuing_but_missing_address_does_not_change_completion(): void
    {
        $user = $this->member();
        $required = ProfileCompletion::requiredFields($user, null, null);
        $this->assertArrayNotHasKey('home_address', $required['location']);
        $this->actingAs($user)->save('location', ['intent' => 'continue', 'nationality' => 'PK', 'country' => 'PK', 'state' => 'Balochistan', 'city' => 'Quetta'])
            ->assertSessionHasErrors('home_address');
        $this->save('location', ['intent' => 'save', 'home_address' => str_repeat('x', 301)])->assertSessionHasErrors('home_address');
        $this->assertNull(session('_old_input.home_address'));
    }

    public function test_ethnicity_search_consent_is_separate_optional_and_revocable(): void
    {
        $this->actingAs($this->member());
        $this->save('culture', ['ethnicity' => ['Hazara'], 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertNull(data_get(MemberProfileDetails::sole()->data, 'culture.ethnicity_search_consented_at'));
        $this->save('culture', ['ethnicity' => ['Hazara'], 'sensitive_consent' => 1, 'ethnicity_search_consent' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull(data_get(MemberProfileDetails::sole()->data, 'culture.ethnicity_search_consented_at'));
        $this->save('culture', ['ethnicity' => ['Hazara'], 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertNull(data_get(MemberProfileDetails::sole()->data, 'culture.ethnicity_search_consented_at'));
    }

    public function test_section_disclosure_controls_are_optional_owner_scoped_and_revocable(): void
    {
        $owner = $this->member();
        $other = User::factory()->create(['email' => 'other@example.test']);
        $this->actingAs($owner)->get(route('settings.edit', ['section' => 'privacy']))->assertOk()->assertSee('name="disclose_family"', false)->assertSee('name="disclose_ethnicity"', false);
        $this->save('privacy', ['visibility' => 'visible', 'photo_visibility' => 'hidden', 'disclose_family' => 1, 'disclose_lifestyle' => 1, 'disclose_partner' => 1, 'disclose_ethnicity' => 1, 'disclose_religion' => 1])->assertSessionHasNoErrors();
        $privacy = MemberProfileDetails::query()->where('user_id', $owner->id)->firstOrFail()->data['privacy'];
        $this->assertEquals(1, $privacy['disclose_family']);
        $this->assertEquals(1, $privacy['disclose_ethnicity']);
        $this->assertNull(MemberProfileDetails::query()->where('user_id', $other->id)->first());
        $this->save('privacy', ['visibility' => 'visible', 'photo_visibility' => 'hidden'])->assertSessionHasNoErrors();
        $privacy = MemberProfileDetails::query()->where('user_id', $owner->id)->firstOrFail()->data['privacy'];
        $this->assertFalse($privacy['disclose_family']);
        $this->assertFalse($privacy['disclose_ethnicity']);
    }

    public function test_all_sections_render_and_registration_is_prefilled_from_authoritative_account_fields(): void
    {
        $user = $this->member();
        $response = $this->actingAs($user)->get('/member/profile')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $profileSections = ['basic', 'location', 'culture', 'career', 'family', 'lifestyle', 'contact'];
        foreach (array_intersect_key(ProfileFields::sections(), array_flip($profileSections)) as $key => [$title]) {
            $response->assertSee('id="profile-section-'.$key.'"', false);
        }
        $values = $response->viewData('editorValues');
        $response->assertSee('placeholder="e.g., Bachelor of Computer Science"', false)
            ->assertSee('placeholder="e.g., University or institute name"', false)
            ->assertSee('placeholder="e.g., Senior teacher"', false)
            ->assertSee('placeholder="e.g., Your employer name"', false)
            ->assertSee('placeholder="e.g., Keep learning and grow in my chosen field."', false)
            ->assertSee('placeholder="e.g., 2"', false)
            ->assertSee('placeholder="Briefly describe your family and the role it plays in your life."', false);
        $response->assertSee('Family structure')
            ->assertSee('How much would you like your family to take part in marriage discussions and decisions?');
        $this->assertSame('Synthetic candidate', $values['basic']['full_name']);
        $this->assertSame('2000-01-02', $values['basic']['birth_date']);
        $this->assertSame('daughter', $values['basic']['profile_created_for']);
        $this->assertSame('female', $values['basic']['gender']);
        $this->assertSame('candidate@example.test', $values['contact']['email']);
        $this->assertSame('+923001234567', $values['contact']['contact_phone']);
        $this->assertNull($values['basic']['display_name']);
        $response->assertDontSee('value="Synthetic-password-123"', false);
        $this->assertDatabaseCount('member_profile_details', 0);
    }

    public function test_profile_uses_one_editor_with_truthful_progress_guidance_and_all_existing_sections(): void
    {
        $response = $this->actingAs($this->member())->get('/member/profile')->assertOk();
        $profileSections = ['basic', 'location', 'culture', 'career', 'family', 'lifestyle', 'contact'];
        $response->assertDontSee('profile-compact-editor', false)->assertDontSee('member-profile-form', false)
            ->assertSee('profile-editor-sidebar', false)->assertSee('Save as Draft')->assertSee('data-length-for="pf-basic-headline"', false)
            ->assertSee('Based on the required profile fields that apply to you.');
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        foreach ($profileSections as $key) {
            $response->assertSee('data-profile-sidebar-step="'.$key.'"', false)->assertSee('data-section-tip="'.$key.'"', false);
        }
        foreach (['profile', 'background'] as $group) {
            $response->assertSee('data-profile-group-tab="'.$group.'"', false)
                ->assertSee('data-profile-section-nav="'.$group.'"', false)
                ->assertSee('data-profile-status-group="'.$group.'"', false);
        }
        $response->assertSee('data-profile-group="background"', false)
            ->assertSee('Background & lifestyle')
            ->assertDontSee('Account & privacy')
            ->assertDontSee('name="email"', false)
            ->assertDontSee('data-profile-group-tab="verification"', false)
            ->assertDontSee('data-profile-group-tab="matches"', false)
            ->assertDontSee('data-profile-panel="partner"', false)
            ->assertSee('id="profile-section-photos"', false)
            ->assertDontSee('id="profile-section-identity"', false);
    }

    public function test_match_preferences_have_a_separate_grouped_flow_and_save_without_entering_profile_setup(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/member/preferences')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Partner Preferences')
            ->assertSee('Basic Preferences')
            ->assertSee('Location &amp; Cultural Background', false)
            ->assertSee('Education &amp; Career', false)
            ->assertSee('data-profile-choices', false)
            ->assertSee('data-profile-choice', false)
            ->assertSee('Any / No preference');

        $this->put('/member/profile/sections/partner', ['age_max' => '35', 'looking_for' => 'groom', 'countries' => ['PK']])
            ->assertRedirect(route('member.preferences'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['age_min' => null, 'age_max' => 35, 'gender' => 'male', 'locations' => 'PK', 'languages' => null]);
        $this->get('/member/profile')->assertOk()->assertDontSee('data-profile-group-tab="matches"', false)->assertDontSee('data-profile-panel="partner"', false);
    }

    public function test_sections_save_independently_preserve_existing_profile_and_keep_new_details_encrypted(): void
    {
        $user = $this->member();
        $other = $this->member(['email' => 'other@example.test']);
        $this->actingAs($user);
        $this->save('basic', $this->basic(['headline' => 'Example headline', 'bio' => 'Example introduction']) + ['user_id' => $other->id, 'role' => 'admin', 'email_verified_at' => null])->assertRedirect(route('profile.edit').'#profile-section-basic');
        $this->save('career', ['education' => "Bachelor's", 'employment_status' => 'Employed', 'occupation' => 'Developer', 'company' => 'Private example company'])->assertSessionHasNoErrors();
        $this->save('family', ['brothers' => 2, 'sisters' => 0, 'family_about' => 'Private example family'])->assertSessionHasNoErrors();
        $this->assertSame('Example display', Profile::sole()->display_name);
        $this->assertSame('Developer', Profile::sole()->occupation);
        $details = MemberProfileDetails::sole();
        $this->assertSame('Example headline', $details->data['basic']['headline']);
        $this->assertSame('Private example family', $details->data['family']['family_about']);
        $raw = DB::table('member_profile_details')->value('data');
        $this->assertStringNotContainsString('Private example', $raw);
        $this->assertArrayNotHasKey('data', $details->toArray());
        $this->assertSame(Role::Member, $user->fresh()->role);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('profiles', ['user_id' => $other->id]);
        $this->assertSame(['user_id', 'section', 'action', 'created_at'], array_values(array_diff(DB::getSchemaBuilder()->getColumnListing('member_profile_events'), ['id'])));
    }

    public static function invalidBasics(): array
    {
        return [[['birth_date' => '2015-01-01'], 'birth_date'], [['birth_date' => '2030-01-01'], 'birth_date'], [['full_name' => ''], 'full_name'], [['display_name' => []], 'display_name'], [['height' => 99], 'height'], [['bio' => str_repeat('x', 1001)], 'bio'], [['have_children' => 'yes'], 'children_count'], [['gender' => 'admin'], 'gender'], [['profile_created_for' => ''], 'profile_created_for'], [['profile_created_for' => 'unknown'], 'profile_created_for'], [['marital_status' => ''], 'marital_status'], [['marital_status' => 'unknown'], 'marital_status'], [['age' => 18], 'age']];
    }

    public function test_basic_drafts_allow_incomplete_required_fields_but_continue_requires_them(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        foreach (['profile_created_for', 'marital_status'] as $field) {
            $data = $this->basic(['intent' => 'save']);
            unset($data[$field]);
            $this->save('basic', $data)->assertSessionHasNoErrors();

            $data['intent'] = 'continue';
            $this->save('basic', $data)->assertSessionHasErrors($field);
        }
        $html = $this->get('/member/profile')->assertOk()->assertSee('Calculated automatically from your date of birth.')->getContent();
        foreach (['profile_created_for', 'marital_status'] as $field) {
            $this->assertMatchesRegularExpression('/<select[^>]*name="'.$field.'"[^>]*\brequired\b/', $html);
        }
        $this->assertMatchesRegularExpression('/<input[^>]*id="pf-basic-age"[^>]*\breadonly\b/', $html);
    }

    #[DataProvider('invalidBasics')]
    public function test_invalid_basic_fields_write_nothing(array $values, string $error): void
    {
        $this->actingAs($this->member());
        $this->save('basic', $this->basic($values))->assertSessionHasErrors($error);
        $this->assertDatabaseCount('profiles', 0);
        $this->assertDatabaseCount('member_profile_details', 0);
    }

    public function test_name_birthdate_and_candidate_choice_update_one_authority_without_forging_declarations(): void
    {
        $user = $this->member(['adult_declared_at' => null]);
        $this->actingAs($user);
        $this->save('basic', $this->basic(['full_name' => 'Updated synthetic name', 'birth_date' => '1999-02-03', 'gender' => 'male', 'have_children' => 'no', 'children_count' => 4]))->assertSessionHasNoErrors();
        $this->assertSame('Updated synthetic name', $user->fresh()->name);
        $this->assertSame('1999-02-03', $user->fresh()->birth_date);
        $this->assertSame('groom', $user->fresh()->candidate_role);
        $this->assertNull($user->fresh()->adult_declared_at);
        $this->assertNull(MemberProfileDetails::sole()->data['basic']['children_count']);
        $this->assertStringNotContainsString('1999-02-03', DB::table('users')->value('birth_date'));
    }

    public function test_basic_section_records_and_can_clear_the_account_managers_permission_declaration(): void
    {
        $this->actingAs($this->member());

        $this->save('basic', $this->basic() + ['permission_declaration' => 1])->assertSessionHasNoErrors();
        $savedAt = MemberProfileDetails::sole()->data['basic']['permission_declared_at'];
        $this->assertNotEmpty($savedAt);

        $this->get('/member/profile')->assertOk()
            ->assertSee('I support my daughter’s decision to look for a match.', false)
            ->assertSee('it does not establish permission to manage someone else’s profile');

        $this->save('basic', $this->basic())->assertSessionHasNoErrors();
        $this->assertNull(MemberProfileDetails::sole()->data['basic']['permission_declared_at']);
    }

    public function test_new_relationships_and_legacy_family_values_are_preserved(): void
    {
        $user = $this->member();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['culture' => ['religion' => 'Islam', 'family_values' => 'Liberal']];
        $details->save();
        $this->actingAs($user)->get('/member/profile')->assertOk();
        $this->assertSame('Liberal', $this->get('/member/profile')->viewData('editorValues')['family']['family_values']);
        $this->save('culture', ['religion' => 'Islam', 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->save('family', ['family_values' => 'Liberal'])->assertSessionHasNoErrors();
        $this->assertSame('Liberal', $details->fresh()->data['family']['family_values']);
        $this->assertArrayNotHasKey('family_values', $details->fresh()->data['culture']);
        foreach (['friend', 'other'] as $choice) {
            $this->save('basic', $this->basic(['profile_created_for' => $choice, 'permission_declaration' => 1]))->assertSessionHasNoErrors();
            $this->assertSame($choice, $user->fresh()->profile_created_for);
            $this->assertNull($details->fresh()->data['basic']['permission_declared_at']);
        }
    }

    public function test_profile_draft_status_navigation_order_and_optional_religion(): void
    {
        $this->actingAs($this->member());
        $this->save('career', ['intent' => 'save', 'education' => "Bachelor's"])->assertSessionHasNoErrors();
        $html = $this->get('/member/profile')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="profile-section-career".*?Section 3 of 7.*?Saved draft/s', $html);
        $this->assertMatchesRegularExpression('/id="profile-section-culture".*?Section 6 of 7/s', $html);
        $this->assertStringContainsString('data-section-tip="photos"', $html);
        $this->save('culture', ['intent' => 'continue'])->assertSessionHasNoErrors();
        $this->save('culture', ['ethnicity' => ['Hazara']])->assertSessionHasErrors('sensitive_consent');
        $this->save('location', ['intent' => 'save', 'country' => 'PK', 'city' => 'Quetta'])->assertSessionHasErrors('state');
    }

    public function test_candidate_permission_and_family_support_are_independent(): void
    {
        $this->actingAs($this->member());
        $this->save('basic', $this->basic() + ['candidate_permission' => 1])->assertSessionHasNoErrors();
        $saved = MemberProfileDetails::sole()->data['basic'];
        $this->assertNotNull($saved['candidate_permission_declared_at']);
        $this->assertNull($saved['permission_declared_at']);
        $this->save('basic', $this->basic() + ['permission_declaration' => 1])->assertSessionHasNoErrors();
        $saved = MemberProfileDetails::sole()->data['basic'];
        $this->assertNull($saved['candidate_permission_declared_at']);
        $this->assertNotNull($saved['permission_declared_at']);
    }

    public function test_country_state_dependency_and_unrecognized_options_are_validated_server_side(): void
    {
        $this->actingAs($this->member());
        $this->save('location', ['country' => 'PK', 'state' => 'California'])->assertSessionHasErrors('state');
        $this->save('location', ['country' => 'XX'])->assertSessionHasErrors('country');
        $state = array_key_first(ProfileFields::states('PK'));
        $this->save('location', ['country' => 'PK', 'state' => $state, 'city' => 'Quetta', 'nationality' => 'AF'])->assertSessionHasNoErrors();
        $this->assertSame('PK', Profile::sole()->country);
        $this->assertSame('Quetta', Profile::sole()->city);
        $this->assertSame($state, MemberProfileDetails::sole()->data['location']['state']);
        $this->assertGreaterThan(240, count(ProfileFields::countries()));
    }

    public function test_location_drafts_allow_missing_required_fields_but_continue_requires_them(): void
    {
        $this->actingAs($this->member());
        foreach (['nationality', 'country', 'state', 'city'] as $field) {
            $data = ['nationality' => 'PK', 'country' => 'PK', 'state' => 'Balochistan', 'city' => 'Quetta', 'intent' => 'save'];
            unset($data[$field]);
            if ($field === 'country') {
                $data['state'] = '';
            }
            if (in_array($field, ['country', 'state'], true)) {
                $data['city'] = '';
            }
            $this->save('location', $data)->assertSessionHasNoErrors();
            $data['intent'] = 'continue';
            $this->save('location', $data)->assertSessionHasErrors($field);
        }
        foreach (['native_country' => 'PK', 'hometown' => 'Example town', 'raised_overseas' => 'yes'] as $field => $value) {
            $this->save('location', ['country' => 'PK', 'city' => 'Quetta', $field => $value])->assertSessionHasErrors($field);
        }
        $this->assertArrayNotHasKey('native_country', MemberProfileDetails::sole()->data['location']);
        $this->save('location', ['nationality' => 'PK', 'country' => 'PK', 'state' => 'Balochistan', 'city' => 'Quetta'])->assertSessionHasNoErrors();
        $this->assertSame('Balochistan', MemberProfileDetails::sole()->data['location']['state']);
        $this->save('location', ['nationality' => 'PK', 'country' => 'PK', 'state' => 'Balochistan', 'city' => 'Quetta', 'residency_status' => 'Citizen'])->assertSessionHasNoErrors();
        $this->assertSame('Citizen', MemberProfileDetails::sole()->data['location']['residency_status']);
        $html = $this->get('/member/profile')->assertOk()->getContent();
        foreach (['native_country', 'hometown', 'raised_overseas'] as $field) {
            $this->assertStringNotContainsString('name="'.$field.'"', $html);
        }
        $this->assertStringNotContainsString('data-option-search', $html);
        $this->assertMatchesRegularExpression('/<details[^>]*class="profile-additional-details"[^>]*>.*?name="residency_status".*?<\/details>/s', $html);
        $this->assertMatchesRegularExpression('/<legend>Willing to relocate\s*<small>Optional<\/small>/', $html);
        $this->assertStringNotContainsString('City not listed?', $html);
        $this->assertStringNotContainsString('licenses/geonames.txt', $html);
        foreach (['nationality', 'country', 'state', 'city'] as $field) {
            $this->assertMatchesRegularExpression('/<(?:select|input)[^>]*name="'.$field.'"[^>]*\brequired\b/', $html);
        }
    }

    public function test_location_cleanup_removes_only_retired_values_and_is_idempotent(): void
    {
        $user = $this->member();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['location' => ['native_country' => 'PK', 'hometown' => 'Synthetic town', 'raised_overseas' => null, 'nationality' => 'PK', 'state' => 'Balochistan', 'residency_status' => 'Citizen'], 'basic' => ['headline' => 'Synthetic headline']];
        $details->save();
        $migration = require database_path('migrations/2026_12_06_000001_remove_retired_profile_location_values.php');
        $migration->up();
        $expected = ['location' => ['nationality' => 'PK', 'state' => 'Balochistan', 'residency_status' => 'Citizen'], 'basic' => ['headline' => 'Synthetic headline']];
        $this->assertSame($expected, $details->fresh()->data);
        $ciphertext = DB::table('member_profile_details')->value('data');
        $this->assertStringNotContainsString('Synthetic headline', $ciphertext);
        $migration->up();
        $this->assertSame($ciphertext, DB::table('member_profile_details')->value('data'));
        $this->assertSame($expected, $details->fresh()->data);
    }

    public function test_city_dropdown_prefills_saved_values_and_other_city_remains_validated(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $this->assertArrayHasKey('Quetta', ProfileFields::cities('PK', 'Balochistan'));
        $this->assertSame([], ProfileFields::cities('../../etc/passwd'));
        $this->save('location', ['nationality' => 'PK', 'country' => 'PK', 'state' => 'Balochistan', 'city' => '__other__', 'city_other' => 'Synthetic city'])->assertSessionHasNoErrors();
        $this->assertSame('Synthetic city', Profile::sole()->city);
        $this->assertArrayNotHasKey('city_other', MemberProfileDetails::sole()->data['location']);
        $html = $this->get('/member/profile')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select[^>]*id="pf-location-city"[^>]*required/', $html);
        $this->assertStringContainsString('value="Synthetic city" selected', $html);
        $this->assertStringNotContainsString('<datalist', $html);
        $this->assertStringContainsString('value="__other__"', $html);
        $this->save('location', ['country' => 'PK', 'city' => '__other__'])->assertSessionHasErrors('city');
        $this->save('location', ['country' => 'PK', 'city' => '__other__', 'city_other' => str_repeat('a', 121)])->assertSessionHasErrors('city');
        $this->save('location', ['country' => 'PK', 'city' => '__other__', 'city_other' => ['invalid']])->assertSessionHasErrors('city');
        $this->assertSame('Synthetic city', Profile::sole()->city);
        $this->save('location', ['country' => ['invalid'], 'state' => ['invalid'], 'city' => 'Quetta'])->assertSessionHasErrors('country');
        $this->get('/member/profile')->assertOk();
    }

    public function test_required_nationality_and_state_must_use_supported_options(): void
    {
        $this->actingAs($this->member());
        $this->save('location', ['nationality' => 'PK', 'country' => 'PK', 'state' => 'unknown', 'city' => 'Quetta'])->assertSessionHasErrors('state');
        $this->save('location', ['nationality' => 'unknown', 'country' => 'PK', 'state' => 'Balochistan', 'city' => 'Quetta'])->assertSessionHasErrors('nationality');
        $this->assertDatabaseCount('member_profile_details', 0);
    }

    public function test_optional_sensitive_and_guardian_data_need_explicit_permission_and_can_be_removed(): void
    {
        $this->actingAs($this->member());
        $this->save('culture', ['religion' => 'Islam', 'sect' => 'Sunni'])->assertSessionHasErrors('sensitive_consent');
        $this->assertDatabaseCount('member_profile_details', 0);
        $this->save('culture', ['religion' => 'Islam', 'sect' => 'Sunni', 'mother_tongue' => 'Hazaragi', 'other_languages' => ['English'], 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Hazaragi, English', Profile::sole()->languages);
        $this->save('culture', ['religion' => 'Prefer not to say', 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Prefer not to say', MemberProfileDetails::sole()->data['culture']['religion']);
        $this->assertNull(Profile::sole()->languages);
        $this->save('contact', ['guardian_name' => 'Example guardian', 'guardian_phone' => '+923001234567'])->assertSessionHasErrors('guardian_consent');
        $this->save('contact', ['guardian_name' => 'Example guardian', 'guardian_phone' => '+923001234567', 'guardian_consent' => 1, 'contact_person' => 'guardian'])->assertSessionHasNoErrors();
        $this->assertNotNull(MemberProfileDetails::sole()->data['contact']['guardian_consented_at']);
    }

    public function test_religion_and_other_cultural_fields_are_optional_and_private(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $fields = ProfileFields::fields('culture');
        $this->assertFalse($fields['religion']['required'] ?? false);
        foreach (array_diff_key($fields, ['religion' => true]) as $field) {
            $this->assertFalse($field['required'] ?? false);
        }
        $this->assertCount(12, $fields['religion']['options']);
        $this->assertArrayHasKey('Baháʼí Faith', $fields['religion']['options']);
        $this->assertArrayHasKey('Ibadi', $fields['sect']['options']);
        $this->assertArrayHasKey('Prefer not to say', $fields['religious_traditions']['options']);
        $this->assertSame($fields['mother_tongue']['options'], $fields['other_languages']['options']);
        $this->get('/member/profile')->assertOk()
            ->assertSee('Religious and cultural details are optional.')
            ->assertSee('Muslim schools of law or community traditions, such as Hanafi or Barelvi. They can overlap; choose any that fit or Prefer not to say.');
        $this->save('culture', [])->assertSessionHasNoErrors();
        $this->save('culture', ['intent' => 'save'])->assertSessionHasNoErrors();
        $payload = ['religion' => 'Islam', 'sect' => 'Sunni', 'religious_traditions' => ['Hanafi', 'Barelvi', 'Synthetic tradition'], 'ethnicity' => ['Hazara', 'Punjabi'], 'caste' => 'Synthetic community', 'mother_tongue' => 'Hazaragi', 'other_languages' => ['English', 'French'], 'religious_practice' => 'Moderately practicing', 'family_values' => 'Balanced traditional and modern', 'cultural_values' => 'Flexible'];
        $this->save('culture', $payload)->assertSessionHasErrors('sensitive_consent');
        $this->save('culture', $payload + ['sensitive_consent' => 1])->assertSessionHasNoErrors();
        $data = MemberProfileDetails::sole()->data['culture'];
        $this->assertSame(['Hazara', 'Punjabi'], $data['ethnicity']);
        $this->assertSame(['Hanafi', 'Barelvi', 'Synthetic tradition'], $data['religious_traditions']);
        $this->assertSame('Synthetic community', $data['caste']);
        $this->assertNotEmpty($data['consented_at']);
        $this->assertSame('Hazaragi, English, French', Profile::sole()->languages);
        $this->assertStringNotContainsString('Synthetic community', DB::table('member_profile_details')->value('data'));
        $this->save('culture', ['religion' => 'Christianity', 'sect' => 'Sunni', 'religious_traditions' => ['Hanafi'], 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertNull(MemberProfileDetails::sole()->data['culture']['sect']);
        $this->assertSame([], MemberProfileDetails::sole()->data['culture']['religious_traditions']);
        $this->assertNull(MemberProfileDetails::sole()->data['culture']['caste']);
        $this->save('culture', ['religion' => 'Prefer not to say', 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Prefer not to say', MemberProfileDetails::sole()->data['culture']['religion']);
        $this->assertNotNull(MemberProfileDetails::sole()->data['culture']['consented_at']);
    }

    public function test_culture_custom_entry_fallback_and_legacy_choices_are_preserved_without_assigning_tribes(): void
    {
        $user = $this->member();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['culture' => ['ethnicity' => 'Hazara', 'religion' => 'Islam', 'sect' => 'Ismaili', 'mother_tongue' => 'Persian', 'religious_practice' => 'Very practicing', 'family_values' => 'Moderate', 'consented_at' => now()->toIso8601String()]];
        $details->save();
        $response = $this->actingAs($user)->get('/member/profile')->assertOk();
        $this->assertSame(['Hazara'], $response->viewData('editorValues')['culture']['ethnicity']);
        $this->assertArrayNotHasKey('caste', $response->viewData('editorValues')['culture']);
        $this->save('culture', ['religion' => 'Islam', 'sect' => 'Ismaili', 'ethnicity' => ['Hazara'], 'mother_tongue' => 'Persian', 'religious_practice' => 'Very practicing', 'family_values' => 'Moderate', 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->save('culture', ['religion' => 'Islam', 'caste' => '__custom__', 'caste_custom' => '<script>synthetic</script>', 'religious_traditions' => ['Hanafi'], 'religious_traditions_custom' => 'Synthetic tradition', 'sensitive_consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Hanafi', 'Synthetic tradition'], $details->fresh()->data['culture']['religious_traditions']);
        $this->get('/member/profile')->assertOk()->assertDontSee('<script>synthetic</script>', false)->assertSee('&lt;script&gt;synthetic&lt;/script&gt;', false);
        $this->assertArrayNotHasKey('caste_custom', $details->fresh()->data['culture']);
    }

    public function test_cultural_choices_reject_unknown_nested_duplicate_and_conflicting_values(): void
    {
        $this->actingAs($this->member());
        foreach ([['religion' => 'unknown'], ['sect' => 'unknown'], ['ethnicity' => ['unknown']], ['ethnicity' => ['Hazara', 'Hazara']], ['ethnicity' => [['Hazara']]], ['ethnicity' => ['Prefer not to say', 'Hazara']], ['other_languages' => ['Prefer not to say', 'Urdu']], ['religious_traditions' => ['Prefer not to say', 'Hanafi']], ['religious_traditions' => [str_repeat('a', 81)]], ['caste' => str_repeat('a', 121)], ['mother_tongue' => 'unknown']] as $payload) {
            $this->save('culture', $payload + ['sensitive_consent' => 1])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('member_profile_details', 0);
        foreach ([Role::Agent, Role::Admin] as $role) {
            session()->flush();
            $this->actingAs(User::factory()->create(['role' => $role]))->put('/member/profile/sections/culture', ['religion' => 'Islam', 'sensitive_consent' => 1])->assertForbidden();
        }
    }

    public function test_family_system_and_optional_religious_dietary_preferences_save_in_their_respective_sections(): void
    {
        $this->actingAs($this->member());
        $this->save('family', ['family_type' => 'Extended family'])->assertSessionHasNoErrors();
        $this->save('lifestyle', ['religious_diet' => ['Halal', 'Vegetarian']])->assertSessionHasErrors('dietary_consent');
        $this->save('lifestyle', ['religious_diet' => ['Halal', 'Vegetarian'], 'dietary_consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Extended family', MemberProfileDetails::sole()->data['family']['family_type']);
        $this->assertSame(['Halal', 'Vegetarian'], MemberProfileDetails::sole()->data['lifestyle']['religious_diet']);
        $this->assertNotEmpty(MemberProfileDetails::sole()->data['lifestyle']['dietary_consented_at']);
        $this->save('lifestyle', ['religious_diet' => ['No specific preference', 'Halal'], 'dietary_consent' => 1])->assertSessionHasErrors('religious_diet');
        $this->save('lifestyle', [])->assertSessionHasNoErrors();
        $this->assertSame([], MemberProfileDetails::sole()->data['lifestyle']['religious_diet']);
        $this->assertNull(MemberProfileDetails::sole()->data['lifestyle']['dietary_consented_at']);
    }

    public function test_lifestyle_combines_legacy_hobbies_with_free_form_interests_without_losing_saved_choices(): void
    {
        $user = $this->member();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['lifestyle' => ['hobbies' => ['Reading', 'Cooking'], 'interests' => 'Hiking, Reading']];
        $details->save();

        $response = $this->actingAs($user)->get('/member/profile')->assertOk();
        $values = $response->viewData('editorValues');
        $this->assertSame(['Hiking', 'Reading', 'Cooking'], $values['lifestyle']['interests']);
        $response->assertSee('Everyday diet')
            ->assertSee('Religious dietary needs')
            ->assertSee('Hobbies & interests')
            ->assertSee('data-profile-field="interests"', false)
            ->assertSee('Your usual food choices')
            ->assertSee('Religious or faith-based food requirements');
        $this->assertArrayNotHasKey('hobbies', ProfileFields::fields('lifestyle'));

        $this->save('lifestyle', ['interests' => $values['lifestyle']['interests']])->assertSessionHasNoErrors();
        $savedLifestyle = $details->fresh()->data['lifestyle'];
        $this->assertSame(['Hiking', 'Reading', 'Cooking'], $savedLifestyle['interests']);
        $this->assertArrayNotHasKey('hobbies', $savedLifestyle);
    }

    public function test_redundant_lifestyle_description_is_removed_and_not_accepted_on_save(): void
    {
        $user = $this->member();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['lifestyle' => ['lifestyle_about' => 'Legacy lifestyle description', 'interests' => 'Reading']];
        $details->save();

        $this->actingAs($user)->get('/member/profile')->assertOk()->assertDontSee('Lifestyle description');
        $this->assertArrayNotHasKey('lifestyle_about', ProfileFields::fields('lifestyle'));
        $this->save('lifestyle', ['lifestyle_about' => 'New description'])->assertSessionHasErrors('lifestyle_about');
        $this->save('lifestyle', ['interests' => ['Reading']])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('lifestyle_about', $details->fresh()->data['lifestyle']);
    }

    public function test_lifestyle_personality_and_values_use_searchable_compact_optional_choices(): void
    {
        $user = $this->member();
        $fields = ProfileFields::fields('lifestyle');
        foreach (['religious_diet', 'personality', 'personal_values'] as $name) {
            $this->assertTrue($fields[$name]['searchable']);
            $this->assertTrue($fields[$name]['compact']);
            $this->assertFalse($fields[$name]['required'] ?? false);
        }

        $response = $this->actingAs($user)->get('/member/profile')->assertOk();
        foreach (['religious_diet', 'personality', 'personal_values'] as $name) {
            $response->assertSee('data-profile-field="'.$name.'"', false);
            $this->assertSame(1, preg_match('/<select[^>]*id="pf-lifestyle-'.$name.'"[^>]*data-profile-choice/s', $response->getContent()));
        }
    }

    public function test_family_and_partner_ranges_and_any_selection_are_consistent(): void
    {
        $this->actingAs($this->member());
        foreach (ProfileFields::fields('family') as $field) {
            $this->assertFalse($field['required'] ?? false);
        }
        $this->save('family', [])->assertSessionHasNoErrors();
        foreach (['family_background', 'father_occupation', 'mother_occupation', 'married_brothers', 'married_sisters'] as $removed) {
            $this->assertArrayNotHasKey($removed, ProfileFields::fields('family'));
        }
        foreach (['family_background', 'father_occupation', 'mother_occupation', 'married_brothers', 'married_sisters'] as $removed) {
            $this->save('family', [$removed => 'synthetic'])->assertSessionHasErrors($removed);
        }
        $this->save('family', ['sisters' => -1])->assertSessionHasErrors('sisters');
        $this->save('partner', ['age_min' => '40', 'age_max' => '20'])->assertSessionHasNoErrors();
        $this->save('partner', ['height_min' => '75', 'height_max' => '60'])->assertSessionHasNoErrors();
        $this->save('partner', ['countries' => ['any', 'PK']])->assertSessionHasErrors('countries.0');
        $this->save('partner', ['countries' => ['XX']])->assertSessionHasErrors('countries.*');
        $this->save('partner', ['age_min' => '22', 'age_max' => '35', 'countries' => ['PK'], 'languages' => ['English'], 'looking_for' => 'groom'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['age_min' => null, 'age_max' => 35, 'gender' => 'male']);
        $this->save('partner', [])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['age_min' => null, 'age_max' => null, 'locations' => null]);
    }

    public function test_contact_prefill_normalizes_numbers_and_does_not_change_verified_email(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $this->save('contact', ['email' => 'changed@example.test'])->assertSessionHasErrors('email');
        $this->save('contact', ['contact_phone' => 'not a number'])->assertSessionHasErrors('contact_phone');
        $this->save('contact', ['phone_country' => 'PK', 'contact_phone' => '03001234567', 'same_mobile' => 1])->assertSessionHasNoErrors();
        $this->assertSame('+923001234567', $user->fresh()->contact_phone);
        $this->assertSame('+923001234567', MemberProfileDetails::sole()->data['contact']['whatsapp']);
        $this->assertSame('candidate@example.test', $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_privacy_pause_and_notifications_are_preferences_not_publication_or_approval(): void
    {
        $this->actingAs($this->member());
        $this->get('/member/profile')->assertOk()->assertDontSee('data-profile-group-tab="account"', false)->assertDontSee('name="email"', false);
        $this->get(route('settings.edit', ['section' => 'privacy']))->assertOk()->assertSee('name="visibility"', false);
        $this->get(route('settings.edit', ['section' => 'notifications']))->assertOk()->assertSee('name="new_interest"', false)->assertDontSee('name="sms"', false);
        $this->save('privacy', ['visibility' => 'visible', 'pause' => 1, 'photo_visibility' => 'verified', 'income_visible' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(Profile::sole()->visible);
        $this->save('privacy', ['anonymous' => 1])->assertSessionHasErrors('anonymous');
        $this->save('notifications', ['payment' => 0, 'new_interest' => 1])->assertSessionHasNoErrors();
        $data = MemberProfileDetails::sole()->data['notifications'];
        $this->assertTrue($data['payment']);
        $this->assertFalse($data['promotional']);
        $this->get('/member/discovery-preview')->assertStatus(503);
        $this->put('/member/profile/sections/identity', ['document_number' => 'synthetic'])->assertNotFound();
    }

    public function test_wrong_roles_unverified_members_and_cross_account_access_are_denied(): void
    {
        foreach ([Role::Agent, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->put('/member/profile/sections/basic', $this->basic())->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->create())->put('/member/profile/sections/basic', $this->basic())->assertRedirect(route('verification.notice'));
        $owner = $this->member();
        $other = $this->member(['email' => 'other@example.test']);
        session()->flush();
        $this->actingAs($owner);
        $this->save('family', ['family_about' => 'Owner-only synthetic family'])->assertSessionHasNoErrors();
        session()->flush();
        $this->actingAs($other)->get('/member/profile?user_id='.$owner->id)->assertDontSee('Owner-only synthetic family');
        $this->save('family', ['user_id' => $owner->id, 'family_about' => 'Other'])->assertSessionHasNoErrors();
        $this->assertSame('Owner-only synthetic family', MemberProfileDetails::query()->where('user_id', $owner->id)->first()->data['family']['family_about']);
    }

    public function test_sensitive_export_requires_password_and_excludes_credentials_and_other_accounts(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $this->save('family', ['family_about' => 'Private export example'])->assertSessionHasNoErrors();
        $this->post('/member/profile/export', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $response = $this->post('/member/profile/export', ['current_password' => 'Synthetic-password-123'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $content = $response->streamedContent();
        $this->assertStringContainsString('Private export example', $content);
        $this->assertStringNotContainsString('Synthetic-password-123', $content);
        $this->assertStringNotContainsString('remember_token', $content);
        $this->assertStringNotContainsString('email_verification_codes', $content);
        $this->assertStringNotContainsString($user->password, $content);
    }

    public function test_csrf_is_enforced_for_new_profile_and_export_writes(): void
    {
        $this->actingAs($this->member());
        $this->app->instance('env', 'local');
        try {
            $this->save('family', [])->assertStatus(419);
            $this->post('/member/profile/export', [])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_profile_saves_do_not_consume_the_separate_export_rate_limit(): void
    {
        $this->actingAs($this->member());
        for ($i = 0; $i < 5; $i++) {
            $this->save('family', [])->assertRedirect();
        }
        $this->post('/member/profile/export', ['current_password' => 'Synthetic-password-123'])->assertOk();
    }

    public function test_existing_compact_preferences_are_prefilled_and_preserved_with_exact_legacy_choices(): void
    {
        $user = $this->member();
        $preference = new Preference;
        $preference->forceFill(['user_id' => $user->id, 'gender' => 'male', 'age_min' => 25, 'age_max' => 40, 'locations' => 'Pakistan, Canada', 'education' => 'Existing qualification', 'languages' => 'Urdu, English', 'marital_status' => 'Never married'])->save();
        $response = $this->actingAs($user)->get('/member/profile')->assertOk();
        $values = $response->viewData('editorValues')['partner'];
        $this->assertSame('groom', $values['looking_for']);
        $this->assertSame(['Pakistan', 'Canada'], $values['countries']);
        $this->assertSame(['Existing qualification'], $values['education_levels']);
        $values['age_min'] = (string) $values['age_min'];
        $values['age_max'] = (string) $values['age_max'];
        $this->save('partner', $values)->assertSessionHasNoErrors();
        $this->assertSame('Existing qualification', $preference->fresh()->education);
        $this->save('partner', ['education_levels' => ['Invented new qualification']])->assertSessionHasErrors('education_levels.0');
    }

    public function test_session_revocation_requires_owner_and_current_password(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->member();
        $other = $this->member(['email' => 'other@example.test']);
        DB::table('sessions')->insert([
            ['id' => str_repeat('a', 40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => str_repeat('b', 40), 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $this->actingAs($user)->get('/member/profile')->assertOk()->assertDontSee('value="'.str_repeat('b', 40).'"', false);
        $ownRef = ProfileAccountController::sessionReference($user->id, str_repeat('a', 40));
        $otherRef = ProfileAccountController::sessionReference($other->id, str_repeat('b', 40));
        $this->get(route('settings.edit', ['section' => 'security']))->assertDontSee(str_repeat('a', 40), false);
        $this->post('/member/profile/sessions/'.$ownRef.'/revoke', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post('/member/profile/sessions/'.$otherRef.'/revoke', ['current_password' => 'Synthetic-password-123'])->assertNotFound();
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('b', 40)]);
        $this->post('/member/profile/sessions/'.$ownRef.'/revoke', ['current_password' => 'Synthetic-password-123'])->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('a', 40)]);
    }

    public function test_bulk_session_revocation_is_password_confirmed_and_owner_scoped(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->member();
        $other = $this->member(['email' => 'other@example.test']);
        DB::table('sessions')->insert([
            ['id' => str_repeat('c', 40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => str_repeat('d', 40), 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $this->actingAs($user)->post(route('profile.sessions.revoke-others'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('c', 40)]);
        $this->post(route('profile.sessions.revoke-others'), ['current_password' => 'Synthetic-password-123'])->assertRedirect(route('settings.edit', ['section' => 'security']));
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('c', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('d', 40)]);
    }

    public function test_resuming_a_paused_profile_stays_hidden_until_visibility_is_selected_again(): void
    {
        $this->actingAs($this->member());
        $this->save('privacy', ['visibility' => 'visible', 'pause' => 1])->assertSessionHasNoErrors();
        $this->save('privacy', ['visibility' => 'visible'])->assertSessionHasNoErrors();
        $this->assertFalse(Profile::sole()->visible);
        $this->save('privacy', ['visibility' => 'visible'])->assertSessionHasNoErrors();
        $this->assertTrue(Profile::sole()->visible);
    }
}
