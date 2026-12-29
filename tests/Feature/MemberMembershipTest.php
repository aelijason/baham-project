<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_catalog_is_member_only_and_links_to_manual_payment(): void
    {
        $member = User::factory()->create();
        $agent = User::factory()->create(['role' => Role::Agent]);

        $this->get(route('login'))->assertOk();
        $this->get(route('member.membership'))->assertForbidden();
        $this->actingAs($agent)->get(route('member.membership'))->assertForbidden();
        $this->actingAs($member)->get(route('member.membership'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Free')
            ->assertSee('Your membership starts only after an administrator verifies the payment.')
            ->assertSee(route('member.payments.checkout'))
            ->assertDontSee('Pay now');
        $this->get('/member/upcoming/my-membership')->assertRedirect(route('member.membership'));
        $this->post(route('locale.update'), ['locale' => 'ur', 'return_route' => 'member.membership'])->assertRedirect(route('member.membership'));
        $this->get(route('member.membership'))->assertOk()->assertSee('میری رکنیت');
        $this->post(route('locale.update'), ['locale' => 'en', 'return_route' => 'member.membership'])->assertRedirect(route('member.membership'));

        foreach (['overview', 'plans', 'benefits', 'compare', 'history'] as $tab) {
            $this->get(route('member.membership', ['tab' => $tab]))->assertOk();
        }

        $this->get(route('member.membership', ['tab' => 'plans']))->assertSee('PKR 1,500')->assertSee('PKR 3,000')->assertSee('PKR 4,000')
            ->assertSee('3 months: PKR 11,000')->assertDontSee('10%');
        $this->get(route('member.membership', ['tab' => 'compare']))->assertDontSee('>Planned<')->assertSee('membership-comparison-status')->assertSee('Not included');
        $this->get(route('member.membership', ['tab' => 'history']))->assertSee('Payments &amp; Transactions', false);
    }
}
