# CLA-412 — TED Connector (OPP-003)

## Proposal

Add the Opportunities module's first real external connector: a `TedClient`
that queries the EU's public TED Search API (`POST
https://api.ted.europa.eu/v3/notices/search`, no authentication) for notices
matching Claesen's CPV scope, and a mapper that persists each match directly
into the CLA-410 foundation entities (`Opportunity`, `OpportunityNotice`,
`OpportunityLot`, `Buyer`) under a dedicated `ted` `OpportunitySource`. This is
the module's first operational surface: a real HTTP client and a queued job,
introduced deliberately after the inert foundation (CLA-410) and the
declarative capability registry (CLA-411).

This proposal authorizes planning only. Application implementation requires a
later apply authorization and a delivery-budget decision.

## Problem

Claesen has no automated visibility into TED notices matching its lighting,
electrical, and sports-infrastructure capabilities across Belgium, the
Netherlands, and Germany. The foundation (CLA-410) defined the storage
contract but performs no ingestion. Without a real connector, no notice ever
reaches the capability registry (CLA-411) or, later, scoring (CLA-417).

The originating ticket flagged three technical unknowns as blocking:
correcting the CPV taxonomy (a prior version used the wrong family for masts),
validating the TED award field names against a primary source, and confirming
whether TED publishes a rate limit. This proposal closes all three with
primary-source and live-API evidence (see Research below) before any code is
written.

## Research (verified 2026-09-14)

- **API reachability**: live `POST` to `https://api.ted.europa.eu/v3/notices/search`
  returns HTTP 200 with no authentication. Example: `classification-cpv=34928510`
  returned `totalNoticeCount: 1380` with real notices.
- **CPV wildcards**: `classification-cpv=34928*` returned `totalNoticeCount:
  40087`. Wildcard CPV filtering works as documented.
- **Field names**: cross-checked against TED's own official field reference
  (`docs.ted.europa.eu/ODS/latest/reuse/field-list.html`) and confirmed live:
  `publication-number` (ND, OPP-010-notice), `notice-title` (TI),
  `publication-date` (PD, OPP-012-notice), `classification-cpv` (BT-262/263),
  `total-value` / `total-value-cur` (BT-161/BT-118/BT-27/BT-709/BT-660/BT-644),
  `buyer-name` (AU, BT-500-Organization-Company), `buyer-identifier` (BI,
  BT-501-Organization-Company), `buyer-country` (CY, BT-514-Organization-Company),
  `winner-name` (BT-500, scoped to the selected tenderer of a `LotResult`
  where `BT-142-LotResult = 'selec-w'`).
- **CPV taxonomy corrected against the official `cpv.gc` genericode file**
  (eForms SDK, Publications Office of the EU, downloaded and grepped directly):

  | Code | Official name | Verdict |
  |---|---|---|
  | `34928500` | Street-lighting equipment | Keep |
  | `34928510` | Street-lighting columns | Keep — masts, direct line of business |
  | `34928520` | Lampposts | Keep |
  | `34928530` | Street lamps | Keep |
  | `50232100` | Street-lighting maintenance services | Keep — direct line of business |
  | `34991000` | Field operating lights | **Confirmed wrong family** (military/operational) — excluded |
  | `34993000` | Road lights | Real code, distinct from the mast family; narrower scope, optional |
  | `31214500` | Electric switchboards | **Best match** for cuadros eléctricos (product) |
  | `31213300` | Cable distribution cabinet | Real, narrower/adjacent code |
  | `45314120` | Installation of switchboards | Real, but a **service** code (installation), not equipment |
  | `45316100` | Installation of outdoor illumination equipment | Confirmed, keep |
  | `45316110` | Installation of road lighting equipment | Confirmed, keep |
  | `45316000` | Installation work of illumination and signalling systems | Confirmed, keep |
  | `45310000` | Electrical installation work | Confirmed, keep |
  | `45311000` | Electrical wiring and fitting work | Confirmed, keep |
  | `31527200` | Exterior lights | Confirmed, keep |
  | `31000000` | Electrical machinery, apparatus, equipment and consumables; lighting | Confirmed, keep |
  | `45212200` | Construction work for sports facilities | Confirmed, keep |
  | `45212210` | Single-purpose sports facilities construction work | Confirmed, keep |
  | `45212220` | Multi-purpose sports facilities construction work | Confirmed, keep |
  | `45212221` | Construction work in connection with structures for sports ground | Confirmed, keep |
  | `45212230` | Installation of changing rooms | Confirmed, keep |

- **No published rate limit, confirmed by absence**: a live response carried no
  `X-RateLimit-*` headers. The API sits behind CloudFront and AWS WAF
  (`*.awswaf.com` present in the response CSP), so throttling/CAPTCHA can
  appear without notice. Exponential backoff is mandatory from the first call.
- **Architecture finding**: CLA-410's schema has **no `raw_payload` column**
  anywhere (`opportunities_sources`, `opportunities_opportunities`), matching
  its explicit non-goal "no source payload storage". The connector therefore
  cannot store-then-normalize; it must map each TED notice directly into the
  foundation entities at fetch time. `evidence_locator` (already a foundation
  column, bounded 1024 chars) is the TED notice's public HTML URL; no raw JSON
  blob is persisted.

