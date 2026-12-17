<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Images\ImagePrototypeGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImageVerificationPrototypeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(array $extra = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $extra));
    }

    private function image(): UploadedFile
    {
        $image = imagecreatetruecolor(48, 48);
        imagefill($image, 0, 0, imagecolorallocate($image, 120, 160, 180));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('generated.png', $bytes);
    }

    public function test_generated_images_are_private_reviewed_and_audited(): void
    {
        $member = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $other = $this->user();
        $this->actingAs($member)->get('/member/image-verification-prototype')->assertOk()->assertSee('capture="user"', false);
        $this->post('/member/image-verification-prototype', ['method' => 'face', 'test_acknowledgement' => 1, 'front' => $this->image(), 'left' => $this->image(), 'right' => $this->image(), 'user_id' => $other->id])->assertRedirect();
        $record = DB::table('image_verification_prototypes')->first();
        $this->assertSame($member->id, $record->user_id);
        $this->assertSame(3, DB::table('image_verification_prototype_files')->count());
        $file = DB::table('image_verification_prototype_files')->where('position', 'front')->first();
        $this->actingAs($other)->get('/admin/image-verification-prototype/'.$record->id.'/front')->assertForbidden();
        $this->get('/storage/'.$file->storage_key)->assertNotFound();
        $this->actingAs($admin)->get('/admin/image-verification-prototype/'.$record->id.'/front')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertDatabaseHas('image_verification_prototype_events', ['verification_id' => $record->id, 'actor_id' => $admin->id, 'action' => 'view', 'position' => 'front']);
        $this->post('/admin/image-verification-prototype/'.$record->id, ['decision' => 'approved'])->assertRedirect();
        $this->assertDatabaseHas('image_verification_prototype_events', ['verification_id' => $record->id, 'actor_id' => $admin->id, 'action' => 'approved']);
        $this->post('/admin/image-verification-prototype/'.$record->id, ['decision' => 'rejected'])->assertStatus(409);
        $this->actingAs($other)->delete('/member/image-verification-prototype', ['user_id' => $member->id])->assertNotFound();
        $this->assertDatabaseCount('image_verification_prototype_files', 3);
        $this->actingAs($member)->delete('/member/image-verification-prototype')->assertRedirect();
        Storage::disk('local')->assertMissing($file->storage_key);
        $this->assertDatabaseCount('image_verification_prototype_files', 0);
        $this->assertDatabaseHas('image_verification_prototype_events', ['verification_id' => $record->id, 'actor_id' => $member->id, 'action' => 'removed']);
        $this->assertDatabaseHas('image_verification_prototype_events', ['verification_id' => $record->id, 'actor_id' => $admin->id, 'action' => 'approved']);
        $this->post('/member/image-verification-prototype', ['method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $this->image(), 'back' => $this->image()])->assertRedirect();
        $this->assertDatabaseHas('image_verification_prototypes', ['id' => $record->id, 'method' => 'cnic', 'status' => 'pending']);
    }

    public function test_cnic_requires_both_images_and_rejects_invalid_content(): void
    {
        $this->actingAs($this->user());
        $this->post('/member/image-verification-prototype', ['method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $this->image()])->assertSessionHasErrors('back');
        $this->post('/member/image-verification-prototype', ['method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $this->image(), 'back' => UploadedFile::fake()->createWithContent('not-image.png', 'invalid')])->assertSessionHasErrors('back');
        $this->assertDatabaseCount('image_verification_prototypes', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->post('/member/image-verification-prototype', ['method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $this->image(), 'back' => $this->image()])->assertRedirect();
        $this->assertDatabaseHas('image_verification_prototypes', ['method' => 'cnic', 'status' => 'pending']);
        $this->assertDatabaseCount('image_verification_prototype_files', 2);
    }

    public function test_local_and_production_cannot_use_prototype_even_with_synthetic_account(): void
    {
        $member = $this->user();
        config(['image_prototype.local_preview' => false]);
        foreach (['local', 'production'] as $environment) {
            $this->app->instance('env', $environment);
            try {
                $response = $this->actingAs($member)->get('/member/image-verification-prototype');
                $environment === 'local' ? $response->assertNotFound() : $response->assertStatus(503);
            } finally {
                $this->app->instance('env', 'testing');
            }
        }
        $this->assertDatabaseCount('image_verification_prototypes', 0);
    }

    public function test_enabled_local_preview_accepts_only_exact_generated_sample(): void
    {
        $member = $this->user();
        config(['image_prototype.local_preview' => true]);
        $this->app->instance('env', 'local');
        try {
            $token = Str::random(40);
            $this->actingAs($member)->withSession(['_token' => $token])->get('/member/image-verification-prototype')->assertOk()->assertDontSee('capture="user"', false);
            $this->post('/member/image-verification-prototype', ['_token' => $token, 'method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $this->image(), 'back' => $this->image()])->assertSessionHasErrors('front');
            $this->assertDatabaseCount('image_verification_prototypes', 0);
            $sample = fn () => UploadedFile::fake()->createWithContent('sample.png', ImagePrototypeGuard::sample());
            $this->post('/member/image-verification-prototype', ['_token' => $token, 'method' => 'cnic', 'test_acknowledgement' => 1, 'front' => $sample(), 'back' => $sample()])->assertRedirect();
            $this->assertDatabaseHas('image_verification_prototypes', ['user_id' => $member->id, 'status' => 'pending']);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_obsolete_admin_provisioning_command_is_not_registered(): void
    {
        foreach (['testing', 'local', 'production'] as $environment) {
            $this->app->instance('env', $environment);
            $this->assertArrayNotHasKey('baham:local-test-admin', Artisan::all());
        }
        $this->app->instance('env', 'testing');
        $this->assertDatabaseCount('users', 0);
    }
}
