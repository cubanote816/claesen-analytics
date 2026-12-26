<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the public document listing of a cosinex-hosted tender. No
 * parsing or persistence lives here, and no document bytes are fetched.
 *
 * Returns the effective URL alongside the body because cosinex redirects
 * the BT-15 URL (/Satellite/notice/{id}/documents) to a different path
 * (/Satellite/public/company/project/{id}/de/documents), and the download
 * links on the page are relative. Resolving them against the pre-redirect
 * URL yields 404s -- verified live.
 *
 * A tender whose publication period has ended returns HTTP 404, which is
 * reported as a missing page rather than raised: it is a normal end state,
 * not a failure. Same bounded backoff as TedClient otherwise.
 */
class CosinexTenderClient
{
    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    /**
     * @return array{body: ?string, effective_url: string}
     */
    public function fetchDocumentListing(string $url): array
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
