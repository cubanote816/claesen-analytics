# CLA-441 — NRW Open Data Connector (OPP-011)

## Proposal

Add a fourth Opportunities connector, `evergabe.nrw.de` (Vergabemarktplatz
NRW, Germany's most populous state), ingesting notices in Claesen's CPV
scope directly into the CLA-410 foundation entities — same pattern as
CLA-412 (TED) and CLA-413 (TenderNed): a namespace-scoped HTTP client, a
mapper with zero raw-payload storage, and a non-automatic queued job.

## Problem

The ticket's original technical description (`daten.vergabe.nrw.de/rest/evergabe`,
a REST search API with `q`/`page`/`size`/`filter`/`sort` params, documented
in a PDF dated Sept-2018) is dead: the hostname does not resolve at all
(verified live, `getaddrinfo ENOTFOUND daten.vergabe.nrw.de`). The ticket
itself flagged this exact risk ("Verificar primero... confirmar que la API
sigue vigente") — this proposal is that verification, plus the redesign it
forces.

## Research (verified 2026-09-18)

- `govdata.de`'s current listing for this dataset (last modified
  2026-02-27) no longer references the dead REST endpoint. It instead lists
  **seven independent regional VMP (Vergabemarktplatz) portals**, each a
  separate legal/technical instance of the same "cosinex" VMP software:
  `evergabe.nrw.de` (NRW-wide, the state government's own instance),
  `vergabe.metropoleruhr.de`, `vmp-rheinland.de`, `evergabe.blb.nrw.de`,
  `vergabe-westfalen.de`, `vergabe.stadt-koeln.de`,
  `vergaben-wirtschaftsregion-aachen.de`.
- Each portal exposes a live, unauthenticated, free bulk-download endpoint:
  `GET https://{portal}/VMPSatellite/opendata?id={dataset-uuid}` (or
  `.../Vergabe/opendata` for `evergabe.blb.nrw.de`), returning a **ZIP
  archive** of one XML file per notice plus an `index.xml` manifest — not a
  paginated JSON/XML search API. Verified live against `evergabe.nrw.de`:
  1207 files, 4.2MB, dated the day of the request.
- The ZIP mixes **two real notice schema families**, both real and
  well-documented standards (not proprietary):
  1. `NOTICE_NAT` (a German national simplified-notice XML, seen as both
     `VERSION="R1.2019"` and `VERSION="R2.0.9.S03"` — element structure is
     identical across both versions in every sample found; the version
     attribute carries no parseable difference for this connector's fields).
  2. UBL 2.1 / eForms-DE 2.1 (`xmlns="urn:oasis:names:specification:ubl:schema:xsd:{ContractNotice,ContractAwardNotice,PriorInformationNotice}-2"`)
     — the same OASIS UBL family TED's own eForms notices use.
- Both families carry a real, live, working evidence URL: `NOTICE_NAT` via
  `ADDRESS_TENDERS_REQUEST/URL_PARTICIPATION`
  (`https://www.evergabe.nrw.de/VMPSatellite/notice/{ID}`), UBL via
  `cac:TenderingProcess/cbc:AccessToolsURI` (same URL shape). Neither is
  fabricated — both were read directly from live-downloaded notices.
- Real CPV-in-scope samples exist in the live batch (not fabricated): an
  open (not yet awarded) `NOTICE_NAT` notice for electrical installation
  works at Universität zu Köln (`CPV 45311200-2`/`45311000-0`, deadline
  2026-10-13) and an already-awarded one for the same CPV family. These
  became the recorded fixtures (see Fixtures below).
- No server-side CPV filter exists on this endpoint (unlike TED/TenderNed,
  which accept a query). Filtering is entirely client-side in the mapper,
  reusing the existing `Modules\Opportunities\Support\TedCpvScope` (already
  tolerant of a trailing check-digit suffix, e.g. `45311200-2`).
- `index.xml` is a real manifest (`<NOTICES COUNT="…">` with one `<NOTICE>`
  per file: `ID`/`FILENAME`/`SCOPE`/`CONTRACTING_RULE`/
  `PROCEDURE_TYPE_LABEL`/`TYPE_OF_TENDER`). It is not used as an ingestion
  index in this connector (the whole ZIP is small enough to iterate
  directly) but its presence inside every real batch is the connector's
  real-world "unrecognized root, skip and continue" test case — no
  synthetic malformed fixture needed.

## Objectives

- Ingest every NRW notice (any of the four recognized root element types)
  whose CPV codes intersect `TedCpvScope::CODES`, from the single
  `evergabe.nrw.de` portal, into `Opportunity`/`OpportunityNotice`/`Buyer`.
- Map `NOTICE_NAT` (both versions) and the three UBL eForms-DE notice types
  (`ContractNotice`, `PriorInformationNotice`, `ContractAwardNotice`).
- Resolve `normalized_status` from a closed, explicit mapping (never an
  assumed affirmative state for an unrecognized shape), same discipline as
  `TedNoticeMapper::FORM_TYPE_STATUS`.
- Skip, log, and continue on an unrecognized root element (covers
  `index.xml` and any future/unknown notice type) and on a single malformed
  notice, without losing the rest of the batch — same discipline as
  `FetchTedNoticesJob`.

## Scope

### `NrwClient` (`Modules/Opportunities/Services/NrwClient.php`)

- One method, `fetchBatch(): string`, `GET`s the fixed `evergabe.nrw.de`
  opendata URL and returns the raw ZIP bytes.
- Same bounded-backoff retry policy as `TedClient` (`ConnectionException` or
  a `5xx`/`429` response retries; any other client error fails immediately).
- No CPV knowledge, no XML parsing, no persistence — HTTP only.

### `NrwNoticeMapper` (`Modules/Opportunities/Services/NrwNoticeMapper.php`)

- `mapBatch(string $zipBytes): void` — opens the ZIP via `ZipArchive` from a
  temporary file (`ZipArchive` cannot read from an in-memory string), iterates
  every entry except `index.xml`, and for each one:
  1. Parses the XML and reads its root local name.
  2. Dispatches to a `NOTICE_NAT` extractor or a UBL extractor based on the
     root name; anything else is logged and skipped.
  3. Extracts CPV codes and checks them against `TedCpvScope::matches()`;
     no match means skip (out of scope, not persisted, not logged as an
     error — this is the expected common case for most of a batch).
  4. Maps into `Opportunity`/`OpportunityNotice`/`Buyer` with the same
     idempotent `firstOrCreate` + `last_observed_at` touch pattern as
     `TedNoticeMapper::map()`. `external_process_id`/`external_notice_id`
     is the ZIP entry's own filename (minus `.xml`) — stable, already
     unique by construction, and the same identifier embedded in both
     formats' own evidence URL.
- Never persists the raw XML payload (same invariant as TED/TenderNed).

### Job (`Modules/Opportunities/Jobs/FetchNrwNoticesJob.php`)

- `handle(NrwClient $client, NrwNoticeMapper $mapper)`: fetches the batch,
  hands the bytes to the mapper. A single malformed/unrecognized notice
  inside the ZIP must not abort the rest of the batch (wrap the per-entry
  mapping in its own try/catch + `Log::warning`, same as
  `FetchTedNoticesJob`).
- Not registered on the scheduler, not dispatched from provider/boot code —
  same `ModuleInertnessTest` discipline as the other two connector jobs.
  `Jobs/` is already an allowed operational directory (narrowed once by
  CLA-412); no further test narrowing is needed for a second/third job in
  that same directory.

### Fixtures

`Modules/Opportunities/tests/Fixtures/nrw/open-data-batch.zip` — a real,
unmodified-content ZIP built from six real notices selected out of the live
1207-file batch downloaded during this ticket's research (byte-identical to
what `evergabe.nrw.de` served; only the *set* of included files was
trimmed, not their content), plus a trimmed-but-real `index.xml` (each
`<NOTICE>` block copied verbatim from the real manifest for exactly these
six IDs):

1. `NOTICE_NAT`, open, in-scope CPV (electrical installation, Universität
   zu Köln) — the positive/Active path.
2. `NOTICE_NAT`, open, out-of-scope CPV (glassware) — CPV-filter path.
3. `NOTICE_NAT`, already awarded, in-scope CPV (electrical installation) —
   the Complete-status path.
4. UBL `ContractNotice`, open, out-of-scope CPV (lab sequencing services) —
   UBL format-dispatch path.
5. UBL `PriorInformationNotice` — a large multi-trade renovation whose real,
   full CPV list (57 codes) genuinely includes `45310000` (general
   electrical installation), inside `TedCpvScope::CODES`. Initially
   miscategorized as out-of-scope during research (only a partial CPV list
   was spot-checked); the Work Unit 2 RED/GREEN loop against the real
   fixture caught this, so it is fixture 5 of **three** in-scope notices,
   not four out-of-scope ones — exercising the third format/status
   combination (UBL, Active, no deadline) instead of just CPV filtering.
6. UBL `ContractAwardNotice`, out-of-scope CPV (business services) — the
   UBL Complete-status path.

Plus the real `index.xml` manifest is present in the ZIP itself
(unavoidably, since it ships in every real batch) — exercising the
"unrecognized root, skip and continue" path with zero synthetic/fabricated
malformed data.

## Non-goals

- The other six regional NRW portals (`vergabe.metropoleruhr.de`,
  `vmp-rheinland.de`, `evergabe.blb.nrw.de`, `vergabe-westfalen.de`,
  `vergabe.stadt-koeln.de`, `vergaben-wirtschaftsregion-aachen.de`) —
  separate legal/technical instances with their own dataset ids. Deferred
  to a follow-up ticket if `evergabe.nrw.de`'s coverage proves insufficient
  in practice; adding one is a small, additive change to `NrwClient` once
  this connector's shape is proven.
- Full nationwide German coverage (öffentlichevergabe.de) — unchanged,
  still OPP-101/102 in Fase 1.
- Any interpretation of `dossier_estimate_applicants`/competitor identity
  from CLA-416 — unrelated.
- A raw-payload store, an incremental/watermark mechanism keyed off
  `index.xml`, or CPV filtering server-side — the whole batch is small
  enough (a few MB) to fetch and filter client-side every run; a watermark
  is a plausible future optimization, not required now.
- Making the job automatic (scheduled or dispatched from boot/provider
  code) — stays manually dispatched, same as the other two connectors.

## Acceptance outcomes

- `NrwClient::fetchBatch()` returns the real ZIP bytes from a recorded
  fixture, with the same bounded-backoff policy as `TedClient` on
  `429`/`5xx`/connection failure.
- `NrwNoticeMapper::mapBatch()` against the fixture ZIP creates exactly the
  expected `Opportunity`/`OpportunityNotice` rows for the three in-scope-CPV
  notices (Active/Active/Complete), and creates none for the three
  out-of-scope-CPV notices or for `index.xml`.
- Re-running `mapBatch()` against the same fixture is idempotent: no
  duplicate `Opportunity`/`OpportunityNotice` rows.
- `FetchNrwNoticesJob` is dispatchable, not scheduled, not dispatched from
  any provider/boot code, and a corrupted/unparseable entry inside the ZIP
  does not lose the rest of the batch.
- `ModuleInertnessTest` needs no further narrowing (a job in the
  already-allowed `Jobs/` directory).

## Dependencies

- `Modules\Opportunities\Support\TedCpvScope` (reused as-is).
- `Modules\Opportunities\Models\{Opportunity,OpportunityNotice,Buyer,OpportunitySource}`
  (CLA-410 foundation, unchanged).
- PHP's `ZipArchive` and `SimpleXMLElement`/`DOMXPath` extensions (both
  standard; `ZipArchive` is already required by Composer itself, so it is
  guaranteed present in this project's PHP runtime).

## Risks and mitigations

- **Live endpoint shape changes again** (same risk the ticket itself
  flagged for the dead REST API): mitigated the same way TED/TenderNed
  are — all tests run against a recorded fixture, never a live call: a
  future break surfaces as a real-world job failure (logged, batch-scoped),
  not a silent test regression.
- **A regional portal outage or slow response**: `NrwClient` inherits
  `TedClient`'s bounded-backoff-then-fail policy; the job is manually
  dispatched, so an outage never silently retries forever in the
  background.
- **A notice with CPV codes split across `ProcurementProject` and per-lot
  `ProcurementProjectLot` in the UBL formats**: the mapper collects CPV
  codes from every `ItemClassificationCode[@listName='cpv']` in the
  document (not just the top-level one), so a lot-only CPV still matches
  scope.

## Rollback

Delete `NrwClient.php`, `NrwNoticeMapper.php`, `FetchNrwNoticesJob.php`,
their tests, and the fixture directory. No schema change, no scheduler
entry, no provider wiring to revert.

## Alternatives considered

- **Implement all seven regional portals in this ticket.** Rejected for
  this pass: the original ticket's own value/effort argument ("NRW cubre
  el land más poblado... mejor relación valor/esfuerzo") was built on a
  single clean API that turned out not to exist; committing to all seven
  portals' worth of format/id quirks before the single-portal shape is
  proven in production is premature. Adding a portal later is a small,
  additive `NrwClient` change once this one is running.
- **Use `index.xml` as an incremental watermark.** Rejected for now: the
  batch is small enough to re-fetch and re-filter every run, and
  `Opportunity::firstOrCreate` already makes repeated runs idempotent — an
  optimization with no correctness benefit today.

## Delivery and review gate

Chained Work Units (RED → GREEN → TRIANGULATE → REFACTOR), TDD per
`docs/ai/context-map.md` resolved mode, one commit per Work Unit, Linear
moved to Done only after the full module regression suite passes.

## References

- Live verification performed 2026-09-18 in this session: `WebFetch` against
  `daten.vergabe.nrw.de` (dead, `ENOTFOUND`), `govdata.de` dataset page
  (current, lists the seven regional portals), the seven portals' opendata
  URLs (`evergabe.nrw.de` verified live, 1207 real notices downloaded), and
  direct inspection of six real notice files now trimmed into this ticket's
  fixture.
- `openspec/changes/opportunities-ted-connector/` — the mapper/job/test
  shape this connector replicates.
