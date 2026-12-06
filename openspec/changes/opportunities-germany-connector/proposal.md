# CLA-426 — Germany Connector (OPP-102)

## Proposal

Add a fourth Opportunities connector for Germany, `GermanyClient` +
`GermanyRecordMapper` + `FetchGermanyNoticesJob`, reusing the exact
architecture of `TenderNedClient`/`TenderNedRecordMapper`/
`FetchTenderNedNoticesJob` (CLA-413) — same OCP Data Registry mechanism,
same year-based `.jsonl.gz` bulk download, same client-side CPV filter —
but as a **separate class set**, matching the existing precedent that
`TedClient`/`TenderNedClient` are independent classes despite a similar
shape, not a shared/parameterized base.

## Problem

CLA-420 (Done) confirmed viable, free, no-registration access. This
ticket builds the actual connector, gated on CLA-420's own explicit
condition ("solo si OPP-101 confirma que el acceso es viable").

## Research (verified live against real data, 2026-09-19)

- Germany's BeschA Procurement Office publishes at
  `data.open-contracting.org/en/publication/136` — the **same OCP Data
  Registry** `TenderNedClient` already downloads from (publication 133),
  same URL shape: `/en/publication/{id}/download?name={year}.jsonl.gz`,
  redirecting to a Fastly CDN. Verified: 2020/2021 files are tiny (3/9
  records — genuine early-rollout sparsity, not a bug); 2024 is a full,
  mature 220,220-record, 122.8MB file, downloaded and inspected in full
  from inside this project's own Docker container (which has real
  outbound internet access, unlike this chat session's own sandboxed
  shell) — **not** assumed identical to TenderNed's shape without
  verification.
- **The real schema differs from TenderNed's in two field paths that
  matter**, found only by downloading and scanning all 220,220 real 2024
  records, not by assuming reuse:
  1. **CPV location**: TenderNed reads `tender.classification.id`
     (singular, tender-level). Germany's real data has **zero** records
     with that field — CPV lives instead at
     `tender.items[].classification.id` (per-item, `scheme: "CPV"`),
     present on 209,260/220,220 records (95%). A German record must
     collect CPV codes from every item, not one tender-level field.
  2. **Buyer identifier location**: TenderNed reads `buyer.id` directly.
     Germany's real data has that top-level field on only 81,178/220,220
     records (37%) but `buyer.identifier.id` on 220,217/220,220 (99.998%)
     — the reliable path is different from TenderNed's.
- **Fields TenderNed's mapper also reads but Germany's real data never
  has, in all 220,220 records inspected**: `tender.noticeType` (0),
  `tender.status` (0), `tender.milestones` (0), `tender.tenderPeriod.endDate`
  (0). Consequence: **no submission deadline is available from this
  source at all** (documented as a real, honest limitation — never
  fabricated), and status resolution has no notice-type signal to key
  off (see design.md for the status rule this forces).
- **CPV check-digit suffix behavior confirmed empirically, not assumed**:
  most German CPV ids (208,572 of ~254,570 item-classifications counted)
  are bare 8-digit codes, but a real minority (45,998) carry the
  `-\d` suffix (e.g. `45210000-2`) — `TedCpvScope::normalize()`
  (already a no-op on a bare code) is reused unchanged and is genuinely
  necessary here, not redundant.
