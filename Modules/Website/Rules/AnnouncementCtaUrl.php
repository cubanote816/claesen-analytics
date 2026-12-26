<?php

declare(strict_types=1);

namespace Modules\Website\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CLA-790 S1: an announcement button link is an http(s) URL, a mailto:
 * address, or a site-relative path starting with a single "/". Anything
 * else (javascript:, data:, "//host", bare words, spaces) is rejected.
 */
final class AnnouncementCtaUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(__('website.announcements.cta_url_invalid'));
        }
    }

    public static function isValid(string $value): bool
    {
        if (preg_match('/\s/u', $value) === 1) {
            return false;
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            return filter_var($value, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)
                && parse_url($value, PHP_URL_HOST) !== null;
        }

        if (preg_match('/^mailto:/i', $value) === 1) {
            return filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL) !== false;
        }

        return str_starts_with($value, '/') && ! str_starts_with($value, '//') && ! str_contains($value, '\\');
    }
}
