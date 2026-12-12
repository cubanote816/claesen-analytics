<?php

declare(strict_types=1);

namespace Modules\Website\Content;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CLA-798 T8/L20: a text of a field with recorded placeholders keeps exactly its `{name}` tokens. */
final readonly class KeepsPlaceholders implements ValidationRule
{
    /** @param  list<string>  $expected */
    public function __construct(private array $expected) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $expected = $this->expected;
        sort($expected);

        if (is_string($value) && Field::tokens($value) !== $expected) {
            $fail($expected === []
                ? __('website.content.editor.placeholders_none')
                : __('website.content.editor.placeholders', ['expected' => '{'.implode('}, {', $expected).'}']));
        }
    }
}
