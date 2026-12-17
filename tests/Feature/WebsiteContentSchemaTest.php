<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\FieldKind;
use Tests\TestCase;

/** CLA-798 T1 / S2 S8 — the page > section > field registry. */
final class WebsiteContentSchemaTest extends TestCase
{
    public function test_home_is_registered_with_its_sections(): void
    {
        $this->assertSame(
            ['home', 'over-ons', 'kennis', 'sector-sport', 'sector-stadions', 'sector-industrie', 'sector-publiek', 'sectoren', 'privacy', 'ui', 'notfound'],
            ContentSchema::pages(),
        );
        $this->assertSame(
            ['hero', 'hero_stats', 'sectors', 'method', 'reasons', 'faq', 'about', 'timeline', 'quote', 'funding', 'tool', 'featured', 'contact', 'clients'],
            array_keys(ContentSchema::sections('home')),
        );
        $this->assertSame([], ContentSchema::sections('unknown'));
    }

    /** T10: the hero photo credit is a venue name (proper noun, not translated) plus a localized place. */
    public function test_the_hero_credit_is_a_proper_noun_and_a_localized_place(): void
    {
        $name = ContentSchema::field('home', 'hero', 'credit_name');
        $place = ContentSchema::field('home', 'hero', 'credit_place');
        $this->assertNotNull($name);
        $this->assertNotNull($place);
        $this->assertSame([FieldKind::Text, false, true, 80], [$name->kind, $name->translatable, $name->required, $name->maxLength]);
        $this->assertSame([FieldKind::Text, true, true, 60], [$place->kind, $place->translatable, $place->required, $place->maxLength]);
        $this->assertGreaterThanOrEqual(strlen('Ghelamco Arena') * 2, $name->maxLength);

        $this->assertTrue(ContentSchema::isValidAddress('home', 'hero', 'credit_name', 0));
        $this->assertTrue(ContentSchema::isValidAddress('home', 'hero', 'credit_place', 0));
        $this->assertFalse(ContentSchema::isValidAddress('home', 'hero', 'credit', 0));
        $this->assertNull(ContentSchema::field('home', 'hero', 'credit'));

        $entry = fn (string $key) => \Modules\Website\Models\ContentEntry::factory()->make(['section' => 'hero', 'key' => $key]);
        $this->assertSame([], $entry('credit_name')->getAiTranslatableAttributes());
        $this->assertSame(['value'], $entry('credit_place')->getAiTranslatableAttributes());
    }

    public function test_over_ons_and_kennis_register_their_own_copy_only(): void
    {
        $this->assertSame(['head', 'history', 'inhouse', 'team', 'cta', 'seo'], array_keys(ContentSchema::sections('over-ons')));
        $this->assertSame(['head', 'groups', 'normen', 'cta', 'seo'], array_keys(ContentSchema::sections('kennis')));

        // The timeline, the method steps and the FAQ stay on the home page.
        $this->assertNull(ContentSchema::section('over-ons', 'timeline'));
        $this->assertNull(ContentSchema::section('over-ons', 'method'));
        $this->assertNull(ContentSchema::section('kennis', 'faq'));

        foreach (['over-ons', 'kennis'] as $page) {
            $seo = ContentSchema::section($page, 'seo')->fields;
            $this->assertSame(['meta_title', 'meta_description'], array_keys($seo));
            $this->assertSame([70, 160], [$seo['meta_title']->maxLength, $seo['meta_description']->maxLength]);
            $this->assertSame([FieldKind::Text, FieldKind::Text], [$seo['meta_title']->kind, $seo['meta_description']->kind]);
        }
    }

    /** T7b: the four sector pages share one structure; the website keeps slug, draft flag, project filters and norm rows. */
    public function test_the_four_sector_pages_share_one_structure_of_copy_only(): void
    {
        $shape = null;
        foreach (['sport', 'stadions', 'industrie', 'publiek'] as $sector) {
            $page = "sector-{$sector}";
            $sections = ContentSchema::sections($page);
            $this->assertSame(['hero', 'audience', 'challenges', 'norms', 'faq', 'seo'], array_keys($sections));
            $shape ??= $this->shape($sections);
            $this->assertSame($shape, $this->shape($sections), $page);

            $this->assertSame([FieldKind::Paragraph, 300], [$sections['hero']->fields['lead']->kind, $sections['hero']->fields['lead']->maxLength]);
            $this->assertFalse($sections['norms']->fields['title']->required, 'industrie and publiek have no norms block');
            $this->assertTrue($sections['hero']->fields['title']->required);
            foreach (['challenges' => [1, 6], 'faq' => [1, 10]] as $key => [$min, $max]) {
                $repeater = array_values($sections[$key]->repeaters)[0];
                $this->assertSame([$min, $max, false], [$repeater->min, $repeater->max, $repeater->positional], "{$page}.{$key}");
            }
            $seo = $sections['seo']->fields;
            $this->assertSame([70, 160], [$seo['meta_title']->maxLength, $seo['meta_description']->maxLength]);
            foreach (['slug', 'draft', 'projectCategory', 'projectSlugs', 'rows'] as $key) {
                $this->assertNull(ContentSchema::field($page, 'norms', $key), "{$key} stays in the website");
            }
        }
    }

