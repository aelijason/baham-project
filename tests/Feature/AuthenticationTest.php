<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Notifications\EmailVerificationCode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function registration(array $overrides = []): array
    {
        $password = Str::password(24);

        return array_replace([
            'name' => 'Synthetic member',
            'email' => 'synthetic@example.test',
            'birth_date' => CarbonImmutable::today('Asia/Karachi')->subYears(18)->toDateString(),
            'adult_declaration' => '1',
            'profile_created_for' => 'myself',
            'candidate_role' => 'groom',
            'registration_notices' => '1',
            'password' => $password,
            'password_confirmation' => $password,
        ], $overrides);
    }

    public function test_registration_accepts_the_eighteenth_birthday_and_ignores_privilege_fields(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Karachi'));
        $data = $this->registration(['email' => ' SYNTHETIC@EXAMPLE.TEST ', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->get('/register');
        $oldSession = session()->getId();
        $this->post('/register', $data)->assertRedirect(route('verification.notice'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::Member, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('synthetic@example.test', $user->email);
        $this->assertSame('2008-12-03', $user->birth_date);
        $this->assertNotNull($user->adult_declared_at);
        $this->assertNull($user->preview_consent_at);
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertNotSame($data['birth_date'], DB::table('users')->value('birth_date'));
        $this->assertArrayNotHasKey('birth_date', $user->toArray());
        Notification::assertSentTo($user, EmailVerificationCode::class);
        $this->get('/member')->assertRedirect(route('verification.notice'));
        $this->get('/admin')->assertForbidden();
    }

    public function test_normal_registration_does_not_depend_on_preview_or_synthetic_email(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'array']);
        $this->post('/register', $this->registration(['email' => 'member@example.com']))->assertRedirect(route('verification.notice'));
        $user = User::query()->where('email', 'member@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, EmailVerificationCode::class);
        $this->get(route('discovery.search'))->assertRedirect(route('verification.notice'));
    }

    public static function invalidRegistrations(): array
    {
        return [
            'missing birthday' => ['birth_date', '', 'birth_date'],
            'invalid birthday' => ['birth_date', '2000-02-31', 'birth_date'],
            'future birthday' => ['birth_date', '2099-01-01', 'birth_date'],
            'no adult declaration' => ['adult_declaration', '0', 'adult_declaration'],
            'no policy acknowledgement' => ['registration_notices', '0', 'registration_notices'],
            'invalid email' => ['email', 'invalid', 'email'],
            'short password' => ['password', 'short', 'password'],
            'confirmation mismatch' => ['password_confirmation', 'different', 'password'],
            'long unicode password' => ['password', 'پاس'.str_repeat('ک', 40), 'password'],
        ];
    }

    #[DataProvider('invalidRegistrations')]
    public function test_invalid_registration_does_not_create_an_account(string $field, string $value, string $error): void
    {
        $data = $this->registration([$field => $value]);
        $this->post('/register', $data)->assertSessionHasErrors($error);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
        Notification::assertNothingSent();
        $this->assertFalse(session()->hasOldInput('password'));
        $this->assertFalse(session()->hasOldInput('birth_date'));
    }

    public function test_registration_rejects_someone_one_day_short_of_eighteen(): void
    {
        $this->post('/register', $this->registration([
            'birth_date' => CarbonImmutable::today('Asia/Karachi')->subYears(18)->addDay()->toDateString(),
        ]))->assertSessionHasErrors('birth_date');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_email_cannot_register_again_case_insensitively(): void
    {
        User::factory()->create(['email' => 'synthetic@example.test']);
        $this->post('/register', $this->registration(['email' => 'SYNTHETIC@EXAMPLE.TEST']))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', [])->assertSessionHasErrors('email');
        }
        $this->post('/register', $this->registration())->assertStatus(429);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_validation_redisplay_escapes_names_and_never_refills_passwords(): void
    {
        $this->from('/register')->post('/register', $this->registration([
            'name' => '<script>alert("synthetic")</script>', 'registration_notices' => '0',
        ]))->assertRedirect('/register');
        $this->get('/register')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(', false);
        $this->assertFalse(session()->hasOldInput('password'));
        $this->assertFalse(session()->hasOldInput('birth_date'));
    }

    public function test_preview_is_closed_when_disabled_in_production_or_with_real_mail(): void
    {
        config(['identity.accounts_enabled' => false, 'identity.preview_enabled' => false]);
        $this->get('/register')->assertOk()->assertSee('Registration is not open yet.');
        $this->post('/register', $this->registration())->assertStatus(503);
        config(['identity.preview_enabled' => true, 'mail.default' => 'smtp']);
        $this->get('/login')->assertOk()->assertSee('Member login is not available yet.');
        config(['mail.default' => 'array']);
        $this->app->instance('env', 'production');
        try {
            $csrf = Str::random(40);
            $this->withSession(['_token' => $csrf])->post('/register', $this->registration(['_token' => $csrf]))->assertStatus(503);
            $this->get('/forgot-password')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_rotates_session_and_logout_invalidates_it_and_the_csrf_token(): void
    {
        $password = Str::password(24);
        $user = User::factory()->create(['email' => 'synthetic@example.test', 'password' => $password]);
        $this->get('/login');
        $oldSession = session()->getId();
        $this->withSession(['url.intended' => 'https://invalid.example/'])->post('/login', [
            'email' => 'SYNTHETIC@EXAMPLE.TEST', 'password' => $password,
        ])->assertRedirect(route('member.home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSession, session()->getId());
        $this->get('/member')->assertOk();
        $token = session()->token();
        $session = session()->getId();
        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertNotSame($session, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->get('/logout')->assertStatus(405);
    }

    public function test_bad_login_is_generic_and_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => Str::password(24)])
                ->assertSessionHasErrors(['email' => __('identity.failed')]);
        }
        $this->post('/login', ['email' => 'missing@example.test', 'password' => Str::password(24)])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_malformed_login_email_is_validated_without_a_server_error(): void
    {
        $this->postJson('/login', ['email' => ['unexpected'], 'password' => Str::password(24)])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_unverified_login_goes_to_verification_and_guests_cannot_verify(): void
    {
        $password = Str::password(24);
        User::factory()->unverified()->create(['email' => 'synthetic@example.test', 'password' => $password]);
        $this->get('/email/verify')->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'synthetic@example.test', 'password' => $password])->assertRedirect(route('verification.notice'));
        $this->get('/member')->assertRedirect(route('verification.notice'));
    }

    private function verificationUrl(User $user, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
    }

    public function test_old_signed_verification_links_open_otp_page_without_verifying(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get($this->verificationUrl($user))->assertRedirect(route('verification.notice'));
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->assertSame(Role::Member, $user->role);
        $this->get('/member')->assertRedirect(route('verification.notice'));
        $this->get('/admin')->assertForbidden();
    }

    public function test_tampered_expired_and_other_account_verification_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($user)->get($url.'&tampered=1')->assertForbidden();
        $this->get($this->verificationUrl($user, -1))->assertForbidden();
        $badHashUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('wrong')]);
        $this->get($badHashUrl)->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->assertFalse($other->refresh()->hasVerifiedEmail());
    }

    public function test_verification_resend_requires_auth_and_is_throttled(): void
    {
        $this->post('/email/verification-notification')->assertRedirect(route('login'));
        $user = User::factory()->unverified()->create();
        $this->actingAs($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/email/verification-notification')->assertRedirect();
        }
        Notification::assertSentTo($user, EmailVerificationCode::class);
        $this->post('/email/verification-notification')->assertStatus(429);
    }

    public function test_reset_requests_report_unknown_emails_and_keep_rate_limits(): void
    {
        $user = User::factory()->create(['email' => 'synthetic@example.test']);
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status', __('identity.reset_sent'));
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertSessionHasErrors(['email' => __('account.email_not_registered')]);
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertStatus(429);
    }

    public function test_password_reset_hashes_password_and_consumes_token_without_logging_in(): void
    {
        $user = User::factory()->create(['remember_token' => Str::random(60)]);
        $remember = $user->remember_token;
        $token = Password::createToken($user);
        $newPassword = Str::password(24);
        $this->assertNotSame($token, DB::table('password_reset_tokens')->value('token'));
        $data = ['email' => $user->email, 'token' => $token, 'password' => $newPassword, 'password_confirmation' => $newPassword];
        $this->post('/reset-password', $data)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($newPassword, $user->refresh()->password));
        $this->assertNotSame($remember, $user->remember_token);
        $this->assertGuest();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
    }

    public function test_invalid_expired_or_other_account_reset_token_cannot_change_a_password(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $hash = $user->password;
        $token = Password::createToken($user);
        $password = Str::password(24);
        $data = ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password];
        $this->post('/reset-password', array_replace($data, ['token' => Str::random(64)]))->assertSessionHasErrors('email');
        $this->post('/reset-password', array_replace($data, ['email' => $other->email]))->assertSessionHasErrors('email');
        $this->travel(61)->minutes();
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
        $this->assertSame($hash, $user->refresh()->password);
        $this->assertFalse(session()->hasOldInput('token'));
    }

    public function test_password_change_invalidates_a_preexisting_authenticated_session(): void
    {
        $password = Str::password(24);
        $user = User::factory()->create(['password' => $password]);
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect(route('member.home'));
        $this->get('/member')->assertOk();
        $user->forceFill(['password' => Str::password(24)])->save();
        // Simulate a fresh request resolving the changed user from storage.
        Auth::forgetGuards();
        $this->get('/member')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_csrf_is_enforced_when_the_framework_unit_test_bypass_is_not_active(): void
    {
        $this->app->instance('env', 'local');
        try {
            $this->post('/register', $this->registration())->assertStatus(419);
            $this->post('/login', ['email' => 'synthetic@example.test', 'password' => Str::password(24)])->assertStatus(419);
            $this->post('/language', ['locale' => 'ur', 'return_route' => 'home'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_urdu_forms_and_validation_are_localized_and_rtl(): void
    {
        $this->post('/language', ['locale' => 'ur', 'return_route' => 'register'])->assertRedirect(route('register'));
        $this->get('/register')->assertOk()->assertSee('lang="ur" dir="rtl"', false)->assertSee('تاریخ پیدائش');
        $this->post('/register', $this->registration(['birth_date' => '2099-01-01']))
            ->assertSessionHasErrors(['birth_date' => 'رجسٹریشن کے لیے عمر کم از کم 18 سال ہونا ضروری ہے۔']);
        $this->post('/language', ['locale' => 'en', 'return_route' => 'login'])->assertRedirect(route('login'));
        $this->get('/login')->assertSee('lang="en" dir="ltr"', false);
    }

    public function test_invalid_locale_and_external_redirect_target_are_rejected(): void
    {
        $this->postJson('/language', ['locale' => '../ur', 'return_route' => 'home'])->assertUnprocessable();
        $this->postJson('/language', ['locale' => 'ur', 'return_route' => 'https://invalid.example/'])->assertUnprocessable();
        $this->get('/')->assertSee('lang="en" dir="ltr"', false);
    }

    public function test_changing_reset_form_language_preserves_the_local_reset_context(): void
    {
        $token = Str::random(64);
        $this->post('/language', [
            'locale' => 'ur', 'return_route' => 'password.reset',
            'reset_token' => $token, 'reset_email' => 'synthetic@example.test',
        ])->assertRedirect(route('password.reset', ['token' => $token, 'email' => 'synthetic@example.test']));
        $this->get(route('password.reset', ['token' => $token]))->assertSee('lang="ur" dir="rtl"', false);
        $this->postJson('/language', [
            'locale' => 'en', 'return_route' => 'password.reset', 'reset_token' => '//invalid.example',
        ])->assertUnprocessable();
    }

    public function test_urdu_notification_content_is_available_without_private_birth_data(): void
    {
        $user = User::factory()->unverified()->create(['locale' => 'ur', 'birth_date' => '1990-01-01']);
        app()->setLocale($user->preferredLocale());
        $mail = (new EmailVerificationCode('012345', 10))->toMail($user);
        $this->assertSame(__('otp.subject'), $mail->subject);
        $this->assertStringContainsString('dir="rtl"', (string) $mail->render());
        $this->assertStringNotContainsString('1990-01-01', implode(' ', $mail->introLines));
        $reset = (new ResetPassword(Str::random(64)))->toMail($user);
        $this->assertSame('باہم کا پاس ورڈ تبدیل کریں', $reset->subject);
    }
}
