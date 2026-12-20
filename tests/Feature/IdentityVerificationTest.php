<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Notifications\IdentityReviewUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    private string $testStorageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'identity.real_verification_enabled' => true, 'identity.production_admin_review_enabled' => true, 'identity.data_lifecycle_ready' => true, 'mail.default' => 'smtp']);
        $this->testStorageRoot = sys_get_temp_dir().'/baham-identity-tests-'.Str::uuid();
        mkdir($this->testStorageRoot);
        config(['filesystems.disks.local.root' => $this->testStorageRoot]);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testStorageRoot);
        parent::tearDown();
    }

    private function account(Role $role = Role::Member): User
    {
        return User::factory()->create(['role' => $role, 'email' => Str::uuid().'@example.test']);
    }

    private function image(): UploadedFile
    {
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, 115, 148, 128));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('sample.png', $bytes);
    }

    public function test_member_submission_is_private_admin_reviewed_and_approval_sets_badge(): void
    {
        $member = $this->account();
        $other = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image(),
        ])->assertRedirect(route('member.identity-verification'));
        $this->actingAs($member)->get(route('member.identity-verification'))->assertOk()
            ->assertSee('Verification request submitted')
            ->assertSee('Verification method')
            ->assertSee('Submitted on')
            ->assertDontSee('Your verification request has been submitted for administrator review.')
            ->assertDontSee('id="identity-method-cnic"', false);
        $record = DB::table('identity_verifications')->first();
        $this->assertSame($member->id, $record->user_id);
        $this->assertSame('pending', $record->status);
        $this->assertSame('identity-review-v2', $record->consent_version);
        $this->assertDatabaseCount('identity_verification_files', 2);
        $this->assertNull($member->fresh()->identity_verified_at);
        $file = DB::table('identity_verification_files')->where('position', 'front')->first();
        $this->actingAs($other)->get(route('identity-verification.image', [$record->id, 'front']))->assertForbidden();
        $this->actingAs($admin)->get(route('identity-verification.queue'))->assertOk()->assertSee($member->email)->assertSee('Waiting for review');
        $detail = $this->get(route('identity-verification.show', $record->id))->assertOk()->assertSee($member->email)->assertSee('Submitted images')->assertSee('Request history');
        $this->assertStringContainsString(route('identity-verification.image', [$record->id, 'front']), $detail->getContent());
        $imageResponse = $this->get(route('identity-verification.image', [$record->id, 'front']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $imageResponse->headers->get('Cache-Control'));
        $this->assertDatabaseHas('identity_verification_events', ['verification_id' => $record->id, 'actor_id' => $admin->id, 'action' => 'viewed', 'position' => 'front']);
        $this->post(route('identity-verification.review', $record->id), ['decision' => 'approved', 'checklist' => ['sides', 'readable', 'document_visible', 'legible', 'consistent']])->assertRedirect();
        $this->assertNotNull($member->fresh()->identity_verified_at);
        $this->assertDatabaseHas('identity_verification_events', ['verification_id' => $record->id, 'actor_id' => $admin->id, 'action' => 'approved']);
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $member->id, 'event' => 'identity_approved', 'source_id' => (string) $record->id]);
        $this->post(route('identity-verification.review', $record->id), ['decision' => 'rejected', 'rejection_reason' => 'Document is unreadable.'])->assertStatus(409);
        $this->assertNotNull($file->storage_key);
    }

    public function test_face_photo_path_requires_three_angles_and_submission_consent(): void
    {
        $this->actingAs($this->account());
        $this->post(route('identity-verification.submit'), ['method' => 'face', 'consent' => 1, 'face_front' => $this->image(), 'face_left' => $this->image()])->assertSessionHasErrors('face_right');
        $this->post(route('identity-verification.submit'), ['method' => 'face', 'face_front' => $this->image(), 'face_left' => $this->image(), 'face_right' => $this->image()])->assertSessionHasErrors('consent');
        $this->post(route('identity-verification.submit'), ['method' => 'face', 'consent' => 1, 'face_front' => $this->image(), 'face_left' => $this->image(), 'face_right' => $this->image()])->assertRedirect();
        $this->assertDatabaseHas('identity_verifications', ['method' => 'face', 'status' => 'pending']);
        $this->assertDatabaseCount('identity_verification_files', 3);
    }

    public function test_member_status_distinguishes_review_and_approval_without_a_badge(): void
    {
        $member = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image(),
        ])->assertRedirect();
        $id = DB::table('identity_verifications')->where('user_id', $member->id)->value('id');
        $this->get(route('member.identity-verification'))->assertSee('Verification request submitted')->assertSee('#'.$id);
        DB::table('identity_verifications')->where('id', $id)->update(['status' => 'under_review']);
        $this->get(route('member.identity-verification'))->assertSee('Your verification is under review')->assertDontSee('id="identity-method-cnic"', false);
        DB::table('identity_verifications')->where('id', $id)->update(['status' => 'approved', 'reviewed_at' => now()]);
        $this->get(route('member.identity-verification'))->assertSee('Your verification has been approved')->assertSee('Badge inactive')
            ->assertSee('Please contact support.')->assertDontSee('Your manual review badge is active.')->assertDontSee('id="identity-method-cnic"', false);
        DB::table('identity_verifications')->where('id', $id)->update(['status' => 'revoked', 'rejection_reason' => 'Review outcome changed.']);
        $this->get(route('member.identity-verification'))->assertSee('Your verification has been revoked')->assertSee('Review outcome changed.');
    }

    public function test_real_submission_gate_stays_closed_when_not_enabled(): void
    {
        config(['identity.real_verification_enabled' => false]);
        $member = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), [])->assertForbidden();
        $this->assertDatabaseCount('identity_verifications', 0);
    }

    public function test_real_submission_remains_closed_until_data_lifecycle_is_ready(): void
    {
        config(['identity.data_lifecycle_ready' => false]);
        $member = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), [])->assertForbidden();
        $this->assertDatabaseCount('identity_verifications', 0);
    }

    public function test_local_identity_submission_and_review_do_not_open_production(): void
    {
        $this->app->instance('env', 'local');
        config([
            'identity.local_verification_enabled' => true,
            'identity.preview_enabled' => false,
            'identity.accounts_enabled' => true,
            'identity.real_verification_enabled' => false,
            'identity.data_lifecycle_ready' => false,
            'mail.default' => 'smtp',
        ]);
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $csrfToken = Str::random(40);

        $this->actingAs($member)->get(route('member.identity-verification'))
            ->assertOk()->assertDontSee('Real identity documents must not be uploaded.')
            ->assertSee('Submitted files are encrypted in private server storage')
            ->assertSee('Browse Files')
            ->assertSee('data-cnic-file', false)
            ->assertSee('Start Camera')
            ->assertSee('Review your photos')
            ->assertSee('Only one face should be visible.')
            ->assertSee('data-retake-photo="front"', false)
            ->assertDontSee('Upload front-facing photo')
            ->assertDontSee('name="face_front" type="file" required', false);
        $this->withSession(['_token' => $csrfToken])->post(route('identity-verification.submit'), [
            '_token' => $csrfToken,
            'method' => 'face', 'consent' => 1, 'face_front' => $this->image(), 'face_left' => $this->image(), 'face_right' => $this->image(),
        ])->assertRedirect(route('member.identity-verification'));
        $record = DB::table('identity_verifications')->first();
        $this->actingAs($admin)->get(route('identity-verification.queue'))->assertOk()->assertSee($member->email)->assertSee('Live Photos');
        $this->get(route('identity-verification.show', $record->id))->assertOk()->assertSee('Three angles do not prove liveness or identity by themselves.');
        $this->withSession(['_token' => $csrfToken])->post(route('identity-verification.review', $record->id), ['_token' => $csrfToken, 'decision' => 'approved', 'checklist' => ['angles', 'face_visible', 'lighting', 'same_person', 'consistent']])->assertRedirect();
        $this->assertNotNull($member->fresh()->identity_verified_at);
        $this->actingAs($member->fresh())->get(route('member.identity-verification'))->assertOk()->assertSee('Your manual review badge is active.')->assertSee('Photo Reviewed');
        $this->app->instance('env', 'production');
        $this->actingAs($this->account())->withSession(['_token' => $csrfToken])->post(route('identity-verification.submit'), ['_token' => $csrfToken])->assertForbidden();
        $this->assertDatabaseCount('identity_verifications', 1);
    }

    public function test_submission_controls_appear_only_when_lifecycle_release_is_ready(): void
    {
        $this->actingAs($this->account())->get(route('member.identity-verification'))
            ->assertOk()
            ->assertSee('Submit for Verification')
            ->assertSee('Verify with CNIC')
            ->assertSee('Verify with Live Photos')
            ->assertSee('Your privacy matters')
            ->assertSee('How we handle your information')
            ->assertSee('checked', false);
    }

    public function test_staging_test_switch_allows_private_admin_review_without_opening_production(): void
    {
        $this->app->instance('env', 'staging');
        config([
            'identity.staging_verification_enabled' => true,
            'identity.accounts_enabled' => true,
            'identity.real_verification_enabled' => false,
            'identity.data_lifecycle_ready' => false,
            'mail.default' => 'smtp',
        ]);
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $csrfToken = Str::random(40);
        $this->actingAs($member)->get(route('member.identity-verification'))
            ->assertOk()->assertDontSee('Real identity documents must not be uploaded.')
            ->assertSee('Submitted files are encrypted in private server storage');
        $this->withSession(['_token' => $csrfToken])->actingAs($member)->post(route('identity-verification.submit'), [
            '_token' => $csrfToken, 'method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image(),
        ])->assertRedirect(route('member.identity-verification'));
        $verificationId = DB::table('identity_verifications')->value('id');
        $this->actingAs($admin)->get(route('identity-verification.queue'))->assertOk()->assertSee($member->email);
        $this->withSession(['_token' => $csrfToken])->actingAs($admin)->post(route('identity-verification.review', $verificationId), ['_token' => $csrfToken, 'decision' => 'approved', 'checklist' => ['sides', 'readable', 'document_visible', 'legible', 'consistent']])->assertRedirect();
        $this->assertNotNull($member->fresh()->identity_verified_at);

        $this->app->instance('env', 'production');
        $this->withSession(['_token' => $csrfToken])->actingAs($this->account())->post(route('identity-verification.submit'), ['_token' => $csrfToken])->assertForbidden();
    }

    public function test_face_photo_approval_awards_same_badge_and_resubmission_can_be_requested(): void
    {
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'face', 'consent' => 1, 'face_front' => $this->image(), 'face_left' => $this->image(), 'face_right' => $this->image(),
        ])->assertRedirect();
        $recordId = DB::table('identity_verifications')->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $recordId), ['decision' => 'resubmission', 'requested_positions' => ['right'], 'rejection_reason' => 'Please provide a clearer right-facing photo.'])->assertRedirect();
        $this->assertDatabaseHas('identity_verifications', ['id' => $recordId, 'status' => 'resubmission', 'rejection_reason' => 'Please provide a clearer right-facing photo.']);
        $this->actingAs($member)->get(route('member.identity-verification'))->assertOk()->assertSee('Additional information required')->assertSee('Please provide a clearer right-facing photo.')->assertSee('Submit for Verification');
        $front = DB::table('identity_verification_files')->where('verification_id', $recordId)->where('position', 'front')->value('storage_key');
        $right = DB::table('identity_verification_files')->where('verification_id', $recordId)->where('position', 'right')->value('storage_key');
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'face', 'consent' => 1, 'face_right' => $this->image(),
        ])->assertRedirect();
        $this->assertSame($front, DB::table('identity_verification_files')->where('verification_id', $recordId)->where('position', 'front')->value('storage_key'));
        $this->assertNotSame($right, DB::table('identity_verification_files')->where('verification_id', $recordId)->where('position', 'right')->value('storage_key'));
        $this->assertDatabaseCount('identity_verification_files', 3);
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $member->id, 'method' => 'face', 'status' => 'pending']);
        $this->actingAs($admin)->get(route('identity-verification.queue', ['q' => (string) $recordId, 'status' => 'pending', 'method' => 'face']))->assertOk()->assertSee($member->email);
        $this->actingAs($admin)->post(route('identity-verification.review', $recordId), ['decision' => 'approved', 'checklist' => ['angles', 'face_visible', 'lighting', 'same_person', 'consistent']])->assertRedirect();
        $this->assertNotNull($member->fresh()->identity_verified_at);
    }

    public function test_review_can_start_then_approve_and_revoke_with_reason(): void
    {
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $id = DB::table('identity_verifications')->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'under_review'])->assertRedirect();
        $this->assertSame('under_review', DB::table('identity_verifications')->value('status'));
        $this->post(route('identity-verification.review', $id), ['decision' => 'approved', 'checklist' => ['sides', 'readable', 'document_visible', 'legible', 'consistent']])->assertRedirect();
        $this->actingAs($member->fresh())->get(route('member.identity-verification'))->assertSee('ID Reviewed');
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'revoked', 'rejection_reason' => 'Review withdrawn'])->assertRedirect();
        $this->assertNull($member->fresh()->identity_verified_at);
        $this->assertSame('revoked', DB::table('identity_verifications')->value('status'));
    }

    public function test_replacement_requires_valid_requested_positions_and_preserves_files_on_failure(): void
    {
        $member = $this->account();
        $other = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $id = DB::table('identity_verifications')->where('user_id', $member->id)->value('id');
        $original = DB::table('identity_verification_files')->where('verification_id', $id)->pluck('storage_key', 'position')->all();
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'resubmission', 'rejection_reason' => 'Replace the front.'])->assertSessionHasErrors('requested_positions');
        $this->post(route('identity-verification.review', $id), ['decision' => 'resubmission', 'requested_positions' => ['left'], 'rejection_reason' => 'Replace the front.'])->assertSessionHasErrors('requested_positions');
        $this->post(route('identity-verification.review', $id), ['decision' => 'resubmission', 'requested_positions' => ['front'], 'rejection_reason' => 'Replace the front.'])->assertSessionHasNoErrors();
        $this->actingAs($other)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image()])->assertSessionHasErrors('cnic_back');
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => UploadedFile::fake()->createWithContent('bad.png', 'not an image')])->assertSessionHasErrors('cnic_front');
        $this->assertSame($original, DB::table('identity_verification_files')->where('verification_id', $id)->pluck('storage_key', 'position')->all());
        $this->get(route('member.identity-verification'))->assertSee('Replace the front.')->assertSee('Previously submitted image will be kept.');
        $this->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image()])->assertSessionHasNoErrors();
        $this->assertSame($original['back'], DB::table('identity_verification_files')->where('verification_id', $id)->where('position', 'back')->value('storage_key'));
        $this->assertDatabaseHas('identity_verification_events', ['verification_id' => $id, 'action' => 'submitted', 'submission_version' => 2]);
        $this->get(route('member.identity-verification'))->assertSee('Replace the front.')->assertDontSee('Viewed front image');
    }

    public function test_cleanup_retries_unreferenced_images_and_never_removes_a_referenced_image(): void
    {
        $member = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $referenced = DB::table('identity_verification_files')->value('storage_key');
        $orphan = 'identity-verification/'.$member->id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($orphan, 'synthetic');
        foreach ([$referenced, $orphan] as $key) {
            DB::table('identity_file_cleanup')->insert(['user_id' => $member->id, 'storage_key' => $key, 'not_before' => now()->subMinute(), 'created_at' => now()]);
        }
        $this->artisan('baham:identity-file-cleanup')->assertExitCode(0);
        $this->assertTrue(Storage::disk('local')->exists($referenced));
        $this->assertFalse(Storage::disk('local')->exists($orphan));
        $this->assertDatabaseCount('identity_file_cleanup', 0);
    }

    public function test_missing_retained_image_blocks_partial_resubmission(): void
    {
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $id = DB::table('identity_verifications')->where('user_id', $member->id)->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'resubmission', 'requested_positions' => ['front'], 'rejection_reason' => 'Replace the front.'])->assertSessionHasNoErrors();
        $front = DB::table('identity_verification_files')->where('verification_id', $id)->where('position', 'front')->value('storage_key');
        $back = DB::table('identity_verification_files')->where('verification_id', $id)->where('position', 'back')->value('storage_key');
        Storage::disk('local')->delete($back);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image()])->assertSessionHasErrors('method');
        $this->assertSame($front, DB::table('identity_verification_files')->where('verification_id', $id)->where('position', 'front')->value('storage_key'));
        $this->assertDatabaseHas('identity_verifications', ['id' => $id, 'status' => 'resubmission']);
    }

    public function test_approval_requires_complete_checklist_and_notes_stay_private(): void
    {
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $id = DB::table('identity_verifications')->where('user_id', $member->id)->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'approved'])->assertSessionHasErrors('checklist');
        $this->assertNull($member->fresh()->identity_verified_at);
        $this->post(route('identity-verification.review', $id), ['decision' => 'approved', 'checklist' => ['sides', 'readable', 'document_visible', 'legible', 'consistent'], 'private_note' => 'Synthetic confidential note'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Synthetic confidential note', DB::table('identity_review_notes')->value('note_encrypted'));
        $this->get(route('identity-verification.show', $id))->assertSee('Synthetic confidential note');
        $this->actingAs($member->fresh())->get(route('member.identity-verification'))->assertDontSee('Synthetic confidential note');
    }

    public function test_verification_updates_are_recorded_once_and_email_contains_no_private_review_details(): void
    {
        Notification::fake();
        $member = $this->account();
        $admin = $this->account(Role::Admin);
        $this->actingAs($member)->post(route('identity-verification.submit'), ['method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image()])->assertRedirect();
        $id = DB::table('identity_verifications')->value('id');
        $this->actingAs($admin)->post(route('identity-verification.review', $id), ['decision' => 'rejected', 'rejection_reason' => 'Synthetic private reason'])->assertRedirect();
        $this->assertDatabaseCount('identity_verification_notifications', 2);
        $this->artisan('baham:identity-notifications')->assertExitCode(0);
        $this->artisan('baham:identity-notifications')->assertExitCode(0);
        Notification::assertSentToTimes($member, IdentityReviewUpdate::class, 2);
        Notification::assertSentTo($member, IdentityReviewUpdate::class, function ($notification) use ($member) {
            $mail = $notification->toMail($member);

            return ! str_contains(serialize($mail), 'Synthetic private reason');
        });
        $this->actingAs($member)->get(route('member.identity-verification'))->assertSee('Your verification request has been reviewed');
    }

    public function test_member_cannot_open_admin_identity_request_details(): void
    {
        $member = $this->account();
        $otherMember = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image(),
        ])->assertRedirect();
        $requestId = DB::table('identity_verifications')->value('id');

        $this->actingAs($otherMember)->get(route('identity-verification.show', $requestId))->assertForbidden();
        $this->actingAs($otherMember)->get(route('identity-verification.image', [$requestId, 'front']))->assertForbidden();
    }

    public function test_account_deletion_cascades_identity_records_and_deletes_private_images(): void
    {
        $member = $this->account();
        $this->actingAs($member)->post(route('identity-verification.submit'), [
            'method' => 'cnic', 'consent' => 1, 'cnic_front' => $this->image(), 'cnic_back' => $this->image(),
        ])->assertRedirect();
        $keys = DB::table('identity_verification_files')->pluck('storage_key')->all();
        $queuedKey = 'identity-verification/'.$member->id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($queuedKey, 'synthetic');
        DB::table('identity_file_cleanup')->insert(['user_id' => $member->id, 'storage_key' => $queuedKey, 'not_before' => now()->addDay(), 'created_at' => now()]);
        $member->delete();
        $this->assertDatabaseCount('identity_verifications', 0);
        $this->assertDatabaseCount('identity_verification_files', 0);
        $this->assertDatabaseCount('identity_verification_events', 0);
        $this->assertDatabaseCount('identity_file_cleanup', 0);
        Storage::disk('local')->assertMissing($queuedKey);
        foreach ($keys as $key) {
            Storage::disk('local')->assertMissing($key);
        }
    }
}