    /** T7c / S5: the privacy text is a free list of sections; the anchor id is not copy, the version stays in LegalDocument. */
    public function test_privacy_registers_a_free_section_list_and_its_chrome(): void
    {
        $this->assertSame(['head', 'body', 'chrome', 'seo'], array_keys(ContentSchema::sections('privacy')));

        $sections = ContentSchema::section('privacy', 'body')->repeaters['sections'];
        $this->assertSame([1, 30, false], [$sections->min, $sections->max, $sections->positional]);
        $this->assertSame(['heading', 'paragraphs', 'items'], array_keys($sections->fields));
        $this->assertSame(
            ['heading:Text:120:1', 'paragraphs:Paragraph:4000:1', 'items:Paragraph:4000:0'],
            array_map(fn ($f): string => "{$f->key}:{$f->kind->name}:{$f->maxLength}:".(int) $f->required, array_values($sections->fields)),
        );
        foreach ($sections->fields as $field) {
            $this->assertTrue($field->translatable, $field->key);
        }
        foreach (['id', 'anchor', 'version', 'effective_date'] as $key) {
            $this->assertNull(ContentSchema::field('privacy', 'body', "sections.{$key}"), "{$key} is not copy");
        }

        $this->assertTrue(ContentSchema::isValidAddress('privacy', 'body', 'sections.items', 30));
        $this->assertFalse(ContentSchema::isValidAddress('privacy', 'body', 'sections.items', 31));
        $this->assertFalse(ContentSchema::isValidAddress('privacy', 'body', 'sections.items', 0));

        $this->assertSame(80, ContentSchema::field('privacy', 'head', 'title')->maxLength);
        $this->assertSame(
            ['breadcrumb_home' => 40, 'breadcrumb_label' => 40, 'kicker' => 60, 'toc' => 40, 'toc_aria' => 80, 'version_label' => 40, 'effective_label' => 40, 'draft_title' => 80, 'draft_text' => 300],
            array_map(fn ($f): int => $f->maxLength, ContentSchema::section('privacy', 'chrome')->fields),
        );
        $this->assertSame(['meta_description'], array_keys(ContentSchema::section('privacy', 'seo')->fields));
        $this->assertSame(160, ContentSchema::field('privacy', 'seo', 'meta_description')->maxLength);

        $rules = ContentSchema::rulesFor('privacy', 'body', 'sections.paragraphs', 1);
        $this->assertFalse(Validator::make(['value' => ['nl' => str_repeat('a', 4000)]], $rules)->fails());
        $this->assertTrue(Validator::make(['value' => ['nl' => str_repeat('a', 4001)]], $rules)->fails());
        $this->assertTrue(Validator::make(['value' => ['nl' => '<b>x</b>']], $rules)->fails());
    }

    public function test_sectoren_registers_the_shared_chrome(): void
    {
        $this->assertSame(['head', 'audience', 'approach', 'norms', 'projects', 'faq', 'cta'], array_keys(ContentSchema::sections('sectoren')));
        $this->assertTrue(ContentSchema::isValidAddress('sectoren', 'norms', 'level_word', 0));
        $this->assertNull(ContentSchema::section('sectoren', 'seo'), 'the chrome has no meta of its own');
        $this->assertNull(ContentSchema::field('sectoren', 'head', 'draft_mark'), 'the dev-only draft mark is not copy');
    }

    /** @return array<string, array<int, string>> */
    private function shape(array $sections): array
    {
        $shape = [];
        foreach ($sections as $key => $section) {
            $shape[$key] = array_map(fn ($f): string => "{$f->key}:{$f->kind->name}:{$f->maxLength}:".(int) $f->required, $section->fields);
            foreach ($section->repeaters as $repeater) {
                $shape[$key] = [...$shape[$key], ...array_map(fn ($f): string => "{$repeater->key}.{$f->key}:{$f->maxLength}", $repeater->fields)];
            }
        }

        return $shape;
    }

