<?php

namespace Modules\Magazijn\Tests;

use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;

/** KNX-77: the Electro Bertels organization and the site of the `bertels` panel, once per test. */
final class BertelsAccess
{
    public static function organization(): Organization
    {
        $organization = Organization::query()->firstWhere('slug', 'electro-bertels')
            ?? Organization::factory()->create(['slug' => 'electro-bertels']);

        $key = config('organizations.panel_sites.bertels');
        if (! Site::query()->where('key', $key)->exists()) {
            Site::factory()->create([
                'organization_id' => $organization->id,
                'key' => $key,
                'status' => Site::STATUS_ACTIVE,
            ]);
        }

        return $organization;
    }
}
