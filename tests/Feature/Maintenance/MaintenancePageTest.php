<?php

declare(strict_types=1);

namespace Tests\Feature\Maintenance;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CLA-868 T1 (S3-S5): the 503 page takes the brand of the request and needs no database,
 * and both panels reload the page when a Livewire request meets that 503.
 */
final class MaintenancePageTest extends TestCase
{
    private const HOOK = 'data-maintenance-reload';

    protected function tearDown(): void
    {
        if ($this->app->maintenanceMode()->active()) {
            $this->app->maintenanceMode()->deactivate();
        }

        parent::tearDown();
    }

    private function down(): void
    {
        $this->app->maintenanceMode()->activate(['refresh' => 15, 'retry' => null, 'status' => 503]);
    }

    public function test_bertels_path_shows_the_bertels_brand(): void
    {
        $this->down();

        $response = $this->get('/bertels/users');

        $response->assertStatus(503);
        $response->assertSee('img/bertels-brand-logo-dark.png', false);
        $response->assertSee('alt="Electro Bertels"', false);
        $response->assertDontSee('img/brand-logo-dark.png', false);
        $response->assertDontSee('Claesen Verlichting"', false);
    }

    public function test_root_path_keeps_the_claesen_brand(): void
    {
        $this->down();

        $response = $this->get('/');

        $response->assertStatus(503);
        $response->assertSee('img/brand-logo-dark.png', false);
        $response->assertSee('alt="Claesen Verlichting"', false);
        $response->assertDontSee('bertels-brand-logo-dark.png', false);
    }

    public function test_livewire_request_from_a_bertels_page_shows_the_bertels_brand(): void
    {
        $this->down();

        $response = $this->post('/livewire/update', [], ['Referer' => 'http://localhost/bertels/users/create']);

        $response->assertStatus(503);
        $response->assertSee('img/bertels-brand-logo-dark.png', false);
        $response->assertDontSee('img/brand-logo-dark.png', false);
    }

    public function test_livewire_request_from_a_claesen_page_keeps_the_claesen_brand(): void
    {
        $this->down();

        $response = $this->post('/livewire/update', [], ['Referer' => 'http://localhost/admin/users']);

        $response->assertStatus(503);
        $response->assertSee('img/brand-logo-dark.png', false);
        $response->assertDontSee('bertels-brand-logo-dark.png', false);
    }

    public function test_the_page_keeps_its_refresh_behaviour(): void
    {
        $this->down();

        $response = $this->get('/bertels/users');

        $response->assertStatus(503);
        $response->assertHeader('Refresh', '15');
        $response->assertSee('data-seconds="15"', false);
        $response->assertSee('Lights back on in a few minutes.');
    }

    public function test_rendering_the_503_page_runs_no_database_query(): void
    {
        $this->down();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get('/bertels/users')->assertStatus(503);
        $this->get('/')->assertStatus(503);

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_both_panels_carry_the_livewire_reload_hook_once(): void
    {
        foreach (['admin', 'bertels'] as $id) {
            $panel = Filament::getPanel($id);
            $html = $this->withoutVite()->get($panel->getLoginUrl())->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, self::HOOK), "panel {$id}");
            $this->assertStringContainsString('status === 503', $html);
            $this->assertStringContainsString('window.location.reload()', $html);
        }
    }
}
