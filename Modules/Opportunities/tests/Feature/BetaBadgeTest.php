<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Filament\Resources\CommercialPreferenceResource;
use Modules\Opportunities\Filament\Resources\OpportunityResource;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-618 (OPP-027) — the two Opportunities screens carry the same BETA marker
 * as the works-lead list, at the user's request.
 *
 * The tooltip is asserted through the translation, so a missing key fails here
 * instead of rendering as `opportunities::resource.beta_tooltip` on screen.
 */
class BetaBadgeTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string}>
     */
    public static function resources(): array
    {
        return [
            'opportunities' => [OpportunityResource::class],
            'commercial preferences' => [CommercialPreferenceResource::class],
        ];
    }

    /**
     * @param  class-string  $resource
     */
    #[DataProvider('resources')]
    public function test_the_screen_is_marked_as_beta(string $resource): void
    {
        $this->assertSame('BETA', $resource::getNavigationBadge());
        $this->assertSame('warning', $resource::getNavigationBadgeColor());

        $tooltip = $resource::getNavigationBadgeTooltip();

        $this->assertNotSame('opportunities::resource.beta_tooltip', $tooltip);
        $this->assertStringContainsString('BETA', $tooltip);
    }
}
