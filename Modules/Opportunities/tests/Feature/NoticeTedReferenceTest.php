<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Opportunities\Jobs\FetchBosaNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\BosaClient;
use Tests\TestCase;

/**
 * CLA-753 T1a — the TED publication numbers a BOSA detail names are stored,
 * so the management page can tell a contract that is only on BOSA from one
 * that is also on TED. The connector already fetches that detail for the TED
 * dedupe; it used the numbers and threw them away.
 */
class NoticeTedReferenceTest extends TestCase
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
     * @param  array<string, mixed>|null  $detail
     */
    private function fakeBosa(array $publications, ?array $detail = null): void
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
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($detail ?? $this->fixture('detail-ted-published'), 200),
        ]);
    }

    private function runJob(): void
    {
        (new FetchBosaNoticesJob(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-11-20')))
            ->handle(app(BosaClient::class));
    }

    /** The real fixture's TED-referenced competition (detail names 657097-2026). */
    private function tedReferenced(): array
    {
        return $this->fixture('search-page')['publications'][0];
    }

    /** The real fixture's competition without TED references. */
    private function bosaOnly(): array
    {
        return $this->fixture('search-page')['publications'][2];
    }

    /**
     * @return list<string>
     */
    private function numbers(): array
    {
        return DB::table('opportunities_notice_ted_references')->orderBy('publication_number')->pluck('publication_number')->all();
    }

    public function test_a_ted_referenced_publication_stores_the_ted_number_its_detail_names(): void
    {
        $this->fakeBosa([$this->tedReferenced()]);

        $this->runJob();

        $notice = OpportunityNotice::sole();
        $this->assertSame(['657097-2026'], $this->numbers());
        $this->assertSame(['657097-2026'], $notice->tedReferences()->pluck('publication_number')->all());
    }

    public function test_a_publication_skipped_as_a_ted_duplicate_stores_nothing(): void
    {
        $ted = OpportunitySource::factory()->create(['namespace' => 'ted']);
        Opportunity::factory()->for($ted, 'source')->create(['external_process_id' => '657097-2026']);
        $this->fakeBosa([$this->tedReferenced()]);

        $this->runJob();

        $this->assertSame([], $this->numbers());
    }

    public function test_a_publication_without_ted_references_stores_nothing_and_fetches_no_detail(): void
    {
        $this->fakeBosa([$this->bosaOnly()]);

        $this->runJob();

        $this->assertSame([], $this->numbers());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/api/dos/publication-workspaces/'));
    }

    public function test_an_identifier_that_is_not_a_ted_publication_number_is_skipped(): void
    {
        $detail = $this->fixture('detail-ted-published');
        $detail['versions'][0]['notice']['publicationId'] = 'not-a-ted-number';
        $this->fakeBosa([$this->tedReferenced()], $detail);

        $this->runJob();

        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame([], $this->numbers());
    }

    public function test_running_twice_stores_each_number_once(): void
    {
        $this->fakeBosa([$this->tedReferenced()]);

        $this->runJob();
        $this->runJob();

        $this->assertSame(['657097-2026'], $this->numbers());
    }

    public function test_a_re_fetch_backfills_a_notice_that_already_existed(): void
    {
        // First run: the same publication, but BOSA had not linked it to TED yet.
        $withoutReferences = $this->tedReferenced();
        $withoutReferences['publicationReferenceNumbersTED'] = [];
        $this->fakeBosa([$withoutReferences]);
        $this->runJob();
        $this->assertSame([], $this->numbers());

        $this->fakeBosa([$this->tedReferenced()]);
        $this->runJob();

        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(['657097-2026'], $this->numbers());
    }
}
