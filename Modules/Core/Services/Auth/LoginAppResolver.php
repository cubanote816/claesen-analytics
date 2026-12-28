<?php

declare(strict_types=1);

namespace Modules\Core\Services\Auth;

use Illuminate\Support\Facades\Lang;

/**
 * CLA-888: the single place that turns "what a client sent" (an alias such as
 * `Claesen-Safety`) and "where it is served from" (an origin) into a stable app KEY
 * (`safety`, `lightatlas`, `magazijn`, ...), and a key into a label a person can read.
 *
 * The registry is `config('core.login_apps')`. Origins are read at resolve time (static
 * `origins` plus the config keys listed in `origin_configs`), so deploy-specific URLs have
 * one source of truth and fail closed when empty. Origin comparison reuses
 * FrontendRedirectService::sameOrigin (scheme+host+port).
 */
class LoginAppResolver
{
    /** What the OAuth flow stored before CLA-888 when it could not tell the app: no alias, no known origin. */
    public const UNIDENTIFIED_WEB = 'frontend';

    public function __construct(private readonly FrontendRedirectService $redirects) {}

    /** The app key for a client-sent alias (case-insensitive), or null when it is not a known one. */
    public function fromAlias(?string $alias): ?string
    {
        $alias = mb_strtolower(trim((string) $alias));

        if ($alias === '') {
            return null;
        }

        foreach ($this->apps() as $key => $app) {
            if (mb_strtolower((string) $key) === $alias) {
                return (string) $key;
            }

            foreach ((array) ($app['aliases'] ?? []) as $candidate) {
                if (is_string($candidate) && mb_strtolower(trim($candidate)) === $alias) {
                    return (string) $key;
                }
            }
        }

        return null;
    }

    /**
     * The app served from a URL: scheme+host+port must match one of the app's origins and, when
     * that origin is listed with a path (the Safety `/safety/` URL), the URL must sit under it.
     * The most specific path wins; on a tie the registry order does.
     */
    public function fromOrigin(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $best = null;
        $bestSpecificity = -1;

        foreach (array_keys($this->apps()) as $key) {
            foreach ($this->originsOf((string) $key) as $origin) {
                if (! $this->redirects->sameOrigin($url, $origin)) {
                    continue;
                }

                $prefix = $this->pathPrefix($origin);

                if ($prefix !== '' && ! $this->isUnder($url, $prefix)) {
                    continue;
                }

                if (strlen($prefix) > $bestSpecificity) {
                    $best = (string) $key;
                    $bestSpecificity = strlen($prefix);
                }
            }
        }

        return $best;
    }

    /**
     * Whether a URL belongs to one given app by origin alone (scheme+host+port, path ignored).
     * Fails closed when the app has no origin configured. Used by MagazijnAppOrigin.
     */
    public function matchesOrigin(string $key, ?string $url): bool
    {
        foreach ($this->originsOf($key) as $origin) {
            if ($this->redirects->sameOrigin($url, $origin)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The key to store for a login: a known alias first (LightAtlas and Sport share one origin, so
     * only the alias tells them apart), then the vetted origin, then the raw value the client sent
     * and finally the generic `frontend`.
     */
    public function resolve(?string $alias, ?string $url): string
    {
        $alias = trim((string) $alias);

        return $this->fromAlias($alias)
            ?? $this->fromOrigin($url)
            ?? ($alias !== '' ? $alias : self::UNIDENTIFIED_WEB);
    }

    /**
     * The label to show for a stored value: a translated app name for a key (or a legacy alias),
     * «Web app (unidentified)» for the legacy `frontend`, «Unknown» for nothing, and any other
     * raw string verbatim.
     */
    public function label(?string $stored): string
    {
        $stored = trim((string) $stored);

        if ($stored === '' || mb_strtolower($stored) === 'unknown') {
            return (string) __('core::access_analytics.unknown_source');
        }

        if ($stored === self::UNIDENTIFIED_WEB) {
            return (string) __('core::access_analytics.apps.unidentified_web');
        }

        $key = $this->fromAlias($stored);

        if ($key !== null && Lang::has("core::access_analytics.apps.{$key}")) {
            return (string) __("core::access_analytics.apps.{$key}");
        }

        return $stored;
    }

    /** @return array<string, array<string, mixed>> */
    private function apps(): array
    {
        return array_filter((array) config('core.login_apps', []), 'is_array');
    }

    /** @return list<string> */
    private function originsOf(string $key): array
    {
        $app = $this->apps()[$key] ?? [];
        $origins = (array) ($app['origins'] ?? []);

        foreach ((array) ($app['origin_configs'] ?? []) as $configKey) {
            if (is_string($configKey)) {
                $origins = array_merge($origins, (array) config($configKey));
            }
        }

        return array_values(array_unique(array_filter(
            $origins,
            static fn ($origin) => is_string($origin) && trim($origin) !== '',
        )));
    }

    private function pathPrefix(string $origin): string
    {
        return rtrim((string) (parse_url(trim($origin), PHP_URL_PATH) ?: ''), '/');
    }

    private function isUnder(string $url, string $prefix): bool
    {
        $path = rtrim((string) (parse_url(trim($url), PHP_URL_PATH) ?: ''), '/');

        return $path === $prefix || str_starts_with($path.'/', $prefix.'/');
    }
}
