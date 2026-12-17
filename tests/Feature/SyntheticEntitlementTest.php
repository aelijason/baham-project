<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticEntitlementPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    public function test_tier_expiration_and_visibility_fail_closed(): void
    {
        $user = $this->member();
        $policy = app(SyntheticEntitlementPolicy::class);
        $this->assertFalse($policy->allows($user, 'visitor_identity', false, true));
        $id = DB::table('synthetic_subscriptions')->insertGetId(['user_id' => $user->id, 'package' => 'basic', 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
        $this->assertTrue($policy->allows($user, 'visitor_identity', false, true));
        $this->assertFalse($policy->allows($user, 'incoming_like', false, true));
        $this->assertFalse($policy->allows($user, 'visitor_identity', true, true));
        $this->assertFalse($policy->allows($user, 'visitor_identity', false, false));
        $this->assertFalse($policy->allows($user, 'private_photo', false, true));
        DB::table('synthetic_subscriptions')->where('id', $id)->update(['package' => 'standard']);
        $this->assertTrue($policy->allows($user, 'incoming_like', false, true));
        DB::table('synthetic_subscriptions')->where('id', $id)->update(['expires_at' => now()]);
        $this->assertFalse($policy->allows($user, 'visitor_identity', false, true));
        DB::table('synthetic_subscriptions')->where('id', $id)->update(['starts_at' => now()->addDay(), 'expires_at' => now()->addDays(2)]);
        $this->assertFalse($policy->allows($user, 'incoming_like', false, true));
    }

    public function test_entitlements_are_scoped_to_synthetic_member_and_testing_environment(): void
    {
        $user = $this->member();
        DB::table('synthetic_subscriptions')->insert(['user_id' => $user->id, 'package' => 'premium', 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
        $policy = app(SyntheticEntitlementPolicy::class);
        foreach ([$this->member(), $this->member(['role' => Role::Agent]), $this->member(['email' => 'real@gmail.com']), $this->member(['email_verified_at' => null])] as $other) {
            $this->assertFalse($policy->allows($other, 'visitor_identity', false, true));
        }
        $this->assertTrue($policy->allows($user, 'incoming_like', false, true));
        $this->app->instance('env', 'local');
        try {
            $this->assertFalse($policy->allows($user, 'incoming_like', false, true));
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