## Objectives

1. Add a `TedClient` that queries the TED Search API with a Claesen-scoped
   CPV expert query, paginates, and applies exponential backoff.
2. Add a mapper that turns each matched notice directly into
   `Opportunity` + `OpportunityNotice` (+ `OpportunityLot` when lot data is
   present) + `Buyer` records under a `ted` `OpportunitySource`, using only
   the columns CLA-410 already defines.
3. Make ingestion idempotent: re-fetching the same `publication-number` must
   not create a duplicate `Opportunity` or a duplicate `OpportunityNotice`
   revision.
4. Add a queued `FetchTedNoticesJob` that performs the real HTTP work; keep it
   unregistered from any scheduler (no automatic recurring fetch is authorized
   by this proposal).
5. Test entirely against recorded fixtures; no live TED call runs in CI or in
   the automated test suite.

## Scope

### `TedClient` (`Modules/Opportunities/Services/TedClient.php`)

- `search(string $expertQuery, array $fields, int $limit, string $scope):
  array` — issues the `POST /v3/notices/search` request and returns the
  decoded response.
- Exponential backoff on `429`/`5xx`/timeout, bounded retry count, no infinite
  loop. No API key, no config secret required (the API is public).
- No parsing/normalization logic lives here — this class only speaks HTTP.

### CPV scope constant

A single source of truth (e.g. `Modules/Opportunities/Support/TedCpvScope.php`)
listing the confirmed CPV codes from the Research table above, used to build
the expert query (`classification-cpv=34928500 OR classification-cpv=34928510
OR ...`, or the wildcard form where equivalent).

### Mapper (`Modules/Opportunities/Services/TedNoticeMapper.php`)

- Input: one decoded TED notice (the `fields` subset requested). Output: a
  persisted/updated `Opportunity`, one new `OpportunityNotice` row (append-only,
  never updates a prior notice row), an updated `Buyer` when buyer data is
  present, and `OpportunityLot` rows when lot-level data is present.
- `external_process_id` / notice `external_notice_id` ← `publication-number`.
- `title` ← `notice-title.eng`, falling back to the first available language
  key when `eng` is absent (TED titles are multilingual objects).
- `published_at` ← `publication-date`.
- `value_amount` / `value_currency` ← `total-value` / `total-value-cur`, left
  null when TED does not supply them (never coerced to zero, per CLA-410 rule).
- `evidence_locator` ← the notice's public HTML URL from the response `links`
  object (English if present, else the first available language).
- `observed_at` ← the fetch's own timestamp, not a TED-supplied field.
- Buyer: `external_buyer_id` ← `buyer-identifier` when TED supplies it;
  `display_name` ← `buyer-name`. When `buyer-identifier` is absent, the notice
  is persisted with `buyer_id = null` (CLA-410 already allows an unknown
  buyer) rather than fabricating an identifier from the name.
