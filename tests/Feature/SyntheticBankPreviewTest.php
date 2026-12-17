<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticBankPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_fictional_reference_and_review_do_not_confirm_payment(): void
    {
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($member)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $member->id)->value('id');
        $url = '/member/test-bank/'.$match;
        $this->get($url)->assertOk()->assertSee('No transfer takes place')->assertSee('PKR 1,800 per member')->assertSee('no fixed deadline')->assertSee('no refund')->assertSee('still under review');
        $this->post($url.'/simulate', ['person' => 'viewer', 'value' => '1'])->assertForbidden();
        $this->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();
        $this->get($url)->assertSee('Simulated messaging is locked');
        $this->post($url.'/simulate', ['person' => 'viewer', 'value' => '1', 'example_simulated' => 1])->assertRedirect();
        $this->get($url)->assertSee('Simulated messaging is locked');
        $this->post($url.'/simulate', ['person' => 'example', 'value' => '1'])->assertRedirect();
        $this->get($url)->assertSee('Both simulated payments are present')->assertSee('Messaging remains unavailable');
        $this->get('/member/test-conversations/'.$match)->assertForbidden();
        $this->post($url.'/simulate', ['person' => 'viewer', 'value' => '0'])->assertRedirect();
        $this->get($url)->assertSee('Simulated messaging is locked');
        $this->post($url.'/simulate', ['person' => 'invalid', 'value' => '1'])->assertSessionHasErrors('person');
        $reference = DB::table('synthetic_bank_transfer_references')->value('reference');
        $this->get($url)->assertSee($reference);
        $this->assertDatabaseCount('synthetic_payment_orders', 1);
        $this->actingAs($admin)->get('/admin/test-bank')->assertOk()->assertSee($reference);
        $this->post('/admin/test-bank', ['reference' => $reference, 'amount' => 1233, 'currency' => 'TST'])->assertRedirect();
        $this->get('/admin/test-bank')->assertSee('do not match');
        $this->post('/admin/test-bank', ['reference' => $reference, 'amount' => 1234, 'currency' => 'TST'])->assertRedirect();
        $this->get('/admin/test-bank')->assertSee('No payment was confirmed');
        $this->assertDatabaseCount('synthetic_bank_transfer_reviews', 2);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
        $this->assertDatabaseCount('synthetic_chat_payment_fixtures', 0);
        $this->assertDatabaseHas('synthetic_payment_orders', ['fixture_state' => 'fixture_only']);
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->post($url.'/simulate', ['person' => 'viewer', 'value' => '1'])->assertForbidden();
        $this->post('/admin/test-bank', ['reference' => $reference, 'amount' => 1234, 'currency' => 'TST'])->assertForbidden();
        $this->actingAs($member)->post('/member/discovery-preview/'.$fixture.'/block')->assertRedirect();
        $this->get($url)->assertForbidden();
    }

    public function test_preview_review_requires_admin_and_validation_and_csrf(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin)->post('/admin/test-bank', ['reference' => 'bad', 'amount' => 1234, 'currency' => 'PKR'])->assertSessionHasErrors(['reference', 'currency']);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-bank', ['reference' => (string) Str::uuid(), 'amount' => 1234, 'currency' => 'TST'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_bank_transfer_reviews', 0);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-bank')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
