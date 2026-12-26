<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use LogicException;
use Modules\Opportunities\Jobs\FetchBosaNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\BosaClient;
use Tests\TestCase;

/**
 * CLA-750 T1 (S3) — the erkenning a BOSA publication requires
 * (`dossier.accreditations`: category => class) is stored one row per
 * (notice, category) in its own table, written idempotently by the connector.
 */
class NoticeAccreditationTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/bosa';

    private const TED_WORKSPACE = '99ba0a3b-2f33-48dc-b39c-e18982050401';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $publications
     */
    private function fakeBosa(array $publications): void
    {
        $search = $this->fixture('search-page');
        $search['publications'] = $publications;

        // Fresh factory: the first matching stub wins, so a second fake() on
        // the same one would never replace the first search page.
        Http::swap(new Factory);
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($search, 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
    }

    private function runJob(): void
    {
        (new FetchBosaNoticesJob(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-11-20')))
            ->handle(app(BosaClient::class));
    }

    /**
     * The real fixture's third publication (a competition) with the given map.
     *
     * @return array<string, mixed>
     */
    private function competition(mixed $accreditations): array
    {
        $publication = $this->fixture('search-page')['publications'][2];

        if ($accreditations === null) {
            unset($publication['dossier']['accreditations']);
        } else {
            $publication['dossier']['accreditations'] = $accreditations;
        }

        return $publication;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function rows(): array
    {
        return DB::table('opportunities_notice_accreditations')
            ->orderBy('category')
            ->get()
            ->map(fn ($row): array => [$row->category, (int) $row->class])
            ->all();
    }

    public function test_the_real_fixture_produces_exactly_its_one_required_erkenning(): void
    {
        $this->fakeBosa($this->fixture('search-page')['publications']);

        $this->runJob();

        $this->assertSame([['P2', 6]], $this->rows());
        $row = DB::table('opportunities_notice_accreditations')->first();
        $notice = OpportunityNotice::query()->where('external_notice_id', 'Beliris-5.8.1.11_pub01')->firstOrFail();
        $this->assertSame($notice->id, (int) $row->opportunity_notice_id);
        $this->assertNotNull($row->observed_at);
    }

    public function test_a_multi_category_map_produces_one_row_per_category(): void
    {
        $this->fakeBosa([$this->competition(['P1' => 3, 'D18' => 1, 'N1' => 7])]);

        $this->runJob();

        $this->assertSame([['D18', 1], ['N1', 7], ['P1', 3]], $this->rows());
        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(3, OpportunityNotice::first()->accreditations()->count());
    }

    public function test_rerunning_the_job_is_idempotent(): void
    {
        $this->fakeBosa([$this->competition(['P1' => 3, 'D18' => 1])]);

        $this->runJob();
        $this->runJob();

        $this->assertSame([['D18', 1], ['P1', 3]], $this->rows());
        $this->assertSame(1, OpportunityNotice::count());
    }

    public function test_an_existing_notice_gets_its_rows_on_rerun_the_backfill_path(): void
    {
        $this->fakeBosa([$this->competition(null)]);
        $this->runJob();
        $this->assertSame([], $this->rows());
        $this->assertSame(1, OpportunityNotice::count());

        $this->fakeBosa([$this->competition(['P1' => 3])]);
        $this->runJob();

        $this->assertSame([['P1', 3]], $this->rows());
        $this->assertSame(1, OpportunityNotice::count());
    }

    public function test_an_invalid_class_is_skipped_and_never_fails_the_record(): void
    {
        $this->fakeBosa([$this->competition(['A1' => 0, 'A2' => 9, 'A3' => 'x', 'A4' => 3.5, 'A5' => null, 'A6' => '4', 'P1' => 3])]);
        Log::spy();

        $this->runJob();

        $this->assertSame([['P1', 3]], $this->rows());
        $this->assertSame(1, OpportunityNotice::count());
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => ($context['failed'] ?? null) === 0)->once();
    }

    public function test_an_empty_category_is_skipped(): void
    {
        $this->fakeBosa([$this->competition(['' => 3, '  ' => 2, 'P1' => 1])]);

        $this->runJob();

        $this->assertSame([['P1', 1]], $this->rows());
    }

    public function test_missing_empty_or_non_map_accreditations_write_nothing(): void
    {
        foreach ([null, [], 'P1', 3, [3, 4]] as $index => $accreditations) {
            $publication = $this->competition($accreditations);
            $publication['procedureId'] = "proc-{$index}";
            $publication['referenceNumber'] = "ref-{$index}";
            $publication['publicationWorkspaceId'] = "00000000-0000-4000-8000-00000000000{$index}";
            $this->fakeBosa([$publication]);

            $this->runJob();
        }

        $this->assertSame(5, OpportunityNotice::count());
        $this->assertSame([], $this->rows());
    }

    public function test_a_ted_duplicate_writes_no_rows(): void
    {
        $ted = OpportunitySource::create(['namespace' => 'ted', 'name' => 'TED', 'is_enabled' => true]);
        Opportunity::create([
            'opportunity_source_id' => $ted->id,
            'external_process_id' => '657097-2026',
            'first_observed_at' => now(),
            'last_observed_at' => now(),
        ]);
        $publication = $this->fixture('search-page')['publications'][0];
        $this->assertSame(self::TED_WORKSPACE, $publication['publicationWorkspaceId']);
        $publication['dossier']['accreditations'] = ['P1' => 3];
        $this->fakeBosa([$publication]);

        $this->runJob();

        $this->assertSame(0, OpportunityNotice::count());
        $this->assertSame([], $this->rows());
    }

    public function test_the_table_rejects_a_bad_class_category_and_duplicate(): void
    {
        $this->fakeBosa([$this->competition(null)]);
        $this->runJob();
        $noticeId = OpportunityNotice::firstOrFail()->id;
        $insert = fn (string $category, int $class) => DB::table('opportunities_notice_accreditations')->insert([
            'opportunity_notice_id' => $noticeId,
            'category' => $category,
            'class' => $class,
            'observed_at' => now(),
            'created_at' => now(),
        ]);

        foreach ([['P1', 0], ['P1', 9], ['', 3], ['p1', 3], ['P-1', 3]] as [$category, $class]) {
            try {
                $insert($category, $class);
                $this->fail("Accepted {$category} / {$class}.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $insert('P1', 3);
        $this->expectException(QueryException::class);
        $insert('P1', 4);
    }

    public function test_rows_are_append_only_like_the_works_award_marker(): void
    {
        $this->fakeBosa([$this->competition(['P1' => 3])]);
        $this->runJob();
        $row = OpportunityNotice::firstOrFail()->accreditations()->firstOrFail();

        $this->assertSame('P1', $row->category);
        $this->assertSame(3, $row->class);

        try {
            $row->update(['class' => 4]);
            $this->fail('Update was allowed.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $row->delete();
    }
}
