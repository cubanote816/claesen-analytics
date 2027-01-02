<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use RuntimeException;

/**
 * CLA-937 (E1a) — the approved LightAtlas drawings for fields, poles and electrical boards.
 *
 * BACKOFFICE ONLY (S18(3)): the API pin catalogs (`StructurePinCatalog`, `TerrainPinCatalog`,
 * `ElectricalBoardPinCatalog`) and the client portal keep their own icons and are not read here.
 * There is no drawing for the site («C») marker, so none is exposed.
 *
 * `resources/pins/pin-drawings.json` is the source of truth (paths, colours per state, sizes). The
 * `.svg` files next to it are the «ok» state reference, kept equal by a test.
 *
 * Output is built only from that JSON. The caller can pick a known type code and a known state;
 * anything else falls back (pole → «other», state → «ok», field → plain tile), so no caller input
 * ever reaches the markup. Every JSON value is also checked against a strict whitelist before it is
 * written, so a tampered asset throws instead of producing markup.
 *
 * The pole's foot is the real position: see `poleAnchor()` / `anchor()`.
 */
final class LightAtlasPinDrawings
{
    public const STATE_OK = 'ok';

    private const FALLBACK_POLE = 'other';

    /** Radius of the white dot on a field tile with no known sport (design brief: «ficha negra con un punto blanco»). */
    private const FIELD_FALLBACK_DOT_RADIUS = 2.6;

    private const PATH_RE = '/^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]*$/';

    private const COLOR_RE = '/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[0-9.]+(\s*,\s*[0-9.]+){2,3}\s*\))$/';

    private const DASH_RE = '/^[0-9.]+( [0-9.]+)*$/';

    private const TRANSFORM_RE = '/^(rotate|scale)\(-?[0-9.]+( -?[0-9.]+)*\)$/';

    private const VIEWBOX_RE = '/^-?[0-9.]+( -?[0-9.]+){3}$/';

    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    /**
     * @return list<string> state names defined by the JSON: ok, selected, fault, pending
     */
    public static function states(): array
    {
        return array_keys(self::data()['states']);
    }

    /**
     * @return list<string> pole type codes, «other» (the fallback) last
     */
    public static function poleCodes(): array
    {
        return array_keys(self::data()['pole']['types']);
    }

    /**
     * @return list<string> sport codes that have a field drawing
     */
    public static function fieldCodes(): array
    {
        return array_keys(self::data()['field']['glyphs']);
    }

    /**
     * Pole silhouette. Unknown, empty or null code → «other».
     */
    public static function pole(?string $code, string $state = self::STATE_OK): string
    {
        $pole = self::data()['pole'];
        $type = $pole['types'][self::knownKey($code, $pole['types'], self::FALLBACK_POLE)];
        $c = self::colors($state);

        $silhouette = self::path($type['silhouette']);
        $ringWidth = self::num($pole['ringWidth']);
        $edgeWidth = self::num($pole['edgeWidth']);
        $dash = self::dashAttr($c['dash']);

        $svg = self::open($pole['viewBox'], self::size('pole'))
            .'<path d="'.$silhouette.'" fill="none" stroke="'.$c['ring'].'" stroke-width="'.$ringWidth.'" stroke-linejoin="round"/>'
            .'<path d="'.$silhouette.'" fill="'.$c['edge'].'" stroke="'.$c['edge'].'" stroke-width="'.$edgeWidth.'"'.$dash.' stroke-linejoin="round"/>'
            .'<path d="'.$silhouette.'" fill="'.$c['body'].'"/>'
            .'<path d="'.self::path($type['lamps']).'" fill="'.$c['ink'].'"/>';

        if ($type['lattice'] !== '') {
            $svg .= '<path d="'.self::path($type['lattice']).'" fill="none" stroke="'.$c['ink'].'" stroke-width="'.self::num($pole['latticeWidth']).'"/>';
        }

        return $svg.'</svg>';
    }

