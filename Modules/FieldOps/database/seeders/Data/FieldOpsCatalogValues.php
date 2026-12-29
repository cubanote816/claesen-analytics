<?php

declare(strict_types=1);

namespace Modules\FieldOps\Database\Seeders\Data;

/**
 * Single source of the FieldOps catalog values (CLA-878).
 *
 * Every catalog seeder (AccessTypeSeeder, TerrainTypeSeeder, …) and the production
 * FieldOpsInitialCatalogSeeder read their lists from here, so the values exist in exactly
 * one place. Locales are the canonical FieldOps four: nl/en/fr/de (FO-008, no `es`).
 *
 * Pure data: no database access, no side effects. How a list is written (match keys,
 * create-only vs. update) stays in each seeder.
 */
final class FieldOpsCatalogValues
{
    /**
     * Standard rectangular outdoor sport dimensions (meters) per terrain code.
     * Irregular or non-rectangular sports stay absent so the outline editor never forces a false box.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    public const TERRAIN_DEFAULT_DIMENSIONS = [
        'soccer' => [105.00, 68.00],
        'tennis' => [23.77, 10.97],
        'padel' => [20.00, 10.00],
        'hockey' => [91.40, 55.00],
        'basketball' => [28.00, 15.00],
        'volleyball' => [18.00, 9.00],
        'petanque' => [15.00, 4.00],
        'multi_sport' => [40.00, 20.00],
        'korfball' => [40.00, 20.00],
        'rugby' => [100.00, 70.00],
        'american_football' => [109.73, 48.76],
        'beach_volleyball' => [16.00, 8.00],
        'equestrian' => [60.00, 20.00],
    ];

    /** Placeholder for luminaires detected by the AI whose type could not be identified (CLA-391). */
    public const PLACEHOLDER_GROUP_NAME = 'Other';

    public const PLACEHOLDER_BRAND = 'Unknown';

    public const PLACEHOLDER_TYPE_NAME = 'Unidentified fixture — pending replacement';

    /**
     * Names of the access types (translatable `name`).
     *
     * @return list<array{en: string, nl: string, fr: string, de: string}>
     */
    public static function accessTypes(): array
    {
        return [
            ['en' => 'No access (only Cherrypicker)', 'nl' => 'Geen toegang (enkel hoogwerker)', 'fr' => 'Pas d\'accès (nacelle uniquement)', 'de' => 'Kein Zugang (nur Hubarbeitsbühne)'],
            ['en' => 'Steps', 'nl' => 'Trapjes', 'fr' => 'Marches', 'de' => 'Stufen'],
            ['en' => 'Ladder', 'nl' => 'Ladder', 'fr' => 'Échelle', 'de' => 'Leiter'],
            ['en' => 'Other', 'nl' => 'Andere', 'fr' => 'Autre', 'de' => 'Andere'],
        ];
    }

    /**
     * Names of the electrical board types (translatable `name`). nl «Kast» / fr «Armoire» confirmed 2026-12-26 for the «Cabinet» row.
     *
     * @return list<array{en: string, nl: string, fr: string, de: string}>
     */
    public static function electricalBoardTypes(): array
    {
        return [
            ['en' => 'Cabinet', 'nl' => 'Kast', 'fr' => 'Armoire', 'de' => 'Schrank'],
            ['en' => 'Plate in pole', 'nl' => 'Plaat in paal', 'fr' => 'Plaque en poteau', 'de' => 'Platte im Mast'],
            ['en' => 'Street cabinet', 'nl' => 'Straatkast', 'fr' => 'Armoire de rue', 'de' => 'Straßenschrank'],
        ];
    }

