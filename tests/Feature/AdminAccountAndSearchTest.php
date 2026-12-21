<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Controllers\AdminSettingsController;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AdminAccountAndSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    public function test_search_returns_only_matching_members_and_requires_admin_access(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create(['email' => 'find@example.test']);
        User::factory()->create(['role' => Role::Agent, 'email' => 'find-agent@example.test']);
        Profile::unguarded(fn () => Profile::create(['user_id' => $member->id, 'display_name' => 'Find Name']));
        $this->getJson(route('admin.member-search', ['q' => 'find']))->assertForbidden();
        $this->actingAs($member)->getJson(route('admin.member-search', ['q' => 'find']))->assertForbidden();
        $this->actingAs($admin)->getJson(route('admin.member-search', ['q' => 'find']))->assertOk()
            ->assertJsonCount(1, 'members')->assertJsonPath('members.0.email', 'find@example.test')
            ->assertJsonPath('members.0.url', route('admin.member', $member->id))->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson(route('admin.member-search', ['q' => '%_']))->assertOk()->assertJsonCount(0, 'members');
        $this->getJson(route('admin.member-search', ['q' => 'x']))->assertUnprocessable();
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'member_search']);
        $this->get('/admin')->assertSee('data-admin-global-search', false)->assertSee('Search anything in Baham...')->assertDontSee('data-admin-member-search', false);
    }

    public function test_admin_can_update_only_own_password_and_audit_it(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'old-password-123']);
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('admin.settings'))->assertForbidden();
        $this->put(route('admin.settings.password'), [])->assertForbidden();
        session()->flush();
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee($admin->email)->assertSee('Session management is unavailable');
        $this->from(route('admin.settings'))->put(route('admin.settings.password'), ['current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('old-password-123', $admin->fresh()->password));
        $this->put(route('admin.settings.password'), ['current_password' => 'old-password-123', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertRedirect(route('admin.settings'));
        $this->assertTrue(Hash::check('new-password-123', $admin->fresh()->password));
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'password_changed']);
        $this->get(route('admin.settings'))->assertOk();
    }

    public function test_session_revocation_requires_password_and_targets_only_admins_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'old-password-123']);
        $other = User::factory()->create();
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk();
        $current = str_repeat('a', 40);
        foreach ([[$current, $admin->id], ['other-session', $admin->id], ['another-user', $other->id]] as [$id, $userId]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $this->from(route('admin.settings'))->post(route('admin.settings.sessions'), ['current_password' => 'wrong'])->assertRedirect(route('admin.settings'))->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
        $request = Request::create(route('admin.settings.sessions'), 'POST', ['current_password' => 'old-password-123']);
        $request->setUserResolver(fn () => $admin);
        $request->setLaravelSession(session()->driver());
        $request->session()->setId($current);
        $this->assertSame(route('admin.settings'), app(AdminSettingsController::class)->revokeOthers($request)->getTargetUrl());
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertDatabaseHas('sessions', ['id' => $current]);
        $this->assertDatabaseHas('sessions', ['id' => 'another-user']);
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'sessions_revoked']);
    }

    public function test_personal_update_requires_password_and_cannot_change_role_or_another_account(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'old-password-123']);
        $other = User::factory()->create();
        $this->actingAs($admin)->from(route('admin.settings'))->put(route('admin.settings.personal'), ['name' => 'New name', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->put(route('admin.settings.personal'), ['name' => 'New name', 'current_password' => 'old-password-123', 'role' => 'member', 'id' => $other->id])->assertRedirect(route('admin.settings'));
        $this->assertSame('New name', $admin->fresh()->name);
        $this->assertSame(Role::Admin, $admin->fresh()->role);
        $this->assertNotSame('New name', $other->fresh()->name);
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'admin_name_updated']);
    }

    public function test_activity_history_is_scoped_to_the_current_admin(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Admin]);
        DB::table('admin_access_events')->insert([
            ['actor_id' => $admin->id, 'action' => 'password_changed', 'occurred_at' => now()],
            ['actor_id' => $other->id, 'action' => 'session_revoked', 'occurred_at' => now()],
        ]);
        $this->actingAs($admin)->get(route('admin.settings.activity'))->assertOk()->assertSee('Password Changed')->assertDontSee('Session Revoked');
        $this->get(route('admin.settings.activity', ['action' => 'session_revoked']))->assertOk()->assertDontSee('Password Changed')->assertDontSee('Session Revoked');
        $this->get(route('admin.settings.activity', ['category' => 'security', 'q' => 'password']))->assertOk()->assertSee('Password Changed')->assertDontSee('Session Revoked');
        $this->get(route('admin.settings.activity', ['category' => 'account']))->assertOk()->assertDontSee('Password Changed');
        $this->actingAs(User::factory()->create())->get(route('admin.settings.activity'))->assertForbidden();
    }

    public function test_admin_phone_update_requires_password_and_stores_encrypted_unverified_number(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'old-password-123']);
        $this->actingAs($admin)->from(route('admin.settings'))->put(route('admin.settings.phone'), ['contact_phone' => '+923001234567', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->put(route('admin.settings.phone'), ['contact_phone' => '+923001234567', 'current_password' => 'old-password-123'])->assertRedirect(route('admin.settings'));
        $this->assertSame('+923001234567', $admin->fresh()->contact_phone);
        $this->assertNotSame('+923001234567', DB::table('users')->where('id', $admin->id)->value('contact_phone'));
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'admin_phone_updated']);
        $this->get(route('admin.settings'))->assertSee('Phone verification is not available.');
    }

    public function test_display_preferences_are_validated_and_scoped_to_the_current_admin(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Admin]);
        $values = ['timezone' => 'Europe/London', 'date_format' => 'Y-m-d', 'time_format' => 'H:i', 'activity_per_page' => 10, 'user_id' => $other->id];
        $this->actingAs($admin)->put(route('admin.settings.preferences.update'), $values)->assertRedirect(route('admin.settings.preferences'));
        $this->assertDatabaseHas('admin_display_preferences', ['user_id' => $admin->id, 'timezone' => 'Europe/London', 'activity_per_page' => 10]);
        $this->assertDatabaseMissing('admin_display_preferences', ['user_id' => $other->id]);
        $this->get(route('admin.settings.preferences'))->assertOk()->assertSee('Europe/London');
        $this->get(route('admin.members'))->assertOk()->assertViewHas('members', fn ($members) => $members->perPage() === 10);
        $this->get(route('admin.deletions'))->assertOk()->assertViewHas('requests', fn ($requests) => $requests->perPage() === 10);
        $this->get(route('admin.audit'))->assertOk()->assertViewHas('events', fn ($events) => $events->perPage() === 10);
        $this->get(route('admin.settings.notifications'))->assertOk()->assertSee('Essential security notifications are always enabled');
        $this->from(route('admin.settings.preferences'))->put(route('admin.settings.preferences.update'), array_merge($values, ['timezone' => 'invalid-zone']))->assertSessionHasErrors('timezone');
        $this->actingAs(User::factory()->create())->get(route('admin.settings.preferences'))->assertForbidden();
    }

    public function test_admin_sidebar_preference_persists_and_is_owner_scoped(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->putJson(route('admin.settings.sidebar'), ['sidebar_collapsed' => true, 'user_id' => $other->id])->assertNoContent();
        $this->assertDatabaseHas('admin_display_preferences', ['user_id' => $admin->id, 'sidebar_collapsed' => 1]);
        $this->assertDatabaseMissing('admin_display_preferences', ['user_id' => $other->id]);
        $this->get('/admin')->assertSee('data-admin-sidebar-collapsed="1"', false);
        $this->putJson(route('admin.settings.sidebar'), ['sidebar_collapsed' => 'invalid'])->assertUnprocessable();
        session()->flush();
        $this->actingAs(User::factory()->create())->putJson(route('admin.settings.sidebar'), ['sidebar_collapsed' => false])->assertForbidden();
    }

    public function test_saved_timezone_and_format_apply_to_activity_and_notifications(): void
    {
        config(['app.timezone' => 'UTC']);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->put(route('admin.settings.preferences.update'), [
            'timezone' => 'Asia/Karachi', 'date_format' => 'Y-m-d', 'time_format' => 'H:i', 'activity_per_page' => 10,
        ])->assertRedirect();
        DB::table('admin_access_events')->insert(['actor_id' => $admin->id, 'action' => 'password_changed', 'occurred_at' => '2026-01-01 23:30:00']);
        $this->get(route('admin.settings.activity', ['action' => 'password_changed']))->assertOk()->assertSee('2026-01-02 04:30');
        $this->get(route('admin.settings.activity', ['action' => 'password_changed', 'to' => '2026-01-01']))->assertOk()->assertDontSee('2026-01-02 04:30');
        $this->get(route('admin.settings.activity', ['action' => 'password_changed', 'from' => '2026-01-02', 'to' => '2026-01-02']))->assertOk()->assertSee('2026-01-02 04:30');
        $this->get(route('admin.notifications'))->assertOk()->assertViewHas('notifications', fn ($items) => $items->perPage() === 10);
    }

    public function test_individual_revocation_is_scoped_and_requires_confirmation(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'old-password-123']);
        $other = User::factory()->create();
        foreach ([['admin-other', $admin->id], ['member-session', $other->id]] as [$id, $userId]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $reference = fn ($id) => hash_hmac('sha256', 'admin-session|'.$admin->id.'|'.$id, config('app.key'));
        $request = Request::create('/', 'POST', ['current_password' => 'old-password-123', 'confirm' => '1']);
        $request->setUserResolver(fn () => $admin);
        $request->setLaravelSession(session()->driver());
        $request->session()->setId(str_repeat('a', 40));
        $this->actingAs($admin);
        $this->assertSame(route('admin.settings.sessions.view'), app(AdminSettingsController::class)->revokeSession($request, $reference('admin-other'))->getTargetUrl());
        $this->assertDatabaseMissing('sessions', ['id' => 'admin-other']);
        $this->assertDatabaseHas('sessions', ['id' => 'member-session']);
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'session_revoked']);
        try {
            app(AdminSettingsController::class)->revokeSession($request, $reference('member-session'));
            $this->fail('Another user session must not be revoked.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseHas('sessions', ['id' => 'member-session']);
        }
    }
}
