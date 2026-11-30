<?php

namespace Tests\Feature\ErrorPages;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * CLA-748 — the backoffice 404 page (resources/views/errors/404.blade.php).
 */
class NotFoundPageTest extends TestCase
{
    #[Test]
    public function a_missing_page_renders_the_branded_404_in_english(): void
    {
        $response = $this->get('/cla-748-missing-page', ['Accept-Language' => 'en']);

        $response->assertNotFound();
        $response->assertSee('<html lang="en">', false);
        $response->assertSee('<title>Page not found · Claesen Backoffice</title>', false);
        $response->assertSee('Error 404');
        $response->assertSee('Nothing to light up here.');
        $response->assertSee('Requested address');
        $response->assertSee('/cla-748-missing-page');
        $response->assertSee('Go to dashboard');
        $response->assertSee('href="'.url('/').'"', false);
        $response->assertSee('Go back');
        $response->assertSee('img/brand-logo-dark.png', false);
    }

    #[Test]
    public function a_dutch_browser_gets_the_dutch_404(): void
    {
        $response = $this->get('/cla-748-missing-page', ['Accept-Language' => 'nl-BE,nl;q=0.9,en;q=0.8']);

        $response->assertNotFound();
        $response->assertSee('<html lang="nl">', false);
        $response->assertSee('Hier valt niets te verlichten.');
        $response->assertSee('Naar het dashboard');
        $response->assertDontSee('Nothing to light up here.');
    }

    #[Test]
    public function the_old_playful_page_and_its_remote_assets_are_gone(): void
    {
        $response = $this->get('/cla-748-missing-page', ['Accept-Language' => 'en']);

        $response->assertNotFound();
        $response->assertDontSee('Short Circuit');
        $response->assertDontSee('Kortsluiting');
        $response->assertDontSee('cdn.tailwindcss.com', false);
        $response->assertDontSee('fonts.bunny.net', false);
    }

    #[Test]
    public function the_requested_path_is_html_escaped(): void
    {
        $response = $this->get('/%3Cscript%3Ealert(1)%3C%2Fscript%3E', ['Accept-Language' => 'en']);

        $response->assertNotFound();
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    #[Test]
    public function a_json_request_still_gets_a_json_404(): void
    {
        $response = $this->getJson('/cla-748-missing-page');

        $response->assertNotFound();
        $response->assertHeader('Content-Type', 'application/json');
        $response->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('<html', $response->getContent());
    }
}
