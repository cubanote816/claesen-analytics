<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models\Concerns;

use LogicException;

/**
 * Blocks every update and delete through Eloquent for models that represent
 * immutable history rows (notices, lot revisions, exposures, feedback,
 * pursuit decisions, commercial outcomes).
 */
trait GuardsAppendOnlyRecords
{
    protected static function bootGuardsAppendOnlyRecords(): void
    {
        static::updating(function (self $model): void {
            throw new LogicException(static::class.' records are append-only and cannot be updated.');
        });

        static::deleting(function (self $model): void {
            throw new LogicException(static::class.' records are append-only and cannot be deleted.');
        });
    }
}