- `normalized_status` is derived from the eForms `notice-type` (or the
  available status-bearing field within the requested `fields` set) through a
  small, explicit, closed mapping to `OpportunityStatus`; anything not
  recognized maps to `unknown` (CLA-410's existing default), never a false
  affirmative.

### Job (`Modules/Opportunities/Jobs/FetchTedNoticesJob.php`)

- `ShouldQueue`, calls `TedClient::search()` with the CPV scope query, then
  `TedNoticeMapper` for each returned notice, inside a DB transaction per
  notice (one notice's mapping failure must not lose the batch).
- Not registered on the scheduler and not dispatched anywhere automatically —
  invoking it is a later, separately authorized operational decision. This
  proposal only makes the job dispatchable and testable.

### Fixtures

Recorded, real (or anonymized/trimmed-but-structurally-real) TED responses
under `Modules/Opportunities/tests/Fixtures/ted/*.json`, captured from the
live verification above. Tests fake the HTTP client against these fixtures;
no test performs a live network call.

## Non-goals

- Any scheduled/automatic recurring fetch (cron, `schedule:list` entry).
- TenderNed, BOSA, or NRW connectors (separate tickets: CLA-413/414/441).
- Scoring, matching, ranking, or capability comparison (CLA-417).
- Any Filament resource, route, or API endpoint.
- A `raw_payload`/source-payload storage column or table (explicit CLA-410
  non-goal, reconfirmed above).
- Full eForms/OCDS schema coverage; only the fields listed in Scope are read.
- Deduplication across sources (TED vs TenderNed vs BOSA) — that is
  cross-source grouping, explicitly out of CLA-410's foundation scope and not
  reopened here. This connector only prevents duplicate ingestion of the
  *same* TED notice.
- Document/pliego download or Document Intelligence (Phase 1, OPP-103).
- Award/winner backfill beyond what a single notice fetch already returns.

## Acceptance outcomes

1. `TedClient::search()` issues the documented request shape and handles
   `429`/`5xx`/timeout with bounded exponential backoff; tested against
   recorded fixtures, never a live call.
2. Given a recorded TED notice fixture, the mapper creates exactly one
   `Opportunity`, one `OpportunityNotice`, and (when present) a `Buyer` and
   `OpportunityLot` rows, using only existing CLA-410 columns.
3. Re-processing the same fixture (same `publication-number`) does not create
   a duplicate `Opportunity` and does not create a duplicate
   `OpportunityNotice` revision for an unchanged notice.
4. A notice fixture without `total-value` persists `value_amount = null`, not
   zero. A fixture without `buyer-identifier` persists `buyer_id = null`, not
   a fabricated identifier.
5. `evidence_locator` is always populated with a bounded, real TED URL;
   `OpportunityNotice`'s append-only guard from CLA-410 still rejects updates.
6. The CPV scope query uses only the codes confirmed in Research; `34991000`
   is never queried.
7. `FetchTedNoticesJob` is dispatchable and testable but is not registered on
   any scheduler and is not dispatched by any boot/service-provider code.
8. No route, Filament resource, command, mailable, notification, or
   non-TED-Search-API external call is added.

## Measurable success

- **0** live TED calls in the automated test suite (fixtures only).
- **0** duplicate `Opportunity`/`OpportunityNotice` rows when the same fixture
  is processed twice.
- **0** fabricated `value_amount`, `value_currency`, or `buyer_id` when TED
  does not supply the corresponding field.
- **0** scheduler entries, routes, or Filament resources added.
- CPV scope contains only codes verified in the Research table; `34991000`
  absent.

## Dependencies

- CLA-410 Opportunities foundation (Done) — `Opportunity`, `OpportunityNotice`,
  `OpportunityLot`, `Buyer`, `OpportunitySource` and their constraints.
- CLA-411 (Done) — not a functional dependency, but the same `feature/opportunities`
  branch history.
- Laravel's HTTP client (`Illuminate\Support\Facades\Http`) with `Http::fake()`
  for fixture-based testing.
- Public TED Search API (`api.ted.europa.eu`), no credentials.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Wrong CPV codes silently lose real opportunities. | Every code verified against the official eForms SDK `cpv.gc` file and a live query (Research table above). |
| Unpublished rate limit / WAF challenge appears without notice. | Exponential backoff from the first call; bounded retries; no infinite loop; failure surfaces rather than hangs. |
| TED field names drift or were guessed from a secondary source. | Verified against TED's own field-list documentation and a live response, not a blog. |
| Store-then-normalize reintroduces a raw payload column CLA-410 rejected. | Direct-mapping architecture confirmed with the user; no new payload column. |
| Duplicate ingestion on re-fetch. | Mapper keys on `(opportunity_source_id, external_process_id)` / `(..., external_notice_id, revision_scope_key)`, both already unique-constrained by CLA-410. |
| Tests silently depend on live TED availability. | All tests run against recorded fixtures via `Http::fake()`; a lint/task step forbids a live call in test code. |
| Job accidentally becomes a recurring operational surface. | Not registered on the scheduler; not dispatched from `boot()` or any provider; dispatch remains a manual/future decision. |

## Rollback

No schema change is introduced by this proposal (it reuses CLA-410 columns
exactly). Rollback removes the `TedClient`, mapper, job, CPV scope constant,
and fixtures; no migration reversal is needed. If notices were already
ingested by manually dispatching the job, removing rows is a data-retention
decision separate from this rollback.

## Alternatives considered

| Alternative | Decision |
|---|---|
| Store raw TED JSON in a new `raw_payload` column, normalize later. | Rejected; reopens a non-goal CLA-410 explicitly closed, adds a second processing stage before any value exists. |
| Fabricate a buyer identifier from `buyer-name` when `buyer-identifier` is absent. | Rejected; CLA-410 already supports a null buyer, and a name-derived ID risks false merges across differently-worded buyer names. |
| Register `FetchTedNoticesJob` on the scheduler now. | Rejected; a recurring operational surface is a separate, explicit authorization, not implied by making the connector exist. |
| Trust secondary-source field names (blog posts) without primary verification. | Rejected; exactly the gap the originating ticket flagged — closed with primary docs + a live call instead. |

## Delivery and review gate

Estimated at 500–750 changed lines across the client, mapper, CPV scope
constant, job, enums/casts touched, fixtures, and tests — likely near or over
the 400-line review budget given fixture size. A chain/split decision is
required before apply; this proposal does not select one.

## References

- Linear ticket **CLA-412** (OPP-003).
- TED Developer Docs: `docs.ted.europa.eu/api/latest/search.html`,
  `docs.ted.europa.eu/ODS/latest/reuse/field-list.html`.
- `github.com/OP-TED/eForms-SDK` `codelists/cpv.gc` (official CPV vocabulary).
- `docs/oportunities/estado-del-arte-plan-revisado.md` §1.1 (prior CPV
  research), `docs/oportunities/fase0-opportunities-module.md` §1, §2.2.
- CLA-410 `openspec/changes/opportunities-foundation/` (foundation this connects to).
