<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminNotificationsCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.admin_security_test_delivery' => true, 'mail.default' => 'smtp']);
        Notification::fake();
        Storage::fake('local');
    }

    private function record(User $user, string $event = 'password_changed', string $action = 'password_changed'): string
    {
        return DB::transaction(function () use ($user, $event, $action): string {
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => $action, 'occurred_at' => now()]);

            return app(AdminSecurityNotifications::class)->record($user, $event, $audit);
        });
    }

    public function test_center_and_bell_are_scoped_and_read_actions_cannot_modify_another_account(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Admin]);
        $own = $this->record($admin);
        $foreign = $this->record($other, 'phone_changed', 'admin_phone_updated');
        $this->actingAs($admin)->get(route('admin.notifications'))->assertOk()->assertSee('Password changed')->assertDontSee('Phone number changed');
        $this->get('/admin')->assertSee('Password changed')->assertSee('1 unread')->assertDontSee('Phone number changed');
        $this->post(route('admin.notifications.read', $foreign))->assertNotFound();
        $this->post(route('admin.notifications.unread', $foreign))->assertNotFound();
        $this->post(route('admin.notifications.read', $own))->assertRedirect();
        $this->assertNotNull(DB::table('notifications')->where('id', $own)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id', $foreign)->value('read_at'));
        $another = $this->record($admin, 'phone_changed', 'admin_phone_updated');
        $this->post(route('admin.notifications.read-all'))->assertRedirect();
        $this->assertNotNull(DB::table('notifications')->where('id', $another)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id', $foreign)->value('read_at'));
        $this->post(route('admin.notifications.unread', $own))->assertRedirect();
        $this->assertNull(DB::table('notifications')->where('id', $own)->value('read_at'));
        $this->get(route('admin.notifications', ['status' => 'unread', 'category' => 'security']))->assertOk()->assertSee('Password changed')->assertDontSee('Phone number changed');
        session()->flush();
        $this->actingAs(User::factory()->create())->get(route('admin.notifications'))->assertForbidden();
    }

    public function test_optional_photo_email_can_be_disabled_but_mandatory_security_is_always_delivered(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'Synthetic-password-123']);
        $this->actingAs($admin)->put(route('admin.notifications.preferences'), ['photo_activity_email' => 0, 'security_enabled' => 0])->assertRedirect();
        $this->assertDatabaseHas('admin_display_preferences', ['user_id' => $admin->id, 'photo_activity_email' => 0]);
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('test.jpg')])->assertRedirect();
        $this->assertDatabaseHas('admin_security_deliveries', ['mail_status' => 'disabled']);
        $this->put(route('admin.settings.phone'), ['contact_phone' => '+923001234567', 'current_password' => 'Synthetic-password-123'])->assertRedirect();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $this->assertDatabaseHas('admin_security_deliveries', ['mail_status' => 'sent']);
        $notices = $admin->notifications()->get();
        $this->assertCount(2, $notices);
        $this->assertTrue($notices->firstWhere('data.event', 'phone_changed')->data['mandatory']);
        $this->get(route('admin.notifications', ['category' => 'activity']))->assertSee('Profile photograph updated')->assertViewHas('notifications', fn ($items) => $items->count() === 1 && $items->first()->data['event'] === 'photo_updated');
        $this->put(route('admin.notifications.preferences'), ['photo_activity_email' => 1])->assertRedirect();
        $this->delete(route('admin.photo.destroy'), ['confirm' => 1])->assertRedirect();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $photoRemoved = $admin->notifications()->get()->firstWhere('data.event', 'photo_removed');
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $photoRemoved->id, 'mail_status' => 'sent']);
    }
}
