<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticPaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $values = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $values));
    }

    public function test_admin_controls_methods_visible_to_members_without_enabling_payment(): void
    {
        $admin = $this->user(['role' => Role::Admin]);
        $member = $this->user();
        $this->actingAs($member)->get('/member/test-payment-methods')->assertOk()->assertSee('No test payment methods');
        $this->actingAs($admin)->get('/admin/test-payment-methods')->assertOk()->assertSee('Easypaisa')->assertSee('JazzCash')->assertSee('NayaPay')->assertSee('Bank transfer');
        $this->post('/admin/test-payment-methods', ['method' => 'easypaisa', 'enabled' => '1'])->assertRedirect();
        $this->post('/admin/test-payment-methods', ['method' => 'bank_transfer', 'enabled' => 1])->assertRedirect();
        $this->actingAs($member)->get('/member/test-payment-methods')->assertSee('Easypaisa')->assertSee('Bank transfer')->assertDontSee('JazzCash')->assertDontSee('NayaPay')->assertSee('Do not send money');
        $this->actingAs($admin)->post('/admin/test-payment-methods', ['method' => 'easypaisa', 'enabled' => '0'])->assertRedirect();
        $this->actingAs($member)->get('/member/test-payment-methods')->assertDontSee('Easypaisa')->assertSee('Bank transfer');
        $this->assertDatabaseCount('synthetic_payment_method_events', 3);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_access_validation_and_production_guard(): void
    {
        $member = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $this->actingAs($member)->get('/admin/test-payment-methods')->assertForbidden();
        $this->post('/admin/test-payment-methods', ['method' => 'jazzcash', 'enabled' => '1'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-payment-methods', ['method' => 'other', 'enabled' => '1'])->assertSessionHasErrors('method');
        $this->post('/admin/test-payment-methods', ['method' => 'jazzcash', 'enabled' => 'yes'])->assertSessionHasErrors('enabled');
        $this->assertDatabaseCount('synthetic_payment_method_events', 0);
        $this->actingAs($this->user(['role' => Role::Admin, 'email' => 'person@gmail.com']))->get('/admin/test-payment-methods')->assertForbidden();
        $this->app->instance('env', 'production');
        try {
            $this->actingAs($admin)->get('/admin/test-payment-methods')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_csrf_and_failed_audit_prevent_changes(): void
    {
        $admin = $this->user(['role' => Role::Admin]);
        $this->actingAs($admin);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-payment-methods', ['method' => 'jazzcash', 'enabled' => '1'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_method_audit BEFORE INSERT ON synthetic_payment_method_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-payment-methods', ['method' => 'jazzcash', 'enabled' => '1'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_payment_methods', 0);
            $this->assertDatabaseCount('synthetic_payment_method_events', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_method_audit');
        }
    }
}
