<?php

declare(strict_types=1);

namespace Modules\Core\Services\Auth;

/**
 * KNX-79 (S3): the single place that decides "this URL belongs to the Magazijn app".
 * Compares scheme+host+port against config('core.magazijn_app_urls'); fails closed when
 * that list is empty or the URL is missing/invalid.
 */
class MagazijnAppOrigin
{
    public function __construct(private readonly FrontendRedirectService $redirects) {}

    public function matches(?string $url): bool
    {
        foreach ((array) config('core.magazijn_app_urls', []) as $allowedUrl) {
            if (is_string($allowedUrl) && $this->redirects->sameOrigin($url, $allowedUrl)) {
                return true;
            }
        }

        return false;
    }
}
