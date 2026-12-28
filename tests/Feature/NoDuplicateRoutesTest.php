<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\TrackingRouteCollection;
use Tests\TestCase;

/**
 * CLA-887: no two routes may register the same methods + domain + URI.
 *
 * Laravel does not complain about it: the later registration replaces the
 * earlier one in the method + URI lookup, so the loser is dead code and which
 * handler wins depends on provider order (GET /api/v1/me answered Safety's
 * hardcoded `permissions: []` over Core's ProfileController for months).
 */
final class NoDuplicateRoutesTest extends TestCase
{
    private ?TrackingRouteCollection $tracker = null;

    /**
     * Boots the application with a recording collection already in place, before
     * any provider registers its routes.
     */
    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';

        $this->tracker = new TrackingRouteCollection;
        $app->booting(fn () => $app->make('router')->setRoutes($this->tracker));

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_no_route_is_registered_twice(): void
    {
        $this->assertInstanceOf(TrackingRouteCollection::class, $this->tracker);
        $this->assertGreaterThan(
            100,
            $this->tracker->registeredCount(),
            'The recording collection saw almost no routes; the swap happened too late.',
        );

        $lines = [];
        foreach ($this->tracker->duplicates() as $key => $actions) {
            $lines[] = $key.' => '.implode(' | ', $actions);
        }

        $this->assertSame([], $lines, "Routes registered more than once (the last one wins, the others are dead):\n".implode("\n", $lines));
    }
}
