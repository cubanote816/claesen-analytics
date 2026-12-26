<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Downloads a single year's German (BeschA) OCDS dataset file on demand
 * from the OCP Data Registry -- the same infrastructure TenderNedClient
 * already uses (CLA-413), a different publication id. No mapping,
 * persistence, or CPV knowledge lives here. Never downloads the full
 * historical dataset by default.
 */
class GermanyClient
{
    private const ENDPOINT = 'https://data.open-contracting.org/en/publication/136/download';

    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function fetchYear(int $year): iterable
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
        )->get(self::ENDPOINT, ['name' => "{$year}.jsonl.gz"]);

        $response->throw();

        $decompressed = gzdecode($response->body());

        if ($decompressed === false) {
            throw new RuntimeException("Unable to decompress the Germany dataset for year {$year}.");
        }

        foreach (explode("\n", trim($decompressed)) as $line) {
            if ($line === '') {
                continue;
            }

            yield json_decode($line, true);
        }
    }
}
