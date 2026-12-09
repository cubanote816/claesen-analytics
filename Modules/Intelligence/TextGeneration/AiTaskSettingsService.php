<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration;

use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiProvider;
use Modules\Intelligence\Models\AiTaskSetting;

/** CLA-714: writes the screen settings, validated against the allowlist. */
class AiTaskSettingsService
{
    /** Providers selectable on screen ("fake" never is). */
    public const SCREEN_PROVIDERS = ['gemini', 'anthropic'];

    /** @return list<string> tasks declared in config('intelligence.ai.tasks') */
    public static function tasks(): array
    {
        return array_keys(config('intelligence.ai.tasks', []));
    }

    /** @return array<string, string> provider => label (config providers + active DB providers) */
    public static function providerOptions(): array
    {
        $options = [];

        foreach (self::SCREEN_PROVIDERS as $provider) {
            if (is_array(config("intelligence.ai.providers.{$provider}"))) {
                $options[$provider] = (string) config("intelligence.ai.providers.{$provider}.label", $provider);
            }
        }

        // DB-registered providers (CLA-811).
        foreach (AiProvider::query()->active()->orderBy('label')->get() as $p) {
            $options[$p->key] = $p->label;
        }

        return $options;
    }

    /** @return list<string> */
    public static function models(?string $provider): array
    {
        if (! array_key_exists((string) $provider, self::providerOptions())) {
            return [];
        }

        // Config provider.
        $configModels = config("intelligence.ai.providers.{$provider}.models");
        if (is_array($configModels)) {
            return array_values($configModels);
        }

        // DB provider (CLA-811).
        return AiProvider::query()->where('key', $provider)->active()->first()?->models ?? [];
    }

    /** @throws TextGenerationException */
    public function save(string $task, string $provider, string $model, ?int $userId): AiTaskSetting
    {
        $this->assertAllowed($task, $provider, $model);

        return DB::transaction(function () use ($task, $provider, $model, $userId): AiTaskSetting {
            // Locked read: a concurrent clear either finishes first (we create) or waits.
            $setting = AiTaskSetting::query()->where('task', $task)->lockForUpdate()->first()
                ?? new AiTaskSetting(['task' => $task]);

            // A save that changes nothing is a no-op: no write, no audit entry, and
            // updated_by keeps pointing at whoever really made the current choice.
            if ($setting->exists && $setting->provider === $provider && $setting->model === $model) {
                return $setting;
            }

            $setting->fill(['provider' => $provider, 'model' => $model, 'updated_by' => $userId])->save();

            // Never report a save that did not land (the row vanished under us).
            if (! AiTaskSetting::query()->whereKey($setting->getKey())->where('provider', $provider)->where('model', $model)->exists()) {
                throw new TextGenerationException('The AI setting was changed by someone else meanwhile. Reload and try again.');
            }

            return $setting;
        });
    }

    public function clear(string $task): void
    {
        DB::transaction(fn () => AiTaskSetting::query()->where('task', $task)->lockForUpdate()->get()->each->delete());
    }

    /** @throws TextGenerationException */
    public function assertAllowed(string $task, string $provider, string $model): void
    {
        if (! in_array($task, self::tasks(), true)) {
            throw new TextGenerationException("Unknown AI task \"{$task}\".");
        }

        if (! array_key_exists($provider, self::providerOptions())) {
            throw new TextGenerationException("Provider \"{$provider}\" cannot be chosen on screen.");
        }

        $allowed = self::models($provider);

        if (! in_array($model, $allowed, true)) {
            throw new TextGenerationException("Model \"{$model}\" is not allowed for provider \"{$provider}\".");
        }
    }
}
