<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Notifications\EmailVerificationCode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RealEmailAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_mode_supports_registration_verification_and_login_without_opening_preview_features(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
        Notification::fake();
        $data = [
            'name' => 'Synthetic member',
            'email' => 'member@example.invalid',
            'birth_date' => CarbonImmutable::today('Asia/Karachi')->subYears(20)->format('Y-m-d'),
            'contact_phone' => '+92 300 0000000',
            'adult_declaration' => '1',
            'profile_created_for' => 'myself',
            'candidate_role' => 'groom',
            'registration_notices' => '1',
            'password' => 'Synthetic-pass-12345',
            'password_confirmation' => 'Synthetic-pass-12345',
        ];
        $this->post('/register', $data)->assertRedirect(route('verification.notice'));
        $user = User::sole();
        $this->assertSame('+923000000000', $user->contact_phone);
        $this->assertNotSame($data['contact_phone'], DB::table('users')->value('contact_phone'));
        $this->assertArrayNotHasKey('contact_phone', $user->toArray());
        Notification::assertSentTo($user, EmailVerificationCode::class);
        $this->assertNull($user->email_verified_at);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]);
        $this->get($url)->assertRedirect(route('verification.notice'));
        $notification = Notification::sent($user, EmailVerificationCode::class)->sole();
        $this->post(route('verification.check'), ['code' => $notification->code])->assertRedirect(route('member.home'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/member/discovery-preview')->assertStatus(503);
        $this->post('/logout')->assertRedirect('/');
        $this->post('/login', ['email' => $data['email'], 'password' => $data['password']])->assertRedirect(route('member.home'));
    }

    public function test_real_account_mode_fails_closed_without_smtp(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'log']);
        $this->post('/register', [])->assertStatus(503);
    }

    public function test_preview_cannot_open_disabled_normal_account_routes(): void
    {
        config(['identity.accounts_enabled' => false, 'identity.preview_enabled' => true, 'mail.default' => 'array']);

        $this->post('/register', [])->assertStatus(503);
        $this->post('/login', [])->assertStatus(503);
        $this->actingAs(User::factory()->create())->get(route('discovery.search'))->assertStatus(503);
        $this->get(route('member.identity-verification'))->assertStatus(503);
    }

    public function test_login_can_remember_a_member(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
        $user = User::factory()->create(['email' => 'member@example.invalid', 'password' => 'Synthetic-pass-12345']);
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-pass-12345', 'remember' => '1'])
            ->assertRedirect(route('member.home'));
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_password_reset_confirms_sent_links_and_reports_unknown_email(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
        Notification::fake();
        $user = User::factory()->create(['email' => 'member@example.invalid']);
        $this->post('/forgot-password', ['email' => ' MEMBER@EXAMPLE.INVALID '])->assertRedirect(route('password.request'))->assertSessionHas('status', __('account.reset_sent'));
        Notification::assertSentTo($user, ResetPassword::class);
        $this->get('/forgot-password')->assertOk()->assertSee(__('account.reset_sent'));
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'missing@example.invalid'])->assertRedirect(route('password.request'))
            ->assertSessionHasErrors(['email' => __('account.email_not_registered')]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'missing@example.invalid']);
        Notification::assertCount(1);
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasErrors(['email' => __('account.reset_wait')]);
        Notification::assertCount(1);
        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Different-synthetic-123',
            'password_confirmation' => 'Different-synthetic-123',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Different-synthetic-123', $user->fresh()->password));
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Another-synthetic-123',
            'password_confirmation' => 'Another-synthetic-123',
        ])->assertSessionHasErrors('email');
    }

    public function test_unknown_reset_email_renders_field_error_without_success(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
        Notification::fake();
        $this->from('/forgot-password')->followingRedirects()->post('/forgot-password', ['email' => 'missing@example.invalid'])
            ->assertOk()->assertSee(__('account.email_not_registered'))->assertDontSee(__('account.reset_sent'));
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }
}
