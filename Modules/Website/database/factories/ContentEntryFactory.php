<?php

declare(strict_types=1);

namespace Modules\Website\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Models\Site;
use Modules\Website\Models\ContentEntry;

class ContentEntryFactory extends Factory
{
    protected $model = ContentEntry::class;

    public function definition(): array
    {
        return [
            'site_id' => fn () => Site::query()->where('key', Site::CLAESEN_KEY)->value('id')
                ?? Site::factory()->create(['key' => Site::CLAESEN_KEY])->id,
            'page' => 'home',
            'section' => 'hero',
            'key' => 'kicker',
            'item_index' => ContentEntry::NO_ITEM,
            'value' => ['nl' => $this->faker->sentence(3), 'en' => $this->faker->sentence(3)],
            'translation_mode' => ContentEntry::TRANSLATION_MODE_AUTO,
            'sort' => 0,
        ];
    }

    public function review(): static
    {
        return $this->state(fn () => ['translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW]);
    }
}
