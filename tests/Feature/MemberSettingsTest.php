<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Verification\SyntheticVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $testStorageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testStorageRoot = sys_get_temp_dir().'/baham-member-settings-'.Str::uuid();
        mkdir($this->testStorageRoot);
        config(['filesystems.disks.local.root' => $this->testStorageRoot]);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testStorageRoot);
        parent::tearDown();
    }

    private function member(array $extra = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test', 'password' => 'synthetic-password'], $extra));
    }

    public function test_account_deletion_removes_account_identity_records_and_private_uploads(): void
    {
        $member = $this->member();
        $other = $this->member();
        $admin = $this->member(['role' => Role::Admin]);
        $identityKey = 'identity-verification/'.$member->id.'/front.enc';
        $photoKey = 'member-photos/'.$member->id.'/photo.enc';
        Storage::disk('local')->put($identityKey, 'encrypted synthetic test bytes');
        Storage::disk('local')->put($photoKey, 'encrypted synthetic test bytes');
        $verificationId = DB::table('identity_verifications')->insertGetId([
            'user_id' => $member->id, 'method' => 'cnic', 'status' => 'pending', 'consented_at' => now(),
            'consent_version' => 'test-v1', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('identity_verification_files')->insert(['verification_id' => $verificationId, 'position' => 'front', 'storage_key' => $identityKey, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('member_profile_photos')->insert(['id' => (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => $photoKey, 'is_primary' => true, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('profiles')->insert(['user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('preferences')->insert(['user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('deletion_requests')->insert(['user_id' => $member->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_access_events')->insert(['actor_id' => $admin->id, 'member_id' => $member->id, 'action' => 'viewed', 'occurred_at' => now()]);

        $this->actingAs($member)->get(route('settings.edit', ['section' => 'management']))->assertOk()->assertSee('Permanently delete my account');
        $this->delete('/member/settings/account', ['password' => 'incorrect', 'confirm' => '1'])->assertSessionHasErrors('password');
        $this->assertDatabaseHas('users', ['id' => $member->id]);
        $this->delete('/member/settings/account', ['password' => 'synthetic-password'])->assertSessionHasErrors('confirm');
        $this->assertDatabaseHas('users', ['id' => $member->id]);
        $this->delete('/member/settings/account', ['password' => 'synthetic-password', 'confirm' => '1'])->assertRedirect(route('home'));
        $this->assertDatabaseMissing('users', ['id' => $member->id]);
        $this->assertDatabaseCount('identity_verifications', 0);
        $this->assertDatabaseCount('identity_verification_files', 0);
        $this->assertDatabaseCount('identity_verification_events', 0);
        $this->assertDatabaseMissing('profiles', ['user_id' => $member->id]);
        $this->assertDatabaseMissing('preferences', ['user_id' => $member->id]);
        $this->assertDatabaseMissing('deletion_requests', ['user_id' => $member->id]);
        $this->assertDatabaseMissing('admin_access_events', ['member_id' => $member->id]);
        Storage::disk('local')->assertMissing($identityKey);
        Storage::disk('local')->assertMissing($photoKey);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_account_deletion_requires_password_and_confirmation(): void
    {
        $this->actingAs($this->member());
        $this->delete('/member/settings/account', ['password' => 'incorrect', 'confirm' => '1'])->assertSessionHasErrors('password');
        $this->delete('/member/settings/account', ['password' => 'synthetic-password'])->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('deletion_requests', 0);
        $this->assertFalse(session()->hasOldInput('password'));
    }

    public function test_management_dialogs_keep_protected_actions_and_validation_feedback(): void
    {
        $member = $this->member();
        $url = route('settings.edit', ['section' => 'management']);
        $this->actingAs($member)->get($url)->assertOk()
            ->assertSee('id="settings-export-dialog"', false)
            ->assertSee('id="settings-deactivate-dialog"', false)
            ->assertSee('id="settings-delete-dialog"', false)
            ->assertSee('name="_settings_action" value="delete"', false);
        $this->from($url)->delete(route('settings.deletion'), ['password' => 'incorrect', 'confirm' => 1, '_settings_action' => 'delete'])
            ->assertRedirect($url)->assertSessionHasErrors('password')->assertSessionHasInput('_settings_action', 'delete');
        $this->get($url)->assertOk()->assertSee('data-settings-dialog-errors="delete"', false);
        $this->assertDatabaseHas('users', ['id' => $member->id]);
    }

    public function test_identity_verification_has_a_standalone_tab_and_photo_gallery_lives_in_my_profile(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get('/member/identity-verification')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Identity Verification')
            ->assertDontSee('Photos & gallery')
            ->assertSee('Help us build a safer, more trustworthy Baham community')
            ->assertSee('Identity verification is not available right now.')
            ->assertSee('Not verified')
            ->assertDontSee('name="cnic_front"', false)
            ->assertDontSee('name="face_front"', false)
            ->assertSee('href="'.route('member.identity-verification').'"', false)
            ->assertDontSee('settings-tabs', false);
        $this->get('/member/profile')->assertOk()
            ->assertDontSee('data-profile-group-tab="verification"', false)
            ->assertSee('data-profile-group-tab="photos"', false)
            ->assertSee('profile-section-photos', false)
            ->assertSee('Upload photo')
            ->assertSee('Change photo visibility')
            ->assertDontSee('profile-section-identity', false);
    }

    public function test_account_and_privacy_controls_live_in_settings_without_repeating_account_email_in_profile(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get('/member/profile')->assertOk()
            ->assertDontSee('Account & privacy')
            ->assertDontSee('name="email"', false)
            ->assertSee('Contact information');

        $this->get('/member/settings')->assertOk()->assertSee('data-settings-section="account"', false)->assertSee($member->email)->assertDontSee('name="visibility"', false);
        foreach (['account', 'privacy', 'notifications', 'security', 'blocked', 'management'] as $section) {
            $this->get(route('settings.edit', ['section' => $section]))->assertOk()->assertSee('data-settings-section="'.$section.'"', false)->assertSee('aria-current="page"', false);
        }
        $this->get(route('settings.edit', ['section' => 'blocked']))->assertSee('Blocking members will become available with member discovery.');
        $this->get(route('settings.edit', ['section' => 'privacy']))->assertSee('name="visibility"', false);
        $this->get(route('settings.edit', ['section' => 'notifications']))->assertSee('name="new_interest"', false)->assertDontSee('name="whatsapp"', false);

        $this->put('/member/profile/sections/privacy', ['visibility' => 'visible', 'photo_visibility' => 'approved'])
            ->assertRedirect(route('settings.edit', ['section' => 'privacy']))->assertSessionHasNoErrors();
        $this->put('/member/profile/sections/notifications', ['new_interest' => 1])
            ->assertRedirect(route('settings.edit', ['section' => 'notifications']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('profiles', ['user_id' => $member->id, 'visible' => 1]);
        $this->assertSame(1, data_get(MemberProfileDetails::query()->where('user_id', $member->id)->firstOrFail()->data, 'notifications.new_interest'));
    }

    public function test_identity_verification_screen_is_localized_and_never_accepts_real_identity_uploads(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get('/member/identity-verification')
            ->assertOk()
            ->assertSee('Identity verification is not available right now.')
            ->assertSee('Not verified')
            ->assertDontSee('name="cnic_front"', false)
            ->assertDontSee('name="face_front"', false);

        $this->post('/language', ['locale' => 'ur', 'return_route' => 'member.identity-verification'])->assertRedirect(route('member.identity-verification'));
        $response = $this->get('/member/identity-verification')->assertOk()->assertSee('dir="rtl"', false);
        $this->assertTrue($response->viewData('errors')->isEmpty());
        $this->assertSame('شناخت کی تصدیق', __('identity_verification.title', [], 'ur'));
    }

    public function test_unauthorized_actors_and_non_preview_environments_are_denied(): void
    {
        $this->get('/member/settings')->assertForbidden();
        foreach ([Role::Admin, Role::Agent] as $role) {
            session()->flush();
            $this->actingAs($this->member(['role' => $role]))->get('/member/settings')->assertForbidden();
            $this->delete('/member/settings/account', ['password' => 'synthetic-password', 'confirm' => 1])->assertForbidden();
        }
        session()->flush();
        $this->actingAs($this->member(['email_verified_at' => null]))->get('/member/settings')->assertRedirect(route('verification.notice'));
        session()->flush();
        $this->actingAs($this->member(['email' => 'not-synthetic@example.com']))->get('/member/settings')->assertOk();
        config(['identity.accounts_enabled' => false, 'identity.preview_enabled' => false]);
        session()->flush();
        $this->actingAs($this->member())->get('/member/settings')->assertStatus(503);
        $this->assertDatabaseCount('deletion_requests', 0);
    }

    public function test_other_members_cannot_read_private_fixture_by_guessed_or_public_urls(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $record = app(SyntheticVerificationService::class)->submit($owner, SyntheticVerificationService::FIXTURE);
        $key = $record->fixture_key;
        Storage::disk('local')->assertExists($key);
        $this->actingAs($other)->get('/storage/'.$key)->assertNotFound()->assertDontSee(SyntheticVerificationService::FIXTURE);
        $this->get('/member/synthetic-verification?user_id='.$owner->id)->assertOk()->assertSee('Not submitted')->assertDontSee($key);
        $this->get('/member/synthetic-verification/'.$record->id)->assertNotFound();
        $this->get('/admin/synthetic-reviews')->assertForbidden();
    }

    public function test_language_switch_and_urdu_settings(): void
    {
        $this->actingAs($this->member())->post('/language', ['locale' => 'ur', 'return_route' => 'settings.edit'])->assertRedirect(route('settings.edit'));
        $this->get('/member/settings')->assertOk()->assertSee('dir="rtl"', false)->assertSee(__('settings.title', [], 'ur'));
    }

    public function test_csrf_is_enforced_for_account_deletion(): void
    {
        $member = $this->member();
        $this->app->instance('env', 'local');
        try {
            $this->actingAs($member)->delete('/member/settings/account', ['password' => 'synthetic-password', 'confirm' => '1'])->assertStatus(419);
            $this->assertDatabaseCount('deletion_requests', 0);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
