<?php

namespace Modules\Intelligence\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\GeminiProviderException;

class GeminiService
{
    /** CLA-611 (gap G7): hard cap on source strings per provider call. */
    public const MAX_BATCH_SIZE = 20;

    /** CLA-780 S7: every HTTP POST actually sent to the provider (incl. a transport retry). */
    private int $providerPosts = 0;

    public function __construct(
        protected GoogleServiceAccountAuthService $auth,
        protected AiUsageRecorder $usage = new AiUsageRecorder,
        // CLA-773 (S5): the CLA-732/737 hardening lives in this gate. The endpoint is
        // read, validated and sent through VertexGeminiHttp only; there is no
        // hard-coded fallback, so a missing endpoint fails closed.
        protected VertexGeminiHttp $vertex = new VertexGeminiHttp,
    ) {}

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
     * CLA-702: the ONLY entry point for feature code (translation, audits,
     * analyses, assistants). Sends one Gemini request to the configured URL,
     * generationConfig and the optional system instruction verbatim.
     * Returns the first candidate's answer text, or null when the response has
     * none. Transport errors are retried once; HTTP errors are never retried.
     * Records one usage event per call (CLA-703).
     *
     * @param  array<string, mixed>  $generationConfig
     * @return string|null answer text
     *
     * @throws GeminiProviderException no endpoint, no token, transport error, or HTTP failure
     */
    public function generateText(
        string $prompt,
        array $generationConfig = ['response_mime_type' => 'application/json', 'temperature' => 0.2],
        ?string $systemInstruction = null,
        ?AiFeature $feature = null,
    ): ?string {
        $feature ??= AiFeature::Unattributed;
        $startedAt = hrtime(true);

        // CLA-806: consult the per-task / per-module / global resolution chain so a
        // model override set on the AI providers screen takes effect immediately.
        // Falls back to the URL-embedded model when no explicit override is set.
        $overrideModel = $this->resolveModelOverride($feature);
        $model = $overrideModel ?? $this->modelFromUrl();

        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => $generationConfig,
        ];

        if ($systemInstruction !== null) {
            $payload['system_instruction'] = ['parts' => [['text' => $systemInstruction]]];
        }

        $baseUrl = $this->safeEndpoint($feature, $startedAt, $model);

        // Substitute the model in the URL path when an override was resolved.
        $url = $overrideModel !== null
            ? ($this->urlWithModel($baseUrl, $overrideModel) ?? $baseUrl)
            : $baseUrl;

        $response = $this->sendRequest(
            $url,
            $payload,
            $model,
            (int) config('services.gemini.timeout', 30),
            $feature,
            $startedAt,
            markTransportFailures: true,
        );

        $text = $response->json('candidates.0.content.parts.0.text');

        // A 200 without answer text (safety block) is a failure that still bills tokens.
        $answered = is_string($text) && $text !== '';
        $this->recordUsage($feature, $startedAt, $response, $model, $answered ? null : new GeminiProviderException('no answer text'), 'no_answer_text');

