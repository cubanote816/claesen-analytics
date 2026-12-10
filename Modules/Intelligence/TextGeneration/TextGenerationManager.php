<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Contracts\TaskSettingsSource;
use Modules\Intelligence\Contracts\TextGenerationProvider;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiProvider;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\TextGeneration\Drivers\AnthropicTextGenerationDriver;
use Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver;
use Modules\Intelligence\TextGeneration\Drivers\GeminiTextGenerationDriver;
use Modules\Intelligence\TextGeneration\Drivers\OpenAiCompatibleDriver;

/**
 * CLA-714: picks the AI provider and model for a task, so changing them
 * never needs a code change.
 *
 * Resolution: each TaskSettingsSource is asked in order; the first one that
 * names a provider or a model for the task wins. A model without a provider
 * uses the default provider. A provider without a model uses the default
 * model if it is the default provider, else its first allowed model. With no
 * source, config('intelligence.ai.default') applies. Resolution happens on
 * every generate() call, so a saved change applies to the next call.
 * Unknown providers and models outside config('intelligence.ai.providers.*.models')
 * fail closed. The "fake" provider is refused in production.
 *
 * Logs carry task, provider, model, duration and tokens, never the prompt,
 * the system instruction or the answer.
 */
class TextGenerationManager
{
    public const PROVIDERS = ['gemini', 'anthropic', 'fake'];

    /** @param  list<TaskSettingsSource>  $sources */
    public function __construct(
        private readonly Container $container,
        private readonly array $sources,
    ) {}

    /**
     * @param  string|null  $skipSource  ignore one source by name, e.g. "screen" to see what
     *                                   clearing the screen setting would switch to
     * @return array{provider: string, model: string, source: string}
     */
    public function resolve(string $task, ?string $skipSource = null): array
    {
        $defaultProvider = (string) config('intelligence.ai.default.provider');
        $defaultModel = (string) config('intelligence.ai.default.model');

        foreach ($this->sources as $source) {
            if ($skipSource !== null && $source->name() === $skipSource) {
                continue;
            }

            $settings = $source->settingsFor($task);
            $provider = $settings['provider'] ?? null;
            $model = $settings['model'] ?? null;

            if (blank($provider) && blank($model)) {
                continue;
            }

            $provider = filled($provider) ? $provider : $defaultProvider;

            if (blank($model)) {
                if ($provider === $defaultProvider) {
                    $model = $defaultModel;
                } elseif (is_array(config("intelligence.ai.providers.{$provider}.models"))) {
                    $model = config("intelligence.ai.providers.{$provider}.models")[0] ?? '';
                } else {
                    $model = AiProvider::query()->where('key', $provider)->active()->first()?->models[0] ?? '';
                }
            }

            return $this->validated((string) $provider, (string) $model, $source->name());
        }

        return $this->validated($defaultProvider, $defaultModel, 'default_config');
    }

    /**
     * CLA-806: resolves the Gemini model for a feature via the full settings
     * chain (task → module → global → config default).
     *
     * Returns null when no explicit override was set (source is 'default_config'),
     * when the resolved provider is not 'gemini', or when the feature cannot
     * be mapped. Null means "use your own default" (the URL-embedded model).
     *
     * Features with a task() use the full chain. Features without a task()
     * use the module key (e.g. 'module:fieldops') which skips the per-task
     * source but still picks up module-level and global overrides.
     */
    public function resolveGeminiModelForFeature(AiFeature $feature): ?string
    {
        $task = $feature->task();

        if ($task === null) {
            $module = $feature->module();
            if ($module === 'unknown') {
                return null;
            }
            $task = ScreenModuleSettingsSource::TASK_PREFIX.$module;
        }

        $result = $this->resolve($task);

        if ($result['source'] === 'default_config') {
            return null;
        }

        return $result['provider'] === 'gemini' ? $result['model'] : null;
    }

    /** @throws TextGenerationException */
    public function generate(TextGenerationRequest $request): TextGenerationResult
    {
        $resolved = $this->resolve($request->task);

        return $this->run($resolved['provider'], $resolved['model'], $request);
    }

