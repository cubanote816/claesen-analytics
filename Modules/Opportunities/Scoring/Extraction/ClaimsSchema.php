<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

/**
 * Version and JSON schema (Vertex AI responseSchema — an OpenAPI 3.0 schema
 * subset, verified against the aiplatform.googleapis.com discovery document)
 * for the evidence-extraction contract. Every claim must carry a verbatim
 * quote; the model is asked for categorical facts only, never a score.
 */
final class ClaimsSchema
{
    public const VERSION = 'v1';

    public const EXTRACTOR = 'gemini';

    /**
     * The 15 VERIFIED capability keys from OpportunityCapabilityRegistrySeeder
     * (CLA-411). Kept as a literal list here rather than importing the
     * seeder, matching how the seeder itself declares its keys — this schema
     * describes what the model may claim, not what the registry currently
     * holds.
     */
    public const CAPABILITY_KEYS = [
        'sports_field_lighting',
        'stadium_complex_lighting',
        'led_modernization_retrofit',
        'outdoor_site_lighting',
        'industrial_logistics_lighting',
        'floodlighting_systems',
        'lighting_masts_structures',
        'electrical_panels_distribution',
        'cabling_connections',
        'lighting_control_systems',
        'lighting_engineering',
        'testing_commissioning',
        'maintenance_renovation',
        'turnkey_delivery',
        'geographic_reach_be_nl_de',
    ];

    public const SITE_TYPES = ['sports_facility', 'public_road', 'building', 'industrial', 'other', 'unknown'];

    public static function systemInstruction(): string
    {
        return <<<'TEXT'
            You extract factual claims from a public procurement notice. Rules:
            - Every claim you make MUST include a verbatim "evidence" quote copied
              exactly from the notice text below. Do not paraphrase the quote.
            - If you are not sure, omit the claim or use "unknown" where offered.
            - Never output a score, a recommendation, a probability, or a number
              representing quality or fit. Only the categorical facts requested.
            TEXT;
    }

    /**
     * @return array<string, mixed> OpenAPI 3.0 schema subset for responseSchema
     */
    public static function responseSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['site_type', 'brands', 'mandatory_requirements', 'services'],
            'properties' => [
                'site_type' => [
                    'type' => 'object',
                    'required' => ['value'],
                    'properties' => [
                        'value' => ['type' => 'string', 'enum' => self::SITE_TYPES],
                        'evidence' => ['type' => 'string', 'nullable' => true],
                    ],
                ],
                'brands' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['brand', 'evidence'],
                        'properties' => [
                            'brand' => ['type' => 'string'],
                            'evidence' => ['type' => 'string'],
                        ],
                    ],
                ],
                'mandatory_requirements' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['requirement', 'evidence'],
                        'properties' => [
                            'requirement' => ['type' => 'string'],
                            'evidence' => ['type' => 'string'],
                        ],
                    ],
                ],
                'services' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['capability_key', 'evidence'],
                        'properties' => [
                            'capability_key' => ['type' => 'string', 'enum' => self::CAPABILITY_KEYS],
                            'evidence' => ['type' => 'string'],
                        ],
                    ],
                ],
                'execution_country' => [
                    'type' => 'object',
                    'properties' => [
                        'value' => ['type' => 'string', 'nullable' => true],
                        'evidence' => ['type' => 'string', 'nullable' => true],
                    ],
                ],
                'submission_deadline' => [
                    'type' => 'object',
                    'properties' => [
                        'value' => ['type' => 'string', 'nullable' => true],
                        'evidence' => ['type' => 'string', 'nullable' => true],
                    ],
                ],
            ],
        ];
    }
}
