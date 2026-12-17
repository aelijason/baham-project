<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $changes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $changes));
    }

    private function fixture(): int
    {
        return DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
    }

    public function test_block_is_account_scoped_prevents_interactions_and_can_be_undone(): void
    {
        $id = $this->fixture();
        $owner = $this->member();
        $other = $this->member();
        $this->actingAs($owner)->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/block')->assertRedirect(route('discovery.blocked'));
        $this->get('/member/discovery-preview')->assertDontSee('Example Ayla');
        $this->get('/member/discovery-preview/'.$id)->assertForbidden();
        foreach (['open', 'like', 'request', 'report', 'decision'] as $action) {
            $this->post('/member/discovery-preview/'.$id.'/'.$action, ['reason' => 'test_safety', 'decision' => 'accepted'])->assertForbidden();
        }
        $this->assertDatabaseCount('synthetic_matches', 0);
        $this->get('/member/discovery-blocked')->assertSee('Example Ayla');
        $this->actingAs($other)->get('/member/discovery-preview/'.$id)->assertOk();
        $this->post('/member/discovery-preview/'.$id.'/unblock')->assertRedirect();
        $this->assertDatabaseHas('synthetic_account_blocks', ['user_id' => $owner->id, 'fixture_id' => $id]);
        $this->actingAs($owner)->post('/member/discovery-preview/'.$id.'/unblock')->assertRedirect();
        $this->get('/member/discovery-preview/'.$id)->assertOk();
    }

    public function test_test_reports_require_valid_reason_and_do_not_contact_admins(): void
    {
        $id = $this->fixture();
        $member = $this->member();
        $this->actingAs($member)->post('/member/discovery-preview/'.$id.'/report', ['reason' => 'actual personal text'])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('synthetic_fixture_reports', 0);
        $this->post('/member/discovery-preview/'.$id.'/report', ['reason' => 'test_safety', 'user_id' => 999])->assertRedirect();
        $this->assertDatabaseHas('synthetic_fixture_reports', ['user_id' => $member->id, 'fixture_id' => $id, 'reason' => 'test_safety']);
    }

    public function test_report_rate_limit_is_separate_from_other_activity_and_still_enforced(): void
    {
        $id = $this->fixture();
        $this->actingAs($this->member());
        for ($i = 0; $i < 10; $i++) {
            $this->post('/member/discovery-preview/'.$id.'/open')->assertRedirect();
        }
        for ($i = 0; $i < 10; $i++) {
            $this->post('/member/discovery-preview/'.$id.'/report', ['reason' => 'test_safety'])->assertRedirect();
        }
        $this->post('/member/discovery-preview/'.$id.'/report', ['reason' => 'test_safety'])->assertStatus(429);
        $this->assertDatabaseCount('synthetic_fixture_reports', 10);
    }

    public function test_request_notifications_are_account_scoped_and_only_created_once_per_action(): void
    {
        $id = $this->fixture();
        $owner = $this->member();
        $other = $this->member();
        $this->actingAs($owner)->get('/member/discovery-notifications')->assertSee('No test notifications yet.');
        $this->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->assertDatabaseCount('synthetic_request_notifications', 2);
        $this->get('/member/discovery-notifications')->assertSee('You sent a test request.')->assertSee('A fictional acceptance was simulated.')->assertDontSee('Example Ayla');
        $this->actingAs($other)->get('/member/discovery-notifications')->assertSee('No test notifications yet.');
    }

    public function test_unauthorized_and_csrf_invalid_safety_requests_fail(): void
    {
        $id = $this->fixture();
        $this->post('/member/discovery-preview/'.$id.'/block')->assertForbidden();
        $this->actingAs($this->member(['role' => Role::Agent]))->get('/member/discovery-notifications')->assertForbidden();
        $this->actingAs($this->member(['email' => 'real@gmail.com']))->post('/member/discovery-preview/'.$id.'/report', ['reason' => 'test_other'])->assertForbidden();
        $this->actingAs($this->member());
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/member/discovery-preview/'.$id.'/block')->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_account_blocks', 0);
        $this->assertDatabaseCount('synthetic_fixture_reports', 0);
    }

    public function test_notification_failure_rolls_back_request_creation(): void
    {
        $id = $this->fixture();
        $this->actingAs($this->member());
        DB::unprepared("CREATE TRIGGER reject_test_notification BEFORE INSERT ON synthetic_request_notifications BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
        try {
            $this->post('/member/discovery-preview/'.$id.'/request')->assertStatus(500);
            $this->assertDatabaseCount('synthetic_match_requests', 0);
            $this->assertDatabaseCount('synthetic_request_notifications', 0);
        } finally {
            DB::unprepared('DROP TRIGGER reject_test_notification');
        }
    }
}
