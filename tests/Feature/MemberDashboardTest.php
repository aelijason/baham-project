<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class MemberDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
    }

    private function member(array $extra = []): User
    {
        return User::factory()->create(array_merge(['email' => 'member@example.invalid', 'password' => 'Synthetic-password-123', 'birth_date' => '2000-01-01', 'adult_declared_at' => now()], $extra));
    }

    private function profile(): array
    {
        return ['display_name' => 'Synthetic candidate', 'gender' => 'Example', 'country' => 'Example', 'city' => 'Example City', 'marital_status' => 'Example', 'education' => 'Example', 'occupation' => 'Example', 'languages' => 'Example', 'visibility' => 'private'];
    }

    public function test_real_member_can_complete_profile_save_preferences_and_see_actual_progress(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/member')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Welcome to Baham')->assertSee('Not added yet');
        $this->get('/member/profile')->assertOk()->assertDontSee(__('profile.preview'));
        $this->put('/member/profile', ['display_name' => 'Draft', 'visibility' => 'private'])->assertRedirect(route('profile.edit'));
        $this->get('/member')->assertSee('Draft');
        $this->put('/member/profile', $this->profile() + ['age_min' => 22, 'age_max' => 35, 'preferred_locations' => 'Example City'])->assertRedirect(route('profile.edit'));
        $this->put('/member/profile/sections/career', ['education' => 'Bachelor\'s', 'employment_status' => 'Employed', 'occupation' => 'Developer'])->assertSessionHasNoErrors();
        $this->get('/member')->assertSee('22–35')->assertSee('Example City');
        $this->assertNull(Profile::sole()->completed_at);
        $this->assertSame($user->id, Profile::sole()->user_id);
        $this->get('/member/discovery-preview')->assertStatus(503);
        $this->get('/member/synthetic-verification')->assertStatus(503);
    }

    public function test_visibility_card_shows_clear_reasons_and_direct_setup_links(): void
    {
        $user = $this->member(['birth_date' => null, 'adult_declared_at' => null]);

        $response = $this->actingAs($user)->get('/member')->assertOk();

        $this->assertEqualsCanonicalizing(['adult', 'profile', 'photo', 'consent', 'hidden'], $response->viewData('discoveryReasons'));
        $response->assertSee(__('member.visibility_title'))
            ->assertSee(__('member.visibility_hidden'))
            ->assertSee(__('member.visibility_steps.adult.title'))
            ->assertSee(__('member.visibility_steps.profile.title'))
            ->assertSee(__('member.visibility_steps.photo.title'))
            ->assertSee(__('member.visibility_steps.consent.title'))
            ->assertSee('href="'.route('profile.edit').'#profile-section-basic"', false)
            ->assertSee('href="'.route('profile.edit').'#profile-section-photos"', false)
            ->assertSee('id="publication-consent"', false)
            ->assertSee('name="candidate_declaration"', false);

        $this->post('/language', ['locale' => 'ur', 'return_route' => 'member.home'])->assertRedirect(route('member.home'));
        $this->get('/member')->assertOk()->assertSee('dir="rtl"', false)->assertSee(__('member.visibility_title'));
    }

    public function test_active_publication_consent_uses_a_filled_burgundy_withdraw_button(): void
    {
        $user = $this->member();
        DB::table('profile_publication_consents')->insert([
            'user_id' => $user->id,
            'consented_at' => now(),
            'version' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)->get('/member')
            ->assertOk()
            ->assertSee('baham-button--burgundy', false)
            ->assertDontSee('baham-button--outline-burgundy', false);
    }

    public function test_checklist_continues_to_next_missing_section_and_optional_details_do_not_change_score(): void
    {
        $user = $this->member();
        $response = $this->actingAs($user)->get('/member')->assertOk();
        $this->assertSame(route('profile.edit').'#profile-section-basic', $response->viewData('checklist')['next_url']);
        $this->assertSame('in_progress', $response->viewData('checklist')['sections']['personal']['status']);
        $this->assertSame('not_started', $response->viewData('checklist')['sections']['career']['status']);
        $this->put('/member/profile', ['display_name' => 'Example', 'gender' => 'Example', 'country' => 'Example', 'city' => 'Example', 'marital_status' => 'Example', 'visibility' => 'private'])->assertRedirect();
        $response = $this->get('/member');
        $this->assertSame('in_progress', $response->viewData('checklist')['sections']['personal']['status']);
        $this->assertSame(route('profile.edit').'#profile-section-basic', $response->viewData('checklist')['next_url']);
        $this->put('/member/profile', ['display_name' => 'Example', 'gender' => 'Example', 'country' => 'Example', 'city' => 'Example', 'marital_status' => 'Example', 'bio' => 'Synthetic introduction', 'age_min' => 22, 'age_max' => 35, 'visibility' => 'private'])->assertRedirect();
        $response = $this->get('/member');
        $this->assertFalse($response->viewData('progress')['complete']);
        $this->assertSame('saved', $response->viewData('checklist')['sections']['biography']['status']);
        $this->assertSame('saved', $response->viewData('checklist')['sections']['preferences']['status']);
        $this->assertSame('saved', $response->viewData('checklist')['sections']['privacy']['status']);
        $this->put('/member/profile', $this->profile())->assertRedirect();
        $this->put('/member/profile/sections/career', ['education' => 'Bachelor\'s', 'employment_status' => 'Employed', 'occupation' => 'Developer'])->assertSessionHasNoErrors();
        $response = $this->get('/member')->assertSee('Continue Profile');
        $this->assertFalse($response->viewData('progress')['complete']);
        $data = $this->profile();
        $data['education'] = '';
        $this->put('/member/profile', $data)->assertRedirect();
        $response = $this->get('/member');
        $this->assertSame('in_progress', $response->viewData('checklist')['sections']['career']['status']);
    }

    public function test_missing_registration_details_are_not_invented_by_checklist(): void
    {
        $user = $this->member(['birth_date' => null, 'adult_declared_at' => null]);
        $this->actingAs($user)->put('/member/profile', $this->profile())->assertRedirect();
        $this->put('/member/profile/sections/career', ['education' => 'Bachelor\'s', 'employment_status' => 'Employed', 'occupation' => 'Developer'])->assertSessionHasNoErrors();
        $response = $this->get('/member')->assertSee(__('completion.registration_help'));
        $this->assertTrue($response->viewData('checklist')['registration_incomplete']);
        $this->assertFalse($response->viewData('progress')['complete']);
        $this->assertNull($user->fresh()->adult_declared_at);
    }

    public function test_checklist_links_have_working_anchors_and_unsupported_services_stay_closed(): void
    {
        $response = $this->actingAs($this->member())->get('/member')->assertOk();
        $profile = $this->get('/member/profile')->assertOk();
        $settings = $this->get('/member/settings')->assertOk();
        foreach ($response->viewData('checklist')['sections'] as $section) {
            $anchor = parse_url($section['url'], PHP_URL_FRAGMENT);
            if ($anchor) {
                if (parse_url($section['url'], PHP_URL_PATH) === route('settings.edit', [], false)) {
                    $settings->assertSee('id="'.$anchor.'"', false);
                } else {
                    $profile->assertSee('id="'.$anchor.'"', false);
                }
            }
        }
        $response->assertDontSee('Upgrade Now')->assertDontSee('Search Matches')->assertDontSee('Identity verified');
        $this->get('/member/discovery-preview')->assertStatus(503);
        $this->get('/member/synthetic-verification')->assertStatus(503);
    }

    public function test_profile_and_preferences_ignore_other_user_ids_and_privilege_fields(): void
    {
        $user = $this->member();
        $other = $this->member(['email' => 'other@example.invalid']);
        $this->actingAs($user)->put('/member/profile', $this->profile() + ['user_id' => $other->id, 'role' => 'admin', 'email_verified_at' => null, 'completed_at' => now()])->assertRedirect();
        $this->assertDatabaseMissing('profiles', ['user_id' => $other->id]);
        $this->assertSame(Role::Member, $user->fresh()->role);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Auth::forgetGuards();
        session()->flush();
        $this->actingAs($other)->get('/member?user_id='.$user->id)->assertDontSee('Synthetic candidate');
        $this->get('/member/profile?user_id='.$user->id)->assertDontSee('value="Synthetic candidate"', false);
    }

    public function test_bad_profile_inputs_do_not_write_and_removing_required_field_restores_draft(): void
    {
        $this->actingAs($this->member())->put('/member/profile', $this->profile() + ['age_min' => 35, 'age_max' => 20])->assertSessionHasErrors('age_max');
        $this->assertDatabaseCount('profiles', 0);
        $this->put('/member/profile', $this->profile())->assertRedirect();
        $data = $this->profile();
        $data['city'] = '';
        $this->put('/member/profile', $data)->assertRedirect();
        $this->assertNull(Profile::sole()->completed_at);
        $this->assertFalse($this->get('/member')->viewData('progress')['complete']);
    }

    public function test_password_change_requires_current_password_keeps_current_session_and_revokes_reset_token(): void
    {
        $user = $this->member();
        Password::createToken($user);
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123'])->assertRedirect(route('member.home'));
        $this->get('/member/settings')->assertOk();
        $oldHash = $user->password;
        $oldRemember = $user->remember_token;
        $oldSession = session()->getId();
        $payload = ['current_password' => 'wrong', 'password' => 'Synthetic-new-password-123', 'password_confirmation' => 'Synthetic-new-password-123'];
        $this->put('/member/settings/password', $payload)->assertSessionHasErrors(['current_password'], null, 'passwordUpdate');
        $this->assertSame($oldHash, $user->fresh()->password);
        $payload['current_password'] = 'Synthetic-password-123';
        $this->put('/member/settings/password', $payload)->assertRedirect(route('settings.edit', ['section' => 'security']))->assertSessionHas('status', __('member.password_saved'));
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $user->id, 'event' => 'password_changed']);
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertNotSame($oldRemember, $user->fresh()->remember_token);
        $this->assertFalse(session()->hasOldInput('password'));
        $this->assertFalse(session()->hasOldInput('current_password'));
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Auth::forgetGuards();
        $this->get('/member/settings')->assertOk();
        $this->assertAuthenticated();
        $this->withSession(['password_hash_web' => $oldHash]);
        Auth::forgetGuards();
        $this->get('/member')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_language_and_account_deletion_are_scoped_for_real_member(): void
    {
        $user = $this->member();
        $other = $this->member(['email' => 'other@example.invalid']);
        $this->actingAs($user)->post('/language', ['locale' => 'ur', 'return_route' => 'settings.edit'])->assertRedirect(route('settings.edit'));
        $this->assertSame('ur', $user->fresh()->locale);
        $this->get('/member/settings')->assertOk()->assertSee('dir="rtl"', false);
        $this->post('/language', ['locale' => 'en', 'return_route' => 'settings.edit']);
        $this->delete('/member/settings/account', ['password' => 'Synthetic-password-123', 'confirm' => 1, 'user_id' => $other->id])->assertRedirect(route('home'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_dashboard_routes_reject_wrong_roles_unverified_users_and_closed_account_mode(): void
    {
        $this->get('/member/profile')->assertForbidden();
        foreach ([Role::Admin, Role::Agent] as $role) {
            session()->flush();
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/member/profile')->assertForbidden();
            $this->get('/member/settings')->assertForbidden();
            $this->put('/member/settings/password', [])->assertForbidden();
        }
        session()->flush();
        $this->actingAs($this->member(['email_verified_at' => null]))->get('/member/profile')->assertRedirect(route('verification.notice'));
        $this->put('/member/settings/password', [])->assertRedirect(route('verification.notice'));
        config(['identity.accounts_enabled' => false]);
        $this->get('/member/profile')->assertStatus(503);
        $this->get('/member/settings')->assertStatus(503);
    }

    public function test_invalid_password_confirmation_and_short_password_do_not_change_account(): void
    {
        $user = $this->member();
        $oldHash = $user->password;
        foreach ([['short', 'short'], ['Synthetic-new-password-123', 'mismatch'], ['Synthetic-password-123', 'Synthetic-password-123']] as [$password, $confirmation]) {
            $this->actingAs($user)->put('/member/settings/password', ['current_password' => 'Synthetic-password-123', 'password' => $password, 'password_confirmation' => $confirmation])
                ->assertSessionHasErrors(['password'], null, 'passwordUpdate');
            $this->assertSame($oldHash, $user->fresh()->password);
        }
    }

    public function test_member_writes_require_csrf_and_password_form_controls_have_unique_ids(): void
    {
        $user = $this->member();
        $response = $this->actingAs($user)->get(route('settings.edit', ['section' => 'management']))->assertOk();
        $response->assertSee('id="deletion-password"', false)->assertSee('aria-controls="deletion-password"', false);
        $this->app->instance('env', 'local');
        try {
            $this->put('/member/settings/password', [])->assertStatus(419);
            $this->put('/member/profile', $this->profile())->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
