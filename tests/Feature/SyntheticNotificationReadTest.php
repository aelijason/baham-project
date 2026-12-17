<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticDashboard;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticNotificationReadTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $changes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $changes));
    }

    private function createEvent(User $member): int
    {
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($member)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();

        return DB::table('synthetic_request_notifications')->where('user_id', $member->id)->value('id');
    }

    public function test_only_the_owner_can_mark_an_event_read_and_retries_are_idempotent(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $id = $this->createEvent($owner);
        $url = '/member/discovery-notifications/'.$id.'/read';
        $this->get('/member/discovery-notifications')->assertSee('Mark as read');
        $this->assertDatabaseHas('synthetic_request_notifications', ['id' => $id, 'read_at' => null]);
        $this->actingAs($other)->post($url)->assertNotFound();
        $this->assertDatabaseHas('synthetic_request_notifications', ['id' => $id, 'read_at' => null]);
        $this->actingAs($owner)->post($url)->assertRedirect(route('discovery.notifications'));
        $readAt = DB::table('synthetic_request_notifications')->where('id', $id)->value('read_at');
        $this->assertNotNull($readAt);
        $this->travel(1)->minute();
        $this->post($url)->assertRedirect();
        $this->assertSame($readAt, DB::table('synthetic_request_notifications')->where('id', $id)->value('read_at'));
        $this->assertSame(0, app(SyntheticDashboard::class)->forUser($owner)['unread']);
        $this->assertSame(1, app(SyntheticDashboard::class)->forUser($owner)['updates']);
        $this->get('/member/discovery-notifications')->assertSee('Read')->assertDontSee('Mark as read');
    }

    public function test_access_csrf_and_rate_limits_are_enforced(): void
    {
        $owner = $this->member();
        $id = $this->createEvent($owner);
        $url = '/member/discovery-notifications/'.$id.'/read';
        $this->actingAs($this->member(['role' => Role::Agent]))->post($url)->assertForbidden();
        $this->actingAs($this->member(['email' => 'real@gmail.com']))->post($url)->assertForbidden();
        $this->actingAs($owner);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post($url)->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $success = 0;
        $limited = false;
        for ($i = 0; $i < 31; $i++) {
            $response = $this->post($url);
            if ($response->status() === 429) {
                $limited = true;
                break;
            }
            $response->assertRedirect();
            $success++;
        }
        $this->assertGreaterThan(0, $success);
        $this->assertTrue($limited);
    }

    public function test_notification_page_paginates_without_exposing_another_accounts_updates(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $this->createEvent($owner);
        $requestId = DB::table('synthetic_match_requests')->where('user_id', $owner->id)->value('id');
        for ($i = 0; $i < 21; $i++) {
            DB::table('synthetic_request_notifications')->insert(['user_id' => $owner->id, 'request_id' => $requestId, 'event' => 'fixture-'.$i, 'created_at' => now()]);
        }
        $this->actingAs($owner)->get('/member/discovery-notifications')->assertOk()->assertSee('Page 1 of 2')->assertSee('Next');
        $this->get('/member/discovery-notifications?page=2')->assertOk()->assertSee('Page 2 of 2')->assertSee('Previous');
        $this->actingAs($other)->get('/member/discovery-notifications')->assertOk()->assertSee('No test notifications yet.');
    }
}
