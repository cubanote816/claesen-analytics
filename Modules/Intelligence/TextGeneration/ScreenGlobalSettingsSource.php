<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Contracts\TaskSettingsSource;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiTaskSetting;

/**
 * CLA-805: global AI provider override — applies to every task unless a
 * per-module or per-task screen setting wins first.
 *
 * Stored in `intelligence_ai_task_settings` with task = '__global__'.
 * Same fail-closed behaviour as ScreenTaskSettingsSource: a missing table
 * falls back gracefully; any other read error fails closed.
 */
final class ScreenGlobalSettingsSource implements TaskSettingsSource
{
    public const TASK_KEY = '__global__';

    /** @param  class-string<AiTaskSetting>  $model */
    public function __construct(private readonly string $model = AiTaskSetting::class) {}

    public function name(): string
    {
        return 'global_screen';
    }

    public function settingsFor(string $task): ?array
    {
        try {
            $setting = $this->model::query()->where('task', self::TASK_KEY)->first();
        } catch (QueryException $e) {
            if ($e->getCode() !== '42S02') {
                throw new TextGenerationException('The global AI screen setting could not be read.');
            }

            Log::warning('[ai.text_generation] screen settings table missing, skipping global override', ['task' => $task]);

            return null;
        }

        return $setting === null ? null : ['provider' => $setting->provider, 'model' => $setting->model];
    }
}