    public function test_kennis_groups_are_three_fixed_titles_and_keep_ids_and_tags_out(): void
    {
        $groups = ContentSchema::section('kennis', 'groups');
        $this->assertSame(['title'], array_keys($groups->repeaters['groups']->fields));
        $this->assertSame([3, 3], [$groups->repeaters['groups']->min, $groups->repeaters['groups']->max]);
        $this->assertTrue(ContentSchema::isValidAddress('kennis', 'groups', 'groups.title', 3));
        $this->assertFalse(ContentSchema::isValidAddress('kennis', 'groups', 'groups.title', 4));
        foreach (['id', 'tags', 'groups.id', 'groups.tags'] as $key) {
            $this->assertNull(ContentSchema::field('kennis', 'groups', $key), "{$key} is a grouping key, not copy");
        }
    }

    public function test_new_pages_are_all_translatable_text_and_required(): void
    {
        foreach (['over-ons', 'kennis'] as $page) {
            foreach (ContentSchema::sections($page) as $section) {
                $fields = $section->fields;
                foreach ($section->repeaters as $repeater) {
                    $fields += $repeater->fields;
                }
                foreach ($fields as $field) {
                    $this->assertContains($field->kind, [FieldKind::Text, FieldKind::Paragraph]);
                    // CLA-854: the website dropped the history source heading, so it is optional (website schema.ts mirror).
                    $optional = "{$page}.{$section->key}.{$field->key}" === 'over-ons.history.source_heading';
                    $this->assertTrue($field->translatable && ($field->required xor $optional), "{$page}.{$section->key}.{$field->key}");
                }
            }
        }
    }

    public function test_every_home_section_has_at_least_one_field(): void
    {
        foreach (ContentSchema::sections('home') as $section) {
            $count = count($section->fields);
            foreach ($section->repeaters as $repeater) {
                $count += count($repeater->fields);
            }
            $this->assertGreaterThan(0, $count, "Section {$section->key} is empty.");
        }
    }

    public function test_field_definitions_resolve_top_level_and_repeater_keys(): void
    {
        $kicker = ContentSchema::field('home', 'hero', 'kicker');
        $this->assertSame(FieldKind::Text, $kicker->kind);
        $this->assertTrue($kicker->translatable);

        $url = ContentSchema::field('home', 'timeline', 'entries.source_url');
        $this->assertSame(FieldKind::Url, $url->kind);
        $this->assertFalse($url->translatable);

        $this->assertNull(ContentSchema::field('home', 'hero', 'nope'));
        $this->assertNull(ContentSchema::field('home', 'nope', 'kicker'));
        $this->assertNull(ContentSchema::field('nope', 'hero', 'kicker'));
        $this->assertNull(ContentSchema::field('home', 'faq', 'questions.nope'));
        $this->assertNull(ContentSchema::field('home', 'faq', 'nope.question'));
    }

    public function test_addresses_are_validated(): void
    {
        $this->assertTrue(ContentSchema::isValidAddress('home', 'hero', 'kicker', 0));
        $this->assertTrue(ContentSchema::isValidAddress('home', 'faq', 'questions.question', 1));
        $this->assertTrue(ContentSchema::isValidAddress('home', 'faq', 'questions.question', 20));

        $this->assertFalse(ContentSchema::isValidAddress('nope', 'hero', 'kicker', 0));
        $this->assertFalse(ContentSchema::isValidAddress('home', 'nope', 'kicker', 0));
        $this->assertFalse(ContentSchema::isValidAddress('home', 'hero', 'nope', 0));
        $this->assertFalse(ContentSchema::isValidAddress('home', 'hero', 'kicker', 1), 'top-level fields have no item');
        $this->assertFalse(ContentSchema::isValidAddress('home', 'faq', 'questions.question', 0), 'repeater items start at 1');
        $this->assertFalse(ContentSchema::isValidAddress('home', 'faq', 'questions.question', 21), 'beyond the repeater max');
        $this->assertFalse(ContentSchema::isValidAddress('home', 'faq', 'questions.question', -1));
    }

