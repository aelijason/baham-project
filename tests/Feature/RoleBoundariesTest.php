<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleBoundariesTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return array_map(fn (Role $role) => [$role], Role::cases());
    }

    #[DataProvider('roles')]
    public function test_real_login_only_opens_the_stored_roles_workspace(Role $role): void
    {
        $password = Str::password(24);
        $user = User::factory()->create([
            'email' => $role->value.'@example.test',
            'password' => $password,
            'role' => $role,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
            'role' => 'admin',
            'user_id' => $user->id + 1,
        ])->assertRedirect(route($role->value.'.home'));

        // Reload the principal from the session, rather than retaining a test actor.
        Auth::forgetGuards();
        foreach (Role::cases() as $workspace) {
            $response = $this->get('/'.$workspace->value.'?role=admin');
            $workspace === $role ? $response->assertOk() : $response->assertForbidden();
        }
        $this->assertSame($role, $user->refresh()->role);
    }

    #[DataProvider('roles')]
    public function test_unverified_accounts_cannot_open_any_workspace(Role $role): void
    {
        $this->actingAs(User::factory()->unverified()->create(['role' => $role]));

        foreach (Role::cases() as $workspace) {
            $response = $this->get('/'.$workspace->value);
            $workspace === $role
                ? $response->assertRedirect(route('verification.notice'))
                : $response->assertForbidden();
        }
    }

    public function test_role_revocation_takes_effect_on_the_next_session_request(): void
    {
        $password = Str::password(24);
        $user = User::factory()->create([
            'email' => 'revoked@example.test',
            'password' => $password,
            'role' => Role::Admin,
        ]);
        $this->post('/login', ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('admin.home'));
        Auth::forgetGuards();
        $this->get('/admin')->assertOk();

        // Simulates an operator change, not a public role-changing endpoint.
        User::query()->whereKey($user->id)->update(['role' => Role::Member->value]);
        Auth::forgetGuards();
        $this->get('/admin')->assertForbidden();
        $this->get('/member')->assertOk();
    }

    public function test_privileged_provisioning_is_denied_to_every_role_and_guests(): void
    {
        $this->assertFalse(Gate::allows('provision-privileged-account'));
        foreach (Role::cases() as $role) {
            $actor = User::factory()->create(['role' => $role]);
            $this->assertFalse(Gate::forUser($actor)->allows('provision-privileged-account'));
        }
    }

    public function test_malformed_role_middleware_configuration_is_denied(): void
    {
        Route::get('/_test-missing-role', fn () => 'unreachable')->middleware('role');
        Route::get('/_test-many-roles', fn () => 'unreachable')->middleware('role:member,admin');
        $this->actingAs(User::factory()->create());
        $this->get('/_test-missing-role')->assertForbidden();
        $this->get('/_test-many-roles')->assertForbidden();
    }

    public function test_public_seeds_never_provision_privileged_accounts(): void
    {
        $this->seed();
        $this->assertDatabaseCount('users', 3);
        $this->assertSame(0, User::query()->where('role', '!=', Role::Member->value)->count());
        $this->assertSame(0, User::query()->whereNotNull('email_verified_at')->count());
    }

    public function test_no_http_route_can_provision_or_promote_accounts(): void
    {
        foreach (Role::cases() as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach (['/admin', '/agent', '/member'] as $path) {
                $this->post($path, ['role' => 'admin'])->assertStatus(405);
                $this->patch($path, ['role' => 'admin'])->assertStatus(405);
            }
        }
        // The only account-creation handler is the member-only registration flow.
        $writes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()))
            ->map(fn ($route) => $route->uri())->sort()->values()->all();
        $expected = ['language', 'login', 'logout', 'forgot-password', 'reset-password', 'register', 'email/verification-notification', 'member/profile', 'member/synthetic-verification', 'admin/synthetic-reviews/{record}', 'member/settings/account', 'member/synthetic-verification/images', 'member/synthetic-verification/images', 'member/synthetic-verification/restart', 'member/image-verification-prototype', 'member/image-verification-prototype', 'admin/image-verification-prototype/{id}'];
        // Existing OTP/email correction and password-change endpoints are also writes,
        // but none provisions privileged accounts or accepts a role field.
        $expected[] = 'email/verification-address';
        $expected[] = 'email/verify';
        $expected[] = 'member/settings/password';
        $expected[] = 'member/profile/sections/{section}';
        $expected[] = 'member/profile/photos';
        $expected[] = 'member/profile/photos/{photo}/primary';
        $expected[] = 'member/profile/photos/{photo}';
        $expected[] = 'member/profile/sessions/{session}/revoke';
        $expected[] = 'member/profile/sessions/revoke-others';
        $expected[] = 'member/publication-consent';
        $expected[] = 'member/saved-searches';
        $expected[] = 'member/saved-searches/{id}';
        $expected[] = 'member/saved-searches/{id}';
        $expected[] = 'member/search-profiles/{profileId}/block';
        $expected[] = 'member/search-profiles/{profileId}/report';
        $expected[] = 'admin/member-reports/{id}';
        $expected[] = 'member/blocked-members/{id}';
        $expected[] = 'member/search-profiles/{profileId}/save';
        $expected[] = 'member/search-profiles/{profileId}/save';
        $expected[] = 'member/search-profiles/{profileId}/interest';
        $expected[] = 'member/interest-preview/{id}';
        $expected[] = 'member/interaction-notifications/{id}/read';
        $expected[] = 'member/search-profiles/{profileId}/photo-access';
        $expected[] = 'member/photo-access-preview/{id}';
        $expected[] = 'admin/profile-photos/{id}';
        $expected[] = 'member/profile/export';
        array_push($expected, 'login/authenticator', 'member/security/setup', 'member/security/confirm', 'member/security/change', 'member/deactivate', 'member/reactivate');
        array_push($expected, 'login/admin-authenticator', 'admin/settings/security/mfa/setup', 'admin/settings/security/mfa/confirm', 'admin/settings/security/mfa/recovery');
        $expected[] = 'member/discovery-preview/{fixture}/open';
        $expected[] = 'member/discovery-preview/{fixture}/like';
        $expected[] = 'member/discovery-preview/{fixture}/request';
        $expected[] = 'member/discovery-preview/{fixture}/decision';
        $expected[] = 'member/discovery-preview/{fixture}/block';
        $expected[] = 'member/discovery-preview/{fixture}/unblock';
        $expected[] = 'member/discovery-preview/{fixture}/report';
        $expected[] = 'member/test-conversations/{match}/messages';
        $expected[] = 'member/discovery-notifications/{notification}/read';
        $expected[] = 'admin/test-payment-methods';
        $expected[] = 'member/test-consent/{match}';
        $expected[] = 'member/test-bank/{match}';
        $expected[] = 'member/test-bank/{match}/simulate';
        $expected[] = 'admin/test-bank';
        $expected[] = 'member/test-direct-boost';
        $expected[] = 'admin/test-regional-prices';
        $expected[] = 'admin/test-regional-discounts';
        $expected[] = 'admin/test-assisted/approval';
        $expected[] = 'admin/test-assisted/assignment';
        $expected[] = 'admin/test-assisted/consent';
        $expected[] = 'admin/test-assisted/proposals';
        $expected[] = 'admin/test-assisted/decision';
        $expected[] = 'admin/test-assisted/change-request';
        $expected[] = 'admin/test-assisted/change-clear';
        $expected[] = 'admin/test-commissions';
        $expected[] = 'admin/test-commissions/{id}';
        $expected[] = 'admin/test-withdrawals';
        $expected[] = 'admin/test-withdrawals/{id}';
        $expected[] = 'admin/test-overview/reports/{id}/review';
        $expected[] = 'member/identity-verification';
        $expected[] = 'admin/identity-verifications/{id}';
        $expected[] = 'admin/settings/password';
        $expected[] = 'admin/settings/sessions';
        $expected[] = 'admin/settings/personal';
        $expected[] = 'admin/settings/photo';
        $expected[] = 'admin/settings/photo';
        $expected[] = 'admin/settings/email';
        $expected[] = 'admin/settings/email/cancel';
        $expected[] = 'admin/settings/email/verify';
        $expected[] = 'admin/settings/phone';
        $expected[] = 'admin/settings/preferences';
        $expected[] = 'admin/settings/sidebar';
        $expected[] = 'admin/settings/notifications';
        $expected[] = 'admin/notifications/read-all';
        $expected[] = 'admin/notifications/{id}/read';
        $expected[] = 'admin/notifications/{id}/unread';
        $expected[] = 'admin/notifications/{id}/retry';
        $expected[] = 'admin/settings/sessions/{reference}/revoke';
        $expected[] = 'admin/global-search';
        $expected[] = 'admin/global-search/results';
        sort($expected);
        $this->assertSame($expected, $writes);
    }

    public function test_reviewed_write_routes_keep_their_methods_and_security_middleware(): void
    {
        foreach ([
            'admin.photos.decide' => ['POST', 'role:admin', 'can:access-admin-workspace', 'throttle:10,1'],
            'profile.publication-consent' => ['POST', 'role:member', 'verified', 'throttle:10,1'],
            'profile.sessions.revoke-others' => ['POST', 'role:member', 'verified', 'throttle:5,1,profile-sessions:'],
            'image-prototype.submit' => ['POST', 'role:member', 'verified', 'throttle:5,1'],
            'image-prototype.remove' => ['DELETE', 'role:member', 'verified', 'throttle:5,1'],
            'image-prototype.review' => ['POST', 'role:admin', 'verified', 'identity.preview'],
        ] as $name => $requirements) {
            $method = array_shift($requirements);
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains($method, $route->methods(), $name);
            $middleware = $route->gatherMiddleware();
            $this->assertContains('web', $middleware, $name);
            foreach ($requirements as $item) {
                $this->assertContains($item, $middleware, $name);
            }
        }
    }

    public function test_reviewed_writes_reject_wrong_roles_and_unverified_members(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
        $photo = (string) Str::uuid();
        $this->post('/admin/profile-photos/'.$photo, ['decision' => 'approved'])->assertForbidden();
        $member = User::factory()->create(['role' => Role::Member]);
        $this->actingAs($member)->post('/admin/profile-photos/'.$photo, ['decision' => 'approved'])->assertForbidden();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->post('/member/publication-consent', ['action' => 'grant', 'candidate_declaration' => 1])->assertForbidden();
        $this->post('/member/profile/sessions/revoke-others', ['current_password' => 'wrong'])->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create())->post('/member/publication-consent', ['action' => 'withdraw'])->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('profile_publication_consents', 0);
    }
}
