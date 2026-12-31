<?php

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\FieldOps\Models\GeocodingCache;

class GeocodingService
{
    private const ENDPOINT = 'https://maps.googleapis.com/maps/api/geocode/json';

    // Estados de Google que son un veredicto real y definitivo sobre la
    // dirección en sí — seguros de cachear para siempre. Cualquier otro status
    // (REQUEST_DENIED, OVER_QUERY_LIMIT, OVER_DAILY_LIMIT, UNKNOWN_ERROR, o una
    // excepción de red) es un problema transitorio/de infraestructura (key mal
    // configurada, IP no autorizada, cuota agotada, etc.) — cachearlo sería
    // "recordar" el fallo para siempre y nunca más reintentar esa dirección aunque
    // se arregle la causa real.
    private const FINAL_STATUSES = ['OK', 'ZERO_RESULTS', self::COUNTRY_LEVEL];

    /**
     * CLA-900: Google answers an address with no street and no city (e.g. just
     * "9999") with the whole country: a result typed `country`, located at the
     * country's centre (Belgium: 50.503887, 4.469936). That is not a location of
     * the complex, so it is never returned as a coordinate. It is cached under
     * this status, without coordinates, so the nightly sync does not pay Google
     * again for the same address. Region level (`administrative_area_level_1`)
     * is deliberately not rejected here.
     */
    private const COUNTRY_LEVEL = 'COUNTRY_LEVEL';

    /**
     * Centre of Belgium as Google returns it for "Belgium". Cache rows written
     * before CLA-900 hold no result type, so this point identifies the
     * country-level rows among them.
     */
    private const BELGIUM_CENTRE = ['lat' => 50.503887, 'lng' => 4.469936];

    /**
     * CLA-813 (LightAtlas B1e): ISO 3166-1 alpha-2 codes we can name in the
     * query. Unknown codes add no country rather than a wrong one.
     */
    private const COUNTRY_NAMES = [
        'BE' => 'Belgium',
        'NL' => 'Netherlands',
        'FR' => 'France',
        'DE' => 'Germany',
        'LU' => 'Luxembourg',
    ];

    /**
     * Resolve a free-form address to [lat, lng] via Google Geocoding API.
     * The country is appended only when $countryCode is known (CLA-813: it
     * used to append 'Belgium' to every address); without it no country is
     * added. The country is part of the address text, so it is also part of
     * the cache key.
     * Returns null on any non-OK status (ZERO_RESULTS, missing/invalid key,
     * network error) and on a country-level result (CLA-900) — callers must treat that as "leave coordinates unset",
     * never as a fatal error for the rest of a bulk sync.
     *
     * Every *final* result (successful or genuinely ZERO_RESULTS) is cached in
     * fo_geocoding_cache, keyed by a hash of the normalized address, independent
     * of any Complex row. This table is never touched by a Complex reset/reseed —
     * a real-world address already resolved once is never billed/queried again.
     */
    public function geocode(?string $street, ?string $city, ?string $zipcode, ?string $countryCode = null): ?array
    {
        $key = config('services.google_geocoding.key');

        $place = array_filter(
            [$street, $zipcode, $city],
            fn (?string $part): bool => $part !== null && trim($part) !== '',
        );

        if (!$key || $place === []) {
            return null;
        }

        $country = self::COUNTRY_NAMES[strtoupper(trim((string) $countryCode))] ?? null;
        $address = trim(implode(', ', array_filter([...$place, $country])));

        $hash = sha1(mb_strtolower($address));

        $cached = GeocodingCache::where('address_hash', $hash)->first();

        if ($cached) {
            if ($cached->status === 'OK' && $this->isBelgiumCentre($cached->lat, $cached->lng)) {
                // Legacy row (pre CLA-900): a country-level answer stored as OK.
                // Never served as a coordinate; rewritten so it is not re-checked.
                $cached->update(['lat' => null, 'lng' => null, 'status' => self::COUNTRY_LEVEL]);

                return null;
            }

            return $cached->status === 'OK'
                ? ['lat' => $cached->lat, 'lng' => $cached->lng]
                : null;
        }

        // region=be biases results towards Belgium without excluding other
        // countries (unlike components=country:), which matters now that the
        // address carries no country unless country_code is known (CLA-813).
        $response = Http::get(self::ENDPOINT, [
            'address' => $address,
            'region'  => 'be',
            'key'     => $key,
        ]);

        $status = $response->json('status') ?? 'ERROR';
        $location = $status === 'OK' ? $response->json('results.0.geometry.location') : null;
        $resolvedOk = isset($location['lat'], $location['lng']);

        $types = $status === 'OK' ? (array) $response->json('results.0.types', []) : [];
        if ($resolvedOk && (in_array('country', $types, true) || $this->isBelgiumCentre($location['lat'], $location['lng']))) {
            $resolvedOk = false;
            $status = self::COUNTRY_LEVEL;
        }

        $finalStatus = $resolvedOk ? 'OK' : $status;

        if (in_array($finalStatus, self::FINAL_STATUSES, true)) {
            GeocodingCache::create([
                'address_hash' => $hash,
                'address'      => $address,
                'lat'          => $resolvedOk ? $location['lat'] : null,
                'lng'          => $resolvedOk ? $location['lng'] : null,
                'status'       => $finalStatus,
            ]);
        }

        if (!$resolvedOk) {
            Log::warning('GeocodingService: could not resolve address', [
                'address' => $address,
                'status'  => $status,
                'cached'  => in_array($finalStatus, self::FINAL_STATUSES, true),
            ]);

            return null;
        }

        return ['lat' => $location['lat'], 'lng' => $location['lng']];
    }

    private function isBelgiumCentre(mixed $lat, mixed $lng): bool
    {
        return $lat !== null && $lng !== null
            && abs((float) $lat - self::BELGIUM_CENTRE['lat']) < 1e-6
            && abs((float) $lng - self::BELGIUM_CENTRE['lng']) < 1e-6;
    }
}
