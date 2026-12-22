<?php

declare(strict_types=1);

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * KNX-77 S10: docs/api/magazijn-v1-openapi.yaml must stay truthful. Every documented
 * path+method is a registered api/v1/magazijn route, and every registered one is documented.
 */
final class OpenApiContractTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = 'api/v1/magazijn';

    /** @return array<string, mixed> */
    private function spec(): array
    {
        return Yaml::parseFile(base_path('docs/api/magazijn-v1-openapi.yaml'));
    }

    private function normalize(string $uri): string
    {
        return preg_replace('/\{[^}]+\}/', '{param}', ltrim($uri, '/'));
    }

    /** @return list<string> */
    private function documented(): array
    {
        $documented = [];
        foreach ($this->spec()['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $documented[] = strtoupper($method).' '.$this->normalize(self::PREFIX.$path);
            }
        }
        sort($documented);

        return $documented;
    }

    /** @return list<string> */
    private function registered(): array
    {
        $registered = collect(Route::getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), self::PREFIX))
            ->flatMap(fn ($route) => collect($route->methods())
                ->reject(fn ($m) => $m === 'HEAD')
                ->map(fn ($m) => $m.' '.$this->normalize($route->uri())))
            ->unique()->values()->all();
        sort($registered);

        return $registered;
    }

    public function test_every_documented_path_is_a_real_registered_route(): void
    {
        $this->assertSame([], array_values(array_diff($this->documented(), $this->registered())), 'Documented but not registered.');
    }

    public function test_every_registered_magazijn_route_is_documented(): void
    {
        $this->assertNotSame([], $this->registered());
        $this->assertSame([], array_values(array_diff($this->registered(), $this->documented())), 'Registered but not documented.');
    }

    public function test_the_spec_is_openapi_3_0_3_with_the_magazijn_server(): void
    {
        $spec = $this->spec();
        $this->assertSame('3.0.3', $spec['openapi']);
        $this->assertSame('/api/v1/magazijn', $spec['servers'][0]['url']);
    }
}
