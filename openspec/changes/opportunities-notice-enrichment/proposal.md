# CLA-540 — Enrich notices with country, CPV and deadline (OPP-006a)

## Proposal

Add three additive, nullable columns to `opportunities_notices` —
`country_code`, `cpv_codes`, `submission_deadline_at` — and populate them in
`TedNoticeMapper` and `TenderNedRecordMapper` from fields both connectors
already receive but currently discard. No new connector, no scoring, no UI.

## Problem

CLA-417 (Scoring v1) needs a country to evaluate the excluded-country hard
filter, CPV codes to evaluate technical fit, and a submission deadline to
evaluate temporal viability. `opportunities_notices` has none of the three
today (verified by reading the CLA-410 migrations: only title, description,
`value_amount`/`value_currency`, status, `published_at`/`revised_at`,
source). Both connectors already receive this data and drop it.

## Research (verified 2026-09-16)

- **TED**: the official field list
  (`docs.ted.europa.eu/ODS/latest/reuse/field-list.html`) documents
  `deadline-receipt-tender-date-lot` (alias `DD`... actually `deadline-date-lot`
  is `DD`; the tender-receipt one has no short alias) and
  `deadline-receipt-tender-time-lot`, both `BT-131(d)-Lot`/`BT-131(t)-Lot`.
  Verified live against `api.ted.europa.eu/v3/notices/search` with real 2025
  notices (publication-numbers `1114-2025`, `8915-2025`, `9254-2025`,
  `15038-2025`, `21285-2025`): both fields return one array entry per lot,
  e.g. `["2025-02-05+01:00"]` / `["10:00:00+01:00"]`. Pre-eForms notices
  (2017/2018) return neither field — expected, not a bug: eForms became
  mandatory in the EU in 2024, older notices simply lack the structured BT
  field. `buyer-country` and `classification-cpv` (already fetched by the
  job) are also arrays; `classification-cpv` repeats per lot with duplicates
  in the real response (e.g. `45316110` appearing 6 times across lots of the
  same notice).
- **TenderNed**: `tender.tenderPeriod.endDate` verified against a freshly
  downloaded real 2024 dataset (`data.open-contracting.org/en/publication/133`,
  9.3 MB compressed) — present on most records inspected, full ISO-8601 with
  timezone offset, e.g. `"2025-02-05T10:00:00.000+01:00"`. No date/time
  pairing needed, unlike TED. `parties[].address.countryName` was already
  verified in CLA-413 (e.g. `"NL"`).

## Scope

### Migration (additive, reversible)

`opportunities_notices` gains:
- `country_code` CHAR(2) nullable, CHECK `^[A-Z]{2}$`.
- `cpv_codes` JSON nullable — array of distinct bare CPV codes (no check-digit
  suffix), CHECK `JSON_VALID(cpv_codes)`.
- `submission_deadline_at` DATETIME nullable.

No default values; a connector that does not supply the data leaves the
column `NULL`.

### `TedNoticeMapper`

- Add `deadline-receipt-tender-date-lot`, `deadline-receipt-tender-time-lot`
  to `FetchTedNoticesJob::FIELDS`.
- `country_code` ← first entry of `buyer-country`, uppercased (already
  ISO alpha-3 per TED's own vocabulary in some cases — verified live output
  above is alpha-3 `FRA`/`HRV`/`DEU`/`BEL`; **note**: this is ISO 3166-1
  alpha-3, not alpha-2 — the column stores it as received and the CHECK is
  relaxed to `^[A-Z]{2,3}$` to avoid fabricating a conversion table; scoring
  consumers compare against `CommercialPreference` values, which must then
  also be declared in alpha-3 for TED-sourced notices — documented as a known
  source-format inconsistency, not silently normalized).
- `cpv_codes` ← distinct values of `classification-cpv` (dedup preserves
  first-seen order).
- `submission_deadline_at` ← earliest pair of
  (`deadline-receipt-tender-date-lot[i]`, `deadline-receipt-tender-time-lot[i]`)
  by index; if the time array is shorter than the date array, the
  corresponding time defaults to `00:00:00` in the date's own offset (date-only
  precision, not a missing value) — documented, not silently mixed with other
  lots' times. Absent arrays ⇒ `null`.

### `TenderNedRecordMapper`

- `country_code` ← buyer-role party's `address.countryName`, uppercased,
  only when present and exactly 2 letters (TenderNed already returns ISO
  alpha-2, e.g. `"NL"` — verified).
- `cpv_codes` ← `[normalize(tender.classification.id)]` (reuses
  `TedCpvScope`'s suffix normalization already built in CLA-413), or `null`
  if classification is absent.
- `submission_deadline_at` ← `tender.tenderPeriod.endDate`, parsed as-is
  (already ISO-8601 with offset); `null` if absent or unparsable.

### Fixtures

Extend the existing TED and TenderNed fixtures with the new fields on at
least one record each (matching the real shapes verified above); add one
record per connector where the fields are absent, to prove `null` is
preserved.

## Non-goals

- No CPV catalogue/lookup table — `cpv_codes` is a plain JSON array in v1.
- No alpha-3 → alpha-2 country normalization table — the inconsistency
  between TED (alpha-3) and TenderNed (alpha-2) is documented, not silently
  papered over. Reconciling it is a CLA-417-or-later decision once it is
  known to matter for actual excluded-country rules.
- No lot-level deadline modelling — a single earliest-deadline value per
  notice, consistent with the module's existing decision (CLA-412/413) to
  defer full lot population.
- No reprocessing of historical data — no ingestion is scheduled yet.
- No scoring, no UI, no scheduler changes.

## Acceptance outcomes

- A TED fixture notice with real `buyer-country`/`classification-cpv`/deadline
  fields maps to non-null `country_code`/`cpv_codes`/`submission_deadline_at`
  with the exact verified values.
- A TenderNed fixture notice maps `country_code = 'NL'`,
  `cpv_codes = ['45316110']` (suffix stripped),
  `submission_deadline_at` from `tenderPeriod.endDate`.
- A notice from either connector missing these fields keeps all three columns
  `null` — never a fabricated default.
- Migration `up`/`down` reversible; `MigrationOwnershipTest` extended.
- Full Opportunities suite green, no regression (baseline 192/192 before this
  change).

## Dependencies

CLA-412, CLA-413 (Done) as the mappers being extended. Blocks CLA-417.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| TED country is alpha-3, TenderNed is alpha-2 | Documented explicitly in this proposal and in code comments; no invented conversion. |
| TED CPV duplicated across lots | Deduplicated on write, order-preserving. |
| TED deadline arrays misaligned (missing time for a date) | Paired by index; missing time defaults to `00:00:00` in that date's own offset, documented as date-only precision. |
| Pre-eForms TED notices lack the deadline field entirely | Expected and accepted — `null`, not an error. |

## Rollback

One additive migration; `down()` drops the three columns. Revert the two
mapper diffs and fixture additions.

## Delivery and review gate

Estimated 150–250 added/changed lines (1 migration, 2 mapper diffs, fixture
edits, tests). Within the 400-line budget — single work unit, one commit,
one GO.

## References

- `docs.ted.europa.eu/ODS/latest/reuse/field-list.html` (verified 2026-09-16).
- Live TED Search API responses, publication-numbers `1114-2025`,
  `8915-2025`, `9254-2025`, `15038-2025`, `21285-2025`.
- Real TenderNed OCDS 2024 dataset
  (`data.open-contracting.org/en/publication/133`), verified 2026-09-16.
- `openspec/changes/opportunities-scoring-v1/` (the consumer of these
  columns).
