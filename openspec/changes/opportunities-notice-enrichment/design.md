# CLA-540 — Design: Notice Enrichment (country, CPV, deadline)

## Context

CLA-417 (Scoring v1) needs country, CPV and deadline on notices to evaluate
its hard filter and axes. CLA-410 does not persist them. Both connectors
receive the data already; this change only adds columns and mapper logic,
mirroring the additive-migration pattern used throughout the module.

## Schema

`2026_09_16_100000_add_enrichment_to_opportunities_notices.php` (additive,
reversible):

```php
Schema::table('opportunities_notices', function (Blueprint $table) {
    $table->char('country_code', 3)->nullable()->after('source_status');
    $table->json('cpv_codes')->nullable()->after('country_code');
    $table->dateTime('submission_deadline_at')->nullable()->after('cpv_codes');
});

DB::statement(
    'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_country_code_shape '.
    "CHECK (country_code IS NULL OR REGEXP_LIKE(country_code, '^[A-Z]{2,3}$', 'c'))"
);
```

`country_code` is `CHAR(3)` with a `{2,3}` shape CHECK — not `CHAR(2)` — because
TED returns ISO 3166-1 **alpha-3** (`FRA`, `DEU`, `HRV`) and TenderNed returns
**alpha-2** (`NL`), verified live from both sources. Storing the format each
source actually gives is more honest than fabricating a conversion; a future
ticket normalizes once it is know to matter for a real excluded-country rule.
`cpv_codes` has no format CHECK beyond `JSON_VALID` — MySQL 8.4 cannot easily
CHECK "every array element matches a CPV pattern" without a stored generated
column per element, which is disproportionate for a plain lookup array in v1.

`down()` drops the three columns and the CHECK.

## Mapper changes

### `TedNoticeMapper`

```php
private function countryCode(array $notice): ?string
{
    $country = $notice['buyer-country'][0] ?? null;

    return $country !== null ? strtoupper($country) : null;
}

private function cpvCodes(array $notice): ?array
{
    $codes = $notice['classification-cpv'] ?? [];

    return $codes === [] ? null : array_values(array_unique($codes));
}

private function submissionDeadline(array $notice): ?CarbonImmutable
{
    $dates = $notice['deadline-receipt-tender-date-lot'] ?? [];
    $times = $notice['deadline-receipt-tender-time-lot'] ?? [];

    $pairs = [];
    foreach ($dates as $i => $date) {
        $time = $times[$i] ?? '00:00:00'.$this->offsetOf($date);
        $pairs[] = CarbonImmutable::parse("{$date}T{$time}");
    }

    return $pairs === [] ? null : min($pairs);
}
```

`offsetOf($date)` extracts the trailing `+HH:MM` from the date string so a
missing time still parses with the correct offset instead of silently
defaulting to UTC. Earliest deadline across lots is used — the most urgent,
consistent with treating the notice as a single unit (no lot modelling, per
CLA-412's existing non-goal).

`FetchTedNoticesJob::FIELDS` gains
`'deadline-receipt-tender-date-lot', 'deadline-receipt-tender-time-lot'`.

### `TenderNedRecordMapper`

```php
private function countryCode(array $record): ?string
{
    $party = collect($record['parties'] ?? [])
        ->first(static fn (array $p): bool => in_array('buyer', $p['roles'] ?? [], true));

    $country = $party['address']['countryName'] ?? null;

    return is_string($country) && strlen($country) === 2 ? strtoupper($country) : null;
}

private function cpvCodes(array $record): ?array
{
    $id = $record['tender']['classification']['id'] ?? null;

    return $id !== null ? [TedCpvScope::normalize($id)] : null;
}

private function submissionDeadline(array $record): ?CarbonImmutable
{
    $end = $record['tender']['tenderPeriod']['endDate'] ?? null;

    return $end !== null ? CarbonImmutable::parse($end) : null;
}
```

`TedCpvScope::normalize()` is extracted from the existing inline
`preg_replace('/-\d+$/', ...)` inside `matches()` (CLA-413) so both the
matcher and this mapper share one implementation — no behavior change to
`matches()`.

## Testing

Strict TDD, isolated MySQL 8.4, serial.

- `NoticeEnrichmentMigrationTest` (or extend `MigrationOwnershipTest`):
  reversibility, column shapes, CHECK rejects a 4-letter country code.
- `TedNoticeMapperTest`: extend with cases — full deadline pair maps to the
  earliest lot; a date without a matching time defaults to that date's own
  offset at 00:00; duplicated CPV across lots dedupes; absent fields stay
  null; `country_code` stores the alpha-3 value as-is (documented, not
  converted).
- `TenderNedRecordMapperTest`: extend with cases — `tenderPeriod.endDate`
  maps as-is; CPV with check-digit suffix normalizes; a non-2-letter
  `countryName` (defensive; not expected from real data) stays null rather
  than truncating.
- Re-run `FetchTedNoticesJobTest`, `FetchTenderNedNoticesJobTest`, and the
  full Opportunities suite for regression.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| `CHAR(3)`, store source format as-is | Normalize TED alpha-3 → alpha-2 now | Verified TED is alpha-3, TenderNed alpha-2; inventing a conversion table without a concrete excluded-country rule to validate it against would be guessing, not verifying. |
| Earliest lot deadline as the notice deadline | Store per-lot deadlines | No lot modelling exists yet (CLA-412/413 non-goal); a single conservative value is enough for a temporal-viability axis. |
| `cpv_codes` plain JSON array, no per-element CHECK | Generated column per element | Disproportionate for v1; `TedCpvScope`/scoring code validates membership at read time. |
| Extract `TedCpvScope::normalize()` | Duplicate the regex in the new mapper method | One implementation shared by matcher and mapper; zero behavior change to the already-tested `matches()`. |

## Rollout and rollback

Additive only. Rollback = migration `down()` + revert the two mapper diffs
and fixture additions. No data migration, no backfill (no real ingestion has
run yet).

## Acceptance traceability

| Spec requirement | Mechanism |
|---|---|
| E1 columns additive and nullable | migration + CHECK |
| E2 TED populates all three from verified fields | `TedNoticeMapper` extension + fixture |
| E3 TenderNed populates all three from verified fields | `TenderNedRecordMapper` extension + fixture |
| E4 absent source data stays null | mapper null-handling + fixture cases |
| E5 CPV deduplicated, deadline earliest-of-lots | `cpvCodes()`/`submissionDeadline()` tests |
| E6 reversible | extended `MigrationOwnershipTest` |
