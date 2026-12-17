<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\MemberSecurity;
use App\Modules\Identity\Support\MemberSecurityService;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class MemberSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function member(): User
    {
        return User::factory()->create(['email' => 'security@example.test', 'password' => 'Synthetic-password-123']);
    }

    private function enabled(User $user): array
    {
        $security = new MemberSecurity;
        $security->user_id = $user->id;
        $security->secret = (new Google2FA)->generateSecretKey(32);
        $security->confirmed_at = now();
        $security->save();
        $codes = app(MemberSecurityService::class)->recoveryCodes($security);
        app(MemberSecurityService::class)->rotate($user);

        return [$security, $codes];
    }

    public function test_enrollment_requires_password_confirmation_code_and_encrypts_secrets_and_recovery_codes(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/member/security/setup', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('member_security_settings', 0);
        $this->post('/member/security/setup', ['current_password' => 'Synthetic-password-123'])->assertRedirect('/member/security');
        $security = MemberSecurity::firstOrFail();
        $this->assertNull($security->confirmed_at);
        $this->assertStringNotContainsString($security->pending_secret, DB::table('member_security_settings')->value('pending_secret'));
        $response = $this->get('/member/security')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->viewData('qr'));
        $this->post('/member/security/confirm', ['mfa_code' => 'wrong'])->assertSessionHasErrors('mfa_code');
        $code = (new Google2FA)->getCurrentOtp($security->pending_secret);
        $response = $this->post('/member/security/confirm', ['mfa_code' => $code])->assertRedirect('/member/security')->assertSessionHas('recovery_codes');
        $codes = decrypt(session('recovery_codes'));
        $this->assertCount(10, $codes);
        $security->refresh();
        $this->assertNotNull($security->confirmed_at);
        $this->assertNull($security->pending_secret);
        $this->assertFalse(app(MemberSecurityService::class)->consume($security, $code));
        $this->assertStringNotContainsString($codes[0], DB::table('member_security_settings')->value('recovery_hashes'));
        $this->assertStringNotContainsString($security->secret, $security->toJson());
        $this->assertNotNull($user->fresh()->member_security_version);
        $this->assertSame($user->fresh()->member_security_version, session('member_auth_version'));
    }

    public function test_password_step_stays_guest_until_second_factor_and_recovery_codes_are_single_use(): void
    {
        $user = $this->member();
        [$security, $codes] = $this->enabled($user);
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123', 'remember' => 1])->assertRedirect('/login/authenticator');
        $this->assertGuest();
        $this->get('/member/profile')->assertForbidden();
        $this->post('/login/authenticator', ['mfa_code' => 'incorrect'])->assertSessionHasErrors('mfa_code');
        $this->assertGuest();
        $this->post('/login/authenticator', ['mfa_code' => $codes[0]])->assertRedirect('/member');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(9, $security->fresh()->recovery_hashes);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123'])->assertRedirect('/login/authenticator');
        $this->post('/login/authenticator', ['mfa_code' => $codes[0]])->assertSessionHasErrors('mfa_code');
        $this->assertGuest();
    }

    public function test_authenticator_codes_are_consumed_and_challenge_expires_or_password_change_invalidates_it(): void
    {
        $user = $this->member();
        [$security] = $this->enabled($user);
        $credentials = ['email' => $user->email, 'password' => 'Synthetic-password-123'];
        $this->post('/login', $credentials);
        $this->post('/login/authenticator', ['mfa_code' => (new Google2FA)->getCurrentOtp($security->secret)])->assertRedirect('/member');
        $this->post('/logout');
        $this->post('/login', $credentials);
        $this->post('/login/authenticator', ['mfa_code' => (new Google2FA)->getCurrentOtp($security->secret)])->assertSessionHasErrors('mfa_code');
        $this->travel(6)->minutes();
        $this->get('/login/authenticator')->assertStatus(419);
        $this->travelBack();
        $this->post('/login', $credentials);
        $user->password = 'Another-synthetic-password-123';
        $user->save();
        $this->post('/login/authenticator', ['mfa_code' => '123456'])->assertStatus(419);
        $this->assertGuest();
    }

    public function test_old_authenticated_sessions_cannot_bypass_mfa(): void
    {
        $user = $this->member();
        $this->enabled($user);
        $this->actingAs($user->fresh())->get('/member/profile')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertStringNotContainsString('member_security_version', $user->fresh()->toJson());
    }

    public function test_mfa_changes_require_both_factors_rotate_session_version_and_replace_codes(): void
    {
        $user = $this->member();
        [$security, $codes] = $this->enabled($user);
        $this->actingAs($user)->withSession(['member_auth_version' => $user->member_security_version]);
        $oldVersion = $user->member_security_version;
        $this->post('/member/security/change', ['current_password' => 'wrong', 'mfa_code' => $codes[0], 'action' => 'disable'])->assertSessionHasErrors('current_password');
        $this->assertCount(10, $security->fresh()->recovery_hashes);
        $this->post('/member/security/change', ['current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0], 'action' => 'rotate'])->assertRedirect('/member/security');
        $newCodes = decrypt(session('recovery_codes'));
        $this->assertCount(10, $newCodes);
        $this->assertNotSame($oldVersion, $user->fresh()->member_security_version);
        $user->refresh();
        Auth::setUser($user);
        $this->post('/member/security/change', ['current_password' => 'Synthetic-password-123', 'mfa_code' => $newCodes[0], 'action' => 'disable'])->assertRedirect('/member/security');
        $this->assertNull($security->fresh()->secret);
        $this->assertNull($security->fresh()->recovery_hashes);
    }

    public function test_setup_expiry_and_endpoint_rate_limit(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/member/security/setup', ['current_password' => 'Synthetic-password-123']);
        $security = MemberSecurity::firstOrFail();
        $this->travel(11)->minutes();
        $this->post('/member/security/confirm', ['mfa_code' => (new Google2FA)->getCurrentOtp($security->pending_secret)])->assertSessionHasErrors('mfa_code');
        for ($i = 0; $i < 4; $i++) {
            $this->post('/member/security/confirm', ['mfa_code' => 'wrong'])->assertSessionHasErrors();
        }
        $this->post('/member/security/confirm', ['mfa_code' => 'wrong'])->assertTooManyRequests();
        $this->assertNull($security->fresh()->confirmed_at);
    }

    public function test_deactivation_is_password_confirmed_and_login_requires_explicit_reactivation(): void
    {
        $user = $this->member();
        $profile = new Profile;
        $profile->user_id = $user->id;
        $profile->visible = true;
        $profile->save();
        $this->actingAs($user)->post('/member/deactivate', ['current_password' => 'wrong', 'confirm' => 1])->assertSessionHasErrors('current_password');
        $this->assertNull($user->fresh()->member_deactivated_at);
        $this->post('/member/deactivate', ['current_password' => 'Synthetic-password-123', 'confirm' => 1])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotNull($user->fresh()->member_deactivated_at);
        $this->assertFalse($profile->fresh()->visible);
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123'])->assertRedirect('/member/reactivate');
        $this->get('/member/profile')->assertRedirect('/member/reactivate');
        $this->post('/member/profile/export', ['current_password' => 'Synthetic-password-123'])->assertRedirect('/member/reactivate');
        $this->get('/')->assertOk();
        $this->get('/member/reactivate')->assertOk();
        $this->post('/member/reactivate', [])->assertSessionHasErrors('confirm');
        $this->post('/member/reactivate', ['confirm' => 1])->assertRedirect('/member');
        $this->assertNull($user->fresh()->member_deactivated_at);
        $this->assertFalse($profile->fresh()->visible);
        $this->assertDatabaseHas('member_profile_events', ['user_id' => $user->id, 'action' => 'reactivated']);
    }

    public function test_privileged_and_unverified_accounts_cannot_manage_member_security(): void
    {
        foreach ([Role::Agent, Role::Admin] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/member/security')->assertForbidden();
            $this->post('/member/deactivate', ['current_password' => 'password', 'confirm' => 1])->assertForbidden();
        }
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get('/member/security')->assertRedirect('/email/verify');
    }

    public function test_security_writes_enforce_csrf_and_never_flash_second_factor_codes(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $this->app->instance('env', 'local');
        try {
            foreach (['setup', 'confirm', 'change'] as $action) {
                $this->post('/member/security/'.$action)->assertStatus(419);
            }
            $this->post('/member/deactivate')->assertStatus(419);
            $this->post('/member/reactivate')->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->post('/member/security/confirm', ['mfa_code' => 'never-flash-this'])->assertSessionHasErrors('mfa_code')->assertSessionMissing('_old_input.mfa_code');
    }

    public function test_pending_setup_is_bound_to_the_password_confirmed_browser_session(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/member/security/setup', ['current_password' => 'Synthetic-password-123']);
        $security = MemberSecurity::firstOrFail();
        $this->withSession(['mfa_enrollment' => 'another-session']);
        $this->get('/member/security')->assertOk()->assertViewHas('qr', null);
        $this->post('/member/security/confirm', ['mfa_code' => (new Google2FA)->getCurrentOtp($security->pending_secret)])->assertSessionHasErrors('mfa_code');
        $this->assertNull($security->fresh()->confirmed_at);
    }
}
