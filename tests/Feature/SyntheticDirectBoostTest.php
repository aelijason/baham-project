<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticDirectBoostTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_scoped_paginated_and_tracks_expiry(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($user)->get('/member/test-direct-boost-history')->assertOk()->assertSee('No test boost simulations yet.')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/member/test-direct-boost', ['key' => (string) Str::uuid()])->assertRedirect();
        $id = DB::table('synthetic_direct_boost_previews')->where('user_id', $user->id)->value('id');
        $this->get('/member/test-direct-boost-history')->assertSee('Test simulation #'.$id)->assertSee('Test period active')->assertSee('UTC');
        $this->actingAs($other)->get('/member/test-direct-boost-history')->assertDontSee('Test simulation #'.$id)->assertSee('No test boost simulations yet.');
        $this->travel(7)->days();
        $this->actingAs($user)->get('/member/test-direct-boost-history')->assertSee('Expired')->assertDontSee('Test period active');
        for ($i = 0; $i < 11; $i++) {
            DB::table('synthetic_direct_boost_previews')->insert(['user_id' => $user->id, 'fixture_key' => (string) Str::uuid(), 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
        }
        $this->get('/member/test-direct-boost-history')->assertDontSee('>Test simulation #'.$id.'<', false);
        $this->get('/member/test-direct-boost-history?page=2')->assertSee('>Test simulation #'.$id.'<', false);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_direct_boost_is_a_seven_day_simulation_and_not_a_payment_or_credit(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $key = (string) Str::uuid();
        $this->actingAs($user)->get('/member/test-direct-boost')->assertOk()->assertSee('PKR 500 for seven days')->assertSee('No payment is taken');
        $this->post('/member/test-direct-boost', ['key' => $key])->assertRedirect();
        $this->post('/member/test-direct-boost', ['key' => strtoupper($key)])->assertRedirect();
        $this->assertDatabaseCount('synthetic_direct_boost_previews', 1);
        $this->assertDatabaseCount('synthetic_credit_entries', 0);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
        $this->get('/member/test-direct-boost')->assertSee('Test simulation ends');
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($other)->get('/member/test-direct-boost')->assertDontSee('Test simulation ends');
        $this->travel(7)->days();
        $this->actingAs($user)->get('/member/test-direct-boost')->assertDontSee('Test simulation ends');
    }

    public function test_access_validation_csrf_and_production_are_restricted(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($user)->post('/member/test-direct-boost', ['key' => 'bad'])->assertSessionHasErrors('key');
        $this->actingAs(User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Agent]))->get('/member/test-direct-boost')->assertForbidden();
        $this->get('/member/test-direct-boost-history')->assertForbidden();
        $this->actingAs(User::factory()->create(['email' => 'real@gmail.com']))->get('/member/test-direct-boost')->assertForbidden();
        $this->actingAs($user);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/member/test-direct-boost', ['key' => (string) Str::uuid()])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_direct_boost_previews', 0);
        $this->app->instance('env', 'production');
        try {
            $this->get('/member/test-direct-boost')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
