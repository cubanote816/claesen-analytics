<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;

/**
 * Records every route handed to add(), keyed by methods + domain + URI.
 *
 * RouteCollection indexes routes by method + URI, so a second route on the same
 * pair silently replaces the first one in the lookup table: the loser stays
 * out of every matcher but its handler is dead code. Wrapping add() is the only
 * place where that overwrite is still visible.
 */
final class TrackingRouteCollection extends RouteCollection
{
    /** @var array<string, list<string>> key => the signature of each registration, in order */
    private array $registrations = [];

    public function add(Route $route)
    {
        $this->registrations[self::key($route)][] = sprintf(
            '%s [%s] {%s}',
            $route->getActionName(),
            $route->getName() ?? '-',
            implode(',', $route->gatherMiddleware()),
        );

        return parent::add($route);
    }

    /**
     * Keys registered more than once with different handlers, names or middleware.
     *
     * A byte-identical repeat shadows nothing, so it is not reported: the
     * framework's own health route (`/up`) is registered once per module route
     * provider, always the same.
     *
     * @return array<string, list<string>>
     */
    public function duplicates(): array
    {
        return array_filter(
            $this->registrations,
            static fn (array $signatures): bool => count(array_unique($signatures)) > 1,
        );
    }

    public function registeredCount(): int
    {
        return count($this->registrations);
    }

    private static function key(Route $route): string
    {
        return sprintf('%s %s%s', implode('|', $route->methods()), $route->getDomain() ?? '', '/'.ltrim($route->uri(), '/'));
    }
}
