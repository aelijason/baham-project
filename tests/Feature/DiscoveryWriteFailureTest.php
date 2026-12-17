<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\MemberSavedSearch;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DiscoveryWriteFailureTest extends TestCase
{
    use RefreshDatabase;

    private function ready(string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $user->id, 'display_name' => 'Member', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student'], 'privacy' => ['photo_visibility' => 'approved']]])->save();
        (new MemberProfilePhoto)->forceFill(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'storage_key' => 'fixture.enc', 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        app(ProfileSearchIndex::class)->refresh($user);

        return $user;
    }

    public static function memberWrites(): array
    {
        return [
            'saved profile' => ['discovery.search.save', 'member_saved_profiles', []],
            'block' => ['discovery.search.block', 'member_blocks', ['confirm' => 1]],
            'photo request' => ['discovery.photo-requests.store', 'member_photo_access_requests', ['confirm' => 1]],
        ];
    }

    #[DataProvider('memberWrites')]
    public function test_failed_member_write_rolls_back_and_returns_sanitized_retry(string $route, string $table, array $data): void
    {
        $viewer = $this->ready('viewer@example.com');
        $candidate = $this->ready('candidate@example.com');
        $id = app(SyntheticProfileSearch::class)->publicId($candidate);
        Log::shouldReceive('warning')->once()->with('Member interaction could not be saved.', ['exception' => QueryException::class]);
        DB::listen(function ($query) use ($table): void {
            if (str_contains(strtolower($query->sql), 'insert') && str_contains($query->sql, $table)) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $this->actingAs($viewer)->post(route($route, $id), $data)
            ->assertRedirect(route('discovery.search.profile', $id))->assertSessionHasErrors('interaction')->assertSessionMissing('status');
        $this->assertDatabaseCount($table, 0);
    }

    public function test_failed_saved_search_preserves_name_and_valid_filters_for_retry(): void
    {
        $viewer = $this->ready('viewer@example.com');
        Log::shouldReceive('warning')->once()->with('Member interaction could not be saved.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_contains(strtolower($query->sql), 'insert') && str_contains($query->sql, 'member_saved_searches')) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $this->actingAs($viewer)->post(route('discovery.saved-searches.store'), ['name' => 'My criteria', 'filters' => ['gender' => 'female']])
            ->assertRedirect(route('discovery.search', ['gender' => 'female']))->assertSessionHasErrors('interaction')->assertSessionHasInput('name', 'My criteria');
        $this->assertDatabaseCount('member_saved_searches', 0);
    }

    public function test_failed_saved_search_edit_replays_changed_filters_without_saving_them(): void
    {
        $viewer = $this->ready('viewer@example.com');
        $saved = new MemberSavedSearch;
        $saved->forceFill(['user_id' => $viewer->id, 'name' => 'Original', 'filters' => ['gender' => 'female']])->save();
        Log::shouldReceive('warning')->once()->with('Member interaction could not be saved.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'member_saved_searches')) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });
        $retry = route('discovery.search', ['gender' => 'male', 'edit_saved' => $saved->id]);
        $this->actingAs($viewer)->put(route('discovery.saved-searches.update', $saved->id), ['name' => 'Edited', 'filters' => ['gender' => 'male']])
            ->assertRedirect($retry)->assertSessionHasErrors('interaction')->assertSessionHasInput('name', 'Edited');
        $this->assertSame('female', $saved->fresh()->filters['gender']);
        $this->get($retry)->assertOk()->assertSee('value="Edited"', false)->assertSee('value="male" selected', false);
    }

    public function test_notification_list_failure_shows_safe_retry(): void
    {
        $viewer = $this->ready('viewer@example.com');
        Log::shouldReceive('warning')->once()->with('Interaction notifications could not be loaded.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'member_interaction_notifications')) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $this->actingAs($viewer)->get(route('discovery.interaction-notifications'))
            ->assertStatus(503)->assertSee('Notifications could not be loaded')->assertSee('Try again')->assertDontSee('private SQL');
    }

    public static function existingWrites(): array
    {
        return [
            'remove saved profile' => ['save'],
            'unblock' => ['block'],
            'approve photo' => ['photo'],
            'decline photo' => ['photo-decline'],
            'revoke photo' => ['photo-revoke'],
            'mark notification read' => ['notification'],
        ];
    }

    #[DataProvider('existingWrites')]
    public function test_failed_existing_write_preserves_previous_state(string $operation): void
    {
        $viewer = $this->ready('viewer@example.com');
        $candidate = $this->ready('candidate@example.com');
        $id = app(SyntheticProfileSearch::class)->publicId($candidate);
        $table = match ($operation) {
            'save' => 'member_saved_profiles',
            'block' => 'member_blocks',
            'photo', 'photo-decline', 'photo-revoke' => 'member_photo_access_requests',
            default => 'member_interaction_notifications',
        };
        if ($operation === 'save') {
            DB::table($table)->insert(['user_id' => $viewer->id, 'target_id' => $candidate->id, 'created_at' => now(), 'updated_at' => now()]);
            $url = route('discovery.search.unsave', $id);
            $expected = route('discovery.search');
        } elseif ($operation === 'block') {
            $record = DB::table($table)->insertGetId(['blocker_id' => $viewer->id, 'blocked_id' => $candidate->id, 'created_at' => now(), 'updated_at' => now()]);
            $url = route('discovery.search.unblock', $record);
            $expected = route('settings.edit', ['section' => 'blocked']);
        } elseif (str_starts_with($operation, 'photo')) {
            $record = DB::table($table)->insertGetId(['requester_id' => $candidate->id, 'owner_id' => $viewer->id, 'status' => $operation === 'photo-revoke' ? 'approved' : 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $url = route('discovery.photo-requests.update', $record);
            $expected = route('discovery.photo-requests');
        } else {
            $details = MemberProfileDetails::query()->where('user_id', $viewer->id)->firstOrFail();
            $data = $details->data;
            $data['notifications']['new_interest'] = true;
            $details->data = $data;
            $details->save();
            $record = DB::table($table)->insertGetId(['recipient_id' => $viewer->id, 'actor_id' => $candidate->id, 'event' => 'interest_received', 'source_id' => 123, 'created_at' => now()]);
            $url = route('discovery.interaction-notifications.read', $record);
            $expected = route('discovery.interaction-notifications');
        }
        Log::shouldReceive('warning')->once()->with('Member interaction could not be saved.', ['exception' => QueryException::class]);
        DB::listen(function ($query) use ($table, $operation): void {
            $verb = in_array($operation, ['save', 'block']) ? 'delete' : 'update';
            if (str_starts_with(strtolower($query->sql), $verb) && str_contains($query->sql, $table)) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $response = match ($operation) {
            'save', 'block' => $this->actingAs($viewer)->delete($url),
            'photo', 'photo-decline', 'photo-revoke' => $this->actingAs($viewer)->put($url, ['action' => match ($operation) {
                'photo-decline' => 'decline', 'photo-revoke' => 'revoke', default => 'approve'
            }]),
            default => $this->actingAs($viewer)->post($url),
        };
        $response->assertRedirect($expected)->assertSessionHasErrors('interaction')->assertSessionMissing('status');
        if (str_starts_with($operation, 'photo')) {
            $this->assertDatabaseHas($table, ['id' => $record, 'status' => $operation === 'photo-revoke' ? 'approved' : 'pending']);
        } elseif ($operation === 'notification') {
            $this->assertDatabaseHas($table, ['id' => $record, 'read_at' => null]);
        } else {
            $this->assertDatabaseCount($table, 1);
        }
    }
}
