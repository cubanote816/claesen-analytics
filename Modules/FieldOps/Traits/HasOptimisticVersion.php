<?php

declare(strict_types=1);

namespace Modules\FieldOps\Traits;

use Illuminate\Database\Eloquent\Model;

trait HasOptimisticVersion
{
    public static function bootHasOptimisticVersion(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('version') === null) {
                $model->setAttribute('version', 1);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('version')) {
                return;
            }

            $dirty = array_diff(array_keys($model->getDirty()), [$model->getUpdatedAtColumn()]);
            if ($dirty === []) {
                return;
            }

            $current = max((int) ($model->getOriginal('version') ?? 1), 1);
            $model->setAttribute('version', $current + 1);
        });
    }

    public function bumpVersionIfUnchanged(int $versionBefore): void
    {
        if ((int) ($this->getAttribute('version') ?? 1) === $versionBefore) {
            $this->forceFill(['version' => $versionBefore + 1])->save();
        }
    }
}
