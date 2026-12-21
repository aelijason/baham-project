<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminEmailChange;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Notifications\AdminEmailChangeNotice;
use App\Modules\Identity\Notifications\AdminSecurityNotice;
use App\Modules\Identity\Support\MemberSecurityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp', 'session.driver' => 'database', 'app.url' => 'https://baham.example']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Notification::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'email' => 'old@example.test', 'password' => 'Synthetic-password-123']);
    }

    private function tokenFor(string $address): string
    {
        $url = null;
        Notification::assertSentOnDemand(AdminEmailChangeNotice::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use ($address, &$url): bool {
            if (($notifiable->routes['mail'] ?? null) !== $address) {
                return false;
            }
            $url = $notification->toMail($notifiable)->actionUrl;

            return is_string($url);
        });

        return (string) parse_url($url, PHP_URL_FRAGMENT);
    }

    public function test_email_changes_only_after_verification_and_token_cannot_be_reused(): void
    {
        $admin = $this->admin();
        config(['identity.admin_security_test_delivery' => true]);
        $this->actingAs($admin)->post(route('admin.email.request'), ['email' => 'NEW@example.test', 'current_password' => 'Synthetic-password-123'])->assertRedirect(route('admin.settings'));
        $token = $this->tokenFor('new@example.test');
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        Notification::assertSentOnDemand(AdminEmailChangeNotice::class, fn ($notice, $channels, AnonymousNotifiable $notifiable) => ($notifiable->routes['mail'] ?? null) === 'old@example.test' && str_contains(implode(' ', $notice->toMail($notifiable)->introLines), 'was requested'));
        $this->assertSame('old@example.test', $admin->fresh()->email);
        $this->assertStringNotContainsString('new@example.test', DB::table('admin_email_changes')->value('pending_email'));
        $this->assertNotSame($token, DB::table('admin_email_changes')->value('token_hash'));
        $other = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'other-admin-session', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'different-user-session', 'user_id' => $other->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ]);
        $this->post(route('admin.email.verify'), ['token' => $token])->assertRedirect(route('admin.settings'));
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-admin-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'different-user-session']);
        $this->assertSame('new@example.test', $admin->fresh()->email);
        $this->assertNotNull($admin->fresh()->email_verified_at);
        $this->assertDatabaseMissing('admin_email_changes', ['user_id' => $admin->id]);
        $this->post(route('admin.email.verify'), ['token' => $token])->assertSessionHasErrors('token');
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'admin_email_changed']);
        $events = $admin->notifications()->get()->map(fn ($notice) => $notice->data['event'])->all();
        $this->assertContains('email_requested', $events);
        $this->assertContains('email_changed', $events);
        $this->assertSame(2, DB::table('admin_security_deliveries')->where('mail_status', 'sent')->count());
        Notification::assertSentOnDemandTimes(AdminEmailChangeNotice::class, 3);
        Notification::assertSentOnDemandTimes(AdminSecurityNotice::class, 0);
        Notification::assertSentOnDemand(AdminEmailChangeNotice::class, fn ($notice, $channels, AnonymousNotifiable $notifiable) => ($notifiable->routes['mail'] ?? null) === 'old@example.test' && str_contains(implode(' ', $notice->toMail($notifiable)->introLines), 'has been changed'));
    }

    public function test_password_mfa_duplicate_and_authorization_are_enforced(): void
    {
        $admin = $this->admin();
        $mfa = new AdminMfa;
        $mfa->user_id = $admin->id;
        $mfa->secret = (new Google2FA)->generateSecretKey(32);
        $mfa->confirmed_at = now();
        $mfa->auth_version = str_repeat('a', 40);
        $mfa->save();
        $codes = app(MemberSecurityService::class)->recoveryCodes($mfa);
        $this->actingAs($admin)->withSession(['admin_mfa_version' => $mfa->auth_version]);
        $this->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'wrong', 'mfa_code' => $codes[0]])->assertSessionHasErrors('current_password');
        $this->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123', 'mfa_code' => 'bad'])->assertSessionHasErrors('mfa_code');
        User::factory()->create(['email' => 'used@example.test']);
        $this->post(route('admin.email.request'), ['email' => 'used@example.test', 'current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0]])->assertSessionHasErrors('email');
        $this->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0]])->assertRedirect();
        $this->assertDatabaseCount('admin_email_changes', 1);
        session()->flush();
        $this->actingAs(User::factory()->create())->post(route('admin.email.request'), [])->assertForbidden();
    }

    public function test_expiry_cancellation_and_cross_account_confirmation_fail_closed(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123']);
        $token = $this->tokenFor('new@example.test');
        $other = User::factory()->create(['role' => Role::Admin]);
        session()->flush();
        $this->actingAs($other)->post(route('admin.email.verify'), ['token' => $token])->assertSessionHasErrors('token');
        session()->flush();
        $this->actingAs($admin);
        AdminEmailChange::query()->where('user_id', $admin->id)->update(['expires_at' => now()->subMinute()]);
        $this->post(route('admin.email.verify'), ['token' => $token])->assertSessionHasErrors('token');
        $this->post(route('admin.email.cancel'), ['current_password' => 'Synthetic-password-123'])->assertRedirect();
        $this->assertDatabaseCount('admin_email_changes', 0);
        $this->assertSame('old@example.test', $admin->fresh()->email);
    }

    public function test_duplicate_address_is_rechecked_before_completion(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123']);
        $token = $this->tokenFor('new@example.test');
        User::factory()->create(['email' => 'new@example.test']);
        $this->post(route('admin.email.verify'), ['token' => $token])->assertSessionHasErrors('token');
        $this->assertSame('old@example.test', $admin->fresh()->email);
    }

    public function test_resending_invalidates_the_previous_link(): void
    {
        $admin = $this->admin();
        $payload = ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123'];
        $this->actingAs($admin)->post(route('admin.email.request'), $payload)->assertRedirect();
        $first = $this->tokenFor('new@example.test');
        Notification::fake();
        $this->post(route('admin.email.request'), $payload)->assertRedirect();
        $second = $this->tokenFor('new@example.test');
        $this->assertNotSame($first, $second);
        $this->post(route('admin.email.verify'), ['token' => $first])->assertSessionHasErrors('token');
        $this->post(route('admin.email.verify'), ['token' => $second])->assertRedirect();
        $this->assertSame('new@example.test', $admin->fresh()->email);
    }

    public function test_successful_change_rotates_mfa_session_version_without_resetting_mfa(): void
    {
        $admin = $this->admin();
        $mfa = new AdminMfa;
        $mfa->user_id = $admin->id;
        $mfa->secret = (new Google2FA)->generateSecretKey(32);
        $secret = $mfa->secret;
        $mfa->confirmed_at = now();
        $mfa->auth_version = str_repeat('a', 40);
        $mfa->save();
        $codes = app(MemberSecurityService::class)->recoveryCodes($mfa);
        $this->actingAs($admin)->withSession(['admin_mfa_version' => $mfa->auth_version])->post(route('admin.email.request'), [
            'email' => 'new@example.test', 'current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0],
        ])->assertRedirect();
        $token = $this->tokenFor('new@example.test');
        $this->post(route('admin.email.verify'), ['token' => $token])->assertRedirect();
        $this->assertNotSame(str_repeat('a', 40), $mfa->fresh()->auth_version);
        $this->assertSame($secret, $mfa->fresh()->secret);
        $this->assertSame($mfa->fresh()->auth_version, session('admin_mfa_version'));
        $this->withSession(['admin_mfa_version' => str_repeat('a', 40)])->get('/admin')->assertRedirect('/login');
    }

    public function test_log_mailer_is_not_used_for_verification_links(): void
    {
        $admin = $this->admin();
        config(['mail.default' => 'log']);
        $this->actingAs($admin)->post(route('admin.email.request'), ['email' => 'new@example.test', 'current_password' => 'Synthetic-password-123'])->assertStatus(503);
        $this->assertDatabaseCount('admin_email_changes', 0);
        Notification::assertNothingSent();
    }
}
