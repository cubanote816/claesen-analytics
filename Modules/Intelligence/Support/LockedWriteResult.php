<?php

declare(strict_types=1);

namespace Modules\Intelligence\Support;

/**
 * Outcome of LockedTranslationWriter::write().
 *
 * `found` is false when the row is gone (hard- or soft-deleted) — nothing was written and the
 * caller must not record state or audit for it. `written` / `skipped` are attribute => [locale
 * => text] maps: skipped locales were left untouched because a human had approved them
 * (reviewed|published) since the caller read the model.
 */
final class LockedWriteResult
{
    /**
     * @param  array<string, array<string, string>>  $written
     * @param  array<string, array<string, string>>  $skipped
     */
    public function __construct(
        public readonly bool $found,
        public readonly array $written = [],
        public readonly array $skipped = [],
    ) {}

    public function wasWritten(string $attribute, string $locale): bool
    {
        return isset($this->written[$attribute][$locale]);
    }
}
