<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Opportunities\Jobs\ParseTedNoticeTermsJob;
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\TedEformsClient;
use Modules\Opportunities\Services\TedEformsTermsParser;
use Tests\TestCase;

/**
 * CLA-565 Work Unit 3 — the job fetches one TED notice's eForms XML, parses
 * it and stores the terms. Idempotent per (notice, source hash), append-only,
 * and never dispatched automatically. All HTTP is faked against the committed
 * real fixture; no live network call.
 */
class ParseTedNoticeTermsJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted-eforms';

    private function noticeFor(string $namespace, string $externalNoticeId): OpportunityNotice
    {
        $source = OpportunitySource::factory()->create(['namespace' => $namespace]);
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return OpportunityNotice::factory()->create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
            'external_notice_id' => $externalNoticeId,
        ]);
    }

    private function fakeEformsResponse(string $publicationNumber): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response(
                file_get_contents(self::FIXTURES."/{$publicationNumber}.xml"),
                200
            ),
        ]);
    }

    public function test_it_stores_the_parsed_terms_for_a_ted_notice(): void
    {
        $notice = $this->noticeFor('ted', '5863-2025');
        $this->fakeEformsResponse('5863-2025');

        (new ParseTedNoticeTermsJob($notice->id))->handle(
            app(TedEformsClient::class),
            app(TedEformsTermsParser::class)
        );

        $terms = NoticeTerms::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame('open', $terms->procedure_code);
        $this->assertSame('DEU', $terms->notice_language);
        $this->assertNull($terms->tender_guarantee_required);
        $this->assertCount(23, $terms->tenderer_requirements);
        $this->assertSame(1, $terms->lot_count);
    }

    public function test_reprocessing_the_same_xml_does_not_duplicate_terms(): void
    {
        $notice = $this->noticeFor('ted', '27268-2025');
        $this->fakeEformsResponse('27268-2025');

        foreach (range(1, 2) as $ignored) {
            (new ParseTedNoticeTermsJob($notice->id))->handle(
                app(TedEformsClient::class),
                app(TedEformsTermsParser::class)
            );
        }

        $this->assertSame(1, NoticeTerms::query()->where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_a_notice_from_another_source_is_skipped_without_fetching(): void
    {
        $notice = $this->noticeFor('tenderned', 'ocds-1l04xe-100100');
        Http::fake();

        (new ParseTedNoticeTermsJob($notice->id))->handle(
            app(TedEformsClient::class),
            app(TedEformsTermsParser::class)
        );

        $this->assertSame(0, NoticeTerms::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_missing_notice_does_not_fail_the_job(): void
    {
        Http::fake();

        (new ParseTedNoticeTermsJob(999999))->handle(
            app(TedEformsClient::class),
            app(TedEformsTermsParser::class)
        );

        $this->assertSame(0, NoticeTerms::query()->count());
        Http::assertNothingSent();
    }

    public function test_stored_terms_cannot_be_mutated_afterward(): void
    {
        $notice = $this->noticeFor('ted', '16021-2025');
        $this->fakeEformsResponse('16021-2025');

        (new ParseTedNoticeTermsJob($notice->id))->handle(
            app(TedEformsClient::class),
            app(TedEformsTermsParser::class)
        );

        $terms = NoticeTerms::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->expectException(LogicException::class);

        $terms->update(['procedure_code' => 'mutated']);
    }
}
