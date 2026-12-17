<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticAdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_synthetic_accounts_and_reports_are_visible_and_views_are_audited(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $other = User::factory()->create(['email' => 'private@real.invalid']);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $report = DB::table('synthetic_fixture_reports')->insertGetId(['user_id' => $member->id, 'fixture_id' => $fixture, 'reason' => 'test_safety', 'created_at' => now()]);
        $privateReport = DB::table('synthetic_fixture_reports')->insertGetId(['user_id' => $other->id, 'fixture_id' => $fixture, 'reason' => 'test_other', 'created_at' => now()]);
        $this->actingAs($member)->post('/admin/test-overview/reports/'.$report.'/review')->assertForbidden();
        $this->actingAs($admin)->get('/admin/test-overview/accounts')->assertOk()->assertSee('Test account #'.$member->id)->assertDontSee('Test account #'.$other->id)->assertDontSee($member->email);
        $this->get('/admin/test-overview/reports')->assertOk()->assertSee('Test safety concern')->assertDontSee('Other test concern')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/admin/test-overview/reports/'.$privateReport.'/review')->assertNotFound();
        $this->post('/admin/test-overview/reports/'.$report.'/review')->assertRedirect();
        $this->post('/admin/test-overview/reports/'.$report.'/review')->assertRedirect();
        $this->assertDatabaseCount('synthetic_report_reviews', 1);
        $this->assertDatabaseHas('synthetic_report_reviews', ['report_id' => $report, 'actor_id' => $admin->id]);
        $this->assertDatabaseCount('synthetic_admin_overview_events', 2);
        $this->assertDatabaseHas('synthetic_admin_overview_events', ['actor_id' => $admin->id, 'section' => 'reports']);
    }

    public function test_unauthorized_access_and_failed_audit_are_denied(): void
    {
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        $this->actingAs($member)->get('/admin/test-overview/reports')->assertForbidden();
        $this->actingAs($admin)->get('/admin/test-overview/unknown')->assertNotFound();
        DB::unprepared("CREATE TRIGGER reject_overview_event BEFORE INSERT ON synthetic_admin_overview_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->get('/admin/test-overview/accounts')->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_overview_event');
        }
        $this->app->instance('env', 'production');
        try {
            $this->get('/admin/test-overview/accounts')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
