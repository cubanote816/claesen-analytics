<?php

declare(strict_types=1);

namespace Modules\Website\Content;

use InvalidArgumentException;
use Modules\Website\Models\ContentEntry;

/**
 * CLA-798: the single registry of editable website copy — page > section > field.
 * It feeds the editor, validation, the API and the importer, so nothing else may
 * invent a content address.
 *
 * Address = (page, section, key, item_index). A top-level field has item_index
 * ContentEntry::NO_ITEM (0). A repeater field has key "{repeater}.{field}" and
 * an item_index from 1 to the repeater's max. Home is the only page so far
 * (T1); the data mirrors claesen-website-v2 src/data/home, about and kennis. Images are not
 * content (MediaSlot); only their `alt` texts are.
 */
final class ContentSchema
{
    /** @var array<string, array<string, Section>>|null */
    private static ?array $pages = null;

    /**
     * @return array<int, string>
     */
    public static function pages(): array
    {
        return array_keys(self::registry());
    }

    public static function pageLabelKey(string $page): string
    {
        return "website.content.pages.{$page}";
    }

    /**
     * @return array<string, Section>
     */
    public static function sections(string $page): array
    {
        return self::registry()[$page] ?? [];
    }

    public static function section(string $page, string $section): ?Section
    {
        return self::sections($page)[$section] ?? null;
    }

    public static function field(string $page, string $section, string $key): ?Field
    {
        $definition = self::section($page, $section);

        if ($definition === null) {
            return null;
        }

        if (! str_contains($key, '.')) {
            return $definition->fields[$key] ?? null;
        }

        [$repeater, $field] = explode('.', $key, 2);

        return ($definition->repeaters[$repeater] ?? null)?->fields[$field] ?? null;
    }

    /** True only for an existing field with an item_index that fits it. */
    public static function isValidAddress(string $page, string $section, string $key, int $itemIndex): bool
    {
        $field = self::field($page, $section, $key);

        if ($field === null) {
            return false;
        }

        if (! str_contains($key, '.')) {
            return $itemIndex === ContentEntry::NO_ITEM;
        }

        $repeater = self::section($page, $section)->repeaters[explode('.', $key, 2)[0]];

        return $itemIndex >= 1 && $itemIndex <= $repeater->max;
    }

    /**
     * @return array<string, array<int, mixed>>
     *
     * @throws InvalidArgumentException when the address is not in the registry
     */
    public static function rulesFor(string $page, string $section, string $key, int $itemIndex, string $attribute = 'value'): array
    {
        if (! self::isValidAddress($page, $section, $key, $itemIndex)) {
            throw new InvalidArgumentException("Unknown content address {$page}.{$section}.{$key}#{$itemIndex}.");
        }

        return self::field($page, $section, $key)->rules($attribute);
    }

    /** @return array<string, array<string, Section>> */
    private static function registry(): array
    {
        return self::$pages ??= ['home' => self::home(), 'over-ons' => self::overOns(), 'kennis' => self::kennis()];
    }