    /**
     * Names of the safety types (translatable `name`).
     *
     * @return list<array{en: string, nl: string, fr: string, de: string}>
     */
    public static function safetyTypes(): array
    {
        return [
            ['en' => 'No Security', 'nl' => 'Geen beveiliging', 'fr' => 'Aucune sécurité', 'de' => 'Keine Sicherung'],
            ['en' => 'Cable', 'nl' => 'Veiligheidskabel', 'fr' => 'Câble', 'de' => 'Sicherheitskabel'],
            ['en' => 'Rail', 'nl' => 'Veiligheidsrail', 'fr' => 'Rail', 'de' => 'Schiene'],
            ['en' => 'Other', 'nl' => 'Andere', 'fr' => 'Autre', 'de' => 'Andere'],
        ];
    }

    /**
     * Structure types: translatable `name`, unique `code` (null for «Other») and pin colour.
     *
     * @return list<array{en: string, nl: string, fr: string, de: string, code: ?string, pin_color: ?string}>
     */
    public static function structureTypes(): array
    {
        return [
            ['en' => 'Conical', 'nl' => 'Conische mast', 'fr' => 'Conique', 'de' => 'Konischer Mast', 'code' => 'conical', 'pin_color' => '#f5a524'],
            ['en' => 'Lattice', 'nl' => 'Vakwerkmast', 'fr' => 'Treillis', 'de' => 'Gittermast', 'code' => 'lattice', 'pin_color' => '#f5a524'],
            ['en' => 'Hinged', 'nl' => 'Kantelmast', 'fr' => 'À charnière', 'de' => 'Klappmast', 'code' => 'hinged', 'pin_color' => '#f5a524'],
            ['en' => 'Roof', 'nl' => 'Dakconstructie', 'fr' => 'Toit', 'de' => 'Dachkonstruktion', 'code' => 'roof', 'pin_color' => '#f5a524'],
            ['en' => 'Other', 'nl' => 'Andere', 'fr' => 'Autre', 'de' => 'Andere', 'code' => null, 'pin_color' => null],
        ];
    }

