<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the public publication page of an aumass-hosted tender. No
 * parsing or persistence lives here, and no document bytes are fetched --
 * not even the bundle the page offers.
 *
 * Returns the effective URL alongside the body: aumass redirects the BT-15
 * link (/Veroeffentlichung/<id>) to /Publication/TenderPreviewQrCode?id=…,
 * and the bulk-download link on the page is relative to it.
 */
class AumassTenderClient
{
    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    /**
     * @return array{body: ?string, effective_url: string}
     */
    public function fetchPublicationPage(string $url): array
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
            throw: false,
        )->get($url);

        if ($response->status() === 404) {
            return ['body' => null, 'effective_url' => (string) $response->effectiveUri()];
        }

        $response->throw();

        return [
            'body' => $response->body(),
            'effective_url' => (string) $response->effectiveUri(),
        ];
    }
}
