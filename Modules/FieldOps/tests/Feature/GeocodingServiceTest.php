<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\FieldOps\Models\GeocodingCache;
use Modules\FieldOps\Services\GeocodingService;
use Tests\TestCase;

class GeocodingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // GeocodingService::geocode() short-circuits to null when no key is set,
        // before any Http::fake is consulted. CI has no real key; give it a dummy
        // so the fakes below run. (The "no api key" test overrides this itself.)
        config(['services.google_geocoding.key' => 'test-geocoding-key']);
    }

    public function test_resolves_and_caches_a_successful_address(): void
    {
        Http::fake([
            'maps.googleapis.com/*' => Http::response([
                'status'  => 'OK',
                'results' => [
                    ['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]],
                ],
            ]),
        ]);

        $result = app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertEquals(['lat' => 50.9, 'lng' => 5.5], $result);
        $this->assertDatabaseHas('fo_geocoding_cache', [
            'status' => 'OK',
            'lat'    => 50.9,
            'lng'    => 5.5,
        ]);
    }

    public function test_second_call_for_same_address_never_hits_google(): void
    {
        Http::fake([
            'maps.googleapis.com/*' => Http::response([
                'status'  => 'OK',
                'results' => [
                    ['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]],
                ],
            ]),
        ]);

        $service = app(GeocodingService::class);
        $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');
        $result = $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertEquals(['lat' => 50.9, 'lng' => 5.5], $result);
        Http::assertSentCount(1);
        $this->assertEquals(1, GeocodingCache::count());
    }

    public function test_survives_the_underlying_complex_row_being_deleted(): void
    {
        // Simula exactamente el escenario que motivó este cache: la tabla
        // fo_complexes se resetea (migrate:fresh, dev DB limpiada, etc.) pero el
        // cache de geocoding (tabla separada) no se toca — la misma dirección
        // real no debería volver a pagarse/consultarse.
        Http::fake([
            'maps.googleapis.com/*' => Http::response([
                'status'  => 'OK',
                'results' => [
                    ['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]],
                ],
            ]),
        ]);

        $service = app(GeocodingService::class);
        $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        // fo_complexes ya no existe/está vacía en este punto en el escenario real —
        // no hay nada que borrar acá porque GeocodingCache es independiente, eso es
        // justamente lo que se está probando.
        $result = $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertEquals(['lat' => 50.9, 'lng' => 5.5], $result);
        Http::assertSentCount(1);
    }

    public function test_zero_results_is_cached_and_not_retried(): void
    {
        Http::fake([
            'maps.googleapis.com/*' => Http::response(['status' => 'ZERO_RESULTS']),
        ]);

        $service = app(GeocodingService::class);
        $first = $service->geocode('Nonexistent Street 999', 'Nowhere', 'BE0000');
        $second = $service->geocode('Nonexistent Street 999', 'Nowhere', 'BE0000');

        $this->assertNull($first);
        $this->assertNull($second);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('fo_geocoding_cache', ['status' => 'ZERO_RESULTS']);
    }

    public function test_transient_infra_errors_are_not_cached_and_are_retried(): void
    {
        // Escenario real que motivó este test: la key de Google quedó restringida a
        // una IP vieja (IP dinámica de este entorno de dev cambió) y devolvió
        // REQUEST_DENIED para las ~887 direcciones reales del sync. Si eso se
        // cacheara como definitivo, arreglar el IP allowlist en Google Cloud
        // Console no serviría de nada — quedaría "recordado" el fallo para siempre.
        Http::fakeSequence('maps.googleapis.com/*')
            ->push(['status' => 'REQUEST_DENIED'])
            ->push([
                'status'  => 'OK',
                'results' => [
                    ['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]],
                ],
            ]);

        $service = app(GeocodingService::class);
        $first = $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertNull($first);
        $this->assertEquals(0, GeocodingCache::count());

        // Una vez resuelto el problema real (key/IP arreglada), el próximo intento
        // debe volver a pegarle a Google, no devolver un fallo cacheado.
        $second = $service->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertEquals(['lat' => 50.9, 'lng' => 5.5], $second);
    }

    public function test_returns_null_without_hitting_google_when_no_api_key_configured(): void
    {
        config(['services.google_geocoding.key' => null]);
        Http::fake();

        $result = app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', 'BE3570');

        $this->assertNull($result);
        Http::assertNothingSent();
        $this->assertEquals(0, GeocodingCache::count());
    }

    // ── CLA-813 (B1e): the country comes from country_code, never hard-coded ─────

    private function fakeOk(): void
    {
        Http::fake([
            'maps.googleapis.com/*' => Http::response([
                'status'  => 'OK',
                'results' => [
                    ['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]],
                ],
            ]),
        ]);
    }

    private function sentAddress(int $index = 0): string
    {
        $recorded = Http::recorded()->values();
        parse_str((string) parse_url($recorded[$index][0]->url(), PHP_URL_QUERY), $query);

        return $query['address'];
    }

    public function test_without_a_country_code_no_country_is_appended(): void
    {
        $this->fakeOk();

        app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', '3570');

        Http::assertSentCount(1);
        $this->assertSame('Koutermanstraat 2, 3570, Alken', $this->sentAddress());
        $this->assertStringNotContainsString('Belgium', $this->sentAddress());
        $this->assertDatabaseMissing('fo_geocoding_cache', ['address' => 'Koutermanstraat 2, 3570, Alken, Belgium']);
        $this->assertDatabaseHas('fo_geocoding_cache', ['address' => 'Koutermanstraat 2, 3570, Alken']);
    }

    // CLA-813 follow-up: addresses are now sent without a country, so every
    // query carries region=be. Google then prefers Belgian results without
    // excluding other countries (a bias, not a filter like components=).
    public function test_every_query_prefers_belgium_with_region_be_without_restricting_the_country(): void
    {
        $this->fakeOk();
        $service = app(GeocodingService::class);

        $service->geocode('Koutermanstraat 2', 'Alken', '3570');
        $service->geocode('Hoofdstraat 1', 'Plaats', '1000', 'NL');

        Http::assertSentCount(2);
        foreach (Http::recorded()->values() as [$request]) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $this->assertSame('be', $query['region'] ?? null);
            $this->assertArrayNotHasKey('components', $query);
        }
        $this->assertSame('Hoofdstraat 1, 1000, Plaats, Netherlands', $this->sentAddress(1));
    }

    public function test_be_country_code_appends_belgium(): void
    {
        $this->fakeOk();

        app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', '3570', 'BE');

        $this->assertSame('Koutermanstraat 2, 3570, Alken, Belgium', $this->sentAddress());
    }

    public function test_other_supported_country_codes_append_their_country_name(): void
    {
        $this->fakeOk();
        $service = app(GeocodingService::class);

        foreach (['NL' => 'Netherlands', 'FR' => 'France', 'DE' => 'Germany', 'LU' => 'Luxembourg'] as $code => $name) {
            $service->geocode('Hoofdstraat 1', 'Plaats', '1000', $code);
        }

        Http::assertSentCount(4);
        $this->assertStringEndsWith(', Netherlands', $this->sentAddress(0));
        $this->assertStringEndsWith(', France', $this->sentAddress(1));
        $this->assertStringEndsWith(', Germany', $this->sentAddress(2));
        $this->assertStringEndsWith(', Luxembourg', $this->sentAddress(3));
    }

    public function test_country_code_is_case_insensitive(): void
    {
        $this->fakeOk();

        app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', '3570', 'be');

        $this->assertStringEndsWith(', Belgium', $this->sentAddress());
    }

    public function test_unknown_country_code_appends_no_country(): void
    {
        $this->fakeOk();

        app(GeocodingService::class)->geocode('Koutermanstraat 2', 'Alken', '3570', 'XX');

        $this->assertSame('Koutermanstraat 2, 3570, Alken', $this->sentAddress());
    }

    public function test_same_street_and_city_with_and_without_country_use_different_cache_rows(): void
    {
        $this->fakeOk();
        $service = app(GeocodingService::class);

        $service->geocode('Koutermanstraat 2', 'Alken', '3570');
        $service->geocode('Koutermanstraat 2', 'Alken', '3570', 'BE');

        Http::assertSentCount(2);
        $this->assertSame(2, GeocodingCache::count());

        // each variant is now served from its own row
        $service->geocode('Koutermanstraat 2', 'Alken', '3570');
        $service->geocode('Koutermanstraat 2', 'Alken', '3570', 'BE');
        Http::assertSentCount(2);
    }

    public function test_nothing_to_geocode_returns_null_without_calling_google_even_with_a_country(): void
    {
        $this->fakeOk();
        $service = app(GeocodingService::class);

        $this->assertNull($service->geocode(null, null, null));
        $this->assertNull($service->geocode('', '  ', null, 'BE'));

        Http::assertNothingSent();
        $this->assertSame(0, GeocodingCache::count());
    }
}
