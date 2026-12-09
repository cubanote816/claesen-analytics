<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CLA-811: an OpenAI-compatible (or future) provider registered from the UI.
 * Config providers (gemini, anthropic) are never stored here.
 * API keys are never stored here — only the env-var name that holds the key.
 *
 * @property string $id
 * @property string $key        slug used as provider identifier in task settings
 * @property string $label
 * @property string $driver     'openai_compat'
 * @property string $base_url
 * @property string $api_key_env_var
 * @property list<string> $models
 * @property bool $is_active
 * @property int|null $created_by_user_id
 */
class AiProvider extends Model
{
    use HasUuids;

    protected $table = 'intelligence_ai_providers';

    protected $fillable = [
        'key',
        'label',
        'driver',
        'base_url',
        'api_key_env_var',
        'models',
        'is_active',
        'created_by_user_id',
    ];

    protected $casts = [
        'models' => 'array',
        'is_active' => 'boolean',
    ];

    /** @param  Builder<AiProvider>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by_user_id');
    }

    /**
     * Config shape consumed by AiTaskSettingsService and TextGenerationManager.
     *
     * @return array{label: string, models: list<string>, driver: string, base_url: string, api_key_env_var: string}
     */
    public function toProviderConfig(): array
    {
        return [
            'label' => $this->label,
            'models' => $this->models ?? [],
            'driver' => $this->driver,
            'base_url' => $this->base_url,
            'api_key_env_var' => $this->api_key_env_var,
        ];
    }
}
