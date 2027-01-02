<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Tests\TestCase;

/**
 * CLA-939 — design's answers in mailbox 063 point 3 (S19):
 * - de: a request's `asset` is «Ausrüstung», the word already used for «Equipment»; «Anlage» stays the site.
 * - nl: «Melding» is only the request; open issues are unsolved maintenance problems.
 */
final class LightAtlasDesignWordsTest extends TestCase
{
    public function test_a_request_asset_is_ausruestung_in_german(): void
    {
        $this->assertSame('Ausrüstung', trans('fieldops::resource.maintenance_requests.fields.asset', [], 'de'));
    }

    public function test_dutch_open_issues_are_maintenance_problems_not_requests(): void
    {
        $this->assertSame('Openstaande onderhoudsproblemen', trans('fieldops::resource.luminaire_frames.view.summary_open_issues', [], 'nl'));
        $this->assertSame('Geen openstaande problemen', trans('fieldops::resource.luminaire_frames.view.no_open_issues', [], 'nl'));
        $this->assertSame('1 openstaand probleem', trans_choice('fieldops::resource.luminaires.detail.open_issues', 1, [], 'nl'));
        $this->assertSame('3 openstaande problemen', trans_choice('fieldops::resource.luminaires.detail.open_issues', 3, [], 'nl'));
        $this->assertSame('Bekijk actuele problemen en de laatste werkzaamheden aan dit armatuur.', trans('fieldops::resource.luminaires.detail.maintenance_copy', [], 'nl'));
    }
}
