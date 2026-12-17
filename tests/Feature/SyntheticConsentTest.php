<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_allow_and_withdraw_each_choice_without_changing_example_consent(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $user->id)->value('id');
        $url = '/member/test-consent/'.$match;
        $this->get('/member/discovery-preview/'.$fixture)->assertSee('Test sharing choices');
        $this->get($url)->assertOk()->assertSee('No real contact details or photos are shared');
        $this->post($url, ['kind' => 'contact', 'allowed' => '1', 'example_contact' => true])->assertRedirect();
        $this->post($url, ['kind' => 'contact', 'allowed' => '1'])->assertRedirect();
        $this->post($url, ['kind' => 'photo', 'allowed' => '1'])->assertRedirect();
        $this->assertDatabaseHas('synthetic_disclosure_consents', ['match_id' => $match, 'viewer_contact' => true, 'viewer_photo' => true, 'example_contact' => false]);
        $this->assertDatabaseCount('synthetic_consent_events', 2);
        $this->post('/member/discovery-preview/'.$fixture.'/block')->assertRedirect();
        $this->get('/member/test-consents')->assertOk()->assertSee('Test sharing choices')->assertSee('/member/test-consent/'.$match);
        $this->post($url, ['kind' => 'contact', 'allowed' => '0'])->assertRedirect();
        $this->post($url, ['kind' => 'contact', 'allowed' => '1'])->assertForbidden();
        $this->assertDatabaseHas('synthetic_disclosure_consents', ['match_id' => $match, 'viewer_contact' => false, 'viewer_photo' => true]);
        $this->assertDatabaseCount('synthetic_consent_events', 3);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->post($url, ['kind' => 'photo', 'allowed' => '0'])->assertForbidden();
        $this->actingAs(User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Agent]))->get($url)->assertForbidden();
    }

    public function test_validation_csrf_and_audit_failure_cannot_change_consent(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request');
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted']);
        $match = DB::table('synthetic_matches')->where('user_id', $user->id)->value('id');
        $url = '/member/test-consent/'.$match;
        $this->post($url, ['kind' => 'example_contact', 'allowed' => '1'])->assertSessionHasErrors('kind');
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post($url, ['kind' => 'contact', 'allowed' => '1'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_consent_event BEFORE INSERT ON synthetic_consent_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post($url, ['kind' => 'contact', 'allowed' => '1'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_disclosure_consents', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_consent_event');
        }
    }
}
