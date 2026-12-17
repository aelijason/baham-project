<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticWithdrawalPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservations_prevent_overspending_and_commission_reversal(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50]);
        $commission = DB::table('synthetic_commissions')->value('id');
        $data = ['agent' => 'agent_a', 'amount' => 30, 'key' => (string) Str::uuid()];
        $this->post('/admin/test-withdrawals', $data)->assertSessionHasErrors('amount');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1'])->assertRedirect();
        $this->post('/admin/test-withdrawals', $data)->assertRedirect();
        $this->post('/admin/test-withdrawals', $data)->assertRedirect();
        $this->post('/admin/test-withdrawals', array_merge($data, ['amount' => 31]))->assertSessionHasErrors('key');
        $this->post('/admin/test-withdrawals', ['agent' => 'agent_a', 'amount' => 21, 'key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'reversed'])->assertSessionHasErrors('state');
        $id = DB::table('synthetic_withdrawals')->value('id');
        $this->get('/admin/test-withdrawals')->assertOk()->assertSee('20 test units');
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertRedirect();
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertRedirect();
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'cancelled'])->assertForbidden();
        $this->assertDatabaseCount('synthetic_withdrawals', 1);
        $this->assertDatabaseCount('synthetic_withdrawal_events', 2);
        $this->assertStringStartsWith('TEST-', DB::table('synthetic_withdrawals')->value('test_marker'));
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_cancellation_authorization_and_audit_rollback(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($member)->get('/admin/test-withdrawals')->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50]);
        $commission = DB::table('synthetic_commissions')->value('id');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1']);
        $data = ['agent' => 'agent_a', 'amount' => 50, 'key' => (string) Str::uuid()];
        DB::unprepared("CREATE TRIGGER reject_withdrawal_event BEFORE INSERT ON synthetic_withdrawal_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-withdrawals', $data)->assertStatus(500);
            $this->assertDatabaseCount('synthetic_withdrawals', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_withdrawal_event');
        }
        $this->post('/admin/test-withdrawals', $data)->assertRedirect();
        $id = DB::table('synthetic_withdrawals')->value('id');
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'cancelled'])->assertRedirect();
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'reversed'])->assertRedirect();
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-withdrawals')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_failed_approval_audit_rolls_back_and_retry_has_only_one_marker(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50]);
        $commission = DB::table('synthetic_commissions')->value('id');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1']);
        $this->post('/admin/test-withdrawals', ['agent' => 'agent_a', 'amount' => 50, 'key' => (string) Str::uuid()]);
        $id = DB::table('synthetic_withdrawals')->value('id');
        DB::unprepared("CREATE TRIGGER reject_approval_event BEFORE INSERT ON synthetic_withdrawal_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertStatus(500);
            $this->assertDatabaseHas('synthetic_withdrawals', ['id' => $id, 'state' => 'pending', 'test_marker' => null]);
            $this->assertDatabaseCount('synthetic_withdrawal_events', 1);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_approval_event');
        }
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertRedirect();
        $marker = DB::table('synthetic_withdrawals')->where('id', $id)->value('test_marker');
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertRedirect();
        $this->assertSame($marker, DB::table('synthetic_withdrawals')->where('id', $id)->value('test_marker'));
        $this->assertDatabaseCount('synthetic_withdrawal_events', 2);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_agent_balances_are_separate_and_write_requires_csrf(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_b', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50]);
        $this->post('/admin/test-commissions/'.DB::table('synthetic_commissions')->value('id'), ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1']);
        $this->post('/admin/test-withdrawals', ['agent' => 'agent_b', 'amount' => 1, 'key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-withdrawals', ['agent' => 'agent_a', 'amount' => 1, 'key' => (string) Str::uuid()])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_withdrawals', 0);
    }

    public function test_simulated_payout_requires_approval_and_never_frees_the_balance(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50]);
        $commission = DB::table('synthetic_commissions')->value('id');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1']);
        $this->post('/admin/test-withdrawals', ['agent' => 'agent_a', 'amount' => 50, 'key' => (string) Str::uuid()]);
        $id = DB::table('synthetic_withdrawals')->value('id');
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'paid'])->assertForbidden();
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'approved'])->assertRedirect();
        $marker = DB::table('synthetic_withdrawals')->value('test_marker');
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'paid'])->assertRedirect();
        $this->post('/admin/test-withdrawals/'.$id, ['state' => 'paid'])->assertRedirect();
        $this->assertDatabaseHas('synthetic_withdrawals', ['id' => $id, 'state' => 'paid', 'test_marker' => $marker]);
        $this->assertDatabaseCount('synthetic_withdrawal_events', 3);
        $this->post('/admin/test-withdrawals', ['agent' => 'agent_a', 'amount' => 1, 'key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->post('/admin/test-commissions/'.$commission, ['state' => 'reversed'])->assertSessionHasErrors('state');
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }
}
