<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models\Concerns;

use LogicException;

/**
 * Rejects updates to a model's source-scoped identity columns once the row
 * exists, while still allowing archival/observation-window updates.
 */
trait GuardsImmutableIdentity
{
    protected static function bootGuardsImmutableIdentity(): void
    {
        static::saving(function (self $model): void {
            if ($model->exists && $model->isDirty($model->immutableIdentityColumns())) {
                throw new LogicException(static::class.' identity columns are immutable after creation.');
            }
        });
    }

    /**
     * @return list<string>
     */
    abstract protected function immutableIdentityColumns(): array;
}
