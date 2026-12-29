<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function publicPages(): array
    {
        return [
            'home' => ['/', 'Find a meaningful match with'],
            'process' => ['/how-it-works', 'One step at a time.'],
            'membership' => ['/membership', 'Room for your search.'],
            'assisted' => ['/personal-matchmaking', 'A thoughtful search, with support.'],
            'about' => ['/about', 'Built around a meaningful beginning.'],
            'faq' => ['/faq', 'Before you begin.'],
            'contact' => ['/contact', 'Official contact information will be published'],
            'safety' => ['/safety', 'Your comfort matters.'],
            'privacy' => ['/privacy', 'Policy preparation in progress.'],
            'terms' => ['/terms', 'Terms are not final.'],
            'agents' => ['/become-an-agent', 'Applications are not open yet.'],
            'login' => ['/login', 'Log In to Your Profile'],
            'registration' => ['/register', 'Create Your Free Account'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_guest_pages_render_their_content_and_shared_navigation(string $path, string $content): void
    {
        $this->get($path)->assertOk()
            ->assertSee($content)
            ->assertSee('Skip to content')
            ->assertSee('aria-controls="site-navigation"', false)
            ->assertSee('Privacy notice');

        if (! in_array($path, ['/', '/login', '/register'], true)) {
            $this->get($path)->assertDontSee('name="password"', false);
        }
    }

    public function test_home_search_respects_account_availability(): void
    {
        $this->get('/')->assertOk()->assertSee('Find Your Match')
            ->assertSee('filters shown here are not active yet')
            ->assertSee('name="password"', false);
        $this->app->instance('env', 'production');
        try {
            $this->get('/')->assertOk()->assertSee('account access are not open yet')
                ->assertDontSee('name="password"', false);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_home_navigation_and_calls_to_action_have_resolving_destinations(): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($this->get('/')->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $paths = [];
        foreach ($document->getElementsByTagName('a') as $link) {
            $href = $link->getAttribute('href');
            if (str_starts_with($href, '#') || (parse_url($href, PHP_URL_HOST) && parse_url($href, PHP_URL_HOST) !== parse_url(url('/'), PHP_URL_HOST))) {
                continue;
            }
            $paths[] = parse_url($href, PHP_URL_PATH) ?: '/';
        }

        foreach (array_unique($paths) as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_preview_pages_do_not_accept_personal_data_submissions(): void
    {
        foreach (['/contact', '/become-an-agent'] as $path) {
            $this->get($path)->assertDontSee('action="'.url($path).'"', false);
            $this->post($path, ['email' => 'synthetic@example.test'])->assertStatus(405);
        }
    }

    public function test_package_previews_do_not_publish_unapproved_prices_or_checkout_actions(): void
    {
        // Personal matchmaking prices are still unapproved. Membership prices were approved (config/membership.php)
        // and are published at the owner's request; see the membership tests below.
        $this->get('/personal-matchmaking')->assertOk()
            ->assertSee('prices will be confirmed before launch')
            ->assertDontSee('PKR')
            ->assertDontSee('href="/checkout', false);
    }

    public function test_membership_and_home_publish_the_approved_plan_prices_from_the_catalog(): void
    {
        config(['membership.plans.basic.monthly_pkr' => 1234]);
        foreach (['/membership', '/'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('PKR 1,234')->assertSee('PKR 3,000')->assertSee('PKR 4,000')
                ->assertSee(__('member_membership.features.anonymous_browsing'))
                ->assertDontSee('Pricing to be confirmed')->assertDontSee('Details to be confirmed')
                ->assertDontSee('href="/checkout', false);
        }
        $this->get('/membership')->assertSee('3 months')->assertSee('PKR 11,000')->assertSee('PKR 35,000');
        $this->get('/')->assertSee('Everything in Standard, plus:');
    }

    public function test_plan_buttons_lead_guests_to_registration_and_members_to_checkout(): void
    {
        $this->get('/membership')->assertSee('Join to choose Premium')->assertSee('href="'.route('register').'"', false)
            ->assertDontSee(route('member.payments.checkout', ['plan' => 'premium']));

        $member = User::factory()->create(['role' => Role::Member, 'email_verified_at' => now()]);
        foreach (['/membership', '/'] as $path) {
            $this->actingAs($member)->get($path)->assertOk()
                ->assertSee('href="'.e(route('member.payments.checkout', ['plan' => 'premium'])).'"', false)
                ->assertSee('Choose Premium')->assertSee('Included with every account');
        }

        $admin = User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]);
        $this->actingAs($admin)->get('/membership')->assertOk()->assertDontSee('Choose Premium')->assertDontSee('Join to choose');
    }

    public function test_plan_prices_stay_visible_but_cannot_be_bought_while_payments_are_closed(): void
    {
        $this->app->instance('env', 'production');
        config(['payments.manual_enabled' => false]);
        try {
            foreach (['/membership', '/'] as $path) {
                $this->get($path)->assertOk()->assertSee('PKR 4,000')->assertSee('Not available for purchase yet')
                    ->assertDontSee('Join to choose')->assertDontSee('/member/payments/checkout');
            }
            $this->get('/membership')->assertSee('Purchases are not open yet.');
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_faq_uses_native_accessible_disclosures(): void
    {
        $this->get('/faq')->assertOk()
            ->assertSee('<details>', false)
            ->assertSee('<summary>', false)
            ->assertSee('Does Baham guarantee a marriage?');
    }

    public function test_missing_page_uses_the_shared_error_layout(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Return to home');
    }

    public function test_closed_server_account_pages_show_availability_without_enabling_submissions(): void
    {
        $this->app->instance('env', 'production');
        try {
            $this->get('/login')->assertOk()->assertSee('Member login is not available yet.')->assertDontSee('name="password"', false);
            $this->get('/register')->assertOk()->assertSee('Registration is not open yet.')->assertDontSee('name="password"', false);
            $token = 'server-review-csrf-token';
            $this->withSession(['_token' => $token])->post('/login', ['_token' => $token])->assertStatus(503);
            $this->withSession(['_token' => $token])->post('/register', ['_token' => $token])->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_whatsapp_contact_requires_a_valid_number_and_back_to_top_is_available(): void
    {
        config(['services.whatsapp.number' => '923070891304']);
        $this->get('/')->assertOk()->assertSee('href="#top"', false)->assertSee('https://wa.me/923070891304')->assertSee('noopener noreferrer');
        config(['services.whatsapp.number' => 'invalid-number']);
        $this->get('/')->assertOk()->assertDontSee('https://wa.me/');
    }

    public function test_homepage_labels_fictional_stories_and_keeps_unavailable_discovery_hidden(): void
    {
        $this->get('/')->assertOk()->assertSee('These fictional examples')->assertSee('not customer stories')
            ->assertSee('Registration and verification are not open yet.')
            ->assertSee('images/brand/logo-dark.png')->assertSee('images/brand/favicon.png')
            ->assertDontSee('Search Profiles')->assertDontSee('Meet Verified Members');
    }
}