        return is_string($text) ? $text : null;
    }

    /**
     * CLA-714: one generateContent call for TextGenerationManager, with the
     * model, optional system instruction and optional JSON response schema
     * chosen by the caller. The model replaces the one in the configured URL.
     * Feature code must use generateText() (CLA-611 keeps the configured URL).
     *
     * Logs never include the prompt or the answer. Records one usage event (CLA-703).
     *
     * @param  array<string, mixed>|null  $responseSchema
     * @return array{text: string, input_tokens: ?int, output_tokens: ?int}
     *
     * @throws GeminiProviderException no token, HTTP failure, transport error, or no answer text
     */
    public function generateContent(
        string $model,
        string $prompt,
        ?string $system = null,
        ?array $responseSchema = null,
        ?int $maxTokens = null,
        ?float $temperature = null,
        int $timeoutSeconds = 30,
        ?AiFeature $feature = null,
    ): array {
        $feature ??= AiFeature::Unattributed;
        $startedAt = hrtime(true);

        // Validated BEFORE it is rebuilt below: rebuilding drops userinfo, which
        // would otherwise hide an unsafe configured URL.
        $base = $this->safeEndpoint($feature, $startedAt, $model);

        $url = $this->urlWithModel($base, $model);

        if ($url === null) {
            // e.g. a deployed endpoint URL: the chosen model would not be the one called.
            $exception = new GeminiProviderException('The configured Gemini URL does not name a model, so the model cannot be chosen.');
            $this->recordFailure($feature, $startedAt, $exception, 'missing_endpoint', $model);

            throw $exception;
        }

        $payload = ['contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]]];

        if ($system !== null) {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        $generationConfig = array_filter([
            'responseMimeType' => $responseSchema !== null ? 'application/json' : null,
            'responseSchema' => $responseSchema,
            'maxOutputTokens' => $maxTokens,
            'temperature' => $temperature,
        ], fn ($value) => $value !== null);

        if ($generationConfig !== []) {
            $payload['generationConfig'] = $generationConfig;
        }

        $response = $this->sendRequest($url, $payload, $model, $timeoutSeconds, $feature, $startedAt);

        $text = $response->json('candidates.0.content.parts.0.text');
        $answered = is_string($text) && $text !== '';

        $this->recordUsage($feature, $startedAt, $response, $model, $answered ? null : new GeminiProviderException('no answer text'), 'no_answer_text');

        if (! is_string($text)) {
            // CLA-802: a thinking model (2.5) spends maxOutputTokens on thinking and can stop at
            // the limit before writing any text. Say so, instead of a vague "no answer".
            throw new GeminiProviderException($response->json('candidates.0.finishReason') === 'MAX_TOKENS'
                ? 'Gemini stopped at the output token limit before writing an answer.'
                : 'Gemini response had no answer text.');
        }

        return [
            'text' => $text,
            'input_tokens' => $response->json('usageMetadata.promptTokenCount'),
            'output_tokens' => $response->json('usageMetadata.candidatesTokenCount'),
        ];
    }

    /**
     * CLA-773 (S5): the configured endpoint, validated by VertexGeminiHttp
     * BEFORE any token is fetched. An empty URL fails closed as a missing
     * endpoint; one that is not https, carries userinfo or a port, or is not a
     * Google Vertex (aiplatform) host is refused. Nothing is requested and
     * the log carries the exception class only, never the URL.
     *
     * @throws GeminiProviderException
     */
    private function safeEndpoint(AiFeature $feature, int $startedAt, ?string $model): string
    {
        if ($this->vertex->configuredUrl() === '') {
            Log::error('Gemini: the endpoint is not configured; request not sent.');

            $exception = new GeminiProviderException('Gemini endpoint is not configured.');
            $this->recordFailure($feature, $startedAt, $exception, 'missing_endpoint', $model);

            throw $exception;
        }

        try {
            return $this->vertex->endpoint();
        } catch (UnsafeVertexEndpointException $e) {
            Log::error('Gemini: endpoint refused ('.class_basename($e).'); request not sent.');

            $exception = new GeminiProviderException('Gemini endpoint was refused as unsafe.');
            $this->recordFailure($feature, $startedAt, $exception, 'unsafe_endpoint', $model);

            throw $exception;
        }
    }

    /**
     * The ONLY place that sends a Gemini HTTP request. $url must come from
     * safeEndpoint(). Fails closed without a token, sends through
     * VertexGeminiHttp (never following a redirect) with the CLA-702 timeouts,
     * retries once on a connection error only, treats any non-2xx as a failure
     * and records the failure outcomes (success is recorded by the caller,
     * which reads the answer). Logs carry the status or the exception class,
     * never a body or a message.
     *
     * @param  array<string, mixed>  $payload
     * @param  bool  $markTransportFailures  true: the thrown exception has a previous one (class name only, so callers can tell a transport failure from a token or HTTP one); false: none (CLA-714)
     *
     * @throws GeminiProviderException
     */
    private function sendRequest(string $url, array $payload, ?string $model, int $timeout, AiFeature $feature, int $startedAt, bool $markTransportFailures = false): Response
    {
        $payload = $this->shapeGenerationConfig($payload, $this->modelFromPath($url));

        $token = $this->auth->getAccessToken();

        if (empty($token)) {
            Log::error('Gemini: could not obtain a service account access token.');

            $exception = new GeminiProviderException('Gemini access token could not be obtained.', GeminiProviderException::MISSING_TOKEN);
            $this->recordFailure($feature, $startedAt, $exception, 'missing_token', $model);

            throw $exception;
        }

        $attempts = 2;

        for ($attempt = 1; ; $attempt++) {
            try {
                $this->providerPosts++;

                $response = $this->vertex->request($token)
                    ->timeout($timeout)
                    ->connectTimeout((int) config('services.gemini.connect_timeout', 10))
                    ->post($url, $payload);

                break;
            } catch (ConnectionException $e) {
                if ($attempt < $attempts) {
                    Sleep::for(500)->milliseconds();

                    continue;
                }

                throw $this->transportFailure($e, $feature, $startedAt, $model, $markTransportFailures);
            } catch (\Exception $e) {
                throw $this->transportFailure($e, $feature, $startedAt, $model, $markTransportFailures);
            }
        }

        // Not successful() === a 3xx (redirects are not followed) as much as a 4xx/5xx.
        if (! $response->successful()) {
            Log::error('Gemini request failed with HTTP '.$response->status().'.');

            $exception = new GeminiProviderException('Gemini request failed with HTTP '.$response->status().'.');
            $this->recordFailure($feature, $startedAt, $exception, 'http_'.$response->status(), $model);

            throw $exception;
        }

        return $response;
    }

    /**
     * CLA-729: the ONLY place that adapts generationConfig to the model called.
     * Gemini >= 3 ignores temperature/topK/topP and takes thinkingLevel instead;
     * a 2.x or unparseable model keeps the payload as built. An empty
     * generationConfig is never sent.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function shapeGenerationConfig(array $payload, ?string $model): array
    {
        $config = is_array($payload['generationConfig'] ?? null) ? $payload['generationConfig'] : [];

        if ($model !== null && preg_match('/^gemini-(\d+)/', $model, $matches) === 1 && (int) $matches[1] >= 3) {
            foreach (['temperature', 'topK', 'topP', 'top_k', 'top_p'] as $key) {
                unset($config[$key]);
            }

            $config['thinkingConfig'] ??= ['thinkingLevel' => 'MINIMAL'];
        }

        if ($config === []) {
            unset($payload['generationConfig']);
        } else {
            $payload['generationConfig'] = $config;
        }

        return $payload;
    }

    private function transportFailure(\Exception $e, AiFeature $feature, int $startedAt, ?string $model, bool $markTransportFailures): GeminiProviderException
    {
        // The class only: a transport message can echo the URL or response details,
        // so the original exception is never chained, only a marker carrying its class.
        Log::error('Gemini transport error: '.class_basename($e));
        $exception = new GeminiProviderException(
            'Gemini request failed ('.class_basename($e).').',
            0,
            $markTransportFailures ? new \RuntimeException(class_basename($e)) : null,
        );

        $this->recordFailure($feature, $startedAt, $exception, 'transport', $model);

        return $exception;
    }

    /**
     * CLA-703: usage metadata only — never the prompt or the answer text.
     * output_tokens counts every billed output token (candidates + thoughts).
     */
    private function recordUsage(AiFeature $feature, int $startedAt, Response $response, ?string $model, ?\Throwable $failure = null, ?string $reason = null): void
    {
        $usage = $response->json('usageMetadata');
        $usage = is_array($usage) ? $usage : [];
        $thoughts = $this->tokenCount($usage['thoughtsTokenCount'] ?? null);
        $candidates = $this->tokenCount($usage['candidatesTokenCount'] ?? null);
        $modelVersion = $response->json('modelVersion');

        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: $feature,
            model: is_string($modelVersion) && $modelVersion !== '' ? $modelVersion : $model,
            status: $failure === null ? AiUsageRecorder::STATUS_SUCCESS : AiUsageRecorder::STATUS_ERROR,
            inputTokens: $this->tokenCount($usage['promptTokenCount'] ?? null),
            outputTokens: $candidates === null && $thoughts === null ? null : ($candidates ?? 0) + ($thoughts ?? 0),
            cachedInputTokens: $this->tokenCount($usage['cachedContentTokenCount'] ?? null),
            reasoningTokens: $thoughts,
            latencyMs: $this->elapsedMs($startedAt),
            error: $failure === null ? null : AiUsageRecorder::describe($failure, $reason),
        );
    }

    private function recordFailure(AiFeature $feature, int $startedAt, \Throwable $exception, string $reason, ?string $model): void
    {
        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: $feature,
            model: $model,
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

    /**
     * CLA-729: the model actually called is the one in the URL path (generateContent
     * has already swapped its model in). A model mentioned only in the query or
     * fragment is not the one called.
     */
    private function modelFromPath(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return preg_match('#/models/([^/:]+):#', $path, $matches) === 1 ? $matches[1] : null;
    }

    private function modelFromUrl(): ?string
    {
        $url = $this->vertex->configuredUrl();

        return $url !== '' && preg_match('#models/([^/:?]+):#', $url, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * CLA-806: consults TextGenerationManager lazily to avoid a circular DI
     * dependency (Manager → GeminiDriver → GeminiService → Manager).
     * Returns null when no explicit override is configured (source is
     * 'default_config') or when the resolved provider is not 'gemini'.
     */
    private function resolveModelOverride(AiFeature $feature): ?string
    {
        try {
            return app(\Modules\Intelligence\TextGeneration\TextGenerationManager::class)
                ->resolveGeminiModelForFeature($feature);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * CLA-806 / CLA-714: replaces the model segment in a Vertex AI URL path.
     * Returns null when the URL does not follow the expected /models/<name>:
     * pattern, so callers fall back to the original URL.
     */
    private function urlWithModel(string $url, string $model): ?string
    {
        $parts = parse_url($url) ?: [];
        $path = preg_replace('#/models/[^/:]+:#', '/models/'.rawurlencode($model).':', $parts['path'] ?? '', 1, $replaced);

        if ($replaced !== 1 || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .$path
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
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
        $content = $this->generateText($prompt, feature: $feature);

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
     * CLA-780 S7: `$providerCalls` (optional, by reference) is SET to the number of HTTP POSTs
     * this call actually sent to the provider for the batch: 0 when the batch is answered from
     * the cache or the request fails closed before sending (no endpoint / no token), 2 when a
     * connection error is retried once. It is updated even when the request throws. Callers use
     * it to enforce a cap on real provider POSTs without a separate (racy) cache pre-check.
     *
     * @param  array<int, string>  $texts
     * @return array<int, array<string, string>> translations keyed by input index => locale
     */
    public function translateBatch(array $texts, string $targetLocale, ?string $context = null, array $glossary = [], int $glossaryVersion = 0, ?int &$providerCalls = null): array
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
            $providerCalls = 0; // answered from the cache: no POST

            return $results;
        }

        // Number pending items 1..n by POSITION; the answer for position p is
        // read from key "p" only and mapped back to the original key.
        $position = [];
        $items = [];
        $n = 0;

        foreach ($pending as $index => $item) {
            $n++;
            $position[$n] = $index;
            // CLA-780 S4: the original text, line breaks included — JSON escapes them,
            // so a multi-paragraph text stays ONE item on ONE prompt line.
            $items[(string) $n] = $item[0];
        }

        $numbered = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        $glossaryBlock = $this->glossaryBlock($glossary);
        $contextBlock = filled($context) ? "\nContext (audience/section/field kind — respect it in tone and terminology): {$context}" : '';

        $prompt = <<<PROMPT
Translate each numbered source string to {$targetLocale}. Keep the numbering in the JSON keys.{$contextBlock}
{$glossaryBlock}
Source strings (JSON object keyed by position; line breaks inside a string belong to that string — keep them in the translation):
{$numbered}

Return JSON: {"translations": {"1": "...", "2": "..."}}
PROMPT;

        // Count real POSTs only: none when the endpoint or token is missing (fail closed),
        // two when a transport retry resends the request.
        $postsBefore = $this->providerPosts;

        try {
            $result = $this->requestStructuredResponse($prompt, AiFeature::TranslationBatch);
        } finally {
            $providerCalls = $this->providerPosts - $postsBefore; // POSTs sent by THIS call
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
Return JSON: {"detected_locale": "ISO", "confidence": "high|medium|low", "translations": {"code": "text"}}
"confidence" is how sure you are of detected_locale: "high" only when the text is unambiguously in that language.
PROMPT;

        try {
            $result = $this->requestStructuredResponse($prompt, AiFeature::Translation);
        } finally {
            Log::info('Gemini translation call.', ['provider_call' => true, 'locales' => $targetLocales]);
        }

        $detected = $result['detected_locale'] ?? null;
        // No usable detected_locale: the legacy 'nl' default below is a guess, never a detection,
        // so its confidence is dropped (otherwise a malformed answer could relocate text).
        $confidence = is_string($detected) && trim($detected) !== '' ? ($result['confidence'] ?? null) : null;

        // CLA-780 S1: the job relocates the source text only on a `high` detection. Normalised
        // here so "NL" / "High" count; anything else is null = not reliable (also every result
        // cached before this field existed).
        return [
            'detected_locale' => is_string($detected) && trim($detected) !== '' ? strtolower(trim($detected)) : 'nl',
            'detected_confidence' => is_string($confidence) ? strtolower(trim($confidence)) : null,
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
