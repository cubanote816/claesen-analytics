<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\TranslationReviewPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\ContentEntry;
use Modules\Website\Models\LegalDocument;
use Modules\Website\Models\SiteSetting;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CLA-862 T1 (S1 S2): the translation review table shows what is being reviewed. */
final class WebsiteTranslationReviewTableTest extends TestCase
{
    use RefreshDatabase;

    private TranslationStateService $states;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, function ($mock): void {
            $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => []]);
        });
        Queue::fake();
        $this->states = app(TranslationStateService::class);

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
    }

    /** A content row with an nl source and (optionally) a stored fr proposal in `$status`. */
    private function entry(string $page, string $section, string $key, int $item, ?string $fr, string $status = TranslationState::STATUS_MACHINE, string $nl = 'Bron tekst'): TranslationState
    {
        $entry = ContentEntry::withoutAiTranslation(fn () => ContentEntry::query()->create([
            'site_id' => Site::claesenId(), 'page' => $page, 'section' => $section, 'key' => $key,
            'item_index' => $item, 'value' => array_filter(['nl' => $nl, 'fr' => $fr]),
        ]));

        return $this->states->recordState($entry, 'value', 'fr', $status, 'nl');
    }

    public function test_a_content_row_is_named_page_section_field(): void
    {
        $state = $this->entry('home', 'hero', 'kicker', 0, 'Texte');

        $expected = __('website.content.pages.home').' › '.__('website.content.sections.home.hero').' › '.__('website.content.fields.kicker');

        Livewire::test(TranslationReviewPage::class)
            ->assertTableColumnStateSet('translatable_label', $expected, $state);
        $this->assertStringContainsString(' › ', $expected);
    }

    public function test_a_repeater_item_is_named_field_item_n(): void
    {
        $state = $this->entry('home', 'hero_stats', 'stats.stat_label', 2, 'Texte');

        $expected = __('website.content.pages.home').' › '.__('website.content.sections.home.hero_stats').' › '
            .__('website.content.fields.stat_label').' ('.__('website.translation_review.item', ['n' => 2]).')';

        Livewire::test(TranslationReviewPage::class)
            ->assertTableColumnStateSet('translatable_label', $expected, $state);
    }

    public function test_other_models_keep_their_label(): void
    {
        $doc = LegalDocument::create([
            'site_id' => Site::claesenId(), 'doc_id' => 'privacy',
            'title' => ['nl' => 'Privacy', 'fr' => 'Confidentialité'], 'body' => ['nl' => 'B.'],
            'version' => '2026-10-01', 'effective_date' => '2026-10-01',
        ]);
        $state = $this->states->recordState($doc, 'title', 'fr', TranslationState::STATUS_MACHINE, 'nl');

        Livewire::test(TranslationReviewPage::class)
            ->assertTableColumnStateSet('translatable_label', 'LegalDocument #'.$doc->getKey(), $state);
    }

    public function test_source_and_proposal_columns_show_the_texts_and_truncate_long_ones(): void
    {
        $state = $this->entry('home', 'hero', 'kicker', 0, 'Texte français', nl: 'Nederlandse bron');
        $long = str_repeat('Lang ', 60);
        $longState = $this->entry('home', 'hero', 'title_lead', 0, $long);

        Livewire::test(TranslationReviewPage::class)
            ->assertTableColumnStateSet('source_text', 'Nederlandse bron', $state)
            ->assertTableColumnStateSet('proposal', 'Texte français', $state)
            ->assertTableColumnStateSet('proposal', $long, $longState)
            ->assertSeeHtml('Texte français');
    }

    public function test_the_page_and_locale_filters_narrow_the_rows(): void
    {
        $home = $this->entry('home', 'hero', 'kicker', 0, 'Texte');
        $about = $this->entry('over-ons', 'hero', 'kicker', 0, 'Autre');
        $entry = $home->translatable()->first();
        $en = $this->states->recordState($entry, 'value', 'en', TranslationState::STATUS_MACHINE, 'nl');

        Livewire::test(TranslationReviewPage::class)
            ->filterTable('page', 'home')
            ->assertCanSeeTableRecords([$home, $en])
            ->assertCanNotSeeTableRecords([$about])
            ->removeTableFilter('page')
            ->filterTable('locale', 'en')
            ->assertCanSeeTableRecords([$en])
            ->assertCanNotSeeTableRecords([$home, $about]);
    }

    public function test_a_site_setting_is_named_by_its_key(): void
    {
        $setting = SiteSetting::factory()->create([
            'site_id' => Site::claesenId(), 'key' => 'hours', 'type' => SiteSetting::TYPE_TRANSLATABLE,
            'value' => ['nl' => 'Open', 'fr' => 'Ouvert'],
        ]);
        $state = $this->states->recordState($setting, 'value', 'fr', TranslationState::STATUS_MACHINE, 'nl');

        Livewire::test(TranslationReviewPage::class)
            ->assertTableColumnStateSet('translatable_label', 'SiteSetting #'.$setting->getKey().' · hours', $state);
    }

    public function test_the_section_filter_narrows_to_one_section(): void
    {
        $hero = $this->entry('home', 'hero', 'kicker', 0, 'Texte');
        $stats = $this->entry('home', 'hero_stats', 'stats.stat_label', 1, 'Autre');

        Livewire::test(TranslationReviewPage::class)
            ->filterTable('section', 'home.hero')
            ->assertCanSeeTableRecords([$hero])
            ->assertCanNotSeeTableRecords([$stats]);
    }

    public function test_the_page_filter_can_be_preset_from_the_url(): void
    {
        $home = $this->entry('home', 'hero', 'kicker', 0, 'Texte');
        $about = $this->entry('over-ons', 'hero', 'kicker', 0, 'Autre');

        Livewire::withQueryParams(['filters' => ['page' => ['value' => 'over-ons']]])
            ->test(TranslationReviewPage::class)
            ->assertCanSeeTableRecords([$about])
            ->assertCanNotSeeTableRecords([$home]);
    }

    public function test_bulk_approve_approves_exactly_the_selected_rows(): void
    {
        $a = $this->entry('home', 'hero', 'kicker', 0, 'Texte A');
        $b = $this->entry('home', 'hero', 'title_lead', 0, 'Texte B');
        $c = $this->entry('home', 'hero', 'sub', 0, 'Texte C');

        Livewire::test(TranslationReviewPage::class)
            ->callTableBulkAction('approve_selected', [$a, $b]);

        $this->assertSame(TranslationState::STATUS_REVIEWED, $a->fresh()->status);
        $this->assertSame(TranslationState::STATUS_REVIEWED, $b->fresh()->status);
        $this->assertSame(TranslationState::STATUS_MACHINE, $c->fresh()->status);
        $this->assertSame(2, \Spatie\Activitylog\Models\Activity::query()->where('log_name', 'translation_review')->where('description', 'approved')->count());
    }

    public function test_bulk_approve_skips_the_rows_the_single_action_refuses_and_reports_them(): void
    {
        $ok = $this->entry('home', 'hero', 'kicker', 0, 'Texte');
        $empty = $this->entry('home', 'hero', 'title_lead', 0, null);
        $already = $this->entry('home', 'hero', 'sub', 0, 'Texte', TranslationState::STATUS_PUBLISHED);

        Livewire::test(TranslationReviewPage::class)
            ->callTableBulkAction('approve_selected', [$ok, $empty, $already])
            ->assertNotified(__('website.translation_review.notifications.bulk_approved', ['approved' => 1, 'skipped' => 2]));

        $this->assertSame(TranslationState::STATUS_REVIEWED, $ok->fresh()->status);
        $this->assertSame(TranslationState::STATUS_MACHINE, $empty->fresh()->status);
        $this->assertSame(TranslationState::STATUS_PUBLISHED, $already->fresh()->status);
    }
}
