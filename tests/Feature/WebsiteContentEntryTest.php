<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\Site;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Website\Models\ContentEntry;
use Tests\TestCase;

/** CLA-798 T1 / S1 S3 S8 — the one-row-per-field content model. */
final class WebsiteContentEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_entries_are_scoped_to_their_site(): void
    {
        $claesen = Site::query()->where('key', Site::CLAESEN_KEY)->firstOrFail();
        $other = Site::factory()->create();

        $mine = ContentEntry::factory()->create(['site_id' => $claesen->id]);
        $theirs = ContentEntry::factory()->create(['site_id' => $other->id]);

        $this->assertSame($claesen->id, $mine->site->id);
        $this->assertSame([$theirs->id], ContentEntry::query()->where('site_id', $other->id)->pluck('id')->all());
    }

    public function test_the_same_address_is_allowed_on_another_site_but_not_twice_on_one(): void
    {
        $claesen = Site::query()->where('key', Site::CLAESEN_KEY)->firstOrFail();
        $other = Site::factory()->create();

        ContentEntry::factory()->create(['site_id' => $claesen->id]);
        ContentEntry::factory()->create(['site_id' => $other->id]);

        $this->expectException(QueryException::class);
        ContentEntry::factory()->create(['site_id' => $claesen->id]);
    }

    public function test_a_top_level_field_cannot_be_stored_twice(): void
    {
        ContentEntry::factory()->create(['section' => 'hero', 'key' => 'kicker']);

        try {
            ContentEntry::factory()->create(['section' => 'hero', 'key' => 'kicker']);
            $this->fail('A duplicated top-level address must be rejected (NULL-in-unique trap).');
        } catch (QueryException) {
            $this->assertSame(1, ContentEntry::query()->count());
        }
    }

    public function test_repeater_items_are_unique_per_index(): void
    {
        $item = ['section' => 'faq', 'key' => 'questions.question'];
        ContentEntry::factory()->create($item + ['item_index' => 1]);
        ContentEntry::factory()->create($item + ['item_index' => 2]);

        try {
            ContentEntry::factory()->create($item + ['item_index' => 2]);
            $this->fail('A duplicated repeater item must be rejected.');
        } catch (QueryException) {
            $this->assertSame(2, ContentEntry::query()->count());
        }
    }

    public function test_item_index_defaults_to_no_item_and_mode_to_auto(): void
    {
        $entry = ContentEntry::query()->create([
            'site_id' => ContentEntry::factory()->make()->site_id,
            'page' => 'home', 'section' => 'hero', 'key' => 'kicker',
            'value' => ['nl' => 'Hallo'],
        ])->fresh();

        $this->assertSame(ContentEntry::NO_ITEM, $entry->item_index);
        $this->assertSame(ContentEntry::TRANSLATION_MODE_AUTO, $entry->translation_mode);
    }

    public function test_translatable_value_round_trips_per_locale(): void
    {
        Queue::fake();
        $entry = ContentEntry::factory()->create([
            'value' => ['nl' => 'Licht', 'fr' => 'Lumière', 'en' => 'Light', 'de' => 'Licht (de)'],
        ])->fresh();

        $this->assertSame('Lumière', $entry->getTranslation('value', 'fr'));
        $this->assertSame('Light', $entry->getTranslation('value', 'en'));
        $this->assertSame('Licht (de)', $entry->getTranslation('value', 'de'));
        $this->assertEqualsCanonicalizing(['nl', 'fr', 'en', 'de'], array_keys($entry->getTranslations('value')));
    }

    public function test_only_translatable_kinds_are_ai_translatable(): void
    {
        $text = ContentEntry::factory()->make(['section' => 'hero', 'key' => 'kicker']);
        $paragraph = ContentEntry::factory()->make(['section' => 'hero', 'key' => 'sub']);
        $untranslatedText = ContentEntry::factory()->make(['section' => 'hero', 'key' => 'credit_name']);
        $url = ContentEntry::factory()->make(['section' => 'timeline', 'key' => 'entries.source_url', 'item_index' => 1]);
        $enum = ContentEntry::factory()->make(['section' => 'timeline', 'key' => 'entries.source_kind', 'item_index' => 1]);
        $unknown = ContentEntry::factory()->make(['section' => 'nope', 'key' => 'x']);

        $this->assertSame(['value'], $text->getAiTranslatableAttributes());
        $this->assertSame(['value'], $paragraph->getAiTranslatableAttributes());
        $this->assertSame([], $untranslatedText->getAiTranslatableAttributes());
        $this->assertSame([], $url->getAiTranslatableAttributes());
        $this->assertSame([], $enum->getAiTranslatableAttributes());
        $this->assertSame([], $unknown->getAiTranslatableAttributes());
    }

    public function test_saving_a_non_translatable_entry_never_queues_the_translator(): void
    {
        Queue::fake();

        ContentEntry::factory()->create([
            'section' => 'timeline', 'key' => 'entries.source_url', 'item_index' => 1,
            'value' => ['nl' => 'https://example.com'],
        ]);

        Queue::assertNotPushed(TranslateModelAttributesJob::class);

        ContentEntry::factory()->create(['section' => 'hero', 'key' => 'kicker', 'value' => ['nl' => 'Licht']]);

        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
    }
}