    /**
     * Field tile with the sport glyph. Unknown, empty or null code → the plain tile with a dot.
     */
    public static function field(?string $code, string $state = self::STATE_OK): string
    {
        $field = self::data()['field'];
        $c = self::colors($state);
        $tile = $field['tile'];
        $geometry = 'x="'.self::num($tile['x']).'" y="'.self::num($tile['y']).'" width="'.self::num($tile['width']).'" height="'.self::num($tile['height']).'" rx="'.self::num($tile['rx']).'"';

        $svg = self::open($field['viewBox'], self::size('field'))
            .'<rect '.$geometry.' fill="none" stroke="'.$c['ring'].'" stroke-width="'.self::num($field['ringWidth']).'"/>'
            .'<rect '.$geometry.' fill="'.$c['body'].'" stroke="'.$c['edge'].'" stroke-width="'.self::num($field['edgeWidth']).'"'.self::dashAttr($c['dash']).'/>';

        $glyph = is_string($code) && isset($field['glyphs'][$code]) ? $field['glyphs'][$code] : null;

        if ($glyph === null) {
            return $svg.'<circle cx="0" cy="0" r="'.self::num(self::FIELD_FALLBACK_DOT_RADIUS).'" fill="'.$c['ink'].'"/></svg>';
        }

        $transform = $glyph['transform'] !== '' ? ' transform="'.self::transform($glyph['transform']).'"' : '';
        $svg .= '<g transform="scale('.self::num($field['glyphScale']).')"><g'.$transform.' stroke-linecap="round" stroke-linejoin="round">';

        if ($glyph['solid'] !== '') {
            $svg .= '<path d="'.self::path($glyph['solid']).'" fill="'.$c['ink'].'"/>';
        }
        if ($glyph['main'] !== '') {
            $svg .= '<path d="'.self::path($glyph['main']).'" fill="none" stroke="'.$c['ink'].'" stroke-width="'.self::num($glyph['mainWidth']).'"/>';
        }
        if ($glyph['thin'] !== '') {
            $svg .= '<path d="'.self::path($glyph['thin']).'" fill="none" stroke="'.$c['ink'].'" stroke-width="'.self::num($glyph['thinWidth']).'"/>';
        }
        if ($glyph['hole'] !== '') {
            $svg .= '<path d="'.self::path($glyph['hole']).'" fill="'.$c['body'].'"/>';
        }

        return $svg.'</g></g></svg>';
    }

    /**
     * Electrical board (a box with a bolt).
     */
    public static function board(string $state = self::STATE_OK): string
    {
        $board = self::data()['board'];
        $c = self::colors($state);
        $box = $board['box'];
        $geometry = 'x="'.self::num($box['x']).'" y="'.self::num($box['y']).'" width="'.self::num($box['width']).'" height="'.self::num($box['height']).'" rx="'.self::num($box['rx']).'"';

        return self::open($board['viewBox'], self::size('board'))
            .'<rect '.$geometry.' fill="none" stroke="'.$c['ring'].'" stroke-width="'.self::num($board['ringWidth']).'"/>'
            .'<rect '.$geometry.' fill="'.$c['body'].'" stroke="'.$c['edge'].'" stroke-width="'.self::num($board['edgeWidth']).'"'.self::dashAttr($c['dash']).'/>'
            .'<path d="'.self::path($board['bolt']).'" fill="'.$c['ink'].'"/>'
            .'</svg>';
    }

    /**
     * The pole's foot, the real position of the pole, in viewBox units from the top-left corner.
     *
     * @return array{0: int, 1: int} [x, y], e.g. [16, 43] in the 32×46 viewBox
     */
    public static function poleAnchor(): array
    {
        [$x, $y] = self::data()['pole']['anchor'];

        return [(int) $x, (int) $y];
    }

    /**
     * Anchor of a marker («pole», «field» or «board») in viewBox units from the top-left corner,
     * plus the viewBox size: pole = the foot (16,43 of 32×46); field and board = the centre.
     *
     * @return array{x: int|float, y: int|float, width: int|float, height: int|float}
     */
    public static function anchor(string $kind): array
    {
        [$minX, $minY, $width, $height] = array_map('floatval', explode(' ', self::viewBox($kind)));

        if ($kind === 'pole') {
            [$x, $y] = self::poleAnchor();
        } elseif ($kind === 'board') {
            $box = self::data()['board']['box'];
            $x = $box['x'] + $box['width'] / 2 - $minX;
            $y = $box['y'] + $box['height'] / 2 - $minY;
        } else {
            // field: the glyph is centred on 0,0 of its viewBox.
            $x = -$minX;
            $y = -$minY;
        }

        return ['x' => self::intIfWhole($x), 'y' => self::intIfWhole($y), 'width' => self::intIfWhole($width), 'height' => self::intIfWhole($height)];
    }

    /**
     * Rendered size in px (the `width`/`height` of the reference files): pole 28×40, field 36×36, board 24×29.
     *
     * @return array{0: int, 1: int}
     */
    public static function size(string $kind): array
    {
        $sizes = self::data()['sizes'];

        return match ($kind) {
            'pole' => [(int) $sizes['pole']['mid'][0], (int) $sizes['pole']['mid'][1]],
            'field' => [(int) $sizes['field']['mid'], (int) $sizes['field']['mid']],
            'board' => [(int) $sizes['board']['near'][0], (int) $sizes['board']['near'][1]],
            default => throw new RuntimeException("Unknown pin kind [{$kind}]."),
        };
    }

