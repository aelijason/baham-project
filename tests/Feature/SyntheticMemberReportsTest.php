<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticMemberReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function ready(string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']]])->save();
        (new MemberProfilePhoto)->forceFill(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'storage_key' => 'synthetic.enc', 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        app(ProfileSearchIndex::class)->refresh($user);

        return $user;
    }

    public function test_report_is_authorized_encrypted_deduplicated_and_admin_reviewed(): void
    {
        $reporter = $this->ready('reporter@example.com');
        $target = $this->ready('target@example.com');
        $admin = User::factory()->create(['email' => 'admin@example.com', 'role' => Role::Admin]);
        $profileId = app(SyntheticProfileSearch::class)->publicId($target);
        $url = route('discovery.search.report', $profileId);
        $this->actingAs($reporter)->post($url, ['reason' => 'invalid'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'fraud', 'description' => 'Private report text'])->assertRedirect();
        $report = DB::table('synthetic_member_reports')->first();
        $this->assertStringNotContainsString('Private report text', $report->description);
        $this->post($url, ['reason' => 'fraud'])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('synthetic_member_reports', 1);
        $this->actingAs($target)->get(route('discovery.admin-reports.show', $report->id))->assertForbidden();
        $this->actingAs(User::factory()->create(['email' => 'unverified-admin@example.com', 'role' => Role::Admin, 'email_verified_at' => null]))->get(route('discovery.admin-reports.show', $report->id))->assertRedirect();
        $this->actingAs($admin)->get(route('discovery.admin-reports.show', $report->id))->assertOk()->assertSee('Private report text');
        $this->assertDatabaseHas('synthetic_member_report_events', ['report_id' => $report->id, 'actor_id' => $admin->id, 'action' => 'viewed']);
        $this->post(route('discovery.admin-reports.update', $report->id), ['action' => 'resolved', 'note' => 'Decision'])->assertSessionHasErrors('action');
        $this->post(route('discovery.admin-reports.update', $report->id), ['action' => 'under_review'])->assertRedirect();
        $this->post(route('discovery.admin-reports.update', $report->id), ['action' => 'resolved', 'note' => 'Private decision'])->assertRedirect();
        $this->assertDatabaseHas('synthetic_member_reports', ['id' => $report->id, 'status' => 'resolved']);
        $this->assertStringNotContainsString('Private decision', DB::table('synthetic_member_report_events')->where('action', 'resolved')->value('note'));
        $this->assertNull($target->fresh()->suspended_at);
        $this->actingAs($target)->get(route('discovery.search.profile', app(SyntheticProfileSearch::class)->publicId($reporter)))->assertDontSee('Private report text');
    }

    public function test_blocked_and_non_synthetic_actors_cannot_report_and_routes_keep_security_middleware(): void
    {
        $reporter = $this->ready('reporter@example.test');
        $target = $this->ready('target@example.test');
        $id = app(SyntheticProfileSearch::class)->publicId($target);
        DB::table('member_blocks')->insert(['blocker_id' => $target->id, 'blocked_id' => $reporter->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($reporter)->post(route('discovery.search.report', $id), ['reason' => 'other'])->assertNotFound();
        $this->actingAs(User::factory()->create(['email' => 'minor@example.com', 'birth_date' => '2015-01-01', 'adult_declared_at' => now()]))->post(route('discovery.search.report', $id), ['reason' => 'other'])->assertForbidden();
        $this->assertDatabaseCount('synthetic_member_reports', 0);
        foreach (['discovery.search.report' => 'throttle:10,1', 'discovery.admin-reports.update' => 'throttle:20,1'] as $name => $throttle) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            foreach (['web', 'identity.account', 'verified', $throttle] as $required) {
                $this->assertContains($required, $middleware);
            }
        }
    }

    public function test_authorized_admin_can_review_reports_involving_normal_accounts(): void
    {
        $reporter = $this->ready('reporter@example.test');
        $real = User::factory()->create(['email' => 'real@example.com']);
        $admin = User::factory()->create(['email' => 'admin@example.test', 'role' => Role::Admin]);
        $id = DB::table('synthetic_member_reports')->insertGetId(['reporter_id' => $reporter->id, 'target_id' => $real->id, 'reason' => 'other', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->get(route('discovery.admin-reports.show', $id))->assertOk();
        $this->post(route('discovery.admin-reports.update', $id), ['action' => 'under_review'])->assertRedirect();
        $this->assertDatabaseHas('synthetic_member_reports', ['id' => $id, 'status' => 'under_review']);
    }

    public function test_report_text_is_escaped_when_reviewed(): void
    {
        $reporter = $this->ready('reporter@example.test');
        $target = $this->ready('target@example.test');
        $admin = User::factory()->create(['email' => 'admin@example.test', 'role' => Role::Admin]);
        $this->actingAs($reporter)->post(route('discovery.search.report', app(SyntheticProfileSearch::class)->publicId($target)), ['reason' => 'other', 'description' => '<script>synthetic</script>'])->assertRedirect();
        $id = DB::table('synthetic_member_reports')->value('id');
        $this->actingAs($admin)->get(route('discovery.admin-reports.show', $id))->assertOk()->assertDontSee('<script>synthetic</script>', false)->assertSee('&lt;script&gt;synthetic&lt;/script&gt;', false);
    }

    public function test_temporary_report_database_failure_preserves_input_without_logging_details(): void
    {
        $reporter = $this->ready('reporter@example.test');
        $target = $this->ready('target@example.test');
        Log::shouldReceive('warning')->once()->with('Synthetic report submission is temporarily unavailable.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'synthetic_member_reports')) {
                throw new QueryException('sqlite', 'private report SQL', [], new \RuntimeException('unavailable'));
            }
        });
        $this->actingAs($reporter)->post(route('discovery.search.report', app(SyntheticProfileSearch::class)->publicId($target)), ['reason' => 'fraud', 'description' => 'synthetic private details'])
            ->assertRedirect()->assertSessionHasErrors('report')->assertSessionHasInput('reason', 'fraud')->assertSessionHasInput('description', 'synthetic private details');
    }
}
