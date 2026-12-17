<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticDiscoveryPageTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    public function test_page_displays_ranked_fictional_results_filters_and_paginates(): void
    {
        $this->actingAs($this->member())->get('/member/discovery-preview')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('profiles are fictional')
            ->assertSeeInOrder(['Example Ayla', 'Example Noor'])->assertSee('Page 1 of 2')->assertSee('Next');
        $this->get('/member/discovery-preview?page=2')->assertOk()->assertSee('Page 2 of 2')->assertSee('Previous');
        $this->get('/member/discovery-preview?name=Ayla')->assertOk()->assertSee('Example Ayla')->assertDontSee('Example Noor');
        $this->get('/member/discovery-preview?age_min=33')->assertOk()->assertSee('Example Mina')->assertDontSee('Example Ayla');
        $this->get('/member/discovery-preview?age_max=26')->assertOk()->assertSee('Example Ayla')->assertSee('Example Noor');
        $this->get('/member/discovery-preview?name=not-a-profile')->assertOk()->assertSee('No example profiles match these filters.');
        $this->get('/member/discovery-preview?age_min=40&age_max=20')->assertSessionHasErrors('age_max');
        $this->get('/member')->assertSee('Explore example profiles');
    }

    public function test_exclusions_and_foreign_fixture_groups_do_not_leak(): void
    {
        $viewer = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-viewer')->value('id');
        $ayla = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $noor = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-7')->value('id');
        DB::table('discovery_fixture_blocks')->insert(['blocker_id' => $ayla, 'blocked_id' => $viewer]);
        DB::table('discovery_fixtures')->where('id', $noor)->update(['visible' => false]);
        DB::table('discovery_fixtures')->insert(['display_name' => 'Secret other group', 'age' => 25, 'gender' => 'B', 'preferred_gender' => 'A', 'age_min' => 18, 'age_max' => 60, 'visible' => true, 'active' => true, 'approved_fixture' => true, 'fixture_group' => 'other']);
        $this->actingAs($this->member())->get('/member/discovery-preview')->assertOk()
            ->assertDontSee('Example Ayla')->assertDontSee('Example Noor')->assertDontSee('Secret other group')
            ->assertDontSee('preferred_gender')->assertDontSee('fixture_key');
    }

    public function test_access_is_restricted_and_urdu_switch_remains_on_page(): void
    {
        $this->get('/member/discovery-preview')->assertForbidden();
        $this->actingAs($this->member(['role' => Role::Agent]))->get('/member/discovery-preview')->assertForbidden();
        $this->actingAs($this->member(['email_verified_at' => null]))->get('/member/discovery-preview')->assertRedirect(route('verification.notice'));
        $this->actingAs($this->member(['email' => 'real-address@gmail.com']))->get('/member/discovery-preview')->assertForbidden();
        $this->actingAs($this->member())->post('/language', ['locale' => 'ur', 'return_route' => 'discovery.preview'])->assertRedirect(route('discovery.preview'));
        $this->get('/member/discovery-preview')->assertOk()->assertSee('مثالی پروفائل دیکھیں')->assertSee('dir="rtl"', false);
        config(['synthetic_verification.enabled' => false]);
        $this->get('/member/discovery-preview')->assertForbidden();
    }
}