    /**
     * Everything a Leaflet `L.icon` needs for one marker (CLA-937 E1b): the `data:` URI, the rendered size and
     * the anchor in PIXELS of that size (the pole's foot = the real position; field and board = the centre).
     * The pixel anchor follows the SVG's default `meet` fit of the viewBox into width×height.
     * `popupAnchor` is the top of the icon, used for tooltips and popups.
     *
     * @param  string  $kind  «pole», «field» or «board»
     * @param  ?string  $code  pole type code or sport code; ignored for «board». Unknown/empty → the fallback drawing
     * @return array{url: string, size: array{0: int, 1: int}, anchor: array{0: int, 1: int}, popupAnchor: array{0: int, 1: int}}
     */
    public static function icon(string $kind, ?string $code = null, string $state = self::STATE_OK): array
    {
        $svg = match ($kind) {
            'pole' => self::pole($code, $state),
            'field' => self::field($code, $state),
            'board' => self::board($state),
            default => throw new RuntimeException("Unknown pin kind [{$kind}]."),
        };

        [$width, $height] = self::size($kind);
        $anchor = self::anchor($kind);
        $scale = min($width / $anchor['width'], $height / $anchor['height']);
        $x = (int) round(($width - $anchor['width'] * $scale) / 2 + $anchor['x'] * $scale);
        $y = (int) round(($height - $anchor['height'] * $scale) / 2 + $anchor['y'] * $scale);

        return [
            'url' => self::dataUri($svg),
            'size' => [$width, $height],
            'anchor' => [$x, $y],
            'popupAnchor' => [0, -$y],
        ];
    }

    /**
     * `data:` URI (base64) for use in an `<img>`.
     */
    public static function dataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    // ----- internals -----

    /**
     * @return array<string, mixed>
     */
    private static function data(): array
    {
        if (self::$data === null) {
            $file = __DIR__.'/../resources/pins/pin-drawings.json';
            $raw = @file_get_contents($file);
            if ($raw === false) {
                throw new RuntimeException('LightAtlas pin drawings asset is missing: '.$file);
            }
            self::$data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        }

        return self::$data;
    }

    private static function viewBox(string $kind): string
    {
        $data = self::data();
        $viewBox = match ($kind) {
            'pole' => $data['pole']['viewBox'],
            'field' => $data['field']['viewBox'],
            'board' => $data['board']['viewBox'],
            default => throw new RuntimeException("Unknown pin kind [{$kind}]."),
        };

        return self::check($viewBox, self::VIEWBOX_RE);
    }

    /**
     * @param  array<string, mixed>  $known
     */
    private static function knownKey(?string $code, array $known, string $fallback): string
    {
        return is_string($code) && array_key_exists($code, $known) ? $code : $fallback;
    }

    /**
     * Colours of a state; unknown state → «ok». Every value is whitelisted.
     *
     * @return array{body: string, ink: string, edge: string, ring: string, dash: string}
     */
    private static function colors(string $state): array
    {
        $states = self::data()['states'];
        $c = $states[array_key_exists($state, $states) ? $state : self::STATE_OK];

        return [
            'body' => self::check($c['body'], self::COLOR_RE),
            'ink' => self::check($c['ink'], self::COLOR_RE),
            'edge' => self::check($c['edge'], self::COLOR_RE),
            'ring' => self::check($c['ring'], self::COLOR_RE),
            'dash' => $c['dash'] === 'none' ? 'none' : self::check($c['dash'], self::DASH_RE),
        ];
    }

    /**
     * @param  array{0: int|float, 1: int|float}|array<int, int|float>  $size
     */
    private static function open(string $viewBox, array $size): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="'.self::check($viewBox, self::VIEWBOX_RE)
            .'" width="'.$size[0].'" height="'.$size[1].'" overflow="visible" aria-hidden="true">';
    }

    private static function dashAttr(string $dash): string
    {
        return $dash === 'none' ? '' : ' stroke-dasharray="'.$dash.'"';
    }

    private static function path(string $d): string
    {
        return self::check($d, self::PATH_RE);
    }

    private static function transform(string $t): string
    {
        return self::check($t, self::TRANSFORM_RE);
    }

    private static function check(mixed $value, string $pattern): string
    {
        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new RuntimeException('LightAtlas pin drawings asset holds a value that is not allowed in the markup.');
        }

        return $value;
    }

    private static function num(int|float $n): string
    {
        return rtrim(rtrim(sprintf('%.4F', $n), '0'), '.');
    }

    private static function intIfWhole(int|float $n): int|float
    {
        return floor((float) $n) === (float) $n ? (int) $n : (float) $n;
    }
}
