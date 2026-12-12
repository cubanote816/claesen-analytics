<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\PrivacyContentPage;
use App\Filament\Clusters\Website\WebsiteNavigationBadges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\ActivityLogEntry;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Models\ContentEntry;
use Modules\Website\Models\LegalDocument;
use Modules\Website\Models\PublicationState;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-798 T7c / S5 — the privacy editor: the text is CMS content (ContentSchema `privacy`), the
 * version and the effective date stay in LegalDocument and are edited from a separate header
 * action, so neither save can touch the other's data.
 */
final class WebsiteContentPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        config(['static_site.enabled' => true]);
        Queue::fake();

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
    }

    private function document(array $extra = [], ?int $siteId = null): LegalDocument
    {
        return LegalDocument::query()->create($extra + [
            'site_id' => $siteId ?? Site::claesenId(), 'doc_id' => 'privacy',
            'title' => ['nl' => 'Titel'], 'body' => ['nl' => 'Tekst'],
            'version' => 'concept-1', 'effective_date' => '2026-01-01',
        ]);
    }

    private function resetPending(): void
    {
        PublicationState::current(Site::claesenId())->update(['status' => PublicationStatus::IDLE, 'pending_since' => null]);
    }

    private function isPending(): bool
    {
        return PublicationState::current(Site::claesenId())->fresh()->status === PublicationStatus::PENDING;
    }

    /** A valid content form: every field filled, capped at its max length, two sections. */
    private function state(): array
    {
        $state = ['review_translations' => true];
        foreach (ContentSchema::sections('privacy') as $section) {
            foreach ($section->fields as $field) {
                $state[$section->key][$field->key] = mb_substr('Tekst '.$field->key, 0, $field->maxLength);
            }
            foreach ($section->repeaters as $repeater) {
                foreach ([1, 2] as $i) {
                    $state[$section->key][$repeater->key][] = array_map(
                        fn ($f): string => mb_substr("Tekst {$f->key} {$i}", 0, $f->maxLength) . ($f->key === 'paragraphs' ? "\n\nTweede alinea" : ''),
                        $repeater->fields,
                    );
                }
            }
        }

        return $state;
    }

    public function test_saving_the_content_never_touches_the_legal_document(): void
    {
        $document = $this->document();
        $before = ActivityLogEntry::query()->count();
        $legal = ActivityLogEntry::query()->where('subject_type', LegalDocument::class)->count();
        $updated = $document->fresh()->updated_at;

        Livewire::test(PrivacyContentPage::class)->fillForm($this->state())->call('save')->assertHasNoFormErrors();

        $this->assertSame('Tekst heading 2', ContentEntry::query()->where(['page' => 'privacy', 'key' => 'sections.heading', 'item_index' => 2])->first()->getTranslations('value')['nl']);
        $this->assertSame("Tekst paragraphs 1\n\nTweede alinea", ContentEntry::query()->where(['page' => 'privacy', 'key' => 'sections.paragraphs', 'item_index' => 1])->first()->getTranslations('value')['nl']);
        $this->assertSame(['privacy'], ContentEntry::query()->distinct()->pluck('page')->all());
        $fresh = $document->fresh();
        $this->assertSame(['concept-1', '2026-01-01', $updated->toIso8601String()], [$fresh->version, $fresh->effective_date->toDateString(), $fresh->updated_at->toIso8601String()]);
        $this->assertSame($legal, ActivityLogEntry::query()->where('subject_type', LegalDocument::class)->count());
        $this->assertGreaterThan($before, ActivityLogEntry::query()->count());
    }

    public function test_the_version_action_edits_only_version_and_date_and_marks_the_site_pending(): void
    {
        $document = $this->document();
        $this->resetPending();
        $badge = WebsiteNavigationBadges::forContentPage('privacy');
        Queue::fake();

        Livewire::test(PrivacyContentPage::class)
            ->assertActionExists('legal_version')
            ->callAction('legal_version', ['version' => 'v2026-12', 'effective_date' => '2026-12-15'])
            ->assertHasNoActionErrors();

        $fresh = $document->fresh();
        $this->assertSame(['v2026-12', '2026-12-15'], [$fresh->version, $fresh->effective_date->toDateString()]);
        $this->assertSame([['nl' => 'Titel'], ['nl' => 'Tekst']], [$fresh->getTranslations('title'), $fresh->getTranslations('body')]);
        $this->assertSame(0, ContentEntry::query()->count());
        $this->assertTrue($this->isPending());
        $this->assertSame(1, ActivityLogEntry::query()->where('subject_type', LegalDocument::class)->where('subject_id', $document->id)->where('event', 'updated')->count());
        $this->assertSame($badge + 1, WebsiteNavigationBadges::forContentPage('privacy'));
        $this->assertSame(0, WebsiteNavigationBadges::forContentPage('kennis'));
        Queue::assertNothingPushed();

        // Same values again: nothing changes, nothing is marked.
        $this->resetPending();
        Livewire::test(PrivacyContentPage::class)->callAction('legal_version', ['version' => 'v2026-12', 'effective_date' => '2026-12-15']);
        $this->assertFalse($this->isPending());
    }

    public function test_the_action_prefills_from_the_row_and_leaves_other_sites_alone(): void
    {
        $this->document(['version' => 'concept-9', 'effective_date' => '2026-03-04']);
        $other = $this->document(['version' => 'andere'], Site::factory()->create()->id);

        Livewire::test(PrivacyContentPage::class)
            ->mountAction('legal_version')
            ->assertActionDataSet(['version' => 'concept-9', 'effective_date' => '2026-03-04'])
            ->callMountedAction(['version' => 'nieuw', 'effective_date' => '2026-05-06']);

        $this->assertSame('andere', $other->fresh()->version);
        $this->assertSame(2, LegalDocument::query()->count());
    }

    /**
     * No row yet (the normal state of the Claesen site: only Electro Bertels is seeded). The columns
     * are not null, so the first save creates the row with an empty title and body: the text lives
     * in the CMS (S5), the row only carries version and date. Nothing is created before that.
     */
    public function test_a_missing_row_is_created_empty_on_the_first_save_only(): void
    {
        $test = fn () => Livewire::test(PrivacyContentPage::class);
        $this->assertSame(0, LegalDocument::query()->count());

        $test()->callAction('legal_version', ['version' => '', 'effective_date' => '2026-12-15'])->assertHasActionErrors(['version' => 'required']);
        $test()->callAction('legal_version', ['version' => str_repeat('a', 51), 'effective_date' => '2026-12-15'])->assertHasActionErrors(['version']);
        $test()->callAction('legal_version', ['version' => 'v1', 'effective_date' => null])->assertHasActionErrors(['effective_date' => 'required']);
        $this->assertSame(0, LegalDocument::query()->count());

        $this->resetPending();
        $test()->callAction('legal_version', ['version' => 'v1', 'effective_date' => '2026-12-15'])->assertHasNoActionErrors();

        $row = LegalDocument::query()->sole();
        $this->assertSame([Site::claesenId(), 'privacy', 'v1', '2026-12-15', [], []], [$row->site_id, $row->doc_id, $row->version, $row->effective_date->toDateString(), $row->getTranslations('title'), $row->getTranslations('body')]);
        $this->assertTrue($this->isPending());
        Queue::assertNothingPushed();
    }

    public function test_the_action_labels_exist_in_every_panel_locale(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            foreach (['website.content.privacy.version_action', 'website.content.privacy.version', 'website.content.privacy.effective_date', 'website.content.privacy.helper', 'website.content.privacy.helper_missing', 'website.content.privacy.saved'] as $key) {
                $this->assertTrue(Lang::has($key, $locale, false), "Missing {$key} in {$locale}.");
            }
        }
    }

    /**
     * Preserve (shared model): a legal document WITH text still queues its AI translation, exactly
     * as before T7c; only a row without any source text (the privacy version/date row) skips it.
     * Bertels' legal documents rely on this.
     */
    public function test_a_legal_document_with_text_still_queues_its_translation(): void
    {
        Queue::fake();

        LegalDocument::query()->create([
            'site_id' => Site::claesenId(),
            'doc_id' => 'terms',
            'title' => ['nl' => 'Algemene voorwaarden'],
            'body' => ['nl' => 'Tekst van de voorwaarden.'],
            'version' => '1',
            'effective_date' => '2026-01-01',
        ]);

        Queue::assertPushed(\Modules\Intelligence\Jobs\TranslateModelAttributesJob::class);
    }
    /** @return list<array{string}> */
    public static function docIds(): array
    {
        return array_map(fn (string $id): array => [$id], LegalDocument::DOC_IDS);
    }

    private function bertelsRow(string $docId): LegalDocument
    {
        $site = Site::query()->where('key', 'electro-bertels')->first() ?? Site::factory()->create(['key' => 'electro-bertels', 'domain' => 'electrobertels.test']);
        Queue::fake();

        return LegalDocument::query()->create([
            'site_id' => $site->id, 'doc_id' => $docId, 'title' => ['nl' => 'Titel'], 'body' => ['nl' => 'Tekst'],
            'version' => '1', 'effective_date' => '2026-01-01',
        ]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('docIds')]
    public function test_bertels_translation_dispatch_is_preserved(string $docId): void
    {
        $document = $this->bertelsRow($docId);
        Queue::assertPushed(\Modules\Intelligence\Jobs\TranslateModelAttributesJob::class, 1);

        Queue::fake();
        $document->update(['version' => '2', 'effective_date' => '2026-02-02']);
        Queue::assertNothingPushed();

        $document->update(['body' => ['nl' => 'Nieuwe tekst']]);
        Queue::assertPushed(\Modules\Intelligence\Jobs\TranslateModelAttributesJob::class, 1);
    }

    public function test_a_malformed_effective_date_is_rejected_and_the_row_is_unchanged(): void
    {
        $document = $this->document();
        $before = $document->fresh()->getAttributes();
        $logs = ActivityLogEntry::query()->count();

        Livewire::test(PrivacyContentPage::class)
            ->callAction('legal_version', ['version' => 'v9', 'effective_date' => 'niet-een-datum']);

        $this->assertSame($before, $document->fresh()->getAttributes());
        $this->assertSame($logs, ActivityLogEntry::query()->count());
    }

    public function test_a_deleted_document_still_counts_for_the_privacy_badge_until_publication(): void
    {
        $document = $this->document();
        $this->resetPending();
        $watermark = ActivityLogEntry::query()->max('id');
        PublicationState::current(Site::claesenId())->update(['last_published_activity_id' => $watermark]);
        $this->assertSame(0, WebsiteNavigationBadges::forContentPage('privacy'));

        $document->update(['version' => 'v2']);
        $document->delete();

        $this->assertSame(2, WebsiteNavigationBadges::forContentPage('privacy'));
        $this->assertSame(0, WebsiteNavigationBadges::forContentPage('kennis'));

        // Another document id of the same site does not count for the privacy page.
        LegalDocument::query()->create([
            'site_id' => Site::claesenId(), 'doc_id' => 'terms', 'title' => ['nl' => 'T'], 'body' => ['nl' => 'B'],
            'version' => '1', 'effective_date' => '2026-01-01',
        ]);
        $this->assertSame(2, WebsiteNavigationBadges::forContentPage('privacy'));
    }
}
