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

    public function test_claesen_serves_the_requested_locale_and_falls_back_when_missing(): void
    {
        $this->entry('hero', 'kicker', ['nl' => 'Licht', 'fr' => 'Lumière']);
        $this->entry('hero', 'title_lead', ['nl' => 'Veilig']);

        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => ['kicker' => 'Lumière', 'title_lead' => 'Veilig']]],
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

        // Tolerant site: the unreviewed locale falls back exactly like a missing one (to nl).
        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['hero' => [
                'kicker' => 'Licht', 'title_lead' => 'Sûr', 'title_accent' => 'Malin', 'sub' => 'Texte',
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

    /** S3: once that fallback locale is approved, it is served. */
    public function test_an_approved_fallback_locale_is_served(): void
    {
        $entry = $this->entry('faq', 'questions.question', ['en' => 'Approved question'], 1, ['translation_mode' => 'review']);
        $this->state($entry, 'en', TranslationState::STATUS_REVIEWED);

        $this->content('', 'fr')->assertOk()->assertExactJson([
            'data' => ['home' => ['faq' => ['questions' => [['question' => 'Approved question']]]]],
            'locale' => 'fr',
        ]);
    }
}
