<?php

declare(strict_types=1);

namespace Modules\Website\Content;

final readonly class Section
{
    /**
     * @param  array<string, Field>  $fields  top-level fields, keyed by field key
     * @param  array<string, Repeater>  $repeaters  keyed by repeater key
     */
    public function __construct(
        public string $key,
        public string $labelKey,
        public array $fields,
        public array $repeaters = [],
    ) {}

    /**
     * @param  array<int, Field>  $fields
     * @param  array<int, Repeater>  $repeaters
     */
    public static function make(string $page, string $key, array $fields, array $repeaters = []): self
    {
        $keyedFields = [];
        foreach ($fields as $field) {
            $keyedFields[$field->key] = $field;
        }
        $keyedRepeaters = [];
        foreach ($repeaters as $repeater) {
            $keyedRepeaters[$repeater->key] = $repeater;
        }

        return new self($key, "website.content.sections.{$page}.{$key}", $keyedFields, $keyedRepeaters);
    }
}
