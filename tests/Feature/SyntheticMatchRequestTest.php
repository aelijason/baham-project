<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticMatchRequestTest extends TestCase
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

    public function test_simulated_acceptance_is_transactional_idempotent_and_never_exposes_contact(): void
    {
        $id = $this->fixture();
        $member = $this->member();
        $other = $this->member();
        $this->actingAs($member)->get('/member/discovery-preview/'.$id)->assertSee('no real person is contacted');
        $this->post('/member/discovery-preview/'.$id.'/request', ['user_id' => $other->id])->assertRedirect();
        $row = DB::table('synthetic_match_requests')->sole();
        $this->assertSame($member->id, $row->user_id);
        $this->assertSame('pending', $row->status);
        $this->assertTrue(now()->addDays(30)->diffInSeconds($row->expires_at, true) < 3);
        $this->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        $this->assertDatabaseCount('synthetic_match_requests', 1);
        $this->actingAs($other)->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertNotFound();
        $this->assertDatabaseCount('synthetic_matches', 0);
        $this->actingAs($member)->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'cancelled'])->assertRedirect();
        $this->assertDatabaseCount('synthetic_matches', 1);
        $this->assertDatabaseHas('synthetic_match_requests', ['user_id' => $member->id, 'fixture_id' => $id, 'status' => 'accepted']);
        $this->get('/member/discovery-preview/'.$id)->assertSee('Simulated match created')->assertDontSee($other->email);
    }

    public function test_expired_declined_and_cancelled_requests_cannot_create_matches(): void
    {
        $id = $this->fixture();
        foreach (['declined', 'cancelled'] as $decision) {
            $user = $this->member();
            $this->actingAs($user)->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
            $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => $decision])->assertRedirect();
            $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
            $this->assertDatabaseHas('synthetic_match_requests', ['user_id' => $user->id, 'fixture_id' => $id, 'status' => $decision]);
        }
        $user = $this->member();
        $this->actingAs($user)->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        $this->travel(30)->days();
        $this->get('/member/discovery-preview/'.$id)->assertSee('Expired');
        $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->assertDatabaseHas('synthetic_match_requests', ['user_id' => $user->id, 'fixture_id' => $id, 'status' => 'expired']);
        $this->assertDatabaseCount('synthetic_matches', 0);
    }

    public function test_validation_role_block_and_csrf_protect_request_actions(): void
    {
        $id = $this->fixture();
        $this->post('/member/discovery-preview/'.$id.'/request')->assertForbidden();
        $this->actingAs($this->member(['role' => Role::Agent]))->post('/member/discovery-preview/'.$id.'/request')->assertForbidden();
        $user = $this->member();
        $this->actingAs($user)->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'made-up'])->assertSessionHasErrors('decision');
        $viewer = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-viewer')->value('id');
        DB::table('discovery_fixture_blocks')->insert(['blocker_id' => $id, 'blocked_id' => $viewer]);
        $this->post('/member/discovery-preview/'.$id.'/request')->assertForbidden();
        $this->assertDatabaseCount('synthetic_match_requests', 0);
        DB::table('discovery_fixture_blocks')->delete();
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/member/discovery-preview/'.$id.'/request')->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_match_requests', 0);
    }

    public function test_failed_match_creation_rolls_back_acceptance(): void
    {
        $id = $this->fixture();
        $user = $this->member();
        $this->actingAs($user)->post('/member/discovery-preview/'.$id.'/request')->assertRedirect();
        DB::unprepared("CREATE TRIGGER reject_test_match BEFORE INSERT ON synthetic_matches BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
        try {
            $this->post('/member/discovery-preview/'.$id.'/decision', ['decision' => 'accepted'])->assertStatus(500);
            $this->assertDatabaseHas('synthetic_match_requests', ['user_id' => $user->id, 'fixture_id' => $id, 'status' => 'pending']);
            $this->assertDatabaseCount('synthetic_matches', 0);
        } finally {
            DB::unprepared('DROP TRIGGER reject_test_match');
        }
    }
}
