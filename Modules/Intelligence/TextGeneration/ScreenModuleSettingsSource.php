<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Contracts\TaskSettingsSource;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiTaskSetting;

/**
 * CLA-805: per-module AI provider override — applies to every task of a
 * module unless a per-task screen setting wins first, and itself overrides
 * the global screen setting.
 *
 * Stored in `intelligence_ai_task_settings` with task = 'module:{module}'.
 * Tasks whose module resolves to 'unknown' are skipped: an unattributed task
 * cannot inherit a module override.
 */
final class ScreenModuleSettingsSource implements TaskSettingsSource
{
    public const TASK_PREFIX = 'module:';

    /** @param  class-string<AiTaskSetting>  $model */
    public function __construct(private readonly string $model = AiTaskSetting::class) {}

    public function name(): string
    {
        return 'module_screen';
    }

    public function settingsFor(string $task): ?array
    {
        $module = AiFeature::fromTask($task)->module();

        if ($module === 'unknown') {
            return null;
        }

        $key = self::TASK_PREFIX.$module;

        try {
            $setting = $this->model::query()->where('task', $key)->first();
        } catch (QueryException $e) {
            if ($e->getCode() !== '42S02') {
                throw new TextGenerationException('The module AI screen setting could not be read.');
            }

            Log::warning('[ai.text_generation] screen settings table missing, skipping module override', [
                'task' => $task,
                'module' => $module,
            ]);

            return null;
        }

        return $setting === null ? null : ['provider' => $setting->provider, 'model' => $setting->model];
    }
}
