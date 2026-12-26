<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Site;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Tests\TestCase;

/**
 * CLA-790 — switching the default driver to github_dispatch (env) must only move
 * Claesen: every other existing site is pinned to the signed webhook.
 */
final class PinSitePublicationDriverMigrationTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_05_120000_pin_non_claesen_sites_to_webhook_publication_driver.php');
    }

    public function test_it_pins_every_site_except_claesen_to_the_webhook_and_leaves_explicit_choices_alone(): void
    {
        $claesen = Site::query()->findOrFail(Site::claesenId());
        $bertels = $this->bertelsFixtureSite();
        $explicit = Site::factory()->create(['static_site_driver' => 'github_dispatch']);

        $this->migration()->up();

        $this->assertNull($claesen->fresh()->static_site_driver);
        $this->assertSame('webhook', $bertels->fresh()->static_site_driver);
        $this->assertSame('github_dispatch', $explicit->fresh()->static_site_driver);
    }

    public function test_down_only_clears_the_pins_it_set(): void
    {
        $bertels = $this->bertelsFixtureSite();
        $explicit = Site::factory()->create(['static_site_driver' => 'github_dispatch']);

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertNull($bertels->fresh()->static_site_driver);
        $this->assertSame('github_dispatch', $explicit->fresh()->static_site_driver);
    }
}
