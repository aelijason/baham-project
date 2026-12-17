<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticFinanceOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_records_are_filtered_and_access_audited(): void
    {
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $outsider = User::factory()->create(['email' => 'someone@real.invalid']);
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($member)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $member->id)->value('id');
        foreach ([$member->id => 1234, $outsider->id => 9999] as $userId => $amount) {
            $order = DB::table('synthetic_payment_orders')->insertGetId(['user_id' => $userId, 'match_id' => $match, 'amount_minor' => $amount, 'currency' => 'TST', 'idempotency_key' => (string) Str::uuid(), 'fixture_state' => 'fixture_only', 'created_at' => now(), 'updated_at' => now()]);
            $payment = DB::table('synthetic_payment_records')->insertGetId(['order_id' => $order, 'amount_minor' => $amount, 'currency' => 'TST', 'fixture_state' => 'fixture_only', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_refund_records')->insert(['payment_id' => $payment, 'amount_minor' => $amount, 'currency' => 'TST', 'fixture_state' => 'fixture_only', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->get('/admin/test-finance')->assertForbidden();
        $this->get('/admin/test-report')->assertForbidden();
        $this->get('/admin/test-report/export')->assertForbidden();
        $this->actingAs($admin)->get('/admin/test-finance')->assertOk()->assertSee('1234 TST')->assertDontSee('9999 TST')->assertDontSee($member->email)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('synthetic_admin_overview_events', ['actor_id' => $admin->id, 'section' => 'finance']);
        $this->get('/admin/test-report')->assertOk()->assertSee('1234')->assertDontSee('9999')->assertDontSee($member->email);
        $export = $this->get('/admin/test-report/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $export->streamedContent();
        $this->assertStringContainsString('orders,TST,1,1234', $csv);
        $this->assertStringContainsString('payments,TST,1,1234', $csv);
        $this->assertStringContainsString('refunds,TST,1,1234', $csv);
        $this->assertStringNotContainsString('9999', $csv);
        $this->assertStringNotContainsString($member->email, $csv);
        $this->assertDatabaseHas('synthetic_admin_overview_events', ['actor_id' => $admin->id, 'section' => 'export']);
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-finance')->assertStatus(503);
            $this->get('/admin/test-report/export')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_audit_failure_prevents_viewing_the_overview(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        DB::unprepared("CREATE TRIGGER reject_finance_event BEFORE INSERT ON synthetic_admin_overview_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->actingAs($admin)->get('/admin/test-finance')->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_finance_event');
        }
    }
}
