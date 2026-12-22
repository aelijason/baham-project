<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberSidebarExpansionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    public function test_member_sidebar_has_the_ordered_tabs_and_secure_logout(): void
    {
        $member = User::factory()->create(['role' => Role::Member]);
        $html = $this->actingAs($member)->get('/member')->assertOk()->getContent();
        preg_match('/<aside id="dashboard-sidebar".*?<\/aside>/s', $html, $sidebar);
        $this->assertNotEmpty($sidebar);
        preg_match_all('/data-member-nav-item="([^"]+)"/', $sidebar[0], $items);
        $this->assertSame(['overview', 'my_profile', 'preferences', 'verification', 'search_profiles', 'recommended_matches', 'interest_requests', 'saved_profiles', 'profile_visitors', 'who_likes_me', 'unlocked_contacts', 'my_membership', 'personal_matchmaking', 'payments_transactions', 'notifications', 'settings', 'support'], $items[1]);
        $this->assertStringContainsString('method="POST" action="'.route('logout').'"', $sidebar[0]);
        $this->assertStringContainsString('name="_token"', $sidebar[0]);
        $this->assertStringContainsString('href="'.route('home').'"', $sidebar[0]);
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_placeholders_are_allowlisted_and_member_only(): void
    {
        $member = User::factory()->create(['role' => Role::Member]);
        foreach (config('member_navigation') as $key => $module) {
            $this->actingAs($member)->get(route('member.upcoming.'.$key))->assertOk()
                ->assertSee(__('member_navigation.'.$key))->assertSee(__('member_navigation.coming_soon'));
        }
        $this->get('/member/upcoming/not-a-real-module')->assertNotFound();
        $agent = User::factory()->create(['role' => Role::Agent]);
        $this->actingAs($agent)->get(route('member.upcoming.saved_profiles'))->assertForbidden();
        auth()->logout();
        $this->get(route('member.upcoming.saved_profiles'))->assertForbidden();
    }

    public function test_active_items_and_language_return_route(): void
    {
        $member = User::factory()->create(['role' => Role::Member, 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        foreach (['profile.edit' => 'my_profile', 'member.preferences' => 'preferences', 'settings.edit' => 'settings', 'member.security' => 'settings', 'discovery.saved-profiles' => 'saved_profiles'] as $route => $key) {
            $html = $this->actingAs($member)->get(route($route))->assertOk()->getContent();
            preg_match('/<aside id="dashboard-sidebar".*?<\/aside>/s', $html, $sidebar);
            $this->assertMatchesRegularExpression('/data-member-nav-item="'.$key.'"[^>]*aria-current="page"/', $sidebar[0]);
            $this->assertSame(1, substr_count($sidebar[0], 'aria-current="page"'));
        }
        $this->get(route('member.upcoming.saved_profiles'))->assertRedirectToRoute('discovery.saved-profiles');
        $this->post(route('locale.update'), ['locale' => 'ur', 'return_route' => 'discovery.saved-profiles'])
            ->assertRedirectToRoute('discovery.saved-profiles');
        $this->get(route('discovery.saved-profiles'))->assertOk()->assertSee(__('member_navigation.saved_profiles', [], 'ur'));
    }

    public function test_unlocked_contacts_remains_read_only_and_member_only(): void
    {
        $member = User::factory()->create(['role' => Role::Member, 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $otherMember = User::factory()->create(['role' => Role::Member, 'contact_phone' => '+12025550107']);
        $url = route('discovery.unlocked-contacts');

        $this->get($url)->assertForbidden();
        $agent = User::factory()->create(['role' => Role::Agent]);
        $this->actingAs($agent)->get($url)->assertForbidden();
        $this->actingAs($member)->get(route('member.upcoming.unlocked_contacts'))->assertRedirect($url);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee(__('unlocked_contacts.unavailable'))
            ->assertSee(route('member.identity-verification'), false)
            ->assertSee(route('discovery.interests'), false)
            ->assertDontSee($otherMember->contact_phone)
            ->assertDontSee($otherMember->email);
        $this->post(route('locale.update'), ['locale' => 'ur', 'return_route' => 'discovery.unlocked-contacts'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee(__('unlocked_contacts.unavailable', [], 'ur'));
    }
}
