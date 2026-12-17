<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GuidedCaptureSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_obsolete_guided_demo_endpoints_are_not_registered(): void
    {
        foreach (['guided-session.demo', 'guided-session.start', 'guided-session.show', 'guided-session.cancel'] as $name) {
            $this->assertFalse(Route::has($name));
        }
        $this->postJson('/member/guided-capture-sessions', [])->assertNotFound();
    }

    public function test_normal_identity_submission_remains_role_restricted(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true, 'mail.default' => 'smtp']);
        $this->post(route('identity-verification.submit'))->assertForbidden();
        $agent = User::factory()->create(['role' => Role::Agent]);
        $this->actingAs($agent)->post(route('identity-verification.submit'))->assertForbidden();
        $this->assertDatabaseCount('identity_verifications', 0);
    }
}
