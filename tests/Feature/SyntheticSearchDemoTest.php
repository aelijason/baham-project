<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Discovery\SyntheticSearchDemo;
use App\Modules\Discovery\SyntheticSearchPreviewFixtures;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyntheticSearchDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_is_synthetic_non_destructive_and_refuses_existing_prefix(): void
    {
        Storage::fake('local');
        $real = User::factory()->create(['email' => 'real@example.com']);
        $demo = app(SyntheticSearchDemo::class);
        $emails = $demo->create('preview123', 'synthetic-password-123');
        $this->assertCount(4, $emails);
        $this->assertSame(4, User::query()->whereIn('email', $emails)->count());
        $this->assertDatabaseHas('users', ['id' => $real->id, 'email' => 'real@example.com']);
        $this->assertSame(3, DB::table('profile_search_index')->count());
        $viewer = User::query()->where('email', $emails[0])->firstOrFail();
        $this->assertSame(2, app(SyntheticProfileSearch::class)->search($viewer, [])->total());
        $files = Storage::disk('local')->allFiles('search-demo/preview123');
        $this->assertCount(3, $files);
        $this->assertStringNotContainsString('SYNTHETIC DEMO ONLY', Storage::disk('local')->get($files[0]));
        try {
            $demo->create('preview123', 'synthetic-password-123');
            $this->fail('An existing prefix must not be modified.');
        } catch (\LogicException) {
            $this->assertSame(4, User::query()->whereIn('email', $emails)->count());
            $this->assertCount(3, Storage::disk('local')->allFiles('search-demo/preview123'));
        }
    }

    public function test_demo_rejects_production_and_invalid_prefixes(): void
    {
        Storage::fake('local');
        $demo = app(SyntheticSearchDemo::class);
        try {
            $demo->create('../real', 'synthetic-password-123');
            $this->fail('Invalid prefixes must be rejected.');
        } catch (\LogicException) {
            $this->assertDatabaseCount('users', 0);
        }
        $this->app->instance('env', 'production');
        try {
            $demo->create('preview123', 'synthetic-password-123');
            $this->fail('Production must be rejected.');
        } catch (\LogicException) {
            $this->assertDatabaseCount('users', 0);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_locked_fixtures_have_no_usable_password_until_owner_sets_one(): void
    {
        Storage::fake('local');
        $demo = app(SyntheticSearchDemo::class);
        $emails = $demo->createLocked('preview123');
        $this->assertSame(4, DB::table('users')->whereIn('email', $emails)->where('password', '!')->count());
        $this->post('/login', ['email' => $emails[0], 'password' => 'any-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $demo->setPreviewPassword('preview123', 'owner-chosen-password');
        foreach ($emails as $email) {
            $this->assertTrue(Hash::check('owner-chosen-password', User::query()->where('email', $email)->firstOrFail()->password));
        }
    }

    public function test_expanded_preview_is_isolated_repeat_safe_and_contains_real_synthetic_scenarios(): void
    {
        Storage::fake('local');
        $demo = app(SyntheticSearchDemo::class);
        $demo->createLocked('bahamdemo');
        app(SyntheticSearchPreviewFixtures::class)->create();
        $viewer = User::query()->where('email', 'bahamdemo-viewer@example.test')->firstOrFail();
        $this->assertSame(27, User::query()->count());
        $this->assertSame(23, app(SyntheticProfileSearch::class)->search($viewer, [])->total());
        $this->assertSame(4, DB::table('identity_verifications')->where('consent_version', 'synthetic-demo-only')->count());
        $this->assertSame(22, DB::table('member_interest_requests')->count());
        $this->assertSame(2, DB::table('synthetic_member_reports')->count());
        $this->assertDatabaseHas('member_photo_access_requests', ['requester_id' => $viewer->id, 'status' => 'approved']);
        $this->assertDatabaseHas('member_photo_access_requests', ['requester_id' => $viewer->id, 'status' => 'pending']);
        $this->actingAs($viewer)->get(route('discovery.interaction-notifications'))->assertOk()->assertViewHas('nextCursor', fn ($cursor) => is_string($cursor));
        $admin = User::query()->where('email', 'bahamdemo-admin@example.test')->firstOrFail();
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertSame('!', $admin->getRawOriginal('password'));
        $demo->setPreviewPassword('bahamdemo', 'owner-chosen-password');
        $demo->setPreviewAdminPassword('separate-admin-password');
        $this->assertTrue(Hash::check('owner-chosen-password', User::query()->where('email', 'bahamdemo-candidate01@example.test')->firstOrFail()->password));
        $this->assertTrue(Hash::check('separate-admin-password', $admin->fresh()->password));
        try {
            app(SyntheticSearchPreviewFixtures::class)->create();
            $this->fail('Expanded fixtures must not overwrite existing accounts.');
        } catch (\LogicException) {
            $this->assertSame(27, User::query()->count());
        }
    }

    public function test_expanded_candidates_inherit_a_password_chosen_before_expansion(): void
    {
        Storage::fake('local');
        $demo = app(SyntheticSearchDemo::class);
        $demo->createLocked('bahamdemo');
        $demo->setPreviewPassword('bahamdemo', 'owner-chosen-password');
        app(SyntheticSearchPreviewFixtures::class)->create();
        $candidate = User::query()->where('email', 'bahamdemo-candidate01@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('owner-chosen-password', $candidate->password));
    }
}
