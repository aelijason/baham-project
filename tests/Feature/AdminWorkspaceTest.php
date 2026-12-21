<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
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

    private function satisfyAdminMfa(User $admin): void
    {
        $mfa = new AdminMfa;
        $mfa->user_id = $admin->id;
        $mfa->secret = (new Google2FA)->generateSecretKey(32);
        $mfa->confirmed_at = now();
        $mfa->auth_version = str_repeat('a', 40);
        $mfa->save();
        $this->withSession(['admin_mfa_version' => $mfa->auth_version]);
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

    public function test_overview_counts_open_queues_and_only_links_to_authorized_reviews(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $other = $this->member(['email' => 'other@example.invalid']);
        config(['identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        DB::table('identity_verifications')->insert(['user_id' => $member->id, 'method' => 'face', 'status' => 'pending', 'consented_at' => now(), 'consent_version' => 'test', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('member_profile_photos')->insert(['id' => (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => 'private-test', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['pending', 'under_review', 'resolved'] as $status) {
            DB::table('synthetic_member_reports')->insert(['reporter_id' => $member->id, 'target_id' => $other->id, 'reason' => 'other', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_access_events')->insert(['actor_id' => $admin->id, 'member_id' => $member->id, 'action' => 'member_view', 'occurred_at' => now()]);

        $response = $this->actingAs($admin)->get('/admin')->assertOk();
        $this->assertSame(['reports' => 2, 'deletions' => 0, 'photos' => 1, 'identity' => 1], $response->viewData('attention'));
        $response->assertSee(route('admin.photos.index', ['status' => 'pending']), false)
            ->assertSee(route('identity-verification.queue', ['status' => 'pending']), false)
            ->assertSee(__('admin.action_member_view'))->assertDontSee('private-test');

        config(['identity.real_verification_enabled' => false]);
        $response = $this->get('/admin')->assertOk();
        $this->assertArrayNotHasKey('identity', $response->viewData('attention'));
        $response->assertDontSee(route('identity-verification.queue', ['status' => 'pending']), false);
    }

    public function test_overview_empty_state_and_production_photo_gate(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee(__('admin.no_attention'))->assertSee(__('admin.no_members'));
        $this->satisfyAdminMfa($admin);
        config(['identity.production_admin_review_enabled' => true, 'identity.data_lifecycle_ready' => true, 'identity.real_verification_enabled' => false]);
        $this->app->instance('env', 'production');
        try {
            $response = $this->get('/admin')->assertOk();
            $this->assertArrayNotHasKey('photos', $response->viewData('attention'));
            $response->assertDontSee(route('admin.photos.index', ['status' => 'pending']), false);
            $this->get(route('admin.photos.index'))->assertForbidden();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_admin_workspace_uses_english_without_changing_saved_locale(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['locale' => 'ur'])->save();
        $this->actingAs($admin)->withSession(['locale' => 'ur'])->get('/admin')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)->assertSee(__('admin.requires_attention', [], 'en'))
            ->assertDontSee('class="dashboard-sidebar-locale"', false)->assertDontSee('class="language-form', false);
        $this->assertSame('ur', $admin->fresh()->locale);
        $this->get('/about')->assertOk()->assertSee('lang="ur" dir="rtl"', false)->assertSee('class="language-form', false);
    }

    public function test_overview_activity_excludes_dashboard_views_but_preserves_the_audit_log(): void
    {
        $admin = $this->admin();
        DB::table('admin_access_events')->insert(['actor_id' => $admin->id, 'action' => 'member_list', 'occurred_at' => now()]);
        foreach (range(1, 7) as $ignored) {
            DB::table('admin_access_events')->insert(['actor_id' => $admin->id, 'action' => 'overview', 'occurred_at' => now()]);
        }

        $response = $this->actingAs($admin)->get('/admin')->assertOk()->assertSee(__('admin.action_member_list'))->assertDontSee(__('admin.action_overview'));
        $this->assertSame(['member_list'], $response->viewData('activity')->pluck('action')->all());
        $this->assertDatabaseCount('admin_access_events', 9);
        $this->get(route('admin.audit'))->assertOk()->assertSee(__('admin.action_overview'));
    }

    public function test_overview_links_open_the_existing_authorized_destinations(): void
    {
        config(['identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        $this->actingAs($this->admin());
        $links = [
            route('admin.members'),
            route('admin.members', ['email_status' => 'verified']),
            route('admin.members', ['email_status' => 'pending']),
            route('admin.members', ['profile_status' => 'complete']),
            route('identity-verification.queue', ['status' => 'pending']),
            route('admin.photos.index', ['status' => 'pending']),
            route('discovery.admin-reports'),
            route('admin.deletions'),
            route('admin.audit'),
        ];
        $overview = $this->get(route('admin.home'))->assertOk();
        foreach ($links as $link) {
            $overview->assertSee($link, false);
            $this->get($link)->assertOk();
        }
    }

    public function test_overview_review_activity_uses_authorized_decisions_without_private_notes(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $other = $this->member(['email' => 'other@example.invalid']);
        config(['identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        $verification = DB::table('identity_verifications')->insertGetId(['user_id' => $member->id, 'method' => 'face', 'status' => 'approved', 'consented_at' => now(), 'consent_version' => 'test', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('identity_verification_events')->insert(['verification_id' => $verification, 'actor_id' => $admin->id, 'action' => 'approved', 'details' => json_encode(['reason' => 'private identity detail']), 'occurred_at' => now()]);
        DB::table('profile_photo_review_events')->insert(['member_id' => $member->id, 'actor_id' => $admin->id, 'action' => 'rejected', 'private_notes' => 'private photo note', 'created_at' => now()]);
        $report = DB::table('synthetic_member_reports')->insertGetId(['reporter_id' => $member->id, 'target_id' => $other->id, 'reason' => 'other', 'status' => 'resolved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('synthetic_member_report_events')->insert(['report_id' => $report, 'actor_id' => $admin->id, 'action' => 'resolved', 'note' => 'private report note', 'created_at' => now()]);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee(__('admin.decision_identity_approved'))->assertSee(__('admin.decision_photo_rejected'))
            ->assertSee(__('admin.decision_report_resolved'))->assertDontSee('private identity detail')->assertDontSee('private photo note')->assertDontSee('private report note');

        config(['identity.real_verification_enabled' => false, 'identity.production_admin_review_enabled' => true]);
        $this->satisfyAdminMfa($admin);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin')->assertOk()->assertDontSee(__('admin.decision_identity_approved'))->assertDontSee(__('admin.decision_photo_rejected'))
                ->assertDontSee(__('admin.review_identity'))->assertDontSee(__('admin.review_photos'));
        } finally {
            $this->app->instance('env', 'testing');
        }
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
        $admin = $this->admin();
        $this->actingAs($admin);
        config(['identity.accounts_enabled' => false]);
        $this->get('/admin/members')->assertStatus(503);
        config(['identity.accounts_enabled' => true]);
        $this->satisfyAdminMfa($admin);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin')->assertForbidden();
            $this->get('/admin/members')->assertForbidden();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('admin_access_events', 0);
    }

    public function test_production_admin_review_requires_data_lifecycle_release_with_admin_mfa(): void
    {
        $admin = $this->admin();
        $this->satisfyAdminMfa($admin);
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

    public function test_language_route_preserves_member_detail_and_validates_its_id(): void
    {
        $member = $this->member();
        $this->actingAs($this->admin())->post('/language', ['locale' => 'ur', 'return_route' => 'admin.member', 'admin_member' => $member->id])->assertRedirect(route('admin.member', $member->id));
        $this->get('/admin/members/'.$member->id)->assertOk()->assertSee('dir="ltr"', false)->assertSee(__('admin.profile_details', [], 'en'));
        $this->postJson('/language', ['locale' => 'en', 'return_route' => 'admin.member', 'admin_member' => '../bad'])->assertUnprocessable();
    }
}
