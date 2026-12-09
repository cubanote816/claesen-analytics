<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration;

use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiProvider;
use Modules\Intelligence\Models\AiTaskSetting;

/** CLA-714 / CLA-805: writes the screen settings, validated against the allowlist. */
class AiTaskSettingsService
{
    /** Providers selectable on screen ("fake" never is). */
    public const SCREEN_PROVIDERS = ['gemini', 'anthropic'];

    /** @return list<string> all tasks declared in config('intelligence.ai.tasks') */
    public static function tasks(): array
    {
        return array_keys(config('intelligence.ai.tasks', []));
    }

    /** @return list<string> tasks that can be overridden on screen (locked !== true) */
    public static function editableTasks(): array
    {
        return array_keys(array_filter(
            config('intelligence.ai.tasks', []),
            static fn (array $t): bool => ($t['locked'] ?? false) !== true,
        ));
    }

    /** @return list<string> tasks that are view-only on screen (locked === true) */
    public static function readonlyTasks(): array
    {
        return array_keys(array_filter(
            config('intelligence.ai.tasks', []),
            static fn (array $t): bool => ($t['locked'] ?? false) === true,
        ));
    }

    /**
     * CLA-805: unique modules that own at least one AiFeature, alphabetically.
     * Derived from the full AiFeature enum so every AI-consuming module appears
     * regardless of whether it has a task-level config entry yet.
     * 'unknown' is excluded — unattributed features have no module to group under.
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        $modules = [];

        foreach (AiFeature::cases() as $feature) {
            $module = $feature->module();

            if ($module !== 'unknown' && ! in_array($module, $modules, true)) {
                $modules[] = $module;
            }
        }

        sort($modules);

        return $modules;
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

        return $this->upsert($task, $provider, $model, $userId);
    }

    /**
     * CLA-805: save the global default override (applies to all tasks).
     *
     * @throws TextGenerationException
     */
    public function saveGlobal(string $provider, string $model, ?int $userId): AiTaskSetting
    {
        $this->assertProviderModel($provider, $model);

        return $this->upsert(ScreenGlobalSettingsSource::TASK_KEY, $provider, $model, $userId);
    }

    public function clearGlobal(): void
    {
        $this->clearKey(ScreenGlobalSettingsSource::TASK_KEY);
    }

    /**
     * CLA-805: save a module-level override (applies to all tasks of that module).
     *
     * @throws TextGenerationException
     */
    public function saveModule(string $module, string $provider, string $model, ?int $userId): AiTaskSetting
    {
        $this->assertProviderModel($provider, $model);

        return $this->upsert(ScreenModuleSettingsSource::TASK_PREFIX.$module, $provider, $model, $userId);
    }

    public function clearModule(string $module): void
    {
        $this->clearKey(ScreenModuleSettingsSource::TASK_PREFIX.$module);
    }

    public function clear(string $task): void
    {
        $this->clearKey($task);
    }

    /** @throws TextGenerationException */
    public function assertAllowed(string $task, string $provider, string $model): void
    {
        if (! in_array($task, self::tasks(), true)) {
            throw new TextGenerationException("Unknown AI task \"{$task}\".");
        }

        $this->assertProviderModel($provider, $model);
    }

    // -------------------------------------------------------------------------

    /** @throws TextGenerationException */
    public function assertProviderModel(string $provider, string $model): void
    {
        if (! array_key_exists($provider, self::providerOptions())) {
            throw new TextGenerationException("Provider \"{$provider}\" cannot be chosen on screen.");
        }

        if (! in_array($model, self::models($provider), true)) {
            throw new TextGenerationException("Model \"{$model}\" is not allowed for provider \"{$provider}\".");
        }
    }

    private function upsert(string $key, string $provider, string $model, ?int $userId): AiTaskSetting
    {
        return DB::transaction(function () use ($key, $provider, $model, $userId): AiTaskSetting {
            // Locked read: a concurrent clear either finishes first (we create) or waits.
            $setting = AiTaskSetting::query()->where('task', $key)->lockForUpdate()->first()
                ?? new AiTaskSetting(['task' => $key]);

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

    private function clearKey(string $key): void
    {
        DB::transaction(fn () => AiTaskSetting::query()->where('task', $key)->lockForUpdate()->get()->each->delete());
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
