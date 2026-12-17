<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticRegionalOrderFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticRegionalPriceTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $values = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $values));
    }

    public function test_discount_configuration_schedules_and_snapshots_are_safe(): void
    {
        $admin = $this->member(['role' => Role::Admin]);
        $member = $this->member();
        $this->actingAs($admin)->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1000])->assertRedirect();
        $this->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 20, 'enabled' => '1'])->assertRedirect();
        $this->actingAs($member)->get('/member/test-regional-prices')->assertSee('800 XTS');
        $orders = app(SyntheticRegionalOrderFixtures::class);
        $id = $orders->create($member, 'example_a', 'XTS', (string) Str::uuid());
        $this->assertDatabaseHas('synthetic_regional_order_snapshots', ['id' => $id, 'amount_minor' => 800]);
        $this->actingAs($admin)->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'fixed', 'value' => 300, 'enabled' => '1'])->assertRedirect();
        $this->actingAs($member)->get('/member/test-regional-prices')->assertSee('700 XTS');
        $this->assertDatabaseHas('synthetic_regional_order_snapshots', ['id' => $id, 'amount_minor' => 800]);
        $this->actingAs($admin)->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'ZZZ', 'amount' => 1000])->assertRedirect();
        $this->get('/admin/test-regional-prices')->assertSee('fixed test discount is not applied');
        $this->actingAs($member)->get('/member/test-regional-prices')->assertDontSee('700 ZZZ');
        $this->actingAs($admin)->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 10, 'enabled' => '1', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertRedirect();
        $this->actingAs($member)->get('/member/test-regional-prices')->assertDontSee('900 ZZZ');
        $this->travel(1)->days();
        $this->get('/member/test-regional-prices')->assertSee('900 ZZZ');
        $this->travel(1)->days();
        $this->get('/member/test-regional-prices')->assertDontSee('900 ZZZ');
        $this->assertDatabaseCount('synthetic_regional_discount_events', 3);
    }

    public function test_discount_validation_role_and_audit_failure(): void
    {
        $admin = $this->member(['role' => Role::Admin]);
        $member = $this->member();
        $this->actingAs($admin)->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1000])->assertRedirect();
        $this->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 101, 'enabled' => '1'])->assertSessionHasErrors('value');
        $this->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'fixed', 'value' => 1001, 'enabled' => '1'])->assertSessionHasErrors('value');
        $this->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 20, 'enabled' => '1', 'starts_at' => '2026-12-04T00:00'])->assertSessionHasErrors('ends_at');
        $this->actingAs($member)->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 20, 'enabled' => '1'])->assertForbidden();
        $this->actingAs($admin);
        DB::unprepared("CREATE TRIGGER reject_discount_event BEFORE INSERT ON synthetic_regional_discount_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-regional-discounts', ['region' => 'example_a', 'kind' => 'percent', 'value' => 20, 'enabled' => '1'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_regional_discounts', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_discount_event');
        }
    }

    public function test_admin_can_edit_only_fictional_prices_and_members_can_see_them(): void
    {
        $admin = $this->member(['role' => Role::Admin]);
        $member = $this->member();
        $this->actingAs($member)->get('/member/test-regional-prices')->assertOk()->assertSee('No test price set.');
        $this->actingAs($admin)->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1250])->assertRedirect();
        $this->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'ZZZ', 'amount' => 2500])->assertRedirect();
        $this->assertDatabaseCount('synthetic_regional_prices', 1);
        $this->assertDatabaseCount('synthetic_regional_price_events', 2);
        $this->assertDatabaseHas('synthetic_regional_price_events', ['actor_id' => $admin->id, 'amount_minor' => 2500]);
        $this->actingAs($member)->get('/member/test-regional-prices')->assertSee('2500 ZZZ')->assertDontSee('1250 XTS')->assertSee('not available for purchase');
        $this->assertDatabaseCount('synthetic_payment_orders', 0);
    }

    public function test_role_validation_csrf_and_failed_audit_protect_configuration(): void
    {
        $member = $this->member();
        $admin = $this->member(['role' => Role::Admin]);
        $this->actingAs($member)->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1])->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-regional-prices', ['region' => 'PK', 'currency' => 'PKR', 'amount' => '1.5'])->assertSessionHasErrors(['region', 'currency', 'amount']);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_price_event BEFORE INSERT ON synthetic_regional_price_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-regional-prices', ['region' => 'example_a', 'currency' => 'XTS', 'amount' => 1])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_regional_prices', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_price_event');
        }
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-regional-prices')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
