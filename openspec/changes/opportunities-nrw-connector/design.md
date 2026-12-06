# CLA-441 — Design: NRW Open Data Connector

## Context

Same foundation as TED/TenderNed (CLA-412/413): `Opportunity`,
`OpportunityNotice`, `Buyer`, `OpportunitySource`. This connector adds a
third external source, but is architecturally different from the other two
in one key way: TED and TenderNed both accept a server-side query/CPV
filter, so every notice they ever return is already in scope. NRW's
opendata endpoint has no such filter — it returns everything in the portal,
so CPV-scope filtering must happen client-side, in the mapper, per notice.

## Endpoint (verified live, 2026-09-18)

```
GET https://www.evergabe.nrw.de/VMPSatellite/opendata?id=0bb4c8bc-514f-49bf-a490-d93103c377f0
```

No auth, no query params, no content negotiation observed (the ticket's
documented `Accept: application/json`/XML negotiation belongs to the dead
`daten.vergabe.nrw.de/rest/evergabe` endpoint and does not apply here).
Response: `application/zip`, one `<ID>.xml` file per notice plus
`index.xml`. Verified batch size: 1207 files, ~4.2MB, generated fresh per
request (`index.xml`'s `CREATION_DATE` matched the request time).

The dataset UUID is portal-specific and was read from the live
`govdata.de` listing, not guessed — it is the resource id GovData currently
publishes for `evergabe.nrw.de`'s XML opendata resource.

## Two notice format families (both verified against live samples)

### 1. `NOTICE_NAT` (German national notice, both `R1.2019` and `R2.0.9.S03`)

Flat, non-namespaced XML. Fields used (all confirmed present in live
samples, both open and awarded):

| Foundation field | XPath |
|---|---|
| `external_notice_id` / `external_process_id` | ZIP entry filename (also equals `PROCEDURE/PUBLICATION_ID`) |
| `title` | `OBJECT_CONTRACT/TITLE` |
| `cpv_codes` | `OBJECT_CONTRACT/CPV_CODES/CPV_CODE` (list) |
| `country_code` | `CONTRACTING_BODY/ADDRESS_CONTRACTING_BODY/COUNTRY` |
| `submission_deadline_at` | `PROCEDURE/RECEIPT_TENDER` (`DAY`/`MONTH`/`YEAR`/`HOUR`/`MIN`) — absent/all-empty on an already-awarded notice |
| `evidence_locator` | constructed from the ZIP filename, not read from a field — see below |
| buyer `display_name` | `CONTRACTING_BODY/ADDRESS_CONTRACTING_BODY/OFFICIALNAME` |
| status signal | presence of a non-empty `AWARD_CONTRACT/AWARDED_CONTRACT` |

`RECEIPT_TENDER` has no timezone; treated as Europe/Berlin local time (the
portal's own jurisdiction), matching the precision-over-fabrication rule
`TedNoticeMapper` already applies to TED's own date/time pairing (no
invented UTC assumption).

### 2. UBL / eForms-DE 2.1 (`ContractNotice`, `PriorInformationNotice`, `ContractAwardNotice`)

Namespaced XML (`cac:`/`cbc:` = OASIS UBL 2.1 CommonAggregateComponents/
CommonBasicComponents — the same namespace family TED's own eForms notices
use). Fields used:

| Foundation field | XPath (namespace-resolved) |
|---|---|
| `external_notice_id` / `external_process_id` | ZIP entry filename |
| `title` | `cac:ProcurementProject/cbc:Name` |
| `cpv_codes` | every `cbc:ItemClassificationCode[@listName='cpv']` in the document (top-level `ProcurementProject` and any `ProcurementProjectLot`) |
| `country_code` | `cac:ProcurementProject/cac:RealizedLocation/cac:Address/cac:Country/cbc:IdentificationCode` |
| `submission_deadline_at` | `cac:TenderingProcess/cac:TenderSubmissionDeadlinePeriod/cbc:EndDate` + `cbc:EndTime` — absent on `PriorInformationNotice` and `ContractAwardNotice` |
| `evidence_locator` | constructed from the ZIP filename, not read from a field — see below |
| buyer `display_name` | the `efac:Organization` whose `cac:PartyIdentification/cbc:ID` matches `cac:ContractingParty/cac:Party/cac:PartyIdentification/cbc:ID`, then its `cac:PartyName/cbc:Name` |
| status signal | root element name itself: `ContractAwardNotice` = awarded; `ContractNotice`/`PriorInformationNotice` = not (yet) awarded |

`cbc:EndDate`/`cbc:EndTime` carry their own `+HH:MM` offset already
(`2026-10-13+02:00` / `12:00:00+02:00`), so no offset inference is needed
here (unlike TED's date/time pairing, where a bare date sometimes needs a
borrowed offset).

UBL's own `Country/IdentificationCode` is ISO 3166-1 **alpha-3** (`DEU`),
unlike `NOTICE_NAT`'s alpha-2 (`DE`) — stored as received, not normalized,
same convention `TedNoticeMapper` already documents for TED's own alpha-3
`buyer-country` values.

## `external_notice_id` and `evidence_locator`: from the ZIP filename, not a document field (corrected during implementation)

The original plan read `external_notice_id` from each format's own
self-reported id (`NOTICE_NAT`'s `PUBLICATION_ID`, UBL's
`cbc:ID[@schemeName="notice-id"]`) and `evidence_locator` from each
format's own URL field (`URL_PARTICIPATION`/`AccessToolsURI`). Both were
wrong in practice, found by the Work Unit 2 RED/GREEN loop against the real
fixture, not by further research:

- UBL's `cbc:ID[@schemeName="notice-id"]` is an internal document UUID
  (e.g. `01b2dba3-1bf5-4a0c-8393-371c16d4f124`) with **no relationship** to
  the portal's own URL scheme or the ZIP filename — using it as
  `external_notice_id` would silently store a value nothing else in the
  system (including this connector's own evidence URL) could ever look up.
- `NOTICE_NAT`'s `ADDRESS_TENDERS_REQUEST/URL_PARTICIPATION` is genuinely
  empty on an already-awarded notice (verified: the awarded fixture
  `CXPNYEKD2KZ` has an empty `ADDRESS_TENDERS_REQUEST` element) — but
  `opportunities_notices.evidence_locator` is `NOT NULL` with no default,
  so mapping it straight through fails the insert for every awarded
  `NOTICE_NAT` notice in Claesen's own CPV scope, i.e. the exact set of
  notices most useful for future Contract DNA/competitor-intelligence work.

**Fix:** the ZIP entry's own filename (identical to `NOTICE_NAT`'s
`PUBLICATION_ID` in every sample, and to the id embedded in every real
`URL_PARTICIPATION`/`AccessToolsURI` value seen) is the one identifier
proven stable across both formats. `NrwNoticeMapper::mapEntry()` now sets
`external_notice_id` and constructs `evidence_locator` as
`https://www.evergabe.nrw.de/VMPSatellite/notice/{filename}` directly from
it, unconditionally, for every recognized notice — never reading either
value from a format-specific field. This is not a fabricated URL shape: it
is the exact pattern independently verified live in every non-empty
`URL_PARTICIPATION`/`AccessToolsURI` sample collected during research; the
awarded notice's own page at that same URL almost certainly still exists
(the field is empty because it specifically tracks *live participation
requests*, not because the notice itself is gone), which is a reasoned
derivation from verified evidence, not a guess.

## Status resolution (closed mapping, same discipline as `TedNoticeMapper`)

```
NOTICE_NAT with a non-empty AWARDED_CONTRACT     -> Complete
NOTICE_NAT without one                            -> Active
ContractAwardNotice (UBL)                         -> Complete
ContractNotice / PriorInformationNotice (UBL)     -> Active
anything else (unrecognized root)                 -> not mapped at all (logged, skipped)
```

Never `Unknown` by default for a *recognized* root — unlike TED's
form-type mapping, both format families give an unambiguous open/awarded
signal for every root type this connector recognizes, so there is no
"recognized shape but unclear status" case to fall back on. `Unknown`
would only apply to a fifth notice type not yet seen live; since that case
is not mapped at all (skipped, not persisted with a guessed status), the
`OpportunityStatus::Unknown` case is never actually reached by this mapper
— documented here, not asserted as dead code in production.

## CPV scope filtering

Reuses `Modules\Opportunities\Support\TedCpvScope::matches()` unchanged.
NRW's own CPV values always carry the standard trailing check-digit suffix
(`45311200-2`), which `matches()`/`normalize()` already strips — verified
against every live sample pulled during research. A notice matches scope
if **any** of its collected CPV codes matches; no match means the notice is
silently skipped (not logged — this is the expected outcome for the large
majority of any real batch, not an error).

## ZIP handling

`ZipArchive` cannot open from an in-memory string; the raw bytes are
written to a `tmpfile()`-backed temporary file, opened with `ZipArchive`,
iterated by `numFiles`/`statIndex`, read entry-by-entry via
`getFromIndex()`, and the temp resource is closed and unlinked in a
`finally` block regardless of outcome. `index.xml` is skipped by exact
filename match before any XML parsing is attempted.

## Root-element dispatch

`SimpleXMLElement::getName()` on the parsed document identifies the root
without needing namespace registration up front; namespace-aware child
lookups (`children($ns)`/`xpath()` with `registerXPathNamespace`) are used
only inside the UBL branch, using the `cac`/`cbc` URIs read once from the
document's own root attributes rather than hardcoded — mirroring the same
"never assume a value the source didn't actually declare" discipline as
`TedNoticeMapper`'s multilingual unwrapping.

## Idempotency

Identical pattern to `TedNoticeMapper::map()`: `Opportunity::firstOrCreate`
keyed on `(opportunity_source_id, external_process_id)`, touching
`last_observed_at` on a repeat; `OpportunityNotice` keyed on
`(opportunity_source_id, opportunity_id, external_notice_id)` with
`external_revision_id` null, returning the existing row unchanged on a
repeat rather than creating a duplicate. This connector introduces no
revision concept (NRW's opendata batch is a full snapshot, not a delta
feed), so `external_revision_id` stays null for every NRW notice, same as
TED.

## Backoff

`NrwClient` reuses `TedClient`'s exact retry predicate and backoff formula
(`ConnectionException`, or a `429`/`5xx` response; 5 attempts, `200ms * 2^n`).
NRW's portal is a regional government system with no documented rate limit
or WAF notice (unlike TED's own documented AWS WAF), but the same bounded,
non-infinite retry policy is the safe default for any unauthenticated
public endpoint this project depends on.

## Fixtures

`Modules/Opportunities/tests/Fixtures/nrw/open-data-batch.zip` — see
proposal.md §Fixtures for exact contents and provenance. Every byte of
every included XML file is real, unmodified content from the live
2026-09-18 download; only the *set* of files bundled into the smaller test
ZIP, and the `index.xml`'s `COUNT`, were trimmed to keep the fixture small.

## Testing

- `NrwClientTest` — `Http::fake()` against the fixed opendata URL: success
  returns raw bytes; `429` then success retries and succeeds; exhausted
  retries raise.
- `NrwNoticeMapperTest` — feeds the real fixture ZIP directly to
  `mapBatch()`: asserts exactly 3 `Opportunity`/`OpportunityNotice` rows
  (the two `NOTICE_NAT` in-scope-CPV notices plus the UBL
  `PriorInformationNotice`, which the research phase mis-assessed as
  out-of-scope until the RED/GREEN loop caught its own bug — see the
  `external_notice_id`/`evidence_locator` section above), correct
  `normalized_status` for each (Active/Active/Complete), correct
  `evidence_locator`/`cpv_codes`/`submission_deadline_at` for the open
  `NOTICE_NAT` one, and re-running `mapBatch()` against the same ZIP
  creates no duplicates.
  A dedicated small malformed-XML string (not a full second fixture ZIP) is
  used to prove a single bad entry does not raise past the job boundary —
  exercised at the job level, not the mapper level, matching where
  `FetchTedNoticesJob`'s equivalent test lives.
- `FetchNrwNoticesJobTest` — dispatch against the fixture; not on the
  schedule; not dispatched from provider code — same three assertions as
  `FetchTedNoticesJobTest`.

## Tradeoffs

- **Client-side CPV filtering instead of a server-side query.** The
  endpoint offers no query mechanism at all (bulk-only), so this is not a
  choice — documented so a future maintainer does not assume parity with
  TED/TenderNed's server-side filtering.
- **One portal now, not seven.** See proposal.md §Alternatives — value of
  proving the shape once outweighs the cost of guessing at six more
  regional quirks before any of them ships.
- **No incremental watermark.** The full batch is small; re-filtering
  every run is simpler and already idempotent. Revisit only if NRW's batch
  size grows enough to make full re-fetch costly.

## Rollout and rollback

Additive only: two new service classes, one new job, one new fixture
directory, three new test files. No migration, no config change, no
scheduler entry. Rollback is a straight file deletion (see proposal.md).

## Acceptance traceability

| Proposal acceptance outcome | Verified by |
|---|---|
| Client returns real ZIP bytes with bounded backoff | `NrwClientTest` |
| Mapper creates exactly the 2 in-scope rows, correct status each | `NrwNoticeMapperTest` |
| Re-running the mapper is idempotent | `NrwNoticeMapperTest` |
| Job dispatchable, not scheduled, not auto-dispatched | `FetchNrwNoticesJobTest` |
| A malformed entry does not lose the rest of the batch | `FetchNrwNoticesJobTest` |
| `ModuleInertnessTest` needs no further narrowing | existing `Jobs/` exception already covers a new job; verified by running the existing suite unchanged |
