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
    /** T7b: the four sector pages (/sectoren/[sector]) share one structure. */
    private const SECTOR_PAGES = ['sector-sport', 'sector-stadions', 'sector-industrie', 'sector-publiek'];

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

    /**
     * The row's address in the editor's own words: "Home › Hero › Kicker", a repeater item as
     * "Home › Stats bar › Stat label (item 2)". An address outside the registry falls back to its keys.
     */
    public static function addressLabel(string $page, string $section, string $key, int $itemIndex = ContentEntry::NO_ITEM): string
    {
        $definition = self::section($page, $section);
        $field = self::field($page, $section, $key);

        $label = implode(' › ', [
            isset(self::registry()[$page]) ? __(self::pageLabelKey($page)) : $page,
            $definition !== null ? __($definition->labelKey) : $section,
            $field?->label() ?? $key,
        ]);

        return $itemIndex >= 1 ? $label.' ('.__('website.translation_review.item', ['n' => $itemIndex]).')' : $label;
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
        return self::$pages ??= [
            'home' => self::home(), 'over-ons' => self::overOns(), 'kennis' => self::kennis(),
            ...array_combine(self::SECTOR_PAGES, array_map(self::sector(...), self::SECTOR_PAGES)),
            'sectoren' => self::sectoren(), 'privacy' => self::privacy(),
            'ui' => self::ui(), 'notfound' => self::notFound(),
        ];
    }

    /** @return array<string, Section> */
    private static function home(): array
    {
        $p = 'home';
        // CLA-854: the home kickers were dropped from the website (main), so they are optional; reasons and featured still require theirs.
        $head = fn (): array => [Field::text('kicker', 60, true, false), Field::text('title', 120), Field::paragraph('lead')];

        $sections = [
            Section::make($p, 'hero', [
                Field::text('alt', 200), Field::text('credit_name', 80, false), Field::text('credit_place', 60),
                Field::text('kicker', 80, true, false),
                Field::text('title_lead', 120), Field::text('title_accent', 120), Field::paragraph('sub'),
                Field::text('cta_primary', 80), Field::text('cta_secondary', 80),
            ]),
            Section::make($p, 'hero_stats', [], [Repeater::make('stats', 1, 8, [
                Field::text('stat_value', 20, false), Field::text('stat_unit', 20, true, false), Field::text('stat_label', 100),
            ])]),
            Section::make($p, 'sectors', [Field::text('kicker', 60, true, false), Field::text('title', 120), Field::paragraph('lead')], [
                Repeater::make('cards', 1, 8, [
                    Field::text('badge', 40, true, false), Field::text('title', 120), Field::paragraph('text'),
                    Field::text('link', 80), Field::text('alt', 200),
                ])->positional(),
            ]),
            Section::make($p, 'method', [
                ...$head(),
                Field::text('no_sub_figure', 10, false, false), Field::text('no_sub_label', 60, true, false),
                Field::paragraph('no_sub_text', 600, false), Field::text('no_sub_cta', 80, true, false),
            ], [Repeater::make('steps', 1, 10, [
                Field::text('title', 120), Field::paragraph('text'), Field::text('pill', 40, true, false), Field::text('alt', 200),
            ])->positional()]),
            Section::make($p, 'reasons', [
                Field::text('kicker', 60), Field::text('title', 120),
                Field::text('statement_lead', 160), Field::text('statement_accent', 200),
                // #waarom-compare lanes (CLA-854 S5)
                Field::text('typical_label', 40), Field::text('typical_meta', 40), Field::text('typical_footer', 120),
                Field::text('claesen_label', 40), Field::text('claesen_meta', 40), Field::text('claesen_footer', 120),
            ], [
                Repeater::make('reasons', 1, 8, [Field::text('title', 120), Field::paragraph('text'), Field::text('tag', 60)]),
                Repeater::make('typical_steps', 4, 4, [Field::text('text', 60)])->positional(),
                Repeater::make('claesen_steps', 4, 4, [Field::text('text', 60)])->positional(),
            ]),
            Section::make($p, 'faq', $head(), [Repeater::make('questions', 1, 20, [
                Field::text('question', 200), Field::paragraph('answer', 1200),
                Field::text('tag_1', 40, true, false), Field::text('tag_2', 40, true, false),
            ])]),
            Section::make($p, 'about', [
                Field::text('kicker', 60, true, false), Field::text('title', 120), Field::paragraph('lead'), Field::text('image_alt', 200),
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
                Field::text('kicker', 60, true, false), Field::text('title', 160), Field::paragraph('lead'),
                Field::text('guide_kicker', 60), Field::text('guide_title', 120), Field::paragraph('guide_text'),
            ], [Repeater::make('dates', 1, 6, [Field::text('date', 20, false), Field::text('label', 160)])]),
            Section::make($p, 'tool', [
                Field::text('kicker', 60, true, false), Field::text('title', 120), Field::paragraph('lead'), Field::text('cta', 80),
            ]),
            Section::make($p, 'featured', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead'), Field::text('catalog_title', 120),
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
            Section::make($p, 'history', [...$block(), Field::text('source_heading', 40, true, false)]),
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

    /**
     * T7b: the copy of one sector page. The website keeps slug, draft flag, project
     * filters and the norm rows (technical lux data, like the Normenwijzer). The norms
     * block exists only for sport and stadions, so it is optional. Challenges and FAQ
     * carry no image or icon per item: free lists.
     *
     * @return array<string, Section>
     */
    private static function sector(string $p): array
    {
        return self::keyed([
            Section::make($p, 'hero', [Field::text('title', 120), Field::paragraph('lead', 300)]),
            Section::make($p, 'audience', [Field::text('title', 120), Field::paragraph('text')]),
            Section::make($p, 'challenges', [], [Repeater::make('challenges', 1, 6, [Field::text('title', 100), Field::paragraph('text', 400)])]),
            Section::make($p, 'norms', [Field::text('title', 120, true, false), Field::paragraph('lead', 400, false)]),
            Section::make($p, 'faq', [], [Repeater::make('questions', 1, 10, [Field::text('question', 160), Field::paragraph('answer', 800)])]),
            self::seo($p),
        ]);
    }

    /**
     * T7b: page chrome shared by the four sector pages (data/sectors/strings.ts). The
     * dev-only draft mark and the unused strings are not registered.
     *
     * @return array<string, Section>
     */
    private static function sectoren(): array
    {
        $p = 'sectoren';

        return self::keyed([
            Section::make($p, 'head', [Field::text('breadcrumb_label', 40), Field::text('breadcrumb_home', 40), Field::text('breadcrumb_sectors', 40)]),
            Section::make($p, 'audience', [Field::text('kicker', 60)]),
            Section::make($p, 'approach', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('lead', 300), Field::text('link', 80),
            ]),
            Section::make($p, 'norms', [
                Field::text('kicker', 60), Field::text('level_word', 40), Field::text('col_level', 40), Field::text('col_value', 80),
                Field::text('col_source', 40), Field::text('col_tv', 40), Field::text('table_caption', 80),
                Field::text('unverified_badge', 60, true, false), Field::text('no_source', 80), Field::text('more_link', 120),
            ]),
            Section::make($p, 'projects', [
                Field::text('kicker', 60), Field::text('title', 120), Field::paragraph('empty_text', 300), Field::text('all_link', 80),
            ]),
            Section::make($p, 'faq', [Field::text('kicker', 60), Field::text('title', 120)]),
            Section::make($p, 'cta', [Field::text('title', 120), Field::paragraph('text', 300)]),
        ]);
    }

    /**
     * T7c / S5: the privacy statement. The sections are a free list; their anchor `id` is not copy
     * (the website derives it by position), `paragraphs` and `items` are plain text split on blank
     * lines / lines by the website. Version and effective date stay in LegalDocument. The page
     * title also feeds the meta title (the website appends the site name), so only the
     * description is registered. Longest current values (NL/FR/EN/DE): title 36 -> 80, heading 36
     * -> 120, joined paragraphs 522 and items 438 -> 4000, meta description 133 -> 160. The chrome
     * (data/legal/strings.ts) is shared with the future cookies/terms pages and kept here until they exist.
     *
     * @return array<string, Section>
     */
    private static function privacy(): array
    {
        $p = 'privacy';

        return self::keyed([
            Section::make($p, 'head', [Field::text('title', 80)]),
            Section::make($p, 'body', [], [Repeater::make('sections', 1, 30, [
                Field::text('heading', 120), Field::paragraph('paragraphs', 4000), Field::paragraph('items', 4000, false),
            ])]),
            Section::make($p, 'chrome', [
                Field::text('breadcrumb_home', 40), Field::text('breadcrumb_label', 40), Field::text('kicker', 60),
                Field::text('toc', 40), Field::text('toc_aria', 80), Field::text('version_label', 40),
                Field::text('effective_label', 40), Field::text('draft_title', 80), Field::paragraph('draft_text', 300),
            ]),
            Section::make($p, 'seo', [Field::text('meta_description', 160)]),
        ]);
    }

    /**
     * T8: the site chrome (website src/lib/i18n/ui.ts), one field per used key so the website maps 1:1.
     * Left out: meta_* of over-ons, kennis, sector and privacy (their `seo` sections), the dev-only
     * todo_* and example_banner, and the unused case_related. See UiChrome for sizes and tokens.
     *
     * @return array<string, Section>
     */
    private static function ui(): array
    {
        $sections = [];
        foreach (UiChrome::SECTIONS as $key => $keys) {
            $fields = [];
            foreach ($keys as $name => $spec) {
                [$max, $tokens] = is_array($spec) ? $spec : [$spec, []];
                $fields[] = Field::chrome($name, $max, $max > 100, $tokens);
            }
            $sections[] = Section::make('ui', $key, $fields);
        }

        return self::keyed($sections);
    }

    /**
     * T8: the 404 page (src/pages/404.astro). It shows every locale at once, so the website reads
     * the page once per locale. Longest current values: title 20, meta title 41, text 36, links 18.
     *
     * @return array<string, Section>
     */
    private static function notFound(): array
    {
        $p = 'notfound';

        return self::keyed([
            Section::make($p, 'head', [Field::text('title', 80), Field::text('meta_title', 70), Field::text('meta_description', 160)]),
            Section::make($p, 'message', [Field::text('text', 120), Field::text('link_home', 60), Field::text('link_projects', 60)]),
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
