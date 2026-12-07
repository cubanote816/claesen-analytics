<?php

declare(strict_types=1);

namespace Modules\Website\Content;

/**
 * A list of items inside a section (FAQ, reasons, steps, timeline). Items are
 * numbered from 1; their fields are addressed as "{repeater}.{field}".
 */
final readonly class Repeater
{
    /**
     * @param  array<string, Field>  $fields  keyed by field key
     */
    public function __construct(
        public string $key,
        public string $labelKey,
        public int $min,
        public int $max,
        public array $fields,
    ) {}

    /**
     * @param  array<int, Field>  $fields
     */
    public static function make(string $key, int $min, int $max, array $fields): self
    {
        return new self($key, "website.content.repeaters.{$key}", $min, $max, self::keyed($fields));
    }

    /**
     * @param  array<int, Field>  $fields
     * @return array<string, Field>
     */
    private static function keyed(array $fields): array
    {
        $keyed = [];
        foreach ($fields as $field) {
            $keyed[$field->key] = $field;
        }

        return $keyed;
    }
}