    /**
     * Connection check for the settings screen: a minimal prompt to an
     * explicit provider and model (validated like any resolution).
     *
     * @throws TextGenerationException
     */
    public function test(string $provider, string $model): TextGenerationResult
    {
        $this->validated($provider, $model, 'connection_test');

        return $this->run($provider, $model, new TextGenerationRequest(
            task: 'connection_test',
            prompt: 'Reply with the single word OK.',
            // CLA-802: thinking models (Gemini 2.5) count their thinking against this cap;
            // 16 left no room to answer. The prompt still asks for one word.
            maxTokens: 1024,
        ));
    }

    /** @throws TextGenerationException */
    private function run(string $provider, string $model, TextGenerationRequest $request): TextGenerationResult
    {
        $resolved = ['provider' => $provider, 'model' => $model];

        // The whole schema is checked before any provider call, not only the parts an answer reaches.
        if ($request->jsonSchema !== null) {
            ProviderSchema::assertSupported($request->jsonSchema);
        }

        $startedAt = hrtime(true);

        try {
            $result = $this->driver($resolved['provider'], $resolved['model'])->generate($request);
        } catch (\Throwable $e) {
            Log::warning('[ai.text_generation]', [
                'task' => $request->task,
                'provider' => $resolved['provider'],
                'model' => $resolved['model'],
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'ok' => false,
                'error' => class_basename($e),
            ]);

            throw $e instanceof TextGenerationException
                ? $e
                : new TextGenerationException('The AI request failed ('.class_basename($e).').');
        }

        Log::info('[ai.text_generation]', [
            'task' => $request->task,
            'provider' => $result->provider,
            'model' => $result->model,
            'duration_ms' => $result->durationMs,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'ok' => true,
        ]);

        return $result;
    }

    /** @return array{provider: string, model: string, source: string} */
    private function validated(string $provider, string $model, string $source): array
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            // Check DB-registered providers before rejecting.
            $dbProvider = AiProvider::query()->where('key', $provider)->active()->first();

            if ($dbProvider === null) {
                throw new TextGenerationException("Unknown AI provider \"{$provider}\".");
            }

            if (! in_array($model, $dbProvider->models ?? [], true)) {
                throw new TextGenerationException("Model \"{$model}\" is not allowed for provider \"{$provider}\".");
            }

            return ['provider' => $provider, 'model' => $model, 'source' => $source];
        }

        if ($provider === 'fake') {
            if ($this->container->environment('production')) {
                throw new TextGenerationException('The fake AI provider is not allowed in production.');
            }
        } elseif (! in_array($model, config("intelligence.ai.providers.{$provider}.models", []), true)) {
            throw new TextGenerationException("Model \"{$model}\" is not allowed for provider \"{$provider}\".");
        }

        return ['provider' => $provider, 'model' => $model, 'source' => $source];
    }

    private function driver(string $provider, string $model): TextGenerationProvider
    {
        $timeout = (int) config('intelligence.ai.timeout', 30);

        if (! in_array($provider, self::PROVIDERS, true)) {
            return $this->openAiCompatDriver($provider, $model, $timeout);
        }

        return match ($provider) {
            'gemini' => new GeminiTextGenerationDriver($this->container->make(GeminiService::class), $model, $timeout),
            'anthropic' => new AnthropicTextGenerationDriver($this->container->make(AnthropicMessageClient::class), $model, $timeout),
            'fake' => $this->container->make(FakeTextGenerationDriver::class)->usingModel($model),
        };
    }

    private function openAiCompatDriver(string $providerKey, string $model, int $timeout): OpenAiCompatibleDriver
    {
        $dbProvider = AiProvider::query()->where('key', $providerKey)->active()->first();

        if ($dbProvider === null) {
            throw new TextGenerationException("Provider \"{$providerKey}\" is no longer available.");
        }

        return new OpenAiCompatibleDriver(
            providerKey: $dbProvider->key,
            baseUrl: $dbProvider->base_url,
            apiKeyEnvVar: $dbProvider->api_key_env_var,
            model: $model,
            timeoutSeconds: $timeout,
        );
    }
}