    /**
     * Terrain types: translatable `type`, unique `code` and pin colour (CLA-256/CLA-269).
     *
     * @return list<array{code: string, pin_color: string, en: string, nl: string, fr: string, de: string}>
     */
    public static function terrainTypes(): array
    {
        return [
            ['code' => 'soccer', 'pin_color' => '#4c8c4a', 'en' => 'Soccer', 'nl' => 'Voetbal', 'fr' => 'Football', 'de' => 'Fußball'],
            ['code' => 'tennis', 'pin_color' => '#a7b23c', 'en' => 'Tennis', 'nl' => 'Tennis', 'fr' => 'Tennis', 'de' => 'Tennis'],
            ['code' => 'athletics', 'pin_color' => '#c0392b', 'en' => 'Athletics', 'nl' => 'Atletiek', 'fr' => 'Athlétisme', 'de' => 'Leichtathletik'],
            ['code' => 'padel', 'pin_color' => '#2e9e8f', 'en' => 'Padel', 'nl' => 'Padel', 'fr' => 'Padel', 'de' => 'Padel'],
            ['code' => 'hockey', 'pin_color' => '#3f6fb0', 'en' => 'Field hockey', 'nl' => 'Hockey', 'fr' => 'Hockey', 'de' => 'Hockey'],
            ['code' => 'basketball', 'pin_color' => '#d97a34', 'en' => 'Basketball', 'nl' => 'Basketbal', 'fr' => 'Basketball', 'de' => 'Basketball'],
            ['code' => 'volleyball', 'pin_color' => '#d4a943', 'en' => 'Volleyball', 'nl' => 'Volleybal', 'fr' => 'Volleyball', 'de' => 'Volleyball'],
            ['code' => 'petanque', 'pin_color' => '#8a7458', 'en' => 'Pétanque', 'nl' => 'Petanque', 'fr' => 'Pétanque', 'de' => 'Pétanque'],
            ['code' => 'multi_sport', 'pin_color' => '#6c5ba6', 'en' => 'Multi-sport court', 'nl' => 'Multifunctioneel terrein', 'fr' => 'Terrain multisport', 'de' => 'Mehrzweckplatz'],
            // CLA-269 — catalog expanded from 9 to 19 codes, covering realistic
            // outdoor sports facilities across Belgium/Netherlands/Germany
            // (Claesen's service region), approved 2026-07-22.
            ['code' => 'korfball', 'pin_color' => '#c9971f', 'en' => 'Korfball', 'nl' => 'Korfbal', 'fr' => 'Korfball', 'de' => 'Korbball'],
            ['code' => 'rugby', 'pin_color' => '#7a5230', 'en' => 'Rugby', 'nl' => 'Rugby', 'fr' => 'Rugby', 'de' => 'Rugby'],
            ['code' => 'american_football', 'pin_color' => '#5c3a21', 'en' => 'American football', 'nl' => 'American football', 'fr' => 'Football américain', 'de' => 'American Football'],
            ['code' => 'baseball', 'pin_color' => '#8d6e4b', 'en' => 'Baseball', 'nl' => 'Honkbal', 'fr' => 'Baseball', 'de' => 'Baseball'],
            ['code' => 'beach_volleyball', 'pin_color' => '#e0b96d', 'en' => 'Beach volleyball', 'nl' => 'Beachvolleybal', 'fr' => 'Beach-volley', 'de' => 'Beachvolleyball'],
            ['code' => 'golf', 'pin_color' => '#1e5631', 'en' => 'Golf (driving range)', 'nl' => 'Golf (driving range)', 'fr' => 'Golf (practice)', 'de' => 'Golf (Übungsanlage)'],
            ['code' => 'cycling_track', 'pin_color' => '#b5502f', 'en' => 'Cycling track (velodrome)', 'nl' => 'Wielerbaan', 'fr' => 'Vélodrome', 'de' => 'Radrennbahn'],
            ['code' => 'skatepark', 'pin_color' => '#7f8c8d', 'en' => 'Skatepark', 'nl' => 'Skatepark', 'fr' => 'Skatepark', 'de' => 'Skatepark'],
            ['code' => 'equestrian', 'pin_color' => '#c2a878', 'en' => 'Equestrian arena', 'nl' => 'Buitenrijbaan', 'fr' => 'Manège extérieur', 'de' => 'Reitplatz'],
            ['code' => 'minigolf', 'pin_color' => '#16a085', 'en' => 'Minigolf', 'nl' => 'Minigolf', 'fr' => 'Minigolf', 'de' => 'Minigolf'],
        ];
    }

    /**
     * @return array<string, array{0: float, 1: float}>
     */
    public static function terrainDefaultDimensions(): array
    {
        return self::TERRAIN_DEFAULT_DIMENSIONS;
    }

    /**
     * Names of the frame types seeded before CLA-278, superseded by the headframe catalog.
     *
     * @return list<string>
     */
    public static function supersededLuminaireFrameTypeNames(): array
    {
        return ['Traverse 1', 'Traverse 2', 'Traverse 3', 'Traverse 4', 'Traverse 5', 'Balcony'];
    }

    /**
     * Headframe catalog: the name of each type is the name of its reference image (CLA-278).
     *
     * @return list<array{name: string, image: string}>
     */
    public static function luminaireFrameTypes(): array
    {
        return [
            ['name' => 'Curved stadium headframe', 'image' => '/assets/frame-types/curved-stadium-headframe.png'],
            ['name' => 'Fixed cross-arm headframe', 'image' => '/assets/frame-types/fixed-cross-arm-headframe.png'],
            ['name' => 'Fixed platform stadium headframe', 'image' => '/assets/frame-types/fixed-platform-stadium-headframe.png'],
            ['name' => 'Lowering headframe', 'image' => '/assets/frame-types/lowering-headframe.png'],
            ['name' => 'Oval stadium headframe', 'image' => '/assets/frame-types/oval-stadium-headframe.png'],
            ['name' => 'Tubular cage headframe', 'image' => '/assets/frame-types/tubular-cage-headframe.png'],
            // CLA-892: luminaires hung from the edge of a roof (stadiums).
            ['name' => 'Roof edge truss', 'image' => '/assets/frame-types/roof-edge-truss.png'],
        ];
    }

