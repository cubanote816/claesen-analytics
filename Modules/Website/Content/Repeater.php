<?php

declare(strict_types=1);

namespace Modules\Website\Content;

/**
 * A list of items inside a section (FAQ, reasons, steps, timeline). Items are
 * numbered from 1; their fields are addressed as "{repeater}.{field}".
 *
 * A positional list is tied, item by item, to data the website keeps locally (a
 * sector card's slug, image and link; a method step's number, colour and image; a
 * kennis group's id): its items can be edited but not reordered or deleted, which
 * would move a text onto another item (CLA-798).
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
        public bool $positional = false,
    ) {}

    /** The same list, tied to the website's items by position. */
    public function positional(): self
    {
        return new self($this->key, $this->labelKey, $this->min, $this->max, $this->fields, true);
    }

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
