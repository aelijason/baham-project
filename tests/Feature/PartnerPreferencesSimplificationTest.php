<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\ProfileFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerPreferencesSimplificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    public function test_fourteen_optional_fields_render_and_legacy_data_survives_saving(): void
    {
        $user = User::factory()->create(['role' => Role::Member]);
        $preference = new Preference;
        $preference->forceFill(['user_id' => $user->id, 'age_min' => 23, 'languages' => 'Urdu'])->save();
        $details = new MemberProfileDetails;
        $details->forceFill(['user_id' => $user->id, 'data' => ['partner' => ['height_min' => '60', 'cities' => 'Quetta']]])->save();
        $response = $this->actingAs($user)->get(route('member.preferences'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertSee('data-preference-reset-dialog', false)->assertSee('aria-labelledby="preference-reset-title"', false)
            ->assertSee('data-preference-reset-cancel', false)->assertSee('data-preference-reset-confirm', false);
        $this->assertCount(14, ProfileFields::fields('partner'));
        $response->assertDontSee('name="age_min"', false)->assertDontSee('name="height_min"', false);
        $this->put(route('profile.section.update', 'partner'), ['age_max' => '35', 'religions' => ['Islam'], 'sects' => ['Sunni'], 'employment_statuses' => ['Employed']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['user_id' => $user->id, 'age_min' => 23, 'age_max' => 35, 'languages' => 'Urdu']);
        $saved = $details->fresh()->data['partner'];
        $this->assertSame('60', $saved['height_min']);
        $this->assertSame('Quetta', $saved['cities']);
        $this->assertSame(['Employed'], $saved['employment_statuses']);
        $this->assertSame(['Sunni'], $saved['sects']);
        $this->put(route('profile.section.update', 'partner'), [])->assertSessionHasNoErrors();
        $this->assertSame('Quetta', $details->fresh()->data['partner']['cities']);
    }

    public function test_sect_dependency_and_selection_validation_are_enforced(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Member]));
        $this->put(route('profile.section.update', 'partner'), ['sects' => ['Sunni']])->assertSessionHasErrors('sects');
        $this->put(route('profile.section.update', 'partner'), ['age_max' => '17', 'employment_statuses' => ['Unknown']])->assertSessionHasErrors(['age_max', 'employment_statuses.0']);
        $this->put(route('profile.section.update', 'partner'), ['countries' => ['PK', 'PK']])->assertSessionHasErrors('countries.0');
        $this->put(route('profile.section.update', 'partner'), ['expectations' => str_repeat('x', 1001)])->assertSessionHasErrors('expectations');
    }

    public function test_other_roles_cannot_read_or_update_member_preferences(): void
    {
        $agent = User::factory()->create(['role' => Role::Agent]);
        $this->actingAs($agent)->get(route('member.preferences'))->assertForbidden();
        $this->put(route('profile.section.update', 'partner'), ['age_max' => '35'])->assertForbidden();
    }

    public function test_age_choices_stop_at_80_and_existing_higher_value_is_preserved(): void
    {
        $user = User::factory()->create(['role' => Role::Member]);
        $this->actingAs($user)->put(route('profile.section.update', 'partner'), ['age_max' => '81'])->assertSessionHasErrors('age_max');
        (new Preference)->forceFill(['user_id' => $user->id, 'age_max' => 90])->save();
        $this->get(route('member.preferences'))->assertOk()->assertSee(__('match_preferences.age_legacy_notice'));
        $this->put(route('profile.section.update', 'partner'), ['age_max' => '90'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['user_id' => $user->id, 'age_max' => 90]);
        $this->put(route('profile.section.update', 'partner'), ['age_max' => '80'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preferences', ['user_id' => $user->id, 'age_max' => 80]);
    }

    public function test_save_displays_preferences_specific_feedback(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Member]));
        $this->put(route('profile.section.update', 'partner'), [])->assertRedirect(route('member.preferences'))
            ->assertSessionHas('preferences_saved', true)->assertSessionMissing('status');
        $this->get(route('member.preferences'))->assertOk()->assertSee('data-toast-region', false)
            ->assertSee('data-toast-type="success"', false)->assertSee(__('match_preferences.saved_title'))
            ->assertSee(__('match_preferences.saved_message'))->assertDontSee('data-preference-saved-message', false)
            ->assertSee('data-preference-reset-dialog', false);
    }
}
