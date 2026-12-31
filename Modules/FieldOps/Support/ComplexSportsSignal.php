<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/** CLA-911 — the verdict of the classifier for one complex. */
final class ComplexSportsSignal
{
    public function __construct(
        public readonly int $complexId,
        public readonly ?string $complexName,
        public readonly ?int $clientId,
        public readonly ?string $clientName,
        public readonly SportsSignalGroup $group,
        /** Machine-readable reason code, e.g. `client_in_club_group`. */
        public readonly string $reason,
        /** How the complex was linked to ERP projects: address_seq | address_text | single_complex | none. */
        public readonly string $link,
    ) {}
}
