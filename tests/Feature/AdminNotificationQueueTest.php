<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Jobs\DeliverAdminSecurityNotification;
use App\Modules\Identity\Notifications\AdminSecurityNotice;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminNotificationQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.admin_security_test_delivery' => true, 'mail.default' => 'smtp']);
        Notification::fake();
    }

    private function createNotice(User $admin): string
    {
        return DB::transaction(function () use ($admin): string {
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $admin->id, 'action' => 'password_changed', 'occurred_at' => now()]);

            return app(AdminSecurityNotifications::class)->record($admin, 'password_changed', $audit);
        });
    }

    public function test_queue_processing_and_repeated_job_do_not_duplicate_delivery(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $id = $this->createNotice($admin);
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'queued']);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringNotContainsString($admin->email, DB::table('jobs')->value('payload'));
        $this->assertNotSame($admin->email, DB::table('admin_security_deliveries')->value('recipient'));
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'sent', 'attempt_count' => 1]);
        (new DeliverAdminSecurityNotification($id))->handle();
        Notification::assertSentOnDemandTimes(AdminSecurityNotice::class, 1);
        Notification::assertSentOnDemand(AdminSecurityNotice::class, fn ($notice, $channels, AnonymousNotifiable $notifiable) => ($notifiable->routes['mail'] ?? null) === $admin->email);
    }

    public function test_rollback_does_not_create_notification_or_job(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        try {
            DB::transaction(function () use ($admin): void {
                $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $admin->id, 'action' => 'password_changed', 'occurred_at' => now()]);
                app(AdminSecurityNotifications::class)->record($admin, 'password_changed', $audit);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('admin_security_deliveries', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_pre_send_configuration_failures_retry_with_backoff_and_safe_owner_retry(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Admin]);
        $id = $this->createNotice($admin);
        config(['mail.default' => 'log']);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $job = (new DeliverAdminSecurityNotification($id))->withFakeQueueInteractions();
            $job->handle();
            if ($attempt < 5) {
                $job->assertReleased([60, 300, 900, 1800][$attempt - 1]);
            }
        }
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'failed', 'failure_kind' => 'configuration', 'attempt_count' => 5]);
        $this->assertSame(5, DB::table('admin_security_delivery_attempts')->where('notification_id', $id)->count());
        $this->assertStringNotContainsString($admin->email, DB::table('admin_security_delivery_attempts')->where('notification_id', $id)->get()->toJson());
        config(['mail.default' => 'smtp']);
        $this->actingAs($other)->post(route('admin.notifications.retry', $id))->assertNotFound();
        session()->flush();
        $this->actingAs($admin)->post(route('admin.notifications.retry', $id))->assertRedirect();
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'queued', 'attempt_count' => 5, 'cycle_attempt_count' => 0]);
    }

    public function test_database_worker_retries_a_pre_send_configuration_failure(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $id = $this->createNotice($admin);
        config(['mail.default' => 'log']);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            DB::table('jobs')->update(['available_at' => time() - 1]);
            $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
            $expected = $attempt === 5 ? 'failed' : 'retrying';
            $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => $expected, 'attempt_count' => $attempt]);
        }
        $this->assertDatabaseCount('jobs', 0);
        Notification::assertNothingSent();
    }

    public function test_uncertain_smtp_failure_is_not_automatically_or_manually_retried(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $id = $this->createNotice($admin);
        Notification::shouldReceive('route')->andThrow(new \RuntimeException('transport failed'));
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'admin-security', '--once' => true])->assertSuccessful();
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'failed', 'failure_kind' => 'uncertain']);
        $this->assertDatabaseHas('admin_security_delivery_attempts', ['notification_id' => $id, 'outcome' => 'failed', 'failure_kind' => 'uncertain']);
        $this->actingAs($admin)->post(route('admin.notifications.retry', $id))->assertStatus(409);
        $this->assertNull(DB::table('notifications')->where('id', $id)->value('read_at'));
    }

    public function test_reconciliation_recovers_unpublished_jobs_without_requeueing_existing_or_uncertain_sends(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $queued = $this->createNotice($admin);
        DB::table('admin_security_deliveries')->where('notification_id', $queued)->update(['updated_at' => now()->subMinutes(20)]);
        $this->assertSame(0, app(AdminSecurityNotifications::class)->reconcile());
        $this->assertDatabaseCount('jobs', 1);
        DB::table('admin_security_deliveries')->where('notification_id', $queued)->update(['mail_status' => 'pending', 'queue_job_id' => null]);
        $this->assertSame(1, app(AdminSecurityNotifications::class)->reconcile());
        DB::table('admin_security_deliveries')->where('notification_id', $queued)->update(['mail_status' => 'processing', 'processing_started_at' => now()->subMinutes(6)]);
        $this->assertSame(0, app(AdminSecurityNotifications::class)->reconcile());
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $queued, 'mail_status' => 'failed', 'failure_kind' => 'uncertain', 'recipient' => null]);
    }

    public function test_reconciliation_recovers_lost_retry_without_duplicating_an_existing_job(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $id = $this->createNotice($admin);
        DB::table('admin_security_deliveries')->where('notification_id', $id)->update(['mail_status' => 'retrying', 'updated_at' => now()->subMinutes(80)]);
        $this->assertSame(0, app(AdminSecurityNotifications::class)->reconcile());
        $this->assertDatabaseCount('jobs', 1);
        DB::table('jobs')->delete();
        $this->assertSame(1, app(AdminSecurityNotifications::class)->reconcile());
        $this->assertDatabaseHas('admin_security_deliveries', ['notification_id' => $id, 'mail_status' => 'queued']);
    }
}
