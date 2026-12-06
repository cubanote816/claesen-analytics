<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * CPV codes for Claesen's lighting, electrical, mast, and sports-facility
 * scope. The list is Claesen's declared scope, not a description of what the
 * TED query returns.
 *
 * ## TED matches the whole CPV subtree, not the code (verified 2026-09-26)
 *
 * `classification-cpv=X` makes TED return every notice whose CPV descends
 * from X, not just notices carrying X literally. Verified live:
 * `classification-cpv=45311000` returns notices whose only code is 45311200,
 * and `classification-cpv=31000000` returns a notice whose only codes are
 * 31643000 (particle accelerators) and 44163150 (pipes). Measured
 * consequence: of 63 real BE/NL/DE award notices, 45 contained no literal
 * code from this list at all.
 *
 * ## The resulting asymmetry is deliberate, not accidental (CLA-608)
 *
 * `expertQuery()` therefore asks TED a *broad* question, while `matches()`
 * and `TechnicalFitScorer` answer it *strictly* against these literals. That
 * is intentional: a notice admitted by subtree is ingested and then scored
 * as not matching the declared scope, so a human sees it with a low technical
 * fit rather than never seeing it. Do not "fix" one side to match the other
 * without deciding which semantics is meant -- including this one.
 *
 * ## Judging the *type* of an electrical job is not an ingestion filter
 *
 * CPV cannot distinguish an industrial installation from an administrative
 * building: 45311000 covers the Rathaus, the fire station, the school and the
 * sports park alike (verified on real 2026 titles). The distinction lives in
 * the notice object text. By decision, this module does not maintain a
 * keyword list to guess it: the electrical codes stay in scope and the call
 * is made by a human in the review workspace, which already shows
 * `latestNotice.title` and `.description`. Do not add a keyword gate here.
 *
 * ## 31000000 was replaced by 31500000 (CLA-608)
 *
 * This overrides a documented decision, deliberately. The original taxonomy
 * review (`docs/oportunities/estado-del-arte-plan-revisado.md` §1.1 and the
 * ted-connector SDD) marked 31000000 "correcto, mantener -- muy amplio, usar
 * solo con otros filtros". Two things changed that:
 *
 * 1. Those complementary filters were never built (CLA-608).
 * 2. When audited, they would not have fixed it anyway -- a country filter
 *    still admits the German electrical-machinery notices. 31000000 is the
 *    whole of CPV division 31, so it already contained 31500000 alongside
 *    transformers (31214000), batteries (31440000) and electrical machinery.
 *    Live audit: 347 BE/NL/DE awards since 2026-01-01 against 57 for
 *    31500000 -- the same lighting intent with the machinery removed.
 *
 * The living taxonomy document is updated to match; the SDD is left as the
 * historical record of the original decision.
 *
 * 34991000 ("Field operating lights") stays deliberately excluded: it is a
 * distinct, unrelated military/operational-lighting code, not part of the
 * street-lighting mast family.
 */
final class TedCpvScope
{
    public const CODES = [
        '34928500', '34928510', '34928520', '34928530',
        '50232100',
        '45316100', '45316110', '45316000',
        '45310000', '45311000',
        '31527200', '31500000',
        '31214500', '45314120',
        '45212200', '45212210', '45212220', '45212221', '45212230',
    ];

    /**
     * Scoring tiers of the declared scope (CLA-747). They split CODES and
     * never widen or narrow it: ingestion still asks TED for every code, and
     * only TechnicalFitScorer reads the split. CORE is the lighting family
     * itself (masts, lighting equipment, lighting installation and street
     * lighting maintenance); a notice carrying any of these is lighting work.
     */
    public const CORE = [
        '34928500', '34928510', '34928520', '34928530',
        '31527200', '31500000',
        '45316000', '45316100', '45316110',
        '50232100',
    ];

    /**
     * In scope but not lighting by itself: sports-facility construction and
     * general electrical work. A notice carrying only these is often general
     * works that happen to include an electrical package (measured on BOSA:
     * a housing lot with fifteen construction codes and one 45310000).
     */
    public const ADJACENT = [
        '45212200', '45212210', '45212220', '45212221', '45212230',
        '45310000', '45311000',
        '31214500', '45314120',
    ];

    public static function expertQuery(): string
    {
        $clauses = array_map(
            static fn (string $code): string => "classification-cpv={$code}",
            self::CODES
        );

        return '('.implode(' OR ', $clauses).')';
    }

    /**
     * Matches a CPV classification id against the scope, tolerant of a
     * trailing check-digit suffix (e.g. TenderNed's "45316110-9" against
     * TED's bare "45316110").
     */
    public static function matches(string $classificationId): bool
    {
        return in_array(self::normalize($classificationId), self::CODES, true);
    }

    /**
     * Strips a trailing check-digit suffix from a CPV classification id
     * (e.g. TenderNed's "45316110-9" -> "45316110"). TED's own
     * classification-cpv values carry no such suffix, so this is a no-op
     * for them.
     */
    public static function normalize(string $classificationId): string
    {
        return preg_replace('/-\d+$/', '', $classificationId);
    }
}
