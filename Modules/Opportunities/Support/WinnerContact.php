<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * CLA-614 (OPP-024) — who won, and how to reach them.
 *
 * Every field is nullable except the company name, because TED publishes what
 * TED publishes: measured on 25 real awards, 100 % carry the winner's name and
 * city, but only **44 %** carry an email. A missing detail is missing, never
 * invented.
 *
 * This object is read-only data. Persisting it — and therefore the moment the
 * legitimate-interest test of CLA-442 stops being preventive — is a separate,
 * deliberate step.
 */
final readonly class WinnerContact
{
    public function __construct(
        public string $companyName,
        public ?string $companyIdentifier = null,
        public ?string $contactName = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $street = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $countryCode = null,
    ) {}

    /**
     * Whether there is a real channel, as opposed to just an address.
     */
    public function hasDirectChannel(): bool
    {
        return $this->email !== null || $this->phone !== null;
    }
}