- `tender.documents[].url` present on 169,722/220,220 (77%) — same
  `documents[0].url ?? ''` fallback pattern as TenderNed handles this
  correctly already (empty string, never null, satisfying
  `opportunities_notices.evidence_locator`'s `NOT NULL`).
- `awards[]` present on 57,949/220,220 (26%), but only 8,166 (3.7%) carry
  a real `suppliers` + `value.amount` — the same sparse-but-real shape
  `TenderNedRecordMapper::resolveValue()` already handles gracefully.
- Buyer country (`buyer.address.countryName`) is ISO 3166-1 **alpha-3**
  (`DEU`, same convention as TED, unlike TenderNed's alpha-2) — stored as
  received, never normalized, same principle CLA-540 already established
  for the TED/TenderNed inconsistency.

## Objectives

- Ingest German notices in Claesen's CPV scope from the OCP Data
  Registry's yearly bulk export into `Opportunity`/`OpportunityNotice`/
  `Buyer`, reusing `TedCpvScope::matches()` unchanged.
- Correctly resolve CPV from the real per-item path, buyer identity from
  the real `identifier.id` path, and value from the real sparse-award
  path — per the verified findings above, not by copying
  `TenderNedRecordMapper`'s field paths blind.
- Never fabricate a submission deadline or a notice-type-driven status
  this source does not provide.

## Scope

### `GermanyClient` (`Modules/Opportunities/Services/GermanyClient.php`)

- One method, `fetchYear(int $year): array` (decoded JSONL records),
  same shape as `TenderNedClient::fetchYear()`: `GET
  data.open-contracting.org/en/publication/136/download?name={year}.jsonl.gz`,
  `gzdecode()`, line-by-line JSON decode. Same bounded backoff as
  `TedClient`/`TenderNedClient`.

### `GermanyRecordMapper` (`Modules/Opportunities/Services/GermanyRecordMapper.php`)

- `map(array $record): OpportunityNotice`, same idempotent
  `firstOrCreate` pattern as `TenderNedRecordMapper::map()`, but:
  - `cpvCodes()`: collects `tender.items[].classification.id`
    (deduplicated, `TedCpvScope::normalize()`d), not the tender-level
    singular field.
  - `resolveBuyer()`: keys on `buyer.identifier.id`, not `buyer.id`.
  - `submissionDeadline()`: **always null** for this source — documented,
    not a bug, not silently omitted from the class (a one-line method
    with a comment explaining why, so a future reader doesn't assume an
    oversight).
  - `resolveStatus()`: closed mapping keyed on "does this record have at
    least one award with a real supplier" → `Complete`; otherwise
    `Unknown` (never `Active` — nothing in this source distinguishes a
    genuinely still-open notice from one whose award data just wasn't
    populated in this snapshot; asserting `Active` would be a fabricated
    affirmative signal this source does not support).
  - `countryCode()`: reads `buyer.address.countryName` (alpha-3, stored
    as-is), not TenderNed's alpha-2 path.
  - `evidenceLocator()`: `tender.documents[0].url ?? ''`, identical
    fallback to TenderNed.

### `FetchGermanyNoticesJob` (`Modules/Opportunities/Jobs/`)

- Same shape as `FetchTenderNedNoticesJob`: client-side CPV filter (this
  source has no server-side query, same as TenderNed and NRW), per-record
  transaction, a single malformed record does not lose the rest of the
  batch, not scheduled, not dispatched from provider/boot code.

### Fixtures

`Modules/Opportunities/tests/Fixtures/germany/germany-2024-sample.jsonl`
— 6 real, unmodified records selected from the real 220,220-record 2024
download (downloaded and inspected inside this project's own Docker
container, which has real outbound internet access): two genuinely
in-scope-CPV electrical-installation notices (one with a real award, one
without), one out-of-scope-CPV notice, one notice with a CPV
check-digit suffix, one notice with a real multi-lot award with real
supplier/value data, one notice with no `documents` at all.

## Non-goals

- Any change to `TenderNedClient`/`TenderNedRecordMapper`/`TedCpvScope` —
  reused exactly as-is, zero modification.
- A submission-deadline source substitute (e.g. guessing from
  `tender.milestones` or elsewhere) — this source has none; documented as
  a real limitation.
- The BeschA native `oeffentlichevergabe.de/api/notice-exports` endpoint
  (eForms-DE/CSV bulk export, confirmed live by CLA-420 but not this
  ticket's chosen path) — the OCP registry is chosen because its OCDS
  JSONL shape lets this connector reuse `TenderNedRecordMapper`'s proven
  architecture almost directly; the native endpoint remains a documented
  alternative for a future ticket if the OCP registry's data ever proves
  insufficient.
- Making the job automatic (scheduled or boot-dispatched).

## Acceptance outcomes

- `GermanyClient::fetchYear()` returns decoded records from a recorded
  fixture, with the same bounded backoff as `TenderNedClient`.
- `GermanyRecordMapper::map()` against the fixture correctly resolves CPV
  from `tender.items[]`, buyer from `identifier.id`, status from
  award-supplier presence, `submissionDeadline_at` always null, and
  filters out-of-scope-CPV records (verified by the job, which applies
  `TedCpvScope::matches()` before mapping).
- `FetchGermanyNoticesJob` is dispatchable, not scheduled, not
  auto-dispatched, and a malformed record does not lose the batch.
- `ModuleInertnessTest` needs no further narrowing (`Jobs/` already
  allowed).

## Risks and mitigations

- **Reusing `TenderNedRecordMapper`'s field paths without verification
  would have silently ingested zero CPV codes for every German record**
  (mitigated: this proposal is built entirely from the real per-field
  presence counts above, not from assumed parity).
- **Live endpoint/schema drift**: same mitigation as every other
  connector this session — tests run against a recorded fixture only,
  never a live call.

## Rollback

Delete `GermanyClient.php`, `GermanyRecordMapper.php`,
`FetchGermanyNoticesJob.php`, their tests, and the fixture directory. No
schema change.

## Delivery and review gate

Chained Work Units (RED → GREEN → TRIANGULATE → REFACTOR), one commit per
Work Unit, under this session's standing autonomous-implementation
authorization.
