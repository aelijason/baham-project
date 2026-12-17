<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\Models\SyntheticVerification;
use App\Modules\Verification\SyntheticVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticVerificationPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    public function test_member_submits_fixed_fixture_and_admin_reviews_with_audit(): void
    {
        $member = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $this->actingAs($member)->get('/member/synthetic-verification')->assertOk()->assertSee('Not submitted');
        $this->get('/member/synthetic-fixture')->assertOk()->assertSee(SyntheticVerificationService::FIXTURE);
        $file = fn () => UploadedFile::fake()->createWithContent('fictional.txt', SyntheticVerificationService::FIXTURE);
        $this->post('/member/synthetic-verification', ['method' => 'face', 'front' => $file(), 'left' => $file(), 'right' => $file(), 'user_id' => $admin->id, 'status' => 'approved'])->assertRedirect(route('synthetic.member'));
        $record = SyntheticVerification::sole();
        $this->assertSame($member->id, $record->user_id);
        $this->assertSame('pending', $record->status);
        $this->assertSame('face', $record->method);
        $this->get('/member/synthetic-verification')->assertSee('Pending review');
        $this->actingAs($admin)->get('/admin/synthetic-reviews')->assertOk()->assertSee('Test request #'.$record->id);
        $this->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'approved'])->assertRedirect(route('synthetic.queue'));
        $this->assertSame('approved', $record->refresh()->status);
        $this->assertDatabaseHas('synthetic_review_events', ['verification_id' => $record->id, 'reviewer_id' => $admin->id, 'decision' => 'approved']);
        $this->actingAs($member)->get('/member/synthetic-verification')->assertSee('Test approved');
    }

    public function test_arbitrary_and_oversized_uploads_are_refused_without_storage(): void
    {
        $this->actingAs($this->user());
        $file = fn () => UploadedFile::fake()->createWithContent('fictional.txt', SyntheticVerificationService::FIXTURE);
        $this->post('/member/synthetic-verification', ['method' => 'face', 'front' => UploadedFile::fake()->createWithContent('document.txt', 'not a fixture'), 'left' => $file(), 'right' => $file()])->assertSessionHasErrors('front');
        $this->post('/member/synthetic-verification', ['method' => 'cnic', 'front' => UploadedFile::fake()->create('document.txt', 3), 'back' => $file()])->assertSessionHasErrors('front');
        $this->assertDatabaseCount('synthetic_verifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_both_methods_require_all_positions_and_cnic_method_is_recorded(): void
    {
        $this->actingAs($this->user());
        $file = fn () => UploadedFile::fake()->createWithContent('fictional.txt', SyntheticVerificationService::FIXTURE);
        $this->post('/member/synthetic-verification', ['method' => 'face', 'front' => $file(), 'left' => $file()])->assertSessionHasErrors('right');
        $this->post('/member/synthetic-verification', ['method' => 'cnic', 'front' => $file()])->assertSessionHasErrors('back');
        $this->post('/member/synthetic-verification', ['method' => 'other', 'front' => $file()])->assertSessionHasErrors('method');
        $this->assertDatabaseCount('synthetic_verifications', 0);
        $this->post('/member/synthetic-verification', ['method' => 'cnic', 'front' => $file(), 'back' => $file()])->assertRedirect(route('synthetic.member'));
        $this->assertDatabaseHas('synthetic_verifications', ['method' => 'cnic', 'status' => 'pending']);
    }

    public function test_guest_other_roles_and_unverified_accounts_cannot_access_pages(): void
    {
        $this->get('/member/synthetic-verification')->assertForbidden();
        $this->get('/admin/synthetic-reviews')->assertForbidden();
        $member = $this->user();
        $record = app(SyntheticVerificationService::class)->submit($member, SyntheticVerificationService::FIXTURE);
        $this->actingAs($member)->get('/admin/synthetic-reviews')->assertForbidden();
        $this->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->user(['role' => Role::Agent]))->get('/member/synthetic-verification')->assertForbidden();
        $this->actingAs($this->user(['email_verified_at' => null]))->get('/member/synthetic-verification')->assertRedirect(route('verification.notice'));
        $this->actingAs($this->user(['email' => 'real@example.com']))->get('/member/synthetic-verification')->assertForbidden();
    }

    public function test_disabled_production_and_external_mail_close_every_route(): void
    {
        $member = $this->user();
        $this->actingAs($member);
        config(['synthetic_verification.enabled' => false]);
        $this->get('/member/synthetic-verification')->assertForbidden();
        config(['synthetic_verification.enabled' => true, 'mail.default' => 'smtp']);
        $this->get('/member/synthetic-verification')->assertStatus(503);
        config(['mail.default' => 'array']);
        $this->app->instance('env', 'production');
        try {
            $this->get('/member/synthetic-verification')->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_invalid_or_replayed_review_does_not_add_an_audit_record(): void
    {
        $record = app(SyntheticVerificationService::class)->submit($this->user(), SyntheticVerificationService::FIXTURE);
        $this->actingAs($this->user(['role' => Role::Admin]));
        $this->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'unknown'])->assertSessionHasErrors('decision');
        $this->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'rejected'])->assertRedirect();
        $this->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame(1, DB::table('synthetic_review_events')->count());
    }

    public function test_urdu_page_and_language_switch(): void
    {
        $this->actingAs($this->user())->post('/language', ['locale' => 'ur', 'return_route' => 'synthetic.member'])->assertRedirect(route('synthetic.member'));
        $this->get('/member/synthetic-verification')->assertOk()->assertSee('dir="rtl"', false)->assertSee(__('synthetic.title', [], 'ur'));
    }

    public function test_owner_can_restart_legacy_pending_request_and_choose_a_method(): void
    {
        $member = $this->user();
        $record = app(SyntheticVerificationService::class)->submit($member, SyntheticVerificationService::FIXTURE);
        $this->actingAs($member)->get('/member/synthetic-verification')->assertSee('Restart test request');
        $this->post('/member/synthetic-verification/restart', ['user_id' => 999])->assertRedirect(route('synthetic.member'));
        $this->assertSame('cancelled', $record->refresh()->status);
        $this->get('/member/synthetic-verification')->assertSee('Face photos: three angles')->assertSee('CNIC: front and back');
        $file = fn () => UploadedFile::fake()->createWithContent('fictional.txt', SyntheticVerificationService::FIXTURE);
        $this->post('/member/synthetic-verification', ['method' => 'face', 'front' => $file(), 'left' => $file(), 'right' => $file()])->assertRedirect();
        $this->assertSame('face', $record->refresh()->method);
        $this->assertSame('pending', $record->status);
    }

    public function test_restart_only_affects_own_pending_request_and_preserves_audit(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $reviewer = $this->user(['role' => Role::Admin]);
        $service = app(SyntheticVerificationService::class);
        $record = $service->submit($owner, SyntheticVerificationService::FIXTURE, 'face');
        $service->review($reviewer, $record, 'rejected');
        $service->submit($owner, SyntheticVerificationService::FIXTURE, 'face');
        $this->actingAs($other)->post('/member/synthetic-verification/restart', ['user_id' => $owner->id])->assertNotFound();
        $this->assertSame('pending', $record->refresh()->status);
        $this->actingAs($owner)->post('/member/synthetic-verification/images')->assertRedirect();
        $this->post('/member/synthetic-verification/restart')->assertRedirect();
        $this->get('/member/synthetic-verification')->assertSee('Remove previous test images');
        $this->delete('/member/synthetic-verification/images')->assertRedirect();
        $this->get('/member/synthetic-verification')->assertSee('Face photos: three angles');
        $this->assertSame(1, DB::table('synthetic_review_events')->count());
        $this->post('/member/synthetic-verification/restart')->assertSessionHasErrors('status');
    }

    public function test_generated_images_are_encrypted_reviewer_only_and_access_is_recorded(): void
    {
        $member = $this->user();
        $other = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $record = app(SyntheticVerificationService::class)->submit($member, SyntheticVerificationService::FIXTURE, 'face');
        $this->actingAs($member)->post('/member/synthetic-verification/images')->assertRedirect(route('synthetic.member'));
        $this->assertSame(3, DB::table('synthetic_review_images')->where('verification_id', $record->id)->count());
        $row = DB::table('synthetic_review_images')->where('verification_id', $record->id)->where('position', 'front')->first();
        $this->assertStringNotContainsString('SYNTHETIC TEST', Storage::disk('local')->get($row->storage_key));
        $this->actingAs($other)->get('/admin/synthetic-reviews/'.$record->id.'/images/front')->assertForbidden();
        $this->get('/storage/'.$row->storage_key)->assertNotFound();
        $this->actingAs($admin)->get('/admin/synthetic-reviews/'.$record->id.'/images/front')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('synthetic_image_access_events', ['verification_id' => $record->id, 'reviewer_id' => $admin->id, 'position' => 'front']);
        $this->actingAs($member)->post('/member/synthetic-verification/images')->assertStatus(409);
        $this->assertSame(3, DB::table('synthetic_review_images')->count());
        $this->delete('/member/synthetic-verification/images')->assertSessionHasErrors('status');
        $this->actingAs($admin)->post('/admin/synthetic-reviews/'.$record->id, ['decision' => 'rejected'])->assertRedirect();
        $this->actingAs($member)->delete('/member/synthetic-verification/images')->assertRedirect(route('synthetic.member'));
        Storage::disk('local')->assertMissing($row->storage_key);
        $this->assertSame(0, DB::table('synthetic_review_images')->count());
        $this->assertSame(1, DB::table('synthetic_image_access_events')->count());
        $file = fn () => UploadedFile::fake()->createWithContent('fictional.txt', SyntheticVerificationService::FIXTURE);
        $this->post('/member/synthetic-verification', ['method' => 'cnic', 'front' => $file(), 'back' => $file()])->assertRedirect();
        $this->assertSame('cnic', $record->refresh()->method);
    }
}
