<?php

declare(strict_types=1);

namespace Modules\Website\Content;

/** What an editor types into a content field. Every kind is plain text (module-contracts.md). */
enum FieldKind: string
{
    case Text = 'text';
    case Paragraph = 'paragraph';
    case Url = 'url';
    case Number = 'number';
    case Enum = 'enum';
}
