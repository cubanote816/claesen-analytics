<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Site;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Models\ContentEntry;
use Tests\TestCase;

/** CLA-798 T2 / S1 S3 S8 — GET /v1/website/content. */
final class WebsiteContentApiTest extends TestCase
{
    use RefreshDatabase;

    private function entry(string $section, string $key, array $value, int $index = 0, array $extra = []): ContentEntry
    {
        return ContentEntry::factory()->create([
            'section' => $section,
            'key' => $key,
            'item_index' => $index,
            'value' => $value,
        ] + $extra);
    }

    private function content(string $query = '', string $locale = 'nl')
    {
        return $this->getJson('/v1/website/content'.$query, ['Accept-Language' => $locale]);
    }

    private function state(ContentEntry $entry, string $locale, string $status): void
    {
        TranslationState::query()->create([
            'site_id' => $entry->site_id,
            'translatable_type' => $entry->getMorphClass(),
            'translatable_id' => $entry->getKey(),
            'attribute' => 'value',
            'locale' => $locale,
            'status' => $status,
            'source_locale' => 'nl',
        ]);
    }

    public function test_it_returns_the_nested_shape_with_repeater_items_in_order(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht']);
        $this->entry('faq', 'title', ['nl' => 'Vragen']);
        // Inserted out of order on purpose.
        $this->entry('faq', 'questions.question', ['nl' => 'Tweede?'], 2);
        $this->entry('faq', 'questions.question', ['nl' => 'Eerste?'], 1);
        $this->entry('faq', 'questions.answer', ['nl' => 'Ja.'], 1);
        $this->entry('hero_stats', 'stats.stat_value', ['nl' => '30'], 1);

        $response = $this->content()->assertOk()->assertExactJson([
            'data' => ['home' => [
                'hero' => ['kicker' => 'Licht'],
                'hero_stats' => ['stats' => [['stat_value' => '30']]],
                'faq' => [
                    'title' => 'Vragen',
                    'questions' => [
                        ['question' => 'Eerste?', 'answer' => 'Ja.'],
                        ['question' => 'Tweede?'],
                    ],
                ],
            ]],
            'locale' => 'nl',
        ]);
        $this->assertSame(['hero', 'hero_stats', 'faq'], array_keys($response->json('data.home')));
    }

