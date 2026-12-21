<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    public static function roles(): array
    {
        return array_map(fn (Role $role) => [$role], Role::cases());
    }

    #[DataProvider('roles')]
    public function test_login_redirects_to_the_stored_role_and_dashboard_has_its_own_layout(Role $role): void
    {
        $user = User::factory()->create(['name' => '<script>Example</script>', 'role' => $role, 'password' => 'Synthetic-password-123']);
        $this->withSession(['url.intended' => route('admin.home')])->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123', 'role' => 'admin'])
            ->assertRedirect(route($role->value.'.home'));
        Auth::forgetGuards();
        $response = $this->get('/'.$role->value)->assertOk()
            ->assertSee('class="dashboard-layout"', false)->assertSee('dashboard-topbar')->assertSee('dashboard-mobile-navigation')
            ->assertSee('Visit Website')->assertSee($role === Role::Admin ? 'Search anything in Baham...' : 'Search your workspace')->assertSee('&lt;script&gt;Example&lt;/script&gt;', false)
            ->assertDontSee('<script>Example</script>', false)->assertDontSee('class="site-header"', false)->assertDontSee('class="site-footer"', false);
        foreach (Role::cases() as $target) {
            if ($role !== $target) {
                $response->assertDontSee('href="'.route($target->value.'.home').'"', false);
                $this->get('/'.$target->value)->assertForbidden();
            }
        }
        if ($role !== Role::Admin) {
            $this->get('/admin/members')->assertForbidden();
            $this->get('/admin/audit')->assertForbidden();
        }
        if ($role !== Role::Member) {
            $this->get('/member/profile')->assertForbidden();
            $this->get('/member/preferences')->assertForbidden();
            $this->get('/member/settings')->assertForbidden();
        }
    }

    #[DataProvider('roles')]
    public function test_public_header_has_dashboard_and_account_menu_without_logging_out(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $response = $this->actingAs($user)->get('/about')->assertOk()->assertSee('class="site-header"', false)
            ->assertSee('My Dashboard')->assertSee('account-menu')->assertSee('href="'.route($role->value.'.home').'"', false)
            ->assertDontSee('dashboard-topbar');
        preg_match('/<header class="site-header">(.*?)<\/header>/s', $response->getContent(), $header);
        $this->assertStringNotContainsString('href="'.route('login').'"', $header[1]);
        $this->assertStringNotContainsString('href="'.route('register').'"', $header[1]);
        $this->get('/'.$role->value)->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_agent_only_sees_own_account_and_never_synthetic_client_or_money_records(): void
    {
        $agent = User::factory()->create(['role' => Role::Agent, 'email' => 'agent@example.test']);
        User::factory()->create(['email' => 'private-member@example.test']);
        $this->actingAs($agent)->get('/agent')->assertOk()->assertSee('Agent dashboard')->assertSee('agent@example.test')
            ->assertSee('Client assignments, proposals and commissions are not connected yet.')
            ->assertDontSee('private-member@example.test')->assertDontSee('agent_a')->assertDontSee('PKR')
            ->assertDontSee('test-commissions')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/admin/test-assisted')->assertStatus(503);
        $this->assertDatabaseCount('admin_access_events', 0);
    }

    public function test_unverified_accounts_use_verification_link_and_cannot_open_dashboard(): void
    {
        $user = User::factory()->unverified()->create(['role' => Role::Agent]);
        $this->actingAs($user)->get('/about')->assertOk()->assertSee('href="'.route('verification.notice').'"', false);
        $this->get('/agent')->assertRedirect(route('verification.notice'));
    }

    public function test_revoked_role_does_not_keep_old_navigation_or_access(): void
    {
        $user = User::factory()->create(['role' => Role::Admin, 'password' => 'Synthetic-password-123']);
        $this->post('/login', ['email' => $user->email, 'password' => 'Synthetic-password-123']);
        DB::table('users')->where('id', $user->id)->update(['role' => 'agent']);
        Auth::forgetGuards();
        $this->get('/admin')->assertForbidden();
        $this->get('/agent')->assertOk()->assertDontSee('href="'.route('admin.members').'"', false);
    }

    public function test_admin_sidebar_marks_active_pages_and_hides_unavailable_identity_review(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin);
        config(['identity.real_verification_enabled' => false]);
        $this->get('/admin')->assertOk()->assertDontSee('href="'.route('identity-verification.queue').'"', false);

        config(['identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        foreach ([
            ['admin.home', 'admin.home'],
            ['discovery.admin-reports', 'discovery.admin-reports'],
            ['identity-verification.queue', 'identity-verification.queue'],
            ['admin.photos.index', 'admin.photos.index'],
            ['admin.members', 'admin.members'],
            ['admin.deletions', 'admin.deletions'],
            ['admin.audit', 'admin.audit'],
        ] as [$page, $link]) {
            $response = $this->get(route($page))->assertOk();
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route($link), '/').'"[^>]*aria-current="page"/', $response->getContent());
        }
    }
}
