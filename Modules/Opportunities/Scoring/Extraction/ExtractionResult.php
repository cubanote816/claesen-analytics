<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Modules\Opportunities\Enums\ExtractionStatus;

/**
 * Explicit outcome of one raw HTTP call to a structured-output model.
 * Empty/unparsable text is a Failed result, never treated as an empty
 * success — see GeminiStructuredClient.
 */
final class ExtractionResult
{
    public function __construct(
        public readonly ExtractionStatus $status,
        public readonly ?array $rawClaims = null,
        public readonly ?string $modelIdentifier = null,
        public readonly ?string $responseSha256 = null,
        public readonly ?string $errorSummary = null,
    ) {}

    public static function succeeded(array $rawClaims, string $modelIdentifier, string $responseSha256): self
    {
        return new self(ExtractionStatus::Succeeded, $rawClaims, $modelIdentifier, $responseSha256);
    }

    public static function failed(string $errorSummary): self
    {
        return new self(ExtractionStatus::Failed, errorSummary: $errorSummary);
    }

    public static function unavailable(string $errorSummary): self
    {
        return new self(ExtractionStatus::Unavailable, errorSummary: $errorSummary);
    }
}
