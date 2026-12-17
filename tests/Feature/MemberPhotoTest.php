<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        Storage::fake('local');
    }

    public function test_photos_are_reencoded_squared_encrypted_and_only_accessible_to_their_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('synthetic.jpg', 300, 200)], 'status' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('toast', 'Photos saved privately. Review is pending; other members cannot view them.')->assertRedirect(route('profile.edit').'#profile-section-photos');
        $photo = MemberProfilePhoto::sole();
        $this->assertTrue($photo->is_primary);
        $this->assertSame('pending', $photo->status);
        $encrypted = Storage::disk('local')->get($photo->storage_key);
        $bytes = Crypt::decryptString($encrypted);
        $size = getimagesizefromstring($bytes);
        $this->assertSame([1000, 1000], array_slice($size, 0, 2));
        $this->assertNotSame($bytes, $encrypted);
        $this->get('/member/profile/photos/'.$photo->id)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertArrayNotHasKey('storage_key', $photo->toArray());
        $other = User::factory()->create();
        $this->actingAs($other)->get('/member/profile/photos/'.$photo->id)->assertNotFound();
        $this->put('/member/profile/photos/'.$photo->id.'/primary')->assertNotFound();
        $this->delete('/member/profile/photos/'.$photo->id, ['confirm' => 1])->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/member/profile/photos/'.$photo->id)->assertForbidden();
    }

    public function test_photo_visibility_link_leads_to_account_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/member/profile')
            ->assertOk()
            ->assertSee(route('settings.edit', ['section' => 'privacy']), false)
            ->assertDontSee(route('profile.edit').'#profile-section-privacy', false);
    }

    public function test_photo_success_message_uses_the_shared_floating_toast(): void
    {
        $message = 'Photos saved privately. Review is pending; other members cannot view them.';

        $this->actingAs(User::factory()->create())->withSession(['toast' => $message])
            ->get('/member/profile')
            ->assertOk()
            ->assertSee('data-toast-region', false)
            ->assertSee('data-toast-type="success"', false)
            ->assertSee($message)
            ->assertDontSee('class="baham-alert baham-alert-success"', false);
    }

    public function test_standard_status_flash_uses_the_shared_floating_toast(): void
    {
        $message = 'Publication consent recorded.';

        $this->actingAs(User::factory()->create())->withSession(['status' => $message])
            ->get('/member/profile')
            ->assertOk()
            ->assertSee('data-toast-region', false)
            ->assertSee('data-toast-type="success"', false)
            ->assertSee($message)
            ->assertDontSee('class="baham-alert baham-alert-success"', false);
    }

    public function test_error_flash_uses_persistent_shared_toast(): void
    {
        $message = 'The update could not be saved. Please try again.';

        $this->actingAs(User::factory()->create())->withSession(['toast_error' => $message])
            ->get('/member/profile')
            ->assertOk()
            ->assertSee('data-toast-type="error"', false)
            ->assertSee('data-toast-persistent', false)
            ->assertSee($message);
    }

    public function test_gallery_has_six_direct_slots_and_status_and_crop_controls(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member)->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('pending.jpg', 300, 300)]])->assertSessionHasNoErrors();

        $response = $this->get('/member/profile')->assertOk()
            ->assertSee('class="gallery-photo-status is-pending"', false)
            ->assertSee(__('profile_editor.photo_status.pending'))
            ->assertSee(__('profile_editor.photo_subtitle'))
            ->assertSee(__('profile_editor.photo_access_help'))
            ->assertSee(__('profile_editor.photo_visibility'))
            ->assertSee(__('profile_editor.photo_visibility_values.hidden'))
            ->assertSee('data-photo-slot-trigger', false)
            ->assertSee('data-photo-selection-actions', false)
            ->assertSee('form="profile-photo-upload-form"', false)
            ->assertSee('<dialog', false)
            ->assertSee('data-photo-crop', false)
            ->assertDontSee('Photos are private by default.')
            ->assertDontSee('Other members cannot access your photos yet.')
            ->assertDontSee('It stays private while it is reviewed.')
            ->assertDontSee('class="profile-photo-upload"', false);

        foreach (range(0, 5) as $slot) {
            $response->assertSee('data-gallery-slot="'.$slot.'"', false);
        }
    }

    public function test_replacing_a_photo_preserves_primary_and_never_accepts_another_members_photo(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('first.jpg', 200, 200)]])->assertSessionHasNoErrors();
        $original = MemberProfilePhoto::sole();
        $this->actingAs(User::factory()->create())->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('other.jpg', 200, 200)], 'replace_photo' => $original->id])->assertSessionHasErrors();
        $this->assertNotNull($original->fresh());
        $this->actingAs($owner)->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('replacement.jpg', 200, 200)], 'replace_photo' => $original->id])->assertSessionHasNoErrors();
        $replacement = MemberProfilePhoto::sole();
        $this->assertTrue($replacement->is_primary);
        $this->assertSame('pending', $replacement->status);
        Storage::disk('local')->assertMissing($original->storage_key);
    }

    public function test_invalid_images_out_of_bounds_crops_and_photo_limits_do_not_leave_files(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->createWithContent('fake.jpg', 'not an image')]])->assertSessionHasErrors('photos');
        $this->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('small.png', 50, 50)]])->assertSessionHasErrors('photos');
        $this->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('crop.png', 300, 200)], 'crop_size' => 300])->assertSessionHasErrors('photos');
        $this->assertDatabaseCount('member_profile_photos', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $files = [];
        for ($i = 0; $i < 6; $i++) {
            $files[] = UploadedFile::fake()->image('synthetic-'.$i.'.png', 100, 100);
        }
        $this->post('/member/profile/photos', ['photos' => $files])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('member_profile_photos', 6);
        $this->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('extra.png', 100, 100)]])->assertSessionHasErrors('photos');
        $this->assertCount(6, Storage::disk('local')->allFiles());
    }

    public function test_primary_selection_and_confirmed_removal_keep_one_primary_without_approval(): void
    {
        $this->actingAs(User::factory()->create())->post('/member/profile/photos', ['photos' => [UploadedFile::fake()->image('one.png', 100, 100), UploadedFile::fake()->image('two.webp', 100, 100)]])->assertSessionHasNoErrors();
        $photos = MemberProfilePhoto::all();
        $second = $photos[1];
        $this->put('/member/profile/photos/'.$second->id.'/primary')->assertRedirect(route('profile.edit').'#profile-section-photos');
        $this->assertSame(1, MemberProfilePhoto::query()->where('is_primary', true)->count());
        $this->assertTrue($second->fresh()->is_primary);
        $this->delete('/member/profile/photos/'.$second->id)->assertSessionHasErrors('confirm');
        $this->delete('/member/profile/photos/'.$second->id, ['confirm' => 1])->assertSessionHas('toast', 'Photo removed.')->assertRedirect(route('profile.edit').'#profile-section-photos');
        $this->assertDatabaseCount('member_profile_photos', 1);
        $this->assertTrue(MemberProfilePhoto::sole()->is_primary);
        Storage::disk('local')->assertMissing($second->storage_key);
        $this->assertSame('pending', MemberProfilePhoto::sole()->status);
    }
}
