<?php

declare(strict_types=1);

namespace Modules\Intelligence\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Intelligence\Models\TranslationState;

/**
 * CLA-780 S5 (audit finding 2): persists ONLY the locale keys a caller actually translated or
 * edited, never the whole model.
 *
 * The row's current JSON is re-read inside a transaction under `lockForUpdate()` and just the
 * given keys are merged in, so a human edit of another locale or attribute made after the caller
 * loaded the model survives (no lost update). The in-memory model is synced with the merged
 * result. Soft-deleted rows count as gone (the locked select excludes them) and, under the
 * same lock, a locale whose state became reviewed|published is skipped when
 * `$protectApproved` (the AI paths; a human edit passes false). Writes bypass model events on purpose (same as the former `saveQuietly()` / raw
 * update): no new AI job is triggered from an AI write.
 */
final class LockedTranslationWriter
{
    /**
     * @param  array<string, array<string, string>>  $values  attribute => [locale => text]; an empty
     *                                                        locale list only refreshes that attribute in memory
     * @param  (Closure(LockedWriteResult): void)|null  $afterWrite  runs inside the transaction, after the
     *                                                              UPDATE and before commit, only when the row exists: the per-locale state writes (machine /
     *                                                              failed) go here so an approval cannot interleave between value and state
     * @param  (Closure(Model): array<string, mixed>)|null  $extraColumns  extra columns for the same
     *                                                                     UPDATE, computed from the merged model (e.g. the legacy row status)
     */
    public static function write(Model $model, array $values, ?Closure $extraColumns = null, bool $protectApproved = false, ?Closure $afterWrite = null): LockedWriteResult
    {
        return $model->getConnection()->transaction(function () use ($model, $values, $extraColumns, $protectApproved, $afterWrite): LockedWriteResult {
            $query = $model->getConnection()->table($model->getTable())
                ->where($model->getKeyName(), $model->getKey());

            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $query->whereNull($model->getDeletedAtColumn());
            }

            $row = $query->lockForUpdate()->first(array_keys($values) ?: [$model->getKeyName()]);

            if ($row === null) {
                return new LockedWriteResult(false); // deleted (hard or soft) meanwhile — nothing written
            }

            $skipped = [];

            if ($protectApproved) {
                foreach ($values as $attribute => $locales) {
                    foreach ($locales as $locale => $text) {
                        $status = TranslationState::query()
                            ->where('translatable_type', $model->getMorphClass())
                            ->where('translatable_id', $model->getKey())
                            ->where('attribute', $attribute)
                            ->where('locale', $locale)
                            ->lockForUpdate()
                            ->value('status');

                        if (in_array($status, [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED], true)) {
                            $skipped[$attribute][$locale] = $text;
                            unset($values[$attribute][$locale]);
                        }
                    }
                }
            }

            $update = [];
            $fresh = [];

            foreach ($values as $attribute => $locales) {
                $current = json_decode((string) ($row->{$attribute} ?? ''), true);
                $merged = json_encode(
                    array_merge(is_array($current) ? $current : [], $locales),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );

                // An attribute passed with no locales is only re-read (fresh in-memory state
                // for the caller's completeness check); it is never rewritten.
                $fresh[$attribute] = $merged;

                if ($locales !== []) {
                    $update[$attribute] = $merged;
                }
            }

            if ($update !== [] && $model->usesTimestamps() && $model->getUpdatedAtColumn() !== null) {
                $update[$model->getUpdatedAtColumn()] = $model->freshTimestamp();
            }

            // Sync memory first so $extraColumns (and the caller) see the merged state.
            if ($fresh !== []) {
                $model->setRawAttributes(array_merge($model->getAttributes(), $fresh, $update), true);
            }

            $update += $extraColumns !== null ? $extraColumns($model) : [];

            if ($update === []) {
                return self::finish($afterWrite, new LockedWriteResult(true, array_filter($values), $skipped));
            }

            $model->getConnection()->table($model->getTable())
                ->where($model->getKeyName(), $model->getKey())
                ->update($update);

            $model->setRawAttributes(array_merge($model->getAttributes(), $update), true);

            return self::finish($afterWrite, new LockedWriteResult(true, array_filter($values), $skipped));
        });
    }

    /** Runs the caller's per-locale state writes INSIDE the transaction, i.e. still under the row lock. */
    private static function finish(?Closure $afterWrite, LockedWriteResult $result): LockedWriteResult
    {
        if ($afterWrite !== null) {
            $afterWrite($result);
        }

        return $result;
    }
}
