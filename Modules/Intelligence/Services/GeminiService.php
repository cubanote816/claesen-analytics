<?php

namespace Modules\Intelligence\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\GeminiProviderException;

class GeminiService
{
    /** CLA-611 (gap G7): hard cap on source strings per provider call. */
    public const MAX_BATCH_SIZE = 20;

    protected string $apiUrl;

    public function __construct(
        protected GoogleServiceAccountAuthService $auth,
        protected AiUsageRecorder $usage = new AiUsageRecorder,
    ) {
        // No hard-coded fallback: a missing endpoint must fail closed, never reach another region/project.
        $this->apiUrl = (string) config('services.gemini.url');
    }

    /**
     * Generic method to call Gemini API with JSON output.
     *
     * Never throws: any provider failure is logged and yields []. Callers
     * that must distinguish failure from an empty answer (translation) use
     * requestStructuredResponse() instead.
     */
    public function generateStructuredResponse(string $prompt, ?AiFeature $feature = null): array
    {
        try {
            return $this->requestStructuredResponse($prompt, $feature);
        } catch (GeminiProviderException) {
            return [];
        }
    }

    /**
     * CLA-702: the ONLY place that sends a Gemini HTTP request. Every feature
     * goes through here so usage can be recorded in a single spot.
     *
     * generationConfig and the optional system instruction are sent verbatim.
     * Returns the first candidate's answer text, or null when the response has
     * none. Transport errors are retried once; HTTP errors are never retried.
     *
     * @param  array<string, mixed>  $generationConfig
     * @return string|null answer text
     *
     * @throws GeminiProviderException no token, transport error, or HTTP failure
     */
    public function generateContent(
        string $prompt,
        array $generationConfig = ['response_mime_type' => 'application/json', 'temperature' => 0.2],
        ?string $systemInstruction = null,
        ?AiFeature $feature = null,
    ): ?string {
        $feature ??= AiFeature::Unattributed;
        $startedAt = hrtime(true);
        $response = $this->sendRequest($prompt, $generationConfig, $systemInstruction, $feature, $startedAt);

        $text = $response->json('candidates.0.content.parts.0.text');

        // A 200 without answer text (safety block) is a failure that still bills tokens.
        $answered = is_string($text) && $text !== '';
        $this->recordUsage($feature, $startedAt, $response, $answered ? null : new GeminiProviderException('no answer text'), 'no_answer_text');

        return is_string($text) ? $text : null;
    }

    /**
     * @param  array<string, mixed>  $generationConfig
     */
    private function sendRequest(string $prompt, array $generationConfig, ?string $systemInstruction, AiFeature $feature, int $startedAt): Response
    {
        if ($this->apiUrl === '') {
            Log::error('Gemini: services.gemini.url is not configured; request not sent.');

            $exception = new GeminiProviderException('Gemini endpoint is not configured.');
            $this->recordFailure($feature, $startedAt, $exception, 'missing_endpoint');

            throw $exception;
        }

        $token = $this->auth->getAccessToken();

        if (empty($token)) {
            Log::error('Gemini: could not obtain a service account access token.');

            $exception = new GeminiProviderException('Gemini access token could not be obtained.', GeminiProviderException::MISSING_TOKEN);
            $this->recordFailure($feature, $startedAt, $exception, 'missing_token');

            throw $exception;
        }

        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => $generationConfig,
        ];

        if ($systemInstruction !== null) {
            $payload['system_instruction'] = ['parts' => [['text' => $systemInstruction]]];
        }

        $attempts = 2;

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = Http::withToken($token)
                    ->timeout((int) config('services.gemini.timeout', 30))
                    ->connectTimeout((int) config('services.gemini.connect_timeout', 10))
                    ->post($this->apiUrl, $payload);

