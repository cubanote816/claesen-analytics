<?php

declare(strict_types=1);

namespace Modules\Prospects\Support;

use Carbon\CarbonInterface;

/**
 * CLA-612 (OPP-022) — the facts of one awarded contract, as the lead registry
 * needs them.
 *
 * An explicit object on purpose. The obvious alternative was for the registry
 * to query `opportunities_notices` and decide for itself which notices are
 * works awards, but that turned out to be undecidable from the stored data:
 * measured on the 299 award notices in dev, a literal `TedWorksScope` match
 * finds only **33** (TED matches whole CPV subtrees, so the stored codes are
 * the children), and a prefix rule finds 110 of which **30 also belong to the
 * lighting scope**. The real discriminator is which connector fetched the
 * notice, and nothing records it.
 *
 * So selection stays outside: whoever knows which awards are works awards
 * builds these facts and hands them over. That keeps the hard part — identity,
 * dedup and grouping — testable without pretending the selection is solved.
 */
final readonly class WorksAwardFacts
{
    /**
     * @param  list<string>|null  $cpvCodes
     */
    public function __construct(
        public string $publicationNumber,
        public string $winnerName,
        public ?string $winnerIdentifier = null,
        public ?string $countryCode = null,
        public ?string $title = null,
        public ?string $buyerName = null,
        public ?string $valueAmount = null,
        public ?string $valueCurrency = null,
        public ?CarbonInterface $publishedAt = null,
        public ?array $cpvCodes = null,
        public ?CarbonInterface $observedAt = null,
    ) {}
}
