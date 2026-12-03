<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * The CPV scope of the contracts whose **winner is a potential client**, not
 * a contract Claesen could bid on itself (CLA-610, OPP-021).
 *
 * The business reason, stated by the user on 2026-09-26: Claesen competes for
 * lighting tenders like any electrical contractor, but it can be a step ahead
 * by finding out who has *just won* a building, engineering or design project
 * and offering them the lighting and its associated electrical installation
 * before that package is tendered. **The winner of the school is the person to
 * call; the electrician who later wins the school's own electrical package is
 * the competitor.**
 *
 * This is not the signal CLA-607 measured and discarded. CLA-607 looked for
 * "construction + lighting" inside one notice's CPV list and found those
 * winners were electricians. This scope asks an entirely different question:
 * who won something that is not lighting at all.
 *
 * ## The list is measured, not chosen
 *
 * TED matches the whole CPV subtree of a code, so each code drags its branch
 * in -- and here the branch is desirable: "Construction work for buildings" is
 * meant to cover buildings. What had to be measured is which codes earn a
 * clause at all. Union of the six below, and each one's unique contribution
 * (BE/NL/DE award notices since 2024-01, measured 2026-09-27):
 *
 *   45100000  Site preparation work                      521 unique
 *   45210000  Construction work for buildings            701
 *   45220000  Engineering works and construction works   400
 *   45400000  Building completion work                 1,363
 *   71200000  Architectural and related services         782
 *   71300000  Engineering services                     1,342
 *
 *   union of the six: 6,027 award notices -- roughly 290 per month
 *
 * Two deliberate omissions, both measured rather than assumed:
 *
 * - **`45000000`** ("Construction work", the whole of division 45) was measured
 *   at a unique contribution of 3,226 and rejected anyway: it drags in the
 *   electrical-installation codes that `TedCpvScope` already ingests for a
 *   different purpose, plus civil works that are not buildings. A large unique
 *   contribution is not the same as a useful one.
 * - **`71220000` and `71320000`**, the design *children* of 71200000 and
 *   71300000, were measured at a unique contribution of **zero** against the
 *   full set: they would add a query clause and nothing else.
 *
 * The same lesson as CLA-608 applies to anyone tempted to extend this list:
 * measure the net contribution against the **whole** set, never against a
 * single code.
 */
final class TedWorksScope
{
    public const CODES = [
        '45100000',
        '45210000',
        '45220000',
        '45400000',
        '71200000',
        '71300000',
    ];

    public static function expertQuery(): string
    {
        $clauses = array_map(
            static fn (string $code): string => "classification-cpv={$code}",
            self::CODES
        );

        return '('.implode(' OR ', $clauses).')';
    }

    public static function matches(string $classificationId): bool
    {
        return in_array(TedCpvScope::normalize($classificationId), self::CODES, true);
    }
}
