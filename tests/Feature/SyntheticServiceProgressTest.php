<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticServiceProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_and_change_requests_are_fictional_audited_and_idempotent(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin)->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a'])->assertRedirect();
        $pair = ['client' => 'client_a', 'candidate' => 'candidate_a'];
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/proposals', $pair)->assertRedirect();
        $this->get('/admin/test-assisted/progress')->assertOk()->assertSee('Pending: 1')->assertSee('Simulated acceptance: 0');
        $this->post('/admin/test-assisted/decision', $pair + ['decision' => 'accepted'])->assertRedirect();
        $this->get('/admin/test-assisted/progress')->assertSee('Simulated acceptance: 1');
        $this->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertRedirect();
        $this->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertRedirect();
        $this->assertDatabaseCount('synthetic_agent_change_requests', 1);
        $this->assertDatabaseCount('synthetic_agent_change_events', 1);
        $this->get('/admin/test-assisted/progress')->assertSee('Test change request for');
        $this->post('/admin/test-assisted/change-clear', ['client' => 'client_a'])->assertRedirect();
        $this->assertDatabaseCount('synthetic_agent_change_requests', 0);
        $this->assertDatabaseCount('synthetic_agent_change_events', 2);
        $this->assertDatabaseHas('synthetic_assisted_assignments', ['client_fixture' => 'client_a', 'agent_fixture' => 'agent_a']);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_role_csrf_validation_and_audit_failure(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->actingAs($member)->get('/admin/test-assisted/progress')->assertForbidden();
        $this->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-assisted/change-request', ['client' => 'real'])->assertSessionHasErrors('client');
        $this->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertForbidden();
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_change_event BEFORE INSERT ON synthetic_agent_change_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-assisted/change-request', ['client' => 'client_a'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_agent_change_requests', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_change_event');
        }
    }
}
