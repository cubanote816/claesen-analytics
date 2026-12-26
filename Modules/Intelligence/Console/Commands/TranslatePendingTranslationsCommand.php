<?php

declare(strict_types=1);

namespace Modules\Intelligence\Console\Commands;

use Illuminate\Console\Command;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GlossaryService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Intelligence\Support\LockedTranslationWriter;
use Modules\Intelligence\Support\LockedWriteResult;

/**
 * CLA-611 (gaps G1/G7): bulk, RESUMABLE translation of everything the
 * per-locale state engine has queued as stale|failed (and optionally every
 * locale that is simply missing, --include-missing).
 *
 * Walks the pending states oldest-first (updated_at, id) across all models; every
 * state is its own (model, attribute, locale), i.e. one batch item per translateBatch()
 * call. Interrupted runs are safe: only pending state rows are processed, each
 * item's state is persisted as it completes, and a re-run picks up the rest
 * (the same reason 2014-line imports don't have to finish in one go).
 * Every provider call is logged (coste registrado).
 *
 * CLA-780 S7: the nightly schedule runs it with `--only-failed --max-calls=200`
 * (failed states only, bounded provider cost). Translated values are written
 * per locale key under a row lock (LockedTranslationWriter), never as a whole-model save.
 */
class TranslatePendingTranslationsCommand extends Command
{
    protected $signature = 'intelligence:translate-pending
                            {--include-missing : Also translate locales with no value at all (initial import)}
                            {--model= : Restrict to one translatable model class}
                            {--only-failed : Retry only `failed` states (ignores stale and --include-missing)}
                            {--max-calls=0 : Stop starting new provider requests once N real POSTs were sent and report what is left (0 = no cap; cached or fail-closed requests send none; a retried request counts 2, so a run can end at N+1)}';

    protected $description = 'Translate stale/failed AI-translation states oldest first, one provider request per state (resumable)';

    public function handle(GeminiService $gemini, TranslationStateService $stateService, GlossaryService $glossaryService): int
    {
        $onlyFailed = (bool) $this->option('only-failed');
        $rawMax = $this->option('max-calls');

        if (! is_string($rawMax) && ! is_int($rawMax) || ! ctype_digit((string) $rawMax)) {
            $this->error('The --max-calls option must be a non-negative integer (0 = no cap).');

            return self::FAILURE;
        }

        $maxCalls = (int) $rawMax;

        $query = TranslationState::query()->where(function ($q) use ($onlyFailed): void {
            if ($onlyFailed) {
                $q->where('status', TranslationState::STATUS_FAILED);

                return;
            }

            $q->whereIn('status', [
                TranslationState::STATUS_STALE,
                TranslationState::STATUS_FAILED,
            ]);

            if ($this->option('include-missing')) {
                $q->orWhere('status', TranslationState::STATUS_MISSING);
            }
        });

        if ($model = $this->option('model')) {
            $query->where('translatable_type', $model);
        }

        // Oldest first (updated_at, then id): a state that keeps failing is touched on every
        // failure (TranslationStateService::recordState), so it moves to the back and cannot
        // starve the rest under the cap.
        $states = $query->orderBy('updated_at')->orderBy('id')->get();

        if ($states->isEmpty()) {
            $this->info('No pending translation states.');

            return self::SUCCESS;
        }

        $siteIds = $states->pluck('site_id')->filter()->unique()->values();
        $glossaries = $siteIds->mapWithKeys(fn ($siteId) => [$siteId => $glossaryService->forSite((int) $siteId)]);
        $glossaryVersionless = $glossaryService->forSite(null);

        $translated = 0;
        $failed = 0;
        $calls = 0;
        $attempted = 0;
        $remaining = 0;
        $noSource = 0;
        $capped = false;

        /** @var array<string, \Illuminate\Database\Eloquent\Model|null> $models */
        $models = [];

        // One state = one (model, attribute, locale), so one batch item. The states are walked in
        // GLOBAL oldest-first order (updated_at, id) — across models and attributes — so the cap
        // always spends its provider requests on the oldest failures first.
        foreach ($states as $state) {
            /** @var TranslationState $state */
            $key = $state->translatable_type.'#'.$state->translatable_id;
            $models[$key] ??= $state->translatable_type::query()->withoutGlobalScope('site')->find($state->translatable_id);
            $model = $models[$key];
            $attribute = $state->attribute;
            $locale = $state->locale;

            $sourceText = $model !== null && method_exists($model, 'getTranslation')
                ? $model->getTranslation($attribute, $state->source_locale ?? config('app.fallback_locale'), false)
                : null;

            if (! filled($sourceText)) {
                $noSource++; // nothing to translate from, or the content is gone: not attemptable

                continue;
            }

            // CLA-780 S7: bounded provider cost. Checked BEFORE the request; the real number of
            // requests the batch made is added AFTER (a fully cached batch adds none).
            if ($capped || ($maxCalls > 0 && $calls >= $maxCalls)) {
                $capped = true;
                $remaining++;

                continue;
            }

            $attempted++;
            $siteId = $model->getAttribute('site_id');
            $glossary = $siteId !== null
                ? ($glossaries[(int) $siteId] ?? $glossaryVersionless)
                : $glossaryVersionless;
            $context = method_exists($model, 'getAiTranslationContext')
                ? $model->getAiTranslationContext()
                : null;

            $text = '';
            $error = null;
            $providerCalls = 0;

            try {
                $batchResult = $gemini->translateBatch(
                    [$state->id => $sourceText],
                    (string) $locale,
                    $context,
                    $glossary['terms'],
                    $glossary['version'],
                    $providerCalls,
                );
                $text = (string) ($batchResult[$state->id][$locale] ?? '');
                $error = filled($text) ? null : 'Provider returned no translation in batch.';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                $this->error("Batch failed: {$e->getMessage()}");
            }

            $calls += (int) $providerCalls;

            if (TranslationState::query()->whereKey($state->id)->doesntExist()) {
                continue; // state deleted mid-run — resumable no-op
            }

            $values = filled($text) ? [$attribute => [$locale => $text]] : [];

            // One writer call for success AND failure: the row lock, the soft-delete rule, the
            // approved-locale protection and the per-locale state write (inside the transaction)
            // are the same on both paths.
            $result = LockedTranslationWriter::write(
                $model,
                $values,
                protectApproved: true,
                afterWrite: function (LockedWriteResult $result) use ($stateService, $model, $state, $attribute, $locale, $glossary, $sourceText, $error, &$translated, &$failed): void {
                    if ($error === null) {
                        if ($result->wasWritten($attribute, $locale)
                            && $stateService->recordStateUnlessApproved($model, $attribute, $locale, TranslationState::STATUS_MACHINE, $state->source_locale, hash('sha256', $sourceText), $glossary['version']) !== null) {
                            $translated++;
                        }

                        return;
                    }

                    if ($stateService->recordStateUnlessApproved($model, $attribute, $locale, TranslationState::STATUS_FAILED, $state->source_locale, null, $glossary['version'], $error) !== null) {
                        $failed++;
                    }
                },
            );

            if (! $result->found) {
                $noSource++; // deleted while the provider ran: nothing written or recorded
            }
        }

        $this->info("Translated {$translated} item(s); {$failed} failed. Provider calls are logged per batch.");

        if ($capped) {
            $this->warn("Call cap reached ({$maxCalls}): {$remaining} state(s) left for the next run.");
        }

        if ($noSource > 0) {
            $this->warn("{$noSource} state(s) skipped: no source text or the content no longer exists.");
        }

        return self::SUCCESS;
    }
}
