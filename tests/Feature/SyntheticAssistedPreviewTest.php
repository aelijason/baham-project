<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticAssistedPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $values = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $values));
    }

    public function test_only_approved_example_agents_can_be_assigned_and_changes_are_audited(): void
    {
        $admin = $this->user(['role' => Role::Admin]);
        $this->actingAs($admin)->get('/admin/test-assisted')->assertOk()->assertSee('fictional');
        $assignment = ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a'];
        $this->post('/admin/test-assisted/assignment', $assignment)->assertSessionHasErrors('agent');
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/assignment', $assignment)->assertRedirect();
        $this->assertDatabaseHas('synthetic_assisted_assignments', ['client_fixture' => 'client_a', 'agent_fixture' => 'agent_a', 'package_fixture' => 'package_a']);
        $this->assertDatabaseHas('synthetic_assisted_events', ['actor_id' => $admin->id, 'action' => 'assigned']);
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '0'])->assertRedirect();
        $this->post('/admin/test-assisted/assignment', $assignment)->assertSessionHasErrors('agent');
        $this->get('/admin/test-assisted')->assertSee('no longer approved');
        $this->assertDatabaseCount('synthetic_assisted_events', 3);
        $this->assertDatabaseCount('synthetic_payment_orders', 0);
    }

    public function test_roles_validation_csrf_and_audit_rollback_are_enforced(): void
    {
        $member = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $this->actingAs($member)->get('/admin/test-assisted')->assertForbidden();
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-assisted/assignment', ['agent' => 'real', 'client' => 'client_a', 'package' => 'package_a'])->assertSessionHasErrors('agent');
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_assisted_event BEFORE INSERT ON synthetic_assisted_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_assisted_agents', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_assisted_event');
        }
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-assisted')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
