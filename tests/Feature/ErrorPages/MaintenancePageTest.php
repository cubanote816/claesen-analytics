<?php

namespace Tests\Feature\ErrorPages;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * CLA-748 — the backoffice maintenance page (resources/views/errors/503.blade.php).
 */
class MaintenancePageTest extends TestCase
{
    protected function tearDown(): void
    {
        if ($this->app && $this->app->maintenanceMode()->active()) {
            $this->app->maintenanceMode()->deactivate();
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function activateMaintenance(array $overrides = []): void
    {
        $this->app->maintenanceMode()->activate(array_merge([
            'except' => [],
            'redirect' => null,
            'retry' => null,
            'refresh' => 15,
            'secret' => null,
            'status' => 503,
            'template' => null,
        ], $overrides));
    }

    #[Test]
    public function maintenance_renders_the_branded_page_in_english(): void
    {
        $this->activateMaintenance();

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'en']);

        $response->assertStatus(503);
        $response->assertHeader('Refresh', '15');
        $response->assertSee('<html lang="en">', false);
        $response->assertSee('<title>Maintenance in progress · Claesen Backoffice</title>', false);
        $response->assertSee('Lights back on in a few minutes.');
        $response->assertSee('Check again now');
        $response->assertSee('data-seconds="15"', false);
        $response->assertSee('every 15 seconds');
        $response->assertSee('img/brand-logo-dark.png', false);
    }

    #[Test]
    public function a_dutch_browser_gets_the_dutch_maintenance_page(): void
    {
        $this->activateMaintenance();

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'nl-BE,nl;q=0.9,en;q=0.8']);

        $response->assertStatus(503);
        $response->assertSee('<html lang="nl">', false);
        $response->assertSee('Het licht gaat zo weer aan.');
        $response->assertDontSee('Lights back on in a few minutes.');
    }

    #[Test]
    public function the_countdown_falls_back_to_thirty_seconds_without_refresh(): void
    {
        $this->activateMaintenance(['refresh' => null]);

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'en']);

        $response->assertStatus(503);
        $response->assertSee('data-seconds="30"', false);
        $response->assertSee('every 30 seconds');
        $response->assertSee('<noscript><meta http-equiv="refresh" content="30"></noscript>', false);
    }

    #[Test]
    public function the_old_page_and_its_remote_assets_are_gone(): void
    {
        $this->activateMaintenance();

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'en']);

        $response->assertStatus(503);
        $response->assertDontSee('One moment');
        $response->assertDontSee('Even geduld');
        $response->assertDontSee('cdn.tailwindcss.com', false);
        $response->assertDontSee('fonts.bunny.net', false);
    }

    #[Test]
    public function the_meta_refresh_only_exists_inside_noscript(): void
    {
        $this->activateMaintenance();

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'en']);

        $response->assertStatus(503);
        $response->assertSee('<noscript><meta http-equiv="refresh" content="15"></noscript>', false);

        $withoutNoscript = preg_replace('#<noscript>.*?</noscript>#s', '', $response->getContent());
        $this->assertStringNotContainsString('http-equiv="refresh"', $withoutNoscript);
    }

    #[Test]
    public function the_started_row_shows_the_time_the_site_went_down(): void
    {
        $this->activateMaintenance();

        $response = $this->get('/cla-748-any-page', ['Accept-Language' => 'en']);

        $response->assertStatus(503);
        $response->assertSee('Started');
        $this->assertMatchesRegularExpression('#Started</span>\s*<strong>\d{2}:\d{2}</strong>#', $response->getContent());
    }

    #[Test]
    public function a_json_request_still_gets_a_json_503(): void
    {
        $this->activateMaintenance();

        $response = $this->getJson('/cla-748-any-page');

        $response->assertStatus(503);
        $response->assertHeader('Content-Type', 'application/json');
        $response->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('<html', $response->getContent());
    }
}
