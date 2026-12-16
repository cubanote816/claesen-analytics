<?php

declare(strict_types=1);

namespace Modules\Intelligence\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GlossaryService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Intelligence\Support\LockedTranslationWriter;
use Modules\Intelligence\Support\LockedWriteResult;
use Spatie\Translatable\HasTranslations;

/**
 * CLA-611: translate the translatable attributes of one model record.
 *
 * Frozen call pattern (do not break — FieldOps/Website tests mock and
 * assert it): per attribute, translateAndDetect($sourceText, $missingLocales)
 * where $missingLocales are the locales WITHOUT a value, extended with the
 * locales the CLA-611 invalidation marked `stale` (source text changed).
 *
 * Per-locale state (new): success writes `machine` (+ source hash +
 * glossary version); a provider failure (exception OR empty result) writes
 * an OBSERVABLE `failed` state with the error (gap G3 — previously a failed
 * translation was invisible). States reviewed|published are never touched
 * here — the trait downgraded them to needs_review on source change, and
 * only an explicit human retranslate action may overwrite them (gap G5).
 */
class TranslateModelAttributesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const LOCALES = ['nl', 'en', 'fr', 'de'];

    /**
     * CLA-780 S6: total job time must stay below the queue `retry_after` (90 s), otherwise the
     * queue hands the same job to a second worker while the first still runs. A provider call
     * STARTS only if elapsed + worstCaseCallSeconds() <= BUDGET_CEILING_SECONDS (80) <
     * $timeout (85) < retry_after (90). The first call of a job always runs, so a continuation
     * always makes progress (no zero-progress requeue loop). On the sync queue there is no
     * budget and no continuation (no worker timeout to respect; a continuation would also be
     * dropped by this job's own WithoutOverlapping lock).
     */
    public int $timeout = 85;

    private const BUDGET_CEILING_SECONDS = 80;

    /** GeminiService retries a failed call once: the second attempt can also burn a full timeout. */
    private const RETRY_ALLOWANCE_SECONDS = 1;

    /**
     * CLA-780 S5: a job released because another one holds the model's lock must not burn the
     * retry budget (`tries = 0` = unlimited attempts, bounded by retryUntil()). `maxExceptions`
     * counts every exception the job throws (provider or not); lock releases do not consume it,
     * but they do advance the attempt number and therefore the backoff index.
     */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 120];

    /**
     * CLA-780 S1: may this job move the source text to a reliably detected other locale? Only
     * for an editor's save, where the source locale is a guess (the panel locale): the trait
     * dispatch sets it and a deferred continuation inherits it. A relocation follow-up, the
     * review page's retranslate (recorded source) and payloads queued before this property
     * existed (unserialized with this default) never relocate, so a follow-up cannot move the
     * text again (no relocation loop). Deliberately NOT a promoted property: a promoted one has
     * no property default and an old queued payload would leave it uninitialized.
     */
    private bool $relocateSource = false;

    public function __construct(
        private readonly string $modelClass,
        private readonly int $modelId,
        private readonly array $attributes,
        private readonly string $sourceLocale,
        bool $relocateSource = false,
    ) {
        $this->relocateSource = $relocateSource;
    }

    /**
     * CLA-780 S5: one job per model at a time. WithoutOverlapping (not ShouldBeUnique): a unique
     * job DROPS a dispatch made while another is pending/running, and the dropped payload may
     * carry other attributes or a newer text; here the second job is released back to the queue
     * and runs after the first, so the latest text is always translated.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // DOCUMENTED ACCEPTANCE (CLA-780): on the sync driver (local/tests; production uses the
        // database queue) there is no lock. A job dispatched while another one for the same model
        // runs executes immediately, and the last writer wins per locale key (writes stay
        // per-key and locked, so nothing else is lost). See docs/ai/module-contracts.md.
        // The sync queue runs a job inside the caller (nested dispatches included) and cannot
        // release it for later: the lock would DROP a second sync job for the same model.
        if ($this->job instanceof SyncJob) {
            return [];
        }

        return [
            (new WithoutOverlapping($this->modelClass.'#'.$this->modelId))
                ->releaseAfter(15)
                ->expireAfter($this->timeout + 35),
        ];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /** 2 x HTTP timeout (call + one retry) + retry delay + cold OAuth token. */
    protected function worstCaseCallSeconds(): int
    {
        return 2 * (int) config('services.gemini.timeout', 30)
            + self::RETRY_ALLOWANCE_SECONDS
            + GoogleServiceAccountAuthService::TOKEN_TIMEOUT_SECONDS; // enforced as that request's timeout
    }

    /**
     * Seconds since the epoch with microseconds. Overridable clock seam: tests move
     * Carbon::setTestNow() instead of sleeping.
     */
    protected function clock(): float
    {
        return (float) now()->format('U.u');
    }

    public function handle(GeminiService $gemini): void
    {
        $startedAt = $this->clock();
        $inline = $this->job instanceof SyncJob;
        $callsStarted = 0;

        // F3/CLA-471 (docs/ai/adr-multi-organization.md): this job is generic
        // across every translatable model in the app, most of which never use
        // Modules\Core\Models\Concerns\BelongsToSite — and the one that does
        // (Website\Project) is looked up here by primary key from a trusted,
        // internally-dispatched job payload, never user input. Site scoping
        // exists to stop a request from seeing another site's rows by
        // accident; a lookup that already names the exact row it wants has
        // nothing left for that scope to protect, so it's excluded rather
        // than requiring every job dispatch site to carry a resolved site
        // just to read it back a moment later. withoutGlobalScope('site') is
        // a no-op for the (majority of) models that never registered it.
        /** @var Model&HasTranslations $model */
        $model = ($this->modelClass)::query()->withoutGlobalScope('site')->find($this->modelId);
        if (! $model) {
            return;
        }

        $stateService = app(TranslationStateService::class);
        $glossary = app(GlossaryService::class)->forSite($model->getAttribute('site_id') !== null ? (int) $model->getAttribute('site_id') : null);
        // Optional per-model context (page_id/section/field kind) — models
        // without the hook get null; method_exists-guarded so no model is
        // forced to implement it.
        $context = method_exists($model, 'getAiTranslationContext')
            ? $model->getAiTranslationContext()
            : null;

        $changed = false;
        $firstFailure = null;
        /** @var array<string, array<string, string>> only the locales this job translated */
        $written = [];
        /** @var array<int, string> attributes not started because the time budget ran out */
        $deferred = [];
        /** @var array<int, array{string, string, string}> machine states to record: attribute, locale, source hash */
        $machineStates = [];
        /** @var array<int, array{string, string, string}> failed states to record: attribute, locale, error */
        $failedStates = [];
        /** @var array<string, string> CLA-780 S1: attribute => detected locale its source text moves to */
        $relocations = [];
        /** @var array<string, string> CLA-780 S1: attribute => detected locale whose slot is kept (panel slot to review) */
        $reviewPanel = [];
        /** @var array<string, array<int, string>> CLA-780 S1: detected locale => relocated attributes (follow-up jobs) */
        $followUps = [];

        foreach ($this->attributes as $index => $attribute) {
            $translations = $model->getTranslations($attribute);
            $sourceText = $translations[$this->sourceLocale] ?? null;

            if (empty($sourceText)) {
                continue;
            }

            $missingLocales = $this->missingLocalesFor($model, $attribute, $translations);

            if (empty($missingLocales)) {
                continue;
            }

            // CLA-780 S6: out of time budget — stop starting provider calls; the rest
            // continues in a fresh job (own timeout) after this one persists what it has.
            if (! $inline && $callsStarted > 0
                && ($this->clock() - $startedAt) + $this->worstCaseCallSeconds() > self::BUDGET_CEILING_SECONDS) {
                $deferred = array_slice($this->attributes, $index);

                break;
            }

            $callsStarted++;

            try {
                $result = $gemini->translateAndDetect($sourceText, $missingLocales, $context, $glossary['terms'], $glossary['version']);

                $translationsReturned = $result['translations'] ?? [];

                // CLA-780 S1: the editor wrote in another language than the panel locale. On a
                // reliable detection the ORIGINAL text moves to the detected slot (never the
                // provider's echo of it), but only when that slot is up for (re)translation
                // (empty, stale or failed): a kept value, e.g. a human one now in needs_review,
                // is never overwritten; the panel slot then goes to needs_review instead.
                $detected = $this->reliableOtherSourceLocale($result, $sourceText, $model);

                if ($detected !== null && in_array($detected, $missingLocales, true)) {
                    $relocations[$attribute] = $detected;
                    $written[$attribute][$detected] = $sourceText;
                    $changed = true;
                    unset($translationsReturned[$detected]);
                } elseif ($detected !== null) {
                    $reviewPanel[$attribute] = $detected;
                }

                foreach ($translationsReturned as $locale => $text) {
                    if (in_array($locale, $missingLocales, true) && ! empty($text)) {
                        $written[$attribute][$locale] = $text;
                        $changed = true;

                        $machineStates[] = [$attribute, $locale, hash('sha256', $sourceText)];
                    }
                }

                // G3: an incomplete/empty provider result is an observable
                // failure, not silence — the requested locales that came
                // back empty go to `failed` with the reason, visible in the
                // panel.
                $failedLocales = array_diff($missingLocales, array_keys(array_filter(
                    $translationsReturned,
                    fn ($text) => filled($text)
                )), isset($relocations[$attribute]) ? [$relocations[$attribute]] : []);

                foreach ($failedLocales as $locale) {
                    $failedStates[] = [$attribute, $locale, 'Provider returned no translation for this locale.'];
                }
            } catch (\Exception $e) {
                $firstFailure ??= class_basename($e);

                Log::error("TranslateModelAttributesJob: Gemini failed for {$this->modelClass}#{$this->modelId} attr={$attribute}: ".class_basename($e));

                foreach ($missingLocales as $locale) {
                    $failedStates[] = [$attribute, $locale, $e->getMessage()];
                }
            }
        }

        // CLA-780 S6: an exception will be rethrown (non-sync), so no continuation follows. The
        // queue may still give up after maxExceptions: mark the target locales of the deferred
        // tail `failed` now, so the nightly failed-retry finds them. A later successful queue
        // retry overwrites them normally (machine), they are never approved states (see
        // recordStateUnlessApproved in the writer callback).
        if ($deferred !== [] && $firstFailure !== null) {
            foreach ($deferred as $tailAttribute) {
                $tailTranslations = $model->getTranslations($tailAttribute);

                if (empty($tailTranslations[$this->sourceLocale] ?? null)) {
                    continue;
                }

                foreach ($this->missingLocalesFor($model, $tailAttribute, $tailTranslations) as $tailLocale) {
                    $failedStates[] = [$tailAttribute, $tailLocale, 'Deferred: an earlier attribute failed in the same job.'];
                }
            }
        }

        // The legacy ROW-level column only exists on the FieldOps tables
        // that introduced it — the Website CLA-611 tables track per-locale
        // state exclusively. Never write a column the model's table lacks.
        $hasLegacyStatusColumn = array_key_exists('ai_translation_status', $model->getAttributes());

        // CLA-780 S5: persist ONLY the locale keys translated here, merged into the row's
        // current JSON under a row lock (see LockedTranslationWriter). The legacy status is
        // computed from the merged result and written in the same locked UPDATE.
        $statusColumns = function (Model $merged) use ($hasLegacyStatusColumn): array {
            if (! $hasLegacyStatusColumn) {
                return [];
            }

            $newStatus = $this->allLocalesComplete($merged) ? 'complete' : 'pending';

            return $this->statusNeedsUpdate($merged, $newStatus) ? ['ai_translation_status' => $newStatus] : [];
        };

        // Always go through the writer: it also tells whether the row still exists. Approved
        // locales (reviewed|published) are skipped under the lock (S5, L12), and every
        // per-locale state write happens INSIDE its transaction (afterWrite), so an approval
        // cannot interleave between the value and its state.
        $result = LockedTranslationWriter::write(
            $model,
            $written + array_fill_keys($this->attributes, []),
            $statusColumns,
            protectApproved: true,
            afterWrite: function (LockedWriteResult $result) use ($model, $stateService, $machineStates, $failedStates, $glossary, $relocations, $reviewPanel, &$followUps): void {
                /** @var array<string, string> attribute => locale its source text now lives in */
                $effectiveSource = [];

                foreach ($relocations as $attribute => $detected) {
                    $panelText = (string) ($model->getTranslations($attribute)[$this->sourceLocale] ?? '');

                    if (! $result->wasWritten($attribute, $detected)) {
                        // The detected slot was approved while the provider ran: kept, see above.
                        $reviewPanel[$attribute] = $detected;

                        continue;
                    }

                    // The detected slot holds the source now: a source slot has no derived state.
                    TranslationState::query()
                        ->where('translatable_type', $model->getMorphClass())
                        ->where('translatable_id', $model->getKey())
                        ->where('attribute', $attribute)
                        ->where('locale', $detected)
                        ->whereNotIn('status', [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED])
                        ->delete();

                    // The panel slot still shows the original until the follow-up job (source =
                    // detected locale) translates it: the second call, only on relocation.
                    $effectiveSource[$attribute] = $detected;

                    $panelState = $stateService->recordStateUnlessApproved($model, $attribute, $this->sourceLocale, TranslationState::STATUS_STALE, $detected, hash('sha256', $panelText), $glossary['version']);

                    if ($panelState === null) {
                        // The panel slot is reviewed|published (e.g. an editor save marked it
                        // reviewed): its text is the original in ANOTHER language, so it must not
                        // stay approved, and a follow-up would skip it. Human review decides.
                        $stateService->recordState($model, $attribute, $this->sourceLocale, TranslationState::STATUS_NEEDS_REVIEW, $detected, null, $glossary['version']);

                        continue;
                    }

                    $followUps[$detected][] = $attribute;
                }

                foreach ($reviewPanel as $attribute => $detected) {
                    // Even an approved panel slot: a reliable detection says its text is in another language.
                    $stateService->recordState($model, $attribute, $this->sourceLocale, TranslationState::STATUS_NEEDS_REVIEW, $detected, null, $glossary['version']);
                }

                foreach ($machineStates as [$attribute, $locale, $hash]) {
                    if ($result->wasWritten($attribute, $locale)) {
                        $stateService->recordStateUnlessApproved($model, $attribute, $locale, TranslationState::STATUS_MACHINE, $effectiveSource[$attribute] ?? $this->sourceLocale, $hash, $glossary['version']);
                    }
                }

                foreach ($failedStates as [$attribute, $locale, $error]) {
                    $stateService->recordStateUnlessApproved($model, $attribute, $locale, TranslationState::STATUS_FAILED, $effectiveSource[$attribute] ?? $this->sourceLocale, null, $glossary['version'], $error);
                }
            },
        );

        if (! $result->found) {
            // Deleted (hard or soft) while the provider ran: record nothing for it.
            return;
        }

        // Optional, additive hook: only models that define it hear about the locales this job
        // actually wrote (attribute => locales). It runs on a fresh model, once, after the write.
        $writtenLocales = [];
        foreach ($result->written as $attribute => $byLocale) {
            $writtenLocales[$attribute] = array_keys($byLocale);
        }

        if ($writtenLocales !== [] && method_exists($model, 'afterAiTranslationsWritten')) {
            ($this->modelClass)::query()->withoutGlobalScope('site')->find($this->modelId)
                ?->afterAiTranslationsWritten($writtenLocales);
        }

        // LAST step, after persisting. A provider exception is rethrown below and the queue
        // retries this same job, which redoes the deferred attributes: a continuation would
        // duplicate them. A partial answer (empty/missing locale, no exception) is NOT retried
        // by the queue: its failed locales go to the nightly failed-retry, and the deferred
        // attributes still need their continuation or nobody would translate them.
        // CLA-780 S1: queued even when a failure is rethrown below: the queue retry finds nothing
        // left to translate on a relocated attribute, so it would never queue this itself.
        foreach ($followUps as $detected => $relocatedAttributes) {
            TranslateModelAttributesJob::dispatch($this->modelClass, $this->modelId, array_values(array_unique($relocatedAttributes)), $detected);
        }

        if ($deferred !== [] && $firstFailure === null) {
            TranslateModelAttributesJob::dispatch($this->modelClass, $this->modelId, $deferred, $this->sourceLocale, $this->relocateSource);
        }

        // CLA-694: after persisting whatever succeeded, surface the first
        // provider failure so the queue retries with tries/backoff. On the
        // sync queue there is no retry and the job runs inside the request
        // that saved the model, so rethrowing would only break that save:
        // the failed states above are the observable outcome there.
        if ($firstFailure !== null && ! $this->job instanceof SyncJob) {
            // Only the class travels: the queue worker reports what is thrown,
            // and a provider message must not reach the logs through it.
            throw new \RuntimeException('TranslateModelAttributesJob failed ('.$firstFailure.').');
        }
    }

    /**
     * G1: locales to (re)translate = empty ones + stale ones (the trait marked them when the
     * source text changed) + failed ones (CLA-694: a locale with an old value whose
     * retranslation failed).
     *
     * @param  array<string, string>  $translations
     * @return array<int, string>
     */
    private function missingLocalesFor(Model $model, string $attribute, array $translations): array
    {
        $staleLocales = TranslationState::query()
            ->where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->getKey())
            ->where('attribute', $attribute)
            ->whereIn('status', [TranslationState::STATUS_STALE, TranslationState::STATUS_FAILED])
            ->pluck('locale')
            ->all();

        // CLA-780 S1: never the job's own source locale (e.g. a panel slot left stale by a
        // relocation, or a failed state on it): that would translate the source into itself.
        return array_values(array_diff(array_unique(array_merge(
            array_filter(self::LOCALES, fn (string $l) => empty($translations[$l] ?? '')),
            $staleLocales
        )), [$this->sourceLocale]));
    }

    /**
     * CLA-780 S1: a detection counts only with confidence `high` and at least this many words.
     * CLA-823: a model may lower it with aiRelocationMinWords() (short texts such as country names).
     */
    private const RELOCATION_MIN_WORDS = 4;

    /**
     * CLA-780 S1: the detected source locale when the detection is reliable AND names another
     * supported locale than this job's source locale; null otherwise (nothing moves).
     *
     * @param  array<string, mixed>  $result  translateAndDetect() result
     */
    private function reliableOtherSourceLocale(array $result, string $sourceText, object $model): ?string
    {
        $detected = $result['detected_locale'] ?? null;

        if (! $this->relocateSource
            || ($result['detected_confidence'] ?? null) !== 'high'
            || ! is_string($detected)
            || ! in_array($detected, self::LOCALES, true)
            || $detected === $this->sourceLocale) {
            return null;
        }

        $words = preg_match_all('/[\p{L}\p{N}]+/u', strip_tags($sourceText));

        $minWords = method_exists($model, 'aiRelocationMinWords')
            ? $model->aiRelocationMinWords()
            : self::RELOCATION_MIN_WORDS;

        return $words >= $minWords ? $detected : null;
    }

    private function allLocalesComplete(object $model): bool
    {
        foreach ($this->attributes as $attribute) {
            foreach (self::LOCALES as $locale) {
                $val = method_exists($model, 'getTranslation')
                    ? ($model->getTranslation($attribute, $locale, false) ?? '')
                    : '';
                if (empty($val)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function statusNeedsUpdate(object $model, string $newStatus): bool
    {
        return isset($model->ai_translation_status)
            && $model->ai_translation_status !== $newStatus;
    }
}
