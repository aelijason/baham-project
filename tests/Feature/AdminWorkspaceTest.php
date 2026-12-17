<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.preview_enabled' => false, 'mail.default' => 'smtp']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'email' => 'admin@example.test']);
    }

    private function member(array $extra = []): User
    {
        return User::factory()->create(array_merge(['email' => 'member@example.invalid', 'name' => 'Private legal name', 'birth_date' => '1990-01-01', 'contact_phone' => '+923001234567'], $extra));
    }

    public function test_overview_shows_actual_counts_and_navigation(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $this->member(['email' => 'pending@example.invalid', 'email_verified_at' => null]);
        User::factory()->create(['role' => Role::Agent]);
        Profile::unguarded(fn () => Profile::create(['user_id' => $member->id, 'display_name' => 'Example profile', 'completed_at' => now()]));
        DB::table('deletion_requests')->insert(['user_id' => $member->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->actingAs($admin)->get('/admin')->assertOk()->assertViewIs('identity.admin.dashboard')->assertSee('Admin dashboard')->assertSee('Example profile');
        $this->assertSame(['members' => 2, 'verified' => 1, 'pending' => 1, 'complete' => 1, 'deletions' => 1], $response->viewData('stats'));
        foreach (['admin.members', 'admin.deletions', 'admin.audit'] as $route) {
            $response->assertSee(route($route), false);
        }
        $response->assertDontSee('Private legal name')->assertDontSee('1990-01-01')->assertDontSee('+923001234567');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'overview']);
    }

    public function test_member_search_and_filters_are_validated_and_paginated(): void
    {
        $member = $this->member();
        $this->member(['email' => 'pending@example.invalid', 'email_verified_at' => null]);
        Profile::unguarded(fn () => Profile::create(['user_id' => $member->id, 'display_name' => 'Searchable profile', 'completed_at' => now()]));
        $this->actingAs($this->admin())->get('/admin/members?q=Searchable&email_status=verified&profile_status=complete')->assertOk()->assertSee('member@example.invalid')->assertDontSee('pending@example.invalid');
        $this->get('/admin/members?email_status=pending')->assertOk()->assertSee('pending@example.invalid')->assertDontSee('member@example.invalid');
        $this->get('/admin/members?q=%25')->assertOk()->assertSee(__('admin.no_members'));
        $this->get('/admin/members?q=Private%20legal%20name')->assertOk()->assertSee(__('admin.no_members'));
        $this->getJson('/admin/members?q[]=bad')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/admin/members?email_status=admin')->assertUnprocessable()->assertJsonValidationErrors('email_status');
        $this->getJson('/admin/members?page=0')->assertUnprocessable();
        User::factory()->count(22)->create();
        $response = $this->get('/admin/members')->assertOk();
        $this->assertSame(20, $response->viewData('members')->count());
        $this->assertSame(24, $response->viewData('members')->total());
        $this->get('/admin/members?page=2')->assertOk();
    }

    public function test_member_detail_is_read_only_restricted_and_audited_without_secrets(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        Profile::unguarded(fn () => Profile::create(['user_id' => $member->id, 'display_name' => '<script>example</script>', 'city' => 'Example City']));
        $response = $this->actingAs($admin)->get('/admin/members/'.$member->id)->assertOk()->assertSee('Example City')
            ->assertSee('&lt;script&gt;example&lt;/script&gt;', false)->assertDontSee('<script>example</script>', false)
            ->assertDontSee('Private legal name')->assertDontSee('1990-01-01')->assertDontSee('+923001234567')
            ->assertDontSee('name="password"', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'member_id' => $member->id, 'action' => 'member_view']);
        $this->get('/admin/members/'.$admin->id)->assertNotFound();
        $this->get('/admin/members/999999')->assertNotFound();
        $this->post('/admin/members/'.$member->id, ['role' => 'admin'])->assertStatus(405);
        $this->assertSame(Role::Member, $member->fresh()->role);
    }

    public function test_member_detail_handles_a_member_without_a_profile(): void
    {
        $admin = $this->admin();
        $member = $this->member();

        $this->actingAs($admin)->get('/admin/members/'.$member->id)
            ->assertOk()
            ->assertSee(__('member.not_added'))
            ->assertDontSee('Private legal name');
    }

    public function test_deletion_requests_and_audit_list_show_records_without_processing_them(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        DB::table('deletion_requests')->insert(['user_id' => $member->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->get('/admin/deletion-requests')->assertOk()->assertSee($member->email)->assertSee(__('admin.request_recorded'));
        $this->get('/admin/audit')->assertOk()->assertSee(__('admin.action_deletion_list'));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('deletion_requests', 1);
        $event = DB::table('admin_access_events')->first();
        $this->assertSame(['id', 'actor_id', 'member_id', 'action', 'occurred_at'], array_keys((array) $event));
    }

    public function test_guests_members_agents_and_unverified_administrators_are_denied(): void
    {
        foreach (['/admin', '/admin/members', '/admin/members/1', '/admin/deletion-requests', '/admin/audit'] as $path) {
            $this->get($path)->assertForbidden();
        }
        foreach ([Role::Member, Role::Agent] as $role) {
            session()->flush();
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach (['/admin', '/admin/members', '/admin/members/1', '/admin/deletion-requests', '/admin/audit'] as $path) {
                $this->get($path)->assertForbidden();
            }
        }
        session()->flush();
        $admin = User::factory()->unverified()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->get('/admin')->assertRedirect(route('verification.notice'));
        $this->get('/admin/members')->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('admin_access_events', 0);
    }

    public function test_account_gate_and_production_release_guard_keep_admin_data_closed(): void
    {
        $this->actingAs($this->admin());
        config(['identity.accounts_enabled' => false]);
        $this->get('/admin/members')->assertStatus(503);
        config(['identity.accounts_enabled' => true]);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin')->assertForbidden();
            $this->get('/admin/members')->assertForbidden();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('admin_access_events', 0);
    }

    public function test_production_admin_review_requires_data_lifecycle_release_but_not_admin_totp_yet(): void
    {
        $admin = $this->admin();
        config(['identity.production_admin_review_enabled' => true, 'identity.data_lifecycle_ready' => false]);
        $this->app->instance('env', 'production');
        try {
            $this->actingAs($admin)->get('/admin/members')->assertForbidden();
        } finally {
            $this->app->instance('env', 'testing');
        }
        config(['identity.data_lifecycle_ready' => true]);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/members')->assertOk();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_urdu_switch_preserves_member_detail_and_validates_its_id(): void
    {
        $member = $this->member();
        $this->actingAs($this->admin())->post('/language', ['locale' => 'ur', 'return_route' => 'admin.member', 'admin_member' => $member->id])->assertRedirect(route('admin.member', $member->id));
        $this->get('/admin/members/'.$member->id)->assertOk()->assertSee('dir="rtl"', false)->assertSee(__('admin.profile_details', [], 'ur'));
        $this->postJson('/language', ['locale' => 'en', 'return_route' => 'admin.member', 'admin_member' => '../bad'])->assertUnprocessable();
    }
}
