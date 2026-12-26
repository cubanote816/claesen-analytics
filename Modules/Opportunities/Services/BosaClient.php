<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * CLA-727 — downloads and decodes BOSA e-Procurement (publicprocurement.be)
 * data. No mapping, persistence or CPV knowledge lives here.
 *
 * DEMO ONLY. This is the portal SPA's own API, not a documented public
 * contract ("unverified-contract"): internal use only, no redistribution,
 * manual runs only (never scheduled), and never for production.
 *
 * The SPA authenticates anonymously with a public OAuth client whose id and
 * secret ship in https://www.publicprocurement.be/env.config.js. That secret
 * is read from there on every run (every client instance) and kept in memory
 * only: it is never written to config, .env, logs or any file (S2).
 *
 * Access conditions (S5): at least `$minIntervalMs` (default 1000) between
 * consecutive HTTP requests of this client, every attempt included.
 */
class BosaClient
{
    public const BASE_URL = 'https://www.publicprocurement.be';

    public const USER_AGENT = 'ClaesenOpportunities/1.0 (internal; CLA-727)';

    public const MAX_ATTEMPTS = 5;

    public const MAX_PAGE_SIZE = 100;

    public const MIN_INTERVAL_MS = 1000;

    /** The only origin that may ever receive the OAuth Basic credentials. */
    private const AUTH_SCHEME = 'https';

    private const AUTH_HOST = 'www.publicprocurement.be';

    private const BASE_DELAY_MS = 200;

    private const TOKEN_SAFETY_MARGIN_SECONDS = 30;

    private const REQUIRED_SETTINGS = [
        'VITE_AUTH_URL',
        'VITE_AUTH_REALM',
        'VITE_AUTH_CLIENTID',
        'VITE_AUTH_CLIENTSECRET',
    ];

    private ?string $token = null;

    private ?CarbonImmutable $tokenExpiresAt = null;

    private ?float $lastRequestAtMs = null;

