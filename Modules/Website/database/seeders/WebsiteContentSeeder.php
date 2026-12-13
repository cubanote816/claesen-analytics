<?php

declare(strict_types=1);

namespace Modules\Website\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Core\Models\Site;

/**
 * CLA-798 T5: the web-v5 home copy as the first content of the Claesen site (NL source,
 * FR/EN/DE pending review). Same as `php artisan website:import-content`: an address that
 * already has a row is left untouched, so a human edit survives any re-run. No-op when the
 * Claesen site row does not exist. Not part of any automatic seeding: run it with
 * `php artisan db:seed --class="Modules\Website\Database\Seeders\WebsiteContentSeeder"`.
 */
class WebsiteContentSeeder extends Seeder
{
    private const FILE = __DIR__.'/../data/content/claesen-home.json';

    public function run(): void
    {
        if (! Site::query()->where('key', Site::CLAESEN_KEY)->exists()) {
            $this->command?->warn(sprintf('WebsiteContentSeeder: no "%s" site; nothing seeded.', Site::CLAESEN_KEY));

            return;
        }

        $code = Artisan::call('website:import-content', ['file' => self::FILE]);
        $this->command?->line(trim(Artisan::output()));

        if ($code !== 0) {
            throw new \RuntimeException('WebsiteContentSeeder: the committed content file failed validation.');
        }
    }
}
