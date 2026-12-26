<?php

declare(strict_types=1);

namespace Modules\Website\Content;

use Illuminate\Validation\Rule;
use Modules\Website\Models\ContentEntry;

/**
 * One editable value of a page section. `labelKey` is a translation key (never an
 * evaluated string): resolve it with `__()` inside a closure at render time.
 * Only the `translatable` fields are sent to the AI translator (ContentEntry).
 *
 * `placeholders` are the `{name}` tokens the website fills in at run time (CLA-798 T8): every
 * locale of the value must contain exactly this set, in any order. `label`, when set, is shown
 * instead of the translated `labelKey` (the site chrome has one field per website key, labelled
 * by the key itself).
 */
final readonly class Field
{
    /**
     * @param  array<int, string>  $options  allowed values of an Enum field
     */
    public function __construct(
        public string $key,
        public FieldKind $kind,
        public int $maxLength,
        public bool $translatable,
        public bool $required,
        public string $labelKey,
        public array $options = [],
        public array $placeholders = [],
        public ?string $label = null,
    ) {}

    /** A chrome string: key = the website's ui.ts key, label = the key made readable. */
    public static function chrome(string $key, int $max, bool $paragraph = false, array $placeholders = []): self
    {
        return new self(
            $key, $paragraph ? FieldKind::Paragraph : FieldKind::Text, $max, true, true, '', [], $placeholders,
            ucfirst(str_replace('_', ' ', $key)),
        );
    }

    public function label(): string
    {
        return $this->label ?? __($this->labelKey);
    }

    /** @return list<string> the sorted, unique `{name}` tokens of a text */
    public static function tokens(string $text): array
    {
        preg_match_all('/\{(\w+)\}/', $text, $matches);
        $tokens = array_values(array_unique($matches[1]));
        sort($tokens);

        return $tokens;
    }

    public static function text(string $key, int $max = 160, bool $translatable = true, bool $required = true): self
    {
        return new self($key, FieldKind::Text, $max, $translatable, $required, "website.content.fields.{$key}");
    }

    public static function paragraph(string $key, int $max = 600, bool $required = true): self
    {
        return new self($key, FieldKind::Paragraph, $max, true, $required, "website.content.fields.{$key}");
    }

    public static function url(string $key, bool $required = true): self
    {
        return new self($key, FieldKind::Url, 500, false, $required, "website.content.fields.{$key}");
    }

    public static function number(string $key, bool $required = true): self
    {
        return new self($key, FieldKind::Number, 20, false, $required, "website.content.fields.{$key}");
    }

    /**
     * @param  array<int, string>  $options
     */
    public static function enum(string $key, array $options, bool $required = true): self
    {
        return new self($key, FieldKind::Enum, 40, false, $required, "website.content.fields.{$key}", $options);
    }

    /**
     * Laravel rules for a `value` payload. A translatable field takes
     * `{nl,fr,en,de}` (nl is the source); any other kind takes `{nl}` only.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(string $attribute = 'value'): array
    {
        $rules = [$attribute => [$this->required ? 'required' : 'nullable', 'array']];

        foreach ($this->translatable ? ContentEntry::LOCALES : [ContentEntry::SOURCE_LOCALE] as $locale) {
            $mandatory = $this->required && $locale === ContentEntry::SOURCE_LOCALE;
            $rules["{$attribute}.{$locale}"] = [$mandatory ? 'required' : 'nullable', ...$this->valueRules(), ...$this->placeholderRules()];
        }

        return $rules;
    }

    /**
     * L20: only a field with recorded placeholders is protected; ordinary copy accepts braces freely.
     *
     * @return array<int, KeepsPlaceholders>
     */
    private function placeholderRules(): array
    {
        return $this->placeholders !== [] && in_array($this->kind, [FieldKind::Text, FieldKind::Paragraph], true)
            ? [new KeepsPlaceholders($this->placeholders)]
            : [];
    }

    /**
     * @return array<int, mixed>
     */
    private function valueRules(): array
    {
        return match ($this->kind) {
            FieldKind::Url => ['string', 'url:http,https', "max:{$this->maxLength}"],
            FieldKind::Number => ['numeric'],
            FieldKind::Enum => ['string', Rule::in($this->options)],
            default => ['string', "max:{$this->maxLength}", 'not_regex:/[<>]/'],
        };
    }
}