                break;
            } catch (ConnectionException $e) {
                if ($attempt < $attempts) {
                    Sleep::for(500)->milliseconds();

                    continue;
                }

                Log::error('Gemini Exception: '.$e->getMessage());

                $exception = new GeminiProviderException('Gemini request failed: '.$e->getMessage(), 0, $e);
                $this->recordFailure($feature, $startedAt, $exception, 'transport');

                throw $exception;
            } catch (\Exception $e) {
                Log::error('Gemini Exception: '.$e->getMessage());

                $exception = new GeminiProviderException('Gemini request failed: '.$e->getMessage(), 0, $e);
                $this->recordFailure($feature, $startedAt, $exception, 'transport');

                throw $exception;
            }
        }

        if ($response->failed()) {
            Log::error('Gemini API Error: '.$response->body());

            $exception = new GeminiProviderException('Gemini request failed with HTTP '.$response->status().'.');
            $this->recordFailure($feature, $startedAt, $exception, 'http_'.$response->status());

            throw $exception;
        }

        return $response;
    }

    /**
     * CLA-703: usage metadata only — never the prompt or the answer text.
     * output_tokens counts every billed output token (candidates + thoughts).
     */
    private function recordUsage(AiFeature $feature, int $startedAt, Response $response, ?\Throwable $failure = null, ?string $reason = null): void
    {
        $usage = $response->json('usageMetadata');
        $usage = is_array($usage) ? $usage : [];
        $thoughts = $this->tokenCount($usage['thoughtsTokenCount'] ?? null);
        $candidates = $this->tokenCount($usage['candidatesTokenCount'] ?? null);
        $modelVersion = $response->json('modelVersion');

        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: $feature,
            model: is_string($modelVersion) && $modelVersion !== '' ? $modelVersion : $this->modelFromUrl(),
            status: $failure === null ? AiUsageRecorder::STATUS_SUCCESS : AiUsageRecorder::STATUS_ERROR,
            inputTokens: $this->tokenCount($usage['promptTokenCount'] ?? null),
            outputTokens: $candidates === null && $thoughts === null ? null : ($candidates ?? 0) + ($thoughts ?? 0),
            cachedInputTokens: $this->tokenCount($usage['cachedContentTokenCount'] ?? null),
            reasoningTokens: $thoughts,
            latencyMs: $this->elapsedMs($startedAt),
            error: $failure === null ? null : AiUsageRecorder::describe($failure, $reason),
        );
    }

    private function recordFailure(AiFeature $feature, int $startedAt, \Throwable $exception, string $reason): void
    {
        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: $feature,
            model: $this->modelFromUrl(),
            status: AiUsageRecorder::STATUS_ERROR,
            latencyMs: $this->elapsedMs($startedAt),
            error: AiUsageRecorder::describe($exception, $reason),
        );
    }

    /** A translation answered from the `ai-trans:` cache: no provider call, no tokens. */
    private function recordCacheHit(AiFeature $feature): void
    {
        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: $feature,
            model: $this->modelFromUrl(),
            cacheHit: true,
        );
    }

    private function modelFromUrl(): ?string
    {
        return $this->apiUrl !== '' && preg_match('#models/([^/:?]+):#', $this->apiUrl, $matches) === 1 ? $matches[1] : null;
    }

    private function tokenCount(mixed $value): ?int
    {
        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    /**
     * CLA-694: same call as generateStructuredResponse() but failures are
     * thrown, so a failed call is never mistaken for an empty translation.
     *
     * @throws GeminiProviderException no token, HTTP failure, transport error, or non-JSON answer
     */
    private function requestStructuredResponse(string $prompt, ?AiFeature $feature = null): array
    {
        $content = $this->generateContent($prompt, feature: $feature);

        // A 200 without answer text (proxy HTML page, blocked candidate) is a
        // failure too; the generic caller still maps it to [] as before.
        if (! is_string($content)) {
            Log::error('Gemini: response had no answer text.');

            throw new GeminiProviderException('Gemini response had no answer text.');
        }

        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            Log::error('Gemini: response text is not a JSON object or array.');

            throw new GeminiProviderException('Gemini response was not valid JSON.');
        }

        return $decoded;
    }

    /**
     * Translate multi-language content and detect source language.
     *
     * CLA-611 (gaps G4/G6): optional translation context (page/section/field
     * kind) and a site glossary are injected into the prompt, and the result
     * is cached by hash(source + locales + context + glossary_version) so a
     * re-save of unchanged content costs no provider call. The three extra
     * parameters are OPTIONAL — the historical signature and behaviour are
     * unchanged for existing callers.
     *
     * @param  string  $text  The text to translate.
     * @param  array  $targetLocales  List of locales to translate to (e.g. ['nl', 'en']).
     * @param  string|null  $context  Optional translation context for the prompt.
     * @param  array<string, array{translations: array<string,string>, do_not_translate: bool}>  $glossary  Site glossary terms.
     * @param  int  $glossaryVersion  Derived glossary version (cache key part).
     * @return array {'detected_locale': string, 'translations': array<string, string>}
     */
    public function translateAndDetect(string $text, array $targetLocales, ?string $context = null, array $glossary = [], int $glossaryVersion = 0): array
    {
        if (empty(trim($text))) {
            return [
                'detected_locale' => app()->getLocale(),
                'translations' => array_combine($targetLocales, array_fill(0, count($targetLocales), '')),
            ];
        }

        $cacheKey = $this->translationCacheKey($text, $targetLocales, $context, $glossary, $glossaryVersion);

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            Log::info('Gemini translation served from cache.', ['cache' => true, 'locales' => $targetLocales]);
            $this->recordCacheHit(AiFeature::Translation);

            return $cached;
        }

        $result = $this->callTranslateProvider($text, $targetLocales, $context, $glossary);

        // CLA-694: only a complete answer is cached — a partial or empty
        // result must be retried, not served from cache for 7 days.
        $complete = collect($targetLocales)->every(fn (string $locale) => filled($result['translations'][$locale] ?? null));

        if ($complete) {
            Cache::put($cacheKey, $result, now()->addDays(7));
        }

        return $result;
    }

    /**
     * G6: cache key = hash(source + locales + context + glossary_version) —
     * a glossary edit changes the version and therefore invalidates every
     * cached translation derived under the old glossary.
     */
    private function translationCacheKey(string $text, array $targetLocales, ?string $context, array $glossary, int $glossaryVersion): string
    {
        return 'ai-trans:'.hash('sha256', serialize([
            $text, $targetLocales, $context, $glossary, $glossaryVersion,
        ]));
    }

    /**
     * CLA-611 (gap G7): batch translation of several source strings to ONE
     * target locale in a SINGLE provider call — max MAX_BATCH_SIZE strings
     * per call (the bulk command groups by locale and chunks). Per-string
     * cache hits are removed from the call first, so repeated content costs
     * nothing (gap G6); results are cached after the call. Resumable by
     * design: callers persist per-item state and only pending items come
     * back in.
     *
     * @param  array<int, string>  $texts
     * @return array<int, array<string, string>> translations keyed by input index => locale
     */
    public function translateBatch(array $texts, string $targetLocale, ?string $context = null, array $glossary = [], int $glossaryVersion = 0): array
    {
        if (count($texts) > self::MAX_BATCH_SIZE) {
            throw new \InvalidArgumentException('translateBatch accepts at most '.self::MAX_BATCH_SIZE.' source strings per call.');
        }

        $results = [];
        $pending = [];

        foreach ($texts as $index => $text) {
            $cacheKey = $this->translationCacheKey($text, [$targetLocale], $context, $glossary, $glossaryVersion);
            $cached = Cache::get($cacheKey);

            if (is_array($cached) && filled($cached['translations'][$targetLocale] ?? null)) {
                $results[$index] = $cached['translations'];
                $this->recordCacheHit(AiFeature::TranslationBatch);

                continue;
            }

            $pending[$index] = [$text, $cacheKey];
        }

        if ($pending === []) {
            return $results;
        }

        // Number pending items 1..n by POSITION; the answer for position p is
        // read from key "p" only and mapped back to the original key.
        $position = [];
        $lines = [];
        $n = 0;

        foreach ($pending as $index => $item) {
            $n++;
            $position[$n] = $index;
            $lines[] = $n.'. '.str_replace(["\r", "\n"], ' ', $item[0]);
        }

        $numbered = implode("\n", $lines);

        $glossaryBlock = $this->glossaryBlock($glossary);
        $contextBlock = filled($context) ? "\nContext (audience/section/field kind — respect it in tone and terminology): {$context}" : '';

        $prompt = <<<PROMPT
Translate each numbered source string to {$targetLocale}. Keep the numbering in the JSON keys.{$contextBlock}
{$glossaryBlock}
Source strings:
{$numbered}

Return JSON: {"translations": {"1": "...", "2": "..."}}
PROMPT;

        try {
            $result = $this->requestStructuredResponse($prompt, AiFeature::TranslationBatch);
        } finally {
            Log::info('Gemini batch translation call.', ['provider_call' => true, 'source_strings' => count($pending), 'locale' => $targetLocale]);
        }

        $translations = is_array($result['translations'] ?? null) ? $result['translations'] : [];

        foreach ($position as $p => $index) {
            [, $cacheKey] = $pending[$index];
            $translated = $translations[(string) $p] ?? null;
            $filled = is_string($translated) && filled($translated);

            $payload = [
                'detected_locale' => app()->getLocale(),
                'translations' => [$targetLocale => $filled ? $translated : ''],
            ];

            if ($filled) {
                Cache::put($cacheKey, $payload, now()->addDays(7));
            }

            $results[$index] = $payload['translations'];
        }

        return $results;
    }

    private function callTranslateProvider(string $text, array $targetLocales, ?string $context, array $glossary): array
    {
        $localesList = implode(', ', $targetLocales);
        $glossaryBlock = $this->glossaryBlock($glossary);
        $contextBlock = filled($context) ? "\nContext (audience/section/field kind — respect it in tone and terminology): {$context}" : '';

        $prompt = <<<PROMPT
Task: Detect source language of "{$text}" and translate to: {$localesList}.{$contextBlock}
{$glossaryBlock}
Return JSON: {"detected_locale": "ISO", "translations": {"code": "text"}}
PROMPT;

        try {
            $result = $this->requestStructuredResponse($prompt, AiFeature::Translation);
        } finally {
            Log::info('Gemini translation call.', ['provider_call' => true, 'locales' => $targetLocales]);
        }

        return [
            'detected_locale' => $result['detected_locale'] ?? 'nl',
            'translations' => $result['translations'] ?? [],
        ];
    }

    /**
     * Render the glossary into prompt instructions (gap G4): pinned
     * translations per locale and invariant brand terms.
     *
     * @param  array<string, array{translations: array<string,string>, do_not_translate: bool}>  $glossary
     */
    private function glossaryBlock(array $glossary): string
    {
        if ($glossary === []) {
            return '';
        }

        $lines = ['Glossary (MUST be respected):'];

        foreach ($glossary as $term => $entry) {
            if (! empty($entry['do_not_translate'])) {
                $lines[] = "- \"{$term}\" is a brand name: keep it unchanged in every locale.";

                continue;
            }

            $pinned = collect($entry['translations'] ?? [])
                ->map(fn ($translation, $locale) => "{$locale}: \"{$translation}\"")
                ->implode(', ');

            if (filled($pinned)) {
                $lines[] = "- \"{$term}\" translates exactly as: {$pinned}.";
            }
        }

        return implode("\n", $lines);
    }

    protected function fallbackResponse(string $text, array $targetLocales): array
    {
        return [
            'detected_locale' => app()->getLocale(),
            'translations' => array_combine($targetLocales, array_fill(0, count($targetLocales), $text)),
        ];
    }

    /**
     * Analyze technician behavior and return archetypes.
     */
    public function analyzeEmployee(array $payload, string $locale = 'nl'): array
    {
        $prompt = 'Analyze this employee data: '.json_encode($payload).". Return JSON with archetype_label, archetype_icon, manager_insight, analysis in {$locale}.";

        return $this->generateStructuredResponse($prompt, AiFeature::EmployeeAnalysis);
    }

    /**
     * Analyze project financial data.
     */
    public function analyzeProject(array $payload, $context): array
    {
        $locale = $context->locale ?? 'nl';
        $prompt = 'Analyze this project data: '.json_encode($payload).". Return JSON: {efficiency_score: int, ai_summary: string, critical_leak: string, golden_rule: string} in {$locale}.";

        $result = $this->generateStructuredResponse($prompt, AiFeature::ProjectAudit);
        $result['full_dna'] = $payload;

        return $result;
    }

    /**
     * Generate caption and alt text for a gallery image in all target locales.
     *
     * @param  array  $projectContext  title, category, client, location, year, description
     * @param  string|null  $userCaption  manual caption source — translated if set; generated if null
     * @param  string|null  $userAlt  manual alt source — translated if set; generated if null
     * @param  array  $locales  target locales, e.g. ['nl','en','fr','de']
     * @return array{caption: array<string,string>, alt: array<string,string>}
     */
    public function generateMediaMetadata(
        array $projectContext,
        ?string $userCaption,
        ?string $userAlt,
        array $locales
    ): array {
        $empty = array_fill_keys($locales, '');

        $contextStr = json_encode($projectContext, JSON_UNESCAPED_UNICODE);
        $localesList = implode(', ', $locales);

        $captionInstruction = ! empty(trim((string) $userCaption))
            ? "Caption source (translate only, do not change meaning): \"{$userCaption}\""
            : 'Generate a concise, descriptive caption (max 15 words) based on the project context.';

        $altInstruction = ! empty(trim((string) $userAlt))
            ? "Alt text source (translate only, do not change meaning): \"{$userAlt}\""
            : 'Generate a concise SEO-friendly alt text (max 12 words) based on the project context.';

        $prompt = <<<PROMPT
You are writing image metadata for a Belgian exterior lighting contractor's portfolio website.
Project context: {$contextStr}

Task 1 — Caption: {$captionInstruction}
Task 2 — Alt text: {$altInstruction}

Return JSON exactly like this, with all {$localesList} locales filled:
{"caption":{"nl":"...","en":"...","fr":"...","de":"..."},"alt":{"nl":"...","en":"...","fr":"...","de":"..."}}
PROMPT;

        $result = $this->generateStructuredResponse($prompt, AiFeature::GalleryMetadata);

        return [
            'caption' => array_merge(
                $empty,
                (isset($result['caption']) && is_array($result['caption'])) ? $result['caption'] : []
            ),
            'alt' => array_merge(
                $empty,
                (isset($result['alt']) && is_array($result['alt'])) ? $result['alt'] : []
            ),
        ];
    }
}
