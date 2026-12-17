<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Notifications\EmailVerificationCode;
use App\Modules\Identity\Support\EmailVerificationCodes;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailVerificationCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function issue(User $user): string
    {
        app(EmailVerificationCodes::class)->send($user);

        return Notification::sent($user, EmailVerificationCode::class)->last()->code;
    }

    public function test_codes_are_six_digits_and_database_only_stores_digests(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->issue($user);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        $row = DB::table('email_verification_codes')->sole();
        $this->assertSame(64, strlen($row->code_digest));
        $this->assertNotSame($code, $row->code_digest);
        $this->assertNotSame($user->email, $row->email_digest);
        $this->assertSame(0, $row->attempts);
        $this->assertSame(now()->addMinutes(10)->format('Y-m-d H:i'), substr($row->expires_at, 0, 16));
        $this->actingAs($user)->get('/email/verify')->assertOk()->assertDontSee($code);
    }

    public function test_success_consumes_code_fires_verified_once_and_does_not_grant_admin_access(): void
    {
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();
        $code = $this->issue($user);
        $this->actingAs($user)->post('/email/verify', ['code' => $code])->assertRedirect(route('member.home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('email_verification_codes', 0);
        $this->post('/email/verify', ['code' => $code])->assertRedirect(route('member.home'));
        Event::assertDispatchedTimes(Verified::class, 1);
        $this->get('/admin')->assertForbidden();
    }

    public function test_wrong_codes_lock_after_five_attempts_and_are_not_flashed(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->issue($user);
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->actingAs($user)->post('/email/verify', ['code' => $wrong])->assertSessionHasErrors('code');
            $this->assertSame($attempt, DB::table('email_verification_codes')->value('attempts'));
            $this->assertFalse(session()->hasOldInput('code'));
        }
        $this->post('/email/verify', ['code' => $code])->assertSessionHasErrors(['code' => __('otp.locked')]);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_expiry_boundary_and_other_account_codes_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $code = $this->issue($user);
        $this->actingAs($other)->post('/email/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->travel(10)->minutes();
        $this->actingAs($user)->post('/email/verify', ['code' => $code])->assertSessionHasErrors(['code' => __('otp.expired')]);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_resend_cooldown_replaces_challenge_without_sending_during_cooldown(): void
    {
        $user = User::factory()->unverified()->create();
        $oldCode = $this->issue($user);
        $before = DB::table('email_verification_codes')->sole();
        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHasErrors(['code' => __('otp.cooldown')]);
        Notification::assertCount(1);
        $this->assertSame($before->code_digest, DB::table('email_verification_codes')->value('code_digest'));
        $this->travel(60)->seconds();
        $this->post('/email/verification-notification')->assertRedirect(route('verification.notice'));
        Notification::assertCount(2);
        $after = DB::table('email_verification_codes')->sole();
        $this->assertGreaterThan($before->expires_at, $after->expires_at);
        $newCode = Notification::sent($user, EmailVerificationCode::class)->last()->code;
        $this->assertNotSame($oldCode, $newCode);
        $this->post('/email/verify', ['code' => $oldCode])->assertSessionHasErrors('code');
        $this->post('/email/verify', ['code' => $newCode])->assertRedirect(route('member.home'));
    }

    public function test_changing_email_requires_password_and_invalidates_the_previous_address(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.test', 'password' => 'Synthetic-password-123']);
        $oldCode = $this->issue($user);
        $this->actingAs($user)->post('/email/verification-address', ['email' => 'new@example.test', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertFalse(session()->hasOldInput('current_password'));
        $this->travel(60)->seconds();
        $this->post('/email/verification-address', ['email' => ' NEW@EXAMPLE.TEST ', 'current_password' => 'Synthetic-password-123'])->assertRedirect(route('verification.notice'));
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $newCode = Notification::sent($user->fresh(), EmailVerificationCode::class)->last()->code;
        if ($newCode !== $oldCode) {
            $this->post('/email/verify', ['code' => $oldCode])->assertSessionHasErrors('code');
        }
        $this->post('/email/verify', ['code' => $newCode])->assertRedirect(route('member.home'));
    }

    public function test_changed_email_cannot_reuse_a_challenge_bound_to_previous_email(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->issue($user);
        $user->forceFill(['email' => 'changed@example.test'])->save();
        $this->actingAs($user)->post('/email/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_guests_cannot_check_resend_or_change_email_and_verified_users_cannot_change_here(): void
    {
        foreach (['/email/verify', '/email/verification-notification', '/email/verification-address'] as $path) {
            $this->post($path)->assertRedirect(route('login'));
        }
        $user = User::factory()->create();
        $this->actingAs($user)->post('/email/verification-address', ['email' => 'new@example.test', 'current_password' => 'password'])->assertForbidden();
        $this->get('/email/verify')->assertRedirect(route('member.home'));
    }

    public function test_failed_smtp_delivery_preserves_previous_challenge_and_reports_safe_error(): void
    {
        $user = User::factory()->unverified()->create();
        $this->issue($user);
        $old = DB::table('email_verification_codes')->sole();
        $this->travel(60)->seconds();
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Private SMTP details'));
        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHasErrors(['code' => __('otp.delivery_failed')]);
        $this->assertSame($old->code_digest, DB::table('email_verification_codes')->value('code_digest'));
    }

    public function test_invalid_code_shapes_are_rejected_and_server_throttle_cannot_be_bypassed(): void
    {
        $user = User::factory()->unverified()->create();
        $this->issue($user);
        foreach (['12345', '1234567', ['123456'], '12a456', 123456] as $code) {
            $this->actingAs($user)->postJson('/email/verify', ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/email/verify', [])->assertUnprocessable();
        }
        $this->postJson('/email/verify', [])->assertStatus(429);
    }

    public function test_email_change_rejects_duplicate_addresses_and_cooldown(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.test', 'password' => 'Synthetic-password-123']);
        User::factory()->create(['email' => 'taken@example.test']);
        $this->issue($user);
        $this->actingAs($user)->post('/email/verification-address', ['email' => 'taken@example.test', 'current_password' => 'Synthetic-password-123'])->assertSessionHasErrors('email');
        $this->post('/email/verification-address', ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123'])->assertSessionHasErrors(['email' => __('otp.cooldown')]);
        $this->assertSame('old@example.test', $user->fresh()->email);
        Notification::assertCount(1);
    }

    public function test_failed_delivery_rolls_back_email_change(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.test', 'password' => 'Synthetic-password-123']);
        $this->issue($user);
        $before = DB::table('email_verification_codes')->sole();
        $this->travel(60)->seconds();
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Private SMTP details'));
        $this->actingAs($user)->post('/email/verification-address', ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123'])->assertSessionHasErrors(['code' => __('otp.delivery_failed')]);
        $this->assertSame('old@example.test', $user->fresh()->email);
        $this->assertSame($before->code_digest, DB::table('email_verification_codes')->value('code_digest'));
    }

    public function test_registration_survives_delivery_failure_and_can_retry_from_verification(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Private SMTP details'));
        $this->post('/register', [
            'name' => 'Synthetic candidate', 'email' => 'synthetic@example.test',
            'birth_date' => '2000-01-01', 'profile_created_for' => 'myself', 'candidate_role' => 'groom',
            'adult_declaration' => '1', 'registration_notices' => '1',
            'password' => 'Synthetic-password-123', 'password_confirmation' => 'Synthetic-password-123',
        ])->assertRedirect(route('verification.notice'))->assertSessionHasErrors(['code' => __('otp.delivery_failed')]);
        $this->assertAuthenticated();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('email_verification_codes', 0);
        Notification::fake();
        $this->post('/email/verification-notification')->assertRedirect(route('verification.notice'));
        Notification::assertSentTo(User::sole(), EmailVerificationCode::class);
    }
}
