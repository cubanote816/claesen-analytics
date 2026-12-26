<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the public detail page of a RIB-hosted tender. No parsing,
 * mapping or persistence lives here, and no document bytes are fetched --
 * only the page that lists them. Same bounded backoff policy as TedClient:
 * retries 429/5xx and connection failures, never another 4xx.
 */
class RibTenderClient
{
    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    public function fetchTenderPage(string $url): string
    {
        $response = Http::retry(
            self::MAX_ATTEMPTS,
            fn (int $attempt): int => self::BASE_DELAY_MS * (2 ** ($attempt - 1)),
            function (Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if ($exception instanceof RequestException) {
                    $status = $exception->response->status();

                    return $status === 429 || $status >= 500;
                }

                return false;
            },
        )->get($url);

        return $response->throw()->body();
    }
}
