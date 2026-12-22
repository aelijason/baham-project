<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\MemberBlocks;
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
use Tests\TestCase;

class SyntheticInterestTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_failure_rolls_back_interest_and_shows_retry_without_logging_sql(): void
    {
        $sender = $this->ready('sender@example.com');
        $recipient = $this->ready('recipient@example.com');
        $id = app(SyntheticProfileSearch::class)->publicId($recipient);
        Log::shouldReceive('warning')->once()->with('Interest request could not be saved.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_contains(strtolower($query->sql), 'insert') && str_contains($query->sql, 'member_interest_requests')) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $this->actingAs($sender)->post(route('discovery.interests.store', $id), ['confirm' => 1])
            ->assertRedirect(route('discovery.search.profile', $id))->assertSessionHasErrors('interest')->assertSessionMissing('status');
        $this->assertDatabaseCount('member_interest_requests', 0);
    }

    public function test_database_failure_keeps_interest_pending_when_response_cannot_be_saved(): void
    {
        $sender = $this->ready('sender@example.com');
        $recipient = $this->ready('recipient@example.com');
        $profileId = app(SyntheticProfileSearch::class)->publicId($recipient);
        $this->actingAs($sender)->post(route('discovery.interests.store', $profileId), ['confirm' => 1])->assertRedirect();
        $id = DB::table('member_interest_requests')->value('id');
        Log::shouldReceive('warning')->once()->with('Interest request could not be updated.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'member_interest_requests')) {
                throw new QueryException('sqlite', 'private SQL', [], new \RuntimeException('unavailable'));
            }
        });

        $this->actingAs($recipient)->put(route('discovery.interests.update', $id), ['action' => 'accept'])
            ->assertRedirect(route('discovery.interests'))->assertSessionHasErrors('interest')->assertSessionMissing('status');
        $this->assertDatabaseHas('member_interest_requests', ['id' => $id, 'status' => 'pending']);
    }

    private function ready(string $email, string $permission = 'eligible'): User
    {
        $user = User::factory()->create(['email' => $email, 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student'], 'privacy' => ['interests_from' => $permission]]])->save();
        (new MemberProfilePhoto)->forceFill(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'storage_key' => 'synthetic.enc', 'is_primary' => true, 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        app(ProfileSearchIndex::class)->refresh($user);

        return $user;
    }

    public function test_interest_is_owner_scoped_duplicate_safe_and_does_not_grant_photo_access(): void
    {
        $sender = $this->ready('sender@example.test');
        $recipient = $this->ready('recipient@example.test');
        $other = $this->ready('other@example.test');
        $targetId = app(SyntheticProfileSearch::class)->publicId($recipient);
        $this->actingAs($sender)->post(route('discovery.interests.store', $targetId), [])->assertSessionHasErrors('confirm');
        $this->post(route('discovery.interests.store', $targetId), ['confirm' => 1])->assertRedirect();
        $this->assertDatabaseCount('member_interaction_notifications', 0);
        $id = DB::table('member_interest_requests')->value('id');
        $this->post(route('discovery.interests.store', $targetId), ['confirm' => 1])->assertStatus(409);
        $this->actingAs($other)->put(route('discovery.interests.update', $id), ['action' => 'accept'])->assertNotFound();
        $this->actingAs($recipient)->get(route('discovery.interests'))->assertOk()->assertSee('Incoming interest');
        $this->put(route('discovery.interests.update', $id), ['action' => 'accept'])->assertRedirect();
        $this->assertDatabaseHas('member_interest_requests', ['id' => $id, 'status' => 'accepted']);
        $this->actingAs($sender)->put(route('discovery.interests.update', $id), ['action' => 'withdraw'])->assertStatus(409);
        $photo = MemberProfilePhoto::query()->where('user_id', $recipient->id)->firstOrFail();
        $this->get(route('profile.photos.show', $photo->id))->assertNotFound();
    }

    public function test_blocks_prevent_acceptance_but_sender_can_withdraw(): void
    {
        $sender = $this->ready('sender@example.test');
        $recipient = $this->ready('recipient@example.test');
        $this->actingAs($sender)->post(route('discovery.interests.store', app(SyntheticProfileSearch::class)->publicId($recipient)), ['confirm' => 1])->assertRedirect();
        $id = DB::table('member_interest_requests')->value('id');
        app(MemberBlocks::class)->block($recipient, $sender);
        $this->actingAs($recipient)->put(route('discovery.interests.update', $id), ['action' => 'accept'])->assertNotFound();
        $this->actingAs($sender)->put(route('discovery.interests.update', $id), ['action' => 'withdraw'])->assertRedirect();
        $this->assertDatabaseHas('member_interest_requests', ['id' => $id, 'status' => 'withdrawn']);
    }

    public function test_request_filters_are_scoped_and_unavailable_profiles_lose_their_actions(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $sender = $this->ready('sender@example.test');
        $recipient = $this->ready('recipient@example.test');
        $search = app(SyntheticProfileSearch::class);
        $sentId = $search->publicId($recipient);
        $receivedId = $search->publicId($sender);

        $this->actingAs($sender)->post(route('discovery.interests.store', $search->publicId($viewer)), ['confirm' => 1])->assertRedirect();
        $this->actingAs($viewer)->post(route('discovery.interests.store', $sentId), ['confirm' => 1])->assertRedirect();

        $sent = route('discovery.interests', ['direction' => 'sent', 'status' => 'pending']);
        $received = route('discovery.interests', ['direction' => 'received', 'status' => 'pending']);
        $this->get($sent)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($sentId)->assertDontSee($receivedId)->assertSee(__('search_profiles.withdraw'));
        $this->get($received)->assertOk()->assertSee($receivedId)->assertDontSee($sentId)->assertSee(__('search_profiles.accept'));
        $this->get(route('discovery.interests', ['direction' => 'received', 'status' => 'accepted']))
            ->assertOk()->assertDontSee($receivedId);

        app(MemberBlocks::class)->block($sender, $viewer);
        $this->get($received)->assertOk()->assertDontSee($receivedId)
            ->assertSee(__('search_profiles.profile_unavailable'))->assertDontSee('name="action" value="accept"', false);
    }

    public function test_reviewed_only_recipient_requires_an_active_review(): void
    {
        $sender = $this->ready('sender@example.test');
        $recipient = $this->ready('recipient@example.test', 'verified');
        $url = route('discovery.interests.store', app(SyntheticProfileSearch::class)->publicId($recipient));
        $this->actingAs($sender)->post($url, ['confirm' => 1])->assertForbidden();
        DB::table('identity_verifications')->insert(['user_id' => $sender->id, 'method' => 'cnic', 'status' => 'approved', 'consented_at' => now(), 'consent_version' => 'synthetic', 'submitted_at' => now(), 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $sender->forceFill(['identity_verified_at' => now()])->save();
        $this->actingAs($sender->fresh())->post($url, ['confirm' => 1])->assertRedirect();
        $this->assertDatabaseCount('member_interest_requests', 1);
    }

    public function test_in_app_interest_notifications_obey_preferences_ownership_and_blocks(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $sender = $this->ready('sender@example.com');
        $recipient = $this->ready('recipient@example.com');
        foreach ([[$sender, ['mutual_match' => true]], [$recipient, ['new_interest' => '1']]] as [$user, $settings]) {
            $details = MemberProfileDetails::query()->where('user_id', $user->id)->firstOrFail();
            $data = $details->data;
            $data['notifications'] = $settings;
            $details->data = $data;
            $details->save();
        }
        $this->actingAs($sender)->post(route('discovery.interests.store', app(SyntheticProfileSearch::class)->publicId($recipient)), ['confirm' => 1])->assertRedirect();
        $interestId = DB::table('member_interest_requests')->value('id');
        $notice = DB::table('member_interaction_notifications')->where('recipient_id', $recipient->id)->first();
        $this->assertSame('interest_received', $notice->event);
        $this->actingAs($sender)->post(route('discovery.interaction-notifications.read', $notice->id))->assertNotFound();
        $this->actingAs($recipient)->get(route('discovery.interaction-notifications'))->assertOk()->assertSee('You received an interest request.');
        $this->post(route('discovery.interaction-notifications.read', $notice->id))->assertRedirect();
        $this->assertNotNull(DB::table('member_interaction_notifications')->where('id', $notice->id)->value('read_at'));
        $this->put(route('discovery.interests.update', $interestId), ['action' => 'accept'])->assertRedirect();
        $this->assertDatabaseHas('member_interaction_notifications', ['recipient_id' => $sender->id, 'event' => 'interest_accepted']);
        app(MemberBlocks::class)->block($recipient, $sender);
        $this->actingAs($sender)->get(route('discovery.interaction-notifications'))->assertDontSee('An interest request was accepted.');
    }

    public function test_notification_cursor_pages_reach_older_authorized_events_without_leaking_hidden_counts(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $visible = $this->ready('visible@example.test');
        $blocked = $this->ready('blocked@example.test');
        $other = $this->ready('other@example.test');
        $details = MemberProfileDetails::query()->where('user_id', $viewer->id)->firstOrFail();
        $data = $details->data;
        $data['notifications']['new_interest'] = true;
        $details->data = $data;
        $details->save();
        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $rows[] = ['recipient_id' => $viewer->id, 'actor_id' => $visible->id, 'event' => 'interest_received', 'source_id' => $i, 'created_at' => now()];
            $rows[] = ['recipient_id' => $viewer->id, 'actor_id' => $blocked->id, 'event' => 'interest_received', 'source_id' => $i + 1000, 'created_at' => now()];
        }
        $rows[] = ['recipient_id' => $other->id, 'actor_id' => $visible->id, 'event' => 'interest_received', 'source_id' => 3000, 'created_at' => now()];
        DB::table('member_interaction_notifications')->insert($rows);
        app(MemberBlocks::class)->block($blocked, $viewer);
        $seen = [];
        $cursor = null;
        do {
            $response = $this->actingAs($viewer)->get(route('discovery.interaction-notifications', $cursor ? ['cursor' => $cursor] : []))->assertOk()->assertDontSee('300 total');
            foreach ($response->viewData('notifications') as $notification) {
                $this->assertSame($visible->id, $notification->actor_id);
                $this->assertNotContains($notification->id, $seen);
                $seen[] = $notification->id;
            }
            $cursor = $response->viewData('nextCursor');
        } while ($cursor);
        $this->assertCount(150, $seen);
        $this->assertSame($seen, collect($seen)->sortDesc()->values()->all());
        $this->actingAs($other)->post(route('discovery.interaction-notifications.read', $seen[0]))->assertNotFound();
        $this->actingAs($viewer)->get(route('discovery.interaction-notifications', ['cursor' => 'forged']))->assertSessionHasErrors('cursor');
    }
}
