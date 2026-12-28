<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Unit;

use Modules\Core\Services\Auth\LoginAppResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-888: the login app registry (`core.login_apps`) turns what a client sends (an alias such as
 * "Claesen-Safety") and where it is served from (an origin) into a stable app KEY, and a key into a
 * label a person can read.
 */
final class LoginAppResolverTest extends TestCase
{
    private const LIGHTATLAS = 'https://service.claesen-verlichting.be/';

    private const SAFETY = 'https://lightcoral-whale-907350.hostingersite.com/safety/';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        config([
            'fieldops.field_app_url' => self::LIGHTATLAS,
            'fieldops.safety_app_url' => self::SAFETY,
            'fieldops.client_portal_url' => 'https://portal.claesen-verlichting.be',
            'core.magazijn_app_urls' => ['http://localhost:5176/', 'https://magazijn.claesen-verlichting.be/'],
        ]);
    }

    private function resolver(): LoginAppResolver
    {
        return app(LoginAppResolver::class);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function aliases(): array
    {
        return [
            'LightAtlas' => ['LightAtlas', 'lightatlas'],
            'lowercase lightatlas' => ['lightatlas', 'lightatlas'],
            'Claesen-FieldOps is the Sport app' => ['Claesen-FieldOps', 'sport'],
            'Claesen-Sport' => ['Claesen-Sport', 'sport'],
            'sport' => ['sport', 'sport'],
            'Claesen-Safety' => ['Claesen-Safety', 'safety'],
            'safety' => ['safety', 'safety'],
            'client_portal' => ['client_portal', 'client_portal'],
            'Electro-Bertels-Magazijn' => ['Electro-Bertels-Magazijn', 'magazijn'],
            'kantoor' => ['kantoor', 'kantoor'],
            'veld' => ['veld', 'veld'],
            'backoffice' => ['backoffice', 'backoffice'],
            'api' => ['api', 'api'],
            'case and surrounding spaces do not matter' => ['  claesen-safety ', 'safety'],
        ];
    }

    #[DataProvider('aliases')]
    public function test_a_known_alias_resolves_to_its_app_key(string $alias, string $key): void
    {
        $this->assertSame($key, $this->resolver()->fromAlias($alias));
    }

    public function test_an_unknown_missing_or_empty_alias_resolves_to_nothing(): void
    {
        $this->assertNull($this->resolver()->fromAlias('Some-Other-App'));
        $this->assertNull($this->resolver()->fromAlias('frontend'));
        // Legacy `fieldops` came from URL paths of the old app, not proven to be LightAtlas: no key.
        $this->assertNull($this->resolver()->fromAlias('fieldops'));
        $this->assertNull($this->resolver()->fromAlias('   '));
        $this->assertNull($this->resolver()->fromAlias(null));
    }

    public function test_the_legacy_fieldops_value_is_displayed_verbatim(): void
    {
        $this->assertSame('fieldops', $this->resolver()->label('fieldops'));
    }

    public function test_an_origin_resolves_to_the_app_served_from_it(): void
    {
        $this->assertSame('lightatlas', $this->resolver()->fromOrigin('https://service.claesen-verlichting.be/'));
        $this->assertSame('lightatlas', $this->resolver()->fromOrigin('https://service.claesen-verlichting.be/app/tasks?x=1'));
        $this->assertSame('client_portal', $this->resolver()->fromOrigin('https://portal.claesen-verlichting.be/requests'));
        $this->assertSame('magazijn', $this->resolver()->fromOrigin('https://magazijn.claesen-verlichting.be/orders'));
        $this->assertSame('magazijn', $this->resolver()->fromOrigin('http://localhost:5176/'));
        $this->assertSame('kantoor', $this->resolver()->fromOrigin('https://kantoor.electrobertels.be/'));
        $this->assertSame('veld', $this->resolver()->fromOrigin('https://veld.electrobertels.be/'));
    }

    public function test_an_origin_matches_on_scheme_host_and_port_only(): void
    {
        $this->assertNull($this->resolver()->fromOrigin('http://service.claesen-verlichting.be/'), 'other scheme');
        $this->assertNull($this->resolver()->fromOrigin('https://service.claesen-verlichting.be:8443/'), 'other port');
        $this->assertNull($this->resolver()->fromOrigin('https://evil.example/'), 'unknown host');
        $this->assertNull($this->resolver()->fromOrigin('not a url'));
        $this->assertNull($this->resolver()->fromOrigin(''));
        $this->assertNull($this->resolver()->fromOrigin(null));
    }

    public function test_an_origin_listed_with_a_path_needs_that_path(): void
    {
        $this->assertSame('safety', $this->resolver()->fromOrigin(self::SAFETY));
        $this->assertSame('safety', $this->resolver()->fromOrigin('https://lightcoral-whale-907350.hostingersite.com/safety/inspections/1'));
        $this->assertNull($this->resolver()->fromOrigin('https://lightcoral-whale-907350.hostingersite.com/'));
        $this->assertNull($this->resolver()->fromOrigin('https://lightcoral-whale-907350.hostingersite.com/safetyfoo/'));
    }

    public function test_the_deploy_configured_origins_are_read_when_resolving(): void
    {
        config(['fieldops.field_app_url' => 'https://lightatlas.other.example/']);

        $this->assertSame('lightatlas', $this->resolver()->fromOrigin('https://lightatlas.other.example/app'));

        config(['core.magazijn_app_urls' => []]);

        $this->assertNull($this->resolver()->fromOrigin('https://magazijn.claesen-verlichting.be/'));
    }

    public function test_empty_environment_entries_are_dropped_from_the_registry(): void
    {
        foreach ((array) config('core.login_apps') as $key => $app) {
            foreach ((array) ($app['origins'] ?? []) as $origin) {
                $this->assertNotSame('', trim((string) $origin), "empty origin in {$key}");
            }
        }

        $this->assertNull($this->resolver()->fromOrigin(''));
    }

    public function test_an_origin_shared_by_two_apps_is_told_apart_by_the_alias(): void
    {
        // LightAtlas and Sport are served from the same origin: only the alias can say which one it is.
        $this->assertSame('lightatlas', $this->resolver()->resolve('LightAtlas', self::LIGHTATLAS));
        $this->assertSame('sport', $this->resolver()->resolve('Claesen-FieldOps', self::LIGHTATLAS));
        $this->assertSame('lightatlas', $this->resolver()->resolve('frontend', self::LIGHTATLAS));
    }

    public function test_resolve_prefers_the_alias_then_the_origin_then_the_raw_value(): void
    {
        $this->assertSame('safety', $this->resolver()->resolve('Claesen-Safety', self::LIGHTATLAS), 'alias beats origin');
        $this->assertSame('safety', $this->resolver()->resolve(null, self::SAFETY), 'origin when there is no alias');
        $this->assertSame('Some-Other-App', $this->resolver()->resolve('Some-Other-App', 'https://evil.example/'), 'raw value kept');
        $this->assertSame('lightatlas', $this->resolver()->resolve('Some-Other-App', self::LIGHTATLAS), 'origin beats an unknown raw value');
        $this->assertSame('frontend', $this->resolver()->resolve(null, null));
        $this->assertSame('frontend', $this->resolver()->resolve('', 'https://evil.example/'));
        $this->assertSame('frontend', $this->resolver()->resolve('frontend', null));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function enLabels(): array
    {
        return [
            'lightatlas' => ['lightatlas', 'LightAtlas'],
            'sport' => ['sport', 'Sport (legacy)'],
            'safety' => ['safety', 'Safety'],
            'client_portal' => ['client_portal', 'Client portal'],
            'magazijn' => ['magazijn', 'Magazijn'],
            'kantoor' => ['kantoor', 'Kantoor'],
            'veld' => ['veld', 'Veld'],
            'backoffice' => ['backoffice', 'Backoffice'],
            'api' => ['api', 'API'],
        ];
    }

    #[DataProvider('enLabels')]
    public function test_a_key_has_a_readable_label(string $key, string $label): void
    {
        $this->assertSame($label, $this->resolver()->label($key));
    }

    public function test_the_label_is_translated(): void
    {
        app()->setLocale('nl');

        $this->assertSame('Klantenportaal', $this->resolver()->label('client_portal'));
        $this->assertSame('Web-app (niet geïdentificeerd)', $this->resolver()->label('frontend'));
    }

    public function test_the_legacy_frontend_value_is_shown_as_an_unidentified_web_app(): void
    {
        $this->assertSame('Web app (unidentified)', $this->resolver()->label('frontend'));
    }

    public function test_a_missing_source_is_shown_as_unknown(): void
    {
        $this->assertSame('Unknown', $this->resolver()->label(null));
        $this->assertSame('Unknown', $this->resolver()->label(''));
        $this->assertSame('Unknown', $this->resolver()->label('unknown'));
    }

    public function test_an_unknown_raw_string_is_shown_verbatim(): void
    {
        $this->assertSame('Claesen-Sport-updateing', $this->resolver()->label('Claesen-Sport-updateing'));
        $this->assertSame('iPhone 12', $this->resolver()->label('iPhone 12'));
    }

    public function test_a_legacy_alias_stored_before_the_registry_is_shown_by_its_app_label(): void
    {
        $this->assertSame('Safety', $this->resolver()->label('Claesen-Safety'));
    }
}