    /** @return array<string, Section> */
    private static function home(): array
    {
        $p = 'home';
        $head = fn (): array => [Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead')];

        $sections = [
            Section::make($p, 'hero', [
                Field::text('alt', 200), Field::text('credit', 80, false), Field::text('kicker', 80),
                Field::text('title_lead', 120), Field::text('title_accent', 120), Field::paragraph('sub'),
                Field::text('cta_primary', 80), Field::text('cta_secondary', 80),
            ]),
            Section::make($p, 'hero_stats', [], [Repeater::make('stats', 1, 8, [
                Field::text('stat_value', 20, false), Field::text('stat_unit', 20, true, false), Field::text('stat_label', 100),
            ])]),
            Section::make($p, 'sectors', [Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead')], [
                Repeater::make('cards', 1, 8, [
                    Field::text('badge', 40), Field::text('title', 120), Field::paragraph('text'),
                    Field::text('link', 80), Field::text('alt', 200),
                ])->positional(),
            ]),
            Section::make($p, 'method', [
                ...$head(),
                Field::text('no_sub_figure', 10, false, false), Field::text('no_sub_label', 60, true, false),
                Field::paragraph('no_sub_text', 600, false), Field::text('no_sub_cta', 80, true, false),
            ], [Repeater::make('steps', 1, 10, [
                Field::text('title', 120), Field::paragraph('text'), Field::text('pill', 40), Field::text('alt', 200),
            ])->positional()]),
            Section::make($p, 'reasons', [
                Field::text('kicker', 60), Field::text('title', 120),
                Field::text('statement_lead', 160), Field::text('statement_accent', 200),
            ], [Repeater::make('reasons', 1, 8, [Field::text('title', 120), Field::paragraph('text')])]),
            Section::make($p, 'faq', $head(), [Repeater::make('questions', 1, 20, [
                Field::text('question', 200), Field::paragraph('answer', 1200),
                Field::text('tag_1', 40, true, false), Field::text('tag_2', 40, true, false),
            ])]),
            Section::make($p, 'about', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead'), Field::text('image_alt', 200),
            ]),
            Section::make($p, 'timeline', [], [Repeater::make('entries', 1, 20, [
                Field::text('year', 12, false), Field::text('year_label', 40, true, false), Field::paragraph('text'),
                Field::enum('source_kind', ['company', 'external']),
                Field::text('source_label', 120, true, false), Field::text('source_name', 120, false, false),
                Field::text('source_date', 20, false, false), Field::url('source_url', false),
            ])]),
            Section::make($p, 'quote', [
                Field::text('badge', 40, false), Field::paragraph('quote', 400), Field::text('role', 120), Field::text('org', 120, false),
            ]),
            Section::make($p, 'funding', [
                Field::text('kicker', 60), Field::text('title', 160), Field::paragraph('lead'),
                Field::text('guide_kicker', 60), Field::text('guide_title', 120), Field::paragraph('guide_text'),
            ], [Repeater::make('dates', 1, 6, [Field::text('date', 20, false), Field::text('label', 160)])]),
            Section::make($p, 'tool', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead'), Field::text('cta', 80),
            ]),
            Section::make($p, 'featured', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead'),
                Field::text('badge_suffix', 40), Field::text('cta_case', 80), Field::text('cta_all', 80),
            ]),
            Section::make($p, 'contact', [
                ...$head(),
                Field::text('phone_label', 40, true, false), Field::text('email_label', 40, true, false),
                Field::text('address_label', 40, true, false), Field::text('hours_label', 40, true, false),
            ]),
            Section::make($p, 'clients', [Field::text('heading', 160)]),
        ];

        $keyed = [];
        foreach ($sections as $section) {
            $keyed[$section->key] = $section;
        }

        return $keyed;
    }

    /**
     * T7a: over-ons' own copy. Its timeline and method steps are the home page's
     * (home.timeline, home.method), so they are not registered twice.
     *
     * @return array<string, Section>
     */
    private static function overOns(): array
    {
        $p = 'over-ons';
        $block = fn (string $body = 'lead'): array => [Field::text('kicker', 60), Field::text('title', 120), Field::paragraph($body)];

        return self::keyed([
            Section::make($p, 'head', [
                ...$block(), Field::text('breadcrumb_label', 40), Field::text('breadcrumb_home', 40),
            ]),
            Section::make($p, 'history', [...$block(), Field::text('source_heading', 40)]),
            Section::make($p, 'inhouse', $block()),
            Section::make($p, 'team', $block('text')),
            Section::make($p, 'cta', [Field::text('title', 120), Field::paragraph('text'), Field::text('button', 80)]),
            self::seo($p),
        ]);
    }

    /**
     * T7a: kennis' own copy. The questions are home.faq. The group `id` and `tags` are
     * grouping keys tied to the FAQ tags and stay in the website; only the group title
     * is copy, at the group's fixed position (1 installatie, 2 normen, 3 subsidie).
     *
     * @return array<string, Section>
     */
    private static function kennis(): array
    {
        $p = 'kennis';

        return self::keyed([
            Section::make($p, 'head', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead'),
                Field::text('breadcrumb_label', 40), Field::text('breadcrumb_home', 40),
            ]),
            Section::make($p, 'groups', [Field::text('other_title', 80)], [Repeater::make('groups', 3, 3, [Field::text('title', 80)])->positional()]),
            Section::make($p, 'normen', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('text'),
                Field::text('tool_link', 80), Field::text('sectors_label', 80),
            ]),
            Section::make($p, 'cta', [Field::text('title', 120), Field::paragraph('text'), Field::text('button', 80)]),
            self::seo($p),
        ]);
    }

    private static function seo(string $page): Section
    {
        return Section::make($page, 'seo', [Field::text('meta_title', 70), Field::text('meta_description', 160)]);
    }

    /**
     * @param  array<int, Section>  $sections
     * @return array<string, Section>
     */
    private static function keyed(array $sections): array
    {
        $keyed = [];
        foreach ($sections as $section) {
            $keyed[$section->key] = $section;
        }

        return $keyed;
    }
}
