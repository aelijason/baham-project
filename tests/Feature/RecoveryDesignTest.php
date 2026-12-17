<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class RecoveryDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_forms_share_compact_sidebar_and_keep_email_link_contract(): void
    {
        foreach (['/forgot-password', '/reset-password/synthetic-token?email=synthetic%40example.test'] as $path) {
            $this->get($path)->assertOk()->assertSee('login-benefits', false)
                ->assertSee('registration-input-icon', false)->assertSee('Back to Login')
                ->assertDontSee('registration-welcome-card', false)->assertDontSee('login-brand-divider', false);
        }
        $this->get('/reset-password/synthetic-token?email=synthetic%40example.test')
            ->assertSee('value="synthetic@example.test"', false)->assertSee('name="token"', false);
        $this->get('/login')->assertOk()->assertDontSee('login-brand-divider', false);
        $this->get('/register')->assertOk()->assertSee('registration-welcome-card', false);
    }

    public function test_email_verification_and_registration_success_are_distinct_unverified_states(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->withSession(['registration_created' => true])->get('/email/verify')
            ->assertOk()->assertSee('Registration Successful!')->assertSee($user->email)
            ->assertSee('login-benefits', false)->assertDontSee('name="code"', false);
        session()->forget('registration_created');
        $this->get('/email/verify')->assertOk()->assertSee('Verify your email address')->assertSee('name="code"', false)
            ->assertDontSee('class="account-emblem"', false)->assertSee('otp-security-note', false);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->get('/member')->assertRedirect(route('verification.notice'));
    }

    public function test_verification_recipient_is_inside_the_success_message_box(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'recipient@example.test']);
        $response = $this->actingAs($user)->withSession(['status' => __('otp.sent')])->get('/email/verify')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $box = $xpath->query('//div[@role="status"]')->item(0);
        $this->assertNotNull($box);
        $this->assertStringContainsString(__('otp.sent'), $box->textContent);
        $this->assertStringContainsString($user->email, $box->textContent);
        $this->assertSame(1, $xpath->query('//strong[contains(@class,"account-email")]')->length);
        $response->assertDontSee('otp-address', false);
    }

    public function test_reset_success_is_displayed_only_after_successful_reset_and_login_remains_available(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'synthetic@example.test']);
        $token = Password::createToken($user);
        $password = 'Synthetic-new-password-123';
        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(route('login'))->assertSessionHas('password_reset_complete', true);
        $this->get('/login')->assertOk()->assertSee('Password Reset Successfully!')->assertDontSee('name="password"', false);
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('Log In to Your Profile')->assertSee('name="password"', false);
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }
}
