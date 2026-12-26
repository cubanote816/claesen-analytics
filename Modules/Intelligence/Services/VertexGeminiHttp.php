<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CLA-732 — the single HTTP entry point for every Bearer call to Vertex AI.
 *
 * - request(): a Bearer request that never follows a redirect, so the token
 *   can never be replayed against another host (S1).
 * - endpoint(): the configured URL (with configuredUrl(), the only runtime
 *   reader of `services.gemini.url`). A URL that is empty, not https, has userinfo or a
 *   port, or whose host is not `<region>-aiplatform.googleapis.com` is
 *   refused with UnsafeVertexEndpointException before any request is built
 *   (S6). A valid Google https host in a region other than europe-west1 only
 *   logs a warning and is still returned (S2, CLAUDE.md rule 16).
 *   `opportunities:evaluate` keeps its own strict fail-closed guard (S5).
 */
class VertexGeminiHttp
{
    private const REQUIRED_SCHEME = 'https';

    private const REQUIRED_HOST = 'europe-west1-aiplatform.googleapis.com';

    private const GOOGLE_HOST_PATTERN = '/^[a-z0-9-]+-aiplatform\.googleapis\.com$/';

    public function request(string $token): PendingRequest
    {
        return Http::withToken($token)->withoutRedirecting();
    }

    /**
     * The configured URL exactly as set, unvalidated and never sent anywhere:
     * for metadata only (for example reading the model name for usage records).
     * Anything that talks to Vertex must use endpoint().
     */
    public function configuredUrl(): string
    {
        return (string) config('services.gemini.url');
    }

    public function endpoint(): string
    {
        $url = $this->configuredUrl();

        $reason = $this->unsafeReason($url);

        if ($reason !== null) {
            throw new UnsafeVertexEndpointException('Vertex Gemini endpoint refused: '.$reason.'.');
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host !== self::REQUIRED_HOST) {
            // Safe fields only: never the path/query (may carry credentials).
            Log::warning('Vertex Gemini endpoint is not https://'.self::REQUIRED_HOST.' (CLAUDE.md rule 16).', [
                'scheme' => self::REQUIRED_SCHEME,
                'host' => $host,
            ]);
        }

        return $url;
    }

    private function unsafeReason(string $url): ?string
    {
        if (trim($url) === '') {
            return 'the URL is empty';
        }

        // Backslashes and control characters make parsers disagree on the authority.
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return 'the URL is malformed';
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return 'the URL is malformed';
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== self::REQUIRED_SCHEME) {
            return 'the scheme is not https';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'the URL carries userinfo';
        }

        if (isset($parts['port'])) {
            return 'the URL carries an explicit port';
        }

        if (preg_match(self::GOOGLE_HOST_PATTERN, strtolower((string) ($parts['host'] ?? ''))) !== 1) {
            return 'the host is not a Google aiplatform host';
        }

        return null;
    }
}
