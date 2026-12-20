<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPhotoReviewTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $this->root = sys_get_temp_dir().'/baham-photo-review-'.Str::uuid();
        mkdir($this->root);
        config(['filesystems.disks.local.root' => $this->root]);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_admin_review_is_private_audited_and_replacement_is_pending(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create();
        $this->actingAs($member)->post(route('profile.photos.store'), ['photos' => [UploadedFile::fake()->image('sample.png', 200, 200)]])->assertSessionHasNoErrors();
        $photo = MemberProfilePhoto::sole();
        $this->actingAs($other)->get(route('admin.photos.image', $photo->id))->assertForbidden();
        $this->actingAs($other)->get(route('profile.photos.show', $photo->id))->assertNotFound();
        $imageResponse = $this->actingAs($admin)->get(route('admin.photos.image', $photo->id))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertArrayNotHasKey('content-security-policy', array_change_key_case($imageResponse->headers->all()));
        $this->assertSame('image/jpeg', getimagesizefromstring($imageResponse->getContent())['mime'] ?? null);
        $this->post(route('admin.photos.decide', $photo->id), ['decision' => 'approved', 'notes' => 'Private synthetic note'])->assertRedirect();
        $this->assertSame('approved', $photo->fresh()->status);
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $member->id, 'event' => 'photo_review_approved', 'source_id' => $photo->id]);
        $this->assertArrayNotHasKey('review_notes', $photo->fresh()->toArray());
        $this->post(route('admin.photos.decide', $photo->id), ['decision' => 'revoked'])->assertSessionHasErrors('reason');
        $this->post(route('admin.photos.decide', $photo->id), ['decision' => 'revoked', 'reason' => 'Please replace'])->assertRedirect();
        $this->assertSame('revoked', $photo->fresh()->status);
        $this->assertSame(3, DB::table('profile_photo_review_events')->count());
        $this->actingAs($member)->get(route('profile.edit'))->assertSee('Please replace')->assertDontSee('Private synthetic note');
        $this->post(route('profile.photos.store'), ['photos' => [UploadedFile::fake()->image('replacement.png', 200, 200)], 'replace_photo' => $photo->id])->assertSessionHasNoErrors();
        $this->assertSame('pending', MemberProfilePhoto::sole()->status);
    }

    public function test_rejection_requires_reason_and_does_not_grant_photo_approval(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($member)->post(route('profile.photos.store'), ['photos' => [UploadedFile::fake()->image('sample.png', 200, 200)]])->assertSessionHasNoErrors();
        $photo = MemberProfilePhoto::sole();
        $this->actingAs($admin)->post(route('admin.photos.decide', $photo->id), ['decision' => 'rejected'])->assertSessionHasErrors('reason');
        $this->post(route('admin.photos.decide', $photo->id), ['decision' => 'rejected', 'reason' => 'Please use a clearer photo'])->assertRedirect();
        $this->assertSame('rejected', $photo->fresh()->status);
        $this->assertFalse(MemberProfilePhoto::where('user_id', $member->id)->where('status', 'approved')->exists());
        $this->actingAs($member)->get(route('profile.edit'))->assertSee('Please use a clearer photo');
    }

    public function test_admin_can_load_photo_previews_repeatedly_within_the_admin_review_limit(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($member)->post(route('profile.photos.store'), ['photos' => [UploadedFile::fake()->image('repeat.png', 200, 200)]])->assertSessionHasNoErrors();
        $photo = MemberProfilePhoto::sole();

        $this->actingAs($admin);
        for ($request = 0; $request < 35; $request++) {
            $this->get(route('admin.photos.image', $photo->id))->assertOk();
        }

        $this->assertSame(35, DB::table('profile_photo_review_events')->where('action', 'viewed')->count());
    }

    public function test_photo_review_queue_uses_real_status_counts_and_selects_searchable_member_photos(): void
    {
        $member = User::factory()->create(['name' => 'Gallery Review Member']);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($member)->post(route('profile.photos.store'), ['photos' => [
            UploadedFile::fake()->image('pending.png', 200, 200),
            UploadedFile::fake()->image('approved.png', 200, 200),
            UploadedFile::fake()->image('rejected.png', 200, 200),
            UploadedFile::fake()->image('revoked.png', 200, 200),
        ]])->assertSessionHasNoErrors();
        $photos = MemberProfilePhoto::query()->orderBy('created_at')->get();
        $photos[1]->forceFill(['status' => 'approved', 'reviewed_at' => now()])->save();
        $photos[2]->forceFill(['status' => 'rejected', 'review_reason' => 'Please upload a clear photo.', 'reviewed_at' => now()])->save();
        $photos[3]->forceFill(['status' => 'revoked', 'review_reason' => 'Please replace this photo.', 'reviewed_at' => now()])->save();
        $profileCode = app(SyntheticProfileSearch::class)->publicId($member);

        $pendingQueue = $this->actingAs($admin)->get(route('admin.photos.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('data-photo-review-decision-form', false)
            ->assertSee('data-rejection-preset', false)
            ->assertSee('Reason shown to member')
            ->assertSee('Private administrator notes');
        $this->assertMatchesRegularExpression('/<a href="[^"]*"[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*<span>Photo review<\/span><\/a>/s', $pendingQueue->getContent());

        $this->actingAs($admin)->get(route('admin.photos.index', ['status' => 'all', 'search' => $profileCode, 'photo' => $photos[2]->id]))
            ->assertOk()
            ->assertSee('data-photo-review-page', false)
            ->assertSee('All photos')
            ->assertSee('<span class="admin-photo-tab-count">4</span>', false)
            ->assertSee('Pending review')
            ->assertSee('Approved')
            ->assertSee('Rejected')
            ->assertSee('Revoked')
            ->assertSee($profileCode)
            ->assertSee('Gallery Review Member')
            ->assertSee('Please upload a clear photo.')
            ->assertSee(route('admin.photos.image', $photos[2]->id), false)
            ->assertSee(route('admin.member', $member->id), false)
            ->assertSee('data-photo-review-zoom', false)
            ->assertSee('data-photo-review-confirm', false);

        $this->get(route('admin.photos.index', ['status' => 'approved', 'search' => 'Gallery Review Member']))
            ->assertOk()
            ->assertSee('<span class="admin-photo-tab-count">1</span>', false)
            ->assertSee('Approved');
        $this->get(route('admin.photos.index', ['status' => 'all', 'photo' => $photos[1]->id]))
            ->assertOk()
            ->assertSee('data-revoke-form', false)
            ->assertSee('Revoke approval')
            ->assertSee('This photo is approved');
    }
}