    /**
     * Brand subgroups, identified by group + brand.
     *
     * @return list<array{group_name: string, brand: string}>
     */
    public static function luminaireSubgroups(): array
    {
        return [
            ['group_name' => 'LED', 'brand' => 'Philips / Signify'],
            ['group_name' => 'LED', 'brand' => 'Schréder'],
            ['group_name' => 'LED', 'brand' => 'Thorn'],
            ['group_name' => 'LED', 'brand' => 'Musco'],
            ['group_name' => 'HID — legacy only', 'brand' => 'Philips'],
        ];
    }

    /**
     * Luminaire types. `group_name` + `brand` identify the subgroup the type belongs to.
     *
     * @return list<array{group_name: string, brand: string, product_family: string, model_reference: string, typical_application: string, image: string, image_source_url: string}>
     */
    public static function luminaireTypes(): array
    {
        return [
            [
                'group_name' => 'LED',
                'brand' => 'Philips / Signify',
                'product_family' => 'OptiVision LED gen3.5',
                'model_reference' => 'BVP518',
                'typical_application' => 'Recreational football, tennis, padel, hockey and medium-size outdoor areas',
                'image' => '/assets/luminaire-types/bvp518-optivision-led-gen3-5.png',
                'image_source_url' => 'https://www.signify.com/en-gb/prof/outdoor-luminaires/sports-and-area-floodlighting/signify-optivision-led-gen35/LP_CF_BVP518_EU/family',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Philips / Signify',
                'product_family' => 'OptiVision LED gen3.5',
                'model_reference' => 'BVP528',
                'typical_application' => 'Large sports fields, high-mast installations and high-output retrofits',
                'image' => '/assets/luminaire-types/bvp528-optivision-led-gen3-5.png',
                'image_source_url' => 'https://www.signify.com/en-gb/prof/outdoor-luminaires/sports-and-area-floodlighting/signify-optivision-led-gen35/LP_CF_BVP528_EU/family',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Philips / Signify',
                'product_family' => 'ArenaVision LED gen3.5',
                'model_reference' => 'BVP418',
                'typical_application' => 'Indoor arenas and outdoor competition venues',
                'image' => '/assets/luminaire-types/bvp418-arenavision-led-gen3-5.png',
                'image_source_url' => 'https://www.lighting.philips.com/prof/outdoor-luminaires/sports-and-area-floodlighting/arenavision-led-gen3-5/LP_CF_BVP418_EU/family',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Philips / Signify',
                'product_family' => 'ArenaVision LED gen3.5 C',
                'model_reference' => 'BVP428',
                'typical_application' => 'Stadiums, broadcast-ready venues and dynamic-lighting projects',
                'image' => '/assets/luminaire-types/bvp428-arenavision-led-gen3-5-c.png',
                'image_source_url' => 'https://www.lighting.philips.com/content/signify-multibrand/aa/en/family/product-family-page.LP_CF_BVP428_EU.html',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Schréder',
                'product_family' => 'OMNISTAR',
                'model_reference' => 'OMNISTAR LED',
                'typical_application' => 'Sports grounds, stadiums, industrial yards and large outdoor areas',
                'image' => '/assets/luminaire-types/omnistar-led.png',
                'image_source_url' => 'https://www.schreder.com/en/products/omnistar-industrial-tunnel-sport-large-area-lighting',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Thorn',
                'product_family' => 'Altis Sport',
                'model_reference' => 'Altis Sport LED',
                'typical_application' => 'Sports facilities requiring glare control, optics flexibility and broadcast performance',
                'image' => '/assets/luminaire-types/altis-sport-led.jpg',
                'image_source_url' => 'https://professional-electrician.com/products/thorn-lighting-introduce-altis-powerful-led-floodlight/',
            ],
            [
                'group_name' => 'LED',
                'brand' => 'Musco',
                'product_family' => 'Total Light Control',
                'model_reference' => 'TLC for LED®',
                'typical_application' => 'Turnkey sports-lighting projects with strict spill-light and glare requirements',
                'image' => '/assets/luminaire-types/tlc-for-led.jpg',
                'image_source_url' => 'https://www.musco.com/we/tlcled/',
            ],
            [
                'group_name' => 'HID — legacy only',
                'brand' => 'Philips',
                'product_family' => 'OptiVision HID',
                'model_reference' => 'MVP507 OptiVision HID',
                'typical_application' => 'Maintenance and replacement of existing installations',
                'image' => '/assets/luminaire-types/mvp507-optivision-hid.png',
                'image_source_url' => 'https://www.assets.lighting.philips.com/is/content/PhilipsLighting/comf2215-pss-en_bg',
            ],
            [
                'group_name' => 'HID — legacy only',
                'brand' => 'Philips',
                'product_family' => 'PowerVision HID',
                'model_reference' => 'MVF024 PowerVision HID',
                'typical_application' => 'Maintenance and replacement of existing installations',
                'image' => '/assets/luminaire-types/mvf024-powervision-hid.png',
                'image_source_url' => 'https://www.assets.lighting.philips.com/is/content/PhilipsLighting/comf2201-pss-en_sg',
            ],
            [
                'group_name' => 'HID — legacy only',
                'brand' => 'Philips',
                'product_family' => 'ArenaVision HID',
                'model_reference' => 'MVF403',
                'typical_application' => 'Maintenance of legacy stadium installations',
                'image' => '/assets/luminaire-types/mvf403-arenavision-hid.png',
                'image_source_url' => 'https://www.akselku.com/product-page/arenavision-mvf403-c',
            ],
        ];
    }

