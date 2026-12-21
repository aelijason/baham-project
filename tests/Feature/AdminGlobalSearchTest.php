<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Search\AdminGlobalSearch;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    public function test_search_enforces_access_and_returns_bounded_categorized_actual_results(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create(['email' => 'sample@example.test']);
        Profile::unguarded(fn () => Profile::create(['user_id' => $member->id, 'display_name' => 'Sample Person']));
        $this->postJson(route('admin.global-search'), ['q' => 'sample'])->assertForbidden();
        $this->actingAs($member)->postJson(route('admin.global-search'), ['q' => 'sample'])->assertForbidden();
        $response = $this->actingAs($admin)->postJson(route('admin.global-search'), ['q' => 'SAMPLE'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $groups = collect($response->json('groups'))->keyBy('key');
        $this->assertSame(route('admin.member', $member->id), $groups['members']['items'][0]['url']);
        $this->assertSame('Sample Person', $groups['members']['items'][0]['title']);
        $this->postJson(route('admin.global-search'), ['q' => 'm'])->assertUnprocessable();
        $this->postJson(route('admin.global-search'), ['q' => '%_'])->assertOk()->assertJsonCount(0, 'groups');
        $this->postJson(route('admin.global-search'), [])->assertOk()->assertJsonPath('groups.0.key', 'pages')->assertJsonPath('groups.0.more', false)->assertDontSee('Visit Website');
        $this->post(route('admin.global-search.results'), ['q' => 'admin', 'category' => 'pages'])->assertSessionHasErrors('category');
    }

    public function test_identity_and_reports_use_existing_gates_and_reference_links(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create();
        $target = User::factory()->create();
        $identity = DB::table('identity_verifications')->insertGetId(['user_id' => $member->id, 'method' => 'face', 'status' => 'pending', 'consented_at' => now(), 'consent_version' => 'test', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $report = DB::table('synthetic_member_reports')->insertGetId(['reporter_id' => $member->id, 'target_id' => $target->id, 'reason' => 'other', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        config(['identity.real_verification_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        $groups = collect($this->actingAs($admin)->postJson(route('admin.global-search'), ['q' => str_pad((string) $report, 2, '0', STR_PAD_LEFT)])->assertOk()->json('groups'))->keyBy('key');
        $this->assertSame(route('discovery.admin-reports.show', $report), $groups['reports']['items'][0]['url']);
        $this->assertSame(route('identity-verification.show', $identity), $groups['identity']['items'][0]['url']);
        config(['identity.real_verification_enabled' => false]);
        $groups = collect($this->postJson(route('admin.global-search'), ['q' => str_pad((string) $identity, 2, '0', STR_PAD_LEFT)])->json('groups'))->keyBy('key');
        $this->assertFalse($groups->has('identity'));
        $this->post(route('admin.global-search.results'), ['q' => '01', 'category' => 'identity'])->assertSessionHasErrors('category');
    }

    public function test_more_results_use_existing_authorized_provider_and_pagination(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        User::factory()->count(25)->sequence(fn ($sequence) => ['email' => 'matching'.$sequence->index.'@example.test'])->create();
        $groups = collect($this->actingAs($admin)->postJson(route('admin.global-search'), ['q' => 'matching'])->json('groups'))->keyBy('key');
        $this->assertCount(5, $groups['members']['items']);
        $this->assertTrue($groups['members']['more']);
        $this->post(route('admin.global-search.results'), ['q' => 'matching', 'category' => 'members', 'page' => 2])->assertOk()->assertSee('Previous')->assertDontSee('Next');
    }

    public function test_photo_result_opens_the_exact_review_even_beyond_the_first_page(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create();
        $target = (string) Str::uuid();
        for ($i = 0; $i < 10; $i++) {
            DB::table('member_profile_photos')->insert(['id' => $i === 0 ? $target : (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => 'sensitive-storage-key', 'status' => 'pending', 'created_at' => now()->addMinutes($i), 'updated_at' => now()]);
        }
        $groups = collect($this->actingAs($admin)->postJson(route('admin.global-search'), ['q' => $target])->assertOk()->assertDontSee('sensitive-storage-key')->json('groups'))->keyBy('key');
        $this->assertSame(route('admin.photos.index', ['status' => 'all', 'photo' => $target]), $groups['photos']['items'][0]['url']);
        $this->assertSame($target, $this->get($groups['photos']['items'][0]['url'])->assertOk()->viewData('selected')->id);

        config(['identity.production_admin_review_enabled' => true, 'identity.data_lifecycle_ready' => true]);
        $this->app->instance('env', 'production');
        try {
            $groups = collect(app(AdminGlobalSearch::class)->results($admin, $target))->keyBy('key');
            $this->assertFalse($groups->has('photos'));
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
