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
        $this->assertSame(['home'], ContentSchema::pages());
        $this->assertSame(
            ['hero', 'hero_stats', 'sectors', 'method', 'reasons', 'faq', 'about', 'timeline', 'quote', 'funding', 'tool', 'featured', 'contact', 'clients'],
            array_keys(ContentSchema::sections('home')),
        );
        $this->assertSame([], ContentSchema::sections('unknown'));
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
        $rules = ContentSchema::rulesFor('home', 'hero', 'kicker', 0);
        $max = ContentSchema::field('home', 'hero', 'kicker')->maxLength;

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
                    $keys[] = $field->labelKey;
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
}
