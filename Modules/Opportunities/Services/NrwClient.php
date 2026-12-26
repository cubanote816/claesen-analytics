<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Speaks HTTP to the public evergabe.nrw.de VMP opendata endpoint only. No
 * ZIP handling, mapping, persistence, or CPV knowledge lives here. Unlike
 * TedClient/TenderNedClient, the endpoint takes no query parameters — it
 * always returns the full current batch. No documented rate limit exists
 * for this regional government endpoint, but every call still retries with
 * bounded exponential backoff on a connection failure or 429/5xx, same
 * policy as TedClient.
 */
class NrwClient
{
    /**
     * Verified live against govdata.de's current listing for this dataset
     * (see openspec/changes/opportunities-nrw-connector/design.md).
     */
    private const ENDPOINT = 'https://www.evergabe.nrw.de/VMPSatellite/opendata?id=0bb4c8bc-514f-49bf-a490-d93103c377f0';

    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    public function fetchBatch(): string
    {
        $response = Http::retry(
            self::MAX_ATTEMPTS,
            fn (int $attempt): int => self::BASE_DELAY_MS * (2 ** ($attempt - 1)),
            function (\Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if ($exception instanceof RequestException) {
                    $status = $exception->response->status();

                    return $status === 429 || $status >= 500;
                }

                return false;
            },
        )->get(self::ENDPOINT);

        return $response->throw()->body();
    }
}
