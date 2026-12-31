<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\GeocodingCache;
use Modules\Performance\Models\Mirror\MirrorRelationDelivery;
use Tests\TestCase;

/**
 * CLA-900: the nightly complex sync must leave a complex "To locate" (lat/lng
 * null, nothing confirmed) when Google only answers at country level, instead
 * of pinning it on the centre of Belgium (50.503887, 4.469936).
 */
class GeocodingCountryLevelSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // GeocodingService short-circuits to null without a key (CI has none).
        config(['services.google_geocoding.key' => 'test-geocoding-key']);
    }

    private function fakeCountryLevel(): void
    {
        Http::fake([
            'maps.googleapis.com/*' => Http::response([
                'status' => 'OK',
                'results' => [
                    [
                        'formatted_address' => 'Belgium',
                        'types' => ['country', 'political'],
                        'geometry' => ['location' => ['lat' => 50.503887, 'lng' => 4.469936]],
                    ],
                ],
            ]),
        ]);
    }

    private function makeDelivery(array $overrides = []): MirrorRelationDelivery
    {
        return MirrorRelationDelivery::create(array_merge([
            'relation_id' => 800,
            'seq_nr' => 1,
            'name' => 'Terrein zonder adres',
            'street' => null,
            'city' => null,
            'zipcode' => '9999',
            'fl_active' => true,
        ], $overrides));
    }

    public function test_country_level_result_leaves_the_complex_to_locate_and_unconfirmed(): void
    {
        $this->fakeCountryLevel();
        FoClient::factory()->create(['relation_id' => 800]);
        $this->makeDelivery();

        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);

        $complex = Complex::where('relation_id', 800)->where('delivery_seq_nr', 1)->firstOrFail();
        $this->assertNull($complex->lat);
        $this->assertNull($complex->lng);
        $this->assertNull($complex->location_confirmed_at);
        $this->assertDatabaseMissing('fo_complexes', ['lat' => 50.503887, 'lng' => 4.469936]);
    }

    public function test_country_level_result_is_not_paid_for_again_on_every_nightly_run(): void
    {
        $this->fakeCountryLevel();
        FoClient::factory()->create(['relation_id' => 800]);
        $this->makeDelivery();

        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);
        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);
        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertNull(Complex::where('relation_id', 800)->firstOrFail()->lat);
    }

    public function test_after_the_production_clean_up_the_next_sync_keeps_the_complex_to_locate_without_a_paid_call(): void
    {
        // Production state after nulling lat/lng: the cache still holds the legacy
        // OK row at the centre of Belgium for the address of the complex.
        Http::fake();
        FoClient::factory()->create(['relation_id' => 800]);
        $this->makeDelivery();
        GeocodingCache::create([
            'address_hash' => sha1(mb_strtolower('9999')),
            'address' => '9999',
            'lat' => 50.503887,
            'lng' => 4.469936,
            'status' => 'OK',
        ]);

        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);
        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);

        Http::assertNothingSent();
        $complex = Complex::where('relation_id', 800)->firstOrFail();
        $this->assertNull($complex->lat);
        $this->assertNull($complex->lng);
    }

    public function test_sync_does_not_touch_a_complex_that_already_sits_on_the_country_centre(): void
    {
        // Known limit: the sync only geocodes complexes whose lat AND lng are null,
        // so rows already stored at the centre of Belgium are NOT healed by this
        // fix. They are cleaned by the one-off production step, not by the sync.
        Http::fake();
        $client = FoClient::factory()->create(['relation_id' => 800]);
        $complex = Complex::factory()->create([
            'client_id' => $client->id,
            'relation_id' => 800,
            'delivery_seq_nr' => 1,
            'lat' => 50.503887,
            'lng' => 4.469936,
        ]);
        $this->makeDelivery();

        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);

        Http::assertNothingSent();
        $complex->refresh();
        $this->assertEquals(50.503887, $complex->lat);
        $this->assertEquals(4.469936, $complex->lng);
    }
}
