<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticDiscoveryInteractionTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    private function fixture(): int
    {
        return DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
    }

    public function test_explicit_open_records_real_preview_action_and_like_is_unique_per_account(): void
    {
        $id = $this->fixture();
        $user = $this->member();
        $other = $this->member();
        $this->actingAs($user)->get('/member/discovery-preview')->assertSee('Opening an example records a test view');
        $this->assertDatabaseCount('synthetic_discovery_views', 0);
        $this->get('/member/discovery-preview/'.$id)->assertOk()->assertSee('Example Ayla');
        $this->assertDatabaseCount('synthetic_discovery_views', 0);
        $this->post('/member/discovery-preview/'.$id.'/open', ['user_id' => $other->id])->assertRedirect(route('discovery.example', $id));
        $this->assertDatabaseHas('synthetic_discovery_views', ['user_id' => $user->id, 'fixture_id' => $id]);
        $this->get('/member/discovery-preview/'.$id)->assertOk();
        $this->assertDatabaseCount('synthetic_discovery_views', 1);
        $this->post('/member/discovery-preview/'.$id.'/like', ['user_id' => $other->id])->assertRedirect(route('discovery.example', $id));
        $this->post('/member/discovery-preview/'.$id.'/like')->assertRedirect(route('discovery.example', $id));
        $this->assertDatabaseCount('synthetic_discovery_likes', 1);
        $this->assertDatabaseHas('synthetic_discovery_likes', ['user_id' => $user->id, 'fixture_id' => $id]);
        $this->get('/member/discovery-preview/'.$id)->assertSee('You liked this example.');
        $this->actingAs($other)->get('/member/discovery-preview/'.$id)->assertSee('Like this example')->assertDontSee('You liked this example.');
        $this->post('/member/discovery-preview/'.$id.'/like')->assertRedirect();
        $this->assertDatabaseCount('synthetic_discovery_likes', 2);
    }

    public function test_hidden_blocked_foreign_fixture_and_unauthorized_actors_cannot_interact(): void
    {
        $id = $this->fixture();
        $viewer = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-viewer')->value('id');
        $user = $this->member();
        $this->post('/member/discovery-preview/'.$id.'/open')->assertForbidden();
        $this->actingAs($this->member(['role' => Role::Agent]))->post('/member/discovery-preview/'.$id.'/like')->assertForbidden();
        $this->actingAs($this->member(['email' => 'not-synthetic@gmail.com']))->post('/member/discovery-preview/'.$id.'/like')->assertForbidden();
        $this->actingAs($user)->post('/member/discovery-preview/999999/like')->assertForbidden();
        DB::table('discovery_fixture_blocks')->insert(['blocker_id' => $id, 'blocked_id' => $viewer]);
        $this->get('/member/discovery-preview/'.$id)->assertForbidden();
        $this->post('/member/discovery-preview/'.$id.'/open')->assertForbidden();
        $this->post('/member/discovery-preview/'.$id.'/like')->assertForbidden();
        $this->assertDatabaseCount('synthetic_discovery_likes', 0);
        $this->assertDatabaseCount('synthetic_discovery_views', 0);
        config(['synthetic_verification.enabled' => false]);
        $this->get('/member/discovery-preview/'.$id)->assertForbidden();
    }

    public function test_csrf_is_enforced_for_interactions(): void
    {
        $id = $this->fixture();
        $this->app->instance('env', 'local');
        try {
            $this->actingAs($this->member())->withSession(['_token' => Str::random(40)])
                ->post('/member/discovery-preview/'.$id.'/like')->assertStatus(419);
            $this->assertDatabaseCount('synthetic_discovery_likes', 0);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
