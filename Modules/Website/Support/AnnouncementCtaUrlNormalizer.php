<?php

declare(strict_types=1);

namespace Modules\Website\Support;

/**
 * S9 (odd/tasks/announcement-cta-tab-ai-translation.md) — a button URL that
 * points at the site itself is stored as an internal path, so a link typed
 * with the stage host does not keep leading to stage after go-live.
 *
 * Pure: no config or database access. Host comparison is case-insensitive,
 * ignores a trailing dot and accepts an explicit default port (:80/:443).
 * External hosts, mailto: and values that are not absolute http(s) URLs are
 * returned unchanged.
 */
final class AnnouncementCtaUrlNormalizer
{
    /**
     * @param  array<int, string>  $ownHosts  lower-case host names, as from ownHosts()
     */
    public static function normalize(?string $url, array $ownHosts): ?string
    {
        if ($url === null || $url === '' || $ownHosts === []) {
            return $url;
        }

        $parts = parse_url(trim($url));

        if ($parts === false
            || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || ! isset($parts['host'])
            || ! in_array((int) ($parts['port'] ?? 0), [0, 80, 443], true)
            || ! in_array(self::cleanHost($parts['host']), $ownHosts, true)) {
            return $url;
        }

        $path = ($parts['path'] ?? '') === '' ? '/' : $parts['path'];

        return $path
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * Own hosts of a site: its `sites.domain` with and without a leading `www.`
     * (the column may hold a bare host or a full URL) plus the configured extras.
     *
     * @param  array<int, string>  $extra
     * @return array<int, string>
     */
    public static function ownHosts(?string $domain, array $extra = []): array
    {
        $hosts = [];

        $domain = trim((string) $domain);
        if ($domain !== '') {
            $host = parse_url(str_contains($domain, '://') ? $domain : '//'.$domain, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $apex = preg_replace('/^www\./', '', self::cleanHost($host));
                $hosts[] = $apex;
                $hosts[] = 'www.'.$apex;
            }
        }

        foreach ($extra as $host) {
            $host = self::cleanHost((string) $host);
            if ($host !== '') {
                $hosts[] = $host;
            }
        }

        return array_values(array_unique($hosts));
    }

    private static function cleanHost(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }
}
