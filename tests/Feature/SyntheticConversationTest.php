<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticConversationTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $changes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $changes));
    }

    private function matchFor(User $user): array
    {
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();

        return [$fixture, DB::table('synthetic_matches')->where('user_id', $user->id)->value('id')];
    }

    public function test_both_test_payment_flags_are_required_and_user_cannot_forge_them(): void
    {
        $user = $this->member();
        [$fixture, $match] = $this->matchFor($user);
        $url = '/member/test-conversations/'.$match;
        $this->get($url)->assertForbidden();
        $this->post($url.'/messages', ['body' => 'synthetic', 'test_viewer_confirmed' => 1, 'test_example_confirmed' => 1])->assertForbidden();
        DB::table('synthetic_chat_payment_fixtures')->insert(['match_id' => $match, 'test_viewer_confirmed' => true, 'test_example_confirmed' => false]);
        $this->get($url)->assertForbidden();
        DB::table('synthetic_chat_payment_fixtures')->where('match_id', $match)->update(['test_viewer_confirmed' => false, 'test_example_confirmed' => true]);
        $this->get($url)->assertForbidden();
        DB::table('synthetic_chat_payment_fixtures')->where('match_id', $match)->update(['test_viewer_confirmed' => true]);
        $this->get($url)->assertOk()->assertSee('Automated test environment only');
        $this->assertDatabaseCount('synthetic_chat_messages', 0);
        $this->actingAs($this->member())->get($url)->assertForbidden();
        $this->actingAs($this->member(['role' => Role::Agent]))->get($url)->assertForbidden();
        $this->actingAs($user);
        $this->post('/member/discovery-preview/'.$fixture.'/block')->assertRedirect();
        $this->get($url)->assertForbidden();
        $this->post($url.'/messages', ['body' => 'synthetic'])->assertForbidden();
    }

    public function test_escaped_text_validation_polling_and_preview_environment_gate(): void
    {
        $user = $this->member();
        [, $match] = $this->matchFor($user);
        DB::table('synthetic_chat_payment_fixtures')->insert(['match_id' => $match, 'test_viewer_confirmed' => true, 'test_example_confirmed' => true]);
        $url = '/member/test-conversations/'.$match;
        $this->post($url.'/messages', ['body' => '<script>alert(1)</script>', 'author_id' => 999])->assertRedirect($url);
        $this->assertDatabaseHas('synthetic_chat_messages', ['match_id' => $match, 'author_id' => $user->id]);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->getJson($url.'/messages')->assertOk()->assertJsonPath('messages.0.body', '<script>alert(1)</script>');
        $this->post($url.'/messages', ['body' => str_repeat('x', 1001)])->assertSessionHasErrors('body');
        $this->post($url.'/messages', ['body' => ' '])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('synthetic_chat_messages', 1);
        $this->app->instance('env', 'local');
        try {
            $this->get($url)->assertForbidden();
            $this->withSession(['_token' => Str::random(40)])->post($url.'/messages', ['body' => 'synthetic'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_revoked_match_and_unverified_user_cannot_access(): void
    {
        $user = $this->member();
        [, $match] = $this->matchFor($user);
        DB::table('synthetic_chat_payment_fixtures')->insert(['match_id' => $match, 'test_viewer_confirmed' => true, 'test_example_confirmed' => true]);
        DB::table('synthetic_match_requests')->where('user_id', $user->id)->update(['status' => 'cancelled']);
        $this->get('/member/test-conversations/'.$match.'/messages')->assertForbidden();
        $this->actingAs($this->member(['email_verified_at' => null]))->get('/member/test-conversations/'.$match)->assertRedirect(route('verification.notice'));
    }
}