    public function test_rules_for_an_unknown_address_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ContentSchema::rulesFor('home', 'hero', 'nope', 0);
    }

    public function test_rules_enforce_max_length_required_and_plain_text(): void
    {
        $rules = ContentSchema::rulesFor('home', 'hero', 'title_lead', 0);
        $max = ContentSchema::field('home', 'hero', 'title_lead')->maxLength;

        $fails = fn (array $value) => Validator::make(['value' => $value], $rules)->fails();

        $this->assertFalse($fails(['nl' => 'Licht', 'fr' => 'Lumière']));
        $this->assertTrue($fails(['nl' => str_repeat('a', $max + 1)]));
        $this->assertTrue($fails(['nl' => 'Licht', 'en' => str_repeat('a', $max + 1)]));
        $this->assertTrue($fails(['fr' => 'Lumière']), 'the nl source is required');
        $this->assertTrue($fails(['nl' => '<b>Licht</b>']), 'plain text only');
    }

    public function test_rules_enforce_url_and_enum_and_store_a_single_locale(): void
    {
        $url = ContentSchema::rulesFor('home', 'timeline', 'entries.source_url', 1);
        $this->assertSame(['value', 'value.nl'], array_keys($url));
        $this->assertTrue(Validator::make(['value' => ['nl' => 'not a url']], $url)->fails());
        $this->assertTrue(Validator::make(['value' => ['nl' => 'javascript:alert(1)']], $url)->fails());
        $this->assertFalse(Validator::make(['value' => ['nl' => 'https://www.made-in.be/x']], $url)->fails());

        $enum = ContentSchema::rulesFor('home', 'timeline', 'entries.source_kind', 1);
        $this->assertTrue(Validator::make(['value' => ['nl' => 'other']], $enum)->fails());
        $this->assertFalse(Validator::make(['value' => ['nl' => 'company']], $enum)->fails());
    }

    public function test_method_no_subcontractors_and_contact_fact_labels_are_registered(): void
    {
        $method = ['no_sub_figure' => [10, false], 'no_sub_label' => [60, true], 'no_sub_text' => [600, true], 'no_sub_cta' => [80, true]];
        $contact = ['phone_label' => 40, 'email_label' => 40, 'address_label' => 40, 'hours_label' => 40];

        foreach ($method as $key => [$max, $translatable]) {
            $field = ContentSchema::field('home', 'method', $key);
            $this->assertNotNull($field, "method.{$key} missing");
            $this->assertSame($max, $field->maxLength);
            $this->assertSame($translatable, $field->translatable);
            $this->assertFalse($field->required, 'optional until the committed import JSON carries them (T6b)');
            $this->assertTrue(ContentSchema::isValidAddress('home', 'method', $key, 0));
            $this->assertTrue(Validator::make(['value' => ['nl' => str_repeat('a', $max + 1)]], ContentSchema::rulesFor('home', 'method', $key, 0))->fails());
        }
        $this->assertFalse(ContentSchema::isValidAddress('home', 'method', 'no_sub_figure', 1));

        foreach ($contact as $key => $max) {
            $field = ContentSchema::field('home', 'contact', $key);
            $this->assertNotNull($field, "contact.{$key} missing");
            $this->assertSame($max, $field->maxLength);
            $this->assertTrue($field->translatable);
            $this->assertFalse($field->required);
            $this->assertTrue(Validator::make(['value' => ['nl' => str_repeat('a', $max + 1)]], ContentSchema::rulesFor('home', 'contact', $key, 0))->fails());
        }

        foreach (['phone', 'email', 'address', 'hours'] as $fact) {
            foreach (['display', 'href', 'value'] as $suffix) {
                $this->assertNull(ContentSchema::field('home', 'contact', "{$fact}_{$suffix}"), 'company values belong to Site settings');
            }
        }
        $this->assertNull(ContentSchema::field('home', 'method', 'no_sub_href'));
    }

    public function test_every_label_key_exists_in_every_panel_locale(): void
    {
        $keys = [];
        foreach (ContentSchema::pages() as $page) {
            $keys[] = ContentSchema::pageLabelKey($page);
            foreach (ContentSchema::sections($page) as $section) {
                $keys[] = $section->labelKey;
                foreach ($section->fields as $field) {
                    // T8: a chrome field is labelled by its own (readable) key, not a lang entry.
                    if ($field->label === null) {
                        $keys[] = $field->labelKey;
                    }
                }
                foreach ($section->repeaters as $repeater) {
                    $keys[] = $repeater->labelKey;
                    foreach ($repeater->fields as $field) {
                        $keys[] = $field->labelKey;
                    }
                }
            }
        }

        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            foreach (array_unique($keys) as $key) {
                $this->assertTrue(Lang::has($key, $locale, false), "Missing {$key} in {$locale}.");
            }
        }
    }

    /**
     * Repeaters whose positions are tied to data the website keeps locally (sector card slug,
     * image and link; method step number, colour and image; kennis group id) are positional:
     * reordering or deleting an item in the editor would move a text onto another item.
     */
    public function test_only_lists_tied_to_local_data_are_positional(): void
    {
        $positional = [];
        foreach (\Modules\Website\Content\ContentSchema::pages() as $page) {
            foreach (\Modules\Website\Content\ContentSchema::sections($page) as $section) {
                foreach ($section->repeaters as $repeater) {
                    if ($repeater->positional) {
                        $positional[] = "{$page}.{$section->key}.{$repeater->key}";
                    }
                }
            }
        }
        sort($positional);

        $this->assertSame(['home.method.steps', 'home.reasons.claesen_steps', 'home.reasons.typical_steps', 'home.sectors.cards', 'kennis.groups.groups'], $positional);
    }
}

