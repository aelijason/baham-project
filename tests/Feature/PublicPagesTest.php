<?php

namespace Tests\Feature;

use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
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
        foreach (['/membership', '/personal-matchmaking'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('prices will be confirmed before launch')
                ->assertDontSee('PKR')
                ->assertDontSee('href="/checkout', false);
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
