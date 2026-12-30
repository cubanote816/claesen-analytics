<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/** CLA-911 — how an ERP project was linked to a complex, strongest first. */
final class ComplexSportsSignalLinks
{
    /** `project_address_seq_nr` = the complex's `delivery_seq_nr`, same client. */
    public const ADDRESS_SEQ = 'address_seq';

    /** The project's free-text site address contains the complex's street. */
    public const ADDRESS_TEXT = 'address_text';

    /** The client has exactly one complex. */
    public const SINGLE_COMPLEX = 'single_complex';

    public const NONE = 'none';

    /** @var list<string> */
    public const ALL = [self::ADDRESS_SEQ, self::ADDRESS_TEXT, self::SINGLE_COMPLEX, self::NONE];

    private function __construct() {}
}
