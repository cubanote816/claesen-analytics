<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use App\Support\Documentation\ModuleGuide;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 022 part A, slice A4 (CLA-934): the user guide reads «LightAtlas» with the 022 vocabulary.
 * Only the front matter and the running text change: every anchor stays as it was, because the
 * coverage tests and the links between sections rely on them. The module folder and slug stay
 * `FieldOps`.
 */
class LightAtlasGuideTest extends TestCase
{
    /**
     * Old names and old vocabulary per guide locale, as case-insensitive regular expressions.
     * The guide is checked as a person reads it (rendered, tags and link targets left out), so
     * «FieldOps» may remain only inside URLs and slugs, which are never visible text.
     *
     * @var array<string, array<string, string>>
     */
    private const FORBIDDEN = [
        'en' => [
            'Field Operations' => '/Field Operations/i',
            'FieldOps' => '/FieldOps/i',
            'Structure' => '/\bstructures?\b/i',
            'Terrain' => '/\bterrains?\b/i',
            'Complex' => '/\bcomplex(es)?\b/i',
            'Luminaire frame' => '/\bluminaire frames?\b/i',
            'Service request' => '/\bservice requests?\b/i',
            'Safety type' => '/\bsafety types?\b/i',
        ],
        'nl' => [
            'Field Operations' => '/Field Operations/i',
            'FieldOps' => '/FieldOps/i',
            'Structuur' => '/\bstructu(ur|ren)\b/i',
            'Elektrisch bord' => '/\belektrisch bord(en)?\b/i',
            'Elektriciteitsbord' => '/\belektriciteitsbord(en)?\b/i',
            'Armatuurframe' => '/\barmatuurframes?\b/i',
            'Servicemelding' => '/\bservicemeldingen?\b/i',
            'Veiligheidstype' => '/\bveiligheidstypen?\b/i',
        ],
    ];

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['en' => ['en'], 'nl' => ['nl']];
    }

    private function directory(): string
    {
        return ModuleGuide::directoryFor('FieldOps');
    }

    private function visibleText(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
    }

    #[DataProvider('locales')]
    public function test_the_guide_title_and_navigation_label_are_lightatlas(string $locale): void
    {
        $meta = ModuleGuide::meta($this->directory(), $locale);

        $this->assertSame('LightAtlas', $meta['title']);
        $this->assertSame('LightAtlas', $meta['navigation_label']);
        $this->assertSame('FieldOps', $meta['module']);
        $this->assertSame($locale, $meta['locale']);
        $this->assertSame('LightAtlas', ModuleGuide::render($this->directory(), $locale)->title);
    }

    #[DataProvider('locales')]
    public function test_the_rendered_guide_has_no_old_name_and_no_old_vocabulary(string $locale): void
    {
        $guide = ModuleGuide::render($this->directory(), $locale);
        $text = $this->visibleText($guide->html);

        $this->assertSame($locale, $guide->locale);
        $this->assertSame([], $guide->missingKeys);
        $this->assertStringContainsString('LightAtlas', $text);

        $problems = [];

        foreach (self::FORBIDDEN[$locale] as $name => $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as [$found, $offset]) {
                    $problems[] = "{$locale} guide shows «{$name}»: …".preg_replace('/\s+/', ' ', substr($text, max(0, $offset - 60), 140)).'…';
                }
            }
        }

        $this->assertSame([], $problems);
    }

    /**
     * The guide's own text gives the height in metres. The unit inside a field label («Height (cm)»)
     * comes from the lang file and changes with the height slice (A2), so placeholders are left out.
     */
    #[DataProvider('locales')]
    public function test_the_guide_text_names_no_centimetres(string $locale): void
    {
        $markdown = (string) file_get_contents($this->directory()."/{$locale}.md");
        $prose = (string) preg_replace('/\[\[[^\]]*\]\]|\{#[^}]*\}/', '', $markdown);

        $this->assertDoesNotMatchRegularExpression('/\bcentimet(re|er)s?\b|\bcm\b/i', $prose);
    }

    #[DataProvider('locales')]
    public function test_every_anchor_is_unchanged(string $locale): void
    {
        $pinned = array_values(array_filter(array_map('trim', file(__DIR__.'/../Fixtures/user-guide-anchors.txt') ?: [])));
        $this->assertCount(176, $pinned);

        $markdown = (string) file_get_contents($this->directory()."/{$locale}.md");
        preg_match_all('/\{#([^}]+)\}/', $markdown, $matches);
        $anchors = $matches[1];

        // Every pinned anchor is still there, spelled the same and in the same order; later features may add
        // new anchors between them (e.g. «Open in LightAtlas», the duplicate actions).
        $this->assertSame($anchors, array_values(array_unique($anchors)), "duplicate anchors in {$locale}.md");
        $kept = array_values(array_intersect($anchors, $pinned));
        $this->assertSame($pinned, $kept, "anchors of {$locale}.md");
    }

    #[DataProvider('locales')]
    public function test_the_menu_sentence_no_longer_claims_only_two_items_are_in_the_menu(string $locale): void
    {
        $text = $this->visibleText(ModuleGuide::render($this->directory(), $locale)->html);

        $this->assertDoesNotMatchRegularExpression(
            $locale === 'en' ? '/\bOnly [^.]*\b(are|is) in the menu/i' : '/\bAlleen [^.]*\bstaan in het menu/i',
            $text,
        );
    }

    #[DataProvider('locales')]
    public function test_the_height_is_given_in_metres(string $locale): void
    {
        $text = $this->visibleText(ModuleGuide::render($this->directory(), $locale)->html);

        $this->assertMatchesRegularExpression('/\b3–80 m\b/u', $text);
    }
}
