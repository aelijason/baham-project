<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Support\MemberSecurityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminMfaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'password' => 'Synthetic-password-123']);
    }

    private function enabled(User $user): array
    {
        $mfa = new AdminMfa;
        $mfa->user_id = $user->id;
        $mfa->secret = (new Google2FA)->generateSecretKey(32);
        $mfa->confirmed_at = now();
        $mfa->auth_version = str_repeat('a', 40);
        $mfa->save();

        return [$mfa, app(MemberSecurityService::class)->recoveryCodes($mfa)];
    }

    public function test_enrollment_requires_password_confirms_totp_and_encrypts_secrets(): void
    {
        $admin = $this->admin();
        $this->actingAs(User::factory()->create())->post(route('admin.mfa.start'), ['current_password' => 'Synthetic-password-123'])->assertForbidden();
        session()->flush();
        $this->actingAs($admin)->post(route('admin.mfa.start'), ['current_password' => 'wrong'])->assertForbidden();
        $this->post(route('admin.mfa.start'), ['current_password' => 'Synthetic-password-123'])->assertRedirect(route('admin.settings.security'));
        $mfa = AdminMfa::firstOrFail();
        $this->assertStringNotContainsString($mfa->pending_secret, DB::table('admin_mfa_settings')->value('pending_secret'));
        $this->get(route('admin.settings.security'))->assertOk()->assertSee('data:image/svg+xml;base64,', false)->assertSee($mfa->pending_secret);
        $this->post(route('admin.mfa.confirm'), ['mfa_code' => 'bad'])->assertSessionHasErrors('mfa_code');
        $code = (new Google2FA)->getCurrentOtp($mfa->pending_secret);
        $this->post(route('admin.mfa.confirm'), ['mfa_code' => $code])->assertRedirect(route('admin.settings.security'))->assertSessionHas('recovery_codes');
        $codes = decrypt(session('recovery_codes'));
        $this->assertCount(10, $codes);
        $this->assertFalse(app(MemberSecurityService::class)->consume($mfa->fresh(), $code));
        $this->assertStringNotContainsString($codes[0], DB::table('admin_mfa_settings')->value('recovery_hashes'));
        $this->assertNotNull($mfa->fresh()->confirmed_at);
    }

    public function test_login_challenge_recovery_codes_are_single_use_and_expire(): void
    {
        $admin = $this->admin();
        [$mfa, $codes] = $this->enabled($admin);
        $credentials = ['email' => $admin->email, 'password' => 'Synthetic-password-123', 'remember' => 1];
        $this->post('/login', $credentials)->assertRedirect(route('admin.mfa.challenge'));
        $this->assertGuest();
        $this->post(route('admin.mfa.verify'), ['mfa_code' => 'wrong'])->assertSessionHasErrors('mfa_code');
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $codes[0]])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->post('/logout');
        $this->post('/login', $credentials);
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $codes[0]])->assertSessionHasErrors('mfa_code');
        $this->travel(6)->minutes();
        $this->get(route('admin.mfa.challenge'))->assertStatus(419);
    }

    public function test_enforcement_and_stale_sessions_fail_closed(): void
    {
        $admin = $this->admin();
        config(['identity.admin_mfa_required' => true]);
        $this->actingAs($admin)->get('/admin')->assertRedirect(route('admin.settings.security'));
        $this->get(route('admin.settings.security'))->assertOk();
        [$mfa] = $this->enabled($admin);
        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->withSession(['admin_mfa_version' => 'stale'])->get('/admin/settings')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_production_cannot_disable_enrollment_gate(): void
    {
        $admin = $this->admin();
        config(['identity.admin_mfa_required' => false, 'identity.production_admin_review_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        $this->app->instance('env', 'production');
        try {
            $this->actingAs($admin)->get('/admin')->assertRedirect(route('admin.settings.security'));
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_remember_cookie_without_mfa_session_cannot_enter_admin(): void
    {
        $admin = $this->admin();
        $this->enabled($admin);
        $admin->setRememberToken(str_repeat('z', 60));
        $admin->save();
        $guard = Auth::guard();
        $recaller = $admin->id.'|'.$admin->getRememberToken().'|'.$guard->hashPasswordForCookie($admin->getAuthPassword());
        $this->withCookie($guard->getRecallerName(), $recaller)->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_authenticator_replay_and_expired_enrollment_are_rejected(): void
    {
        $admin = $this->admin();
        [$mfa] = $this->enabled($admin);
        $credentials = ['email' => $admin->email, 'password' => 'Synthetic-password-123'];
        $code = (new Google2FA)->getCurrentOtp($mfa->secret);
        $this->post('/login', $credentials)->assertRedirect(route('admin.mfa.challenge'));
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $code])->assertRedirect('/admin');
        $this->post('/logout');
        $this->post('/login', $credentials);
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $code])->assertSessionHasErrors('mfa_code');
        $this->assertGuest();
    }

    public function test_setup_expires_and_mfa_endpoint_is_rate_limited(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.mfa.start'), ['current_password' => 'Synthetic-password-123']);
        $mfa = AdminMfa::firstOrFail();
        $this->travel(11)->minutes();
        $this->post(route('admin.mfa.confirm'), ['mfa_code' => (new Google2FA)->getCurrentOtp($mfa->pending_secret)])->assertSessionHasErrors('mfa_code');
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('admin.mfa.confirm'), ['mfa_code' => 'wrong'])->assertSessionHasErrors();
        }
        $this->post(route('admin.mfa.confirm'), ['mfa_code' => 'wrong'])->assertTooManyRequests();
        $this->assertNull($mfa->fresh()->confirmed_at);
    }

    public function test_expired_authenticator_code_is_rejected(): void
    {
        $admin = $this->admin();
        [$mfa] = $this->enabled($admin);
        $generator = new Google2FA;
        $code = $generator->oathTotp($mfa->secret, $generator->getTimestamp() - 10);
        $this->post('/login', ['email' => $admin->email, 'password' => 'Synthetic-password-123'])->assertRedirect(route('admin.mfa.challenge'));
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $code])->assertSessionHasErrors('mfa_code');
        $this->assertGuest();
    }

    public function test_recovery_regeneration_requires_both_factors_and_invalidates_old_codes(): void
    {
        $admin = $this->admin();
        [$mfa, $codes] = $this->enabled($admin);
        $this->actingAs($admin)->withSession(['admin_mfa_version' => $mfa->auth_version]);
        $this->post(route('admin.mfa.regenerate'), ['current_password' => 'wrong', 'mfa_code' => $codes[0]])->assertForbidden();
        $this->post(route('admin.mfa.regenerate'), ['current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0]])->assertRedirect(route('admin.settings.security'));
        $newCodes = decrypt(session('recovery_codes'));
        $this->assertCount(10, $newCodes);
        $this->assertFalse(app(MemberSecurityService::class)->consume($mfa->fresh(), $codes[1]));
        $this->assertNotSame(str_repeat('a', 40), $mfa->fresh()->auth_version);
        $this->withSession(['admin_mfa_version' => str_repeat('a', 40)])->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }
}
