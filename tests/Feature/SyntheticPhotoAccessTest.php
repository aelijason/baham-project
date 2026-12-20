<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticPhotoAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function ready(string $email, string $visibility = 'approved'): User
    {
        $user = User::factory()->create(['email' => $email, 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student'], 'privacy' => ['photo_visibility' => $visibility]]])->save();
        $photoId = (string) Str::uuid();
        $key = 'synthetic-photo/'.$photoId.'.enc';
        Storage::disk('local')->put($key, Crypt::encryptString('synthetic-image-bytes'));
        (new MemberProfilePhoto)->forceFill(['id' => $photoId, 'user_id' => $user->id, 'storage_key' => $key, 'is_primary' => true, 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        app(ProfileSearchIndex::class)->refresh($user);

        return $user;
    }

    public function test_home_address_is_never_in_member_search_or_details_and_guests_cannot_open_profiles(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        $details = MemberProfileDetails::query()->where('user_id', $owner->id)->firstOrFail();
        $data = $details->data;
        $data['location']['home_address'] = '42 Secret Example Lane';
        $details->data = $data;
        $details->save();
        app(ProfileSearchIndex::class)->refresh($owner);
        $id = app(SyntheticProfileSearch::class)->publicId($owner);
        $this->get(route('discovery.search.profile', $id))->assertForbidden();
        $this->actingAs($viewer)->get(route('discovery.search.profile', $id))->assertOk()->assertDontSee('42 Secret Example Lane');
        $this->get(route('discovery.search', ['gender' => 'female']))->assertOk()->assertDontSee('42 Secret Example Lane');
        $index = DB::table('profile_search_index')->where('user_id', $owner->id)->first();
        $this->assertStringNotContainsString('42 Secret Example Lane', json_encode($index));
    }

    public function test_explicit_grant_is_required_on_every_image_request_and_can_be_revoked(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $viewer = $this->ready('viewer@example.com');
        $owner = $this->ready('owner@example.com');
        $other = $this->ready('other@example.com');
        $publicId = app(SyntheticProfileSearch::class)->publicId($owner);
        $photo = MemberProfilePhoto::query()->where('user_id', $owner->id)->firstOrFail();
        $imageUrl = route('discovery.photos.image', ['profileId' => $publicId, 'photo' => $photo->id]);
        $this->actingAs($viewer)->get(route('discovery.search.profile', $publicId))->assertOk()->assertDontSee($imageUrl)->assertSee('Student')->assertDontSee('synthetic-image-bytes')->assertSee('data-enhance-dialog', false);
        $this->get($imageUrl)->assertNotFound();
        $this->post(route('discovery.photo-requests.store', $publicId), ['confirm' => 1])->assertRedirect();
        $this->assertDatabaseCount('member_interaction_notifications', 0);
        $requestId = DB::table('member_photo_access_requests')->value('id');
        $this->get($imageUrl)->assertNotFound();
        $this->actingAs($other)->put(route('discovery.photo-requests.update', $requestId), ['action' => 'approve'])->assertNotFound();
        $this->actingAs($owner)->put(route('discovery.photo-requests.update', $requestId), ['action' => 'approve'])->assertRedirect();
        $this->actingAs($viewer)->get(route('discovery.photos', $publicId))->assertOk()->assertSee($imageUrl);
        $this->get($imageUrl)->assertOk()->assertSee('synthetic-image-bytes')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($other)->get($imageUrl)->assertNotFound();
        $this->actingAs($owner)->put(route('discovery.photo-requests.update', $requestId), ['action' => 'revoke'])->assertRedirect();
        $this->actingAs($viewer)->get($imageUrl)->assertNotFound();
        $this->get(route('discovery.search.profile', $publicId))->assertDontSee($imageUrl);
    }

    public function test_duplicate_photo_request_has_clear_conflict_without_duplicate_record(): void
    {
        $viewer = $this->ready('viewer@example.com');
        $owner = $this->ready('owner@example.com');
        $url = route('discovery.photo-requests.store', app(SyntheticProfileSearch::class)->publicId($owner));
        $this->actingAs($viewer)->post($url, ['confirm' => 1])->assertRedirect();
        $this->post($url, ['confirm' => 1])->assertStatus(409)->assertSee('This photo request has already changed.');
        $this->assertDatabaseCount('member_photo_access_requests', 1);
    }

    public function test_block_revokes_grant_and_unblocking_does_not_restore_it(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        $publicId = app(SyntheticProfileSearch::class)->publicId($owner);
        $photo = MemberProfilePhoto::query()->where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($viewer)->post(route('discovery.photo-requests.store', $publicId), ['confirm' => 1])->assertRedirect();
        $requestId = DB::table('member_photo_access_requests')->value('id');
        $this->actingAs($owner)->put(route('discovery.photo-requests.update', $requestId), ['action' => 'approve'])->assertRedirect();
        $this->actingAs($viewer)->post(route('discovery.search.block', $publicId), ['confirm' => 1])->assertRedirect();
        $this->assertDatabaseHas('member_photo_access_requests', ['id' => $requestId, 'status' => 'revoked']);
        $blockId = DB::table('member_blocks')->where('blocker_id', $viewer->id)->value('id');
        $this->delete(route('discovery.search.unblock', $blockId))->assertRedirect();
        $this->get(route('discovery.photos.image', ['profileId' => $publicId, 'photo' => $photo->id]))->assertNotFound();
    }

    public function test_hidden_or_reviewed_only_settings_do_not_allow_unreviewed_requests(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $hidden = $this->ready('hidden@example.test', 'hidden');
        $reviewedOnly = $this->ready('reviewed@example.test', 'verified');
        foreach ([$hidden, $reviewedOnly] as $owner) {
            $this->actingAs($viewer)->post(route('discovery.photo-requests.store', app(SyntheticProfileSearch::class)->publicId($owner)), ['confirm' => 1])->assertForbidden();
        }
        $this->assertDatabaseCount('member_photo_access_requests', 0);
    }

    public function test_photo_notifications_require_opt_in_and_follow_successful_decisions(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        foreach ([$viewer, $owner] as $member) {
            $details = MemberProfileDetails::query()->where('user_id', $member->id)->firstOrFail();
            $data = $details->data;
            $data['notifications']['photo_access'] = true;
            $details->data = $data;
            $details->save();
        }
        $this->actingAs($viewer)->post(route('discovery.photo-requests.store', app(SyntheticProfileSearch::class)->publicId($owner)), ['confirm' => 1])->assertRedirect();
        $id = DB::table('member_photo_access_requests')->value('id');
        $this->assertDatabaseHas('member_interaction_notifications', ['recipient_id' => $owner->id, 'event' => 'photo_requested']);
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $owner->id, 'event' => 'photo_requested', 'source_id' => (string) $id]);
        $this->actingAs($owner)->put(route('discovery.photo-requests.update', $id), ['action' => 'decline'])->assertRedirect();
        $this->assertDatabaseHas('member_interaction_notifications', ['recipient_id' => $viewer->id, 'event' => 'photo_declined']);
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $viewer->id, 'event' => 'photo_declined', 'source_id' => (string) $id]);
        $this->actingAs($viewer)->get(route('discovery.interaction-notifications'))->assertSee('A photo access request was declined.');
    }

    public function test_profile_sections_require_separate_current_permissions_and_never_expose_free_text(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        $details = MemberProfileDetails::query()->where('user_id', $owner->id)->firstOrFail();
        $data = $details->data;
        $data['family'] = ['family_type' => 'Joint family', 'family_about' => 'private family phone 123456789'];
        $data['lifestyle'] = ['diet' => 'Vegan', 'interests' => ['Reading', 'private@example.test']];
        $data['partner'] = ['height_max' => '68', 'professions' => ['Engineer'], 'expectations' => 'private expectation 123456789'];
        $data['culture'] = ['ethnicity' => ['Hazara'], 'consented_at' => now()->toIso8601String(), 'ethnicity_search_consented_at' => now()->toIso8601String()];
        $details->data = $data;
        $details->save();
        Profile::query()->where('user_id', $owner->id)->update(['bio' => 'private bio 123456789']);
        app(ProfileSearchIndex::class)->refresh($owner);
        $url = route('discovery.search.profile', app(SyntheticProfileSearch::class)->publicId($owner));
        $this->actingAs($viewer)->get($url)->assertOk()->assertDontSee('Joint family')->assertDontSee('Vegan')->assertDontSee('Hazara')->assertDontSee('Engineer');
        $data['privacy'] += ['disclose_family' => true, 'disclose_lifestyle' => true, 'disclose_partner' => true, 'disclose_ethnicity' => true];
        $details->data = $data;
        $details->save();
        $this->get($url)->assertOk()->assertSee('Joint family')->assertSee('Vegan')->assertSee('Hazara')->assertSee('Engineer')->assertSee('Reading')->assertDontSee('private family phone')->assertDontSee('private@example.test')->assertDontSee('private expectation')->assertDontSee('private bio');
        $data['privacy']['disclose_family'] = false;
        $data['privacy']['disclose_ethnicity'] = false;
        $details->data = $data;
        $details->save();
        $this->get($url)->assertOk()->assertDontSee('Joint family')->assertDontSee('Hazara')->assertSee('Vegan');
    }

    public function test_custom_city_text_is_not_exposed_or_searchable_as_contact_information(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        Profile::query()->where('user_id', $owner->id)->update(['city' => 'private@example.test', 'occupation' => 'private@example.test']);
        app(ProfileSearchIndex::class)->refresh($owner);
        $id = app(SyntheticProfileSearch::class)->publicId($owner);
        $this->actingAs($viewer)->get(route('discovery.search.profile', $id))->assertOk()->assertDontSee('private@example.test');
        $this->assertSame(0, app(SyntheticProfileSearch::class)->search($viewer, ['city' => 'private@example.test'])->total());
        $this->assertNull(DB::table('profile_search_index')->where('user_id', $owner->id)->value('city'));
        $this->assertNull(DB::table('profile_search_index')->where('user_id', $owner->id)->value('profession'));
    }

    public function test_display_name_does_not_expose_the_full_legal_name_or_contact_text(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        $owner->forceFill(['name' => 'Private Legalname'])->save();
        $details = MemberProfileDetails::query()->where('user_id', $owner->id)->firstOrFail();
        $data = $details->data;
        $data['privacy']['display_name_visibility'] = 'Display name';
        $details->data = $data;
        $details->save();
        $profile = Profile::query()->where('user_id', $owner->id)->firstOrFail();
        $profile->forceFill(['display_name' => 'Private Legalname'])->save();
        $url = route('discovery.search.profile', app(SyntheticProfileSearch::class)->publicId($owner));
        $this->actingAs($viewer)->get($url)->assertOk()->assertDontSee('Private Legalname');
        $profile->forceFill(['display_name' => 'private@example.test'])->save();
        $this->get($url)->assertOk()->assertDontSee('private@example.test');
        $profile->forceFill(['display_name' => 'Synthetic Alias'])->save();
        $this->get($url)->assertOk()->assertSee('Synthetic Alias');
    }

    public function test_profile_uses_urdu_labels_for_canonical_options_without_changing_stored_values(): void
    {
        $viewer = $this->ready('viewer@example.test');
        $owner = $this->ready('owner@example.test');
        $url = route('discovery.search.profile', app(SyntheticProfileSearch::class)->publicId($owner));
        $this->actingAs($viewer)->withSession(['locale' => 'ur'])->get($url)->assertOk()->assertSee('پاکستان')->assertSee('کوئٹہ')->assertSee('طالب علم');
        $this->assertSame('PK', Profile::query()->where('user_id', $owner->id)->value('country'));
    }
}