    /**
     * @return array{group_name: string, brand: string}
     */
    public static function placeholderLuminaireSubgroup(): array
    {
        return ['group_name' => self::PLACEHOLDER_GROUP_NAME, 'brand' => self::PLACEHOLDER_BRAND];
    }

    /**
     * @return array{name: string, product_family: null, model_reference: null, typical_application: null, image: null, image_source_url: null}
     */
    public static function placeholderLuminaireType(): array
    {
        return [
            'name' => self::PLACEHOLDER_TYPE_NAME,
            'product_family' => null,
            'model_reference' => null,
            'typical_application' => null,
            'image' => null,
            'image_source_url' => null,
        ];
    }

    /**
     * Maintenance types keyed by their stable `code`. `replacement` and `removal` carry the
     * names their own migrations wrote (2026_07_21_000003, 2026_08_02_000033); those rows exist
     * in every environment, so the seeders only ever create the codes that are missing.
     *
     * @return array<string, array{nl: string, en: string, fr: string, de: string}>
     */
    public static function maintenanceTypes(): array
    {
        return [
            'preventive' => ['nl' => 'Preventief', 'en' => 'Preventive', 'fr' => 'Préventif', 'de' => 'Präventiv'],
            'corrective' => ['nl' => 'Correctief', 'en' => 'Corrective', 'fr' => 'Correctif', 'de' => 'Korrektiv'],
            'emergency' => ['nl' => 'Noodgeval', 'en' => 'Emergency', 'fr' => 'Urgence', 'de' => 'Notfall'],
            'replacement' => ['nl' => 'Vervanging', 'en' => 'Replacement', 'fr' => 'Remplacement', 'de' => 'Austausch'],
            'removal' => ['nl' => 'Verwijdering', 'en' => 'Removal', 'fr' => 'Retrait', 'de' => 'Entfernung'],
        ];
    }
}
