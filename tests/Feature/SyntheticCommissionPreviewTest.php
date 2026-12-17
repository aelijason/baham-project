<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticCommissionPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_clear_reversal_and_duplicate_handling_are_simulated(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin)->get('/admin/test-commissions')->assertOk()->assertSee('No approved fictional assignment yet.');
        $data = ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50];
        $this->post('/admin/test-commissions', $data)->assertForbidden();
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-commissions', $data)->assertRedirect();
        $this->post('/admin/test-commissions', $data)->assertRedirect();
        $this->post('/admin/test-commissions', array_merge($data, ['amount' => 51]))->assertSessionHasErrors('milestone');
        $id = DB::table('synthetic_commissions')->value('id');
        $this->post('/admin/test-commissions/'.$id, ['state' => 'cleared'])->assertSessionHasErrors(['test_payment', 'test_work']);
        $this->post('/admin/test-commissions/'.$id, ['state' => 'cleared', 'test_payment' => '1'])->assertSessionHasErrors('test_work');
        $this->assertDatabaseHas('synthetic_commissions', ['id' => $id, 'state' => 'pending']);
        $this->post('/admin/test-commissions/'.$id, ['state' => 'cleared', 'test_payment' => '1', 'test_work' => '1'])->assertRedirect();
        $this->post('/admin/test-commissions/'.$id, ['state' => 'cleared'])->assertRedirect();
        $this->post('/admin/test-commissions/'.$id, ['state' => 'reversed'])->assertRedirect();
        $this->post('/admin/test-commissions/'.$id, ['state' => 'cleared'])->assertForbidden();
        $this->assertDatabaseCount('synthetic_commissions', 1);
        $this->assertDatabaseCount('synthetic_commission_events', 3);
        $this->assertDatabaseHas('synthetic_commissions', ['id' => $id, 'state' => 'reversed', 'amount' => 50]);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_access_validation_csrf_and_audit_rollback(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($member)->get('/admin/test-commissions')->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => '-1'])->assertSessionHasErrors('amount');
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_commission_event BEFORE INSERT ON synthetic_commission_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-commissions', ['client' => 'client_a', 'milestone' => 'milestone_a', 'amount' => 50])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_commissions', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_commission_event');
        }
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-commissions')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
