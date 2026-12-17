<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\MemberBlocks;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Discovery\SyntheticSearchAccess;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\DeleteMemberAccount;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileSearchIndexTest extends TestCase
{
    use RefreshDatabase;

    private function searchableMember(string $email): User
    {
        $member = User::factory()->create(['email' => $email, 'password' => 'Test-password-123', 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $member->id, 'display_name' => 'Alias', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $member->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']]])->save();
        (new MemberProfilePhoto)->forceFill(['id' => (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => 'fixture.enc', 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $member->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        app(ProfileSearchIndex::class)->refresh($member);

        return $member;
    }

    public function test_deactivation_and_reactivation_do_not_republish_the_profile(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $member = $this->searchableMember('candidate@example.com');
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $search = app(SyntheticProfileSearch::class);
        $id = $search->publicId($member);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $id])->total());
        $this->actingAs($member)->post(route('member.deactivate'), ['current_password' => 'Test-password-123', 'confirm' => 1])->assertRedirect(route('login'));
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $id])->total());
        $this->post('/login', ['email' => $member->email, 'password' => 'Test-password-123'])->assertRedirect(route('member.reactivate'));
        $this->post(route('member.restore'), ['confirm' => 1])->assertRedirect(route('member.home'));
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $id])->total());
    }

    public function test_account_deletion_cascades_index_and_removes_search_result(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        Storage::fake('local');
        $member = $this->searchableMember('candidate@example.com');
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $search = app(SyntheticProfileSearch::class);
        $id = $search->publicId($member);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $id])->total());
        $this->actingAs($member);
        app(DeleteMemberAccount::class)->delete($member, 'Test-password-123');
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $id])->total());
    }

    public function test_identity_review_approval_and_rejection_do_not_gate_discovery(): void
    {
        config(['identity.accounts_enabled' => true, 'identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true, 'mail.default' => 'smtp']);
        Storage::fake('local');
        $member = $this->searchableMember('candidate@example.com');
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $search = app(SyntheticProfileSearch::class);
        $id = $search->publicId($member);
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, 115, 148, 128));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $upload = fn () => UploadedFile::fake()->createWithContent('sample.png', $bytes);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $upload(), 'cnic_back' => $upload()])->assertRedirect();
        $record = DB::table('identity_verifications')->where('user_id', $member->id)->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $record), ['decision' => 'rejected', 'rejection_reason' => 'Please retry'])->assertRedirect();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $id])->total());
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $upload(), 'cnic_back' => $upload()])->assertRedirect();
        $this->actingAs($admin)->post(route('identity-verification.review', $record), ['decision' => 'approved', 'checklist' => ['sides', 'readable', 'document_visible', 'legible', 'consistent']])->assertRedirect();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $id])->total());
    }

    public function test_refresh_does_not_index_ineligible_normal_accounts(): void
    {
        $user = User::factory()->create(['email' => 'member@example.com']);
        app(ProfileSearchIndex::class)->refresh($user);
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
    }

    public function test_consent_and_photo_review_make_profile_discoverable_without_manual_rebuild(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $member = User::factory()->create(['email' => 'candidate@example.com', 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill(['user_id' => $member->id, 'display_name' => 'Alias', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $member->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']]])->save();
        $photo = new MemberProfilePhoto;
        $photo->forceFill(['id' => (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => 'fixture.enc', 'status' => 'pending'])->save();
        $viewer = User::factory()->create(['email' => 'viewer@example.com', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $search = app(SyntheticProfileSearch::class);

        $this->actingAs($member)->post(route('profile.publication-consent'), ['action' => 'grant', 'candidate_declaration' => 1])->assertRedirect();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->actingAs($admin)->post(route('admin.photos.decide', $photo->id), ['decision' => 'approved'])->assertRedirect();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $search->publicId($member)])->total());
        ProfileEditor::save($member, 'privacy', ['visibility' => 'visible', 'pause' => true]);
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($member)])->total());
        ProfileEditor::save($member, 'privacy', ['visibility' => 'visible', 'pause' => false]);
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        ProfileEditor::save($member, 'privacy', ['visibility' => 'visible', 'pause' => false]);
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $member->id]);
        $this->actingAs($member)->post(route('profile.publication-consent'), ['action' => 'withdraw'])->assertRedirect();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($member)])->total());
    }

    public function test_stale_reconciliation_removes_profiles_that_no_longer_have_consent(): void
    {
        $member = User::factory()->create(['email' => 'normal@example.com']);
        DB::table('profile_search_index')->insert(['user_id' => $member->id, 'age' => 30, 'age_as_of' => '2000-01-01']);

        app(ProfileSearchIndex::class)->refreshStale();

        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $member->id]);
    }

    public function test_rebuild_command_is_not_available_in_production(): void
    {
        $this->app->instance('env', 'production');
        try {
            $this->assertArrayNotHasKey('baham:rebuild-synthetic-search', Artisan::all());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_search_route_denies_non_synthetic_and_underage_viewers_and_validates_filters(): void
    {
        $member = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $this->actingAs($member)->get(route('discovery.search', ['age_min' => 40, 'age_max' => 20]))->assertSessionHasErrors('age_max');
        $this->get(route('discovery.search', ['gender' => ['female']]))->assertSessionHasErrors('gender');
        $member->forceFill(['birth_date' => '2015-01-01'])->save();
        $this->actingAs($member->fresh())->get(route('discovery.search'))->assertForbidden();
        $outside = User::factory()->create(['email' => 'outside@example.com', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $this->actingAs($outside)->get(route('discovery.search'))->assertOk();
    }

    public function test_refresh_projects_eligible_member_and_removes_withdrawn_member(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $user = User::factory()->create(['email' => 'candidate@example.com', 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        $profile = new Profile;
        $profile->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        $details = new MemberProfileDetails;
        $details->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student'], 'basic' => ['height' => '64'], 'privacy' => ['disclose_religion' => true], 'culture' => ['religion' => 'Islam', 'sect' => 'Sunni', 'consented_at' => now()->toIso8601String()]]])->save();
        $photo = new MemberProfilePhoto;
        $photo->forceFill(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'storage_key' => 'synthetic.enc', 'is_primary' => true, 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);

        User::factory()->create(['email' => 'outside@example.com']);
        $this->assertSame(2, app(ProfileSearchIndex::class)->rebuild());
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id, 'country' => 'PK', 'height' => 64, 'religion' => 'Islam', 'sect' => 'Sunni']);
        $row = DB::table('profile_search_index')->where('user_id', $user->id)->first();
        $viewer = User::factory()->create(['email' => 'viewer@example.com', 'birth_date' => '1992-01-01', 'adult_declared_at' => now()]);
        $access = app(SyntheticSearchAccess::class);
        $this->assertTrue($access->candidateAllowed($viewer, $user));
        $this->assertTrue(app(ProfileSearchIndex::class)->isCurrent($user, $row));
        $search = app(SyntheticProfileSearch::class);
        $withdrawn = $details->data;
        $withdrawn['privacy']['disclose_religion'] = false;
        $details->data = $withdrawn;
        $details->save();
        $this->assertSame(0, $search->search($viewer, ['religion' => 'Islam'])->total());
        app(ProfileSearchIndex::class)->refresh($user);
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id, 'religion' => null, 'sect' => null]);
        $withdrawn['privacy']['disclose_religion'] = true;
        $details->data = $withdrawn;
        $details->save();
        app(ProfileSearchIndex::class)->refresh($user);
        $row = DB::table('profile_search_index')->where('user_id', $user->id)->first();
        $results = $search->search($viewer, ['country' => 'PK', 'gender' => 'female', 'age_max' => 80]);
        $this->assertSame(1, $results->total());
        $this->assertSame($search->publicId($user), $results->items()[0]['name']);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        DB::table('profile_search_index')->where('user_id', $user->id)->update(['age_as_of' => '2000-01-01']);
        $this->assertSame(1, $search->search($viewer, [])->total());
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id, 'age_as_of' => now('Asia/Karachi')->toDateString()]);
        $this->actingAs($viewer)->get(route('discovery.search', ['country' => 'PK', 'gender' => 'female']))
            ->assertOk()->assertSee(route('discovery.search.profile', $search->publicId($user)), false)->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('discovery.search.profile', $search->publicId($user)))->assertOk()->assertSee(__('search_profiles.private_member_label'));
        $this->post(route('discovery.search.save', $search->publicId($user)))->assertRedirect();
        $this->post(route('discovery.search.save', $search->publicId($user)))->assertRedirect();
        $this->assertDatabaseCount('member_saved_profiles', 1);
        $this->get(route('discovery.search.profile', $search->publicId($user)))->assertSee('Remove saved profile');
        $this->post(route('discovery.search.block', $search->publicId($user)), [])->assertSessionHasErrors('confirm');
        $this->post(route('discovery.search.block', $search->publicId($user)), ['confirm' => '1'])->assertRedirect(route('discovery.search'));
        $blockId = DB::table('member_blocks')->where('blocker_id', $viewer->id)->where('blocked_id', $user->id)->value('id');
        $this->assertNotNull($blockId);
        $this->get(route('discovery.search.profile', $search->publicId($user)))->assertNotFound();
        $this->post(route('discovery.search.save', $search->publicId($user)))->assertNotFound();
        $this->delete(route('discovery.search.unsave', $search->publicId($user)))->assertRedirect();
        $this->assertDatabaseCount('member_saved_profiles', 0);
        $this->get(route('settings.edit', ['section' => 'blocked']))->assertOk()->assertSee($search->publicId($user));
        $this->actingAs($user)->delete(route('discovery.search.unblock', $blockId))->assertNotFound();
        $this->actingAs($viewer)->delete(route('discovery.search.unblock', $blockId))->assertRedirect();
        $this->assertFalse(app(MemberBlocks::class)->existsBetween($viewer, $user));
        app(MemberBlocks::class)->block($user, $viewer);
        $this->assertFalse($access->candidateAllowed($viewer, $user));
        $this->assertSame(0, $search->search($viewer, [])->total());
        $this->actingAs($viewer)->get(route('discovery.search'))->assertDontSee($search->publicId($user));
        $this->get(route('discovery.search.profile', $search->publicId($user)))->assertNotFound()->assertSee('This profile is currently unavailable.');
        app(MemberBlocks::class)->unblock($user, $viewer);
        app(MemberBlocks::class)->block($viewer, $user);
        $this->assertSame(0, $search->search($viewer, [])->total());
        app(MemberBlocks::class)->unblock($viewer, $user);
        $this->assertFalse($access->candidateAllowed($user, $user));
        $user->forceFill(['suspended_at' => now()])->save();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, [])->total());
        $this->get(route('discovery.search.profile', $search->publicId($user)))->assertNotFound();
        $user->forceFill(['suspended_at' => null])->save();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $user->forceFill(['email_verified_at' => null])->save();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $user->forceFill(['adult_declared_at' => null])->save();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $user->forceFill(['adult_declared_at' => now()])->save();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $user->forceFill(['birth_date' => now('Asia/Karachi')->subYears(17)->toDateString()])->save();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $user->forceFill(['birth_date' => '1990-01-01'])->save();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(now('Asia/Karachi')->toDateString(), $row->age_as_of);
        $this->assertObjectNotHasProperty('birth_date', $row);
        $this->assertObjectNotHasProperty('display_name', $row);
        $data = $details->data;
        $data['culture']['consented_at'] = null;
        $details->data = $data;
        $details->save();
        $this->assertFalse(app(ProfileSearchIndex::class)->isCurrent($user, $row));
        $this->assertSame(0, $search->search($viewer, [])->total());
        app(ProfileSearchIndex::class)->refresh($user);
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id, 'religion' => null, 'sect' => null]);
        $details->data = array_replace_recursive($details->data, ['culture' => ['religion' => 'Christianity', 'sect' => 'Sunni']]);
        $details->save();
        app(ProfileSearchIndex::class)->refresh($user);
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id, 'sect' => null]);
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->post(route('admin.photos.decide', $photo->id), ['decision' => 'revoked', 'reason' => 'Synthetic review'])->assertRedirect();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $photo->refresh()->forceFill(['status' => 'approved'])->save();
        app(ProfileSearchIndex::class)->refresh($user);
        ProfileEditor::save($user, 'privacy', ['visibility' => 'private']);
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(0, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        ProfileEditor::save($user, 'privacy', ['visibility' => 'visible']);
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $this->assertSame(1, $search->search($viewer, ['profile_id' => $search->publicId($user)])->total());
        $legacy = ['display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's"];
        $this->actingAs($user)->put(route('profile.update'), $legacy + ['visibility' => 'private'])->assertRedirect();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
        $this->put(route('profile.update'), $legacy + ['visibility' => 'visible'])->assertRedirect();
        $this->assertDatabaseHas('profile_search_index', ['user_id' => $user->id]);
        $this->actingAs($user)->post(route('profile.publication-consent'), ['action' => 'withdraw'])->assertRedirect();
        $this->assertDatabaseMissing('profile_search_index', ['user_id' => $user->id]);
    }
}
