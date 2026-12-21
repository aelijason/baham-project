<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Controllers\AdminSettingsController;
use App\Modules\Identity\Models\AdminMfa;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminSecurityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.admin_security_test_delivery' => true, 'mail.default' => 'smtp', 'session.driver' => 'database']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Storage::fake('local');
        Notification::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'password' => 'Synthetic-password-123']);
    }

    public function test_password_phone_and_photo_events_are_private_and_never_include_secrets(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.phone'), ['contact_phone' => '+923001234567', 'current_password' => 'Synthetic-password-123'])->assertRedirect();
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertRedirect();
        $this->delete(route('admin.photo.destroy'), ['confirm' => 1])->assertRedirect();
        $this->put(route('admin.settings.password'), ['current_password' => 'Synthetic-password-123', 'password' => 'Another-password-123', 'password_confirmation' => 'Another-password-123'])->assertRedirect();
        $this->assertCount(4, $admin->notifications);
        $this->assertCount(0, $other->notifications);
        $data = $admin->notifications->pluck('data')->toJson();
        $this->assertStringNotContainsString('Synthetic-password-123', $data);
        $this->assertStringNotContainsString('+923001234567', $data);
        $this->assertTrue($admin->notifications->firstWhere('data.event', 'password_changed')->data['mandatory']);
        $this->assertFalse($admin->notifications->firstWhere('data.event', 'photo_updated')->data['mandatory']);
    }

    public function test_mfa_recovery_and_session_events_are_recorded(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.mfa.start'), ['current_password' => 'Synthetic-password-123']);
        $mfa = AdminMfa::firstOrFail();
        $this->post(route('admin.mfa.confirm'), ['mfa_code' => (new Google2FA)->getCurrentOtp($mfa->pending_secret)])->assertRedirect();
        $codes = decrypt(session('recovery_codes'));
        $this->post(route('admin.mfa.regenerate'), ['current_password' => 'Synthetic-password-123', 'mfa_code' => $codes[0]])->assertRedirect();
        $newCodes = decrypt(session('recovery_codes'));
        $this->post('/logout');
        $this->post('/login', ['email' => $admin->email, 'password' => 'Synthetic-password-123'])->assertRedirect(route('admin.mfa.challenge'));
        $this->post(route('admin.mfa.verify'), ['mfa_code' => $newCodes[0]])->assertRedirect();
        $this->post(route('admin.settings.sessions'), ['current_password' => 'Synthetic-password-123'])->assertRedirect();
        $events = $admin->notifications()->get()->map(fn ($n) => $n->data['event'])->all();
        $this->assertContains('mfa_enabled', $events);
        $this->assertContains('recovery_regenerated', $events);
        $this->assertSame(2, count(array_filter($events, fn ($event) => $event === 'recovery_used')));
        $this->assertContains('sessions_revoked', $events);
    }

    public function test_idempotency_and_owner_validation(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $admin->id, 'action' => 'password_changed', 'occurred_at' => now()]);
        $service = app(AdminSecurityNotifications::class);
        DB::transaction(function () use ($service, $admin, $audit): void {
            $this->assertSame($service->record($admin, 'password_changed', $audit), $service->record($admin, 'password_changed', $audit));
        });
        $this->assertSame(1, $admin->notifications()->count());
        $this->expectException(\InvalidArgumentException::class);
        $service->record($other, 'password_changed', $audit);
    }

    public function test_mail_failure_does_not_undo_a_committed_change(): void
    {
        $admin = $this->admin();
        Notification::shouldReceive('route')->andThrow(new \RuntimeException('smtp failure'));
        $this->actingAs($admin)->put(route('admin.settings.phone'), ['contact_phone' => '+923001234567', 'current_password' => 'Synthetic-password-123'])->assertRedirect();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $this->assertSame('+923001234567', $admin->fresh()->contact_phone);
        $this->assertDatabaseHas('admin_security_deliveries', ['mail_status' => 'failed', 'failure_kind' => 'uncertain']);
    }

    public function test_individual_session_revocation_is_notified_without_session_identifier(): void
    {
        $admin = $this->admin();
        DB::table('sessions')->insert(['id' => 'private-session-id', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $request = Request::create('/', 'POST', ['current_password' => 'Synthetic-password-123', 'confirm' => '1']);
        $request->setUserResolver(fn () => $admin);
        $request->setLaravelSession(session()->driver());
        $request->session()->setId(str_repeat('a', 40));
        $this->actingAs($admin);
        $reference = hash_hmac('sha256', 'admin-session|'.$admin->id.'|private-session-id', config('app.key'));
        app(AdminSettingsController::class)->revokeSession($request, $reference);
        $data = $admin->notifications()->firstOrFail()->data;
        $this->assertSame('session_revoked', $data['event']);
        $this->assertStringNotContainsString('private-session-id', json_encode($data));
    }
}
