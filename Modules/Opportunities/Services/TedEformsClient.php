<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads one TED notice's eForms XML by publication number. No parsing,
 * mapping or persistence lives here. Same bounded backoff policy as
 * TedClient: retries 429/5xx and connection failures, never another 4xx.
 */
class TedEformsClient
{
    private const ENDPOINT_TEMPLATE = 'https://ted.europa.eu/en/notice/%s/xml';

    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    public function fetchXml(string $publicationNumber): string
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
        )->get(sprintf(self::ENDPOINT_TEMPLATE, $publicationNumber));

        return $response->throw()->body();
    }
}
