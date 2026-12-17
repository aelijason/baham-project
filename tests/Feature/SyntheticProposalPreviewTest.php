<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticProposalPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposal_requires_approval_assignment_and_fictional_consent(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($admin);
        $pair = ['client' => 'client_a', 'candidate' => 'candidate_a'];
        $this->get('/admin/test-assisted/proposals')->assertOk()->assertSee('No approved fictional assignments yet');
        $this->post('/admin/test-assisted/proposals', $pair)->assertForbidden();
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a'])->assertRedirect();
        $this->post('/admin/test-assisted/proposals', $pair)->assertForbidden();
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/proposals', $pair)->assertRedirect();
        $this->post('/admin/test-assisted/proposals', $pair)->assertRedirect();
        $this->assertDatabaseCount('synthetic_assisted_proposals', 1);
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '0'])->assertRedirect();
        $this->post('/admin/test-assisted/decision', $pair + ['decision' => 'accepted'])->assertForbidden();
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertRedirect();
        $this->post('/admin/test-assisted/decision', $pair + ['decision' => 'accepted'])->assertRedirect();
        $this->post('/admin/test-assisted/decision', $pair + ['decision' => 'declined'])->assertForbidden();
        $this->assertDatabaseHas('synthetic_assisted_proposals', ['client_fixture' => 'client_a', 'candidate_fixture' => 'candidate_a', 'status' => 'accepted']);
        $this->assertDatabaseHas('synthetic_assisted_proposal_events', ['actor_id' => $admin->id, 'action' => 'accepted']);
        $this->assertDatabaseCount('synthetic_matches', 0);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_authorization_revoked_agent_validation_csrf_and_audit_rollback(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $pair = ['client' => 'client_a', 'candidate' => 'candidate_a'];
        $this->actingAs($member)->get('/admin/test-assisted/proposals')->assertForbidden();
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '1']);
        $this->post('/admin/test-assisted/assignment', ['agent' => 'agent_a', 'client' => 'client_a', 'package' => 'package_a']);
        $this->post('/admin/test-assisted/consent', ['client' => 'client_a', 'candidate' => 'real', 'allowed' => '1'])->assertSessionHasErrors('candidate');
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => Str::random(40)])->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        DB::unprepared("CREATE TRIGGER reject_proposal_event BEFORE INSERT ON synthetic_assisted_proposal_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertStatus(500);
            $this->assertDatabaseCount('synthetic_assisted_candidate_consents', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_proposal_event');
        }
        $this->post('/admin/test-assisted/approval', ['agent' => 'agent_a', 'approved' => '0'])->assertRedirect();
        $this->post('/admin/test-assisted/consent', $pair + ['allowed' => '1'])->assertForbidden();
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-assisted/proposals')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