    public function __construct(private readonly int $minIntervalMs = 1000)
    {
        // S5: the 1 s floor cannot be lowered by the caller.
        if ($minIntervalMs < self::MIN_INTERVAL_MS) {
            throw new InvalidArgumentException('BOSA minimum interval must be at least '.self::MIN_INTERVAL_MS.' ms.');
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(array $filters, int $page, int $pageSize = self::MAX_PAGE_SIZE): array
    {
        return $this->api('search', 'POST', self::BASE_URL.'/api/sea/search/publications', $filters + [
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $publicationWorkspaceId): array
    {
        return $this->api('detail', 'GET', self::BASE_URL.'/api/dos/publication-workspaces/'.$publicationWorkspaceId);
    }

    /**
     * Pages until a short page, `totalCount` reached or `$limit` reached.
     *
     * @param  array<string, mixed>  $filters
     * @return Generator<int, array<string, mixed>>
     */
    public function publications(array $filters, ?int $limit = null): Generator
    {
        $page = 1;
        $yielded = 0;
        $seen = 0;

        while (true) {
            $body = $this->search($filters, $page, self::MAX_PAGE_SIZE);
            $publications = $body['publications'] ?? [];

            foreach ($publications as $publication) {
                yield $publication;
                $yielded++;

                if ($limit !== null && $yielded >= $limit) {
                    return;
                }
            }

            $seen += count($publications);
            $total = isset($body['totalCount']) ? (int) $body['totalCount'] : null;

            if (count($publications) < self::MAX_PAGE_SIZE || ($total !== null && $seen >= $total)) {
                return;
            }

            $page++;
        }
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function api(string $step, string $method, string $url, ?array $json = null): array
    {
        $response = $this->sendApi($method, $url, $json);

        if ($response->status() === 401) {
            // The token may have been revoked or expired early: re-mint once.
            $this->token = null;
            $this->tokenExpiresAt = null;
            $response = $this->sendApi($method, $url, $json);
        }

        $this->assertSuccessful($response, $step);

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function sendApi(string $method, string $url, ?array $json): Response
    {
        $token = $this->token();

        return $this->send($method === 'POST' ? 'search' : 'detail', function () use ($method, $url, $json, $token): Response {
            $request = $this->request()->withToken($token);

            return $method === 'POST'
                ? $request->asJson()->post($url, $json ?? [])
                : $request->get($url);
        });
    }

    /**
     * Never lets a transport exception (whose message may carry the request
     * target or a body excerpt) escape: only the step name is surfaced.
     *
     * @param  callable(): Response  $send
     */
    private function send(string $step, callable $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException) {
            throw new RuntimeException("BOSA {$step} request failed: connection error.");
        }
    }

    /**
     * Sanitized failure: names only the step and the HTTP status. The body,
     * headers and secret never reach the message, and the original exception
     * is deliberately not chained (loggers print `previous`).
     */
    private function assertSuccessful(Response $response, string $step): void
    {
        if (! $response->successful()) {
            throw new RuntimeException("BOSA {$step} request failed with HTTP {$response->status()}.");
        }
    }

    private function tokenUrl(string $authUrl, string $realm): string
    {
        $parts = parse_url($authUrl);

        if (
            $parts === false
            || ($parts['scheme'] ?? null) !== self::AUTH_SCHEME
            || ($parts['host'] ?? null) !== self::AUTH_HOST
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            // Never echo the offending value or the body.
            throw new RuntimeException('BOSA env.config.js VITE_AUTH_URL is not the approved https://'.self::AUTH_HOST.' origin; refusing to send credentials.');
        }

        return self::AUTH_SCHEME.'://'.self::AUTH_HOST.rtrim($parts['path'] ?? '', '/')
            .'/realms/'.rawurlencode($realm).'/protocol/openid-connect/token';
    }

    private function token(): string
    {
        if ($this->token !== null && $this->tokenExpiresAt !== null && CarbonImmutable::now()->lessThan($this->tokenExpiresAt)) {
            return $this->token;
        }

        $settings = $this->settings();

        // Validated before any credential is attached to a request.
        $tokenUrl = $this->tokenUrl($settings['VITE_AUTH_URL'], $settings['VITE_AUTH_REALM']);

        $response = $this->send('token', fn (): Response => $this->request()
            ->withoutRedirecting()
            ->asForm()
            ->withBasicAuth($settings['VITE_AUTH_CLIENTID'], $settings['VITE_AUTH_CLIENTSECRET'])
            ->post($tokenUrl, ['grant_type' => 'client_credentials']));

        $this->assertSuccessful($response, 'token');

        $accessToken = $response->json('access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('BOSA token endpoint returned no access_token.');
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 0);

        $this->token = $accessToken;
        $this->tokenExpiresAt = CarbonImmutable::now()->addSeconds(max(0, $expiresIn - self::TOKEN_SAFETY_MARGIN_SECONDS));

        return $this->token;
    }

    /**
     * @return array<string, string>
     */
    private function settings(): array
    {
        $response = $this->send('config', fn (): Response => $this->request()
            ->withoutRedirecting()
            ->get(self::BASE_URL.'/env.config.js'));
        $this->assertSuccessful($response, 'config');

        $body = $response->body();
        $settings = [];

        foreach (self::REQUIRED_SETTINGS as $key) {
            if (preg_match('/\b'.$key.'\s*:\s*(["\'])(.*?)\1/', $body, $matches) !== 1 || $matches[2] === '') {
                // Never echo the body: it contains the secret.
                throw new RuntimeException("BOSA env.config.js does not define {$key}; cannot authenticate.");
            }

            $settings[$key] = $matches[2];
        }

        return $settings;
    }

    private function request(): PendingRequest
    {
        return Http::withUserAgent(self::USER_AGENT)
            ->withHeaders([
                'Accept' => 'application/json',
                'Accept-Language' => 'nl',
            ])
            ->withRequestMiddleware(function (RequestInterface $request): RequestInterface {
                $this->throttle();

                // Without a trace id the API answers 400. Fresh per attempt.
                return $request->withHeader('BelGov-Trace-Id', (string) Str::uuid());
            })
            ->retry(
                self::MAX_ATTEMPTS,
                fn (int $attempt): int => self::BASE_DELAY_MS * (2 ** ($attempt - 1)),
                function (?\Throwable $exception): bool {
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
            );
    }

    private function throttle(): void
    {
        $now = $this->nowMs();

        if ($this->lastRequestAtMs !== null) {
            $remainingMs = $this->minIntervalMs - ($now - $this->lastRequestAtMs);

            if ($remainingMs > 0) {
                Sleep::usleep((int) ceil($remainingMs * 1000));
                $now = $this->nowMs();
            }
        }

        $this->lastRequestAtMs = $now;
    }

    private function nowMs(): float
    {
        return (float) CarbonImmutable::now()->getPreciseTimestamp(3);
    }
}
