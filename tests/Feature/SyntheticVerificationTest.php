<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\SyntheticVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SyntheticVerificationTest extends TestCase
{
    use RefreshDatabase;

    private SyntheticVerificationService $service;

    private function syntheticUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(SyntheticVerificationService::class);
    }

    public function test_fixed_fixture_is_private_and_review_and_resubmission_are_recorded(): void
    {
        $member = $this->syntheticUser();
        $reviewer = $this->syntheticUser(['role' => Role::Admin]);
        $record = $this->service->submit($member, SyntheticVerificationService::FIXTURE);
        $oldKey = $record->fixture_key;
        $this->assertSame('pending', $record->status);
        $this->assertArrayNotHasKey('fixture_key', $record->toArray());
        Storage::disk('local')->assertExists($oldKey);
        $this->get('/storage/'.$oldKey)->assertNotFound();
        $this->service->review($reviewer, $record, 'rejected');
        $this->assertDatabaseHas('synthetic_verifications', ['user_id' => $member->id, 'status' => 'rejected', 'reviewer_id' => $reviewer->id]);
        $this->assertNotNull($record->refresh()->reviewed_at);
        $again = $this->service->submit($member, SyntheticVerificationService::FIXTURE);
        $this->assertSame('pending', $again->status);
        $this->assertNull($again->reviewer_id);
        Storage::disk('local')->assertMissing($oldKey);
        $this->service->review($reviewer, $again, 'approved');
        $this->assertSame('approved', $again->refresh()->status);
        $this->assertDatabaseCount('synthetic_verifications', 1);
        $events = DB::table('synthetic_review_events')->orderBy('id')->get();
        $this->assertSame(['rejected', 'approved'], $events->pluck('decision')->all());
        $this->assertSame([$reviewer->id, $reviewer->id], $events->pluck('reviewer_id')->all());
        $this->assertSame([$record->id, $record->id], $events->pluck('verification_id')->all());
        $this->assertNotNull($events[0]->occurred_at);
    }

    public function test_arbitrary_data_is_rejected_without_writing(): void
    {
        try {
            $this->service->submit($this->syntheticUser(), 'not the synthetic fixture');
            $this->fail('Arbitrary content was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('synthetic_verifications', 0);
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_other_roles_unverified_users_and_cross_account_actions_are_denied(): void
    {
        $owner = $this->syntheticUser();
        $record = $this->service->submit($owner, SyntheticVerificationService::FIXTURE);
        $other = $this->syntheticUser();
        $agent = $this->syntheticUser(['role' => Role::Agent]);
        $unverified = $this->syntheticUser(['email_verified_at' => null]);
        $admin = $this->syntheticUser(['role' => Role::Admin]);
        $this->assertFalse(Gate::forUser($other)->allows('submit-synthetic-verification', [$record]));
        $this->assertFalse(Gate::forUser($agent)->allows('submit-synthetic-verification'));
        $this->assertFalse(Gate::forUser($unverified)->allows('submit-synthetic-verification'));
        $this->assertFalse(Gate::forUser($other)->allows('review-synthetic-verification', [$record]));
        $this->assertFalse(Gate::forUser($agent)->allows('review-synthetic-verification', [$record]));
        $this->assertTrue(Gate::forUser($admin)->allows('review-synthetic-verification', [$record]));
    }

    public function test_duplicate_pending_and_invalid_or_repeated_decisions_fail(): void
    {
        $member = $this->syntheticUser();
        $reviewer = $this->syntheticUser(['role' => Role::Admin]);
        $record = $this->service->submit($member, SyntheticVerificationService::FIXTURE);
        try {
            $this->service->submit($member, SyntheticVerificationService::FIXTURE);
            $this->fail('Duplicate pending submission accepted.');
        } catch (ValidationException) {
            $this->assertCount(1, Storage::disk('local')->allFiles());
        }
        try {
            $this->service->review($reviewer, $record, 'other');
            $this->fail('Invalid decision accepted.');
        } catch (ValidationException) {
            $this->assertSame('pending', $record->refresh()->status);
        }
        $this->service->review($reviewer, $record, 'approved');
        $this->expectException(ValidationException::class);
        $this->service->review($reviewer, $record, 'rejected');
    }

    public function test_audit_failure_rolls_back_review_decision(): void
    {
        $member = $this->syntheticUser();
        $reviewer = $this->syntheticUser(['role' => Role::Admin]);
        $record = $this->service->submit($member, SyntheticVerificationService::FIXTURE);
        DB::statement("CREATE TRIGGER deny_synthetic_audit BEFORE INSERT ON synthetic_review_events BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");
        try {
            $this->service->review($reviewer, $record, 'approved');
            $this->fail('A review without an audit event was accepted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('synthetic_verifications', ['id' => $record->id, 'status' => 'pending', 'reviewer_id' => null, 'reviewed_at' => null]);
            $this->assertDatabaseCount('synthetic_review_events', 0);
        } finally {
            DB::statement('DROP TRIGGER deny_synthetic_audit');
        }
    }

    public function test_unauthorized_review_does_not_create_an_audit_event(): void
    {
        $record = $this->service->submit($this->syntheticUser(), SyntheticVerificationService::FIXTURE);
        try {
            $this->service->review($this->syntheticUser(), $record, 'approved');
            $this->fail('Unauthorized review was accepted.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('synthetic_review_events', 0);
            $this->assertSame('pending', $record->refresh()->status);
        }
    }

    public function test_service_is_closed_even_for_local_environment(): void
    {
        $member = $this->syntheticUser();
        config(['synthetic_verification.enabled' => false]);
        $this->app->instance('env', 'local');
        try {
            $this->service->submit($member, SyntheticVerificationService::FIXTURE);
            $this->fail('Local collection was accepted.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('synthetic_verifications', 0);
            $this->assertSame([], Storage::disk('local')->allFiles());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
