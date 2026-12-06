<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Speaks HTTP to the public TED Search API only. No mapping, persistence, or
 * CPV knowledge lives here. TED publishes no rate limit but sits behind AWS
 * WAF, so every call retries with bounded exponential backoff on 429/5xx and
 * never retries a non-429 client error.
 */
class TedClient
{
    private const ENDPOINT = 'https://api.ted.europa.eu/v3/notices/search';

    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public function search(string $query, array $fields, int $limit = 50, string $scope = 'ACTIVE', int $page = 1): array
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
        )->post(self::ENDPOINT, [
            'query' => $query,
            'fields' => $fields,
            'limit' => $limit,
            'scope' => $scope,
            'paginationMode' => 'PAGE_NUMBER',
            'page' => $page,
        ]);

        return $response->throw()->json();
    }
}
