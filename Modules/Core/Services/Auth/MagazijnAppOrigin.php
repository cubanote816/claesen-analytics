<?php

declare(strict_types=1);

namespace Modules\Core\Services\Auth;

/**
 * KNX-79 (S3): the single place that decides "this URL belongs to the Magazijn app".
 * Compares scheme+host+port against the `magazijn` entry of the login app registry
 * (config('core.login_apps'), fed by config('core.magazijn_app_urls')); fails closed when
 * that list is empty or the URL is missing/invalid. CLA-888: the origin match lives in
 * LoginAppResolver so analytics and this gate can never disagree about what Magazijn is.
 */
class MagazijnAppOrigin
{
    public function __construct(private readonly LoginAppResolver $apps) {}

    public function matches(?string $url): bool
    {
        return $this->apps->matchesOrigin('magazijn', $url);
    }
}
