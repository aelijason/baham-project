<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Images\IdentityFileCleanup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'name' => 'Test Administrator']);
    }

    public function test_upload_private_display_replacement_and_removal(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('No profile photograph');
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg', 800, 400)])->assertRedirect(route('admin.settings'));
        $first = DB::table('admin_photos')->where('user_id', $admin->id)->value('storage_key');
        Storage::disk('local')->assertExists($first);
        $this->assertStringNotContainsString("\xff\xd8\xff", Storage::disk('local')->get($first));
        $response = $this->get(route('admin.photo.show'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $dimensions = getimagesizefromstring($response->getContent());
        $this->assertSame([400, 200], [$dimensions[0], $dimensions[1]]);
        $this->get(route('admin.settings'))->assertSee(route('admin.photo.show'), false);
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('second.png', 300, 300)])->assertRedirect();
        $second = DB::table('admin_photos')->where('user_id', $admin->id)->value('storage_key');
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->delete(route('admin.photo.destroy'), ['confirm' => 1])->assertRedirect();
        Storage::disk('local')->assertMissing($second);
        $this->assertDatabaseMissing('admin_photos', ['user_id' => $admin->id]);
        $this->assertDatabaseHas('admin_access_events', ['actor_id' => $admin->id, 'action' => 'admin_photo_removed']);
    }

    public function test_invalid_oversized_and_unauthorized_files_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('bad.png', 'not an image')])->assertSessionHasErrors('photo');
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('large.jpg')->size(2049)])->assertSessionHasErrors('photo');
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('bad.svg', '<svg></svg>')])->assertSessionHasErrors('photo');
        $this->assertDatabaseCount('admin_photos', 0);
        session()->flush();
        $this->actingAs(User::factory()->create())->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertForbidden();
        $this->get(route('admin.photo.show'))->assertForbidden();
    }

    public function test_webp_upload_is_accepted_and_anonymous_access_is_denied(): void
    {
        $image = imagecreatetruecolor(30, 20);
        ob_start();
        imagewebp($image);
        $content = ob_get_clean();
        imagedestroy($image);
        $this->get(route('admin.photo.show'))->assertForbidden();
        $this->actingAs($this->admin())->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('photo.webp', $content)])->assertRedirect();
        $this->get(route('admin.photo.show'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_administrators_cannot_read_or_remove_another_administrators_photo(): void
    {
        $first = $this->admin();
        $second = $this->admin();
        $this->actingAs($first)->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertRedirect();
        $key = DB::table('admin_photos')->where('user_id', $first->id)->value('storage_key');
        session()->flush();
        $this->actingAs($second)->get(route('admin.photo.show'))->assertNotFound();
        $this->delete(route('admin.photo.destroy'), ['confirm' => 1])->assertRedirect();
        Storage::disk('local')->assertExists($key);
        $this->assertDatabaseHas('admin_photos', ['user_id' => $first->id]);
    }

    public function test_failed_database_update_preserves_existing_photo_and_cleans_new_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertRedirect();
        $key = DB::table('admin_photos')->where('user_id', $admin->id)->value('storage_key');
        DB::unprepared("CREATE TRIGGER admin_photo_test_fail BEFORE INSERT ON admin_access_events WHEN NEW.action = 'admin_photo_updated' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('replacement.jpg')])->assertSessionHasErrors('photo');
        $this->assertSame($key, DB::table('admin_photos')->where('user_id', $admin->id)->value('storage_key'));
        Storage::disk('local')->assertExists($key);
        $this->assertCount(1, Storage::disk('local')->allFiles('admin-photos/'.$admin->id));
    }

    public function test_cleanup_removes_queued_orphans_but_preserves_current_photo(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertRedirect();
        $current = DB::table('admin_photos')->where('user_id', $admin->id)->value('storage_key');
        $orphan = 'admin-photos/'.$admin->id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($orphan, 'encrypted-test-data');
        foreach ([$current, $orphan] as $key) {
            DB::table('identity_file_cleanup')->insert(['user_id' => $admin->id, 'storage_key' => $key, 'not_before' => now(), 'created_at' => now()]);
        }
        app(IdentityFileCleanup::class)->collect();
        Storage::disk('local')->assertExists($current);
        Storage::disk('local')->assertMissing($orphan);
        $this->assertDatabaseMissing('identity_file_cleanup', ['storage_key' => $current]);
        $this->assertDatabaseMissing('identity_file_cleanup', ['storage_key' => $orphan]);
    }
}