    public function test_another_sites_entries_never_leak(): void
    {
        $other = Site::factory()->create();
        $this->entry('hero', 'kicker', ['nl' => 'Claesen']);
        $this->entry('hero', 'title_lead', ['nl' => 'Geheim'], 0, ['site_id' => $other->id]);

        $this->content()->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['kicker' => 'Claesen']]],
            'locale' => 'nl',
        ]);
        $this->content('?site='.$other->key)->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['title_lead' => 'Geheim']]],
            'locale' => 'nl',
        ]);
    }

    /**
     * S6: "Mientras no se aprueben, la web usa su copia local (mismo texto)". A field with no
     * text in the requested locale is omitted (never another locale's text, not even NL on the
     * tolerant Claesen site), so the website falls back to its own local copy key by key.
     */
    public function test_a_missing_locale_is_omitted_so_the_website_keeps_its_local_copy(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière']);
        $this->entry('hero', 'title_lead', ['nl' => 'Veilig']);

        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['kicker' => 'Lumière']]],
            'locale' => 'fr',
        ]);
    }

    /** T10: the proper noun is the same in every locale, the place follows the request locale. */
    public function test_the_hero_credit_serves_the_name_everywhere_and_the_place_per_locale(): void
    {
        $this->entry('hero', 'credit_name', ['nl' => 'Ghelamco Arena']);
        $this->entry('hero', 'credit_place', ['nl' => 'Gent', 'fr' => 'Gand', 'en' => 'Ghent', 'de' => 'Gent']);
        $this->entry('hero', 'credit', ['nl' => 'Ghelamco Arena · Gent']);

        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['credit_name' => 'Ghelamco Arena', 'credit_place' => 'Gand']]],
            'locale' => 'fr',
        ]);
        $this->content('?page=home', 'en')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['credit_name' => 'Ghelamco Arena', 'credit_place' => 'Ghent']]],
            'locale' => 'en',
        ]);
    }

    public function test_the_ui_announcement_labels_are_served_in_the_request_locale(): void
    {
        $this->entry('announcements', 'announcement_label', ['nl' => 'Mededeling', 'fr' => 'Annonce'], 0, ['page' => 'ui']);
        $this->entry('announcements', 'announcement_play', ['nl' => 'Mededelingen afspelen', 'fr' => 'Reprendre les annonces'], 0, ['page' => 'ui']);

        $this->content('?page=ui', 'fr')->assertOk()->assertExactJson([
            'data' => ['ui' => ['announcements' => [
                'announcement_label' => 'Annonce', 'announcement_play' => 'Reprendre les annonces',
            ]]],
            'locale' => 'fr',
        ]);
    }

    public function test_a_strict_site_never_serves_another_locales_text(): void
    {
        $strict = Site::factory()->create();
        config(['website.public_api.strict_locale_site_keys' => [$strict->key]]);
        $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière'], 0, ['site_id' => $strict->id]);
        $this->entry('hero', 'title_lead', ['nl' => 'Veilig'], 0, ['site_id' => $strict->id]);

        $this->content('?site='.$strict->key, 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['kicker' => 'Lumière']]],
            'locale' => 'fr',
        ]);
    }

    public function test_non_translatable_kinds_return_the_stored_value_in_every_locale(): void
    {
        $this->entry('timeline', 'entries.source_kind', ['nl' => 'company'], 1);
        $this->entry('timeline', 'entries.source_url', ['nl' => 'https://example.com/a'], 1);

        $this->content('', 'de')->assertOk()->assertExactJson([
            'data' => ['home' => ['timeline' => ['entries' => [
                ['source_kind' => 'company', 'source_url' => 'https://example.com/a'],
            ]]]],
            'locale' => 'de',
        ]);
    }

    public function test_review_mode_does_not_serve_an_unreviewed_locale(): void
    {
        $pending = $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière'], 0, ['translation_mode' => 'review']);
        $this->state($pending, 'fr', TranslationState::STATUS_NEEDS_REVIEW);
        $approved = $this->entry('hero', 'title_lead', ['nl' => 'Veilig', 'fr' => 'Sûr'], 0, ['translation_mode' => 'review']);
        $this->state($approved, 'fr', TranslationState::STATUS_REVIEWED);
        $published = $this->entry('hero', 'title_accent', ['nl' => 'Slim', 'fr' => 'Malin'], 0, ['translation_mode' => 'review']);
        $this->state($published, 'fr', TranslationState::STATUS_PUBLISHED);
        $this->entry('hero', 'sub', ['nl' => 'Tekst', 'fr' => 'Texte'], 0, ['translation_mode' => 'review']); // no state row: human typed

        // The unreviewed locale is omitted like a missing one (no NL in its place).
        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => [
                'title_lead' => 'Sûr', 'title_accent' => 'Malin', 'sub' => 'Texte',
            ]]],
            'locale' => 'fr',
        ]);
        // The source locale is never gated.
        $this->content()->assertOk()->assertJsonPath('data.home.hero.kicker', 'Licht');
    }

    public function test_review_mode_on_a_strict_site_omits_the_unreviewed_locale(): void
    {
        $strict = Site::factory()->create();
        config(['website.public_api.strict_locale_site_keys' => [$strict->key]]);
        $pending = $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière'], 0, ['site_id' => $strict->id, 'translation_mode' => 'review']);
        $this->state($pending, 'fr', TranslationState::STATUS_MACHINE);

        $this->assertSame('{"data":{},"locale":"fr"}', $this->content('?site='.$strict->key, 'fr')->assertOk()->getContent());
    }

    public function test_auto_mode_serves_the_machine_translation(): void
    {
        $auto = $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière']);
        $this->state($auto, 'fr', TranslationState::STATUS_MACHINE);

        $this->content('', 'fr')->assertOk()->assertJsonPath('data.home.hero.kicker', 'Lumière');
    }

    public function test_page_filter_and_unknown_page(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht']);

        $this->content('?page=home')->assertOk()->assertJsonPath('data.home.hero.kicker', 'Licht');
        $this->content('?page=nope')->assertNotFound();
        $this->content('?page[]=home')->assertNotFound();
    }

    public function test_over_ons_and_kennis_return_the_nested_shape(): void
    {
        $this->entry('head', 'kicker', ['nl' => 'Over ons'], 0, ['page' => 'over-ons']);
        $this->entry('seo', 'meta_title', ['nl' => 'Meta'], 0, ['page' => 'over-ons']);
        $this->entry('groups', 'groups.title', ['nl' => 'Tweede'], 2, ['page' => 'kennis']);
        $this->entry('groups', 'groups.title', ['nl' => 'Eerste'], 1, ['page' => 'kennis']);
        $this->entry('hero', 'kicker', ['nl' => 'Licht']);

        $this->content('?page=over-ons')->assertOk()->assertExactJson([
            'data' => ['over-ons' => ['head' => ['kicker' => 'Over ons'], 'seo' => ['meta_title' => 'Meta']]],
            'locale' => 'nl',
        ]);
        $this->content('?page=kennis')->assertOk()->assertExactJson([
            'data' => ['kennis' => ['groups' => ['groups' => [['title' => 'Eerste'], ['title' => 'Tweede']]]]],
            'locale' => 'nl',
        ]);
        $this->assertSame(['home', 'over-ons', 'kennis'], array_keys($this->content()->assertOk()->json('data')), 'only pages with values appear');
        $this->content('?page=about')->assertNotFound();
    }

    public function test_a_sector_page_and_sectoren_return_the_nested_shape(): void
    {
        $this->entry('hero', 'title', ['nl' => 'Sportverlichting'], 0, ['page' => 'sector-sport']);
        $this->entry('challenges', 'challenges.title', ['nl' => 'Tweede'], 2, ['page' => 'sector-sport']);
        $this->entry('challenges', 'challenges.title', ['nl' => 'Eerste'], 1, ['page' => 'sector-sport']);
        $this->entry('norms', 'level_word', ['nl' => 'Klasse'], 0, ['page' => 'sectoren']);

        $this->content('?page=sector-sport')->assertOk()->assertExactJson([
            'data' => ['sector-sport' => [
                'hero' => ['title' => 'Sportverlichting'],
                'challenges' => ['challenges' => [['title' => 'Eerste'], ['title' => 'Tweede']]],
            ]],
            'locale' => 'nl',
        ]);
        $this->content('?page=sectoren')->assertOk()->assertExactJson([
            'data' => ['sectoren' => ['norms' => ['level_word' => 'Klasse']]],
            'locale' => 'nl',
        ]);
        $this->content('?page=sector-nope')->assertNotFound();
    }

    public function test_empty_values_sections_and_pages_are_omitted(): void
    {
        $this->entry('hero', 'kicker', ['nl' => '  ']);
        $this->entry('hero', 'title_lead', ['nl' => null]);
        $this->entry('faq', 'questions.question', ['nl' => ''], 1);

        // Raw body: `data` must serialize as an object, not a list.
        $this->assertSame('{"data":{},"locale":"nl"}', $this->content()->assertOk()->getContent());
    }

    public function test_addresses_missing_from_the_schema_are_not_served(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht']);
        $this->entry('hero', 'removed_field', ['nl' => 'Orphan']);
        $this->entry('gone_section', 'kicker', ['nl' => 'Orphan']);
        $this->entry('hero', 'kicker', ['nl' => 'Orphan'], 3);
        $this->entry('faq', 'questions.question', ['nl' => 'Orphan'], 99);
        $this->entry('hero', 'kicker', ['nl' => 'Orphan'], 0, ['page' => 'retired']);

        $this->content()->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['kicker' => 'Licht']]],
            'locale' => 'nl',
        ]);
    }

    public function test_it_carries_the_public_cache_headers(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht']);

        $response = $this->content()->assertOk();
        $this->assertNotNull($response->headers->get('ETag'));
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_settings_endpoint_still_answers_as_before(): void
    {
        $this->getJson('/v1/website/settings')->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/v1/website/settings')->assertHeader('ETag');
    }

    /**
     * S3: the review gate covers the locale the fallback lands on, not only the
     * requested one. French asked, no NL/FR text, an unapproved EN draft: nothing
     * is served (the website keeps its local copy).
     */
    public function test_an_unapproved_fallback_locale_is_not_served(): void
    {
        $entry = $this->entry('faq', 'questions.question', ['en' => 'Draft question'], 1, ['translation_mode' => 'review']);
        $this->state($entry, 'en', TranslationState::STATUS_MACHINE);

        $this->assertSame('{"data":{},"locale":"fr"}', $this->content('', 'fr')->assertOk()->getContent());
    }

    /** S3/S6: an approved locale is served for its own locale only, never in place of another. */
    public function test_an_approved_locale_is_served_only_in_that_locale(): void
    {
        $entry = $this->entry('faq', 'questions.question', ['en' => 'Approved question'], 1, ['translation_mode' => 'review']);
        $this->state($entry, 'en', TranslationState::STATUS_REVIEWED);

        $this->content('', 'en')->assertOk()->assertExactJson([
            'data' => ['home' => ['faq' => ['questions' => [['question' => 'Approved question']]]]],
            'locale' => 'en',
        ]);
        $this->assertSame('{"data":{},"locale":"fr"}', $this->content('', 'fr')->assertOk()->getContent());
    }

    /**
     * S1/S6: a repeater keeps item positions. The website merges items by position over its
     * local copy, so a pending item is sent as {} (the website keeps its local item) instead
     * of being dropped, which would shift the approved items onto the wrong local items.
     */
    public function test_pending_repeater_items_do_not_shift_approved_items(): void
    {
        $pending = $this->entry('faq', 'questions.question', [
            'nl' => 'Bron 1', 'fr' => 'Brouillon', 'en' => 'Draft', 'de' => 'Entwurf',
        ], 1, ['translation_mode' => 'review']);
        $approved = $this->entry('faq', 'questions.question', [
            'nl' => 'Bron 2', 'fr' => 'Approved 2', 'en' => 'Approved 2', 'de' => 'Approved 2',
        ], 2, ['translation_mode' => 'review']);

        foreach (['fr', 'en', 'de'] as $locale) {
            $this->state($pending, $locale, TranslationState::STATUS_MACHINE);
            $this->state($approved, $locale, TranslationState::STATUS_REVIEWED);

            $body = $this->content('?page=home', $locale)->assertOk()->getContent();

            $this->assertSame(
                '{"data":{"home":{"faq":{"questions":[{},{"question":"Approved 2"}]}}},"locale":"'.$locale.'"}',
                $body,
            );
        }

    }

    /** S1/S6: a hole inside the list stays as {}, a pending tail is cut. */
    public function test_internal_holes_survive_and_a_pending_tail_is_cut(): void
    {
        foreach (['fr', 'en', 'de'] as $locale) {
            foreach ([1, 3, 4] as $index) {
                $entry = $this->entry('faq', 'questions.question',
                    ['nl' => "Bron {$index}", $locale => "Approved {$index}"],
                    $index, ['translation_mode' => 'review']);
                $this->state($entry, $locale, $index === 4
                    ? TranslationState::STATUS_MACHINE
                    : TranslationState::STATUS_REVIEWED);
            }

            $this->assertSame(
                '{"data":{"home":{"faq":{"questions":[{"question":"Approved 1"},{},{"question":"Approved 3"}]}}},"locale":"'.$locale.'"}',
                $this->content('?page=home', $locale)->assertOk()->getContent(),
            );

            ContentEntry::query()->delete();
        }
    }

    /** T7c / S5: ?page=privacy serves the sections list in order, a pending section as {} and omits items when empty. */
    public function test_privacy_sections_keep_their_positions_with_holes(): void
    {
        $row = fn (string $key, int $index, array $value, string $mode = 'review') => $this->entry('body', "sections.{$key}", $value, $index, ['page' => 'privacy', 'translation_mode' => $mode]);

        $this->entry('head', 'title', ['nl' => 'Privacyverklaring'], 0, ['page' => 'privacy']);
        $row('heading', 1, ['nl' => 'Wie zijn we', 'fr' => 'Qui sommes-nous']);
        $row('paragraphs', 1, ['nl' => "Eerste.\n\nTweede.", 'fr' => "Premier.\n\nDeuxième."]);
        $row('heading', 3, ['nl' => 'Bewaring', 'fr' => 'Conservation']);
        $row('items', 3, ['nl' => "Een\nTwee", 'fr' => "Un\nDeux"]);

        $this->assertSame(
            '{"data":{"privacy":{"head":{"title":"Privacyverklaring"},"body":{"sections":[{"heading":"Wie zijn we","paragraphs":"Eerste.\n\nTweede."},{},{"heading":"Bewaring","items":"Een\nTwee"}]}}},"locale":"nl"}',
            $this->content('?page=privacy')->assertOk()->getContent(),
        );
    }

    /** S6: a missing NL source is not replaced by another locale, even an approved one. */
    public function test_a_missing_nl_does_not_use_an_approved_en(): void
    {
        $entry = $this->entry('hero', 'kicker', ['en' => 'Approved English'], 0, ['translation_mode' => 'review']);
        $this->state($entry, 'en', TranslationState::STATUS_REVIEWED);

        $this->assertSame('{"data":{},"locale":"nl"}', $this->content()->assertOk()->getContent());
    }

    /** A non-translatable "0" is a real value, served in every locale. */
    public function test_a_non_translatable_zero_is_served_in_every_locale(): void
    {
        $this->entry('method', 'no_sub_figure', ['nl' => '0'], 0, ['translation_mode' => 'review']);

        foreach (['nl', 'fr', 'en', 'de'] as $locale) {
            $this->content('', $locale)->assertOk()->assertExactJson([
                'data' => ['home' => ['method' => ['no_sub_figure' => '0']]],
                'locale' => $locale,
            ]);
        }
    }
}
