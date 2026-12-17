<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SyntheticPreviewNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_obsolete_manual_search_demo_commands_are_not_registered(): void
    {
        foreach (['baham:search-demo', 'baham:search-demo-password', 'baham:search-demo-admin-password', 'baham:search-preview-fixtures'] as $name) {
            $this->assertArrayNotHasKey($name, Artisan::all());
        }
    }

    public function test_authorized_synthetic_member_sees_search_link_and_real_search(): void
    {
        $member = User::factory()->create(['email' => 'preview@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'password' => 'synthetic-password-123']);
        $this->post('/login', ['email' => $member->email, 'password' => 'synthetic-password-123'])->assertRedirect(route('member.home'));
        $this->get(route('member.home'))->assertOk()->assertSee('data-member-nav-item="search_profiles" href="'.route('discovery.search').'"', false);
        $this->get(route('discovery.search'))->assertOk()->assertDontSee('Only eligible members who have chosen to be discoverable appear in search.')
            ->assertSee('Your profile is not yet discoverable')
            ->assertSee('Your own profile is not included.')
            ->assertSee('href="'.route('profile.edit').'#profile-section-', false);
    }

    public function test_normal_members_can_access_search_without_preview(): void
    {
        $real = User::factory()->create(['email' => 'member@example.com', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $this->actingAs($real)->get(route('member.home'))->assertOk()->assertSee('data-member-nav-item="search_profiles" href="'.route('discovery.search').'"', false);
        $this->get(route('discovery.search'))->assertOk();
        $synthetic = User::factory()->create(['email' => 'member@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        config(['mail.default' => 'smtp', 'identity.accounts_enabled' => true, 'identity.preview_enabled' => false]);
        $this->actingAs($synthetic)->get(route('member.home'))->assertOk()->assertSee('data-member-nav-item="search_profiles" href="'.route('discovery.search').'"', false);
        $this->get(route('discovery.search'))->assertOk();
    }

    public function test_underage_synthetic_member_does_not_receive_preview_link(): void
    {
        $member = User::factory()->create(['email' => 'minor@example.test', 'birth_date' => '2015-01-01', 'adult_declared_at' => now()]);
        $this->actingAs($member)->get(route('member.home'))->assertOk()->assertSee('data-member-nav-item="search_profiles" href="'.route('discovery.search').'"', false);
        $this->get(route('discovery.search'))->assertForbidden();
    }
}
