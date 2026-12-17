<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->create(['email' => 'person@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
    }

    private function complete(): array
    {
        return ['display_name' => 'Example', 'gender' => 'Example', 'country' => 'Example', 'city' => 'Example', 'marital_status' => 'Example', 'education' => 'Example', 'occupation' => 'Example', 'languages' => 'Example', 'visibility' => 'private'];
    }

    public function test_member_can_save_draft_complete_it_and_make_it_private_again(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/member/profile')->assertOk();
        $this->assertFalse(ProfileCompletion::progress($user, null)['complete']);
        $this->put('/member/profile', ['visibility' => 'private', 'display_name' => 'Draft'])->assertRedirect(route('profile.edit'));
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'visible' => 0, 'completed_at' => null]);
        $this->put('/member/profile', $this->complete() + ['age_min' => 18, 'age_max' => 40, 'preferred_locations' => 'Quetta'])->assertRedirect();
        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($profile->completed_at);
        $this->assertFalse(ProfileCompletion::progress($user, $profile)['complete']);
        $this->assertFalse($profile->visible);
        $user->forceFill(['profile_created_for' => 'myself', 'candidate_role' => 'bride'])->save();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']];
        $details->save();
        $valid = array_replace($this->complete(), ['gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's"]);
        $this->put('/member/profile', $valid)->assertRedirect();
        $this->assertNotNull($profile->fresh()->completed_at);
        $this->assertFalse($profile->fresh()->visible);
        $this->put('/member/profile', array_replace($valid, ['city' => '', 'visibility' => 'visible']))->assertRedirect();
        $this->assertNull($profile->fresh()->completed_at);
        $this->put('/member/profile', $valid)->assertRedirect();
        $this->assertNotNull($profile->fresh()->completed_at);
        $this->assertFalse($profile->fresh()->visible);
        $this->assertDatabaseCount('profiles', 1);
        $this->assertDatabaseCount('preferences', 1);
    }

    public function test_legacy_member_without_adult_declaration_never_becomes_complete(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/member/profile', $this->complete())->assertRedirect();
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'completed_at' => null]);
    }

    public function test_invalid_preferences_and_visibility_do_not_save_partial_data(): void
    {
        $this->actingAs($this->member());
        $this->put('/member/profile', $this->complete() + ['age_min' => 40, 'age_max' => 18])->assertSessionHasErrors('age_max');
        $this->put('/member/profile', $this->complete() + ['age_min' => 17])->assertSessionHasErrors(['age_min', 'age_max']);
        $this->put('/member/profile', array_replace($this->complete(), ['visibility' => 'public', 'bio' => str_repeat('x', 2001)]))->assertSessionHasErrors(['visibility', 'bio']);
        $this->assertDatabaseCount('profiles', 0);
        $this->assertDatabaseCount('preferences', 0);
    }

    public function test_forged_owner_and_completion_cannot_change_another_profile(): void
    {
        $owner = $this->member();
        $other = User::factory()->create();
        $this->actingAs($owner)->put('/member/profile', $this->complete())->assertRedirect();
        $profile = Profile::where('user_id', $owner->id)->firstOrFail();
        $this->assertFalse(Gate::forUser($other)->allows('manage-profile', [$profile]));
        $this->actingAs($other)->put('/member/profile', ['visibility' => 'private', 'display_name' => 'Other', 'user_id' => $owner->id, 'completed_at' => now()])->assertRedirect();
        $this->assertDatabaseHas('profiles', ['user_id' => $owner->id, 'display_name' => 'Example']);
        $this->assertDatabaseHas('profiles', ['user_id' => $other->id, 'display_name' => 'Other', 'completed_at' => null]);
        $this->get('/member/profile?user_id='.$owner->id)->assertDontSee('value="Example"', false)->assertSee('value="Other"', false);
    }

    public function test_guests_other_roles_and_unverified_members_are_denied(): void
    {
        $this->get('/member/profile')->assertForbidden();
        foreach ([Role::Agent, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/member/profile')->assertForbidden();
            $this->put('/member/profile', $this->complete())->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->create())->get('/member/profile')->assertRedirect(route('verification.notice'));
        $this->put('/member/profile', $this->complete())->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('profiles', 0);
    }

    public function test_preview_is_closed_and_profile_input_is_escaped(): void
    {
        $this->actingAs($this->member())->put('/member/profile', ['display_name' => '<script>bad</script>', 'visibility' => 'private'])->assertRedirect();
        $this->get('/member/profile')->assertSee('&lt;script&gt;bad&lt;/script&gt;', false)->assertDontSee('<script>bad</script>', false);
        config(['identity.accounts_enabled' => false]);
        $this->get('/member/profile')->assertStatus(503);
        $this->put('/member/profile', $this->complete())->assertStatus(503);
    }

    public function test_urdu_form_and_locale_switch_keep_profile_route(): void
    {
        $this->actingAs($this->member())->post('/language', ['locale' => 'ur', 'return_route' => 'profile.edit'])->assertRedirect(route('profile.edit'));
        $this->get('/member/profile')->assertOk()->assertSee('dir="rtl"', false)->assertSee(__('profile.edit', [], 'ur'));
    }
}
